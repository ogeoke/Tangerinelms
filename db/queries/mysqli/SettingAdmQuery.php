<?php

namespace Tangerine365\db\queries\mysqli;

class SettingAdmQuery
{
    //Save banner
    public static function saveBanner($params=[]) {
        extract($params, EXTR_SKIP);
        return "
            INSERT INTO core_footer_banners (title, image_path, link, `status`, created_at, updated_at)
            VALUES ('$title', '$filename', '$link', '$status', GETDATE(), GETDATE())
        ";
    }

    //Update banner
    public static function updateBanner($params=[]) {
        extract($params, EXTR_SKIP);
        return "
            UPDATE core_footer_banners
            SET title = '$title' $imagePath, link = '$link', `status` = '$status', updated_at = GETDATE()
            WHERE id = '$bannerid'
        ";
    }

   //Fetch banners
    public static function getBanners($params = []) {
        extract($params, EXTR_SKIP);
        $query = "SELECT id, title, image_path, link, `status`, created_at, updated_at FROM core_footer_banners";

        if (isset($status) && !empty($status)) {
            $query .= " WHERE `status` = '$status'";
        }

        return $query;

    }

    //Fetch banner by ID
    public static function getBannerById($params = []) {
        extract($params, EXTR_SKIP);
        return "SELECT id, title, image_path, link, `status`, created_at, updated_at FROM core_footer_banners WHERE id = $id";
    }

}