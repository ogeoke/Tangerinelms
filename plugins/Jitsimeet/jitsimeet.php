<?php
declare(strict_types=1);
/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Jitsimeet;
use stdClass;
use Tangerine365\lib\Get;
use Tangerine365\lib\Session\SessionManager;

if (!class_exists('Plugin\Jitsimeet\jitsimeet')) {
    class jitsimeet
    {

        public $jitsiUrl;

        protected $acl_man;

        protected $model;

        public function __construct()
        {
            $this->model = new \JitsimeetLms();
            $this->jitsiUrl = Get::sett('jitsimeet_url', 'https://meet.jit.si/');
            $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            addJs('plugins/Jitsimeet/', 'jitsimeet.js?v=' . time());
            addCss2('plugins/Jitsimeet/', 'jitsimeet.css?v=' . time());
        }

        public function name()
        {
            return Plugin::getName();
        }

        private function show_meetings(&$url)
        {
            checkPerm('view');
            //$mod_perm = checkPerm('mod');

            $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
            $idCourse = $session->get('idCourse');
            $idMeeting = \Tangerine365\lib\Get::req('idMeeting', DOTY_MIXED, '');

            $msg = \Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '');
            switch ($msg) {
                case 'ins_ok':
                    \UIFeedback::info("Meeting Created Successfully!");
                    break;
                case 'ins_err':
                    \UIFeedback::error("There was an error while creating the meeting");
                    break;
                case 'upd_ok':
                    \UIFeedback::info("Meeting status updated successfully!");
                    break;
                case 'upd_err':
                    \UIFeedback::error("There was an error while updating the meeting");
                    break;
                case 'del_ok':
                    \UIFeedback::info("Meeting deleted Successfully!");
                    break;
                case 'del_err':
                    \UIFeedback::error("There was an error while deleting the meeting");
                    break;
                case 'err':
                    \UIFeedback::error(\Lang::t('_OPERATION_FAILURE', 'standard'));
                    break;
            }

            $lang = \Tangerine365Language::createInstance('jitsimeet', 'lms');

            $GLOBALS['page']->setWorkingZone('content');
            $GLOBALS['page']->add(
                getTitleArea($lang->def('_VIDEOCONFERENCE'), 'conference')
                . '<div class="std_block">');

            if (checkPerm('mod', true)) {
                $savelink = "index.php?modname=jitsimeet&op=savemeeting";
                $formGUI = $this->model->getMeetingFormGUI($savelink, $idMeeting, $idCourse);
                $GLOBALS['page']->add($formGUI);
            }
            $tabsGui = '<ul class="nav nav-tabs forma-nav-tabs">
                    <li class="active">
                        <a data-toggle="tab" href="#tab_active" class="nav-link">
                            Active
                        </a>
                    </li>
                    <li class="">
                        <a data-toggle="tab" href="#tab_history" class="nav-link">
                            History
                        </a>
                    </li>
                </ul>

                <div class="tab-content forma-tab-content">';

            $activeTab = '<div class="tab-pane active" id="tab_active">
        <table class="table table-hover table-striped jitsimeet-table" id="jitsimeet-table" width="100%">
        <thead>
            <tr>
                <th scope="col">Title</th>
                <th scope="col">Meeting ID</th>
                <th scope="col">Description</th>
                <th scope="col">Meeting Date</th>
                <th scope="col">Meeting Time</th>
                <th scope="col">Created By</th>
                <th scope="col">Status</th>
                <th scope="col">Action</th>
            </tr>
        </thead>
        <tbody>';
            $activeMeetingData = $this->model->getMeetings(null, $idCourse);
            if (!empty($activeMeetingData)) {
                foreach ($activeMeetingData as $meetingInfo) {
                    if ($meetingInfo['status'] == 'expired') {
                        continue;
                    }
                    $disableDelete = 'disabled';
                    $deleteUrl = '#';
                    $disableEdit = '';//'disabled';
                    $editUrl = $url->getUrl('op=edit&idMeeting=' . $meetingInfo['meeting_id']);
                    $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
                    $meetingAdm = false;
                    if ((isSuperAdmin() || $currentUser->getIdst() == $meetingInfo['created_by'])) {
                        $meetingAdm = true;
                    }
                    if ((isSuperAdmin() || $currentUser->getIdst() == $meetingInfo['created_by']) && $meetingInfo['status'] != 'ongoing') {
                        $disableDelete = '';
                        $deleteUrl = $url->getUrl('op=delete&idMeeting=' . $meetingInfo['meeting_id']);
                    }
                    $activeTab .= '<tr>
                    <td>' . $meetingInfo['title'] . '</td>
                    <td>' . $meetingInfo['meeting_id'] . '</td>
                    <td>' . $meetingInfo['description'] . '</td>
                    <td>' . (!empty($meetingInfo['meeting_date']) ? \Format::date($meetingInfo['meeting_date'], 'date') : '') . '</td>
                    <td>' . date('g:i A', strtotime($meetingInfo["start_time"])) . (!empty($meetingInfo['end_time']) ? ' - ' . date('g:i A', strtotime($meetingInfo["end_time"])) : '') . '<br>(' . $meetingInfo["timezone"] . ')</td>
                    <td>' . ucfirst($meetingInfo['created_by_user']) . '</td>
                    <td>' . $meetingInfo['status_label'] . '</td>
                    <td>
                        <div class="btn-group">
                            <button type="button" class="forma-button dropdown-toggle" data-toggle="dropdown">
                            Actions&nbsp;
                            </button>
                            <ul class="dropdown-menu">';
                    if ($meetingAdm) {
                        $activeTab .= '<li><a href="' . $editUrl . '"  ' . $disableEdit . ' title="Edit">Edit Meeting</a></li>';
                    }
                    $activeTab .= '
                                    <li><a href="ajax.adm_server.php?r=lms/jitsimeet/getinfo&meetingid=' . $meetingInfo['meeting_id'] . '" class="btn-view" title="view meeting">View Meeting</a></li>';
                    if ($meetingAdm) {
                        $activeTab .= '<li><a class="btn-delete-confirm" title="Delete Meeting" href="' . $deleteUrl . '" ' . (empty($disableDelete) ? ' onclick="return confirm(\'Are you sure you want to delete this meeting?\')" ' : '') . $disableDelete . '>Delete Meeting</a></li>';
                    }
                    $activeTab .= '
                            </ul>
                        </div>
                    </td>
                    </tr>';
                }
            }
            $activeTab .= '</tbody></table></div>';


            $historyTab = '<div class="tab-pane" id="tab_history">
        <table class="table table-hover table-striped jitsimeet-history-table" id="jitsimeet-history-table" width="100%">
        <thead>
            <tr>
                <th scope="col">Title</th>
                <th scope="col">Meeting ID</th>
                <th scope="col">Description</th>
                <th scope="col">Meeting Date</th>
                <th scope="col">Meeting Time</th>
                <th scope="col">Created By</th>
                <th scope="col">Status</th>
                <th scope="col">Action</th>
            </tr>
        </thead>
        <tbody>';

            $meetingData = $this->model->getMeetings(null, $idCourse, true);
            if (!empty($meetingData)) {
                foreach ($meetingData as $meetingInfo) {
                    $disableDelete = 'disabled';
                    $deleteUrl = '#';
                    $disableEdit = '';//'disabled';
                    $editUrl = '#';
                    $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
                    $meetingAdm = false;
                    if ((isSuperAdmin() || $currentUser->getIdst() == $meetingInfo['created_by'])) {
                        $meetingAdm = true;
                    }
                    if ((isSuperAdmin() || $currentUser->getIdst() == $meetingInfo['created_by']) && $meetingInfo['status'] != 'ongoing') {
                        $disableDelete = '';
                        $disableEdit = '';
                        $editUrl = $url->getUrl('op=edit&idMeeting=' . $meetingInfo['meeting_id']);
                        $deleteUrl = $url->getUrl('op=delete&idMeeting=' . $meetingInfo['meeting_id']);
                    }
                    $allowStart = checkPerm('mod', true);
                    $historyTab .= '<tr>
                    <td>' . $meetingInfo['title'] . '</td>
                    <td>' . $meetingInfo['meeting_id'] . '</td>
                    <td>' . $meetingInfo['description'] . '</td>
                    <td>' . (!empty($meetingInfo['meeting_date']) ? \Format::date($meetingInfo['meeting_date'], 'date') : '') . '</td>
                    <td>' . date('g:i A', strtotime($meetingInfo["start_time"])) . (!empty($meetingInfo['end_time']) ? ' - ' . date('g:i A', strtotime($meetingInfo["end_time"])) : '') . '<br>(' . $meetingInfo["timezone"] . ')</td>
                    <td>' . ucfirst($meetingInfo['created_by_user']) . '</td>
                    <td>' . $meetingInfo['status_label'] . '</td>
                    <td>
                        <div class="btn-group">
                            <button type="button" class="forma-button dropdown-toggle" data-toggle="dropdown">
                            Actions&nbsp;
                            </button>
                            <ul class="dropdown-menu">';
                    if ($meetingAdm) {
                        $historyTab .= '<li><a href="' . $editUrl . '"  ' . $disableEdit . ' title="Edit">Edit Meeting</a></li>';
                    }
                    $historyTab .= '<li><a href="ajax.adm_server.php?r=lms/jitsimeet/getinfo&meetingid=' . $meetingInfo['meeting_id'] . '" class="btn-view" title="view meeting">View Meeting</a></li>';
                    if ($meetingAdm) {
                        $historyTab .= '
                                <li><a href="ajax.adm_server.php?r=lms/jitsimeet/getparticipants&meetingid=' . $meetingInfo['meeting_id'] . '" class="btn-participant" title="view participants">View Participants</a></li>
                                <li><a class="btn-delete-confirm" title="Delete" href="' . $deleteUrl . '" ' . (empty($disableDelete) ? ' onclick="return confirm(\'Are you sure you want to delete this meeting?\')" ' : '') . $disableDelete . '>Delete Meeting</a></li>';
                    }
                    $historyTab .= '
                            </ul>
                        </div>
                    </td>
                    </tr>';
                }
            }

            $historyTab .= '</tbody></table></div>';


            $fullTabContent = $tabsGui . $activeTab . $historyTab . '</div>';
            $GLOBALS['page']->add($fullTabContent);
            $GLOBALS['page']->add($this->model->getMeetingModal());
            $GLOBALS['page']->add('<div class="nofloat"></div></div>');
        }

        private function save_meeting(&$url)
        {
            $mod_perm = checkPerm('mod');

            if (isset($_POST['create_meeting'])) {
                $meetingData = [
                    'title' => $_POST["title"] ?? '',
                    'meeting_date' => substr($_POST['meeting_date'], 0, 10) ?? '',
                    'course' => $_POST["course"] ?? '',
                    'timezone' => $_POST["timezone"] ?? '',
                    'start_time' => $_POST["start_time"] ?? '',
                    'end_time' => $_POST["end_time"] ?? '',
                    'description' => $_POST["description"] ?? '',
                    'status' => $_POST["status"] ?? 'pending' ?? '',
                    'created_by' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() ?? '',
                    'meeting_id' => $_POST['meeting_id'] ?? '',
                ];

                $existing = empty($meetingData['meeting_id']) ? null : $this->model->getMeetingByMeetingId($meetingData['meeting_id']);
                if ($existing !== null && !$this->mayChange($existing)) {
                    \Util::jump_to('index.php?modname=jitsimeet&op=show&res=upd_err');
                }
                $res = $this->model->saveMeeting($meetingData);

                $redirectUrl = 'index.php?modname=jitsimeet&op=show&res=';
                if ($res['success']) {
                    \Events::trigger('core.logger.activitylog', [
                        'action' => "Video Conference Creation",
                        'details' => "Video Conference Created:<br>" .
                        "Course ID:  ".$_POST['course']." <br>".
                        "Meeting Title: ".$_POST['title'] . "<br>",
                        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                        'other_info' => ''
                    ]);
                    $redirectUrl .= $res['type'] == 'update' ? 'upd_ok' : 'ins_ok';
                } else {
                    $redirectUrl .= $res['type'] == 'update' ? 'upd_err' : 'ins_err';
                }

                \Util::jump_to($redirectUrl);

            }
        }

        /** Edit or delete an existing meeting: its managers, or a course moderator within the meeting's tenant. */
        private function mayChange(array $meeting): bool
        {
            return $this->model->canManageMeeting($meeting)
                || (checkPerm('mod', true) && $this->model->inMeetingTenant($meeting));
        }

        private function delete_meeting(&$url)
        {
            $idMeeting = \Tangerine365\lib\Get::req('idMeeting', DOTY_MIXED, '');

            $meeting = empty($idMeeting) ? null : $this->model->getMeetingByMeetingId($idMeeting);
            if ($meeting !== null && $this->mayChange($meeting)) {
                $checkQuery = "DELETE FROM learning_jitsimeet WHERE meeting_id = '" . sql_escape_string((string) $idMeeting) . "'";
                $res = sql_query($checkQuery);

                if ($res) {
                    \Events::trigger('core.logger.activitylog', [
                        'action' => "Video Conference Deletion",
                        'details' => "Video Conference Deleted:<br>" .
                        "Meeting ID: ".$idMeeting . "<br>",
                        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                        'other_info' => ''
                    ]);
                    \Util::jump_to('index.php?modname=jitsimeet&op=show&res=del_ok');
                } else {
                    \Util::jump_to('index.php?modname=jitsimeet&op=show&res=del_err');
                }
            }
        }

        public function dispatchOperation($op)
        {
            require_once _base_ . '/lib/lib.urlmanager.php';
            $url = &\UrlManager::getInstance();
            $url->setStdQuery('modname=jitsimeet&op=show');
            $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
            $idCourse = $session->get('idCourse');

            if (isset($_POST['undo'])) {
                $op = 'show';
            }
            if (empty($idCourse)) {
                \Util::jump_to("index.php?r=lms/mycourses/show");
            }
            switch ($op) {
                case 'show':
                case 'edit':
                    $this->show_meetings($url);
                    break;
                case 'savemeeting':
                    $this->save_meeting($url);
                    break;
                case 'delete':
                    $this->delete_meeting($url);
                    break;
                default:
                    $this->show_meetings($url);
            }
        }

    }
}
