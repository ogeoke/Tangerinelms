<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\Gamification\Infrastructure\TenantScopeException;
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

    public function hub()
    {
        $this->render('hub', $this->learnerContext('hub') + GamificationMockData::learnerHub());
    }

    public function achievements()
    {
        $this->render('achievements', $this->learnerContext('achievements') + ['achievements' => GamificationMockData::achievements()]);
    }

    public function badges()
    {
        $this->render('badges', $this->learnerContext('badges') + GamificationMockData::learnerBadgeGallery());
    }

    public function challenges()
    {
        $this->render('challenges', $this->learnerContext('challenges') + GamificationMockData::learnerChallengeBoard());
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
