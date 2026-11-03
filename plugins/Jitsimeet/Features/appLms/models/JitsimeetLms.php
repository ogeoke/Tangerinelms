<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Tangerine365\lib\Get;
use Tangerine365\lib\Helpers\HelperTool;
use Tangerine365\lib\Interfaces\Accessible;
use Tangerine365\lib\Mailer\Handlers\MailTemplateHandler;

class JitsimeetLms extends Model implements Accessible
{
    protected $acl_man;
    protected $db;
    protected $mailer;

    public function __construct()
    {
        parent::__construct();
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
    }

    public function getMeetingModal()
    {
        $modalHtml = file_get_contents(_plugins_ . '/Jitsimeet/Features/appLms/views/jitsimeet/meetingModals.php');
        return $modalHtml;
    }


    public function getInfoValue(array $meetinginfo, string $key, string $default = '')
    {
        if (empty($meetinginfo) || empty($key)) {
            return '';
        }
        return (isset($meetinginfo[$key]) ? $meetinginfo[$key] : $default);
    }


    public function getMeetingFormGUI($formaction = "index.php?r=lms/jitsimeet/savemeeting", $meeting_id = null, $idCourse = null, $enabledCourse = true) {
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    $courselist = $this->getCourseList($idCourse);

    $courseOptions = '';
    if (!empty($courselist)) {
        foreach ($courselist as $course) {
            $selected = ($course['idCourse'] == $idCourse) ? 'selected="selected"' : '';
            $courseOptions .= '<option value="' . $course['idCourse'] . '" ' . $selected . '>' . ucwords($course['course_title']) . '</option>';
        }
    }

    $meetingInfo = [];
    if (!empty($meeting_id)) {
        $meetingInfo = $this->getMeetings($meeting_id);
    }

    $editMode = (!empty($meeting_id) && !empty($meetingInfo));
    $saveButtonText = $editMode ? 'Update Meeting' : 'Save Meeting';

    // Prepare reusable HTML variables
    $meetingBoxTitle = $editMode ? 'Edit Meeting' : 'Create New Meeting';
    $editModeClass = $editMode ? '' : ' box-slided-up';
    $formOpen = \Form::openForm('create_conference', $formaction);
    $elementSpaceOpen = \Form::openElementSpace();
    $hiddenMeetingId = $editMode ? '<input type="hidden" name="meeting_id" id="meeting_id" value="' . $this->getInfoValue($meetingInfo, 'meeting_id') . '">' : '';
    $meetingTitle = htmlspecialchars($this->getInfoValue($meetingInfo, 'title'), ENT_QUOTES);
    $meetingDate = $this->getInfoValue($meetingInfo, 'meeting_date');
    $timezoneOptions = $this->getTimezonesOptions($this->getInfoValue($meetingInfo, 'timezone'));
    $startTime = isset($meetingInfo['start_time']) ? date('H:i', strtotime($meetingInfo['start_time'])) : '00:00';
    $endTime = isset($meetingInfo['end_time']) ? date('H:i', strtotime($meetingInfo['end_time'])) : '00:00';
    $description = htmlspecialchars($this->getInfoValue($meetingInfo, 'description'), ENT_QUOTES);
    $courseSelect = $enabledCourse ? <<<HTML
        <div class="col-sm-6">
            <div class="form-group">
                <label for="course" class="col-md-12">Course</label>
                <div class="col-12">
                    <select id="course" name="course" class="form-control form-select select2" data-placeholder="Select Courses" style="width: 100%;">
                        <option value="">Select Course</option>
                        {$courseOptions}
                    </select>
                </div>
            </div>
        </div>
    HTML : '';

    $elementSpaceClose = \Form::closeElementSpace();
    $buttonSpaceOpen = \Form::openButtonSpace();
    $createButton = \Form::getButton('create_meeting', 'create_meeting', $saveButtonText);
    $buttonSpaceClose = \Form::closeButtonSpace();
    $formClose = \Form::closeForm();

    $formUI = <<<HTML
        <div class="col-12">
            <div class="box {$editModeClass}">
                    <div class="box-header with-border">
                        <h4 class="box-title border-0 cursor-pointer text-uppercase box-slider"><strong>{$meetingBoxTitle}</strong></h4>
                        <ul class="box-controls pull-right">
                            <li><a class="box-btn-slide" href="#"></a></li>
                            <li><a class="box-btn-fullscreen" href="#"></a></li>
                        </ul>
                    </div>
                    <div class="box-body">
                        {$formOpen}
                        {$elementSpaceOpen}
                        {$hiddenMeetingId}
                        <div class="row" style="margin-bottom: 10px;">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="title" class="col-md-12">Meeting Title</label>
                                    <div class="col-sm-12">
                                        <input type="text" class="form-control" id="title" name="title" placeholder="Meeting title" value="{$meetingTitle}" required/>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="row" style="margin-bottom: 10px;">
                                    <div class="col-sm-6">
                                        <div class="form-group">
                                            <label for="meeting_date" class="col-md-12">Meeting Date</label>
                                            <div class="col-sm-12">
                                                <input type="date" class="form-control" id="meeting_date" name="meeting_date" value="{$meetingDate}" required/>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="form-group">
                                            <label for="timezone" class="col-md-12">Timezone</label>
                                            <div class="col-sm-12">
                                                <select id="timezone" name="timezone" class="form-control form-select select2" data-placeholder="Select Timezone" style="width: 100%;">
                                                    <option value="">Select Timezone</option>
                                                    {$timezoneOptions}
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            {$courseSelect}
                            <div class="col-sm-6">
                                <div class="row" style="margin-bottom: 10px;">
                                    <div class="col-sm-6">
                                        <div class="form-group">
                                            <label for="start_time" class="col-md-12">Start Time</label>
                                            <div class="col-sm-12">
                                                <input type="time" class="form-control" id="start_time" name="start_time" value="{$startTime}" required/>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="form-group">
                                            <label for="end_time" class="col-md-12">End Time</label>
                                            <div class="col-sm-12">
                                                <input type="time" class="form-control" id="end_time" name="end_time" value="{$endTime}" />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="description" class="col-md-12">Description</label>
                                    <div class="col-sm-12">
                                        <textarea rows="5" class="form-control" name="description" id="description" placeholder="Enter meeting description here">{$description}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                        {$elementSpaceClose}
                        {$buttonSpaceOpen}
                        {$createButton}
                        {$buttonSpaceClose}
                        {$formClose}
                </div>
            </div>
        </div>
    HTML;

    return $formUI;
}



