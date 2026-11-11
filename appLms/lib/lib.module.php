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
 * @category 	function for class istance
 *
 * @author 		Fabio Pirovano <fabio@docebo.com>
 *
 * @version 	$Id: lib.module.php 573 2006-08-23 09:38:54Z fabio $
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
function createLO($objectType, $id_resource = false, $environment = false)
{
    if (!isValidLoType($objectType)) {
        return false;
    }
    $query = "SELECT className, fileName FROM %lms_lo_types WHERE objectType='" . $objectType . "'";
    $rs = sql_query($query);
    [$class_name, $fileName] = sql_fetch_row($rs);
    if (!isValidLoFile($fileName)) {
        return false;
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.object.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/' . $fileName);

    $lo = new $class_name($id_resource, $environment);

    return $lo;
}

/** Learning object types are plain identifiers (test, scormorg, ...); anything else never reaches SQL. */
function isValidLoType($objectType): bool
{
    return is_string($objectType) && preg_match('/^[A-Za-z0-9_]+$/D', $objectType) === 1;
}

/** Only a file directly inside appLms/class.module may be loaded, whatever lo_types holds. */
function isValidLoFile($fileName): bool
{
    return is_string($fileName) && preg_match('/^[A-Za-z0-9_.]+\.php$/D', $fileName) === 1
        && is_file(_lms_ . '/class.module/' . $fileName);
}

function createLOTrack($idTrack, $objectType, $idResource, $idParams, $back_url)
{
    if (!isValidLoType($objectType)) {
        return false;
    }
    $query = "SELECT classNameTrack, fileNameTrack FROM %lms_lo_types WHERE objectType='" . $objectType . "'";
    $rs = sql_query($query);
    [$className, $fileName] = sql_fetch_row($rs);
    if (!isValidLoFile($fileName)) {
        return false;
    }
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.object.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/' . $fileName);
    $lo = new $className($idTrack, $idResource, $idParams, $back_url);

    return $lo;
}

function createLOTrackShort($idReference, $idUser, $back_url)
{
    $query = 'SELECT o.idParam, o.objectType, o.idResource,'
        . ' ct.idTrack, lt.classNameTrack, lt.fileNameTrack'
        . ' FROM %lms_organization AS o'
        . ' JOIN %lms_commontrack AS ct ON o.idOrg = ct.idReference'
        . ' JOIN %lms_lo_types AS lt ON o.objectType = lt.objectType'
        . " WHERE o.idOrg = '" . (int) $idReference . "'"
        . "   AND ct.idUser = '" . (int) $idUser . "'";

    $rs = sql_query($query);
    [$idParams, $objectType, $idResource, $idTrack, $className, $fileName] = sql_fetch_row($rs);
    if (trim($fileName) == '') {
        return false;
    }
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.object.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/' . $fileName);
    $lo = new $className($idTrack, $idResource, $idParams, $back_url);

    return $lo;
}
