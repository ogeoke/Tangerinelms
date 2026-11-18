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
    public static function install()
    {
        // edited on Configuration > Plugin Manager > ProctorPro > Settings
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

        return self::activate();
    }

    public static function activate()
    {
        return parent::addRequest('lms', 'proctorpro', 'ProctorproLmsController', 'ProctorproLms');
    }
}
