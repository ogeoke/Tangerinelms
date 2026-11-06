<?php

namespace Tangerine365\db\queries\mssql;

class Report_UserQuery
{
    public static function get_course_query($params = [])
    {
        extract($params, EXTR_SKIP);
        $tenant_id = isset($tenant_id) ? intval($tenant_id) : null;
        $query_order_by = 'u.userid, c.code';
        switch ($order_by) {
            case 'firstname':
                $query_order_by = 'u.firstname ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'lastname':
                $query_order_by = 'u.lastname ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'email':
                $query_order_by = 'u.email ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'course_code':
                $query_order_by = 'c.code ' . $_dir . ', u.userid ' . $_dir . '';
                break;
            case 'course_name':
                $query_order_by = 'c.name ' . $_dir . ', c.code ' . $_dir . ', u.userid ' . $_dir . '';
                break;
            case 'status':
                $query_order_by = 'cu.[status] ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'level':
                $query_order_by = 'cu.level ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'date_subscription':
                $query_order_by = 'cu.date_inscr ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'date_first_access':
                $query_order_by = 'cu.date_first_access ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'date_last_access':
                $query_order_by = 'cu.date_last_access ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'date_complete':
                $query_order_by = 'cu.date_complete ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
        }

        $query_course_user = '';
        if ($show_classrooms_editions) {
            $query_course_user = 'SELECT cu.idUser, c.code, c.idCourse, c.idCategory, c.name, c.[status] AS course_status, cu.level, '
                . ' cu.[status], cu.date_inscr, cu.date_first_access, cu.date_complete, c.mediumTime, c.course_type, c.credits, '
                . ' u.userid, u.firstname, u.lastname, u.email, u.register_date, u.valid, '
                . ' d.id_date, du.date_subscription AS classroom_date_subscription, du.date_complete AS classroom_date_complete  '
                . ' FROM   %lms_courseuser AS cu
                JOIN %lms_course AS c ON cu.idCourse = c.idCourse
                JOIN %adm_user as u ON  cu.idUser = u.idst '
                . ' LEFT JOIN %lms_course_date AS d
                ON d.id_course = cu.idCourse
                JOIN %lms_course_date_user AS du ON d.id_date = du.id_date '
                . ' ON du.id_user = cu.idUser '
                . ' WHERE ' . $query_show_suspended . ' '
                . ($tenant_id !== null ? ' AND c.tenant_id = ' . $tenant_id . ' ' : '')
                . ($tenant_id !== null ? ' AND u.tenant_id = ' . $tenant_id . ' ' : '')
                . ($alluser > 0 ? '' : 'AND cu.idUser IN ( ' . implode(',', $user_selected) . ' ) ')
                . ($filter_allcourses ? '' : 'AND c.idCourse IN (' . implode(',', $filter_courseselection) . ') ')
                //if($start_time != '') $query_course_user .= " AND cu.date_inscr >= '".$start_time."' ";
                //if($end_time != '') $query_course_user .= " AND cu.date_inscr <= '".$end_time."' AND cu.level='3' ";
                . ' ORDER BY ' . $query_order_by;
        } else {
            $query_course_user = 'SELECT cu.idUser, c.code, c.idCourse, c.idCategory, c.name, c.[status] AS course_status, cu.level, '
                . ' cu.[status], cu.date_inscr, cu.date_first_access, cu.date_complete, c.mediumTime, c.course_type, c.credits, '
                . ' u.userid, u.firstname, u.lastname, u.email, u.register_date, u.valid '
                . ' FROM  %lms_courseuser AS cu JOIN %lms_course AS c
                ON cu.idCourse = c.idCourse
                JOIN %adm_user as u '
                . ' ON cu.idUser = u.idst'
                . ' WHERE ' . $query_show_suspended . ' '
                . ($tenant_id !== null ? ' AND c.tenant_id = ' . $tenant_id . ' ' : '')
                . ($tenant_id !== null ? ' AND u.tenant_id = ' . $tenant_id . ' ' : '')
                . ($alluser > 0 ? '' : 'AND cu.idUser IN ( ' . implode(',', $user_selected) . ' ) ')
                . ($filter_allcourses ? '' : 'AND c.idCourse IN (' . implode(',', $filter_courseselection) . ') ')
                . ' ORDER BY ' . $query_order_by;
        }

        return $query_course_user;

    }

