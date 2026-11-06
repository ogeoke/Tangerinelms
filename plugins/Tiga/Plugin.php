<?php

/*
 * Tiga
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Tiga;


class Plugin extends \Tangerine365Plugin
{
    public static function getModule() {
        return "tiga";
    }

    public static function install()
    {
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

        parent::addSetting('Tiga', 'on_off', 10, 'on');

         // CORE MENU
        $menu = ['name' => '_GAMIFICATION','idParent'=>'5', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'tiga', 'defaultName' => '_GAMIFICATION', 'associatedToken' => 'view', 'mvcPath' => 'alms/tiga/gamification', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

        self::addRequest('alms', 'tiga', 'TigaAlmsController', 'TigaAlms');


    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        parent::addRequest('alms', 'tiga', 'TigaAlmsController', 'TigaAlms');
        self::updateBadges();
        self::updateSettings();
        self::createBadgeFolders();
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }

    public static function createBadgeFolders() {
        $folderPath = _base_ . '/files/tiga/badges';

        // Check if the folder exists
        if (!is_dir($folderPath)) {
            // Attempt to create the folder recursively
            if (mkdir($folderPath, 0777, true)) {
                // var_dump("Folder created successfully!");
            } else {
                // var_dump("Failed to create folder.");
            }
        }

        // Create additional folders within $folderPath
        $subFolders = ['activity', 'certification', 'communication', 'learning', 'test'];
        foreach ($subFolders as $subFolder) {
            $subFolderPath = $folderPath . '/' . $subFolder;
            if (!is_dir($subFolderPath)) {
                if (mkdir($subFolderPath, 0777, true)) {
                    // var_dump("Folder [$subFolder] created successfully!");
                } else {
                    // var_dump("Failed to create folder [$subFolder].");
                }
            }
        }
    }

    public static function updateBadges(){
        // Array of badge details
        $badgeDetails = array(
            // Activity badges
            array('title' => 'Activity Newbie', 'description' => '4 logins', 'type' => 'activity', 'threshold'=>4),
            array('title' => 'Activity Grower', 'description' => '8 logins', 'type' => 'activity', 'threshold'=>8),
            array('title' => 'Activity Adventurer', 'description' => '16 logins', 'type' => 'activity', 'threshold'=>16),
            array('title' => 'Activity Explorer', 'description' => '32 logins', 'type' => 'activity', 'threshold'=>32),
            array('title' => 'Activity Star', 'description' => '64 logins', 'type' => 'activity', 'threshold'=>64),
            array('title' => 'Activity Superstar', 'description' => '128 logins', 'type' => 'activity', 'threshold'=>128),
            array('title' => 'Activity Master', 'description' => '256 logins', 'type' => 'activity', 'threshold'=>256),
            array('title' => 'Activity Grandmaster', 'description' => '512 logins', 'type' => 'activity', 'threshold'=>512),

            // Learning badges
            array('title' => 'Learning Newbie', 'description' => '1 completed course', 'type' => 'learning', 'threshold'=>1),
            array('title' => 'Learning Grower', 'description' => '2 completed courses', 'type' => 'learning', 'threshold'=>2),
            array('title' => 'Learning Adventurer', 'description' => '4 completed courses', 'type' => 'learning', 'threshold'=>4),
            array('title' => 'Learning Explorer', 'description' => '8 completed courses', 'type' => 'learning', 'threshold'=>8),
            array('title' => 'Learning Star', 'description' => '16 completed courses', 'type' => 'learning', 'threshold'=>16),
            array('title' => 'Learning Superstar', 'description' => '32 completed courses', 'type' => 'learning', 'threshold'=>32),
            array('title' => 'Learning Master', 'description' => '64 completed courses', 'type' => 'learning', 'threshold'=>64),
            array('title' => 'Learning Grandmaster', 'description' => '128 completed courses', 'type' => 'learning', 'threshold'=>128),

            // Certification badges
            array('title' => 'Certification Newbie', 'description' => '1 certification', 'type' => 'certification', 'threshold'=>1),
            array('title' => 'Certification Grower', 'description' => '2 certifications', 'type' => 'certification', 'threshold'=>2),
            array('title' => 'Certification Adventurer', 'description' => '4 certifications', 'type' => 'certification', 'threshold'=>4),
            array('title' => 'Certification Explorer', 'description' => '8 certifications', 'type' => 'certification', 'threshold'=>8),
            array('title' => 'Certification Star', 'description' => '16 certifications', 'type' => 'certification', 'threshold'=>16),
            array('title' => 'Certification Superstar', 'description' => '32 certifications', 'type' => 'certification', 'threshold'=>32),
            array('title' => 'Certification Master', 'description' => '64 certifications', 'type' => 'certification', 'threshold'=>64),
            array('title' => 'Certification Grandmaster', 'description' => '128 certifications', 'type' => 'certification', 'threshold'=>128),

            // Test badges
            array('title' => 'Test Newbie', 'description' => '4 passed tests', 'type' => 'test', 'threshold'=>4),
            array('title' => 'Test Grower', 'description' => '8 passed tests', 'type' => 'test', 'threshold'=>8),
            array('title' => 'Test Adventurer', 'description' => '16 passed tests', 'type' => 'test', 'threshold'=>16),
            array('title' => 'Test Explorer', 'description' => '32 passed tests', 'type' => 'test', 'threshold'=>32),
            array('title' => 'Test Star', 'description' => '64 passed tests', 'type' => 'test', 'threshold'=>64),
            array('title' => 'Test Superstar', 'description' => '128 passed tests', 'type' => 'test', 'threshold'=>128),
            array('title' => 'Test Master', 'description' => '256 passed tests', 'type' => 'test', 'threshold'=>256),
            array('title' => 'Test Grandmaster', 'description' => '512 passed tests', 'type' => 'test', 'threshold'=>512),

            // Communication badges
            array('title' => 'Communication Newbie', 'description' => '2 discussion topics or comments', 'type' => 'communication', 'threshold'=>3),
            array('title' => 'Communication Grower', 'description' => '4 discussion topics or comments', 'type' => 'communication', 'threshold'=>4),
            array('title' => 'Communication Adventurer', 'description' => '8 discussion topics or comments', 'type' => 'communication', 'threshold'=>8),
            array('title' => 'Communication Explorer', 'description' => '16 discussion topics or comments', 'type' => 'communication', 'threshold'=>16),
            array('title' => 'Communication Star', 'description' => '32 discussion topics or comments', 'type' => 'communication', 'threshold'=>32),
            array('title' => 'Communication Superstar', 'description' => '64 discussion topics or comments', 'type' => 'communication', 'threshold'=>64),
            array('title' => 'Communication Master', 'description' => '128 discussion topics or comments', 'type' => 'communication', 'threshold'=>128),
            array('title' => 'Communication Grandmaster', 'description' => '256 discussion topics or comments', 'type' => 'communication', 'threshold'=>256)
        );

        $tenantArr = [null];

        if (isCloudInstance()) {
            $multitenancy = new \MultitenancyAdm();
            $tenants = $multitenancy->getAllTenants();

            foreach ($tenants as $tenant) {
                $tenantArr[] = (int) $tenant['orgId'];
            }
        }

        foreach ($tenantArr as $tenantId) {
            $tenantCondition = $tenantId === null ? " AND tenant_id IS NULL" : " AND tenant_id = " . (int) $tenantId;
            // Loop through the array of badge details
            foreach ($badgeDetails as $badge) {
                // Check if the badge already exists in the database
                $sql = "SELECT id FROM learning_tiga_badges WHERE title = '" . $badge['title'] . "'". $tenantCondition;
                $result = sql_query($sql);

                if (sql_num_rows($result) <= 0) {
                    // If the badge does not exist, insert it into the database
                    $filename = strtolower(str_replace(' ', '_', $badge['title'])) . ".png";
                    $insertSql = "INSERT INTO learning_tiga_badges (title, description, type,threshold, default_filename, tenant_id) VALUES ('" . $badge['title'] . "', '" . $badge['description'] . "', '" . $badge['type'] ."', '" . $badge['threshold'] . "', '" . $filename . "' , " . ($tenantId === null ? 'NULL' : (int) $tenantId) . ")";
                    sql_query($insertSql);
                }
            }
        }
    }

    public static function updateSettings(){
        $settingData = array(
            array('tab_name' => 'points', 'field_name' => 'login_points', 'field_value' => '25', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'enable_login_points', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'course_points', 'field_value' => '100', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'enable_course_points', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'certificate_points', 'field_value' => '150', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'enable_certificate_points', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'test_points', 'field_value' => '250', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'enable_test_points', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'discussion_points', 'field_value' => '50', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'enable_discussion_points', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'competence_points', 'field_value' => '50', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'points', 'field_name' => 'enable_competence_points', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'badges', 'field_name' => 'login_badge', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'badges', 'field_name' => 'course_badge', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'badges', 'field_name' => 'certificate_badge', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'badges', 'field_name' => 'test_badge', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'badges', 'field_name' => 'discussion_badge', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'levels', 'field_name' => 'point_level', 'field_value' => '100', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'levels', 'field_name' => 'enable_point_level', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'levels', 'field_name' => 'course_level', 'field_value' => '500', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'levels', 'field_name' => 'enable_course_level', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'levels', 'field_name' => 'badge_level', 'field_value' => '500', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'levels', 'field_name' => 'enable_badge_level', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'global', 'field_name' => 'enable_points', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'global', 'field_name' => 'enable_badges', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'global', 'field_name' => 'enable_levels', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'global', 'field_name' => 'enable_leaderboard', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'global', 'field_name' => 'show_levels', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'global', 'field_name' => 'show_points', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')),
            array('tab_name' => 'global', 'field_name' => 'show_badges', 'field_value' => 'true', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'))
        );

        foreach ($settingData as $settingRec) {
            // Check if the badge already exists in the database
            $sql = "SELECT id FROM learning_tiga_settings WHERE tab_name = '{$settingRec['tab_name']}' AND field_name = '{$settingRec['field_name']}'";
            $result = sql_query($sql);

            if (sql_num_rows($result) <= 0) {
                // If the badge does not exist, insert it into the database
                $filename = strtolower(str_replace(' ', '_', $settingRec['title'])) . ".png";
                $insertSql = "INSERT INTO learning_tiga_settings (tab_name, field_name, field_value) VALUES ('" . $settingRec['tab_name'] . "', '" . $settingRec['field_name'] . "', '" . $settingRec['field_value'] . "')";
                sql_query($insertSql);
            }
        }

    }
}
