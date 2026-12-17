<?php

/*
 * Attestation
 *
 * Copyright (c) 2026 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Attestation;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class Plugin extends \Tangerine365Plugin
{
    /** Every step is idempotent, so update() runs the same code on an existing install. */
    public static function install()
    {
        // off until an organisation decides it may keep learners' IP addresses
        parent::addSetting('Attestation_capture_ip', 'enum', 3, 'off', 1);

        return self::activate();
    }

    public static function update()
    {
        return self::install();
    }

    /** The tables stay: they hold the audit record of what learners declared. */
    public static function uninstall()
    {
        return self::deactivate();
    }

    public static function activate()
    {
        require_once _adm_ . '/models/PluginmanagerAdm.php';
        $tables = (new \PluginmanagerAdm())->importSqlFile(__DIR__ . '/db/' . getDatabaseDriver() . '/install.sql');
        if (is_array($tables) && empty($tables['ok'])) {
            return false;
        }
        // added in 1.1.0, for attestations before or after a learning object
        foreach (['attestation' => ['id_org' => 'INT'], 'attestation_submission' => ['id_org' => 'INT', 'lo_title' => (isMssql() ? 'N' : '') . 'VARCHAR(255)']] as $table => $columns) {
            foreach ($columns as $column => $type) {
                if (!sql_column_exists($table, $column) && !sql_query("ALTER TABLE $table ADD $column $type NULL")) {
                    return false;
                }
            }
        }
        parent::addRequest('lms', 'attestation', 'AttestationLmsController', 'AttestationLms');

        // Course menus used for new courses. Existing courses get the item when a teacher next opens them
        // (Attestation::ensureCourseMenu), because adding it to every course at once is slow on large sites.
        self::moduleManager()->installModule();
        $mains = [];
        $res = sql_query("SELECT idMain FROM %lms_menucustom_main WHERE name = 'Teacher Area' AND idMain NOT IN"
            . " (SELECT u.idMain FROM %lms_menucustom_under u JOIN %lms_module m ON m.idModule = u.idModule WHERE m.module_name = 'attestation')");
        while ($res && ($row = sql_fetch_assoc($res))) {
            $mains[] = (int) $row['idMain'];
        }
        foreach ($mains as $idMain) {
            self::moduleManager($idMain)->addModuleToLmsMenu();
        }

        return true;
    }

    public static function deactivate()
    {
        $module = "(SELECT idModule FROM %lms_module WHERE module_name = 'attestation')";
        sql_query("DELETE FROM %lms_menucourse_under WHERE idModule IN $module");
        sql_query("DELETE FROM %lms_menucustom_under WHERE idModule IN $module");
        sql_query("DELETE FROM %lms_module WHERE module_name = 'attestation'");
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $acl->deleteRoleFromPath('/lms/course/private/%/attestation/');
        $acl->deleteRoleFromPath('/lms/course/private/attestation/');

        return true;
    }

    public static function moduleManager(?int $idMain = null): \ModuleManager
    {
        require_once _base_ . '/lib/lib.modulemanager.php';
        require_once _lms_ . '/lib/lib.levels.php';

        return new \ModuleManager('attestation', 'Attestations', [
            'default_op' => 'manage',
            'default_name' => 'ATTESTATIONS',
            'mvc_path' => 'lms/attestation/manage',
            'main_module_id' => $idMain,
            'permissions' => [
                7 => ['view' => 1, 'mod' => 1],
                6 => ['view' => 1, 'mod' => 1],
            ],
        ]);
    }
}
