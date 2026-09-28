<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\Gamification\Support\GamificationMockData;

class GamificationLmsController extends LmsController
{
    public $name = 'gamification';

    public function init()
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous() || \FormaLms\lib\Get::sett('Enable_Gamification', 'on') !== 'on' || !checkPerm('view', true, 'gamification')) {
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
        $this->render('polls', $this->learnerContext('polls') + ['polls' => GamificationMockData::polls()]);
    }

    public function quizzes()
    {
        $this->render('quizzes', $this->learnerContext('quizzes') + ['quizzes' => GamificationMockData::quizzes()]);
    }

    public function activity()
    {
        $this->render('activity', $this->learnerContext('activity') + ['activity' => GamificationMockData::activity()]);
    }

    private function learnerContext(string $active): array
    {
        return ['active' => $active];
    }
}
