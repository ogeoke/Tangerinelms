<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Emaillogger;


class Plugin extends \Tangerine365Plugin
{
    /**
     * Administrator Profile permissions, enforced by EmailloggerAlmsController:
     *   view: list and preview logs, del: delete logs, resend: resend failed emails.
     */
    public const ADMIN_PERMISSIONS = ['view', 'del', 'resend'];

    public static function getModule() {
        return "emaillogger";
    }

    public static function install()
    {
        parent::addSetting('log_failed_emails', 'on_off', 10, 'on');
        parent::addSetting('log_successful_emails', 'on_off', 10, 'on');

        // Other administrators get access through their Administrator Profile.
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];

         // CORE MENU
        $menu = ['name' => '_EMAILLOGGER','idParent'=>'4', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'emaillogger', 'defaultName' => '_EMAILLOGGER', 'associatedToken' => 'view', 'mvcPath' => 'alms/emaillogger/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_godadmin);

        self::ensureSchema();
        // Every administrator could view, delete and resend before permissions were enforced.
        parent::registerAdminPermissions('/lms/admin/emaillogger/', self::ADMIN_PERMISSIONS, self::ADMIN_PERMISSIONS);
    }

    public static function update()
    {
        self::activate();
    }

    public static function uninstall()
    {
        // Code to handle plugin uninstallation
    }

    public static function activate()
    {
        // Code to handle plugin activation
        parent::addRequest('alms', 'emaillogger', 'EmailloggerAlmsController', 'EmailloggerAlms');
        self::ensureSchema();
        parent::registerAdminPermissions('/lms/admin/emaillogger/', self::ADMIN_PERMISSIONS, self::ADMIN_PERMISSIONS);
    }

    public static function deactivate()
    {
        // Code to handle plugin deactivation
    }

    /**
     * Idempotent upgrade of installations created before tenant scoping and indexes.
     * Existing rows keep tenant_id NULL (main instance).
     */
    private static function ensureSchema()
    {
        if (!sql_column_exists('core_email_logs', 'tenant_id')) {
            sql_query(isMssql() ? 'ALTER TABLE core_email_logs ADD tenant_id INT NULL' : 'ALTER TABLE core_email_logs ADD COLUMN tenant_id INT NULL');
        }

        $indexes = [
            'idx_email_logs_sent_at' => 'sent_at',
            'idx_email_logs_status_sent' => 'status, sent_at',
            'idx_email_logs_tenant_sent' => 'tenant_id, sent_at',
        ];
        foreach ($indexes as $name => $columns) {
            $exists = isMssql()
                ? sql_query("SELECT 1 FROM sys.indexes WHERE name = '$name' AND object_id = OBJECT_ID('core_email_logs')")
                : sql_query("SHOW INDEX FROM core_email_logs WHERE Key_name = '$name'");
            if (!$exists || !sql_num_rows($exists)) {
                sql_query("CREATE INDEX $name ON core_email_logs ($columns)");
            }
        }
    }
}
