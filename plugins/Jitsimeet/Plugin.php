<?php

/*
 * Jitsimeet
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Jitsimeet;


class Plugin extends \FormaPlugin
{
    public static function getModule() {
        return "jitsimeet";
    }

    public static function install()
    {
        parent::addSetting('jitsimeet_url', 'string', 255, '');
        parent::addSetting('jitsimeet_appid', 'string', 255, '');
        parent::addSetting('jitsimeet_apikeyid', 'string', 255, '');
        parent::addSetting('jitsimeet_apikey', 'textarea', 65535, '');

        self::addRequest('lms', 'jitsimeet', 'JitsimeetLmsController', 'JitsimeetLms');

        //create a module
        self::createModule();
    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
        self::removeModule();
    }

    public static function activate()
    {

    }

    public static function deactivate()
    {

    }

    private static function createModule(){
        $checkQuery = "SELECT 1 FROM learning_module WHERE module_name = 'jitsimeet'";
        $exists = false;
        $res = sql_query($checkQuery);
        if($res && sql_num_rows($res) >=1){
            $exists = true;
        }

        if(!$exists){
            $insertQuery = "INSERT INTO learning_module (module_name, default_op, default_name, token_associated, file_name, class_name, module_info,mvc_path) VALUES('jitsimeet', 'show', '_JITSI_MEET_VIDEO_CONFERENCING', 'view', 'class.jitsimeet.php', 'Module_Jitsimeet', 'plugin','')";

            sql_query($insertQuery);
        }
    }

    private static function removeModule(){
        $query = "
        DELETE FROM learning_module
        WHERE module_name = 'jitsimeet'";

        sql_query($query);
    }

}