    public static function get_course_query1($params = [])
    {
        extract($params, EXTR_SKIP);
        $tenant_id = isset($tenant_id) ? intval($tenant_id) : null;
        $query_order_by = 'u.userid, c.code';
        switch ($order_by) {
            case 'firstname':
                $query_order_by = 'u.firstname ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'lastname':
                $query_order_by = 'u.lastname ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'email':
                $query_order_by = 'u.email ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'course_code':
                $query_order_by = 'c.code ' . $_dir . ', u.userid ' . $_dir . '';
                break;
            case 'course_name':
                $query_order_by = 'c.name ' . $_dir . ', c.code ' . $_dir . ', u.userid ' . $_dir . '';
                break;
            case 'status':
                $query_order_by = 'cu.[status] ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'level':
                $query_order_by = 'cu.level ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'date_subscription':
                $query_order_by = 'cu.date_inscr ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'date_first_access':
                $query_order_by = 'cu.date_first_access ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'date_last_access':
                $query_order_by = 'cu.date_last_access ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
            case 'date_complete':
                $query_order_by = 'cu.date_complete ' . $_dir . ', u.userid ' . $_dir . ', c.code ' . $_dir . '';
                break;
        }

        $query_course_user = '';
        if ($show_classrooms_editions) {
            $query_course_user = 'SELECT cu.idUser, c.code, c.idCourse, c.idCategory, c.name, c.[status] AS course_status, cu.level, '
                . ' cu.[status], cu.date_inscr, cu.date_first_access, cu.date_complete, c.mediumTime, c.course_type, c.credits, '
                . ' u.userid, u.firstname, u.lastname, u.email, u.register_date, u.valid, '
                . ' d.id_date, du.date_subscription AS classroom_date_subscription, du.date_complete AS classroom_date_complete  '
                . ' FROM  ( %lms_courseuser AS cu JOIN %lms_course AS c JOIN %adm_user as u '
                . ' ON (cu.idCourse = c.idCourse AND cu.idUser = u.idst) ) '
                . ' LEFT JOIN (%lms_course_date AS d JOIN %lms_course_date_user AS du ON (d.id_date = du.id_date)) '
                . ' ON (d.id_course = cu.idCourse AND du.id_user = cu.idUser) '
                . ' WHERE ' . $query_show_suspended . ' '
                . ($tenant_id !== null ? ' AND c.tenant_id = ' . $tenant_id . ' ' : '')
                . ($tenant_id !== null ? ' AND u.tenant_id = ' . $tenant_id . ' ' : '')
                . (!empty($group_user) ? ' AND cu.idUser IN ( ' . implode(',', $group_user) . ' ) ' : ' AND 0 ')
                . ($filter_allcourses ? '' : 'AND c.idCourse IN (' . implode(',', $filter_courseselection) . ') ')
                //if($start_time != '') $query_course_user .= " AND cu.date_inscr >= '".$start_time."' ";
                //if($end_time != '') $query_course_user .= " AND cu.date_inscr <= '".$end_time."' AND cu.level='3' ";
                . ' ORDER BY ' . $query_order_by;
        } else {
            $query_course_user = 'SELECT cu.idUser, c.code, c.idCourse, c.idCategory, c.name, c.[status] AS course_status, cu.level, '
                . ' cu.[status], cu.date_inscr, cu.date_first_access, cu.date_complete, c.mediumTime, c.course_type, c.credits, '
                . ' u.userid, u.firstname, u.lastname, u.email, u.register_date, u.valid '
                . ' FROM  %lms_courseuser AS cu JOIN %lms_course AS c JOIN %adm_user as u '
                . ' ON (cu.idCourse = c.idCourse AND cu.idUser = u.idst) '
                . ' WHERE ' . $query_show_suspended . ' = 1 '
                . ($tenant_id !== null ? ' AND c.tenant_id = ' . $tenant_id . ' ' : '')
                . ($tenant_id !== null ? ' AND u.tenant_id = ' . $tenant_id . ' ' : '')
                . (!empty($group_user) ? ' AND cu.idUser IN ( ' . implode(',', $group_user) . ' ) ' : ' AND 0 ')
                . ($filter_allcourses ? '' : 'AND c.idCourse IN (' . implode(',', $filter_courseselection) . ') ')
                . ' ORDER BY ' . $query_order_by;
        }

        return $query_course_user;
    }

