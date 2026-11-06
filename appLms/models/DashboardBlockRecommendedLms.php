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
/**
 * Class DashboardBlockRecommendedLms.
 *
 * "Recommended for you": a few courses for the learner, from the same sources as the Home page of the learner, in this order: the courses a supervisor recommended (plugin Course
 * Recommendation), the courses that match the learner's profile (skills to develop, interests and goals, when the platform has them), the courses like those the learner is taking or has
 * completed, and, when none of these gives anything, the courses most learners subscribe to. Every card shows the name, the kind of course and why it is recommended, and the block
 * opens the Home page of the learner where a course can be started. The block only reads.
 */
class DashboardBlockRecommendedLms extends DashboardBlockLms
{
    public const DEFAULT_MAX_COURSES = 3;
    public function parseConfig($jsonConfig)
    {
        $this->parseBaseConfig($jsonConfig);
    }

    public function getAvailableTypesForBlock()
    {
        return self::ALLOWED_TYPES;
    }

    public function getViewPath()
    {
        return $this->viewPath;
    }

    public function getViewFile()
    {
        return $this->viewFile;
    }

    public function getRegisteredActions()
    {
        return [];
    }

    public function getForm()
    {
        $form = parent::getForm();

        $form[] = DashboardBlockForm::getFormItem($this, 'max_courses_number', DashboardBlockForm::FORM_TYPE_NUMBER, false);

        return $form;
    }

    public function getViewData()
    {
        $data = $this->getCommonViewData();
        $data['recommended'] = ['items' => $this->getItems()];

        return $data;
    }

    public function getLink()
    {
        return 'index.php?r=lms/home/show';
    }

    private function getItems(): array
    {
        $max = (int) (($this->data ?? [])['max_courses_number'] ?? self::DEFAULT_MAX_COURSES);
        $max = $max > 0 ? min($max, 6) : self::DEFAULT_MAX_COURSES;

        $items = [];
        $seen = [];
        $add = function (array $courses, string $kind, string $reason) use (&$items, &$seen, $max): void {
            foreach ($courses as $course) {
                if (count($items) >= $max) {
                    return;
                }
                $id = (int) ($course['idCourse'] ?? 0);
                $nameKey = 'n:' . mb_strtolower(trim((string) ($course['name'] ?? '')));
                if ($id <= 0 || isset($seen[$id]) || isset($seen[$nameKey])) {
                    continue; // the same course, or a course of the same name, is shown once
                }
                $seen[$id] = true;
                $seen[$nameKey] = true;
                $items[] = [
                    'id' => $id,
                    'name' => stripslashes((string) ($course['name'] ?? '')),
                    'type' => (string) ($course['course_type'] ?? ''),
                    'kind' => $kind,
                    'reason' => (string) ($course['recommend_reason'] ?? $reason),
                ];
            }
        };

        try {
            // a supervisor recommended it
            $plugins = new \PluginManager('coursereco');
            if ($plugins::is_plugin_active('Coursereco')) {
                $controller = $plugins::get_feature('alms', 'coursereco');
                $add(array_values($controller->getUserRecommendations()['courselist'] ?? []), 'supervisor', Lang::t('_DASHBOARD_REC_SUPERVISOR', 'dashboard'));
            }
        } catch (\Throwable $e) {
            // a source that does not answer is left out
        }

        try {
            $elearning = new ElearningLmsController();
            if (count($items) < $max && method_exists($elearning, 'getProfileRecommendedCourses')) {
                $add($elearning->getProfileRecommendedCourses($max)['courselist'] ?? [], 'profile', Lang::t('_DASHBOARD_REC_PROFILE', 'dashboard'));
            }
            if (count($items) < $max) {
                $byEnrollment = $elearning->getRecommendedCourses();
                $because = !empty($byEnrollment['recommend_by_course_name']) ? str_replace('[course]', (string) $byEnrollment['recommend_by_course_name'], Lang::t('_DASHBOARD_REC_ENROLLED', 'dashboard')) : Lang::t('_DASHBOARD_REC_LIKE', 'dashboard');
                $add($byEnrollment['courselist'] ?? [], 'similar', $because);
            }
            if (count($items) < $max) {
                $byCompleted = $elearning->getRecommendedCourses('completed');
                $because = !empty($byCompleted['recommend_by_course_name']) ? str_replace('[course]', (string) $byCompleted['recommend_by_course_name'], Lang::t('_DASHBOARD_REC_COMPLETED', 'dashboard')) : Lang::t('_DASHBOARD_REC_LIKE', 'dashboard');
                $add($byCompleted['courselist'] ?? [], 'similar', $because);
            }
            if (!$items) {
                $add($elearning->getRecommendedCourses('subscribed_users')['courselist'] ?? [], 'popular', Lang::t('_DASHBOARD_REC_POPULAR', 'dashboard'));
            }
        } catch (\Throwable $e) {
            // the Home page of the learner does the same: recommendations are a bonus
        }

        return $this->addPictures($items);
    }

    /** The picture and the short description of each course, as the course cards of the site show them. */
    private function addPictures(array $items): array
    {
        $ids = array_filter(array_map(static fn ($item) => (int) $item['id'], $items));
        $rows = [];
        if ($ids) {
            $result = sql_query('SELECT idCourse, img_course, box_description, description FROM %lms_course WHERE idCourse IN (' . implode(',', $ids) . ')');
            while ($result && ($row = sql_fetch_assoc($result))) {
                $rows[(int) $row['idCourse']] = $row;
            }
        }
        $path = $GLOBALS['where_files_relative'] . '/appLms/' . \Tangerine365\lib\Get::sett('pathcourse') . '/';
        foreach ($items as &$item) {
            $row = $rows[$item['id']] ?? [];
            // the same picture as the course boxes of the site: the course picture when its file exists, else the "no logo" picture of the theme
            $file = (string) ($row['img_course'] ?? '');
            $item['img'] = $file !== '' && is_file($path . $file) ? $path . $file : \Tangerine365\lib\Get::tmpl_path() . 'images/course/course_nologo.png';
            $text = trim(strip_tags((string) (!empty($row['box_description']) ? $row['box_description'] : ($row['description'] ?? ''))));
            $item['summary'] = mb_strlen($text) > 110 ? mb_substr($text, 0, 107) . '...' : $text;
        }
        unset($item);

        return $items;
    }
}