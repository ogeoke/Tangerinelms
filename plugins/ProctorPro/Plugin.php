<?php

/*
 * ProctorPro
 *
 * Copyright (c) 2026 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\ProctorPro;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/Features/lib/lib.proctorpro.php';

class Plugin extends \Tangerine365Plugin
{
    /** Administrator Profile permissions /lms/admin/proctorpro/<token>; super admins always pass. */
    public const ADMIN_PERMISSIONS = ['view', 'mod'];
    /** scheduler/Tasks/ProctorProRetentionTask.php; the scheduler runs only tasks listed in core_scheduler_tasks */
    public const RETENTION_TASK = 'ProctorPro Retention Task';

    /** Every step is idempotent, so update() runs the same code on an existing install. */
    public static function install()
    {
        // edited on Admin > E-Learning > ProctorPro
        parent::addSetting('ProctorPro_rules', 'tinymyce_textarea', 65535, '<ul>
<li>Keep your face clearly visible to the camera for the whole exam. Only you may be in view.</li>
<li>Share your entire screen and keep the exam in fullscreen.</li>
<li>Do not switch tabs, windows or applications, and use a single monitor.</li>
<li>Do not copy, paste or use any unauthorised material, device or person.</li>
<li>Stay in a quiet room. Your camera, microphone and screen are recorded and reviewed.</li>
</ul>', 1);
        parent::addSetting('ProctorPro_face_match_threshold', 'string', 5, '0.5', 2);
        parent::addSetting('ProctorPro_noise_threshold_db', 'int', 4, '-35', 3);
        parent::addSetting('ProctorPro_ffmpeg_path', 'string', 255, '', 4);
        parent::addSetting('ProctorPro_default_detectors', 'string', 255, 'screen,camera,identity,face,noise,tab,fullscreen,monitors,clipboard', 5);
        parent::addSetting('ProctorPro_default_auto_submit_after', 'int', 4, '0', 6);
        parent::addSetting('ProctorPro_privacy_notice', 'tinymyce_textarea', 65535, \Plugin\ProctorPro\ProctorPro::DEFAULT_PRIVACY_NOTICE, 7);
        parent::addSetting('ProctorPro_retention_days', 'int', 5, '0', 8);
        parent::addSetting('ProctorPro_max_away_seconds', 'int', 4, '0', 9);
        parent::addSetting('ProctorPro_break_minutes', 'int', 4, '0', 10);
        parent::addSetting('ProctorPro_notify_email', 'int', 1, '0', 11);
        parent::addSetting('ProctorPro_notify_app', 'int', 1, '0', 12);
        parent::addSetting('ProctorPro_notify_min_violations', 'int', 4, '1', 13);

        $task = sql_query("SELECT 1 FROM core_scheduler_tasks WHERE task_name = '" . self::RETENTION_TASK . "'");
        if ($task && !sql_num_rows($task)) { // the table is missing on installs without the scheduler: $task is false
            sql_query("INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('" . self::RETENTION_TASK . "', 1, 15)");
        } elseif ($task) { // it also merges recordings now: move the old daily default to every 15 minutes, keep a custom interval
            sql_query("UPDATE core_scheduler_tasks SET interval_minutes = 15 WHERE task_name = '" . self::RETENTION_TASK . "' AND interval_minutes = 1440");
        }

        // Admin > E-Learning (core menu 2), next to the other assessment tools
        $exists = sql_query("SELECT 1 FROM %adm_menu_under WHERE mvc_path = 'alms/proctorpro/show'");
        if ($exists && !sql_num_rows($exists)) { // sql_num_rows() is false, not 0, when nothing matches
            $acl = \Tangerine365\lib\Tangerine365::getAclManager();
            self::addMenu(
                ['name' => '_PROCTORPRO', 'idParent' => '2', 'ofPlatform' => 'alms'],
                ['moduleName' => 'proctorpro', 'defaultName' => '_PROCTORPRO', 'associatedToken' => 'view', 'mvcPath' => 'alms/proctorpro/show', 'ofPlatform' => 'alms'],
                [$acl->getGroupST(ADMIN_GROUP_GODADMIN)]
            );
        }

        return self::activate();
    }

    public static function update()
    {
        return self::install();
    }

    public static function activate()
    {
        parent::addRequest('lms', 'proctorpro', 'ProctorproLmsController', 'ProctorproLms');
        parent::addRequest('alms', 'proctorpro', 'ProctorproAlmsController', 'ProctorproAlms');
        self::ensureSchema();
        // other administrators get access through their Administrator Profile
        parent::registerAdminPermissions('/lms/admin/proctorpro/', self::ADMIN_PERMISSIONS);

        return true;
    }

    /**
     * Brings an existing install up to date: install.sql only creates missing tables (IF NOT EXISTS),
     * and columns added to existing tables after 1.0.0 are added here.
     */
    private static function ensureSchema(): void
    {
        require_once _adm_ . '/models/PluginmanagerAdm.php';
        $driver = getDatabaseDriver();
        (new \PluginmanagerAdm())->importSqlFile(__DIR__ . '/db/' . $driver . '/install.sql');

        $add = $driver === 'mssql' ? 'ADD' : 'ADD COLUMN';
        if (!sql_column_exists('proctorpro_test', 'use_defaults')) {
            sql_query("ALTER TABLE proctorpro_test $add use_defaults TINYINT NOT NULL DEFAULT 0");
        }
        foreach (['notify_email', 'notify_app'] as $column) {
            if (!sql_column_exists('proctorpro_test', $column)) {
                sql_query("ALTER TABLE proctorpro_test $add $column TINYINT NOT NULL DEFAULT 0");
            }
        }
        if (!sql_column_exists('proctorpro_session', 'checks')) {
            sql_query("ALTER TABLE proctorpro_session $add checks " . ($driver === 'mssql' ? 'NVARCHAR(MAX)' : 'TEXT') . ' NULL');
        }
    }
}