    public function getCourseList($courseid = null)
    {
        $courseidQry = "";
        if ($courseid) {
            $courseidQry = " AND idCourse='$courseid' ";
        }
        $query = getQuery('JitsimeetLms', 'getCourseList', ['courseidQry' => $courseidQry]);
        $rs = sql_query($query);
        $course_info = [];
        if (sql_num_rows($rs) > 0) {
            while ($info = sql_fetch_assoc($rs)) {
                $course_info[] = $info;
            }
        }

        return $course_info;
    }

    public function getTimezonesOptions($selectedTimezone = null)
    {
        $timezones = timezone_identifiers_list();
        $options = '';

        if (empty($selectedTimezone)) {
            $selectedTimezone = date_default_timezone_get();
        }

        foreach ($timezones as $timezone) {
            $selected = ($timezone == $selectedTimezone) ? 'selected' : '';
            $options .= '<option value="' . $timezone . '" ' . $selected . '>' . $timezone . '</option>';
        }

        return $options;
    }

    public function getCourseTitle($course_id)
    {
        $query = "SELECT CONCAT(name, ' - [', code,']') AS course_title FROM %lms_course WHERE idCourse='$course_id'";
        $rs = sql_query($query);
        $course_title = '';
        if (sql_num_rows($rs) > 0) {
            $info = sql_fetch_assoc($rs);
            $course_title = $info['course_title'];
        }

        return $course_title;
    }

    public function getStatusLabel($status)
    {
        $statusLabels = [
            'ongoing' => 'label-success',
            'pending' => 'label-warning',
            'expired' => 'label-danger',
        ];

        $labelClass = isset($statusLabels[$status]) ? $statusLabels[$status] : 'label-default';
        $labelText = strtolower($status) == 'pending' ? 'Yet to Start' : ucwords($status);

        return '<label class="label ' . $labelClass . '">' . $labelText . '</label>';
    }

