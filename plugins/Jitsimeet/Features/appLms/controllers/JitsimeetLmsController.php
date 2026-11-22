<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');


class JitsimeetLmsController extends LmsController
{
    public const mod_name = 'jitsimeet';
    public $name = 'jitsimeet';

    protected $model;
    protected $queryString;
    protected $requestObj;
    protected $json;
    protected $cssPath;
    protected $jsPath;


    public function init()
    {
        YuiLib::load('base,tabview');
        $this->model = new JitsimeetLms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->json = new Services_JSON();
        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Jitsimeet/jitsimeet.css?v='.time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Jitsimeet/jitsimeet.js?v='.time();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Jitsimeet/Features/appLms/views';
    }

    /**
     * The meeting when the current user may open it ($manage: edit, delete, moderate); otherwise answers 403 and stops.
     * Meetings are only reachable within their tenant (see JitsimeetLms::canAccessMeeting()).
     */
    private function allowedMeeting($meetingId, bool $manage = false): array
    {
        $meeting = $this->model->getMeetingByMeetingId($meetingId);
        if ($meeting === null || !($manage ? $this->model->canManageMeeting($meeting) : $this->model->canAccessMeeting($meeting))) {
            http_response_code(403);
            echo $this->json->encode(['error' => "You don't have access to this meeting"]);
            exit;
        }

        return $meeting;
    }

    public function getinfo(){
        $meeting_id = $this->queryString['meetingid'];

        if (empty($meeting_id)) {
            echo $this->json->encode(['error' => 'Invalid meeting ID']);
            exit;
        }

        $this->allowedMeeting($meeting_id);
        $meeting_info = $this->model->getMeetings($meeting_id);
        echo $this->json->encode($meeting_info);
        exit;
    }

    public function getParticipants($meeting_id=null){
        if(empty($meeting_id)){
            $meeting_id = $this->queryString['meetingid'];
        }

        if (empty($meeting_id)) {
            echo $this->json->encode(['error' => 'Invalid meeting ID']);
            exit;
        }

        $this->allowedMeeting($meeting_id);
        $participants = $this->model->getParticipants($meeting_id);
        echo $this->json->encode($participants);
        exit;
    }

    public function meet(){
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
        Util::get_js("https://meet.jit.si/external_api.js", true, true);
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

        $meetingId = $this->queryString['id'];
        $meetingData = $this->model->getMeetings($meetingId);

        $meeting = empty($meetingId) ? null : $this->model->getMeetingByMeetingId($meetingId);
        if(empty($meetingId) || empty($meetingData) || $meeting === null || !$this->model->canAccessMeeting($meeting)){
            Util::jump_to("index.php?r=lms/mycourses/show");
            return;
        }
        if ($session->has('idCourse')) {
            $session->remove('idCourse');
            $session->save();
        }

        $exitUrl11 = 'http://' . $_SERVER['SERVER_NAME'] . $_SERVER['PHP_SELF'] . '?modname=jitsimeet&op=show';
        $exitUrl = \Tangerine365\lib\Get::abs_path('base').'appLms/index.php?r=lms/mycourses/show';

        $params = [
            'meetingData' => $meetingData,
            'meetingId' => $meetingId,
            'model' => $this->model,
            'exitUrl' => $exitUrl,
        ];
        $this->render('meeting', $params);
    }

    public function participantJoined(){
        $meeting_id = $this->requestObj['meetingRoomId'];
        $user_id = $this->requestObj['userIdst'];
        $participant_id = $this->requestObj['participantId'];

        if (empty($meeting_id)) {
            echo $this->json->encode(['error' => 'Invalid meeting ID']);
            exit;
        }

        $this->allowedMeeting($meeting_id);
        $res = $this->model->saveMeetingUser($meeting_id, $user_id,$participant_id);
        echo $this->json->encode($res);
        exit;
    }

    public function participantLeft(){
        $meeting_id = $this->requestObj['meetingRoomId'];
        $user_id = $this->requestObj['userIdst'];
        $participant_id = $this->requestObj['participantId'];

        if (empty($meeting_id)) {
            echo $this->json->encode(['error' => 'Invalid meeting ID']);
            exit;
        }

        $this->allowedMeeting($meeting_id);
        $res = $this->model->updateUserLeft($meeting_id, $user_id,$participant_id);
        echo $this->json->encode($res);
        exit;
    }


    protected function _formatCsvValue($value, $delimiter)
    {
        $formatted_value = str_replace($delimiter, '\\' . $delimiter, $value);

        return $delimiter . $formatted_value . $delimiter;
    }

    public function csvexport()
    {
        require_once _base_ . '/lib/lib.download.php';
        $meeting_id = $this->queryString['meetingid'];

        $separator = ',';
        $delimiter = '"';
        $line_end = "\r\n";

        $output = '';
        $head = [];

        $head[] = $this->_formatCsvValue('Meeting ID', $delimiter);
        $head[] = $this->_formatCsvValue('User ID', $delimiter);
        $head[] = $this->_formatCsvValue('Fullname', $delimiter);
        $head[] = $this->_formatCsvValue('Participant ID', $delimiter);
        $head[] = $this->_formatCsvValue('Joined At', $delimiter);
        $head[] = $this->_formatCsvValue('Left At', $delimiter);
        $output .= implode($separator, $head) . $line_end;

        $participants = $this->model->getParticipants($meeting_id)['participants'];
        if (is_array($participants) && count($participants) > 0) {
            foreach ($participants as $participant) {
                $row = [];
                $row[] = $participant['meeting_id'];
                $row[] = $participant['username'];
                $row[] = $participant['fullname'];
                $row[] = $participant['participant_id'];
                $row[] = $participant['joined_at'];
                $row[] = $participant['left_at'];
                //format row and produce a string text to add to CSV file
                $csv_row = [];
                foreach ($row as $row_data) {
                    $csv_row[] = $this->_formatCsvValue($row_data, $delimiter);
                }

                $output .= implode($separator, $csv_row) . $line_end;
            }
        }
        sendStrAsFile($output, 'meeting_'.$meeting_id.'_participants_export_' . date('Ymd') . '.csv');
    }

