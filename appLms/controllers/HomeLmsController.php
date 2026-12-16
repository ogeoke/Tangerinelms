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

        // supervisors' picks first; every other source skips the courses already suggested above it
        $recommended_by_supervisors = [];
        $pg = new \PluginManager('coursereco');
        if ($pg::is_plugin_active("Coursereco")) {
            $controller = $pg::get_feature('alms', 'coursereco');
            $recommended_by_supervisors = $controller->getUserRecommendations();
        }
        $shown = array_keys($recommended_by_supervisors['courselist'] ?? []);
        $recommended_by_profile = $elearningController->getRecommendedCourses('profile', $shown);
        $shown = array_merge($shown, array_keys($recommended_by_profile['courselist'] ?? []));
        $recommended_based_on_enrollment = $elearningController->getRecommendedCourses('enrollment', $shown);
        $shown = array_merge($shown, array_keys($recommended_based_on_enrollment['courselist'] ?? []));
        $recommended_based_on_completed = $elearningController->getRecommendedCourses('completed', $shown);
        $shown = array_merge($shown, array_keys($recommended_based_on_completed['courselist'] ?? []));
        // skills, interests and career goals from the learner's CV profile
        $recommended_based_on_profile = $elearningController->getProfileRecommendedCourses();
        // a fuller row when it is the only suggestion
        $recommended_based_on_subscribed_users = $elearningController->getRecommendedCourses('subscribed_users', $shown, $shown ? 4 : 8);

        // the category pill over the card image, as on My Courses
        require_once _lms_ . '/lib/lib.onegov_learner.php';
        $sections = [&$recommended_by_supervisors, &$recommended_by_profile, &$recommended_based_on_enrollment, &$recommended_based_on_completed, &$recommended_based_on_subscribed_users];
        $categories = OneGovLearner::categoryNames(array_merge(
            array_column((array) $recentlyViewedCourses, 'idCategory'),
            ...array_map(static fn ($section) => array_column($section['courselist'] ?? [], 'idCategory'), $sections)
        ));
        $withCategory = static function (array $courses) use ($categories) {
            foreach ($courses as $k => $course) {
                $courses[$k]['og_category'] = $categories[(int) ($course['idCategory'] ?? 0)] ?? '';
            }

            return $courses;
        };
        $recentlyViewedCourses = $withCategory((array) $recentlyViewedCourses);
        foreach ($sections as &$section) {
            if (!empty($section['courselist'])) {
                $section['courselist'] = $withCategory($section['courselist']);
            }
        }
        unset($section, $sections);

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
            'recommended_by_supervisors' => $recommended_by_supervisors,
            'recommended_by_profile' => $recommended_by_profile,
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