    public static function getPercLO($params = [])
    {
        extract($params, EXTR_SKIP);

        $query = "SELECT count(*) as tot_lo from learning_commontrack where idUser=" . $idUser . " AND idReference in (SELECT idOrg from learning_organization where idCourse=" . $idCourse . " ) AND [status] in ('completed','passed')";

        return $query;
    }

    public static function listLoCompleted($params = [])
    {
        extract($params, EXTR_SKIP);

        $query = 'SELECT title, last_complete from learning_organization,  learning_commontrack where  idOrg = idReference and idCourse=' . $id_course . ' and learning_commontrack.idUser=' . $id_user . " and learning_commontrack.[status] in ('completed', 'passed') order by last_complete";

        return $query;
    }

    public static function _get_delay_query($params = []){
        extract($params, EXTR_SKIP);
        $tenant_id = isset($tenant_id) ? intval($tenant_id) : null;
        $query_order_by = 'u.lastname, u.firstname, u.userid';
        switch ($order_by) {
            case 'firstname':
                $query_order_by = 'u.firstname ' . $_dir . ', u.userid ' . $_dir;
                break;
            case 'lastname':
                $query_order_by = 'u.lastname ' . $_dir . ', u.userid ' . $_dir;
                break;
            case 'email':
                $query_order_by = 'u.email ' . $_dir . ', u.userid ' . $_dir;
                break;
            case 'status':
                $query_order_by = 'cu.[status] ' . $_dir . ', u.userid ' . $_dir . ', u.lastname ' . $_dir;
                break;
            //case 'level': $query_order_by = "cu.level ".$_dir.", u.userid ".$_dir.", c.code ".$_dir.""; break;
            case 'date_subscription':
                $query_order_by = 'cu.date_inscr ' . $_dir . ', u.userid ' . $_dir . ', u.lastname ' . $_dir;
                break;
            case 'date_first_access':
                $query_order_by = 'cu.date_first_access ' . $_dir . ', u.userid ' . $_dir . ', u.lastname ' . $_dir;
                break;
            case 'date_last_access':
                $query_order_by = 'cu.date_last_access ' . $_dir . ', u.userid ' . $_dir . ', u.lastname ' . $_dir;
                break;
            case 'date_complete':
                $query_order_by = 'cu.date_complete ' . $_dir . ', u.userid ' . $_dir . ', u.lastname ' . $_dir;
                break;
        }

        $query_course_user = '
            SELECT cu.idUser, cu.idCourse, cu.edition_id, cu.date_inscr, cu.date_first_access,
            cu.date_complete, cu.[status], cu.level,
            u.userid, u.firstname, u.lastname, u.email, u.valid
            FROM %lms_courseuser AS cu ' .
            ' JOIN ' . $GLOBALS['prefix_fw'] . '_user as u ON cu.idUser = u.idst
            WHERE cu.idCourse > 0 ' . $query_show_suspended .
            ($tenant_id !== null ? ' AND cu.tenant_id = ' . $tenant_id . ' ' : '') .
            ($tenant_id !== null ? ' AND u.tenant_id = ' . $tenant_id . ' ' : '') .
            ($alluser ? '' : ' AND cu.idUser IN ( ' . implode(',', $user_selected) . ' ) ') .
            ($all_courses ? '' : ' AND cu.idCourse IN (' . implode(',', $course_selected) . ')')
            . ' ORDER BY ' . $query_order_by;

        return $query_course_user;
    }

