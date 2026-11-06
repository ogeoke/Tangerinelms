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
 * @author        Fabio Pirovano <fabio@docebo.com>
 *
 * @version    $Id: lib.istance.php 573 2006-08-23 09:38:54Z fabio $
 */

/**
 * create a istance of a specified class of a module
 * automaticaly include the file that contains the class of the module.
 *
 * @param string $module_name the name og the module to istance
 * @param string $class_name the name of the class relative to the module, if not passed is
 *                            extracted from the $module_name
 *
 * @return mixed the class istance
 */
function createModule($module_name, $class_name = null, $fileName=null)
{
    $module_name = preg_replace('/[^a-zA-Z0-9\-\_]+/', '', $module_name);
    include_once \Tangerine365\lib\Tangerine365::include(dirname(__DIR__, 1) . '/class.module/', 'class.definition.php');
    $dirPath = dirname(__DIR__, 1) . '/class.module/';
    $fileName = !empty($fileName) ? $fileName : 'class.' . strtolower($module_name) . '.php';

    $class_name = !empty($class_name) ? $class_name : 'Module_' . ucfirst($module_name);

    if (file_exists($dirPath . $fileName)) {
        include_once \Tangerine365\lib\Tangerine365::include($dirPath, $fileName);
    } else {
        $class_name = 'LmsModule';
    }

    if (checkIfPlugin($module_name) == 'plugin') {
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

function checkIfPlugin($module_name)
{
    [$module_info] = sql_fetch_row(sql_query('SELECT module_info'
        . ' FROM learning_module'
        . " WHERE module_name = '" . $module_name . "'"));

    return $module_info;
}
