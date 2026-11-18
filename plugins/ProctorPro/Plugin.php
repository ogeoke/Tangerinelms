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

class Plugin extends \Tangerine365Plugin
{
    /** Administrator Profile permissions /lms/admin/proctorpro/<token>; super admins always pass. */
    public const ADMIN_PERMISSIONS = ['view', 'mod'];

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

    /** Columns added after 1.0.0 (install.sql already has them for new installs). */
    private static function ensureSchema(): void
    {
        if (!sql_column_exists('proctorpro_test', 'use_defaults')) {
            $add = getDatabaseDriver() === 'mssql' ? 'ADD' : 'ADD COLUMN';
            sql_query("ALTER TABLE proctorpro_test $add use_defaults TINYINT NOT NULL DEFAULT 0");
        }
    }
}