    public function showTask(){
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');
        $idMeeting = \Tangerine365\lib\Get::req('idMeeting', DOTY_MIXED, '');
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $msg=\Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '');
        switch ($msg) {
            case 'ins_ok': \UIFeedback::info("Meeting Created Successfully!"); break;
            case 'ins_err': \UIFeedback::error("There was an error while creating the meeting"); break;
            case 'upd_ok': \UIFeedback::info("Meeting status updated successfully!"); break;
            case 'upd_err': \UIFeedback::error("There was an error while updating the meeting"); break;
            case 'del_ok': \UIFeedback::info("Meeting deleted Successfully!"); break;
            case 'del_err': \UIFeedback::error("There was an error while deleting the meeting"); break;
            case 'err': \UIFeedback::error(\Lang::t('_OPERATION_FAILURE', 'standard')); break;
            case 'assign_ok': \UIFeedback::info("Meeting users assigned successfully!"); break;
            case 'assign_err': \UIFeedback::error("There was an error while assigning users to the meeting"); break;
        }

        $lang = \Tangerine365Language::createInstance('jitsimeet', 'lms');
        $params = [];
        $viewPerm = false;
        $modPerm = false;
        $activeMeetingData = $this->model->getMeetings(null,null,false,false,true);
        $meetingData = $this->model->getMeetings(null,$idCourse,true,false,true);
        $modals = $this->model->getMeetingModal();
        $url = "index.php?r=lms/jitsimeet/savemeeting";
        $formGUI = '';
        if (checkPerm('mod', true)) {
            $formGUI = $this->model->getMeetingFormGUI($url,$idMeeting,null,false);
        }

        $params = [
            'viewPerm' =>$viewPerm,
            'modPerm' =>$modPerm,
            'activeMeetingData' => $activeMeetingData,
            'meetingData' => $meetingData,
            'modals' => $modals,
            'model' => $this->model,
            'lang' => $lang,
            'formGUI' => $formGUI
        ];

        $this->render('show', $params);
    }


    public function savemeeting(){
        if(isset($this->requestObj['create_meeting'])){
            $meetingData = [
                'title' => $this->requestObj["title"] ?? '',
                'meeting_date' => substr($this->requestObj['meeting_date'], 0, 10) ?? '',
                'course' => $this->requestObj["course"] ?? '',
                'timezone' => $this->requestObj["timezone"] ?? '',
                'start_time' => $this->requestObj["start_time"] ?? '',
                'end_time' => $this->requestObj["end_time"] ?? '',
                'description' => $this->requestObj["description"] ?? '',
                'status' => $this->requestObj["status"] ?? 'pending' ?? '',
                'created_by' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() ?? '',
                'meeting_id' => $this->requestObj['meeting_id'] ?? '',
            ];

            if (!empty($meetingData['meeting_id']) && $this->model->getMeetingByMeetingId($meetingData['meeting_id']) !== null) {
                $this->allowedMeeting($meetingData['meeting_id'], true);
            }
            $res = $this->model->saveMeeting($meetingData);

            $redirectUrl = 'index.php?r=lms/jitsimeet/show';
            if ($res['success']) {
                if(!empty($res['message'])){
                    Notification::success($res['message']);
                }
                //$redirectUrl .= $res['type'] == 'update' ? 'upd_ok' : 'ins_ok';
            } else {
                if(!empty($res['message'])){
                    Notification::error($res['message']);
                }
                //$redirectUrl .= $res['type'] == 'update' ? 'upd_err' : 'ins_err';
            }

            \Util::jump_to($redirectUrl);

        }
    }

    public function delete_meeting(&$url){
        $idMeeting = \Tangerine365\lib\Get::req('idMeeting', DOTY_MIXED, '');

        $meeting = empty($idMeeting) ? null : $this->model->getMeetingByMeetingId($idMeeting);
        $mayDelete = $meeting !== null && ($this->model->canManageMeeting($meeting)
            || (checkPerm('mod', true) && $this->model->inMeetingTenant($meeting)));
        if ($mayDelete) {
            $res = $this->model->deleteMeeting($idMeeting);

            if ($res) {
                \Util::jump_to('index.php?modname=jitsimeet&op=show&res=del_ok');
            } else {
                \Util::jump_to('index.php?modname=jitsimeet&op=show&res=del_err');
            }
        }
    }

    public function deleteTask(){
        $idMeeting = \Tangerine365\lib\Get::req('idMeeting', DOTY_MIXED, '');

        $meeting = empty($idMeeting) ? null : $this->model->getMeetingByMeetingId($idMeeting);
        $mayDelete = $meeting !== null && ($this->model->canManageMeeting($meeting)
            || (checkPerm('mod', true) && $this->model->inMeetingTenant($meeting)));
        if ($mayDelete) {
            $res = $this->model->deleteMeeting($idMeeting);

            if ($res) {
                \Util::jump_to('index.php?r=lms/jitsimeet/show&res=del_ok');
            } else {
                \Util::jump_to('index.php?r=lms/jitsimeet/show&res=del_err');
            }
        }
    }


}


