<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\Gamification\Admin\BadgePresenter;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScopeException;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\LearnerCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Support\GamificationMockData;

class GamificationLmsController extends LmsController
{
    public $name = 'gamification';

    public function init()
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous() || !checkPerm('view', true, 'gamification')) {
            http_response_code(403);
            exit('Access denied.');
        }
        if (!\Plugin\Gamification\Install\SchemaGuard::readyForLms()) {
            http_response_code(503);
            exit('Gamification is not available at the moment.');
        }
        // The tenant's own Settings -> "Enable Gamification" switch (M3);
        // a request whose tenant context does not match the user is refused.
        try {
            $enabled = SettingsService::current()->isEnabled();
        } catch (TenantScopeException $e) {
            $enabled = false;
        }
        if (!$enabled) {
            http_response_code(403);
            exit('Access denied.');
        }
        $base = \FormaLms\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
        $dir = _plugins_ . '/Gamification/assets/';
        Util::get_css($base . 'css/gamification.css?v=' . (int)@filemtime($dir . 'css/gamification.css'), true, true);
        Util::get_js($base . 'js/gamification-core.js?v=' . (int)@filemtime($dir . 'js/gamification-core.js'), true, true, 'text/javascript', 'defer');
        Util::get_js($base . 'js/gamification-learner.js?v=' . (int)@filemtime($dir . 'js/gamification-learner.js'), true, true, 'text/javascript', 'defer');
    }

    public function viewPath()
    {
        return _plugins_ . '/Gamification/Features/appLms/views';
    }

    /**
     * Hub. Level, balance, level progress, badges and achievements are the
     * learner's stored data (M5); rank, streak, challenges, recent activity
     * and the mini leaderboard are still the Phase 2 preview until their
     * milestones.
     */
    public function hub()
    {
        $userId = $this->userId();
        LevelCatalogService::current()->ensureDefaults();
        $learner = $this->learnerCatalog();
        $hub = GamificationMockData::learnerHub();
        $progress = $learner->level($userId);
        $counts = $learner->counts($userId);
        $hub['learner']['xp'] = $progress['xp'];
        $hub['level'] = $progress['level'];
        $hub['nextLevel'] = $progress['next'];
        $hub['levelProgress'] = $progress['percent'];
        $hub['badgeCount'] = $counts['badges'];
        $hub['badgesThisMonth'] = $counts['badges_this_month'];
        $hub['recentBadges'] = $learner->recentBadges($userId, 4, TerminologyService::current());
        if ($hub['achievementCount'] !== null) {
            $hub['achievementCount'] = $counts['achievements'];
            $hub['achievementsThisMonth'] = $counts['achievements_this_month'];
        }
        // Challenges are real (Phase 5A): the same service as the Challenges page.
        if ($hub['featuredChallenge'] !== false) {
            $cards = $this->challengeService()->hub($userId);
            $hub['featuredChallenge'] = $cards['featured'];
            $hub['resumeChallenge'] = $cards['resume'];
        } else {
            $hub['resumeChallenge'] = null;
        }
        $this->render('hub', $this->learnerContext('hub') + $hub);
    }

    public function achievements()
    {
        $this->render('achievements', $this->learnerContext('achievements') + ['achievements' => $this->learnerCatalog()->achievements($this->userId())]);
    }

    public function badges()
    {
        $this->render('badges', $this->learnerContext('badges') + $this->learnerCatalog()->badgeGallery($this->userId(), TerminologyService::current()));
    }

    private function learnerCatalog(): LearnerCatalogService
    {
        return new LearnerCatalogService(Db::current(), BadgeCatalogService::current(), BadgePresenter::filesBaseUrl());
    }

    /** The signed-in learner (init() already refused anonymous users). */
    private function userId(): int
    {
        return (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
    }

    /**
     * Challenges (Phase 5A): the learner's real challenges, grouped and
     * decided server-side (ChallengeLearnerService). POST op=join joins an
     * opt-in challenge for the signed-in learner only, and answers JSON with
     * the updated card. Progress and completion never come from here.
     */
    public function challenges()
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            try {
                $input = \Plugin\Gamification\Infrastructure\RequestGuard::current()->learnerWrite();
                $input->enum('op', ['join']);
                $card = $this->challengeService()->join($input->int('id', 1), $this->userId());
                $this->json(200, ['ok' => true, 'message' => 'Challenge joined', 'card' => $card]);
            } catch (\Plugin\Gamification\Infrastructure\GuardException $e) {
                $this->json($e->status(), $e->toArray());
            } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
                $this->json($e->status(), $e->toArray());
            } catch (\Throwable $e) {
                error_log('[Gamification] Challenge join failed: ' . $e->getMessage());
                $this->json(500, ['ok' => false, 'error' => 'You could not join right now. Please try again.']);
            }
        }
        $this->render('challenges', $this->learnerContext('challenges') + $this->challengeService()->board($this->userId()) + ['csrfToken' => (string)\Util::getSignature()]);
    }

    private function challengeService(): \Plugin\Gamification\Services\ChallengeLearnerService
    {
        return new \Plugin\Gamification\Services\ChallengeLearnerService(Db::current(), TerminologyService::current());
    }

    private function json(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function leaderboard()
    {
        $query = [
            'period' => \FormaLms\lib\Get::req('period', DOTY_ALPHANUM, 'all'),
            'scope' => \FormaLms\lib\Get::req('scope', DOTY_ALPHANUM, 'global'),
            'q' => \FormaLms\lib\Get::req('q', DOTY_STRING, ''),
            'page' => \FormaLms\lib\Get::req('page', DOTY_INT, 1),
        ];
        $this->render('leaderboard', $this->learnerContext('leaderboard') + GamificationMockData::learnerLeaderboard($query));
    }

    public function polls()
    {
        $this->render('polls', $this->learnerContext('polls') + GamificationMockData::learnerPolls());
    }

    public function quizzes()
    {
        $this->render('quizzes', $this->learnerContext('quizzes') + GamificationMockData::learnerQuizzes());
    }

    public function activity()
    {
        $query = [
            'filter' => \FormaLms\lib\Get::req('filter', DOTY_ALPHANUM, 'all'),
            'q' => \FormaLms\lib\Get::req('q', DOTY_STRING, ''),
            'limit' => \FormaLms\lib\Get::req('limit', DOTY_INT, GamificationMockData::ACTIVITY_PAGE_SIZE),
        ];
        $this->render('activity', $this->learnerContext('activity') + GamificationMockData::learnerActivity($query));
    }

    private function learnerContext(string $active): array
    {
        return ['active' => $active];
    }
}