    public function getMeetings($meeting_id = null, $idCourse = null, $history = false, $includeCourseMeetings = true, $filterUser = false)
    {
        $meeting_data = [];
        $arrst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt();
        $currUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        if ($filterUser && empty($arrst)) {
            return $meeting_data;
        }

        $query = "SELECT jm.id, jm.meeting_id, jm.course_id, jm.title, jm.description, jm.timezone, jm.meeting_date, jm.start_time, jm.end_time, jm.meeting_password, jm.created_by, jm.status, jm.created_at, jm.updated_at FROM learning_jitsimeet AS jm WHERE 1=1 ";

        if ($filterUser && !empty($arrst)) {
            $query .= " AND (jm.meeting_id IN (SELECT meeting_id FROM learning_jitsimeet_participants WHERE user_id IN (" . implode(',', array_map('intval', $arrst)) . ")) OR jm.created_by = '$currUser') ";
        }

        if (!empty($meeting_id)) {
            $query .= " AND meeting_id = '$meeting_id'";
        }
        if (!empty($idCourse)) {
            $query .= " AND course_id = '$idCourse'";
        }
        if (!$history && empty($meeting_id)) {
            $query .= " AND status IN ('pending','ongoing') ";
        }
        if ($history) {
            $query .= " AND status = 'expired' ";
        }
        if (!$includeCourseMeetings) {
            $query .= " AND (course_id = '' OR course_id IS NULL) ";
        }


        $res = sql_query($query);

        $meetingUrl = \Tangerine365\lib\Get::site_url() . 'appLms/index.php?r=lms/jitsimeet/meet&id=';

        if ($res && sql_num_rows($res) > 0) {
            if (!empty($meeting_id)) {
                $row = sql_fetch_assoc($res);
                $user = $this->acl_man->getUser($row['created_by'], null);
                $row['created_by_user'] = $this->acl_man->relativeId($user['userid']);
                $row['formated_meeting_date'] = date('l dS F, Y', strtotime($row["meeting_date"]));
                $row['meeting_time'] = date('g:i A', strtotime($row["start_time"])) . (!empty($row['end_time']) ? ' - ' . date('g:i A', strtotime($row["end_time"])) : '');
                $row['course'] = $this->getCourseTitle($row['course_id']);
                $row['status'] = $this->checkAndUpdateMeetingStatus($row['id']);
                $row['status_label'] = $this->getStatusLabel($row['status']);
                $row['isModerator'] = $this->isModerator($row['created_by']);
                $row['meeting_link'] = $meetingUrl . $row['meeting_id'];
                $meeting_data = $row;
            } else {
                while ($row = sql_fetch_assoc($res)) {
                    $self = new self();
                    $user = $this->acl_man->getUser($row['created_by'], null);
                    $row['created_by_user'] = $this->acl_man->relativeId($user['userid']);
                    $row['formated_meeting_date'] = date('l dS F, Y', strtotime($row["meeting_date"]));
                    $row['meeting_time'] = date('g:i A', strtotime($row["start_time"])) . (!empty($row['end_time']) ? ' - ' . date('g:i A', strtotime($row["end_time"])) : '');
                    $row['course'] = $this->getCourseTitle($row['course_id']);
                    $row['status'] = $this->checkAndUpdateMeetingStatus($row['id']);
                    $row['status_label'] = $this->getStatusLabel($row['status']);
                    $row['isModerator'] = $this->isModerator($row['created_by']);
                    $row['meeting_link'] = $meetingUrl . $row['meeting_id'];
                    $meeting_data[] = $row;
                }
            }
        }
        return $meeting_data;
    }

