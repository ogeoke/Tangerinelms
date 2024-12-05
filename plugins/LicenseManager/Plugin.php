<?php


/*
 * LicenseManager
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\LicenseManager;

defined('IN_FORMA') or exit('Direct access is forbidden.');

class Plugin extends \FormaPlugin
{
    public static function install(){
        self::addRequest('alms', 'licmgr', 'LicmgrAlmsController', 'LicmgrAlms');
    }

    public static function uninstall(){

    }

    public static function activate(){

    }

    public static function deactivate(){

    }

}
