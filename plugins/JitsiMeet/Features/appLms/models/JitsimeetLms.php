<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class JitsimeetLms extends Model
{
    protected $acl_man;
    public function __construct()
    {
        parent::__construct();
        $this->acl_man = \FormaLms\lib\Forma::getAclManager();
    }

    public function getCourseTitle($course_id)
    {
        $query = "SELECT CONCAT([name], ' - [', code,']') AS course_title FROM %lms_course WHERE idCourse='$course_id'";
        $rs = sql_query($query);
        $course_title = '';
        if (sql_num_rows($rs) > 0) {
            $info = sql_fetch_assoc($rs);
            $course_title = $info['course_title'];
        }

        return $course_title;
    }

    public function getStatusLabel($status) {
        $statusLabels = [
            'live' => 'label-success',
            'pending' => 'label-warning',
            'expired' => 'label-danger',
        ];

        $labelClass = isset($statusLabels[$status]) ? $statusLabels[$status] : 'label-default';

        return '<label class="label ' . $labelClass . '">' . ucwords($status) . '</label>';
    }
    public function getMeetings($meeting_id = null,$idCourse=null) {
        $meeting_data = [];
        $query = "SELECT id, meeting_id, course_id, title, description, timezone, meeting_date, start_time, end_time, meeting_password, created_by, status, created_at, updated_at FROM learning_jitsimeet WHERE 1=1 ";

        if (!empty($meeting_id)) {
            $query .= " AND meeting_id = '$meeting_id'";
        }
        if (!empty($idCourse)) {
            $query .= " AND course_id = '$idCourse'";
        }
        $res = sql_query($query);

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
                $meeting_data = $row;
            }
            else{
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
                    $meeting_data[] = $row;
                }
            }
        }

        return $meeting_data;
    }

    public function updateMeetingStatus($meeting_id, $new_status) {
        $updateQuery = "UPDATE learning_jitsimeet SET status = '$new_status', updated_at = GETDATE() WHERE id = '$meeting_id'";

        $res = sql_query($updateQuery);

        return $new_status;
    }

    public function checkAndUpdateMeetingStatus($meeting_id) {
        $query = "SELECT meeting_date, start_time, end_time, status, timezone FROM learning_jitsimeet WHERE id = '$meeting_id'";

        $res = sql_query($query);
        if($res && sql_num_rows($res) > 0){
            $row          = sql_fetch_assoc($res);
            $meeting_date = $row["meeting_date"];
            $start_time   = $row['start_time'];
            $end_time     = $row['end_time'];
            $status       = $row['status'];
            $timezone     = new \DateTimeZone($row['timezone']);
        }

        $currentDateTime = new \DateTime("now",$timezone);
        $meetingStart = new \DateTime($meeting_date . ' ' . $start_time, $timezone);
        $meetingEnd = new \DateTime($meeting_date . ' ' . $end_time, $timezone);

        if ($currentDateTime < $meetingStart) {
            $new_status = 'pending';
        } elseif ($currentDateTime >= $meetingStart && $currentDateTime <= $meetingEnd) {
            $new_status = 'live';
        } else {
            $new_status = 'expired';
        }

        if($status != $new_status){
            return $this->updateMeetingStatus($meeting_id, $new_status);
        }

        return $status;
    }

    public function getNextMeetingId(){
        $query = "SELECT IDENT_CURRENT('learning_jitsimeet') AS currentId";
        $res = sql_query($query);
        $CurId = 0;
        if($res && sql_num_rows($res) > 0){
            $row = sql_fetch_assoc($res);
            $CurId = $row['currentId'] + 1;
        }
        $app_name = 'TAN';
        $timestamp = date('ymdHis');
        return $app_name . $timestamp . $CurId;
    }

    public function isModerator($createdby){
        $currentUser =\FormaLms\lib\FormaUser::getCurrentUser();
        if ($currentUser->getUserLevelId() == ADMIN_GROUP_GODADMIN || $currentUser->getIdst() == $createdby) {
            return true;
        }
        return false;
    }

    public function getMeetingUserInfo(){
        $currentUser =\FormaLms\lib\FormaUser::getCurrentUser();
        if(empty($currentUser)){
            return [];
        }
        $defaultAvatar = \FormaLms\lib\Get::abs_path('base')."templates/standard/images/standard/user.png";
        $userInfo = [
            'email' => $currentUser->getEmail(),
            'fullName' => $currentUser->getFirstName() .' '. $currentUser->getLastName(),
            'userid' => $currentUser->getUserId(),
            'useridst' => $currentUser->getIdSt(),
            'avatar' => ($currentUser->hasAvatar() ? $currentUser->getAvatar() : $defaultAvatar)
        ];

        return $userInfo;
    }

    public function generateToken($isModerator = false) {
        $privateKey = file_get_contents(\FormaLms\lib\Get::rel_path('base') . '/plugins/JitsiMeet/jitsimeet-private.pk');
        // logError($privateKey);
        $userInfo = $this->getMeetingUserInfo();
        $currentTime = time();
        $keyId = "vpaas-magic-cookie-88d9e13ecad549a1892c9783be5e4c75/525e61"; // Generate Key ID

        $token = [
            "aud" => "jitsi",
            "context" => [
                "user" => [
                    "id" => $userInfo['useridst'],
                    "name" => $userInfo['fullName'],
                    "avatar" => $userInfo['avatar'],
                    "email" => $userInfo['email'],
                    "moderator"=> $isModerator,
                ],
                "room"=> [
                    "regex" => false
                ]
            ],
            "iss" => "chat",
            "iat" => $currentTime, // Issued at
            "exp" => $currentTime + 3600, // Expiration time
            "nbf" => $currentTime, // Not Before time
            "room" => "*", // Specific room name
            "sub" => "vpaas-magic-cookie-88d9e13ecad549a1892c9783be5e4c75", // Specific or wildcard subject
        ];

        return \Firebase\JWT\JWT::encode($token, $privateKey, 'RS256', $keyId);
    }

    public function saveMeetingUser($userId,$meetingId){

    }

    public function updateUserLeft($userId,$meetingId){

    }

}
