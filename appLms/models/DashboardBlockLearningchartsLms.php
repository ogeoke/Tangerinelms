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
require_once \Tangerine365\lib\Tangerine365::include(_lms_ . '/lib/', 'lib.subscribe.php');

/**
 * Class DashboardBlockLearningchartsLms.
 *
 * "My learning charts": three small charts about the learner: the hours of this week (per day), the courses by status (completed, in progress, subscribed) and the test results
 * over time (the last 8 finished tests, as a percentage of the maximum score of each test). The charts are drawn by ApexCharts, which the learner dashboard loads, in the colours of
 * the theme. The block only reads.
 */
class DashboardBlockLearningchartsLms extends DashboardBlockLms
{
    public const MAX_TESTS = 8;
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

    public function getViewData()
    {
        $data = $this->getCommonViewData();
        $data['charts'] = $this->getCharts();

        return $data;
    }

    public function getLink()
    {
        return 'index.php?r=lms/mycourses/show';
    }

    private function getCharts(): array
    {
        $idUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        // hours per day of this week
        $week = function_exists('getWeeklyTimeChartData') ? getWeeklyTimeChartData() : [];
        $hours = [
            'labels' => $week['categories'] ?? [],
            'values' => array_map('floatval', $week['series'][0]['data'] ?? []),
            'total' => (string) ($week['total_time'] ?? ''),
        ];

        // courses by status
        $status = ['completed' => 0, 'inProgress' => 0, 'subscribed' => 0];
        $subscribeManager = new CourseSubscribe_Manager();
        $query = getQuery('DashboardBlockCourseAttendanceGraphLms', 'getCourseInfo', ['subscribeManager' => $subscribeManager->getSubscribeUserTable()]);
        foreach (sql_query($query) ?: [] as $row) {
            switch ((int) $row['status']) {
                case 0:
                    $status['subscribed'] += (int) $row['cnt'];
                    break;
                case 1:
                    $status['inProgress'] += (int) $row['cnt'];
                    break;
                case 2:
                    $status['completed'] += (int) $row['cnt'];
                    break;
            }
        }

        // the last finished tests, as a percentage of the maximum score of the test (a test without a maximum counts its score as it is)
        $tests = [];
        if ($idUser > 0) {
            $query = 'SELECT tt.score AS score, t.score_max AS score_max, tt.date_end_attempt AS ended '
                . 'FROM %lms_testtrack AS tt JOIN %lms_test AS t ON (t.idTest = tt.idTest) '
                . "WHERE tt.idUser = $idUser AND tt.score IS NOT NULL AND tt.score_status = 'valid' AND tt.date_end_attempt IS NOT NULL "
                . 'ORDER BY tt.date_end_attempt DESC';
            foreach (sql_query($query) ?: [] as $row) {
                $max = (float) $row['score_max'];
                $percent = $max > 0 ? (float) $row['score'] / $max * 100 : (float) $row['score'];
                $tests[] = ['label' => (new DateTimeImmutable((string) $row['ended']))->format('j M y'), 'value' => (int) round(max(0, min(100, $percent)))];
                if (count($tests) >= self::MAX_TESTS) {
                    break;
                }
            }
            $tests = array_reverse($tests);
        }

        return [
            'hours' => $hours,
            'status' => $status,
            'tests' => $tests,
            'ids' => 'lc' . $this->getOrder() . substr(md5(uniqid('', true)), 0, 6),
            'labels' => [
                'hoursTitle' => Lang::t('_DASHBOARD_CHART_HOURS', 'dashboard'),
                'statusTitle' => Lang::t('_DASHBOARD_CHART_STATUS', 'dashboard'),
                'testsTitle' => Lang::t('_DASHBOARD_CHART_TESTS', 'dashboard'),
                'hoursName' => Lang::t('_DASHBOARD_CHART_HOURS_NAME', 'dashboard'),
                'completed' => Lang::t('_DASHBOARD_PROGRESS_COMPLETED', 'dashboard'),
                'inProgress' => Lang::t('_DASHBOARD_PROGRESS_IN_PROGRESS', 'dashboard'),
                'subscribed' => Lang::t('_DASHBOARD_PROGRESS_SUBSCRIBED', 'dashboard'),
                'testsName' => Lang::t('_DASHBOARD_CHART_TESTS_NAME', 'dashboard'),
                'noTests' => Lang::t('_DASHBOARD_CHART_NO_TESTS', 'dashboard'),
                'latest' => Lang::t('_DASHBOARD_CHART_LATEST', 'dashboard'),
                'courses' => Lang::t('_DASHBOARD_CHART_COURSES', 'dashboard'),
            ],
        ];
    }
}