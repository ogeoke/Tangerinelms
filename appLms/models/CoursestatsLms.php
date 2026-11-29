<?php

use Tangerine365\lib\Helpers\HelperTool;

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

class CoursestatsLms extends Model
{
    protected $db;
    protected $tables;
    protected $cache;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->tables = [
            'organization' => '%lms_organization',
            'commontrack' => '%lms_commontrack',
            'user' => '%adm_user',
            'courseuser' => '%lms_courseuser',
            'testtrack' => '%lms_testtrack',
            'lo_types' => '%lms_lo_types',
            'scorm_tracking_history' => '%lms_scorm_tracking_history',
            'scorm_tracking' => '%lms_scorm_tracking',
        ];
        $this->cache = [];
        parent::__construct();
    }

    public function getPerm()
    {
        return [
            'view' => 'standard/view.png',
            'mod' => 'standard/edit.png',
        ];
    }

    //...

    public function getTrackId($id_lo, $id_user)
    {
        $query = 'SELECT idTrack FROM ' . $this->tables['commontrack'] . ' '
            . ' WHERE idReference=' . (int) $id_lo . ' AND idUser=' . (int) $id_user;
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            list($id_track) = $this->db->fetch_row($res);

            return $id_track;
        }

        return false;
    }

    public function getCourseLOs($id_course)
    {
        if (isset($this->cache['lo_list'][$id_course]) && is_array($this->cache['lo_list'][$id_course])) {
            return $this->cache['lo_list'][$id_course];
        }

        $output = [];
        $query = 'SELECT * FROM ' . $this->tables['organization'] . ' '
            . ' WHERE idCourse=' . (int) $id_course . ' ORDER BY path ASC';
        $res = sql_query($query);

        if ($res && $this->db->num_rows($res) > 0) {
            while ($obj = $this->db->fetch_obj($res)) {
                $record = new stdClass();
                $record->id = $obj->idOrg;
                $record->title = $obj->title;
                $record->id_resource = $obj->idResource;
                $record->type = $obj->objectType;
                $output[$obj->idOrg] = $record;
            }
        }
        $this->cache['lo_list'][$id_course] = $output;

        return $output;
    }

    public function getCourseStatsList($pagination, $id_course)
    {
        if (is_array($pagination)) {
            $startIndex = (isset($pagination['startIndex']) ? $pagination['startIndex'] : 0);
            $results = (isset($pagination['rowsPerPage']) ? $pagination['rowsPerPage'] : Tangerine365\lib\Get::sett('visuItem', 25));

            // Default order
            $sort = 'u.userid';
            $dir = 'ASC';
            if (isset($pagination['order_column'])) {
                switch ($pagination['order_column']) {
                    case 0:
                        $sort = 'u.userid';
                        break;
                    case 1:
                        $sort = 'level';
                        break;
                    case 2:
                        $sort = 'status';
                        break;
                    case 3:
                        $sort = 'cu.date_first_access';
                        break;
                    case 4:
                        $sort = 'cu.date_complete';
                        break;
                }
                if (isset($pagination['order_dir'])) {
                    switch ($pagination['order_dir']) {
                        case 'asc':
                            $dir = 'ASC';
                            break;
                        case 'desc':
                            $dir = 'DESC';
                            break;
                        default:
                            $dir = 'ASC';
                    }
                }
            }

            $where = '';
            if (isset($pagination['search']) && $pagination['search'] != '') {
                $search = sql_escape_string((string) $pagination['search']);
                $where = " AND (u.userid LIKE '%" . $search . "%' OR u.firstname LIKE '%" . $search . "%' OR u.lastname LIKE '%" . $search . "%') ";
            }
        }

        $query = 'SELECT u.idst, u.userid, u.firstname, u.lastname, cu.status, cu.level, cu.date_inscr, cu.date_first_access, cu.date_complete '
            . ' FROM ' . $this->tables['courseuser'] . ' as cu '
            . ' JOIN ' . $this->tables['user'] . ' as u '
            . ' ON (cu.idUser = u.idst AND cu.idCourse=' . (int) $id_course . ') '
            . ' WHERE 1=1' . $where;

        if (is_array($pagination)) {
            $query .= ' ORDER BY ' . $sort . ' ' . $dir . ' ';
            $query .= 'LIMIT ' . $startIndex . ', ' . $results;
        }

        $res = sql_query($query);

        if ($res) {
            while ($obj = $this->db->fetch_obj($res)) {
                $output[$obj->idst] = $obj;
                $output[$obj->idst]->lo_status = []; //add property
            }

            //extract LOs status for the user (a subarray in the record)
            $lo_list = $this->getCourseLOs($id_course);
            if (!empty($lo_list) && !empty($output)) {
                $query = 'SELECT * FROM ' . $this->tables['commontrack'] . ' as c '
                    . ' WHERE idReference IN (' . implode(',', array_keys($lo_list)) . ') '
                    . ' AND idUser IN (' . implode(',', array_keys($output)) . ')';
                $res = sql_query($query);
                if ($res) {
                    while ($obj = $this->db->fetch_obj($res)) {
                        $output[$obj->idUser]->lo_status[$obj->idReference] = $obj->status;
                    }
                }
            }
        } else {
            return false;
        }

        return array_values($output);
    }

    public function getCourseStatsTotal($id_course, $filter, $filtered = false)
    {
        $query = 'SELECT COUNT(*) '
            . ' FROM ' . $this->tables['courseuser'] . ' as cu '
            . ' JOIN ' . $this->tables['user'] . ' as u '
            . ' ON (cu.idUser = u.idst AND cu.idCourse=' . (int) $id_course . ') ';

        if ($filtered) {
            $where = 'WHERE 1=1';
            if (isset($filter['search']) && $filter['search'] != '') {
                $search = sql_escape_string((string) $filter['search']);
                $where = " AND (u.userid LIKE '%" . $search . "%' OR u.firstname LIKE '%" . $search . "%' OR u.lastname LIKE '%" . $search . "%') ";
            }
            $query .= $where;
        }

        $res = sql_query($query);
        if ($res) {
            list($count) = $this->db->fetch_row($res);
        } else {
            $count = false;
        }

        return $count;
    }

    public function countTotalCourseUsersStats($id_course, $id_user, $search = null, $filtered = false)
    {
        $query = 'SELECT COUNT(o.idOrg) AS count'
            . ' FROM ' . $this->tables['organization'] . ' as o '
            . ' LEFT JOIN ' . $this->tables['commontrack'] . ' as c '
            . ' ON (c.idReference = o.idOrg AND c.idUser=' . (int) $id_user . ') '
            . ' WHERE o.idCourse=' . (int) $id_course . ' ';

        if ($search && $filtered) {
            $query .= " AND title LIKE '%" . sql_escape_string((string) $search) . "%'";
        }

        $query = sql_query($query);
        $res = $this->db->fetch_obj($query);

        return $res->count;
    }

    public function getCourseUserStatsList($pagination, $id_course, $id_user, $export = true)
    {
        // Default order
        $sort = 'o.path';
        $dir = 'ASC';

        if (is_array($pagination)) {
            $startIndex = (isset($pagination['startIndex']) ? $pagination['startIndex'] : 0);
            $rowsPerPage = (isset($pagination['rowsPerPage']) ? $pagination['rowsPerPage'] : Tangerine365\lib\Get::sett('visuItem', 10));

            if (isset($pagination['order_column'])) {
                switch ($pagination['order_column']) {
                    case 1:
                        $sort = 'o.path';
                        break;
                    case 2:
                        $sort = 'o.title';
                        break;
                    case 3:
                        $sort = 'o.objectType';
                        break;
                    case 4:
                        $sort = 'c.status';
                        break;
                    case 5:
                        $sort = 'c.firstAttempt';
                        break;
                    case 6:
                        $sort = 'c.dateAttempt';
                        break;
                }
                if (isset($pagination['order_dir'])) {
                    switch ($pagination['order_dir']) {
                        case 'asc':
                            $dir = 'ASC';
                            break;
                        case 'desc':
                            $dir = 'DESC';
                            break;
                        default:
                            $dir = 'ASC';
                    }
                }
            }

            $where = '';
            if (isset($pagination['search'])) {
                $where .= " AND title LIKE '%" . sql_escape_string((string) $pagination['search']) . "%'";
            }
        }

        $query = 'SELECT o.path, o.idOrg, o.title, o.objectType, o.idResource, o.visible, c.status, '
            . ' c.dateAttempt as last_access, c.firstAttempt as first_access, c.first_complete, c.last_complete '
            . ' FROM ' . $this->tables['organization'] . ' as o '
            . ' LEFT JOIN ' . $this->tables['commontrack'] . ' as c '
            . ' ON (c.idReference = o.idOrg AND c.idUser=' . (int) $id_user . ') '
            . ' WHERE o.idCourse=' . (int) $id_course . $where;

        $query .= ' GROUP BY o.idOrg,o.path, o.title, o.objectType, o.idResource, o.visible, c.status, c.dateAttempt, c.firstAttempt, c.first_complete, c.last_complete
        ORDER BY ' . $sort . ' ' . $dir . ',o.idOrg, o.title, o.objectType, o.idResource, o.visible, c.status, c.dateAttempt, c.firstAttempt, c.first_complete, c.last_complete ';
        if (is_array($pagination)) {
            $query .= 'LIMIT ' . $startIndex . ', ' . $rowsPerPage;
        }

        $output = [];
        $res = sql_query($query);

        if ($res) {
            $scores = $this->getLOScores($id_course, $id_user); //actually only tests can be scored

            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');

            foreach ($res as $obj) {
                if (((bool) $obj['visible'] === false) && $export) {
                    //it's a hidden obj, skip it only for export data
                    continue;
                }
                $obj['status'] = Track_Object::getStatusFromId($obj['idOrg'], $id_user);

                $history_table_html = '<table class="timesDetail table table-striped table-bordered">
					<tr>
						<td>&nbsp;</td>
						<td><b>' . Lang::t('_DATE_START', 'course') . '</b></td>
						<td><b>' . Lang::t('_DATE_END', 'course') . '</b></td>
						<td><b>' . Lang::t('_DURATION', 'course') . ' (hh:mm:ss)</b></td>
						<td><b>' . Lang::t('_RESULT', 'course') . '</b></td>
					</tr>';

                switch($obj['objectType']){
                    case 'scormorg':
                        $history = $this->getUserScormHistoryTrackInfo($id_user, $obj['idOrg']);
                        foreach ($history as $key => $history_rec) {
                            $seconds_diff = strtotime('1970-01-01 ' . $history_rec[3] . ' UTC');
                            $date_start = date('Y-m-d H:i:s', strtotime($history_rec[0]) - $seconds_diff);
                            $date_end = date('Y-m-d H:i:s', strtotime($history_rec[0]));

                            $start_date = Format::date($date_start, 'datetime', true);
                            $end_date = Format::date($date_end, 'datetime', true);
                            $duration = $history_rec[3];
                            $result = $history_rec[4];
                        }
                        $obj['totaltime'] = $this->getUserScormHistoryTrackTotaltime($id_user, $obj['idOrg']);
                        break;
                    case 'test':
                        $history = $this->getUserTestHistoryTrackInfo($id_user, $obj['idOrg']);
                        foreach ($history as $key => $history_rec) {
                            $start_date = Format::date($history_rec['date_start'], 'datetime', true);
                            $end_date = Format::date($history_rec['date_end'], 'datetime', true);
                            $duration = $history_rec['duration'];
                            $result = $history_rec['score_status'];
                        }
                        $obj['totaltime'] = $history_rec['duration'];
                        break;
                    default:
                        $history = $this->getUserCommonHistoryTrackInfo($id_user, $obj['idOrg']);
                        foreach ($history as $key => $history_rec) {
                            $start_date = Format::date($history_rec['date_start'], 'datetime', true);
                            $end_date = Format::date($history_rec['date_end'], 'datetime', true);
                            $duration = $history_rec['duration'];
                            $result = $history_rec['score_status'];
                        }
                        $obj['totaltime'] = $history_rec['duration'];
                }
                if(!empty($history)){
                    $history_table_html .= '
        						<tr>
        							<td><b>Attempt ' . ($key + 1) . '</b></td>
        							<td>' . $start_date . '</td>
        							<td>' . $end_date . '</td>
        							<td>' .  $duration . '</td>
        							<td>' . $result . '</td>
        						</tr>';
                }

                $history_table_html .= '</table>';
                $obj['score'] = isset($scores[$obj['idOrg']]) ? $scores[$obj['idOrg']]->score : '';
                $obj['history'] = isset($history)  ? $history_table_html : ''; // by marco array sessioni

                $output[] = (object) $obj;
            }
        } else {
            return false;
        }

        return $output;
    }

    // by marco come la precedente ma adattata all'esportazione csv
    public function getCourseUserStatsList2csv($pagination, $id_course, $id_user)
    {
        $dir = 'ASC';
        $sort = 'o.title';

        if (is_array($pagination)) {
            $startIndex = (isset($pagination['startIndex']) ? $pagination['startIndex'] : 0);
            $results = (isset($pagination['results']) ? $pagination['results'] : Tangerine365\lib\Get::sett('visuItem', 10));

            if (isset($pagination['dir'])) {
                switch (strtolower($pagination['dir'])) {
                    case 'yui-dt-asc':
                        $dir = 'ASC';
                        break;
                    case 'yui-dt-desc':
                        $dir = 'DESC';
                        break;
                    case 'asc':
                        $dir = 'ASC';
                        break;
                    case 'desc':
                        $dir = 'DESC';
                        break;
                    default:
                        $dir = 'ASC';
                }
            }

            if (isset($pagination['sort'])) {
                switch ($pagination['sort']) {
                    case 'LO_name':
                        $sort = 'o.title';
                        break;
                    case 'LO_type':
                        $sort = 'o.objectType ' . $dir . ', o.title';
                        break;
                    case 'LO_status':
                        $sort = 'c.status ' . $dir . ', o.title';
                        break;
                }
            }
        }

        $query = 'SELECT o.idOrg, o.title, o.objectType, o.idResource, c.status, '
            . ' c.dateAttempt as last_access, c.firstAttempt as first_access, c.first_complete, c.last_complete '
            . ' FROM ' . $this->tables['organization'] . ' as o '
            . ' LEFT JOIN ' . $this->tables['commontrack'] . ' as c '
            . ' ON (c.idReference = o.idOrg AND c.idUser=' . (int) $id_user . ') '
            . ' WHERE o.idCourse=' . (int) $id_course . ' ';

        if (is_array($pagination)) {
            $query .= ' ORDER BY ' . $sort . ' ' . $dir . ' ';
            $query .= 'LIMIT ' . $startIndex . ', ' . $results;
        } else {
            $query .= ' ORDER BY ' . $sort . ' ' . $dir . ' ';
        }

        $output = [];
        $res = sql_query($query);
        $history_table_html = '<table style="margin-left:auto; margin-right:auto;width:50%">';
        if ($res) {
            $scores = $this->getLOScores($id_course, $id_user); //actually only tests can be scored

            while ($obj = $this->db->fetch_obj($res)) {
                $obj->history = '';
                $history = $this->getUserScormHistoryTrackInfo($id_user, $obj->idOrg);
                if (is_array($history)) {
                    $obj->history = $history;
                }
                $obj->score = isset($scores[$obj->idOrg]) ? $scores[$obj->idOrg] : '';
                $obj->totaltime = $this->getUserScormHistoryTrackTotaltime($id_user, $obj->idOrg);
                $output[] = $obj;
            }
        } else {
            return false;
        }

        return $output;
    }

    public function getCourseUserStatsTotal($id_course, $id_user)
    {
        $query = 'SELECT COUNT(*) '
            . ' FROM ' . $this->tables['organization'] . ' as o '
            . ' LEFT JOIN ' . $this->tables['commontrack'] . ' as c '
            . ' ON (c.idReference = o.idOrg AND c.idUser=' . (int) $id_user . ') '
            . ' WHERE o.idCourse=' . (int) $id_course . ' ';
        $res = sql_query($query);
        if ($res) {
            list($total) = $this->db->fetch_row($res);

            return $total;
        }

        return false;
    }

    public function getLOInfo($id_lo)
    {
        if ((int) $id_lo <= 0) {
            return false;
        }
        $query = 'SELECT * FROM ' . $this->tables['organization'] . ' WHERE idOrg=' . (int) $id_lo;
        $res = sql_query($query);
        $output = $this->db->fetch_obj($res);

        return $output;
    }

    public function getLOScores($id_course, $id_user, $id_lo = null)
    {
        $output = [];

        $query = 'SELECT * FROM ' . $this->tables['testtrack'] . '';
        if ($id_lo) {
            $query.=' WHERE idUser = ' . $id_user . ' AND idReference = '. $id_lo;
        }
        $res = sql_query($query);
        if ($res) {
            while ($obj = $this->db->fetch_obj($res)) {
                $output[$obj->idReference] = $obj;
            }
        }

        return $output;
    }

    public function getUserCourseInfo($id_course, $id_user)
    {
        if ($id_course <= 0 || $id_user <= 0) {
            return false;
        }
        $output = false;
        $query = 'SELECT status, date_first_access, date_complete FROM ' . $this->tables['courseuser'] . ' '
            . 'WHERE idUser=' . (int) $id_user . ' AND idCourse=' . (int) $id_course;
        $res = sql_query($query);
        if ($res) {
            if ($this->db->num_rows($res) > 0) {
                $output = $this->db->fetch_obj($res);
            }
        }

        return $output;
    }

    public function getUserTrackInfo($id_user, $id_lo)
    {
        if ($id_lo <= 0 || $id_user <= 0) {
            return false;
        }
        $output = false;
        $query = 'SELECT idTrack, objectType, status, firstAttempt as first_access, '
            . ' dateAttempt as last_access, first_complete, last_complete '
            . ' FROM ' . $this->tables['commontrack']
            . ' WHERE idUser=' . (int) $id_user . ' AND idReference=' . (int) $id_lo;
        $res = sql_query($query);
        if ($res) {
            if ($this->db->num_rows($res) > 0) {
                $output = $this->db->fetch_obj($res);
            }
        }

        return $output;
    }

    public function getUserScormHistoryTrackInfo($id_user, $id_lo)
    {
        $output = [];
        if ($id_lo <= 0 || $id_user <= 0) {
            return $output;
        }

        $params = [
            "tables" => $this->tables,
            "id_lo" => $id_lo,
            "id_user" => $id_user,
        ];

        $query = getQuery("CoursestatsLms", "getUserScormHistoryTrackInfo", $params);

        $res = sql_query($query);
        if ($res) {
            if ($this->db->num_rows($res) > 0) {
                while ($row = $this->db->fetch_row($res)) {
                    if ($row[3] == '00:00:00' || $row[3] == '00:00:00.000000' || empty($row[3])) {
                        $row[3] = $this->parsePTTime($row[5]);
                    }
                    $row[3] = $this->zeroToTime($this->roundTime($row[3]));
                    $output[] = $row;
                }
            }
        }

        return $output;
    }

    public function getUserTestHistoryTrackInfo($id_user, $id_lo){
        $output = [];
        if ($id_lo <= 0 || $id_user <= 0) {
            return $output;
        }

        $query = "SELECT date_attempt as date_start, date_end_attempt as date_end, score, score_status FROM %lms_testtrack WHERE idReference = $id_lo AND idUser= $id_user";

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $start_time = strtotime($row['date_start']);
                $end_time = strtotime($row['date_end']);
                $duration_seconds = $end_time - $start_time;

                $duration = gmdate("H:i:s", $duration_seconds);

                $row['duration'] = $duration;
                $output[] = $row;
            }
        }

        return $output;
    }

    public function getUserCommonHistoryTrackInfo($id_user, $id_lo){
        $output = [];
        if ($id_lo <= 0 || $id_user <= 0) {
            return $output;
        }

        $query = "SELECT dateAttempt as date_start, last_complete as date_end, 'completed' as score_status FROM %lms_commontrack WHERE idReference = $id_lo AND idUser= $id_user";

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $start_time = strtotime($row['date_start']);
                $end_time = strtotime($row['date_end']);
                $duration_seconds = $end_time - $start_time;

                $duration = gmdate("H:i:s", $duration_seconds);

                $row['duration'] = $duration;
                $output[] = $row;
            }
        }

        return $output;
    }
    private function parsePTTime($pt_time)
    {
        $time = str_replace('PT', '', $pt_time);
        $time = str_replace('H', ':', $time);
        $time = str_replace('M', ':', $time);
        $time = str_replace('S', '', $time);

        if ($pt_time == $time) {
            return $pt_time; // It's not PT ISO time
        }

        if (strpos($pt_time, 'H') === false) {
            $time = '00:' . $time;
        }
        if (strpos($pt_time, 'M') === false) {
            $time = '00:' . $time;
        }

        return $time;
    }

    private function zeroToTime($time)
    {
        if ($time) {
            $array_time = explode(':', $time);
            foreach ($array_time as &$at) {
                if (strlen(trim($at)) < 2) {
                    $at = '0' . $at;
                }
            }

            return implode(':', $array_time);
        }
    }

    public function roundTime($time)
    {
        $t = explode('.', $time);

        return $t[0];
    }

    public function getUserScormHistoryTrackTotaltime($id_user, $id_lo)
    {
        if ($id_lo <= 0 || $id_user <= 0) {
            return false;
        }
        $output = 0;

        $query = "SELECT t1.session_time
							FROM %lms_organization AS t3
							JOIN %lms_scorm_tracking AS t2 ON ( t3.objectType = 'scormorg' AND t3.idOrg = t2.idReference )
							JOIN " . $this->tables['scorm_tracking_history'] . ' as t1 ON (t1.idscorm_tracking=t2.idscorm_tracking)
							WHERE t3.idOrg =' . $id_lo . '
							AND t2.idUser=' . $id_user .
            ' ORDER BY t1.date_action ASC ';

        $res = sql_query($query);

        $outputarr = [];

        if ($res) {
            if ($this->db->num_rows($res) > 0) {
                while ($row = $this->db->fetch_row($res)) {
                    if (!empty($row[0] )) {
                        $outputarr[$id_lo][] = $row[0];
                        $output += $this->timeToSec($this->parsePTTime($row[0])); // Sum in seconds
                    }
                }
            }
        }

        return $this->zeroToTime($this->decimal_to_time($output));
    }

    public function getCourseScormHistoryTrackTotaltime($id_users, $course_ids)
    {
        $output = [];
        if (empty($id_users) || empty($course_ids)) {
            return $output;
        }

        $query = "SELECT t3.idCourse, t1.session_time
                  FROM %lms_organization AS t3
                  JOIN %lms_scorm_tracking AS t2 ON (t3.objectType = 'scormorg' AND t3.idOrg = t2.idReference)
                  JOIN " . $this->tables['scorm_tracking_history'] . " AS t1 ON (t1.idscorm_tracking = t2.idscorm_tracking)
                  WHERE t2.idUser IN (" . implode(',', $id_users) . ")
                  AND t3.idCourse IN (" . implode(',', $course_ids) . ")";

        $res = sql_query($query);

        if ($res) {
            if (sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $row['session_time'] = !empty($row['session_time']) ? $row['session_time'] : 0;

                    if (isset($output[$row['idCourse']])) {
                        $output[$row['idCourse']] += $this->timeToSec($this->parsePTTime($row['session_time']));
                    } else {
                        $output[$row['idCourse']] = $this->timeToSec($this->parsePTTime($row['session_time']));
                    }
                }
            }
        }

        return $output;
    }

    public function getCourseTestHistoryTrackTotaltime($id_users, $course_ids){
        $output = [];
        if (empty($id_users) || empty($course_ids)) {
            return $output;
        }

        $query = "SELECT lo.idCourse, tt.date_attempt as date_start, tt.date_end_attempt as date_end
        FROM %lms_organization AS lo
        JOIN %lms_testtrack AS tt ON (lo.objectType = 'test' AND lo.idOrg = tt.idReference)
        WHERE tt.idUser IN (" . implode(',', $id_users) . ")
        AND lo.idCourse IN (" . implode(',', $course_ids) . ")";

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $date_start = $row['date_start'] ?? $row['date_end'];
                $date_end = $row['date_end'] ?? $row['date_start'];

                if ($date_start === $date_end) {
                    $duration_seconds = 1;
                } else {
                    $duration_seconds = strtotime($date_end) - strtotime($date_start);
                }

                if (isset($output[$row['idCourse']])) {
                    $output[$row['idCourse']] += $duration_seconds;
                } else {
                    $output[$row['idCourse']] = $duration_seconds;
                }
            }
        }

        return $output;
    }

    public function getCourseCommonHistoryTrackTotaltime($id_users, $course_ids){
        $output = [];
        if (empty($id_users) || empty($course_ids)) {
            return $output;
        }

        $query = "SELECT lo.idCourse, ct.dateAttempt as date_start, ct.last_complete as date_end
        FROM %lms_organization AS lo
        JOIN %lms_commontrack AS ct ON (lo.objectType != 'scorm' AND lo.objectType != 'test' AND lo.idOrg = ct.idReference)
        WHERE ct.idUser IN (" . implode(',', $id_users) . ")
        AND lo.idCourse IN (" . implode(',', $course_ids) . ")";

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $date_start = $row['date_start'] ?? $row['date_end'];
                $date_end = $row['date_end'] ?? $row['date_start'];

                if ($date_start === $date_end) {
                    $duration_seconds = 1;
                } else {
                    $duration_seconds = strtotime($date_end) - strtotime($date_start);
                }

                if (isset($output[$row['idCourse']])) {
                    $output[$row['idCourse']] += $duration_seconds;
                } else {
                    $output[$row['idCourse']] = $duration_seconds;
                }
            }
        }

        return $output;
    }

    public function getTotalCourseTime($id_users,$course_ids) {
        $scormTime = $this->getCourseScormHistoryTrackTotaltime($id_users,$course_ids);
        $testTime = $this->getCourseTestHistoryTrackTotaltime($id_users,$course_ids);
        $commonTime = $this->getCourseCommonHistoryTrackTotaltime($id_users,$course_ids);

        $totalTime = $scormTime;

        foreach ($testTime as $courseId => $time) {
            $totalTime[$courseId] = ($totalTime[$courseId] ?? 0) + $time;
        }

        foreach ($commonTime as $courseId => $time) {
            $totalTime[$courseId] = ($totalTime[$courseId] ?? 0) + $time;
        }

        return $totalTime;
    }

    private function timeToSec($time)
    {
        $seconds = 0;
        [$time] = explode('.', (string) $time); // Remove decimals
        // "ss", "mm:ss" or "hh:mm:ss"
        [$hour, $minute, $second] = array_pad(array_map('intval', explode(':', $time)), -3, 0);
        $seconds += $hour * 3600;
        $seconds += $minute * 60;
        $seconds += $second;

        return $seconds;
    }

    public function decimal_to_time($t)
    {
        $t = round($t);

        return sprintf('%02d:%02d:%02d', ($t / 3600), ($t / 60 % 60), $t % 60);
    }

    /*
     * retrieve a list of alla existent types of LO (and cache it for future retrievements)
     */
    public function getLOTypes()
    {
        if (!isset($this->cache['lo_types'])) {
            $this->cache['lo_types'] = [];
            $query = 'SELECT * FROM ' . $this->tables['lo_types'];
            $res = sql_query($query);
            if ($res) {
                while ($obj = $this->db->fetch_obj($res)) {
                    $this->cache['lo_types'][$obj->objectType] = $obj;
                }
            }
        }

        return $this->cache['lo_types'];
    }

    /*
     * get an instance of LO object given ad id organization and/or an objectType
     */
    public function getLOObject($id_lo, $type = false)
    {
        $output = false;
        $types = $this->getLOTypes();
        if (!$type) {
            $query = 'SELECT objectType FROM ' . $this->tables['organization'] . ' WHERE idOrg=' . (int) $id_lo;
            $res = sql_query($query);
            if (!$res || $this->db->num_rows($res) <= 0) {
                return false;
            }
            list($type) = $this->db->fetch_row($res);
        }
        if (is_array($types) && isset($types[$type])) {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/' . $types[$type]->fileName);
            $classname = $types[$type]->className;
            $output = new $classname($id_lo);
        }

        return $output;
    }

    /*
     * get an instance of LO track object given ad idTrack and/or an objectType
     */
    public function getLOTrackObject($id_track, $type = false, $id_lo = false,$idResource=false)
    {
        if ($id_track <= 0) {
            return false;
        }
        $output = false;
        $types = $this->getLOTypes();

        if (!$type) {
            $query = 'SELECT objectType FROM ' . $this->tables['commontrack'] . ' WHERE idTrack=' . (int) $id_track;
            $query .= ($id_lo > 0 ? ' AND idReference = ' . $id_lo : '');
            $res = sql_query($query);
            if (!$res || $this->db->num_rows($res) <= 0) {
                return false;
            }
            list($type) = $this->db->fetch_row($res);
        }
        if (is_array($types) && isset($types[$type])) {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/' . $types[$type]->fileNameTrack);
            $classname = $types[$type]->classNameTrack;
            if($idResource !==false){
                $output = new $classname($id_track,$idResource);
            }
            else{
                $output = new $classname($id_track);
            }
        }

        return $output;
    }

    /*
     * change the status of a user for a given LO
     */
    public function changeLOUserStatus($id_lo, $id_user, $new_status)
    {
        if ($id_lo <= 0 || $id_user <= 0) {
            return false;
        }

        $output = false;
        $query = 'SELECT * FROM ' . $this->tables['organization'] . ' WHERE idOrg=' . (int) $id_lo;
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $query = 'SELECT * FROM ' . $this->tables['commontrack'] . ' WHERE idReference=' . (int) $id_lo . ' AND idUser=' . (int) $id_user;
            $res = sql_query($query);
            if ($res) {
                $obj = $this->db->fetch_obj($res);
                $track_obj = $this->getLOTrackObject($obj->idTrack, $obj->objectType);
                if (!$track_obj) {
                    return false;
                }

                if ($this->db->num_rows($res) > 0) {
                    $obj = $this->db->fetch_obj($res);
                    $old_status = $obj->status;
                    if ($old_status == $new_status) {
                        return true;
                    }
                    $track_obj->setStatus($new_status);

                    return $track_obj->update();
                }
            }
        }

        return $output;
    }

    public function changeLOUserFirstAccess($id_lo, $id_user, $new_first_attempt)
    {
        if ($id_lo <= 0 || $id_user <= 0) {
            return false;
        }

        $data = Events::trigger('lms.lo_user.updating', [
            'id_reference' => $id_lo,
            'id_user' => $id_user,
            'new_data' => [
                'firstAttempt' => $new_first_attempt,
            ],
        ])['new_data'];

        $output = false;
        $query = 'UPDATE ' . $this->tables['commontrack'] . " SET firstAttempt='" . $data['firstAttempt'] . "' "
            . ' WHERE idReference=' . (int) $id_lo . ' AND idUser=' . (int) $id_user;
        $res = sql_query($query);

        Events::trigger('lms.lo_user.updated', [
            'id_reference' => $id_lo,
            'id_user' => $id_user,
            'new_data' => [
                'firstAttempt' => $new_first_attempt,
            ],
        ]);

        if ($res) {
            $output = true;
        }

        return $output;
    }

    public function changeLOUserLastAccess($id_lo, $id_user, $new_date_attempt)
    {
        if ($id_lo <= 0 || $id_user <= 0) {
            return false;
        }

        $data = Events::trigger('lms.lo_user.updating', [
            'id_reference' => $id_lo,
            'id_user' => $id_user,
            'new_data' => [
                'dateAttempt' => $new_date_attempt,
            ],
        ])['new_data'];

        $output = false;
        $query = 'UPDATE ' . $this->tables['commontrack'] . " SET dateAttempt='" . $data['dateAttempt'] . "' "
            . ' WHERE idReference=' . (int) $id_lo . ' AND idUser=' . (int) $id_user;
        $res = sql_query($query);

        Events::trigger('lms.lo_user.updated', [
            'id_reference' => $id_lo,
            'id_user' => $id_user,
            'new_data' => [
                'dateAttempt' => $new_date_attempt,
            ],
        ]);

        if ($res) {
            $output = true;
        }

        return $output;
    }

    public function changeLOUserFirstComplete($id_lo, $id_user, $new_first_complete)
    {
        if ($id_lo <= 0 || $id_user <= 0) {
            return false;
        }

        $data = Events::trigger('lms.lo_user.updating', [
            'id_reference' => $id_lo,
            'id_user' => $id_user,
            'new_data' => [
                'firstComplete' => $new_first_complete,
            ],
        ])['new_data'];

        $output = false;
        $query = 'UPDATE ' . $this->tables['commontrack'] . " SET first_complete='" . $data['firstComplete'] . "' "
            . ' WHERE idReference=' . (int) $id_lo . ' AND idUser=' . (int) $id_user;
        $res = sql_query($query);

        Events::trigger('lms.lo_user.updated', [
            'id_reference' => $id_lo,
            'id_user' => $id_user,
            'new_data' => [
                'firstComplete' => $new_first_complete,
            ],
        ]);

        if ($res && $this->db->affected_rows($res) > 0) {
            $output = true;
        }

        return $output;
    }

    public function changeLOUserLastComplete($id_lo, $id_user, $new_last_complete)
    {
        if ($id_lo <= 0 || $id_user <= 0) {
            return false;
        }

        $data = Events::trigger('lms.lo_user.updating', [
            'id_reference' => $id_lo,
            'id_user' => $id_user,
            'new_data' => [
                'lastComplete' => $new_last_complete,
            ],
        ])['new_data'];

        $output = false;
        $query = 'UPDATE ' . $this->tables['commontrack'] . " SET last_complete='" . $data['lastComplete'] . "' "
            . ' WHERE idReference=' . (int) $id_lo . ' AND idUser=' . (int) $id_user;
        $res = sql_query($query);

        Events::trigger('lms.lo_user.updated', [
            'id_reference' => $id_lo,
            'id_user' => $id_user,
            'new_data' => [
                'lastComplete' => $new_last_complete,
            ],
        ]);

        if ($res && $this->db->affected_rows($res) > 0) {
            $output = true;
        }

        return $output;
    }

    /*
     * for every LO of a course with id $id_course, count how many users have completed it
     */
    public function getLOsTotalCompleted($id_course)
    {
        $output = [];
        $lo_list = $this->getCourseLOs($id_course);
        // $tmp_lolist = array_values($lo_list);
        // $lo_list = get_object_vars($tmp_lolist[0]);
        if (!empty($lo_list)) {
            $query = 'SELECT idReference, COUNT(*) FROM ' . $this->tables['commontrack'] . ' '
                . " WHERE (status='completed' OR status='passed') AND idReference IN ('" . implode("','", array_keys($lo_list)) . "') "
                . ' GROUP BY idReference';
            $res = sql_query($query);
            if ($res) {
                $output = [];
                foreach ($lo_list as $id_lo => $lo_info) {
                    $output[$id_lo] = 0;
                }
                while (list($id_lo, $count) = $this->db->fetch_row($res)) {
                    $output[$id_lo] = (int) $count;
                }
            }
        }

        return $output;
    }

    /*
     * delete all tracking info for a LO
     */
    public function resetTrack($id_lo, $id_user)
    {
        $id_track = $this->getTrackId($id_lo, $id_user);
        $object_lo = $this->getLOTrackObject($id_track, false, $id_lo);
        if (!$object_lo) {
            return true;
        } //no track for this user and LO, the track is already "reset"
        $res = $object_lo->deleteTrackInfo($id_lo, $id_user);

        return $res;
    }

    public function resetCourse($id_course, $id_user)
    {
        if(!$id_course || !$id_user){
            return false;
        }

        $lo_list = $this->getCourseLOs($id_course);
        if (!empty($lo_list)) {
            foreach ($lo_list as $id_lo => $lo_info) {
                $this->resetTrack($id_lo, $id_user);
            }
        }

        $query_update = 'UPDATE learning_courseuser SET status = 0, date_complete = NULL, date_first_access = NULL WHERE idCourse = ' . (int) $id_course . ' AND idUser = ' . (int) $id_user;
        sql_query($query_update);
        Events::trigger('core.logger.activitylog', [
            'action' => "User course reset",
            'details' => "User course reset:<br>" .
            "Course ID:  ".$id_course." <br>".
            "User ID: ".$id_user . "<br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
        ]);
        return true;
    }
}