    public static function _get_LO_query($params = []){
        extract($params, EXTR_SKIP);
        $tenant_id = isset($tenant_id) ? intval($tenant_id) : null;

        $query = 'SELECT t0.idst as user_st, t0.userid, t0.firstname, t0.lastname, t0.email, t0.valid, '
            . ' t1.idOrg, t1.objectType, t1.title, t1.idResource, t1.milestone, '
            . ' t3.idCourse, t3.code, t3.name, t3.[status] as course_status, '
            . ' t2.firstAttempt, t2.dateAttempt, t2.[status] '
            . ' FROM %adm_user as t0, '
            . ' %lms_organization as t1, '
            . ' %lms_commontrack as t2, '
            . ' %lms_course as t3 '
            . ' WHERE '
            . ' t0.idst=t2.idUser AND t1.idOrg=t2.idReference AND t1.idCourse=t3.idCourse '
            . ($tenant_id !== null ? ' AND t0.tenant_id = ' . $tenant_id . ' ' : '')
            . ($tenant_id !== null ? ' AND t3.tenant_id = ' . $tenant_id . ' ' : '')
            . ($suspended ? '' : 'AND t0.valid=1 ')
            . (!$all_courses ? ' AND t1.idCourse IN (' . implode(',', $courses) . ') ' : '')
            . (count($temptypes) > 0 ? ' AND t2.objectType IN (' . implode(',', $temptypes) . ') ' : '')
            . (!$all_users ? ' AND t2.idUser IN (' . implode(',', $users) . ') ' : '')
            . (count($tempmilestones) > 0 ? 'AND t1.milestone IN (' . implode(',', $tempmilestones) . ')' : '')
            . ' ORDER BY ' . $query_order_by;

        return $query;
    }

    public static function _get_communications_query($params = []){
        extract($params, EXTR_SKIP);
        $tenant_id = isset($tenant_id) ? intval($tenant_id) : null;
        return "SELECT ct.idReference, c.title, c.type_of, c.publish_date, ct.[status], "
        . " ct.dateAttempt, ct.idUser, u.userid, u.firstname, u.lastname "
        . " FROM %lms_communication_track as ct "
        . " JOIN %lms_communication as c ON ct.idReference=c.id_comm "
        . " JOIN %adm_user as u ON ct.idUser=u.idst "
        . " WHERE ct.idUser IN (" . implode(",", $arr_selected_users) . ") "
        . ($tenant_id !== null ? ' AND c.tenant_id = ' . $tenant_id . ' ' : '')
        . ($tenant_id !== null ? ' AND u.tenant_id = ' . $tenant_id . ' ' : '')
        . " AND c.id_comm IN (" . implode(",", $arr_selected_comm) . ") "
        . ($start_date != '' ? " AND ct.dateAttempt >= '" . $start_date . "' " : '')
        . ($end_date != '' ? " AND ct.dateAttempt <= '" . $end_date . "' " : '')
        . " ORDER BY c.publish_date DESC, c.title ASC, u.userid ASC";
    }

    public static function _get_games_query($params = []){
        extract($params, EXTR_SKIP);
        $tenant_id = isset($tenant_id) ? intval($tenant_id) : null;
        return "SELECT ct.idReference, c.title, c.type_of, c.start_date, c.end_date, ct.[status], "
            . " ct.dateAttempt, ct.firstAttempt, ct.idUser, u.userid, u.firstname, u.lastname, "
            . " ct.current_score, ct.max_score, ct.num_attempts "
            . " FROM %lms_games_track as ct "
            . " JOIN %lms_games as c ON ct.idReference=c.id_game "
            . " JOIN %adm_user as u ON ct.idUser=u.idst "
            . " WHERE ct.idUser IN (" . implode(',', $arr_selected_users) . ") "
            . ($tenant_id !== null ? ' AND u.tenant_id = ' . $tenant_id . ' ' : '')
            . " AND c.id_game IN (" . implode(',', $arr_selected_comp) . ") "
            . ($start_date != '' ? " AND ct.dateAttempt >= '" . $start_date . "' " : '')
            . ($end_date != '' ? " AND ct.dateAttempt <= '" . $end_date . "' " : '')
            . " ORDER BY c.title, u.userid";
    }

