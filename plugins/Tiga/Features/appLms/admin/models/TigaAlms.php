<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2022 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class TigaAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getPerm()
    {
        return ['view' => 'standard/view.png'];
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
                if(!empty($threshold)){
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

    public function getUserBadge($userIdst){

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

        if($pointsEnabled){
            $pointQuery = "INSERT INTO learning_tiga_points (user_idst, $pointTypeCountName, year_received) VALUES ('$userIdst', '$pointTypeCounts', '$year_received')";

            if (!empty($userPointRecord)) {
                $pointQuery = "UPDATE learning_tiga_points
                    SET $pointTypeCountName = COALESCE($pointTypeCountName, 0) + 1
                    WHERE user_idst = '$userIdst' AND year_received = '$year_received'";
            }

            if ($pointTypeEnabled) {
                $pointQuery = "INSERT INTO learning_tiga_points (user_idst, $pointTypeName, $pointTypeCountName, year_received) VALUES ('$userIdst', '$points', '$pointTypeCounts', '$year_received')";

                if (!empty($userPointRecord)) {
                    $pointQuery = "UPDATE learning_tiga_points
                        SET $pointTypeName = COALESCE($pointTypeName, 0) + $points,
                        $pointTypeCountName = COALESCE($pointTypeCountName, 0) + 1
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
            COALESCE(discussion_points, 0)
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
            return 0;
        }
        $year_received = $year_received ?? date('Y');
        // Build the SQL query based on parameters
        $query = "SELECT user_level FROM learning_tiga_levels WHERE user_idst = '$userIdst' AND year_received='$year_received'";

        $res = $this->db->query($query);
        $userLevel = 0;
        if ($res && $this->db->num_rows($res) > 0) {
            $row = $this->db->fetch_assoc($res);
            $userLevel = $row['user_level'];
        }

        return $userLevel;
    }

    public function upgradeUserLevel($userIdst,$year_received = null){


        $year_received = $year_received ?? date('Y');
        $levelConfig = $this->getSettings('levels');

        $badgeCount = $this->getUserBadgeCount($userIdst);

        $course_level = $levelConfig['course_level'];
        $courseLevelEnabled = $levelConfig['enable_course_level'];
        $levelEnabled = $this->getSettings('global','enable_levels') ?? false;

        $totalUserPoints = $this->getTotalUserPoints($userIdst);
        $point_level = $levelConfig['point_level'];
        $pointLevelEnabled = $levelConfig['enable_point_level'];

        $query = "IF EXISTS (SELECT 1 FROM learning_tiga_levels WHERE user_idst = ? AND year_received = ?)
            UPDATE learning_tiga_levels SET user_level = user_level + 1
            WHERE user_idst = ? AND year_received = ?
        ELSE
            INSERT INTO learning_tiga_levels (user_idst, user_level, year_received) VALUES (?, 1, ?)";

    }
    public function upgradeUserLevelByPoint($userIdst,$year_received = null){
        if(empty($userIdst)){
            return false;
        }
        $year_received = $year_received ?? date('Y');
        $levelConfig = $this->getSettings('levels');
        $totalUserPoints = $this->getTotalUserPoints($userIdst);
        $point_level = $levelConfig['point_level'];
        $pointLevelEnabled = $levelConfig['enable_point_level'];
        $levelEnabled = $this->getSettings('global','enable_levels') ?? false;

        if($levelEnabled && $pointLevelEnabled && $point_level == $totalUserPoints){
            $userLevel = $this->getUserLevel($userIdst);

            $query = "INSERT INTO learning_tiga_levels (user_idst, user_level, year_received) VALUES ('$userIdst', '1', '$year_received')";

            if ($userLevel>0) {
                $query = "UPDATE learning_tiga_levels
                    SET user_level = COALESCE(user_level, 0) + 1
                    WHERE user_idst = '$userIdst' AND year_received = '$year_received'";
            }
                // Execute the query
                $res = $this->db->query($query);
                return $res ?? false;

        }
        return false;
    }
    public function upgradeUserLevelByBadge($userIdst,$year_received = null){
        if(empty($userIdst)){
            return false;
        }
        $year_received = $year_received ?? date('Y');
        $levelConfig = $this->getSettings('levels');
        $badgeCount = $this->getUserBadgeCount($userIdst);
        $course_level = $levelConfig['course_level'];
        $courseLevelEnabled = $levelConfig['enable_course_level'];
        $levelEnabled = $this->getSettings('global','enable_levels') ?? false;

        if($levelEnabled && $courseLevelEnabled &&  $course_level == $badgeCount){
            $userLevel = $this->getUserLevel($userIdst);

            $query = "INSERT INTO learning_tiga_levels (user_idst, user_level, year_received) VALUES ('$userIdst', '1', '$year_received')";

            if ($userLevel>0) {
                $query = "UPDATE learning_tiga_levels
                    SET user_level = COALESCE(user_level, 0) + 1
                    WHERE user_idst = '$userIdst' AND year_received = '$year_received'";
            }
                // Execute the query
                $res = $this->db->query($query);
                return $res ?? false;

        }
        return false;
    }



}
