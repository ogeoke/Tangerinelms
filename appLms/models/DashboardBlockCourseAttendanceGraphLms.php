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
 * Class DashboardBlockAnnouncementsLms.
 */
class DashboardBlockCourseAttendanceGraphLms extends DashboardBlockLms
{
    protected CourseSubscribe_Manager $subscribeManager;

    public const COLORS = [
            -2 => 'FAD5A5', //Waiting
            -1 => 'FAEBD7', //Confirmed
            0 => '3CAAD1', //Subscribed
            1 => 'D6AB3D', //started
            2 => '60B567', //completed
            3 => 'F5F5DC', //suspended
            4 => '669900', //overbooking
        ];

    public function __construct($jsonConfig)
    {
        $this->subscribeManager = new CourseSubscribe_Manager();

        parent::__construct($jsonConfig);
    }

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
        $data['coursesInfo'] = $this->getCourseInfo();

        return $data;
    }

    /**
     * @return string
     */
    public function getViewPath()
    {
        return $this->viewPath;
    }

    /**
     * @return string
     */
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

    private function getCourseInfo()
    {
        $result = [];
        $defaultLabels = $this->subscribeManager->getUserStatus();

        $params = [
          'subscribeManager'=> $this->subscribeManager->getSubscribeUserTable()
        ];
        $query = getQuery("DashboardBlockCourseAttendanceGraphLms", "getCourseInfo", $params);
        $resultQuery = sql_query($query);

        $result['total'] = 0;
        $result['waiting'] = 0;
        // a learner with no courses still gets arrays: a null series breaks the chart (ApexCharts throws on every resize)
        $result['data'] = $result['labels'] = $result['colors'] = [];
        foreach ($resultQuery as $data) {
            // Waiting users are not enrolled yet. They keep their slice but stay out of the total, which matches the Total Courses card.
            if ((int) $data['status'] === _CUS_WAITING_LIST) {
                $result['waiting'] += (int) $data['cnt'];
            } else {
                $result['total'] += (int) $data['cnt'];
            }
            $result['data'][] = (int) $data['cnt'];
            $result['labels'][] = $defaultLabels[$data['status']];
            $result['colors'][] = '#' . self::COLORS[$data['status']];
        }

        $result['time_spent_data'] = getWeeklyTimeChartData();

        return $result;
    }

    private function findEnrolledCourses()
    {
    }

    private function getUserCoursePathCourses($id_user)
    {
        require_once _lms_ . '/lib/lib.coursepath.php';
        $cp_man = new Coursepath_Manager();
        $output = [];
        $cp_list = $cp_man->getUserSubscriptionsInfo($id_user);
        if (!empty($cp_list)) {
            $cp_list = array_keys($cp_list);
            $output = $cp_man->getAllCourses($cp_list);
        }

        return $output;
    }


}
