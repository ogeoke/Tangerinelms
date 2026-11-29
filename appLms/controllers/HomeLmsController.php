<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class HomeLmsController extends LmsController
{
    public $name = 'home';

    public function show()
    {
        require_once _base_ . '/lib/lib.navbar.php';
        require_once _lms_ . '/lib/lib.middlearea.php';

        $title = 'Home';

        $elearningController = new ElearningLmsController();
        $recentlyViewedCourses = $elearningController->getRecentlyViewedCourses();
        $recommended_based_on_enrollment = $elearningController->getRecommendedCourses();
        $recommended_based_on_completed = $elearningController->getRecommendedCourses('completed');
        $recommended_based_on_profile = $elearningController->getProfileRecommendedCourses();
        $recommended_based_on_subscribed_users = [];

        $recommended_based_on_enrollment_count = isset($recommended_based_on_enrollment['courselist']) ? count($recommended_based_on_enrollment['courselist']) : 0;
        $recommended_based_on_completed_count = isset($recommended_based_on_completed['courselist']) ? count($recommended_based_on_completed['courselist']) : 0;
        $recommended_based_on_profile_count = count($recommended_based_on_profile['courselist']);

        if($recommended_based_on_enrollment_count <= 0 && $recommended_based_on_completed_count <= 0 && $recommended_based_on_profile_count <= 0){
            $recommended_based_on_subscribed_users = $elearningController->getRecommendedCourses('subscribed_users');
        }
        
        //get recommendations by supervisor
        $recommended_by_supervisors = [];
        $pg = new \PluginManager('coursereco');
        if ($pg::is_plugin_active("Coursereco")) {
            $controller = $pg::get_feature('alms', 'coursereco');
            $recommended_by_supervisors = $controller->getUserRecommendations();
        }

        $param = [
            'activetab' => 'home'
        ];

        logOutOfCourse();

        $this->render('_tabs', $param);

        $this->render('home-content', [
            'title' => $title,
            'recentlyViewedCourses' => $recentlyViewedCourses,
            'recommended_based_on_profile' => $recommended_based_on_profile,
            'recommended_based_on_enrollment' => $recommended_based_on_enrollment,
            'recommended_based_on_completed' => $recommended_based_on_completed,
            'recommended_based_on_subscribed_users' => $recommended_based_on_subscribed_users,
            'recommended_by_supervisors' => $recommended_by_supervisors
        ]);
    }

    public function welcome()
    {
        require_once _base_ . '/lib/lib.navbar.php';
        require_once _lms_ . '/lib/lib.middlearea.php';

        $title = '';
        $content = '';
        $query_home = "SELECT title, description FROM %lms_webpages where publish=1 and in_home = 1 AND language = '" . Lang::getDefault() . "' LIMIT 1";
        $re_home = sql_query($query_home);
        list($title, $content) = sql_fetch_row($re_home);

        $param = [
            'activetab' => 'welcome'
        ];

        logOutOfCourse();

        $this->render('_tabs', $param);

        $this->render('welcome-content', [
            'title' => $title,
            'content' => $content,
            // set once an admin saves Contents > Welcome Page; until then the home web page above is shown
            'welcome' => \Tangerine365\lib\Welcome\WelcomeContent::forLearner(),
        ]);
    }
}
