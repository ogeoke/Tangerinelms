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
        $learner = GamificationMockData::currentLearner();
        $this->render('hub', $this->learnerContext('hub') + [
            'learner' => $learner,
            'activity' => array_slice(GamificationMockData::activity(), 0, 5),
            'challenges' => array_values(array_filter(GamificationMockData::challenges(), static fn($c) => $c['status'] === 'Active')),
            'leaderboard' => array_slice(GamificationMockData::leaderboard(), 0, 3),
            'streakWeek' => GamificationMockData::streakWeek(),
            'badges' => array_slice(array_values(array_filter(GamificationMockData::learnerBadges(), static fn($b) => $b['earned'])), 0, 4),
        ]);
    }

    public function achievements()
    {
        $this->render('achievements', $this->learnerContext('achievements') + ['achievements' => GamificationMockData::achievements()]);
    }

    public function badges()
    {
        $this->render('badges', $this->learnerContext('badges') + ['badges' => GamificationMockData::learnerBadges()]);
    }

    public function challenges()
    {
        $this->render('challenges', $this->learnerContext('challenges') + ['challenges' => GamificationMockData::challenges()]);
    }

    public function leaderboard()
    {
        $this->render('leaderboard', $this->learnerContext('leaderboard') + ['leaderboard' => GamificationMockData::leaderboard(), 'learner' => GamificationMockData::currentLearner()]);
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
