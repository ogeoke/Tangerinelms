<?php
declare(strict_types=1);
/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\JitsiMeet;
use Forma;
use stdClass;
use FormaLms\lib\Get;
use FormaLms\lib\Session\SessionManager;

class JitsiMeet{

    public $jitsiUrl;

    protected $acl_man;

    protected $model;

    public function __construct()
    {
        $this->model = new \JitsimeetLms();
        $this->jitsiUrl = Get::sett('jitsimeet_url','https://meet.jit.si/');
        $this->acl_man = \FormaLms\lib\Forma::getAclManager();
        addJs('plugins/JitsiMeet/', 'jitsimeet.js');
        addCss2('plugins/JitsiMeet/', 'jitsimeet.css');
        // \Util::get_css(\FormaLms\lib\Get::rel_path('base').'/plugins/JitsiMeet/jitsimeet.css',true,true);
    }

    public function name()
    {
        return Plugin::getName();
    }

    private static function show_meetings(&$url){
        checkPerm('view');
        //$mod_perm = checkPerm('mod');

        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');
        $idMeeting = \FormaLms\lib\Get::req('idMeeting', DOTY_MIXED, '');

        $msg=\FormaLms\lib\Get::req('res', DOTY_ALPHANUM, '');
        switch ($msg) {
            case 'ins_ok': \UIFeedback::info("Meeting Created Successfully!"); break;
            case 'ins_err': \UIFeedback::error("There was an error while creating the meeting"); break;
            case 'upd_ok': \UIFeedback::info("Meeting status updated successfully!"); break;
            case 'upd_err': \UIFeedback::error("There was an error while updating the meeting"); break;
            case 'del_ok': \UIFeedback::info("Meeting deleted Successfully!"); break;
            case 'del_err': \UIFeedback::error("There was an error while deleting the meeting"); break;
            case 'err': \UIFeedback::error(\Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $lang = \FormaLanguage::createInstance('jitsimeet', 'lms');

        $GLOBALS['page']->setWorkingZone('content');
        $GLOBALS['page']->add(
                    getTitleArea($lang->def('_VIDEOCONFERENCE'), 'conference')
                    . '<div class="std_block">');

        if (checkPerm('mod', true)) {
            self::getMeetingFormGUI($url,$idMeeting);
        }
        $tableData = '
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
        $self = new self();
        $meetingData = $self->model->getMeetings(null,$idCourse);
        if(!empty($meetingData)){
            foreach($meetingData as $meetingInfo){
                $disableDelete = 'disabled';
                $deleteUrl = '#';
                $disableEdit = '';//'disabled';
                $editUrl = '#';
                $currentUser =\FormaLms\lib\FormaUser::getCurrentUser();
                if (($currentUser->getUserLevelId() == ADMIN_GROUP_GODADMIN || $currentUser->getIdst() == $meetingInfo['created_by']) && $meetingInfo['status'] != 'live') {
                    $disableDelete = '';
                    $disableEdit = '';
                    $editUrl = $url->getUrl('op=edit&idMeeting='.$meetingInfo['meeting_id']);
                    $deleteUrl = $url->getUrl('op=delete&idMeeting='.$meetingInfo['meeting_id']);
                }
                $allowStart = checkPerm('mod', true);
                $tableData .= '<tr>
                        <td>'.$meetingInfo['title'].'</td>
                        <td>'.$meetingInfo['meeting_id'].'</td>
                        <td>'.$meetingInfo['description'].'</td>
                        <td>'.(!empty($meetingInfo['meeting_date']) ? \Format::date($meetingInfo['meeting_date'], 'date') : '').'</td>
                        <td>'.date('g:i A', strtotime($meetingInfo["start_time"])) . (!empty($meetingInfo['end_time']) ? ' - ' . date('g:i A', strtotime($meetingInfo["end_time"])) : '') .'<br>('.$meetingInfo["timezone"].')</td>
                        <td>'.ucfirst($meetingInfo['created_by_user']).'</td>
                        <td>'.$meetingInfo['status_label'].'</td>
                        <td>
                        <a style="color:white;" class="btn btn-primary btn-edit-confirm btn-sm" title="Edit" href="'.$editUrl.'"  '.$disableEdit.'><i class="fa fa-edit"></i> edit</a>

                        <button type="button" class="btn btn-success btn-view btn-sm" title="view meeting" data-href="ajax.adm_server.php?r=lms/jitsimeet/getinfo" data-id="'.$meetingInfo['meeting_id'].'"><i class="fa fa-eye"></i> view meeting</button>

                        <a style="color:white;" class="btn btn-danger btn-delete-confirm btn-sm" title="Delete" href="'.$deleteUrl.'" onclick="return deleteMeeting(this);" '.$disableDelete.'><i class="fa fa-trash"></i> delete</a>';
                $tableData .= '</td></tr>';
            }
        }

        $tableData .='</tbody></table>';
        $GLOBALS['page']->add($tableData);
        $GLOBALS['page']->add(self::getMeetingModal());
    }

    private static function getMeetingFormGUI(&$url,$meeting_id=null){
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');
        $courselist = self::getCourseList($idCourse);
        $courseOptions = '';
        if(!empty($courselist)){
            foreach($courselist as $course){
                if($course['idCourse'] == $idCourse){
                    $courseOptions .= '<option value="'.$course['idCourse'].'" selected="selected">'.ucwords($course['course_title']).'</option>';
                }else{
                    $courseOptions .= '<option value="'.$course['idCourse'].'">'.ucwords($course['course_title']).'</option>';
                }
            }
        }
        $self = new self();
        $meetingInfo =[];
        if(!empty($meeting_id)){
            $meetingInfo = $self->model->getMeetings($meeting_id);
        }
        $editMode = (!empty($meeting_id) && !empty($meetingInfo));

        $saveButttonText = $editMode ? 'Update Meeting' : 'Save Meeting';

        if (checkPerm('mod', true)) {
            $GLOBALS['page']->add('<div class="nofloat"></div></div>');
            $GLOBALS['page']->add('
                <div class="col-sm-12">
                    <div class="panel panel-default">
                        <div class="panel-heading">
                            <h4 class = "panel-title" style="color:var(--color-primary);">
                                <a data-toggle = "collapse" href = "#test"><i class="fa fa-plus"></i> &nbsp;&nbsp;CREATE NEW MEETING</a>
                            </h4>
                            <div class="pull right">
                                <a href="#" data-perform="panel-collapse">

                                </a>
                            </div>
                        </div>
                        <div id = "test" class = "panel-collapse collapse '.($editMode ? 'in aria-expanded="true" ' : '').'">
                            <div class="panel-body">
                            '. \Form::openForm('create_conference', $url->getUrl('op=savemeeting'))
                            .  \Form::openElementSpace()
                            . ($editMode ? '<input type="hidden" name="meeting_id" id="meeting_id" value="'.self::getInfoValue($meetingInfo, 'meeting_id').'">' : '')
                            . '<div class="row" style="margin-bottom: 10px;">
                                    <div class="col-sm-6">
                                        <div class="form-group">
                                            <label  for="title"class="col-md-12">Meeting Title</label>
                                            <div class="col-sm-12">
                                                <input type="text" class="form-control" id="title" name="title" placeholder="Meeting title" value="'.self::getInfoValue($meetingInfo, 'title').'" required/>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="row" style="margin-bottom: 10px;">
                                            <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label  for="meeting_date" class="col-md-12">Meeting Date</label>
                                                    <div class="col-sm-12">
                                                        <input type="date" class="form-control" id="meeting_date" name="meeting_date" placeholder="Meeting Date" value="'.self::getInfoValue($meetingInfo, 'meeting_date').'" required/>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label  for="timezone" class="col-md-12">Timezone</label>
                                                    <div class="col-sm-12">
                                                        <select id="timezone" name="timezone" class="form-control form-select select2" data-placeholder="Select Courses" style="width: 100%;">
                                                            <option value="">Select Timezone</option>
                                                            '.self::getTimezonesOptions(self::getInfoValue($meetingInfo, 'timezone')).'
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row" style="margin-bottom: 10px;">
                                    <div class="col-sm-6">
                                        <div class="form-group">
                                            <label  for="course" class="col-md-12">Course</label>
                                            <div class="col-sm-12">
                                                <select id="course" name="course" class="form-control form-select select2" data-placeholder="Select Courses" style="width: 100%;">
                                                    <option value="">Select Course</option>
                                                    '.$courseOptions.'
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="row" style="margin-bottom: 10px;">
                                            <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label  for="start_time"class="col-md-12">Start Time</label>
                                                    <div class="col-sm-12">
                                                        <input type="time" class="form-control" id="start_time" name="start_time" placeholder="Meeting Start Time" value="'.(isset($meetingInfo['start_time']) &&  !empty($meetingInfo['start_time']) ? date('h:i',strtotime($meetingInfo['start_time'])) : '00:00').'" required/>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label  for="end_time" class="col-md-12">End Time</label>
                                                    <div class="col-sm-12">
                                                        <input type="time" class="form-control" id="end_time" name="end_time" placeholder="Meeting End Time" value="'.(isset($meetingInfo['end_time']) &&  !empty($meetingInfo['end_time']) ? date('h:i',strtotime($meetingInfo['end_time'])) : '00:00').'" />
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row" style="margin-bottom: 10px;">
                                    <div class="col-sm-6">
                                        <div class="form-group">
                                            <label  for="description"class="col-md-12">Description</label>
                                            <div class="col-sm-12">
                                                <textarea row="5" class="form-control" name="description" id="description" placeholder="Enter meeting description here">'.self::getInfoValue($meetingInfo, 'description').'</textarea>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label  for="status" class="col-md-12">Status</label>
                                                    <div class="col-sm-12">
                                                        <select class="form-control form-select" id="status" name="status">
                                                            <option value="pending" '.(self::getInfoValue($meetingInfo, 'status')  == 'pending' ? 'selected' : '').'>Pending</option>
                                                            <option value="live" '.(self::getInfoValue($meetingInfo, 'status')  == 'live' ? 'selected' : '').'>Live</option>
                                                            <option value="expired" '.(self::getInfoValue($meetingInfo, 'status')  == 'expired' ? 'selected' : '').'>Expired</option>
                                                        </select>
                                                    </div>
                                                </div>
                                        </div>
                                    </div>
                                </div>'
                            .  \Form::closeElementSpace()
                            .  \Form::openButtonSpace()
                            .  \Form::getButton('create_meeting', 'create_meeting', $saveButttonText)
                            .  \Form::closeButtonSpace()
                            .  \Form::closeForm()
                            .'</div>
                        </div>
                    </div>
                </div>
            ');

        }
    }

    private static function getInfoValue(array $meetinginfo, string $key,string $default=''){
        if(empty($meetinginfo) || empty($key)){
            return '';
        }
        return (isset($meetinginfo[$key]) ? $meetinginfo[$key] : $default);
    }
    private static function getCourseList($courseid=null)
    {
        $courseidQry = "";
        if($courseid){
            $courseidQry = " AND idCourse='$courseid' ";
        }
        $query = "SELECT idCourse,code, CONCAT([name], ' - [', code,']') AS course_title FROM %lms_course WHERE course_type <> 'assessment' $courseidQry ORDER BY [name]";
        $rs = sql_query($query);
        $course_info = [];
        if (sql_num_rows($rs) > 0) {
            while ($info = sql_fetch_assoc($rs)) {
                $course_info[] = $info;
            }
        }

        return $course_info;
    }

    private static function save_meeting(&$url){
        checkPerm('view');
        //$mod_perm = checkPerm('mod');

        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');
        $self = new self();
        $lang = \FormaLanguage::createInstance('jitsimeet', 'lms');
        if(isset($_POST['create_meeting'])){
            $title = $_POST["title"];
            $meeting_date = $_POST['meeting_date'];
            $meeting_date = substr($meeting_date, 0, 10);
            $course = $_POST["course"] ?? '';
            $timezone = $_POST["timezone"];
            $start_time = $_POST["start_time"];
            $end_time = $_POST["end_time"] ?? '';
            $description = $_POST["description"] ?? '';
            $status = $_POST["status"] ?? 'pending';
            $created_by = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();

            if (isset($_POST['meeting_id']) && !empty($_POST['meeting_id'])) {
                $meeting_id = $_POST['meeting_id'];

                // Check if meeting exists
                $checkQuery = "SELECT 1 FROM learning_jitsimeet WHERE meeting_id = '$meeting_id'";
                $res = sql_query($checkQuery);

                if ($res && sql_num_rows($res) > 0) {
                    // Update existing meeting
                    $updateQuery = "UPDATE learning_jitsimeet
                        SET course_id = '$course', title = '$title', description = '$description', timezone = '$timezone', meeting_date = '$meeting_date', start_time = '$start_time', end_time = '$end_time', status = '$status', updated_at = GETDATE()
                        WHERE meeting_id = '$meeting_id'";

                    if (sql_query($updateQuery)) {
                        \Util::jump_to('index.php?modname=jitsimeet&op=show&res=upd_ok');
                    } else {
                        \Util::jump_to('index.php?modname=jitsimeet&op=show&res=upd_err');
                    }
                } else {
                    \Util::jump_to('index.php?modname=jitsimeet&op=show&res=upd_err');
                }
            }
            else {
                // Create new meeting
                $meeting_id = $self->model->getNextMeetingId();
                $jitsiUrl = clone($url);
                $jitsiUrl->setStdQuery('r=lms/jitsimeet/startmeeting&meeting_id=' . $meeting_id);

                $insquery = "INSERT INTO learning_jitsimeet
                (meeting_id, course_id, title, description, timezone, meeting_date, start_time, end_time, created_by, status)
                VALUES
                ('$meeting_id', '$course', '$title', '$description', '$timezone', '$meeting_date', '$start_time', '$end_time', '$created_by', '$status')";

                $res = sql_query($insquery);
                if ($res) {
                    \Util::jump_to('index.php?modname=jitsimeet&op=show&res=ins_ok');
                } else {
                    \Util::jump_to('index.php?modname=jitsimeet&op=show&res=ins_err');
                }
            }
        }
    }

    private static function delete_meeting(&$url){
        $idMeeting = \FormaLms\lib\Get::req('idMeeting', DOTY_MIXED, '');

        if (checkPerm('mod', true) & !empty($idMeeting)) {
            $checkQuery = "DELETE FROM learning_jitsimeet WHERE meeting_id = '$idMeeting'";
            $res = sql_query($checkQuery);

            if ($res) {
                \Util::jump_to('index.php?modname=jitsimeet&op=show&res=del_ok');
            } else {
                \Util::jump_to('index.php?modname=jitsimeet&op=show&res=del_err');
            }
        }
    }

    public static function getTimezonesOptions($selectedTimezone = null) {
        $timezones = timezone_identifiers_list();
        $options = '';

        if(empty($selectedTimezone)){
            $selectedTimezone = date_default_timezone_get();
        }

        foreach ($timezones as $timezone) {
            $selected = ($timezone == $selectedTimezone) ? 'selected' : '';
            $options .= '<option value="' . $timezone . '" ' . $selected . '>' . $timezone . '</option>';
        }

        return $options;
    }

    public static function getMeetingModal(){
        return '<div class="modal fade" tabindex="-1" role="dialog" id="modal_jitsimeeting">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <span class="modal-title">Meeting Details</span>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">×</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="container container_jitsimeeting">
                            <div class="row ">
                                <div class="col-md-4">
                                    <label>Title</label>
                                </div>
                                <div class="col-md-8">
                                    <p id="meeting_title"></p>
                                </div>
                            </div>
                            <div class="row ">
                                <div class="col-md-4">
                                    <label>Description</label>
                                </div>
                                <div class="col-md-8">
                                    <p id="meeting_description"></p>
                                </div>
                            </div>
                            <div class="row ">
                                <div class="col-md-4">
                                    <label>Course</label>
                                </div>
                                <div class="col-md-8">
                                    <p id="meeting_course"></p>
                                </div>
                            </div>
                            <div class="row ">
                                <div class="col-md-4">
                                    <label>Time Zone</label>
                                </div>
                                <div class="col-md-8">
                                    <p id="meeting_timezone"></p>
                                </div>
                            </div>
                            <div class="row ">
                                <div class="col-md-4">
                                    <label>Meeting Date</label>
                                </div>
                                <div class="col-md-8">
                                    <p id="meeting_date"></p>
                                </div>
                            </div>
                            <div class="row my-3">
                                <div class="col-md-4">
                                    <label>Meeting Time</label>
                                </div>
                                <div class="col-md-8">
                                    <p id="meeting_time"></p>
                                </div>
                            </div>
                            <div class="row ">
                                <div class="col-md-4">
                                    <label>Created By</label>
                                </div>
                                <div class="col-md-8">
                                    <p id="meeting_created_by"></p>
                                </div>
                            </div>
                            <div class="row ">
                                <div class="col-md-4">
                                    <label>Status</label>
                                </div>
                                <div class="col-md-8">
                                    <p id="meeting_status"><label class="label label-danger">Expired</label></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <div class="row">
                            <div class="col-md-12">
                                <button class="form-control forma-button forma-button-v1" id="close_btn" data-dismiss="modal">
                                    Close
                                </button>
                                <a href="#" id="joinbtn" class="form-control forma-button" id="join_btn">
                                    Join/Start Meeting
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>';
    }

    public function dispatchOperation($op)
    {
        require_once _base_ . '/lib/lib.urlmanager.php';
        $url = &\UrlManager::getInstance();
        $url->setStdQuery('modname=jitsimeet&op=show');

        if (isset($_POST['undo'])) {
            $op = 'list';
        }

        switch ($op) {
            case 'show':
            case 'edit':
                self::show_meetings($url);
                break;
            case 'savemeeting':
                self::save_meeting($url);
                break;
            case 'delete':
                self::delete_meeting($url);
                break;
            default:
                self::show_meetings($url);
        }
    }

}