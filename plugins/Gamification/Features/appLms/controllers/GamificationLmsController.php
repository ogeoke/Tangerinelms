<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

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

    /** How often (per session) a notifications poll also looks for newly available items. */
    private const ANNOUNCE_EVERY_SECONDS = 300;

    public function init()
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        // The public Gamification role, also while a course is open (checkPerm would otherwise ask for the course's private role),
        // so the notifications endpoint answers on course pages too.
        if (!$user->isLoggedIn() || $user->isAnonymous() || !checkPerm('view', true, 'gamification', true)) {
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
        $this->leaveCourse();
        $base = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
        $dir = _plugins_ . '/Gamification/assets/';
        Util::get_css($base . 'css/gamification.css?v=' . (int)@filemtime($dir . 'css/gamification.css'), true, true);
        Util::get_css($base . 'css/gamification-toast.css?v=' . (int)@filemtime($dir . 'css/gamification-toast.css'), true, true);
        Util::get_js($base . 'js/gamification-core.js?v=' . (int)@filemtime($dir . 'js/gamification-core.js'), true, true, 'text/javascript', 'defer');
        Util::get_js($base . 'js/gamification-learner.js?v=' . (int)@filemtime($dir . 'js/gamification-learner.js'), true, true, 'text/javascript', 'defer');
        Util::get_js($base . 'js/gamification-notify.js?v=' . (int)@filemtime($dir . 'js/gamification-notify.js'), true, true, 'text/javascript', 'defer');
    }

    /**
     * Gamification is an LMS-wide area, not a course page: like core's own global
     * links (Certificates, Messages: &sop=unregistercourse), a page view closes an
     * open course so it does not render inside the course layout. The notifications
     * poll (POST, also sent from course pages) never touches the course.
     */
    private function leaveCourse(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return;
        }
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if ($session->has('idCourse')) {
            \TrackUser::closeSessionCourseTrack();
            $session->remove('idCourse');
            $session->remove('idEdition');
            $session->save();
        }
    }

    public function viewPath()
    {
        return _plugins_ . '/Gamification/Features/appLms/views';
    }

    /**
     * Hub. Level, balance, level progress, badges and achievements are the
     * learner's stored data (M5); challenges (Phase 5A); rank and the mini
     * leaderboard (M7); recent activity (M8a); the streak tile and Seven-Day
     * Streak card (Streak Tracking S4: StreakService, the signed-in
     * learner's own day records in this tenant, LMS time zone, current
     * qualifying-activity mode; absent while the Streaks module is off).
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
        // Rank and the mini leaderboard are real (M7): the same service as the Leaderboard page.
        $board = $this->leaderboards()->hub($userId);
        $hub['rank'] = $board['rank'];
        $hub['rankedTotal'] = $board['rankedTotal'];
        $hub['leaders'] = $board['leaders'];
        $hub['you'] = $board['you'];
        // Recent activity is real (M8a): the same service as the Activity page.
        $hub['activity'] = (new \Plugin\Gamification\Services\ActivityService(Db::current(), TerminologyService::current()))->forLearner($userId, 5);
        // The streak is real (S4): derived from the learner's qualifying days, read-only.
        $settings = SettingsService::current();
        if ($settings->get('module_streaks')) {
            $streaks = new \Plugin\Gamification\Services\StreakService(Db::current());
            $today = \Plugin\Gamification\Streaks\StreakCalculator::dayOf(new \DateTimeImmutable('now'), new \DateTimeZone(date_default_timezone_get()));
            $hub['streak'] = \Plugin\Gamification\Streaks\StreakPresenter::hub($streaks->learnerView($userId, $today, $streaks->mask()), (string)$settings->get('streak_qualifying_activity'));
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
        $gallery = $this->learnerCatalog()->badgeGallery($this->userId(), TerminologyService::current());
        $sharing = new \Plugin\Gamification\Sharing\BadgeShareService(Db::current());
        $enabled = $sharing->enabled();
        $shares = [];
        if ($enabled) {
            $issuer = $sharing->issuer();
            $earned = array_column(array_filter($gallery['badges'], static fn($b) => $b['earned']), null, 'id');
            foreach ($sharing->liveTokens($this->userId()) as $badgeId => $token) {
                if (isset($earned[$badgeId])) {
                    $shares[$badgeId] = self::shareLinks($sharing, $token, $earned[$badgeId], $issuer);
                }
            }
        }
        $this->render('badges', $this->learnerContext('badges') + $gallery + [
            'shareEnabled' => $enabled, 'shares' => $shares, 'csrfToken' => (string)\Util::getSignature(),
            'openBadgesEnabled' => (new \Plugin\Gamification\OpenBadges\OpenBadgesService(Db::current()))->enabled(),
        ]);
    }

    /**
     * Open Badges 3.0 download of an earned badge (the learner's own): format=png the badge image with the signed
     * credential baked in, json the credential, jwt the signed VC-JWT. The credential is signed on first request.
     */
    public function openbadge()
    {
        $badgeId = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $format = (string)\Tangerine365\lib\Get::req('format', DOTY_ALPHANUM, 'png');
        $fail = static function (int $status, string $message): void {
            http_response_code($status);
            header('Content-Type: text/plain; charset=utf-8');
            echo $message;
            exit;
        };
        if (!in_array($format, ['png', 'json', 'jwt'], true) || $badgeId <= 0) {
            $fail(400, 'Unknown download.');
        }
        try {
            $ob = new \Plugin\Gamification\OpenBadges\OpenBadgesService(Db::current());
            $c = $ob->credentialFor($this->userId(), $badgeId);
            $name = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($c['badge'])), '-') ?: 'badge';
            if ($format === 'png') {
                $body = $ob->bakedPng($badgeId, $c['jwt']);
                if ($body === null) {
                    $fail(500, 'The badge image could not be made. Download the credential (JSON) instead.');
                }
                $type = 'image/png';
            } elseif ($format === 'json') {
                $body = json_encode(\Plugin\Gamification\OpenBadges\OpenBadgesService::payload($c['jwt'])['vc'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                $type = 'application/json';
            } else {
                $body = $c['jwt'];
                $type = 'application/vc+jwt';
            }
            header('Content-Type: ' . $type);
            header('Content-Disposition: attachment; filename="' . $name . '-open-badge.' . $format . '"');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            echo $body;
            exit;
        } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
            $fail($e->status(), $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[Gamification] Open Badge download failed: ' . $e->getMessage());
            $fail(500, 'The Open Badge could not be made right now. Please try again.');
        }
    }

    /**
     * Badge sharing (POST, JSON): op=share makes (or returns) the learner's public link for an earned badge, with
     * each network's share address; op=stop stops it.
     */
    public function badgeshare()
    {
        try {
            $input = \Plugin\Gamification\Infrastructure\RequestGuard::current()->learnerWrite();
            $op = $input->enum('op', ['share', 'stop']);
            $badgeId = $input->int('id', 1);
            $sharing = new \Plugin\Gamification\Sharing\BadgeShareService(Db::current());
            if ($op === 'stop') {
                $sharing->stop($this->userId(), $badgeId);
                $this->json(200, ['ok' => true, 'share' => null]);
            }
            $token = $sharing->share($this->userId(), $badgeId);
            $badge = ['name' => '', 'earned_at' => null];
            foreach ($this->learnerCatalog()->badgeGallery($this->userId(), TerminologyService::current())['badges'] as $b) {
                if ((int)$b['id'] === $badgeId) {
                    $badge = $b;
                }
            }
            $this->json(200, ['ok' => true, 'share' => self::shareLinks($sharing, $token, $badge, $sharing->issuer())]);
        } catch (\Plugin\Gamification\Infrastructure\GuardException | \Plugin\Gamification\Catalog\CatalogException $e) {
            $this->json($e->status(), $e->toArray());
        } catch (\Throwable $e) {
            error_log('[Gamification] Badge sharing failed: ' . $e->getMessage());
            $this->json(500, ['ok' => false, 'error' => 'That could not be done right now. Please try again.']);
        }
    }

    /** A live link of a badge for the learner page: its public address and each network's share address. */
    private static function shareLinks(\Plugin\Gamification\Sharing\BadgeShareService $sharing, string $token, array $badge, string $issuer): array
    {
        $url = $sharing->url($token);
        return ['url' => $url, 'targets' => \Plugin\Gamification\Sharing\BadgeShareService::targets($url, (string)$badge['name'], $issuer, (string)($badge['earned_at'] ?? ''))];
    }

    private function learnerCatalog(): LearnerCatalogService
    {
        return new LearnerCatalogService(Db::current(), BadgeCatalogService::current(), BadgePresenter::filesBaseUrl());
    }

    /** The signed-in learner (init() already refused anonymous users). */
    private function userId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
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

    /**
     * Rewards: the points catalogue, the learner's redemption history and the gifts earned in
     * challenges. POST op=redeem / cancel is a normal form post (CSRF-checked, own learner only)
     * decided by RedemptionService; the answer is a flash message and a redirect back.
     */
    public function rewards()
    {
        $userId = $this->userId();
        $service = new \Plugin\Gamification\Services\RedemptionService(Db::current());
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $tab = 'catalogue'; // the tab the page reopens on: My requests once a request was sent or cancelled
            try {
                $input = \Plugin\Gamification\Infrastructure\RequestGuard::current()->learnerWrite();
                $op = $input->enum('op', ['redeem', 'cancel']);
                if ($op === 'redeem') {
                    $r = $service->submit($userId, $input->int('id', 1), $input->string('request', 36), $input->optionalString('note', 255));
                    $this->flash('success', $r['created'] ? 'Your request was sent. The points are reserved until it is decided.' : 'That request was already sent.');
                    $tab = 'requests';
                } else {
                    $tab = 'requests';
                    $service->cancelOwn($userId, $input->int('id', 1));
                    $this->flash('success', 'Your request was cancelled and the points were released.');
                }
            } catch (\Plugin\Gamification\Infrastructure\GuardException | \Plugin\Gamification\Catalog\CatalogException $e) {
                $this->flash('error', $e->getMessage());
            } catch (\Throwable $e) {
                error_log('[Gamification] Reward request failed: ' . $e->getMessage());
                $this->flash('error', 'That could not be done right now. Please try again.');
            }
            \Util::jump_to('index.php?r=lms/gamification/rewards&tab=' . $tab);
        }
        $tab = (string)\Tangerine365\lib\Get::req('tab', DOTY_ALPHANUM, '');
        $rewards = $this->rewardService();
        $this->render('rewards', $this->learnerContext('rewards') + $rewards->catalogue($userId) + [
            'summary' => $rewards->summary($userId), 'history' => $rewards->history($userId), 'gifts' => $rewards->gifts($userId), 'flash' => $this->takeFlash(), 'csrfToken' => (string)\Util::getSignature(),
            'tab' => in_array($tab, ['catalogue', 'requests', 'gifts'], true) ? $tab : 'catalogue',
        ]);
    }

    /** "How it works": points, badges, levels and rewards from the tenant's real configuration. */
    public function guide()
    {
        $db = Db::current();
        $this->render('guide', $this->learnerContext('guide') + $this->rewardService()->guide(
            $this->userId(), $this->learnerCatalog(), BadgeCatalogService::current(), new \Plugin\Gamification\Services\RuleCatalogService($db)
        ));
    }

    /** The protected reward image route (learner side): see RewardImageResponder. */
    public function rewardimage()
    {
        $db = Db::current();
        $responder = new \Plugin\Gamification\Services\RewardImageResponder($db, \Plugin\Gamification\Services\RewardImageStorage::forTenant($db->scope()->tenantId()));
        $answer = $responder->resolve('lms', $this->userId(), $_GET, $_SERVER['HTTP_IF_NONE_MATCH'] ?? null);
        http_response_code($answer['status']);
        foreach ($answer['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($answer['file'] !== null) {
            readfile($answer['file']);
        }
        exit;
    }

    private function rewardService(): \Plugin\Gamification\Services\LearnerRewardsService
    {
        return new \Plugin\Gamification\Services\LearnerRewardsService(Db::current(), TerminologyService::current());
    }

    private function flash(string $type, string $message): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('gmf_flash', ['type' => $type, 'message' => $message]);
        $session->save();
    }

    private function takeFlash(): ?array
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $flash = $session->get('gmf_flash');
        if ($flash !== null) {
            $session->remove('gmf_flash');
            $session->save();
        }
        return is_array($flash) ? $flash : null;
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

    /**
     * Leaderboard (M7): the tenant's real standings, ranked and paged in the
     * database (LeaderboardService); the learner's own row is matched by the
     * signed-in user. period / q / page come from the URL; invalid values
     * fall back to the defaults.
     */
    public function leaderboard()
    {
        $query = [
            'period' => \Tangerine365\lib\Get::req('period', DOTY_ALPHANUM, ''),
            'q' => \Tangerine365\lib\Get::req('q', DOTY_STRING, ''),
            'page' => \Tangerine365\lib\Get::req('page', DOTY_INT, 1),
        ];
        $this->render('leaderboard', $this->learnerContext('leaderboard') + $this->leaderboards()->standings($this->userId(), $query));
    }

    private function leaderboards(): \Plugin\Gamification\Services\LeaderboardService
    {
        return new \Plugin\Gamification\Services\LeaderboardService(Db::current(), SettingsService::current(), TerminologyService::current());
    }

    /**
     * Polls (Phase 5B): the learner's real polls (PollResponseService). POST
     * op=vote records the signed-in learner's response - CSRF-checked, one
     * per poll, validated against the poll's own options / scale - and
     * answers JSON with the card re-rendered. Rewards are never paid here:
     * the stored response's poll.completed goes through the event outbox.
     */
    public function polls()
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            try {
                $input = \Plugin\Gamification\Infrastructure\RequestGuard::current()->learnerWrite();
                $input->enum('op', ['vote']);
                $raw = $input->raw();
                $result = $this->pollService()->respond($input->int('id', 1), $this->userId(), ['options' => $raw['options'] ?? null, 'rating' => $raw['rating'] ?? null]);
                $this->json(200, [
                    'ok' => true,
                    'status' => $result['status'],
                    'message' => $result['status'] === 'recorded' ? 'Vote submitted' : 'You already voted in this poll.',
                    'card' => ['xp_reward' => $result['card']['xp_reward'], 'reward_label' => $result['card']['reward_label']],
                    'html' => self::pollCard($result['card']),
                ]);
            } catch (\Plugin\Gamification\Infrastructure\GuardException $e) {
                $this->json($e->status(), $e->toArray());
            } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
                $this->json($e->status(), $e->toArray());
            } catch (\Throwable $e) {
                error_log('[Gamification] Poll vote failed: ' . $e->getMessage());
                $this->json(500, ['ok' => false, 'error' => 'Your vote could not be saved. Please try again.']);
            }
        }
        $this->render('polls', $this->learnerContext('polls') + $this->pollService()->board($this->userId()) + ['csrfToken' => (string)\Util::getSignature()]);
    }

    private function pollService(): \Plugin\Gamification\Services\PollResponseService
    {
        return new \Plugin\Gamification\Services\PollResponseService(Db::current(), TerminologyService::current());
    }

    /** One poll card, rendered by the same partial as the page. */
    private static function pollCard(array $card): string
    {
        require_once _plugins_ . '/Gamification/Features/appLms/views/gamification/partials/_poll-card.php';
        ob_start();
        try {
            gmf_poll_card($card);
        } finally {
            $html = (string)ob_get_clean();
        }
        return $html;
    }

    /**
     * Quizzes (Phase 5C): the learner's real quizzes, decided server-side
     * (QuizAttemptService). POST op=start (the runner's Start Quiz) answers
     * the questions WITHOUT the answer key and keeps the run (QuizRun: learner,
     * tenant, quiz, attempt number, trusted start time) in the learner's
     * session; op=submit sends the chosen option per question and answers the
     * server's score with the updated card. The attempt number, start time,
     * deadline, score and result never come from the request; a run whose
     * time is up is refused (expired: true) and dropped.
     */
    public function quizzes()
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            try {
                $input = \Plugin\Gamification\Infrastructure\RequestGuard::current()->learnerWrite();
                $op = $input->enum('op', ['start', 'submit']);
                $quizId = $input->int('id', 1);
                $service = $this->quizService();
                if ($op === 'start') {
                    $started = $service->start($quizId, $this->userId());
                    $this->quizRun($quizId, $started['run']->toArray());
                    $this->json(200, ['ok' => true, 'quiz' => $started['quiz']]);
                }
                try {
                    $result = $service->submit($quizId, $this->userId(), \Plugin\Gamification\Quizzes\QuizRun::fromArray($this->quizRun($quizId)), $input->raw()['answers'] ?? null, \Plugin\Gamification\Infrastructure\Tangerine365Actor::current());
                } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
                    if ($e->getMessage() !== \Plugin\Gamification\Services\QuizAttemptService::EXPIRED) {
                        throw $e;
                    }
                    $this->quizRun($quizId, []); // the expired run is dropped: Start again (no attempt was used)
                    $this->json(409, $e->toArray() + ['expired' => true]);
                }
                $this->json(200, [
                    'ok' => true,
                    'status' => $result['status'],
                    'message' => $result['status'] === 'recorded' ? 'Quiz submitted' : 'This attempt was already submitted.',
                    'result' => $result['result'],
                    'html' => self::quizCard($result['card']),
                ]);
            } catch (\Plugin\Gamification\Infrastructure\GuardException $e) {
                $this->json($e->status(), $e->toArray());
            } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
                $this->json($e->status(), $e->toArray());
            } catch (\Throwable $e) {
                error_log('[Gamification] Quiz request failed: ' . $e->getMessage());
                $this->json(500, ['ok' => false, 'error' => 'Your quiz could not be saved. Please try again.']);
            }
        }
        $this->render('quizzes', $this->learnerContext('quizzes') + $this->quizService()->board($this->userId()) + ['csrfToken' => (string)\Util::getSignature()]);
    }

    private function quizService(): \Plugin\Gamification\Services\QuizAttemptService
    {
        return new \Plugin\Gamification\Services\QuizAttemptService(Db::current(), TerminologyService::current());
    }

    /**
     * The learner's current run of a quiz, kept in the session (server-side,
     * per learner): reads it, or stores $run when given ([] drops it). The
     * service checks the run is this learner's, tenant's and quiz's.
     */
    private function quizRun(int $quizId, ?array $run = null): ?array
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $runs = $session->get('gmf_quiz_runs');
        $runs = is_array($runs) ? $runs : [];
        $key = $this->userId() . ':' . $quizId;
        if ($run !== null) {
            $runs[$key] = $run;
            $session->set('gmf_quiz_runs', array_slice($runs, -20, null, true));
            $session->save();
            return $run;
        }
        return is_array($runs[$key] ?? null) ? $runs[$key] : null;
    }

    /** One quiz card, rendered by the same partial as the page. */
    private static function quizCard(array $card): string
    {
        require_once _plugins_ . '/Gamification/Features/appLms/views/gamification/partials/_quiz-card.php';
        ob_start();
        try {
            gmf_quiz_card($card);
        } finally {
            $html = (string)ob_get_clean();
        }
        return $html;
    }

    public function activity()
    {
        // The signed-in learner's own activity (M8a), filtered, searched and paged in the database.
        $query = [
            'filter' => \Tangerine365\lib\Get::req('filter', DOTY_ALPHANUM, 'all'),
            'q' => \Tangerine365\lib\Get::req('q', DOTY_STRING, ''),
            'limit' => \Tangerine365\lib\Get::req('limit', DOTY_INT, \Plugin\Gamification\Services\ActivityService::PAGE_SIZE),
        ];
        $this->render('activity', $this->learnerContext('activity') + (new \Plugin\Gamification\Services\ActivityService(Db::current(), TerminologyService::current()))->page($this->userId(), $query));
    }

    /**
     * Notifications (plan §14): POST only, CSRF-checked, for the signed-in
     * learner's own queued celebrations in this tenant (NotificationService).
     * Each call claims what it returns, so a toast is delivered once even
     * with several tabs open. Polled by gamification-learner.js.
     */
    public function notifications()
    {
        try {
            \Plugin\Gamification\Infrastructure\RequestGuard::current()->learnerWrite();
            $toasts = (new \Plugin\Gamification\Services\NotificationService(Db::current(), SettingsService::current(), TerminologyService::current()))->deliver($this->userId(), null, $this->announceDue());
            $this->json(200, ['ok' => true, 'toasts' => $toasts]);
        } catch (\Plugin\Gamification\Infrastructure\GuardException $e) {
            $this->json($e->status(), $e->toArray());
        } catch (\Throwable $e) {
            error_log('[Gamification] Notification delivery failed: ' . get_class($e) . ': ' . $e->getMessage());
            $this->json(500, ['ok' => false, 'toasts' => []]);
        }
    }

    /**
     * Whether this poll should also look for new challenges, polls, quizzes and
     * achievements: at most once every ANNOUNCE_EVERY_SECONDS per session (the
     * check reads the learner's boards, so it is not run on every 30 s poll).
     */
    private function announceDue(): bool
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $last = (int)$session->get('gmf_announce_at');
        if (time() - $last < self::ANNOUNCE_EVERY_SECONDS) {
            return false;
        }
        $session->set('gmf_announce_at', time());
        $session->save();
        return true;
    }

    private function learnerContext(string $active): array
    {
        return ['active' => $active];
    }
}