    public function getParticipants($meeting_id)
    {
        $participants = [];
        $query = "SELECT j.id, j.meeting_id, j.user_id, j.participant_id, j.joined_at, j.left_at, u.userid, COALESCE(u.avatar,'') AS avatar, CONCAT(u.firstname, ' ', u.lastname) AS fullname FROM learning_jitsimeet_users j JOIN core_user u ON j.user_id=u.idst WHERE meeting_id = '$meeting_id'";

        $res = sql_query($query);

        if ($res) {
            if (sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $row['username'] = $this->acl_man->relativeId($row['userid']);
                    $row['avatar'] = $this->getUserImage($row['userid'], $row['avatar']);
                    $row['joined_at'] = date('d-m-Y g:i A', strtotime($row["joined_at"]));
                    $row['left_at'] = !empty($row["left_at"]) ? date('d-m-Y g:i A', strtotime($row["left_at"])) : '';
                    $participants[] = $row;
                }
            }
            return [
                'success' => true,
                'participants' => $participants
            ];
        } else {
            return [
                'success' => false,
                'message' => 'Failed to execute query.'
            ];
        }
    }

    private function getUserImage($userId, $avatar = '')
    {
        if (!empty($avatar)) {
            $formaUser = new \Tangerine365\lib\Tangerine365User($userId);
            return $formaUser->getAvatar();
        }
        return getPathImage() . "standard/default-avatar.png";
    }

    public function updateMeetingStatus($meeting_id, $new_status)
    {
        $updateQuery = "UPDATE learning_jitsimeet SET status = '$new_status', updated_at = GETDATE() WHERE id = '$meeting_id'";

        $res = sql_query($updateQuery);

        return $new_status;
    }

    public function checkAndUpdateMeetingStatus($meeting_id)
    {
        $query = "SELECT meeting_date, start_time, end_time, status, timezone FROM learning_jitsimeet WHERE id = '$meeting_id'";

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $meeting_date = $row["meeting_date"];
            $start_time = $row['start_time'];
            $end_time = $row['end_time'];
            $status = $row['status'];
            $timezone = new \DateTimeZone($row['timezone']);
        }

        $currentDateTime = new \DateTime("now", $timezone);
        $meetingStart = new \DateTime($meeting_date . ' ' . $start_time, $timezone);
        $meetingEnd = new \DateTime($meeting_date . ' ' . $end_time, $timezone);

        if ($currentDateTime < $meetingStart) {
            $new_status = 'pending';
        } elseif ($currentDateTime >= $meetingStart && $currentDateTime <= $meetingEnd) {
            $new_status = 'ongoing';
        } else {
            $new_status = 'expired';
        }

        if ($status != $new_status) {
            return $this->updateMeetingStatus($meeting_id, $new_status);
        }

        return $status;
    }

    /**
     * @throws Exception
     */
    public function getNextMeetingId(): string
    {
        $query = getQuery("JitsimeetLms", "getNextMeetingId");
        $res = sql_query($query);
        $CurId = 0;
        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $CurId = $row['currentId'] + 1;
        }
        $app_name = 'TAN';
        $timestamp = date('ymdHis');
        return $app_name . $timestamp . $CurId;
    }

    public function isModerator($createdby)
    {
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (isSuperAdmin() || $currentUser->getIdst() == $createdby) {
            return true;
        }
        return false;
    }

    public function getMeetingUserInfo()
    {
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (empty($currentUser)) {
            return [];
        }
        $defaultAvatar = \Tangerine365\lib\Get::abs_path('base') . "templates/standard/images/standard/default-avatar.png";
        $userInfo = [
            'email' => $currentUser->getEmail(),
            'fullName' => $currentUser->getFirstName() . ' ' . $currentUser->getLastName(),
            'userid' => $currentUser->getUserId(),
            'useridst' => $currentUser->getIdSt(),
            'avatar' => ($currentUser->hasAvatar() ? $currentUser->getAvatar() : $defaultAvatar)
        ];

        return $userInfo;
    }

    public function generateToken($isModerator = false)
    {
        $jitsiConfig = $this->getConfigs();
        $userInfo = $this->getMeetingUserInfo();
        $currentTime = time();

        $token = [
            "aud" => "jitsi",
            "context" => [
                "user" => [
                    "id" => $userInfo['useridst'],
                    "name" => $userInfo['fullName'],
                    "avatar" => $userInfo['avatar'],
                    "email" => $userInfo['email'],
                    "moderator" => $isModerator,
                ],
                "room" => [
                    "regex" => false
                ]
            ],
            "iss" => "chat",
            "iat" => $currentTime, // Issued at
            "exp" => $currentTime + 3600, // Expiration time
            "nbf" => $currentTime, // Not Before time
            "room" => "*", // Specific room name
            "sub" => $jitsiConfig['appId'], // Specific or wildcard subject
        ];

        return \Firebase\JWT\JWT::encode($token, $jitsiConfig['apiKey'], 'RS256', $jitsiConfig['keyId']);
    }

    public function saveMeetingUser($meeting_id, $user_id, $participant_id)
    {
        $query = "SELECT id FROM learning_jitsimeet_users WHERE meeting_id = '$meeting_id' AND user_id = '$user_id'";
        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $upsertQuery = "UPDATE learning_jitsimeet_users SET participant_id = '$participant_id', updated_at = GETDATE() WHERE id = '{$row['id']}'";
        } else {
            $upsertQuery = "INSERT INTO learning_jitsimeet_users (meeting_id, user_id, participant_id, created_at) VALUES ('$meeting_id', '$user_id', '$participant_id', GETDATE())";
        }
        $output = [
            'success' => false,
            'message' => 'An error occured'
        ];
        $res = sql_query($upsertQuery);
        if ($res) {
            $output = [
                'success' => true,
                'message' => 'Participant info saved successfully'
            ];
        }

        return $output;
    }

    public function updateUserLeft($meeting_id, $user_id, $participant_id)
    {
        $output = [
            'success' => false,
            'message' => 'An error occured'
        ];
        $query = "SELECT id FROM learning_jitsimeet_users WHERE meeting_id = '$meeting_id' AND user_id = '$user_id'";
        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $upsertQuery = "UPDATE learning_jitsimeet_users SET left_at = GETDATE(), updated_at = GETDATE() WHERE id = '{$row['id']}'";
        }
        $res = sql_query($upsertQuery);
        if ($res) {
            $output = [
                'success' => true,
                'message' => 'Participant info saved successfully'
            ];
        }

        return $output;
    }

    public function saveMeeting($meetingData)
    {
        $title = $meetingData["title"];
        $meeting_date = $meetingData['meeting_date'];
        $course = $meetingData["course"] ?? '';
        $timezone = $meetingData["timezone"];
        $start_time = $meetingData["start_time"];
        $end_time = $meetingData["end_time"] ?? '';
        $description = $meetingData["description"] ?? '';
        $status = $meetingData["status"] ?? 'pending';
        $created_by = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $meeting_id = $meetingData['meeting_id'] ?? '';

        //update status accordingly
        $curTimezone = new \DateTimeZone($timezone);
        $currentDateTime = new \DateTime("now", $curTimezone);
        $meetingStart = new \DateTime($meeting_date . ' ' . $start_time, $curTimezone);
        $meetingEnd = new \DateTime($meeting_date . ' ' . $end_time, $curTimezone);
        // echo "start == " . json_encode($meetingStart) . " end == ". json_encode($meetingEnd); exit;
        // Validate start time is not more than 15 minutes in the past
        $threshold = clone $currentDateTime;
        $threshold->modify('-15 minutes');

        if($meetingStart > $meetingEnd){
            return [
                'success' => false,
                'message' => 'Start time cannot be greater than End Time'
            ];
        }

        if ($meetingStart < $threshold) {
            return [
                'success' => false,
                'message' => 'Start time cannot be more than 15 minutes earlier than current time.',
            ];
        }


        if ($currentDateTime < $meetingStart) {
            $status = 'pending';
        } elseif ($currentDateTime >= $meetingStart && $currentDateTime <= $meetingEnd) {
            $status = 'ongoing';
        } else {
            $status = 'expired';
        }

        $response = [
            'success' => false,
            'type' => 'insert',
            'message' => ''
        ];
        if (!empty($meeting_id)) {
            // Check if meeting exists
            $checkQuery = "SELECT 1 FROM learning_jitsimeet WHERE meeting_id = '$meeting_id'";
            $res = sql_query($checkQuery);

            $response = [
                'success' => false,
                'type' => 'update'
            ];
            if ($res && sql_num_rows($res) > 0) {
                // Update existing meeting
                $updateQuery = "UPDATE learning_jitsimeet
                    SET course_id = '$course', title = '$title', description = '$description', timezone = '$timezone', meeting_date = '$meeting_date', start_time = '$start_time', end_time = '$end_time', status = '$status', updated_at = GETDATE()
                    WHERE meeting_id = '$meeting_id'";

                if (sql_query($updateQuery)) {
                    $response['success'] = true;
                    $response['type'] = 'update';
                    $response['message'] = 'Meeting updated successfully';
                } else {
                    $response['message'] = 'Failed to update meeting';
                }
            } else {
                $response['message'] = 'Meeting not found';
            }
        } else {
            // Create new meeting
            $meeting_id = $this->getNextMeetingId();
            $response = [
                'success' => true,
                'type' => 'insert'
            ];

            $insquery = "INSERT INTO learning_jitsimeet
            (meeting_id, course_id, title, description, timezone, meeting_date, start_time, end_time, created_by, status)
            VALUES
            ('$meeting_id', '$course', '$title', '$description', '$timezone', '$meeting_date', '$start_time', '$end_time', '$created_by', '$status')";

            $res = sql_query($insquery);
            if ($res) {
                $response['success'] = true;
                $response['message'] = 'Meeting created successfully';
            } else {
                $response['message'] = 'Failed to create meeting';
            }
        }
        return $response;
    }

    public function getConfigs()
    {
        $privateKeyPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Jitsimeet/jitsimeet-private.pk';
        $privateKey = file_exists($privateKeyPath) ? file_get_contents($privateKeyPath) : null;

        $defaultAppId = 'vpaas-magic-cookie-88d9e13ecad549a1892c9783be5e4c75';
        $defaultKeyId = 'vpaas-magic-cookie-88d9e13ecad549a1892c9783be5e4c75/525e61';
        $defaultServerUrl = 'https://8x8.vc/vpaas-magic-cookie-88d9e13ecad549a1892c9783be5e4c75/external_api.js';

        $serverUrl = Get::sett('jitsimeet_url');
        $appId = Get::sett('jitsimeet_app_id');
        $keyId = Get::sett('jitsimeet_key_id');
        $apiKey = Get::sett('jitsimeet_api_key');

        return [
            'serverUrl' => !empty($serverUrl) ? $serverUrl : $defaultServerUrl,
            'appId' => !empty($appId) ? $appId : $defaultAppId,
            'keyId' => !empty($keyId) ? $keyId : $defaultKeyId,
            'apiKey' => !empty($apiKey) ? $apiKey : $privateKey,
        ];
    }

    /* Accessible methods */

    public function accessList($meeting_id)
    {
        $records = [];
        $qtxt = "SELECT user_id "
            . " FROM learning_jitsimeet_participants "
            . " WHERE meeting_id = '" . $meeting_id . "'";
        $re = sql_query($qtxt);
        if (!$re) {
            return $records;
        }
        while ($row = $this->db->fetch_array($re)) {
            $records[] = $row[0];
        }

        return $records;
    }

    public function updateAccessList($meeting_id, $old_selection, $new_selection)
    {
        $add_users = array_diff($new_selection, $old_selection);
        $del_users = array_diff($old_selection, $new_selection);

        $re = true;
        if (is_array($add_users)) {
            foreach ($add_users as $idst) {
                $query_insert = "INSERT INTO learning_jitsimeet_participants ( meeting_id, user_id ) VALUES ("
                    . "'" . $meeting_id . "', "
                    . " " . (int)$idst . " "
                    . ") ";
                $re = sql_query($query_insert);

                if ($re) {
                    $user = $this->acl_man->getUser($idst, null);
                    if (!empty($user)) {
                        $templateCode = "VIDEO_CONFERENCE_ASSIGN";
                        $mailTemplateHandler = new MailTemplateHandler();
                        $templateDet = $mailTemplateHandler->getTemplate($templateCode);
                        $tmpbody = '';
                        $subject = 'Invitation to Video Conferencing Meeting';
                        $sender = null;

                        if (!empty($templateDet)) {
                            $tmpbody = $templateDet['body'];
                            $subject = $templateDet['subject'];
                        }
                        $meetingInfo = $this->getMeetings($meeting_id);
                        $body = $tmpbody;
                        $recipients = [];

                        $bodyElArray = [
                            'userid' => $this->acl_man->relativeId($user['userid']),
                            'firstname' => $user['firstname'],
                            'lastname' => $user['lastname'],
                            'date' => $meetingInfo['meeting_date'],
                            'time' => $meetingInfo['meeting_time'],
                            'meeting_id' => $meetingInfo['meeting_id'],
                            'meeting_link' => $meetingInfo['meeting_link'],
                        ];
                        $body = HelperTool::shortCodeReplacer($body, $bodyElArray);
                        $recipients[$idst] = $user['email'];
                        $result = $this->mailer->SendMail($recipients, $subject, $body, $sender);
                    }
                }

            }
        }
        if (is_array($del_users)) {
            foreach ($del_users as $idst) {
                $query_delete = "
                    DELETE FROM learning_jitsimeet_participants
                    WHERE user_id = " . (int)$idst . " AND meeting_id = '" . $meeting_id . "'";
                $re = sql_query($query_delete);
            }
        }

        return $re;
    }

    public function getAccessList($resourceId): array
    {
        return $this->accessList($resourceId);
    }

    public function setAccessList($resourceId, array $selection): bool
    {
        $oldSelection = $this->getAccessList($resourceId);
        $result = $this->updateAccessList($resourceId, $oldSelection, $selection);
        return $result == true;
    }

    public function deleteMeeting($idMeeting)
    {
        if (empty($idMeeting)) {
            return false;
        }
        $query = "DELETE FROM learning_jitsimeet WHERE meeting_id = '$idMeeting'";
        $res = sql_query($query);

        return $res ? true : false;
    }

}
