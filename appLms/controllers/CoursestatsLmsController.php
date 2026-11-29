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

require_once _base_ . '/lib/lib.json.php';
use Tangerine365\lib\Session\SessionManager;

class CoursestatsLmsController extends LmsController
{
    protected $model;
    protected $json;
    protected $permissions;

    protected $idCourse;

    public function init()
    {
        $this->model = new CoursestatsLms();
        $this->json = new Services_JSON();
        // course stats are a staff area (tutor, mentor, teacher, admin hold coursestats/view): block learners who reach
        // a task by URL. Editing keeps following view, as before; the module has no separate mod permission.
        $can_view = checkPerm('view', true, 'coursestats');
        if (!$can_view) {
            http_response_code(403);
            accessDenied();
        }
        $this->permissions = [
            'view' => $can_view,
            'mod' => $can_view,
        ];
        $this->idCourse = false;
        if (SessionManager::getInstance()->getSession()->has('idCourse') && SessionManager::getInstance()->getSession()->get('idCourse') > 0) {
            $this->idCourse = SessionManager::getInstance()->getSession()->get('idCourse');
        }
    }

    /**
     * Audit helper: a teacher/admin changed the tracking or enrollment data of a learner in the current course.
     */
    protected function _auditLearnerTracking($action, $summary, $eventType, $id_user, $success, array $context = [], array $changes = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $success ? $summary : $summary . ' (failed)',
            'event_type' => $eventType,
            'category' => 'learner',
            'result' => $success ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::currentCourse() ?: \Tangerine365\lib\Audit\AuditLog::course($this->idCourse),
            'related' => [\Tangerine365\lib\Audit\AuditLog::user($id_user)],
            'related_label' => 'User',
            'context' => $context,
            'changes' => $changes,
        ]);
    }

    protected function _getErrorMessage($code)
    {
        $message = '';

        switch ($code) {
            case 'invalid data':
                $message = '';
                break;
            case 'invalid column':
                $message = '';
                break;
            case 'reset success':
                $message = Lang::t('_TRACK_RESET_SUCCESS', 'error');
                break;
            case 'reset error':
                $message = Lang::t('_TRACK_RESET_ERROR', 'error');
                break;
            case 'course reset success':
                $message = Lang::t('_COURSE_RESET_SUCCESS', 'Course reset successfully');
                break;
            case 'course reset error':
                $message = Lang::t('_COURSE_RESET_ERROR', 'Course reset failed. Try again');
                break;
            case '':
                $message = '';
                break;
            default:
                $message = '';
                break;
        }

        return $message;
    }

    protected function _getJsArrayLevel()
    {
        $first = true;
        $output = '[';
        $model = new SubscriptionAlms();
        $list = $model->getUserLevelList();
        foreach ($list as $id_level => $level_translation) {
            if ($first) {
                $first = false;
            } else {
                $output .= ',';
            }
            $output .= '{"value":' . $this->json->encode($id_level) . ',"label":' . $this->json->encode($level_translation) . '}';
        }
        $output .= ']';

        return $output;
    }

    protected function _getJsArrayStatus()
    {
        $first = true;
        $output = '[';
        $model = new SubscriptionAlms();
        $list = $model->getUserStatusList();
        foreach ($list as $id_status => $status_translation) {
            if ($first) {
                $first = false;
            } else {
                $output .= ', ';
            }
            $output .= '{"value":' . $this->json->encode($id_status) . ',"label":' . $this->json->encode($status_translation) . '}';
        }
        $output .= ']';

        return $output;
    }

    protected function _getJsArrayLOStatus()
    {
        $first = true;
        $output = '[';
        $list = [
            'failed' => 'failed',
            'incomplete' => 'incomplete',
            'not attempted' => 'not attempted',
            'attempted' => 'attempted',
            'in-progress' => 'in-progress',
            'completed' => 'completed',
            'passed' => 'passed',
        ];
        foreach ($list as $id_status => $status_translation) {
            if ($first) {
                $first = false;
            } else {
                $output .= ', ';
            }
            $output .= '{"value":' . $this->json->encode($id_status) . ',"label":' . $this->json->encode($status_translation) . '}';
        }
        $output .= ']';

        return $output;
    }

    //----------------------------------------------------------------------------

    protected function _pill($label, $type)
    {
        return '<span class="cs-pill cs-pill-' . $type . '">' . $label . '</span>';
    }

    protected function _courseStatusType($status)
    {
        switch ((int) $status) {
            case 0:
                return 'ok';
            case 1:
                return 'progress';
            case 2:
                return 'done';
            case 3:
                return 'danger';
            default:
                return 'muted';
        }
    }

    protected function _loStatusType($status)
    {
        switch ($status) {
            case 'completed':
            case 'passed':
                return 'done';
            case 'failed':
                return 'danger';
            case 'in-progress':
            case 'incomplete':
            case 'attempted':
                return 'progress';
            default:
                return 'muted';
        }
    }

    protected function _shortDate($date)
    {
        $time = strtotime((string) $date);

        return $time ? date('j M Y H:i', $time) : (string) $date;
    }

    /** the kind of a learning object for people: the platform's own name of the type (scormorg => SCORM) */
    public static function loTypeLabel($type): string
    {
        return (string) Lang::t('_LONAME_' . $type, 'storage', [], false, ucfirst((string) $type));
    }

    public function showTask()
    {
        $view_all_perm = checkPerm('view_all', true, 'coursestats');

        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $total_users = $this->model->getCourseStatsTotal($this->idCourse, false);

        //apply sub admin filters, if needed
        if (!$view_all_perm) {
            $pagination = [
                'startIndex' => 0,
                'results' => 9999999999,
                'sort' => '',
                'dir' => 'asc',
            ];

            $list = $this->model->getCourseStatsList($pagination, $this->idCourse, $filter);

            //filter users
            require_once _base_ . '/lib/lib.preference.php';
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $idx = 0;
            foreach ($list as $record) {
                if (!in_array($record->idst, $ctrl_users)) {
                    // Elimino gli studenti non amministrati
                    unset($list[$idx]);
                }
                ++$idx;
            }
            $total_users = count($list);
        }

        $lo_totals = $this->model->getLOsTotalCompleted($this->idCourse);
        $_arr_js = [];
        foreach ($lo_totals as $id_lo => $total_lo) {
            $_arr_js[] = '{id:"lo_totals_' . $id_lo . '", total:"' . $total_lo . ' / ' . $total_users . '", '
                . 'percent:"' . number_format(($total_users > 0 ? $total_lo / $total_users : 0), 2) . ' %"}'; // no learners: DivisionByZeroError on PHP 8
        }
        $lo_totals_js = implode(',', $_arr_js);
        //WARNING: lo_list and lo_totals must have the same keys order

        $umodel = new UsermanagementAdm();
        $gmodel = new GroupmanagementAdm();

        $result_message = '';
        $res = Tangerine365\lib\Get::req('res', DOTY_STRING, '');
        switch ($res) {
            case 'ok_reset':
                $result_message = UIFeedback::info($this->_getErrorMessage('course reset success'));
                break;
            case 'err_reset':
                $result_message = UIFeedback::error($this->_getErrorMessage('course reset error'));
                break;
        }

        $params = [
            'id_user' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
            'id_course' => $this->idCourse,
            'lo_list' => $this->model->getCourseLOs($this->idCourse),
            'filter_text' => '',
            'filter_selection' => 0,
            'filter_orgchart' => 0,
            'filter_groups' => 0,
            'filter_descendants' => false,
            'is_active_advanced_filter' => false,
            'orgchart_list' => $umodel->getOrgChartDropdownList(),
            'groups_list' => $gmodel->getGroupsDropdownList(),
            'total_users' => (int) $total_users,
            'lo_totals_js' => $lo_totals_js,
            'lo_totals' => $lo_totals, // raw completions per learning object (1Gov summary panel)
            'status_list' => $this->_getJsArrayStatus(),
            'permissions' => $this->permissions,
            'result_message' => $result_message,
        ];

        $this->render('show', $params);
    }

    public function gettabledataTask()
    {
        $view_all_perm = checkPerm('view_all', true, 'coursestats');

        $startIndex = Tangerine365\lib\Get::req('start', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem'));
        $rowsPerPage = Tangerine365\lib\Get::req('length', DOTY_INT, $results);

        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');

        $pagination = [
            'startIndex' => $startIndex,
            'rowsPerPage' => $rowsPerPage,
            'results' => $results,
            'sort' => $sort ?? '',
            'dir' => $dir,
        ];
        $order = $_REQUEST['order'];
        if ($order) {
            $pagination['order_column'] = $order[0]['column'];
            $pagination['order_dir'] = $order[0]['dir'];
        }
        $search = $_REQUEST['search'];
        if ($search) {
            $pagination['search'] = $search['value'];
        } else {
            $pagination['search'] = null;
        }

        //get total from database and validate the results count
        $total = $this->model->getCourseStatsTotal($this->idCourse, $pagination, false);
        $total_filtered = $this->model->getCourseStatsTotal($this->idCourse, $pagination, true);

        if ($startIndex >= $total) {
            if ($total < $results) {
                $startIndex = 0;
            } else {
                $startIndex = $total - $results;
            }
        }

        $list = $this->model->getCourseStatsList($pagination, $this->idCourse);

        require_once _lms_ . '/lib/lib.subscribe.php';
        $cman = new CourseSubscribe_Manager();
        $arr_status = $cman->getUserStatus();
        $arr_level = $cman->getUserLevel();

        //format models' data
        $records = [];
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        //apply sub admin filters, if needed
        if (!$view_all_perm) {
            //filter users
            require_once _base_ . '/lib/lib.preference.php';
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $idx = 0;
            foreach ($list as $record) {
                if (!in_array($record->idst, $ctrl_users)) {
                    // Elimino gli studenti non amministrati
                    unset($list[$idx]);
                }
                ++$idx;
            }
            $total = count($list);
        }

        if (is_array($list)) {
            $lo_list = $this->model->getCourseLOs($this->idCourse);
            foreach ($list as $record) {
                $_userid = $acl_man->relativeId($record->userid);
                $filter_text = isset($filter_text)?$filter_text : '';
                $fullName = trim($record->firstname . ' ' . $record->lastname);
                $row = [
                    'userid' => '<a class="cs-user-link" href="./index.php?r=lms/coursestats/show_user&id_user=' . (int) $record->idst . '">' . Layout::highlight($fullName !== '' ? $fullName : $_userid, $filter_text) . '</a>'
                        . '<span class="cs-sub">' . Layout::highlight($_userid, $filter_text) . '</span>',
                    'level' => isset($arr_level[$record->level]) ? $arr_level[$record->level] : '',
                    'status' => $this->_pill(isset($arr_status[$record->status]) ? $arr_status[$record->status] : '', $this->_courseStatusType($record->status)),
                    'first_access' => $record->date_first_access ? $this->_shortDate($record->date_first_access) : Lang::t('_NEVER', ''),
                ];

                //get LO data
                $completed = 0;
                $loCells = [];
                foreach ($lo_list as $idOrg => $lo) {
                    if (isset($record->lo_status[$idOrg])) {
                        $loStatus = $record->lo_status[$idOrg];
                        if ($loStatus === 'completed') {
                            $label = Lang::t('_COMPLETED', 'standard');
                        } elseif ($loStatus == 'passed') {
                            $label = Lang::t('passed', 'standard');
                        } elseif ($loStatus == 'failed') {
                            $label = Lang::t('failed', 'standard');
                        } else {
                            $label = Lang::t($loStatus, 'standard');
                        }
                        $loCells[] = $this->_pill($label, $this->_loStatusType($loStatus));
                        if ($loStatus == 'completed' || $loStatus == 'passed') {
                            ++$completed;
                        }
                    } else {
                        $loCells[] = $this->_pill(Lang::t('_NOT_STARTED', 'standard'), 'muted');
                    }
                    if (useNewUi()) {
                        // a coloured chip per status, as on the other stats pages (these cells are not edited inline)
                        $state = (string) ($record->lo_status[$idOrg] ?? '');
                        $tone = in_array($state, ['completed', 'passed'], true) ? 'success'
                            : ($state === 'failed' ? 'danger' : ($state === '' || $state === 'not attempted' ? 'muted' : 'warning'));
                        $row['lo_' . $idOrg] = '<span class="og-badge og-badge--' . $tone . '">' . $row['lo_' . $idOrg] . '</span>';
                    }
                }

                if ($completed === 0 && !$record->date_complete) {
                    $row['completed'] = $this->_pill(Lang::t('_NONE', ''), 'warn');
                } else {
                    $row['completed'] = $this->_pill($completed . ' / ' . count($lo_list), $completed == count($lo_list) ? 'ok' : 'progress')
                        . ($record->date_complete ? '<span class="cs-sub">' . $this->_shortDate($record->date_complete) . '</span>' : '');
                }
                foreach ($loCells as $cell) {
                    $row[] = $cell;
                }
                $row['reset'] = '<a class="reset-course cs-reset-link" href="./index.php?r=lms/coursestats/resetCourse&id_user=' . (int) $record->idst . '&id_course=' . (int) (int)$this->idCourse. '">Reset</a>';

                $records[] = array_values($row);
            }
        }

        echo $this->json->encode([
            'data' => $records,
            'recordsFiltered' => $total_filtered,
            'recordsTotal' => $total,
        ]);
        exit;
    }

    public function show_userTask()
    {
        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if ($id_user <= 0) {
            //...
            return;
        }

        $smodel = new SubscriptionAlms();
        $arr_status = $smodel->getUserStatusList();

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;
        $user_info = $acl_man->getUser($id_user, false);
        $course_info = $this->model->getUserCourseInfo($this->idCourse, $id_user);
        $info = new stdClass();
        $info->userid = $acl_man->relativeId($user_info[ACL_INFO_USERID]);
        $info->firstname = $user_info[ACL_INFO_FIRSTNAME];
        $info->lastname = $user_info[ACL_INFO_LASTNAME];
        $info->course_status = isset($arr_status[$course_info->status]) ? $arr_status[$course_info->status] : '';
        $info->first_access = $course_info->date_first_access != '' ? Format::date($course_info->date_first_access, 'datetime', true) : Lang::t('_NEVER', '');
        $info->last_access = '';
        $info->date_complete = $course_info->date_complete != '' ? Format::date($course_info->date_complete, 'datetime', true) : Lang::t('_NONE', '');

        $params = [
            'id_course' => $this->idCourse,
            'id_user' => $id_user,
            'info' => $info,
            'status_list_js' => $this->_getJsArrayLOStatus(),
            'permissions' => $this->permissions,
            'base_url' => 'index.php?r=lms/coursestats/show',
        ];

        $this->render('show_user', $params);
    }

    public function getusertabledataTask()
    {
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem'));
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);

        $pagination = [];
        $pagination['startIndex'] = Tangerine365\lib\Get::req('start', DOTY_INT, 0);
        $pagination['rowsPerPage'] = Tangerine365\lib\Get::req('length', DOTY_INT, 10);
        $search = $_REQUEST['search'];
        if ($search) {
            $pagination['search'] = $search['value'];
        } else {
            $pagination['search'] = null;
        }
        $order = $_REQUEST['order'];
        if ($order) {
            $pagination['order_column'] = $order[0]['column'];
            $pagination['order_dir'] = $order[0]['dir'];
        }

        $list = $this->model->getCourseUserStatsList($pagination, $this->idCourse, $id_user, false);
        $total = $this->model->countTotalCourseUsersStats($this->idCourse, $id_user, $pagination['search'], false);
        $total_filtered = $this->model->countTotalCourseUsersStats($this->idCourse, $id_user, $pagination['search'], true);

        //format models' data
        $records = [];
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        if (is_array($list)) {
            $lo_list = $this->model->getCourseLOs($this->idCourse);
            foreach ($list as $record) {
                $path = str_replace('/root/', '', $record->path);
                $pathArray = explode('/', $path);
                foreach ($pathArray as &$p) {
                    $p = intval($p) * 1;
                }
                $path = implode('/', $pathArray);

                if ($last_access = $this->model->getUserScormHistoryTrackInfo($id_user, $record->idOrg)) {
                    $seconds_diff = strtotime('1970-01-01 ' . end($last_access)[3] . ' UTC');
                    $last_access = date('Y-m-d H:i:s', strtotime(end($last_access)[0]) - $seconds_diff);
                } else {
                    $last_access = $record->last_access;
                }

                $history = $this->model->getUserScormHistoryTrackInfo($id_user, $record->idOrg);
                $score = end($history)[1];
                $row = [
                    'id' => $record->idOrg,
                    'path' => $path,
                    'LO_name' => $record->title,
                    'LO_type' => $record->objectType ?: 'folder',
                    'LO_status' => $record->status,
                    'first_access' => $record->first_access,
                    'last_access' => $last_access,
                    'history' => $record->history,
                    'totaltime' => $this->model->roundTime($record->totaltime),
                    'score' => $score ?? $record->score,
                    'edit' => (property_exists($record, 'edit')) ? $record->edit : null,
                ];

                $records[] = $row;
            }
        }

        echo $this->json->encode([
            'data' => ($records),
            'recordsTotal' => $total,
            'recordsFiltered' => $total_filtered,
        ]);
        exit;
    }

    // esportazione xls
    public function getusertabledataxls($id_course, $id_user)
    {
        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem'));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');

        //get total from database and validate the results count
        $total = $this->model->getCourseUserStatsTotal($id_course, $id_user);
        if ($startIndex >= $total) {
            if ($total < $results) {
                $startIndex = 0;
            } else {
                $startIndex = $total - $results;
            }
        }

        $pagination = false;
        $list = $this->model->getCourseUserStatsList($pagination, $id_course, $id_user);

        //format models' data
        $output = '';

        if (is_array($list)) {
            foreach ($list as $record) {
                if ($last_access = $this->model->getUserScormHistoryTrackInfo($id_user, $record->idOrg)) {
                    $seconds_diff = strtotime('1970-01-01 ' . end($last_access)[3] . ' UTC');
                    $last_access = date('Y-m-d H:i:s', strtotime(end($last_access)[0]) - $seconds_diff);
                } else {
                    $last_access = $record->first_access;
                }
                $history = $this->model->getUserScormHistoryTrackInfo($id_user, $record->idOrg);

                $output .= '<tr>';
                $row = [
                    'LO_name' => $record->title,
                    'LO_type' => $record->objectType,
                    'LO_status' => $record->status != '' ? $record->status : 'not attempted',
                    'first_access' => Format::date($record->first_access, 'datetime', true),
                    'last_access' => Format::date($last_access, 'datetime', true),
                    'history' => $record->history,
                    'totaltime' => $this->model->roundTime($record->totaltime),
                    'score' => end($history)[1] ?? $record->score,
                    'edit' => $record->edit,
                ];

                foreach ($row as $row_data) {
                    $output .= '<td>' . $row_data . '</td>';
                }
                $output .= '</tr>';
            }
        }

        return $output;
    }

    public function show_user_objectTask()
    {
        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if ($id_user <= 0) {
            //...
            return;
        }

        $id_lo = Tangerine365\lib\Get::req('id_lo', DOTY_INT, -1);
        if ($id_lo <= 0) {
            //...
            return;
        }

        $result_message = '';
        $res = Tangerine365\lib\Get::req('res', DOTY_STRING, '');
        switch ($res) {
            case 'ok_reset':
                $result_message = UIFeedback::info($this->_getErrorMessage('reset success'));
                break;
            case 'err_reset':
                $result_message = UIFeedback::error($this->_getErrorMessage('reset error'));
                break;
        }

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;
        $user_info = $acl_man->getUser($id_user, false);
        $lo_info = $this->model->getLOInfo($id_lo);
        $course_info = $this->model->getUserCourseInfo($this->idCourse, $id_user);
        $track_info = $this->model->getUserTrackInfo($id_user, $id_lo);
        $track_history = $this->model->getUserScormHistoryTrackInfo($id_user, $id_lo);
        $total_session_time = $this->model->getUserScormHistoryTrackTotaltime($id_user, $id_lo);
        $test_score = $this->model->getLOScores($this->idCourse, $id_user, $id_lo)[$id_lo]->score ?? '-';

        $smodel = new SubscriptionAlms();
        $arr_status = $smodel->getUserStatusList();

        $info = new stdClass();
        $info->userid = $acl_man->relativeId($user_info[ACL_INFO_USERID]);
        $info->firstname = $user_info[ACL_INFO_FIRSTNAME];
        $info->lastname = $user_info[ACL_INFO_LASTNAME];

        $info->course_status = isset($arr_status[$course_info->status]) ? $arr_status[$course_info->status] : '-';
        $info->course_first_access = $course_info->date_first_access != '' ? Format::date($course_info->date_first_access, 'datetime', true) : Lang::t('_NEVER', '');
        $info->course_last_access = '';
        $info->course_date_complete = $course_info->date_complete != '' ? Format::date($course_info->date_complete, 'datetime', true) : Lang::t('_NONE', '');

        $tracked = is_object($track_info);
        $never = Lang::t('_NEVER', 'standard');

        $info->LO_name = $lo_info->title;
        $info->LO_type = $lo_info->objectType;
        $info->status = $tracked ? Lang::t($track_info->status, 'standard') : 'not attempted';
        $info->score = $track_history ? $track_history[count($track_history) - 1][1] : $test_score ?? '-';

        $info->first_access = $tracked ? Format::date($track_info->first_access, 'datetime', true) : $never;
        $info->last_access = $tracked ? Format::date($track_info->last_access, 'datetime', true) : $never;
        $info->first_complete = $tracked ? Format::date($track_info->first_complete, 'datetime', true) : $never;
        $info->last_complete = $tracked ? Format::date($track_info->last_complete, 'datetime', true) : $never;

        $id_track = $this->model->getTrackId($id_lo, $id_user);
        // 'object_lo' => $this->model->getLOTrackObject($id_track, $lo_info->objectType),
        $params = [
            'id_course' => $this->idCourse,
            'id_user' => $id_user,
            'id_lo' => $id_lo,
            'result_message' => $result_message,
            'from_user' => Tangerine365\lib\Get::req('from_user', DOTY_INT, 0) > 0,
            'tracked' => $tracked,
            'info' => $info,
            'object_lo' => $this->model->getLOTrackObject($id_track, $lo_info->objectType,false,$lo_info->idResource),
            'track_history' => $track_history,
            'total_session_time' => $total_session_time,
            'permissions' => $this->permissions,
        ];

        $this->render('show_user_object', $params);
    }

    public function show_objectTask()
    {
        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $id_lo = Tangerine365\lib\Get::req('id_lo', DOTY_INT, -1);
        if ($id_lo <= 0) {
            //...
            return;
        }

        $lo_info = $this->model->getLOInfo($id_lo);
        $info = new stdClass();

        $info->LO_name = $lo_info->title;
        $info->LO_type = $lo_info->objectType;
        $info->status = '';
        $info->score = '';

        $info->first_access = '';
        $info->last_access = '';
        $info->first_complete = '';
        $info->last_complete = '';

        $params = [
            'id_course' => $this->idCourse,
            'id_lo' => $id_lo,
            'info' => $info,
            'object_lo' => $this->model->getLOTrackObject(false, $lo_info->type),
            'permissions' => $this->permissions,
        ];

        $this->render('show_object', $params);
    }

    public function resetTask()
    {
        if (!$this->permissions['mod']) {
            //...
            return;
        }

        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if ($id_user <= 0) {
            //...
            return;
        }

        $id_lo = Tangerine365\lib\Get::req('id_lo', DOTY_INT, -1);
        if ($id_lo <= 0) {
            //...
            return;
        }

        $res = $this->model->resetTrack($id_lo, $id_user);
        $this->_auditLearnerTracking('Learning Object Tracking Reset', 'Learner tracking of a learning object reset', 'learner.lo_track_reset', $id_user, $res, ['Learning Object ID' => $id_lo]);
        Util::jump_to('index.php?r=lms/coursestats/show_user_object&id_user=' . (int) $id_user . '&id_lo=' . (int) $id_lo . '&res=' . ($res ? 'ok_reset' : 'err_reset'));
    }
    public function resetCourseTask()
    {
        if (!$this->permissions['mod']) {
            //...
            return;
        }

        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if ($id_user <= 0) {
            //...
            return;
        }

        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, -1);
        if ($id_course <= 0) {
            //...
            return;
        }

        $res = $this->model->resetCourse($id_course, $id_user);
        $prev_r = explode('?', $_SERVER['HTTP_REFERER']);
        Util::jump_to('index.php?'. $prev_r[1] . '&res=' . ($res ? 'ok_reset' : 'err_reset'));
    }

    public function inline_editorTask()
    {
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }
        if ((int) $this->idCourse <= 0) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid course')];
            echo $this->json->encode($output);

            return;
        }

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if ($id_user <= 0) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid user')];
            echo $this->json->encode($output);

            return;
        }

        $old_value = Tangerine365\lib\Get::req('old_value', DOTY_MIXED, false);
        $new_value = Tangerine365\lib\Get::req('new_value', DOTY_MIXED, false);

        if ($old_value === false || $new_value === false) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid data')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];
        $col = Tangerine365\lib\Get::req('col', DOTY_STRING, '');
        switch ($col) {
            case 'status':
                $smodel = new SubscriptionAlms($this->idCourse);
                $slist = $smodel->getUserStatusList();
                $res = $smodel->updateUserStatus($id_user, $new_value);
                $this->_auditLearnerTracking('Enrollment Status Change', 'Enrollment updated', 'enrollment.status_changed', $id_user, $res, [], [
                    'status' => ['label' => 'Status', 'old' => (string) $old_value, 'new' => isset($slist[$new_value]) ? $slist[$new_value] : (string) $new_value],
                ]);
                $output['success'] = $res ? true : false;
                $output['new_value'] = isset($slist[$new_value]) ? $slist[$new_value] : '';
                break;

            default:
                $output['success'] = false;
                $output['message'] = $this->_getErrorMessage('invalid column');
        }
        echo $this->json->encode($output);
    }

    public function user_inline_editorTask()
    {
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        if ((int) $this->idCourse <= 0) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid course')];
            echo $this->json->encode($output);

            return;
        }

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if ($id_user <= 0) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid user')];
            echo $this->json->encode($output);

            return;
        }

        $id_lo = Tangerine365\lib\Get::req('id_lo', DOTY_INT, -1);
        if ($id_lo <= 0) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid lo')];
            echo $this->json->encode($output);

            return;
        }

        $old_value = Tangerine365\lib\Get::req('old_value', DOTY_MIXED, false);
        $new_value = Tangerine365\lib\Get::req('new_value', DOTY_MIXED, false);

        if ($old_value === false || $new_value === false) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid data')];
            echo $this->json->encode($output);

            return;
        }

        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orglib.php');
        require_once _lms_ . '/lib/lib.param.php';

        $repoDb = new OrgDirDb($this->idCourse);
        $folder = $repoDb->getFolderById($id_lo);
        $id_resource = $folder->otherValues[REPOFIELDIDRESOURCE];
        $id_param = $folder->otherValues[ORGFIELDIDPARAM];
        $idReference = getLOParam($id_param, 'idReference');

        require_once _lms_ . '/class.module/track.object.php';
        $lo_info = $this->model->getLOInfo($id_lo);

        switch ($lo_info->objectType) {
            case 'faq':
                require_once _lms_ . '/class.module/track.faq.php';
                $itemtrack = new Track_Faq(null);
                break;
            case 'glossary':
                require_once _lms_ . '/class.module/track.glossary.php';
                $itemtrack = new Track_Glossary(null);
                break;
            case 'htmlpage':
                require_once _lms_ . '/class.module/track.htmlpage.php';
                $itemtrack = new Track_Htmlpage(null);
                break;
            case 'item':
                require_once _lms_ . '/class.module/track.item.php';
                $itemtrack = new Track_Item(null, $id_user);
                break;
            case 'link':
                require_once _lms_ . '/class.module/track.link.php';
                $itemtrack = new Track_Link(null);
                break;
            case 'poll':
                require_once _lms_ . '/class.module/track.poll.php';
                $itemtrack = new Track_Poll(null);
                break;
            case 'scormorg':
                require_once _lms_ . '/modules/scorm/scorm_items_track.php';
                $itemtrack = new Scorm_ItemsTrack(null, $GLOBALS['prefix_lms']);
                break;
            case 'test':
                require_once _lms_ . '/class.module/track.test.php';
                $itemtrack = new Track_Test(null);
                break;
            default: // plugin LO added management
                $object_type = $lo_info->objectType;
                $query = "SELECT classNameTrack, fileNameTrack FROM %lms_lo_types WHERE objectType = '$object_type'";
                $res = sql_query($query);
                if ($row = sql_fetch_row($res)) {
                    list($classNameTrack, $fileNameTrack) = $row;
                    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . "/class.module/$fileNameTrack");
                    $itemtrack = new $classNameTrack(null);
                }
                break;
        }

        list($exist, $idTrack) = $itemtrack->getIdTrack($idReference, $id_user, $id_resource, true);

        if (!$exist) {
            require_once _lms_ . '/class.module/track.object.php';
            $track_lo = new Track_Object($idTrack);
            $track_lo->createTrack($idReference, $idTrack, $id_user, date('Y-m-d H:i:s'), 'not attempted', $lo_info->objectType);
        }

        $output = [];
        $col = Tangerine365\lib\Get::req('col', DOTY_STRING, '');
        switch ($col) {
            case 'LO_status':
                $res = $this->model->changeLOUserStatus($id_lo, $id_user, $new_value);
                $this->_auditLearnerTracking('Learning Object Tracking Edit', 'Learner tracking of a learning object changed manually', 'learner.lo_track_changed', $id_user, $res, ['Learning Object ID' => $id_lo], [
                    'LO_status' => ['label' => 'Status', 'old' => (string) $old_value, 'new' => (string) $new_value],
                ]);
                $output['success'] = $res ? true : false;
                $output['new_value'] = $new_value;
                break;

            case 'first_access':
                $res = $this->model->changeLOUserFirstAccess($id_lo, $id_user, $new_value);
                $this->_auditLearnerTracking('Learning Object Tracking Edit', 'Learner tracking of a learning object changed manually', 'learner.lo_track_changed', $id_user, $res, ['Learning Object ID' => $id_lo], [
                    'first_access' => ['label' => 'First access', 'old' => (string) $old_value, 'new' => (string) $new_value],
                ]);
                $output['new_value'] = $new_value;
                break;

            case 'last_access':
                $res = $this->model->changeLOUserLastAccess($id_lo, $id_user, $new_value);
                $this->_auditLearnerTracking('Learning Object Tracking Edit', 'Learner tracking of a learning object changed manually', 'learner.lo_track_changed', $id_user, $res, ['Learning Object ID' => $id_lo], [
                    'last_access' => ['label' => 'Last access', 'old' => (string) $old_value, 'new' => (string) $new_value],
                ]);
                $output['success'] = $res ? true : false;
                $output['new_value'] = $new_value;
                break;

            case 'first_complete':
                $res = $this->model->changeLOUserFirstComplete($id_lo, $id_user, $new_value);
                $this->_auditLearnerTracking('Learning Object Tracking Edit', 'Learner tracking of a learning object changed manually', 'learner.lo_track_changed', $id_user, $res, ['Learning Object ID' => $id_lo], [
                    'first_complete' => ['label' => 'First completion', 'old' => (string) $old_value, 'new' => (string) $new_value],
                ]);
                $output['success'] = $res ? true : false;
                $output['new_value'] = $new_value;
                break;

            case 'last_complete':
                $res = $this->model->changeLOUserLastComplete($id_lo, $id_user, $new_value);
                $this->_auditLearnerTracking('Learning Object Tracking Edit', 'Learner tracking of a learning object changed manually', 'learner.lo_track_changed', $id_user, $res, ['Learning Object ID' => $id_lo], [
                    'last_complete' => ['label' => 'Last completion', 'old' => (string) $old_value, 'new' => (string) $new_value],
                ]);
                $output['success'] = $res ? true : false;
                $output['new_value'] = $new_value;
                break;

            default:
                $output['success'] = false;
                $output['message'] = $this->_getErrorMessage('invalid column');
        }
        echo $this->json->encode($output);
    }


    protected function _formatCsvValue($value, $delimiter)
    {
        if ($value === null) {
            $value = '';
        }

        $value = (string) $value;
        $value = str_replace($delimiter, $delimiter . $delimiter, $value);

        return $delimiter . $value . $delimiter;
    }


    protected function _formatXlsValue($str)
    {
        $str = preg_replace("/\t/", '\\t', $str);
        $str = preg_replace("/\r?\n/", '\\n', $str);
        if (strstr($str, '"')) {
            $str = '"' . str_replace('"', '""', $str) . '"';
        }

        return $str;
    }

    public function export_csvTask()
    {
        //check permissions
        if (!$this->permissions['view']) {
            Util::jump_to('index.php?r=lms/coursestats/show');
        }

        $view_all_perm = checkPerm('view_all', true, 'coursestats');

        require_once _base_ . '/lib/lib.download.php';

        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $separator = ',';
        $delimiter = '"';
        $line_end = "\r\n";

        // Add UTF-8 BOM for proper Excel rendering
        $output = "\xEF\xBB\xBF" . 'sep=,' . $line_end;
        $lo_list = $this->model->getCourseLOs($this->idCourse);
        $lo_total = count($lo_list);

        $head = [];
        $head[] = $this->_formatCsvValue(Lang::t('_USERNAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_NAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_LASTNAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_LEVEL', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_STATUS', 'standard'), $delimiter);
        foreach ($lo_list as $id_lo => $lo_info) {
            $head[] = $this->_formatCsvValue($lo_info->title, $delimiter);
            $head[] = $this->_formatCsvValue($lo_info->title . "(Score)", $delimiter);
            $head[] = $this->_formatCsvValue($lo_info->title . "(Total Time Spent)", $delimiter);
        }
        $head[] = $this->_formatCsvValue(Lang::t('_COMPLETED', 'course'), $delimiter);
        $head[] = $this->_formatCsvValue("First Access Date", $delimiter);
        $head[] = $this->_formatCsvValue(ucwords(Lang::t('_COMPLETION_DATE', 'course')), $delimiter);

        $output .= implode($separator, $head) . $line_end;

        $records = $this->model->getCourseStatsList(false, $this->idCourse, false);

        //apply sub admin filters, if needed
        if (!$view_all_perm) {
            //filter users
            require_once _base_ . '/lib/lib.preference.php';
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $idx = 0;
            foreach ($records as $record) {
                if (!in_array($record->idst, $ctrl_users)) {
                    // Elimino gli studenti non amministrati
                    unset($records[$idx]);
                }
                ++$idx;
            }
        }

        if (!empty($records)) {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            require_once _lms_ . '/lib/lib.subscribe.php';
            $cman = new CourseSubscribe_Manager();
            $arr_status = $cman->getUserStatus();
            $arr_level = $cman->getUserLevel();

            if (is_array($records)) {
                foreach ($records as $record) {
                    $row = [];
                    $row[] = $acl_man->relativeId($record->userid);
                    $row[] = $record->firstname;
                    $row[] = $record->lastname;
                    $row[] = isset($arr_level[$record->level]) ? $arr_level[$record->level] : '';
                    $row[] = isset($arr_status[$record->status]) ? $arr_status[$record->status] : '';
                    $num_completed = 0;
                    foreach ($lo_list as $id_lo => $lo_info) {
                        $_lo_status = isset($record->lo_status[$id_lo]) ? $record->lo_status[$id_lo] : 'not-started';
                        $row[] = $_lo_status;
                        if ($_lo_status == 'completed' || $_lo_status == 'passed') {
                            ++$num_completed;
                        }
                        $history = $this->model->getUserScormHistoryTrackInfo($record->idst, $id_lo);
                        $test_score = $this->model->getLOScores($this->idCourse, $record->idst, $id_lo)[$id_lo]->score ?? '-';
                        $totaltime = $this->model->getUserScormHistoryTrackTotaltime($record->idst, $id_lo);

                        if ($totaltime === '00:00:00') {
                            $totaltime = $this->model->getUserTestHistoryTrackInfo($record->idst, $id_lo)[0]['duration']
                                ?? $this->model->getUserCommonHistoryTrackInfo($record->idst, $id_lo)[0]['duration']
                                ?? '00:00:00';
                        }

                        $score = end($history)[1];
                        $row[] = $score ?? $test_score;
                        $row[] = $totaltime;
                    }
                    $row[] = $num_completed . ' of ' . $lo_total;
                    $row[] = $record->date_first_access ?? '-';
                    $row[] = $record->date_complete ?? 'TBD';

                    //format row and produce a string text to add to CSV file
                    $csv_row = [];
                    foreach ($row as $row_data) {
                        $csv_row[] = $this->_formatCsvValue($row_data, $delimiter);
                    }

                    $output .= implode($separator, $csv_row) . $line_end;
                }
            }
        }
        sendStrAsFile($output, 'coursestats_export_' . date('Ymd') . '.csv');
    }

    public function export_csv3Task()
    {
        //check permissions
        if (!$this->permissions['view']) {
            Util::jump_to('index.php?r=lms/coursestats/show');
        }

        require_once _base_ . '/lib/lib.download.php';

        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $separator = ',';
        $delimiter = '"';
        $line_end = "\r\n";
        $pagination = false;

        // Add UTF-8 BOM for proper Excel rendering
        $output = "\xEF\xBB\xBF";
        $lo_list = $this->model->getCourseLOs($this->idCourse);
        $lo_total = count($lo_list);

        $records = $this->model->getCourseStatsList(false, $this->idCourse, false);
        if (!empty($records)) {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            require_once _lms_ . '/lib/lib.subscribe.php';
            $cman = new CourseSubscribe_Manager();
            $arr_status = $cman->getUserStatus();
            $arr_level = $cman->getUserLevel();

            if (is_array($records)) {
                foreach ($records as $record) {
                    // Dati anagrafici partecipante
                    $rowa = [];
                    $rowa[] = Lang::t('_PARTICIPANT_DATA', 'standard') . ' :';
                    $rowa[] = Lang::t('_USERNAME', 'standard') . ' : ' . $acl_man->relativeId($record->userid);
                    $rowa[] = Lang::t('_NAME', 'standard') . ' : ' . $record->firstname;
                    $rowa[] = Lang::t('_LASTNAME', 'standard') . ' : ' . $record->lastname;
                    $rowa[] = Lang::t('_LEVEL', 'standard') . ' : ';
                    $rowa[] = isset($arr_level[$record->level]) ? $arr_level[$record->level] : '';
                    $rowa[] = Lang::t('_STATUS', 'standard') . ' : ';
                    $rowa[] = isset($arr_status[$record->status]) ? $arr_status[$record->status] : '';
                    $rowa[] = '';
                    $rowa[] = '';
                    $rowa[] = '';
                    $rowa[] = '';

                    $num_completed = 0;
                    $csv_row = [];
                    foreach ($rowa as $row_data) {
                        $csv_row[] = $this->_formatCsvValue($row_data, $delimiter);
                    }
                    $output .= implode($separator, $csv_row) . $line_end;
                    //Intestazione  LO
                    $head = [];
                    $head[] = $this->_formatCsvValue(Lang::t('_SUBJECT_NAME', 'standard'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_TYPE', 'standard'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_STATUS', 'standard'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_DATE_FIRST_ACCESS', 'standard'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_DATE_LAST_ACCESS', 'standard'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_ACCESS_IN_DETAIL', 'standard'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_DATE', 'standard'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_DURATION', 'course'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_RESULT', 'course'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_TOTAL_ACCESS_TIME', 'course'), $delimiter);
                    $head[] = $this->_formatCsvValue(Lang::t('_SCORE', 'standard'), $delimiter);

                    $output .= implode($separator, $head) . $line_end;
                    // dettaglio LO
                    $list = $this->model->getCourseUserStatsList2csv($pagination, $this->idCourse, $record->idst);

                    if (is_array($list)) {
                        foreach ($list as $recordlo) {
                            $history = $recordlo->history;

                            if (is_array($history)) {
                                foreach ($history as $key => $history_rec) {
                                    if ($key == 0) {
                                        $row = [];
                                        $row = [
                                            'LO_name' => $recordlo->title,
                                            'LO_type' => $recordlo->objectType,
                                            'LO_status' => $recordlo->status != '' ? $recordlo->status : 'not attempted',
                                            'first_access' => Format::date($recordlo->first_access, 'datetime', true),
                                            'last_access' => Format::date($recordlo->last_access, 'datetime', true),
                                            'history_attempt' => $key + 1,
                                            'history_date' => Format::date($history_rec[0], 'datetime', true),
                                            'history_duration' => $history_rec[3],
                                            'history_status' => $history_rec[4],
                                            'totaltime' => $recordlo->totaltime,
                                            'score' => $history_rec[2] ?? $recordlo->score,
                                        ];
                                    } else {
                                        $row = [];
                                        $row = [
                                            'LO_name' => '',
                                            'LO_type' => '',
                                            'LO_status' => '',
                                            'first_access' => '',
                                            'last_access' => '',
                                            'history_attempt' => $key + 1,
                                            'history_date' => Format::date($history_rec[0], 'datetime', true),
                                            'history_duration' => $history_rec[3],
                                            'history_status' => $history_rec[4],
                                            'totaltime' => '',
                                            'score' => '',
                                        ];
                                    }
                                    // aggiungi una riga per ogni record storico accessi
                                    $csv_row = [];
                                    foreach ($row as $row_data) {
                                        $csv_row[] = $this->_formatCsvValue($row_data, $delimiter);
                                    }
                                    $output .= implode($separator, $csv_row) . $line_end;
                                }
                            } else {
                                $row = [];
                                $row = [
                                    'LO_name' => $recordlo->title,
                                    'LO_type' => $recordlo->objectType,
                                    'LO_status' => $recordlo->status != '' ? $record->status : 'not attempted',
                                    'first_access' => Format::date($recordlo->first_access, 'datetime', true),
                                    'last_access' => Format::date($recordlo->last_access, 'datetime', true),
                                    'history_attempt' => 'nd',
                                    'history_date' => 'nd',
                                    'history_duration' => 'nd',
                                    'history_status' => 'nd',
                                    'totaltime' => $recordlo->totaltime,
                                    'score' => $recordlo->score,
                                ];
                                $csv_row = [];

                                foreach ($row as $row_data) {
                                    $csv_row[] = $this->_formatCsvValue($row_data, $delimiter);
                                }
                                $output .= implode($separator, $csv_row) . $line_end;
                            }
                        } // each recordlo
                    } // is array list
                    //format row and produce a string text to add to CSV file
                }
            }
        }
        sendStrAsFile($output, 'coursestats_export_' . date('Ymd') . '.csv');
    }

    public function export_XlsTask()
    {
        //check permissions
        if (!$this->permissions['view']) {
            Util::jump_to('index.php?r=lms/coursestats/show');
        }

        require_once _base_ . '/lib/lib.download.php';

        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $output = '';
        $lo_list = $this->model->getCourseLOs($this->idCourse);
        $lo_total = count($lo_list);
        $output = '<table border="1">';
        $records = $this->model->getCourseStatsList(false, $this->idCourse, false);
        if (!empty($records)) {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            require_once _lms_ . '/lib/lib.subscribe.php';
            $cman = new CourseSubscribe_Manager();
            $arr_status = $cman->getUserStatus();
            $arr_level = $cman->getUserLevel();

            if (is_array($records)) {
                foreach ($records as $record) {
                    // Dati anagrafici partecipante
                    $output .= '<tr>';
                    $rowa = [];
                    $rowa[] = Lang::t('_PARTICIPANT_DATA', 'standard') . ' :';
                    $rowa[] = Lang::t('_USERNAME', 'standard') . ' : ' . $acl_man->relativeId($record->userid);
                    $rowa[] = Lang::t('_NAME', 'standard') . ' : ' . $record->firstname;
                    $rowa[] = Lang::t('_LASTNAME', 'standard') . ' : ' . $record->lastname;
                    $rowa[] = Lang::t('_LEVEL', 'standard') . ' : ';
                    $rowa[] = isset($arr_level[$record->level]) ? $arr_level[$record->level] : '';
                    $rowa[] = Lang::t('_STATUS', 'standard') . ' : ';
                    $rowa[] = isset($arr_status[$record->status]) ? $arr_status[$record->status] : '';
                    $rowa[] = '';

                    $num_completed = 0;

                    foreach ($rowa as $row_data) {
                        $output .= '<th>' . $row_data . '</th>';
                    }
                    $output .= '</tr>';
                    //Intestazione  LO
                    $output .= '<tr>';
                    $head = [];
                    $head[] = Lang::t('_SUBJECT_NAME', 'standard');
                    $head[] = Lang::t('_TYPE', 'standard');
                    $head[] = Lang::t('_STATUS', 'standard');
                    $head[] = Lang::t('_DATE_FIRST_ACCESS', 'standard');
                    $head[] = Lang::t('_DATE_LAST_ACCESS', 'standard');
                    $head[] = Lang::t('_ACCESS_IN_DETAIL', 'standard');
                    $head[] = Lang::t('_TOTAL_ACCESS_TIME', 'course');
                    $head[] = Lang::t('_SCORE', 'standard');
                    foreach ($head as $row_data) {
                        $output .= '<th>' . $row_data . '</th>';
                    }
                    $output .= '</tr>';

                    $dettaglio = $this->getusertabledataxls($this->idCourse, $record->idst);
                    // dettaglio LO

                    if ($dettaglio) {
                        $output .= $dettaglio;
                    }
                }
            }
        }
        $output .= '</table>';
        sendStrAsFile($output, 'coursestats_export_' . date('Ymd') . '.xlsx');
        exit();
    }

    public function export_Xls2Task()
    {
        //check permissions
        if (!$this->permissions['view']) {
            Util::jump_to('index.php?r=lms/coursestats/show');
        }

        require_once _base_ . '/lib/lib.download.php';

        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, $this->idCourse);
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }
        $output = '';
        $smodel = new SubscriptionAlms();
        $arr_status = $smodel->getUserStatusList();

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;
        $user_info = $acl_man->getUser($id_user, false);
        $course_info = $this->model->getUserCourseInfo($id_course, $id_user);
        $info = new stdClass();
        $info->userid = $acl_man->relativeId($user_info[ACL_INFO_USERID]);
        $info->firstname = $user_info[ACL_INFO_FIRSTNAME];
        $info->lastname = $user_info[ACL_INFO_LASTNAME];
        $info->course_status = isset($arr_status[$course_info->status]) ? $arr_status[$course_info->status] : '';
        $info->first_access = $course_info->date_first_access != '' ? Format::date($course_info->date_first_access, 'datetime', true) : Lang::t('_NEVER', '');
        $info->last_access = '';
        $info->date_complete = $course_info->date_complete != '' ? Format::date($course_info->date_complete, 'datetime', true) : Lang::t('_NONE', '');

        $output = '<table border="1">';
        // Dati anagrafici partecipante
        $output .= '<tr>';
        $rowa = [];
        $rowa[] = Lang::t('_PARTICIPANT_DATA', 'standard');
        $rowa[] = Lang::t('_USERNAME', 'standard') . ' : ' . $acl_man->relativeId($info->userid);
        $rowa[] = Lang::t('_NAME', 'standard') . ' : ' . $info->firstname;
        $rowa[] = Lang::t('_LASTNAME', 'standard') . ' : ' . $info->lastname;
        $rowa[] = '';
        $rowa[] = '';
        $rowa[] = Lang::t('_DATE_FIRST_ACCESS', 'standard') . ' : ' . $info->first_access;
        $rowa[] = Lang::t('_STATUS', 'standard') . ' : ' . $info->course_status;
        $rowa[] = '';

        $num_completed = 0;

        foreach ($rowa as $row_data) {
            $output .= '<th>' . $row_data . '</th>';
        }
        $output .= '</tr>';
        //Intestazione  LO
        $output .= '<tr>';
        $head = [];
        $head[] = Lang::t('_SUBJECT_NAME', 'standard');
        $head[] = Lang::t('_TYPE', 'standard');
        $head[] = Lang::t('_STATUS', 'standard');
        $head[] = Lang::t('_DATE_FIRST_ACCESS', 'standard');
        $head[] = Lang::t('_DATE_LAST_ACCESS', 'standard');
        $head[] = Lang::t('_ACCESS_IN_DETAIL', 'standard');
        $head[] = Lang::t('_TOTAL_ACCESS_TIME', 'course');
        $head[] = Lang::t('_SCORE', 'standard');
        foreach ($head as $row_data) {
            $output .= '<th>' . $row_data . '</th>';
        }
        $output .= '</tr>';

        $dettaglio = $this->getusertabledataxls($id_course, $id_user);
        // dettaglio LO

        if ($dettaglio) {
            $output .= $dettaglio;
        }

        $output .= '</table>';

        sendStrAsFile($output, 'coursestats_export_' . date('Ymd') . '.xls');

        exit();
    }

    public function export_Csv4Task()
    {
        //check permissions
        if (!$this->permissions['view']) {
            Util::jump_to('index.php?r=coursestats/show');
        }

        require_once _base_ . '/lib/lib.download.php';

        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $separator = "\t";
        $delimiter = "'";
        $line_end = "\r\n";
        $pagination = false;
        // Add UTF-8 BOM for proper Excel rendering
        $output = "\xEF\xBB\xBF";
        $lo_list = $this->model->getCourseLOs($this->idCourse);
        $lo_total = count($lo_list);

        $records = $this->model->getCourseStatsList(false, $this->idCourse, false);
        if (!empty($records)) {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            require_once _lms_ . '/lib/lib.subscribe.php';
            $cman = new CourseSubscribe_Manager();
            $arr_status = $cman->getUserStatus();
            $arr_level = $cman->getUserLevel();

            if (is_array($records)) {
                foreach ($records as $record) {
                    // Dati anagrafici partecipante
                    $rowa = [];
                    $rowa[] = Lang::t('_PARTICIPANT_DATA', 'standard') . ' :';
                    $rowa[] = Lang::t('_USERNAME', 'standard') . ' : ' . $acl_man->relativeId($record->userid);
                    $rowa[] = Lang::t('_NAME', 'standard') . ' : ' . $record->firstname;
                    $rowa[] = Lang::t('_LASTNAME', 'standard') . ' : ' . $record->lastname;
                    $rowa[] = Lang::t('_LEVEL', 'standard') . ' : ';
                    $rowa[] = isset($arr_level[$record->level]) ? $arr_level[$record->level] : '';
                    $rowa[] = Lang::t('_STATUS', 'standard') . ' : ';
                    $rowa[] = isset($arr_status[$record->status]) ? $arr_status[$record->status] : '';
                    $rowa[] = '';
                    $rowa[] = '';
                    $rowa[] = '';
                    $rowa[] = '';

                    $num_completed = 0;
                    $csv_row = [];
                    foreach ($rowa as $row_data) {
                        $csv_row[] = $this->_formatXlsValue($row_data);
                    }
                    $output .= implode($separator, $csv_row) . $line_end;
                    //Intestazione  LO
                    $head = [];
                    $head[] = Lang::t('_SUBJECT_NAME', 'standard');
                    $head[] = Lang::t('_TYPE', 'standard');
                    $head[] = Lang::t('_STATUS', 'standard');
                    $head[] = Lang::t('_DATE_FIRST_ACCESS', 'standard');
                    $head[] = Lang::t('_DATE_LAST_ACCESS', 'standard');
                    $head[] = Lang::t('_ACCESS_IN_DETAIL', 'standard');
                    $head[] = Lang::t('_DATE', 'standard');
                    $head[] = Lang::t('_DURATION', 'course');
                    $head[] = Lang::t('_RESULT', 'course');
                    $head[] = Lang::t('_TOTAL_ACCESS_TIME', 'course');
                    $head[] = Lang::t('_SCORE', 'standard');

                    $output .= implode($separator, $head) . $line_end;
                    // dettaglio LO
                    $list = $this->model->getCourseUserStatsList2csv($pagination, $this->idCourse, $record->idst);

                    if (is_array($list)) {
                        foreach ($list as $recordlo) {
                            $history = $recordlo->history;

                            if (is_array($history)) {
                                foreach ($history as $key => $history_rec) {
                                    if ($key == 0) {
                                        $row = [];
                                        $row = [
                                            'LO_name' => $recordlo->title,
                                            'LO_type' => $recordlo->objectType,
                                            'LO_status' => $recordlo->status != '' ? $recordlo->status : 'not attempted',
                                            'first_access' => Format::date($recordlo->first_access, 'datetime', true),
                                            'last_access' => Format::date($recordlo->last_access, 'datetime', true),
                                            'history_attempt' => $key + 1,
                                            'history_date' => Format::date($history_rec[0], 'datetime', true),
                                            'history_duration' => $history_rec[3],
                                            'history_status' => $history_rec[4],
                                            'totaltime' => $recordlo->totaltime,
                                            'score' => $history_rec[2] ?? $recordlo->score,
                                        ];
                                    } else {
                                        $row = [];
                                        $row = [
                                            'LO_name' => '',
                                            'LO_type' => '',
                                            'LO_status' => '',
                                            'first_access' => '',
                                            'last_access' => '',
                                            'history_attempt' => $key + 1,
                                            'history_date' => Format::date($history_rec[0], 'datetime', true),
                                            'history_duration' => $history_rec[3],
                                            'history_status' => $history_rec[4],
                                            'totaltime' => '',
                                            'score' => '',
                                        ];
                                    }
                                    // aggiungi una riga per ogni record storico accessi
                                    $csv_row = [];
                                    foreach ($row as $row_data) {
                                        $csv_row[] = $this->_formatXlsValue($row_data);
                                    }
                                    $output .= implode($separator, $csv_row) . $line_end;
                                }
                            } else {
                                $row = [];
                                $row = [
                                    'LO_name' => $recordlo->title,
                                    'LO_type' => $recordlo->objectType,
                                    'LO_status' => $recordlo->status != '' ? $record->status : 'not attempted',
                                    'first_access' => Format::date($recordlo->first_access, 'datetime', true),
                                    'last_access' => Format::date($recordlo->last_access, 'datetime', true),
                                    'history_attempt' => 'nd',
                                    'history_date' => 'nd',
                                    'history_duration' => 'nd',
                                    'history_status' => 'nd',
                                    'totaltime' => $recordlo->totaltime,
                                    'score' => $recordlo->score,
                                ];
                                $csv_row = [];

                                foreach ($row as $row_data) {
                                    $csv_row[] = $this->_formatXlsValue($row_data);
                                }
                                $output .= implode($separator, $csv_row) . $line_end;
                            }
                        } // each recordlo
                    } // is array list
                }
            }
        }
        sendStrAsFile($output, 'coursestats_export_' . date('Ymd') . '.csv');
        exit();
    }

    public function export_csv2Task()
    {
        //check permissions
        if (!$this->permissions['view']) {
            Util::jump_to('index.php?r=coursestats/show');
        }

        require_once _base_ . '/lib/lib.download.php';

        if ((int) $this->idCourse <= 0) {
            //...
            return;
        }

        $separator = ',';
        $delimiter = '"';
        $line_end = "\r\n";
        $pagination = false;
        $this->idCourse = Tangerine365\lib\Get::req('id_course', DOTY_INT, $this->idCourse);
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);

        // Add UTF-8 BOM for proper Excel rendering
        $output = "\xEF\xBB\xBF";

        $head = [];
        $head[] = $this->_formatCsvValue(Lang::t('_NAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_TYPE', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_STATUS', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_DATE_FIRST_ACCESS', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_DATE_LAST_ACCESS', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_ACCESS_IN_DETAIL', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_DATE', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_DURATION', 'course'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_RESULT', 'course'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_TOTAL_ACCESS_TIME', 'course'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_SCORE', 'standard'), $delimiter);

        $output .= implode($separator, $head) . $line_end;

        $list = $this->model->getCourseUserStatsList2csv($pagination, $this->idCourse, $id_user);

        $records = [];
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        if (is_array($list)) {
            foreach ($list as $record) {
                $row = [
                    'LO_name' => $record->title,
                    'LO_type' => $record->objectType,
                    'LO_status' => $record->status != '' ? $record->status : 'not attempted',
                    'first_access' => Format::date($record->first_access, 'datetime', true),
                    'last_access' => Format::date($record->last_access, 'datetime', true),
                    'history_attempt' => 'nd',
                    'history_date' => 'nd',
                    'history_duration' => 'nd',
                    'history_status' => 'nd',
                    'totaltime' => $record->totaltime,
                    'score' => $record->score,
                ];
                $history = $record->history;

                if (is_array($history)) {
                    foreach ($history as $key => $history_rec) {
                        if ($key == 0) {
                            $row = [
                                'LO_name' => $record->title,
                                'LO_type' => $record->objectType,
                                'LO_status' => $record->status != '' ? $record->status : 'not attempted',
                                'first_access' => Format::date($record->first_access, 'datetime', true),
                                'last_access' => Format::date($record->last_access, 'datetime', true),
                                'history_attempt' => $key + 1,
                                'history_date' => Format::date($history_rec[0], 'datetime', true),
                                'history_duration' => $history_rec[3],
                                'history_status' => $history_rec[4],
                                'totaltime' => $record->totaltime,
                                'score' => $record->score,
                            ];
                        } else {
                            $row = [
                                'LO_name' => '',
                                'LO_type' => '',
                                'LO_status' => '',
                                'first_access' => '',
                                'last_access' => '',
                                'history_attempt' => $key + 1,
                                'history_date' => Format::date($history_rec[0], 'datetime', true),
                                'history_duration' => $history_rec[3],
                                'history_status' => $history_rec[4],
                                'totaltime' => '',
                                'score' => '',
                            ];
                        }
                        // aggiungi una riga per ogni record storico accessi
                        $csv_row = [];
                        foreach ($row as $row_data) {
                            $csv_row[] = $this->_formatCsvValue($row_data, $delimiter);
                        }
                        $output .= implode($separator, $csv_row) . $line_end;
                    } // each
                } else {
                    $csv_row = [];
                    foreach ($row as $row_data) {
                        $csv_row[] = $this->_formatCsvValue($row_data, $delimiter);
                    }
                    $output .= implode($separator, $csv_row) . $line_end;
                }
            } // each list
        } // is array list
        sendStrAsFile($output, 'course_user_stats_export_' . $id_user . '_' . date('Ymd') . '.csv');
    }

    public function exportUsageStatistics()
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $course_man = new Man_Course();
        $course_user = $course_man->getIdUserOfLevel($this->idCourse);

        //apply sub admin filters, if needed
        if (!$view_all_perm && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == '/framework/level/admin') {
            //filter users
            require_once _base_ . '/lib/lib.preference.php';
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $course_user = array_intersect($course_user, $ctrl_users);
        }

        $usersList = &$acl_man->getUsers($course_user);

        $queryTime = 'SELECT idUser, SUM((UNIX_TIMESTAMP(lastTime) - UNIX_TIMESTAMP(enterTime))) as time FROM %lms_tracksession WHERE idCourse = ' . (int) $this->idCourse . ' GROUP BY idUser';
        $totalTimesResult = sql_query($queryTime);

        $totalTimes = [];
        foreach ($totalTimesResult as $totalTime) {
            $totTime = $totalTime['time'];
            $hours = (int) ($totTime / 3600);
            $minutes = (int) (($totTime % 3600) / 60);
            $seconds = (int) ($totTime % 60);
            if ($minutes < 10) {
                $minutes = '0' . $minutes;
            }
            if ($seconds < 10) {
                $seconds = '0' . $seconds;
            }

            $totalTimes[$totalTime['idUser']] = ['time' => $totalTime['time'], 'timeString' => $hours . 'h ' . $minutes . 'm ' . $seconds . 's '];
        }

        $separator = ',';
        $delimiter = '"';
        $lineEnd = "\r\n";
        $head = [];
        $output = 'sep=,' . $lineEnd;
        $head[] = $this->_formatCsvValue(Lang::t('_USERNAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_LASTNAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_FIRSTNAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_USER_TOTAL_TIME', 'statistic'), $delimiter);

        $output = implode($separator, $head) . $lineEnd;

        foreach ($usersList as $userInfo) {
            $rowData = [
                $acl_man->relativeId($userInfo[ACL_INFO_USERID]),
                $userInfo[ACL_INFO_LASTNAME],
                $userInfo[ACL_INFO_FIRSTNAME],
                $totalTimes[$userInfo[ACL_INFO_IDST]]['timeString'],
            ];
            $csvRow = [];
            foreach ($rowData as $rowDatum) {
                $csvRow[] = $this->_formatCsvValue($rowDatum, $delimiter);
            }
            $output .= implode($separator, $csvRow) . $lineEnd;
        }

        require_once _base_ . '/lib/lib.download.php';
        sendStrAsFile($output, 'course_usage_statistics' . date('Ymd') . '.csv');
    }
}
