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
 * Class DashboardBlockContinuelearningLms.
 *
 * "Continue learning": one large card for the e-learning course the learner has been in most recently (a course in progress), with its progress and a Continue button
 * that opens it. The progress is the one of the My Courses page. A learner without a course in progress sees a short invitation to the catalogue.
 */
class DashboardBlockContinuelearningLms extends DashboardBlockLms
{
    public function parseConfig($jsonConfig)
    {
        $this->parseBaseConfig($jsonConfig);
    }

    public function getAvailableTypesForBlock()
    {
        return self::ALLOWED_TYPES;
    }

    public function getViewData()
    {
        $data = $this->getCommonViewData();
        $data['course'] = self::getLatestCourse();

        return $data;
    }

    public function getViewPath()
    {
        return $this->viewPath;
    }

    public function getViewFile()
    {
        return $this->viewFile;
    }

    public function getLink()
    {
        return 'index.php?r=lms/mycourses/show';
    }

    public function getRegisteredActions()
    {
        return [];
    }

    /** The course in progress the learner was in last, or an empty array. */
    public static function getLatestCourse(): array
    {
        $idUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();
        if ($idUser <= 0) {
            return [];
        }

        $query = 'SELECT c.idCourse AS id_course, c.name AS name, cu.date_first_access AS first_access, '
            . '(SELECT MAX(ts.lastTime) FROM %lms_tracksession AS ts WHERE ts.idCourse = c.idCourse AND ts.idUser = cu.idUser) AS last_time '
            . 'FROM %lms_course AS c JOIN %lms_courseuser AS cu ON (c.idCourse = cu.idCourse) '
            . "WHERE cu.idUser = $idUser AND cu.waiting = 0 AND cu.status = 1 AND c.status IN (1,2) AND c.course_type = 'elearning' "
            . 'ORDER BY last_time DESC, cu.date_first_access DESC';
        $result = sql_query($query);
        if (!$result) {
            return [];
        }
        $row = sql_fetch_assoc($result);
        if (!$row) {
            return [];
        }

        $percent = 0;
        try {
            $stats = (new CourseAlms())->getCourseCompletedPercentage((int) $row['id_course'], $idUser);
            $percent = (int) round((float) ($stats['complete_percentage'] ?? 0));
        } catch (\Throwable $e) {
            $percent = 0;
        }

        $seen = !empty($row['last_time']) ? $row['last_time'] : $row['first_access'];
        $lastVisit = '';
        if (!empty($seen) && strtotime((string) $seen) > 0) {
            $lastVisit = str_replace('[when]', mb_strtolower(Format::dateDistance($seen) . ' ' . Lang::t('_DASHBOARD_AGO', 'dashboard')), Lang::t('_DASHBOARD_LAST_VISIT', 'dashboard'));
        }

        return [
            'name' => stripslashes((string) $row['name']),
            'percent' => max(0, min(100, $percent)),
            'lastVisit' => $lastVisit,
            'url' => 'index.php?modname=course&op=aula&idCourse=' . (int) $row['id_course'],
        ];
    }
}