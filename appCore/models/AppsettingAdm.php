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

class AppsettingAdm extends Model
{
    protected $db;
    protected $table;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getSettings($param_name = null) {
        $tenant_query = getTenantQuery("core_appsettings");
        if ($param_name !== null) {
            $param_name = $this->db->real_escape_string($param_name);
            $res = sql_query("SELECT param_value FROM core_appsettings WHERE param_name = '$param_name' " . $tenant_query);
            if ($res && $this->db->num_rows($res) > 0) {
                $row = $this->db->fetch_assoc($res);
                if (isset($row['param_value'])) {
                    if ($param_name === 'enable_banner' || $param_name === 'maintenance_mode') {
                        return empty($row['param_value']) ? 'false' : $row['param_value'];
                    } else {
                        return empty($row['param_value']) ? '' : $row['param_value'];
                    }
                }
                return ($param_name === 'enable_banner' || $param_name === 'maintenance_mode') ? 'false' : '';
            }
            return ($param_name === 'enable_banner' || $param_name === 'maintenance_mode') ? 'false' : '';
        } else {
            $settings = [];
            $res = sql_query("SELECT param_name, param_value FROM core_appsettings WHERE 1 " . $tenant_query);
            if ($res && $this->db->num_rows($res) > 0) {
                while ($row = $this->db->fetch_assoc($res)) {
                    if ($row['param_name'] === 'enable_banner' || $row['param_name'] === 'maintenance_mode') {
                        $row['param_value'] = empty($row['param_value']) ? 'false' : $row['param_value'];
                    }
                    $settings[$row['param_name']] = $row['param_value'];
                }
            }
            return $settings;
        }
    }


    // save settings
    public function saveSettings($settings) {
        $output = false;

        foreach ($settings as $param_name => $param_value) {
            $result = $this->updateSetting($param_name, $param_value);
            if ($result) {
                $output = true;
            }
        }

        return $output;
    }
    public function updateSetting($param_name, $param_value) {
        $param_name = $this->db->real_escape_string($param_name);
        $param_value = $this->db->real_escape_string($param_value);
        $tenant_query = getTenantQuery("core_appsettings");
        //check if the param_name exists in the database
        $sql_check = "SELECT 1 FROM core_appsettings WHERE param_name = '$param_name' " . $tenant_query;
        $param_exists = sql_query($sql_check);

        // Get the current date function based on the database driver
        $currentDate = sql_get_current_date();

        // If the record exists, perform an UPDATE, otherwise INSERT
        if ($param_exists && $this->db->num_rows($param_exists) > 0) {
            // Record exists, perform an UPDATE
            $query = "
                UPDATE core_appsettings
                SET param_value = '$param_value', updated_at = $currentDate
                WHERE param_name = '$param_name' " . $tenant_query;
        } else {
            // Record does not exist, perform an INSERT
            $query = "
                INSERT INTO core_appsettings (param_name, param_value, created_at, updated_at)
                VALUES ('$param_name', '$param_value', $currentDate, $currentDate)
            ";
        }

        $res = sql_query($query);
        if(empty($param_exists) || ($param_exists && $this->db->num_rows($param_exists) == 0)){
            updateTenantIdAfterInsert("core_appsettings");
        }
        return $res ? true : false;
    }


    //Save banner
    public function saveBanner($bannerid, $title, $filename, $link, $status) {
        $bannerid = $this->db->real_escape_string($bannerid);
        $title = $this->db->real_escape_string($title);
        $filename = $this->db->real_escape_string($filename);
        $link = $this->db->real_escape_string($link);
        $status = $this->db->real_escape_string($status);
        $currentDate = sql_get_current_date();

        if (empty($bannerid)) {
            // Insert new banner
            $sql = "
                INSERT INTO core_appbanners (title, image_path, link, ". sql_format_column('status') .", created_at, updated_at)
                VALUES ('$title', '$filename', '$link', '$status', $currentDate, $currentDate)
            ";
        } else {
            // Update existing banner
            $imagePath = !empty($filename) ? ", image_path = '$filename'" : '';
            $sql = "
                UPDATE core_appbanners
                SET title = '$title' $imagePath, link = '$link', ". sql_format_column('status') ." = '$status', updated_at = $currentDate
                WHERE id = '$bannerid'
            ";
        }

        // Execute the query
        $res = sql_query($sql);
        if(empty($bannerid) && $res){
            updateTenantIdAfterInsert("core_appbanners");
        }
        return $res ? true : false;
    }

   // Fetch banners
    public function getBanners($status = null) {
        $banners = [];
        $siteUrl = Tangerine365\lib\Get::site_url();
        $path = _files_ . '/common/banners/';
        $bannerBaseUrl = $siteUrl . _folder_files_ . '/common/banners/';
        $tenant_query = getTenantQuery("core_appbanners");
        $query = "SELECT id, title, image_path, link, ". sql_format_column('status') .", created_at, updated_at FROM core_appbanners WHERE 1 " . $tenant_query;

        if ($status !== null) {
            $status = $this->db->real_escape_string($status);
            $query .= " AND status = '$status'";
        }

        $res = sql_query($query);

        if ($res && $this->db->num_rows($res) > 0) {
            while ($row = $this->db->fetch_assoc($res)) {
                if(fsMethod()){
                    if(!empty($row['image_path']) && filter_var($row['image_path'], FILTER_VALIDATE_URL)){
                        $row['banner_url'] = $row['image_path'];
                        $banners[] = $row;
                    }
                }else{
                    if(!empty($row['image_path']) && is_file($path . $row['image_path'])){
                    $row['banner_url'] = $bannerBaseUrl . $row['image_path'];
                    $row['banner_url'] = $bannerBaseUrl . $row['image_path'];
                    $banners[] = $row;
                }
                }



            }
        }

        return $banners;
    }

    //Fetch banner by ID
    public function getBannerById($id) {
        $banner = [];
        $tenant_query = getTenantQuery("core_appbanners");
        $query = "SELECT id, title, image_path, link, ". sql_format_column('status') .", created_at, updated_at FROM core_appbanners WHERE id = $id " . $tenant_query;
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $banner = $this->db->fetch_assoc($res);
        }
        return $banner;
    }

    //Delete banner
    public function deleteBanner($id) {
        require_once _base_ . '/lib/lib.upload.php';
        $oldBannerData = $this->getBannerById($id);
        $oldBannerFile = $oldBannerData['image_path'] ?? '';
        $path = _files_ .  '/common/banners/';
        $banner_url = strstr($oldBannerFile, '/files/');
        $banner_url = ltrim(str_replace('/files/', '', $banner_url), '/');
        $tenant_query = getTenantQuery("core_appbanners");
        $query = "DELETE FROM core_appbanners WHERE id = $id " . $tenant_query;
        $res = sql_query($query);
        if($res ){
            if(fsMethod()){
                $api_res = api_delete($banner_url);
                if(!$api_res['success']){
                    return false;
                }
            }elseif (!empty($oldBannerFile)){
                if (is_file("$path$oldBannerFile")) {
                    unlink("$path$oldBannerFile");
                }
            }

        }

        return $res ? true : false;
    }


}
