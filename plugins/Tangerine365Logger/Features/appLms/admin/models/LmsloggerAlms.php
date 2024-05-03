<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class LmsloggerAlms extends Model
{
    protected $db;
    protected $logtypeMap;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();

        $this->logtypeMap = [
            'activity' => 1,
            'system' => 2
        ];
    }

    public function getAuditLogs($logtype=null, $filterArr = []){
        $validLogtypes = ['activity', 'system'];
        if (empty($logtype) || !in_array($logtype, $validLogtypes)) {
            $logtype = null;
        }
        $output = [];

        $query = "SELECT * FROM core_auditlogs WHERE 1=1 ";

        //check filters
        if(!empty($logtype)){
            $query .= " AND logtype=".$this->logtypeMap[$logtype];
        }
        foreach ($filterArr as $filterKey => $filterValue){
            $query .= " AND $filterKey='$filterValue' ";
        }
        $query .= " ORDER BY logtype ASC, created_at DESC ";

        $res = $this->db->query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $row['logtype'] = array_flip($this->logtypeMap)[$row['logtype']];
                if(empty($logtype)){
                    if(array_key_exists('id',$filterArr)){
                        $output[] = $row;
                    }
                    else{
                        if(!isset($output[$row['logtype']])){
                            $output[$row['logtype']] = [];
                        }
                        $output[$row['logtype']][] = $row;
                    }
                }else{
                    $output[] = $row;
                }
            }
        }

        return $output;
    }

    public function getSettings($tab_name = null, $field_name = null){
        // Build the SQL query based on parameters
        $sql = "SELECT * FROM learning_tiga_settings";

        $params = array();
        if (!empty($tab_name)) {
            $sql .= " WHERE tab_name = '$tab_name'";
            if (!empty($field_name)) {
                $sql .= " AND field_name = '$field_name'";
            }
        }

        $res = $this->db->query($sql);
        // Fetch the results into an associative array
        $settings = null;
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $field_value = $row['field_value'];
                // Convert "true" or "false" strings to boolean values
                if ($field_value === "true") {
                    $field_value = true;
                } elseif ($field_value === "false") {
                    $field_value = false;
                }
                if (empty($tab_name)) {
                    $settings[$row['tab_name']][$row['field_name']] = $field_value;
                }
                elseif(!empty($field_name)){
                    $settings = $field_value;
                }
                else{
                    $settings[$row['field_name']] = $field_value;
                }

            }
        }

        return $settings;
    }


    public function insLogRecord($requestData){
        if(empty($requestData)){
            return [];
        }

        $userid = $requestData['userid'];
        $ip = $requestData['ip'];
        $osplatform = $requestData['osplatform'];
        $browser = $requestData['browser'];
        $action = $requestData['action'];
        $detail = !empty($requestData['detail']) ? $this->db->real_escape_string($requestData['detail']) : '';
        $url = $requestData['url'];
        $originatingfile = !empty($requestData['originatingfile']) ? $this->db->real_escape_string($requestData['originatingfile']) : '';
        $debuginfo = !empty($requestData['debuginfo']) ? $this->db->real_escape_string($requestData['debuginfo']) : '';
        $logtype = $requestData['logtype'];
        $logtype = $this->logtypeMap[$logtype];

        $sql = "INSERT INTO core_auditlogs ([userid], [ip], [osplatform], [browser], [action], [detail], [url], [originatingfile], [debuginfo], [logtype])
        VALUES ('$userid', '$ip', '$osplatform', '$browser', '$action', '$detail', '$url', '$originatingfile', '$debuginfo', '$logtype')";
        $res = $this->db->query($sql);

        // \FormaLms\lib\Helpers\HelperTool::logDebugData($res);
        return $res;
    }

    public function insertOrUpdateSettings($requestData) {
        $successCount=0;
        foreach ($requestData as $tab_name => $fields) {
            foreach ($fields as $field_name => $field_value) {
                $existing_setting = $this->getSettings($tab_name, $field_name);

                if (!empty($existing_setting)) {
                    if($this->updateSetting($tab_name, $field_name, $field_value)){
                        $successCount++;
                    }
                } else {
                    if($this->insertSetting($tab_name, $field_name, $field_value)){
                        $successCount++;
                    }
                }
            }
        }

        return $successCount>0;
    }
    private function updateSetting($tab_name, $field_name, $field_value) {
        $sql = "UPDATE learning_tiga_settings SET field_value = '$field_value' WHERE tab_name = '$tab_name' AND field_name = '$field_name'";
        return sql_query($sql);
    }

    private function insertSetting($tab_name, $field_name, $field_value) {
        $sql = "INSERT INTO learning_tiga_settings (tab_name, field_name, field_value) VALUES ('$tab_name', '$field_name', '$field_value')";
        return sql_query($sql);
    }

    public function isEnabled($field) {
        $settings = $this->getSettings("global");
        if (strpos($field, "enable_") === 0) {
            $field = $field;
        } else {
            $field = "enable_" . $field;
        }
        return isset($settings[$field]) && $settings[$field] === true;
    }

    public function getBadges($badgeid=null,$type=null,$threshold=null){
         // Build the SQL query based on parameters
         $sql = "SELECT * FROM learning_tiga_badges WHERE 1=1 ";

        if (!empty($badgeid)) {
            $sql .= " AND id = '$badgeid'";
        }
        if (!empty($type)) {
            $sql .= " AND type = '$type'";

            if(!empty($threshold)){
                $sql .= " AND threshold = '$threshold'";
            }
        }
        $sql .=" ORDER BY id";
        // var_dump($sql);
        $res = $this->db->query($sql);
        // Fetch the results into an associative array
        $badges = [];
        $badgecount = 0;
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $badges[$badgecount]= $row;
                $badgefilename = $row['filename'];
                $defaultfilename = $row['default_filename'];
                $badgetype=$row['type'];
                $badgefilepath = _folder_plugins_."/Tiga/Features/appLms/admin/views/tiga/images/".$badgetype."/";
                $badgeuploadpath = "/tiga/badges/".$badgetype."/";
                $filename = $badgefilepath.$defaultfilename;
                if(!empty($badgefilename)){
                    if(file_exists(_files_ . $badgeuploadpath . $badgefilename)){
                        $filename = _folder_files_ . $badgeuploadpath . $badgefilename;
                    }
                    else{
                        $filename = $badgefilepath.$defaultfilename;
                    }
                }
                $badges[$badgecount]['badgepath']= $url = FormaLms\lib\Get::abs_path('').$filename;
                $badgecount++;
            }
        }
        $new_badges = [];
        if(!empty($badges)){
            foreach($badges as $badge){
                if(!empty($threshold) || !empty($badgeid)){
                    $new_badges=$badge;
                }
                else{
                    if(!isset($new_badges[$badge['type']])){
                        $new_badges[$badge['type']] =[];
                    }
                    $new_badges[$badge['type']][]=$badge;
                }
            }
            $badges = $new_badges;
        }

        return $badges;
    }

    public function updateBadge($requestData){
        $badgeDet = $this->getBadges($requestData['id']);
        if(empty($badgeDet)){
            return false;
        }

        $sql = "UPDATE learning_tiga_badges SET [title] = '".$requestData['title']."', [filename]='".$requestData['filename']."' WHERE id = '".$requestData['id']."'";
        return sql_query($sql);
    }

    public function assignUserBadge($userIdst, $badgeType, $threshold, $year_received = null) {
        if (empty($userIdst) || empty($badgeType) || empty($threshold)) {
            return false;
        }

        $year_received = $year_received ?? date('Y');
        $badgeRecord = $this->getBadges('',$badgeType,$threshold);
        if(empty($badgeRecord) || !isset($badgeRecord['id']) || empty($badgeRecord['id'])){
            return false;
        }
        $badgeId = $badgeRecord['id'];
        //check if badge exist
        $existQuery = "SELECT 1 FROM learning_tiga_userbadges WHERE user_idst='$userIdst' AND badge_id='$badgeId' AND year_received='$year_received' ";
        $existRes = $this->db->query($existQuery);
        if ($existRes && $this->db->num_rows($existRes) > 0) {
            //badge already assigned so ignore
            return true;
        }
        else{
            $query = "INSERT INTO learning_tiga_userbadges (user_idst, badge_id, year_received) VALUES('$userIdst','$badgeId','$year_received')";
            $res = $this->db->query($query);
            if ($res) {
                return true;
            } else {
                return false;
            }
        }

        return true;
    }

    public function getUserBadge($userIdst,$year_received = null){
        if(empty($userIdst)){
            return [];
        }
        $year_received = $year_received ?? date('Y');
        // Build the SQL query based on parameters
        $sql = "SELECT b.*,
            CASE WHEN ub.user_idst IS NOT NULL THEN 1 ELSE 0 END AS user_has_badge
            FROM learning_tiga_badges b
            LEFT JOIN learning_tiga_userbadges ub ON b.id = ub.badge_id AND ub.user_idst = '$userIdst'
            AND  year_received='$year_received' ORDER BY id;
        ";

        // var_dump($sql);
        $res = $this->db->query($sql);
        // var_dump($res);
        // Fetch the results into an associative array
        $badges = [];
        $badgecount = 0;
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $badges[$badgecount]= $row;
                $badgefilename = $row['filename'];
                $defaultfilename = $row['default_filename'];
                $badgetype=$row['type'];
                $badgefilepath = _folder_plugins_."/Tiga/Features/appLms/admin/views/tiga/images/".$badgetype."/";
                $badgeuploadpath = "/tiga/badges/".$badgetype."/";
                $filename = $badgefilepath.$defaultfilename;
                if(!empty($badgefilename)){
                    if(file_exists(_files_ . $badgeuploadpath . $badgefilename)){
                        $filename = _folder_files_ . $badgeuploadpath . $badgefilename;
                    }
                    else{
                        $filename = $badgefilepath.$defaultfilename;
                    }
                }
                $user_has_badge = $row['user_has_badge'] == 1 ? true : false;
                $badges[$badgecount]['badgepath']= $url = FormaLms\lib\Get::abs_path('').$filename;
                $badges[$badgecount]['user_has_badge']= $user_has_badge;
                $badgecount++;
            }
        }
        $new_badges = [];
        if(!empty($badges)){
            foreach($badges as $badge){
                if(!isset($new_badges[$badge['type']])){
                    $new_badges[$badge['type']] =[];
                }
                $new_badges[$badge['type']][]=$badge;
            }
            $badges = $new_badges;
        }

        return $badges;
    }



    public function getUserBadgeCount($userIdst,$year_received = null){
        if(empty($userIdst)){
            return 0;
        }
        $year_received = $year_received ?? date('Y');
        $query = "SELECT COUNT(*) as badgeCount FROM learning_tiga_userbadges WHERE user_idst='$userIdst' AND year_received='$year_received' ";
        $res = $this->db->query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $badgeCount =  $this->db->fetch_assoc($res)['badgeCount'];
            //badge already assigned so ignore
            return (int)$badgeCount;
        }

        return 0;
    }
    public function getPoints($user_idst=null,$year_received = null){
        $year_received = $year_received ?? date('Y');
        // Build the SQL query based on parameters
        $query = "SELECT * FROM learning_tiga_points WHERE year_received='$year_received' ";
        if (!empty($user_idst)) {
            $query .= " AND user_idst = '$user_idst'";
        }

        $res = $this->db->query($query);
        // Fetch the results into an associative array
        $userPointRecord = [];
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $userIdst = $row['user_idst'];

                if (!empty($user_idst)) {
                    $userPointRecord = $row;
                }
                else{
                    if (!isset($userPointRecord[$userIdst])) {
                        $userPointRecord[$userIdst] = [];
                    }
                    $userPointRecord[$userIdst] = $row;
                }
            }
        }

        return $userPointRecord;
    }
    public function setPoint($userData) {
        if (empty($userData) || empty($userData['type']) || empty($userData['user_idst'])) {
            return false;
        }

        $pointsConfig = $this->getSettings('points');

        $pointsEnabled = $this->getSettings('global','enable_points') ?? false;

        $pointType = $userData['type'];
        $userIdst = $userData['user_idst'];
        $year_received = $userData['year'] ?? date('Y');

        $pointTypeName = $pointType.'_points';
        $pointTypeCountName = $pointType.'_counts';
        $points = (int)($pointsConfig[$pointTypeName] ?? 25);
        $pointTypeEnabled = $pointsConfig['enable_'.$pointTypeName] ?? false;

        $userPointRecord = $this->getPoints($userIdst);

        $pointTypeCounts = 1;

        // echo "<pre>";var_dump($pointsEnabled,$pointsConfig,$userPointRecord);echo "</pre>";
        $pointQuery = "";
        $updateQuery = "";
        $insQueryFld = "";
        $insQueryVal = "";

        if($pointType != 'login'){
            $columnName = 'last_'.$pointType.'_id';
            $columnValue = $userData[$columnName] ?? '';
            if(!empty($columnValue)){
                $updateQuery = ", $columnName = '$columnValue' ";
                $insQueryFld = ", $columnName";
                $insQueryVal = ", '$columnValue' ";
            }
        }

        if($pointsEnabled){
            $pointQuery = "INSERT INTO learning_tiga_points (user_idst, $pointTypeCountName, year_received) VALUES ('$userIdst', '$pointTypeCounts', '$year_received')";

            if (!empty($userPointRecord)) {
                $pointQuery = "UPDATE learning_tiga_points
                    SET $pointTypeCountName = COALESCE($pointTypeCountName, 0) + 1
                    WHERE user_idst = '$userIdst' AND year_received = '$year_received'";
            }

            if ($pointTypeEnabled) {
                $pointQuery = "INSERT INTO learning_tiga_points (user_idst, $pointTypeName, $pointTypeCountName, year_received $insQueryFld) VALUES ('$userIdst', '$points', '$pointTypeCounts', '$year_received' $insQueryVal)";

                if (!empty($userPointRecord)) {
                    $pointQuery = "UPDATE learning_tiga_points
                        SET $pointTypeName = COALESCE($pointTypeName, 0) + $points,
                        $pointTypeCountName = COALESCE($pointTypeCountName, 0) + 1 $updateQuery
                        WHERE user_idst = '$userIdst' AND year_received = '$year_received'";
                }
            }

            // Execute the query
            $res = $this->db->query($pointQuery);
            return $res ?? false;
        }
        // var_dump($pointQuery);


        return false;
    }

    public function getTotalUserPoints($userIdst=null,$year_received = null){
        if(empty($userIdst)){
            return 0;
        }
        $year_received = $year_received ?? date('Y');
        $totalUserPoints = 0;
        // Build the SQL query based on parameters
        $query = "SELECT (
            COALESCE(login_points, 0) +
            COALESCE(course_points, 0) +
            COALESCE(certificate_points, 0) +
            COALESCE(test_points, 0) +
            COALESCE(discussion_points, 0) +
            COALESCE(competence_points, 0)
            ) AS totalUserPoints FROM learning_tiga_points WHERE year_received='$year_received' AND user_idst = '$userIdst'";

        $res = $this->db->query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $row = $this->db->fetch_assoc($res);
            $totalUserPoints = $row['totalUserPoints'];
        }

        return (int)$totalUserPoints;
    }

    public function getUserLevel($userIdst=null,$year_received = null){
        if(empty($userIdst)){
            return [];
        }
        $year_received = $year_received ?? date('Y');
        // Build the SQL query based on parameters
        $query = "SELECT * FROM learning_tiga_levels WHERE user_idst = '$userIdst' AND year_received='$year_received'";

        $res = $this->db->query($query);
        $userLevel = [];
        if ($res && $this->db->num_rows($res) > 0) {
            $userLevel = $this->db->fetch_assoc($res);
        }

        return $userLevel;
    }

    public function upgradeUserLevel($requestData){
        // echo "<pre>";var_dump($requestData);echo "</pre>";
        $userIdst = $requestData['userIdst'] ?? '';
        $newlevel= $requestData['newLevel'] ?? 1;
        $year_received = $requestData['year_received'] ?? date('Y');

        $prev_points = $requestData['prev_points'] ?? '';
        $prev_badgecount = $requestData['prev_badgecount'] ?? '';
        $prev_coursecount = $requestData['prev_coursecount'] ?? '';

        if(empty($userIdst)){
           return false;
        }

        $curUserLevel = $this->getUserLevel($userIdst)['user_level'] ?? 1;
        $newUserLevel = $curUserLevel + $newlevel;
        if($curUserLevel == $newUserLevel){
            return true;
        }

        $updateQuery ='';
        $insertQuery1 ='';
        $insertQuery2 ='';
        if(!empty($prev_points)){
            $updateQuery .= ", prev_points = '$prev_points' ";
            $insertQuery1 .= " , prev_points ";
            $insertQuery2 .= " , '$prev_points' ";
        }
        if(!empty($prev_badgecount)){
            $updateQuery .= ", prev_badgecount = '$prev_badgecount' ";
            $insertQuery1 .= " , prev_badgecount ";
            $insertQuery2 .= " , '$prev_badgecount' ";
        }
        if(!empty($prev_coursecount)){
            $updateQuery .= ", prev_coursecount = '$prev_coursecount' ";
            $insertQuery1 .= " , prev_coursecount ";
            $insertQuery2 .= " , '$prev_coursecount' ";
        }

        $query = "IF EXISTS (SELECT 1 FROM learning_tiga_levels WHERE user_idst = '$userIdst' AND year_received = '$year_received')
            UPDATE learning_tiga_levels SET user_level = '$newUserLevel' $updateQuery
            WHERE user_idst = '$userIdst' AND year_received = '$year_received'
        ELSE
            INSERT INTO learning_tiga_levels (user_idst, user_level, year_received $insertQuery1) VALUES ('$userIdst', '$newUserLevel', '$year_received' $insertQuery2)";

        $res = $this->db->query($query);
        // echo "<pre>";var_dump($res,$query);echo "</pre>";

        return $res ? true : false;
    }

    public function getPointLeadersBoard(){
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $output = [];
        $query = "SELECT cu.idst,cu.userid,COALESCE(cu.avatar,'') AS avatar, CONCAT(cu.firstname, ' ',cu.lastname) AS fullname,
                (
                    COALESCE(tp.login_points, 0) +
                    COALESCE(tp.course_points, 0) +
                    COALESCE(tp.certificate_points, 0) +
                    COALESCE(tp.test_points, 0) +
                    COALESCE(tp.discussion_points, 0) +
                    COALESCE(tp.competence_points, 0)
                ) AS userpoints
                FROM core_user cu
                JOIN learning_tiga_points tp ON cu.idst=tp.user_idst
                WHERE cu.userid !='' AND cu.userid NOT IN('/Anonymous') ORDER BY userpoints DESC";

        $res = $this->db->query($query);
        if($res && $this->db->num_rows($res) > 0){
            $position = 1;
            $prevPoints = null;
            while($row = $this->db->fetch_assoc($res)){
                $useridst = $row['idst'];
                $userid = $acl_man->relativeId($row['userid']);
                $userpoints = $row['userpoints'];
                $avatar = $row['avatar'];
                $fullname = $row['fullname'];
                $formaUser = new \FormaLms\lib\FormaUser($userid);
                $userimage = !empty($avatar) ? $formaUser->getAvatar() : getPathImage() . "standard/user.png";
                if ($userpoints !== $prevPoints) {
                    $prevPoints = $userpoints;
                }else{
                    $position -=1;
                }
                $output[] =[
                    'useridst'=>$useridst,
                    'fullname'=>$fullname,
                    'userpoints'=>$userpoints,
                    'userimage'=>$userimage,
                    'position'=>$position,
                ];
                $position++;
            }
        }
        else{
            $output = [];
        }

        return $output;
    }

    public function getLevelLeadersBoard(){
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $output = [];
        $query = "SELECT cu.idst,cu.userid,COALESCE(cu.avatar,'') AS avatar, CONCAT(cu.firstname, ' ',cu.lastname) AS fullname,
                COALESCE(tl.user_level,1) as userlevel
                FROM core_user cu
                LEFT JOIN learning_tiga_levels tl ON cu.idst=tl.user_idst
                WHERE cu.userid !='' AND cu.userid NOT IN('/Anonymous') ORDER BY userlevel DESC";

        $res = $this->db->query($query);
        if($res && $this->db->num_rows($res) > 0){
            $position = 1;
            $prevLevel = null;
            while($row = $this->db->fetch_assoc($res)){
                $useridst = $row['idst'];
                $userid = $acl_man->relativeId($row['userid']);
                $userlevel = $row['userlevel'];
                $avatar = $row['avatar'];
                $fullname = $row['fullname'];
                $formaUser = new \FormaLms\lib\FormaUser($userid);
                $userimage = !empty($avatar) ? $formaUser->getAvatar() : getPathImage() . "standard/user.png";
                if ($userlevel !== $prevLevel) {
                    $prevLevel = $userlevel;
                }else{
                    $position -=1;
                }
                $output[] =[
                    'useridst'=>$useridst,
                    'fullname'=>$fullname,
                    'userlevel'=>$userlevel,
                    'userimage'=>$userimage,
                    'position'=>$position,
                ];
                $position++;
            }
        }
        else{
            $output = [];
        }

        return $output;
    }

    public function getBadgeLeadersBoard(){
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $output = [];
        $query = "SELECT cu.idst, cu.userid, COALESCE(cu.avatar,'') AS avatar, CONCAT(cu.firstname, ' ', cu.lastname) AS fullname,
                (SELECT COUNT(tub.badge_id) FROM learning_tiga_userbadges tub WHERE tub.user_idst = cu.idst) AS total_badges
                FROM core_user cu WHERE cu.userid != '' AND cu.userid NOT IN ('/Anonymous')
                AND (SELECT COUNT(tub.badge_id) FROM learning_tiga_userbadges tub WHERE tub.user_idst = cu.idst) > 0
                ORDER BY total_badges DESC";

        $res = $this->db->query($query);
        if($res && $this->db->num_rows($res) > 0){
            $position = 1;
            $prevBadgeCount = null;
            while($row = $this->db->fetch_assoc($res)){
                $useridst = $row['idst'];
                $userid = $acl_man->relativeId($row['userid']);
                $userBadgeCount = $row['total_badges'];
                $avatar = $row['avatar'];
                $fullname = $row['fullname'];
                $formaUser = new \FormaLms\lib\FormaUser($userid);
                $userimage = !empty($avatar) ? $formaUser->getAvatar() : getPathImage() . "standard/user.png";
                if ($userBadgeCount !== $prevBadgeCount) {
                    $prevBadgeCount = $userBadgeCount;
                }else{
                    $position -=1;
                }
                $output[] =[
                    'useridst'=>$useridst,
                    'fullname'=>$fullname,
                    'userbadgecount'=>$userBadgeCount,
                    'userimage'=>$userimage,
                    'position'=>$position,
                ];
                $position++;
            }
        }
        else{
            $output = [];
        }

        return $output;
    }


    public function getNumberOrdinal($number) {
        if($number === 0 || $number == ''){
            return $number;
        }
        $b = $number % 10;
        $output = ((int)($number % 100 / 10) === 1) ? 'th' :
                (($b === 1) ? 'st' :
                (($b === 2) ? 'nd' :
                (($b === 3) ? 'rd' : 'th')));
        return $number . $output;
    }

    public function getUsersList(){
        $query = "SELECT idst, CONCAT(firstname, ' ', lastname) AS fullname FROM core_user WHERE userid NOT IN ('/Anonymous') AND userid !='' ORDER BY firstname, lastname, idst";
        $rs = $this->db->query($query);
        $users_info = [];
        if (sql_num_rows($rs) > 0) {
            while ($info = sql_fetch_assoc($rs)) {
                $users_info[] = $info;
            }
        }

        return $users_info;
    }

    public function getCourseList(){
        $query = "SELECT idCourse,code, CONCAT([name], ' - [', code,']') AS course_title FROM %lms_course WHERE course_type <> 'assessment' ORDER BY [name]";
        $rs = $this->db->query($query);
        $course_info = [];
        if (sql_num_rows($rs) > 0) {
            while ($info = sql_fetch_assoc($rs)) {
                $course_info[] = $info;
            }
        }

        return $course_info;
    }

    public function savenotification($requestData){
        $id = $requestData['id'];
        $title = $requestData['title'];
        $event = $requestData['event'];
        $recipent_type = $requestData['recipent_type'];
        $recipents = (isset($requestData['recipents']) && is_array($requestData['recipents'])) ? implode("¦",$requestData['recipents']) : '';
        $course_filter = (isset($requestData['course_filter']) && is_array($requestData['course_filter'])) ? implode("¦",$requestData['course_filter']) : '';
        $start_date = $requestData['start_date'] ?? '';
        $end_date = $requestData['end_date'] ?? '';
        $body = $this->db->real_escape_string($requestData['body']) ?? '';
        $status = $requestData['status'] ?? '0';
        $allow_comment = $requestData['allow_comment'] ?? '0';

        $start_date = empty($start_date) ? 'null' : "'".substr(\Format::dateDb($start_date, 'date'), 0, 10)."'";
        $end_date = empty($end_date) ? 'null' : "'".substr(\Format::dateDb($end_date, 'date'), 0, 10)."'";

        $query = "";
        if(!empty($id)){
            $query = "UPDATE learning_tiga_notification SET
                title='$title',
                event='$event',
                recipient_type='$recipent_type',
                recipients='$recipents',
                course_filter='$course_filter',
                start_date=$start_date,
                end_date=$end_date,
                body='$body',
                status='$status',
                allow_comment='$allow_comment'
                WHERE id='$id'
            ";
        }
        else{
            $query = "INSERT INTO learning_tiga_notification (title,event,recipient_type,recipients,course_filter,start_date,end_date,body,status,allow_comment)
            VALUES('$title','$event','$recipent_type','$recipents','$course_filter',$start_date,$end_date,'$body','$status','$allow_comment')";
        }

        return sql_query($query);

    }

    public function getnotifications($id=null){
        $query = "SELECT * FROM learning_tiga_notification ";
        if(!empty($id)){
            $query .=" WHERE id='$id' ";
        }

        $res = $this->db->query($query);
        $notifydata = [];
        if($res && $this->db->num_rows($res)>0){
            while($row = $this->db->fetch_assoc($res)){
                $row['start_date'] = ($row['start_date'] == null || $row['start_date'] =='1900-01-01 00:00:00.000') ? '' : $row['start_date'];
                $row['end_date'] = ($row['end_date'] == null || $row['end_date'] =='1900-01-01 00:00:00.000') ? '' : $row['end_date'];
                if(!empty($id)){
                    $notifydata = $row;
                }else{
                    $notifydata[] = $row;
                }

            }
        }

        return $notifydata;
    }

    public function deleteNotification($id){
        if(empty($id)){
            return false;
        }

        $query = "DELETE FROM learning_tiga_notification WHERE id='$id'";

        return sql_query($query);
    }

}



