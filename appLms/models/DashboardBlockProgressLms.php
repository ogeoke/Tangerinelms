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
 * Class DashboardBlockProgressLms.
 *
 * "My progress": courses in progress, completed, subscribed and the hours of this week, as four coloured tiles. It adds nothing to what the learner already
 * sees in the course chart block; it shows the same figures at a glance. The block is offered in the Dashboard settings (Add block); no existing dashboard shows it
 * until an administrator adds it.
 */
class DashboardBlockProgressLms extends DashboardBlockLms
{
    /** the course status of a subscription */
    public const STATUS_SUBSCRIBED = 0;
    public const STATUS_IN_PROGRESS = 1;
    public const STATUS_COMPLETED = 2;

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
        $data['progress'] = $this->getProgress();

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
        return '#';
    }

    public function getRegisteredActions()
    {
        return [];
    }

    private function getProgress(): array
    {
        $progress = ['inProgress' => 0, 'completed' => 0, 'subscribed' => 0, 'weekTime' => ''];

        $subscribeManager = new CourseSubscribe_Manager();
        $query = getQuery('DashboardBlockCourseAttendanceGraphLms', 'getCourseInfo', ['subscribeManager' => $subscribeManager->getSubscribeUserTable()]);
        $result = sql_query($query);
        foreach ($result ?: [] as $row) {
            switch ((int) $row['status']) {
                case self::STATUS_IN_PROGRESS:
                    $progress['inProgress'] += (int) $row['cnt'];
                    break;
                case self::STATUS_COMPLETED:
                    $progress['completed'] += (int) $row['cnt'];
                    break;
                case self::STATUS_SUBSCRIBED:
                    $progress['subscribed'] += (int) $row['cnt'];
                    break;
            }
        }

        $week = function_exists('getWeeklyTimeChartData') ? getWeeklyTimeChartData() : [];
        $progress['weekTime'] = (string) ($week['total_time'] ?? '');

        return $progress;
    }
}