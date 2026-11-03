<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * @author 		Fabio Pirovano <fabio@docebo.com>
 *
 * @version 	$Id: lib.istance.php 831 2006-11-27 21:58:49Z fabio $
 */

/**
 * create a istance of a specified class of a module
 * automaticaly include the file that contains the class of the module.
 *
 * @param string $module_name the name og the module to istance
 * @param string $class_name  the name of the class relative to the module, if not passed is
 *                            extracted from the $module_name
 *
 * @return mixed the class istance
 */
function createModule($module_name, $class_name = null, $file_name=null, $platform=null)
{
    $module_name = preg_replace('/[^a-zA-Z0-9\-\_]+/', '', $module_name);
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    if (!$session->has('current_action_platform')) {
        $session->set('current_action_platform', 'framework');
        $session->save();
    }

    switch ($session->get('current_action_platform')) {
        case 'framework':
            $where = _adm_;
            $def_class_name = 'Module';
         break;
        case 'lms':
            $where = _lms_ . '/admin';
            $def_class_name = 'Module';
         break;
        case 'scs':
            $where = _scs_ . '/admin';
            $def_class_name = 'Module';
         break;
    }

    if ($module_name == 'item' || $module_name == 'scorm') {
        $def_class_name = 'Module';
        $where = _lms_;
        require_once \Tangerine365\lib\Tangerine365::inc($where . '/class.module/class.definition.php');
    }

    if (file_exists($where . '/class.module/class.' . $module_name . '.php')) {
        require_once \Tangerine365\lib\Tangerine365::inc($where . '/class.module/class.' . $module_name . '.php');
        if ($class_name === null) {
            $class_name = $def_class_name . '_' . ucfirst($module_name);
        }
    } elseif (file_exists(_adm_ . '/class.module/class.' . $module_name . '.php')) {
        require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/class.module/class.' . $module_name . '.php');
        if ($class_name === null) {
            $class_name = $def_class_name . '_' . ucfirst($module_name);
        }
    } elseif (file_exists(_lms_ . '/admin/class.module/class.' . $module_name . '.php')) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/admin/class.module/class.' . $module_name . '.php');
        if ($class_name === null) {
            $class_name = $def_class_name . '_' . ucfirst($module_name);
        }
    }
    else {
        require_once \Tangerine365\lib\Tangerine365::inc($where . '/class.module/class.definition.php');
        $class_name = $def_class_name;
    }

    if (checkIfPlugin($module_name) == 'plugin') {
        if($platform=="lms"){
            include_once _lms_ . '/class.module/class.definition.php';
        }
        $pluginClassPath = Tangerine365\lib\Get::rel_path('plugins') . '/' . ucfirst($module_name) . '/class/class.' . strtolower($module_name) . '.php';
        if (file_exists($pluginClassPath) && !class_exists('Module_' . ucfirst($module_name))) {
            include_once $pluginClassPath;
        }
        $class_name = 'Module_' . ucfirst($module_name);
    }

    if (class_exists($class_name)) {
        $module_cfg = new $class_name();

        return $module_cfg;
    }

    return null;
}

function createLmsModule($module_name, $class_name=null, $file_name=null)
{
    $module_name = preg_replace('/[^a-zA-Z0-9\-\_]+/', '', $module_name);
    include_once _lms_ . '/class.module/class.definition.php';

    $dirPath = _lms_ . '/class.module/';
    $file_name = !empty($file_name) ? $file_name : 'class.' . strtolower($module_name) . '.php';
    $class_name = !empty($class_name) ? $class_name : 'Module_' . ucfirst($module_name);

    if (file_exists($dirPath . $file_name)) {
        include_once $dirPath . $file_name;
    } else {
        $class_name = 'LmsModule';
    }

    if (checkIfPlugin($module_name) == 'plugin') {
        include_once Tangerine365\lib\Get::rel_path('plugins') . '/' . ucfirst($module_name) . '/class/class.' . strtolower($module_name) . '.php';
        $class_name = 'Module_' . ucfirst($module_name);
    }

    if (class_exists($class_name)) {
        $module_cfg = new $class_name();

    return $module_cfg;
    }

    return null;
}

function checkIfPlugin($module_name)
{
    list($module_info) = sql_fetch_row(sql_query('SELECT module_info'
                                                        . ' FROM learning_module'
                                                        . " WHERE module_name = '" . $module_name . "'"));

    return $module_info;
}