    public static function _get_TESTSTAT_query($params = []){
        extract($params, EXTR_SKIP);
        $tenant_id = isset($tenant_id) ? intval($tenant_id) : null;

        return 'SELECT t0.idst as user_st, t0.userid, t0.firstname, t0.lastname, t0.email, t0.valid, '
        . ' t1.idOrg, t1.objectType, t1.title, t1.idResource, t1.milestone, '
        . ' t3.idCourse, t3.code, t3.name, t3.[status] as course_status, '
        . ' t2.firstAttempt, t2.[status],'
        . ' t5.score, t5.date_attempt '
        . ' FROM %adm_user as t0 '
        . ' INNER JOIN %lms_organization as t1 ON 1=1 '
        . ' INNER JOIN %lms_course as t3 ON t1.idCourse=t3.idCourse'
        . ' INNER JOIN %lms_testtrack as t4 ON t1.idOrg=t4.idReference AND t0.idst=t4.idUser'
        . ' INNER JOIN %lms_commontrack as t2 ON t0.idst = t2.idUser AND t4.idReference=t2.idReference '
        . ' INNER JOIN %lms_testtrack_times as t5 ON t4.idTrack = t5.idTrack'
        . " WHERE t1.objectType= 'test'"
        . ($tenant_id !== null ? ' AND t0.tenant_id = ' . $tenant_id . ' ' : '')
        . ($tenant_id !== null ? ' AND t3.tenant_id = ' . $tenant_id . ' ' : '')
        . ($suspended ? '' : 'AND t0.valid=1 ')
        . (!$all_courses ? ' AND t1.idCourse IN (' . implode(',', $courses) . ') ' : '')
        . (count($temptypes) > 0 ? ' AND t2.objectType IN (' . implode(',', $temptypes) . ') ' : '')
        . (!$all_users ? ' AND t2.idUser IN (' . implode(',', $users) . ') ' : '')
        . (count($tempmilestones) > 0 ? 'AND t1.milestone IN (' . implode(',', $tempmilestones) . ')' : '')
        //. ' GROUP BY t5.score, t5.date_attempt, t1.title, t0.idst'
        . " GROUP BY
            t0.idst, t0.userid, t0.firstname, t0.lastname, t0.email, t0.valid,
            t1.idOrg, t1.objectType, t1.title, t1.idResource, t1.milestone,
            t3.idCourse, t3.code, t3.name, t3.[status],
            t2.firstAttempt, t2.[status],
            t5.score, t5.date_attempt "
        . ' ORDER BY ' . $query_order_by;
    }

    public static function _get_LO_query_LO($params = [])
    {
        extract($params, EXTR_SKIP);
        $tenant_id = isset($tenant_id) ? intval($tenant_id) : null;

        return 'SELECT t1.idOrg, t2.idUser, t1.idCourse, t2.score_raw, t2.score_min, t2.score_max, '
            . " CASE
                    WHEN t2.session_time IS NULL OR t2.session_time = '' THEN '00:00:00'
                    ELSE CONVERT(TIME, DATEADD(SECOND, CONVERT(INT, PARSENAME(REPLACE(t2.session_time, ':', '.'), 3)) * 3600 + CONVERT(INT, PARSENAME(REPLACE(t2.session_time, ':', '.'), 2)) * 60 + CONVERT(FLOAT, PARSENAME(REPLACE(t2.session_time, ':', '.'), 1)), '00:00:00'))
                END AS total_time "
            . ' FROM %lms_organization AS t1 '
            . " JOIN %lms_scorm_tracking AS t2 ON ( t1.objectType = 'scormorg' "
            . ' AND t1.idOrg = t2.idReference )'
            . ' JOIN %adm_user as t3 '
            . '     ON t3.idst=t2.idUser ' . ($suspended ? '' : 'AND t3.valid=1 ')
            . ' LEFT JOIN %lms_scorm_tracking_history AS th '
            . '     ON th.idscorm_tracking = t2.idscorm_tracking '
            . 'WHERE 1 '
            . ($tenant_id !== null ? ' AND t3.tenant_id = ' . $tenant_id . ' ' : '')
            . (!$all_courses ? ' AND t1.idCourse IN (' . implode(',', $courses) . ') ' : '')
            . (!$all_users ? ' AND t2.idUser IN (' . implode(',', $users) . ') ' : '')
            . (count($tempmilestones) > 0 ? ' AND t1.milestone IN (' . implode(',', $tempmilestones) . ') ' : '')
            . ' GROUP BY t1.idOrg, t2.idUser, t1.idCourse, t2.score_raw, t2.score_min, t2.score_max, t2.session_time';
    }

}
