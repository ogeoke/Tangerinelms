<?php

/*
 * Videoconference
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * @category
 *
 * @author Zercom System
 *
 * @version $Id:$
 *
 */
class Module_Tangerinelive extends LmsModule
{
    public function loadBody()
    {
        // The plugin is registered as "Tangerinelive" (core_plugin.name) and its category file is Videoconference.php:
        // the lowercase names never matched (is_plugin_active() compares names exactly, and the include path is
        // case-sensitive on Linux), so get_plugin() returned false and the course page stayed empty.
        $pg = new \PluginManager('Videoconference');
        $jitsiPlugin = $pg->get_plugin('Tangerinelive');
        if($jitsiPlugin !== false){
            $jitsiPlugin->dispatchOperation($GLOBALS['op']);
        }
    }

    public static function getAllToken($op = '')
    {
        return [
            'view' => ['code' => 'view',
                                'name' => '_VIEW',
                                'image' => 'standard/view.png', ],
            'mod' => ['code' => 'mod',
                                'name' => '_SCHEDULE',
                                'image' => 'standard/edit.png', ],
        ];
    }

    public function getPermissionsForMenu($op)
    {
        return [
            1 => $this->selectPerm($op, 'view'),
            2 => $this->selectPerm($op, 'view'),
            3 => $this->selectPerm($op, 'view'),
            4 => $this->selectPerm($op, 'view'),
            5 => $this->selectPerm($op, 'view,mod'),
            6 => $this->selectPerm($op, 'view,mod'),
            7 => $this->selectPerm($op, 'view,mod'),
        ];
    }

}
