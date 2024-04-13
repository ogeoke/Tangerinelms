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
        if ($tab_name !== null) {
            $sql .= " WHERE tab_name = '$tab_name'";
            if ($field_name !== null) {
                $sql .= " AND field_name = '$field_name'";
            }
        }

        $res = $this->db->query($sql);
        // Fetch the results into an associative array
        $settings = array();
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $field_value = $row['field_value'];
                // Convert "true" or "false" strings to boolean values
                if ($field_value === "true") {
                    $field_value = true;
                } elseif ($field_value === "false") {
                    $field_value = false;
                }
                $settings[$row['tab_name']][$row['field_name']] = $field_value;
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

    public function getBadges($badgeid=null,$type=null){
         // Build the SQL query based on parameters
         $sql = "SELECT * FROM learning_tiga_badges WHERE 1=1 ";

        if ($badgeid !== null) {
        $sql .= " AND id = '$badgeid'";
        }
        if ($type !== null) {
            $sql .= " AND type = '$type'";
            }
        $sql .=" ORDER BY id";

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
                if(!isset($new_badges[$badge['type']])){
                    $new_badges[$badge['type']] =[];
                }
                $new_badges[$badge['type']][]=$badge;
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

}
