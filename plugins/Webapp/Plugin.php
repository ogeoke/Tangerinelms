<?php

/*
 * Web App
 *
 * Copyright (c) 2026 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Webapp;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class Plugin extends \Tangerine365Plugin
{
    /** Every step is idempotent, so update() runs the same code on an existing install. */
    public static function install()
    {
        return self::activate();
    }

    public static function update()
    {
        return self::activate();
    }

    /** The tables stay: without the same key every device would have to turn notifications on again. */
    public static function uninstall()
    {
        return true;
    }

    public static function activate()
    {
        require_once _adm_ . '/models/PluginmanagerAdm.php';
        $tables = (new \PluginmanagerAdm())->importSqlFile(__DIR__ . '/db/' . getDatabaseDriver() . '/install.sql');
        if (is_array($tables) && empty($tables['ok'])) {
            return false;
        }
        require_once __DIR__ . '/Features/lib/lib.webpush.php';
        WebPush::createKey();
        parent::addRequest('lms', 'webapp', 'WebappLmsController', 'WebappLms');

        return true;
    }
}
