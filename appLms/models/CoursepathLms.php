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

class CoursepathLms extends Model
{
    protected $_t_order = false;

    public function __construct()
    {
        parent::__construct();
    }

    public function getCoursepath($id_user, $conditions = '', $filter_status = '')
    {
        // Check if $conditions is an array and build the additional condition string
        if (!is_array($conditions) || empty($conditions)) {
            $add_cond = '';
        } else {
            $add_cond = ' AND ' . implode(' AND ', $conditions);
        }

        // Query to fetch all selected paths in which the user is enrolled
        $query = 'SELECT cp.id_path, cp.path_code, cp.path_name, cp.path_descr, cpu.course_completed'
            . ' FROM %lms_coursepath AS cp '
            . ' JOIN %lms_coursepath_user AS cpu ON cpu.id_path = cp.id_path'
            . ' WHERE idUser = ' . (int) $id_user
            . ' ' . $add_cond
            . ' ORDER BY cp.path_name';
        $result = sql_query($query);

        $res = [];
        while ($row = sql_fetch_assoc($result)) {
            $res[$row['id_path']] = $row;
        }

        // Check if $res is empty before proceeding
        if (empty($res)) {
            return $res;
        }

        // Query to count the number of courses completed for each selected path
        require_once _lms_ . '/lib/lib.course.php';
        $query = 'SELECT cp.id_path, COUNT(*) '
            . ' FROM %lms_coursepath AS cp '
            . ' JOIN %lms_coursepath_courses AS cpc ON cp.id_path = cpc.id_path '
            . ' JOIN %lms_coursepath_user AS cpu ON cpu.id_path = cp.id_path '
            . ' JOIN %lms_courseuser AS cu ON cpc.id_item = cu.idCourse AND cpu.idUser = cu.idUser'
            . ' WHERE cu.status = ' . _CUS_END
            . ' AND cu.idUser = ' . (int) $id_user
            . ' ' . $add_cond
            . ' GROUP BY cp.id_path';
        $qres = sql_query($query);
        while (list($id_path, $count) = sql_fetch_row($qres)) {
            if (isset($res[$id_path])) {
                $res[$id_path]['course_completed'] = $count;
            }
        }

        // Query to fetch the number of courses in each path
        $query_num_coursepath = 'SELECT id_path, COUNT(*) as courses'
            . ' FROM %lms_coursepath_courses'
            . ' WHERE id_path IN (' . implode(',', array_keys($res)) . ')'
            . ' GROUP BY id_path';
        $result = sql_query($query_num_coursepath);
        while ($o = sql_fetch_object($result)) {
            $res[$o->id_path]['coursepath_courses'] = $o->courses;
            $res[$o->id_path]['percentage'] = ($res[$o->id_path]['course_completed'] == 0 ? 0 : round(($res[$o->id_path]['course_completed'] / $o->courses) * 100, 0));

            // Apply filter based on completion status
            switch ($filter_status) {
                case '0':
                    if ($res[$o->id_path]['percentage'] > 0) {
                        unset($res[$o->id_path]);
                    }
                    break;
                case '1':
                    if ($res[$o->id_path]['percentage'] == 0 || $res[$o->id_path]['percentage'] == 100) {
                        unset($res[$o->id_path]);
                    }
                    break;
                case '2':
                    if ($res[$o->id_path]['percentage'] != 100) {
                        unset($res[$o->id_path]);
                    }
                    break;
            }
        }

        return $res;
    }


    public function getCoursepathCourseDetails($array_coursepath = [], $id_user = false)
    {
        $id_user = isset($id_user) && $id_user ? (int) $id_user : \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst();
        $courseUserCondition = 'cu.idUser = ' . (int) $id_user;

        $coursePathCondition = is_array($array_coursepath) && !empty($array_coursepath)
            ? 'cpc.id_path IN (' . implode(',', $array_coursepath) . ')'
            : '1 = 0'; // This ensures the WHERE clause always evaluates to false if $array_coursepath is not valid.

        $query = 'SELECT c.idCourse, c.name, c.course_type, c.course_edition, cu.status, cpc.prerequisites, cpc.id_path, cpc.sequence'
            . ' FROM %lms_course AS c'
            . ' JOIN %lms_courseuser AS cu ON (c.idCourse = cu.idCourse AND ' . $courseUserCondition . ')'
            . ' JOIN %lms_coursepath_courses AS cpc ON c.idCourse = cpc.id_item'
            . ' WHERE ' . $coursePathCondition
            . ' GROUP BY cpc.id_path, c.idCourse, c.name, c.course_type, c.course_edition, cu.status, cpc.prerequisites, cpc.sequence'
            . ' ORDER BY cpc.id_path, cpc.sequence';


        $result = sql_query($query);
        $res = [];

        while ($row = sql_fetch_assoc($result)) {
            $res[$row['id_path']][$row['idCourse']] = $row;
        }

        return $res;
    }

    /**
        TO DO: trying to get only the  available status for the user
     */
    public function getFilterStatusLearningPath($id_user)
    {
        $output['all'] = Lang::t('_ALL', 'standard');
        $output[0] = Lang::t('_NEW', 'standard');
        $output[1] = Lang::t('_USER_STATUS_BEGIN', 'standard');
        $output[2] = Lang::t('_COMPLETED', 'standard');

        return $output;
    }

    public function getFilterYears($id_user)
    {
        $output = [0 => Lang::t('_ALL_YEARS', 'course')];
        $db = \Tangerine365\db\DbConn::getInstance();

        $query = 'SELECT DISTINCT YEAR(date_assign) AS inscr_year '
            . ' FROM %lms_coursepath_user AS cu '
            . ' WHERE cu.idUser = ' . (int) $id_user
            . ' ORDER BY inscr_year ASC';

        $res = $db->query($query);
        if ($res && $db->num_rows($res) > 0) {
            while (list($inscr_year) = $db->fetch_row($res)) {
                if ($inscr_year == 0) {
                    $output['no-data'] = Lang::t('_NO_COURSE_DATA', 'course');
                } else {
                    $output[$inscr_year] = $inscr_year;
                }
            }
        }

        return $output;
    }
}
