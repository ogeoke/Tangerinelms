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

function checkPerm($mode, $return_value = false, $use_mod_name = false, $is_public = false)
{
    if ($use_mod_name != false) {
        $mod_name = $use_mod_name;
    } else {
        $mod_name = $GLOBALS['modname'];
    }

    // hides the module from the course menu and blocks index.php?modname=... on 1Gov
    if (is1GovDisabledModule($mod_name)) {
        if ($return_value) {
            return false;
        }
        exit("You can't access");
    }

    switch ($mode) {
        case 'OP' :
        case 'view' :
            $suff = 'view';
            break;
        case 'NEW' :
        case 'add' :
            $suff = 'add';
            break;
        case 'MOD' :
        case 'mod' :
            $suff = 'mod';
            break;
        case 'REM' :
        case 'del' :
            $suff = 'del';
            break;
        default:
            $suff = $mode;
    }

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = \Tangerine365\lib\Get::req('course_id', DOTY_ALPHANUM, null);

    $mobileCourseId = null;
    if (isMobileAppRequest()) {
        $mobileCourseId = \Tangerine365\lib\Get::req('course_id', DOTY_ALPHANUM, null);

        if (!empty($mobileCourseId)) {
            $session->set('mobileCourseId', $mobileCourseId);
            $session->save();
        }
    }

    if (empty($idCourse) && $session->has('idCourse') && !empty($session->get('idCourse'))) {
        $idCourse = $session->get('idCourse');
    }

    if (empty($mobileCourseId) && $session->has('mobileCourseId') && !empty($session->get('mobileCourseId'))) {
        $mobileCourseId = $session->get('mobileCourseId');
    }

    $finalCourseId = !empty($mobileCourseId) ? $mobileCourseId : $idCourse;

    $role = '/' . Tangerine365\lib\Get::cur_plat() . '/'
        . ($finalCourseId && $is_public == false ? 'course/private/' . $finalCourseId . '/' : 'course/public/')
        . $mod_name . '/' . $suff;

    if (!$return_value && $finalCourseId) {
        require_once _lms_ . '/lib/lib.track_user.php';
        TrackUser::setActionTrack(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $finalCourseId, $mod_name, $suff);
    }

    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->matchUserRole($role)) {
        return true;
    } elseif ($return_value) {
        return false;
    } else {
        exit("You can't access" . $role);
    }
}

function checkPermForCourse($mode, $id_course, $return_value = false, $use_mod_name = false)
{
    if ($use_mod_name != false) {
        $mod_name = $use_mod_name;
    } else {
        $mod_name = $GLOBALS['modname'];
    }

    switch ($mode) {
        case 'OP' :
        case 'view' : $suff = 'view'; break;
        case 'NEW' :
        case 'add' : $suff = 'add'; break;
        case 'MOD' :
        case 'mod' : $suff = 'mod'; break;
        case 'REM' :
        case 'del' : $suff = 'del'; break;
        default:  $suff = $mode;
    }

    $role = '/' . Tangerine365\lib\Get::cur_plat() . '/course/private/' . $id_course . '/' . $mod_name . '/' . $suff;

    if (!$return_value && isset($id_course)) {
        TrackUser::setActionTrack(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $id_course, $mod_name, $suff);
    }

    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->matchUserRole($role)) {
        return true;
    } else {
        if ($return_value) {
            return false;
        } else {
            exit("You can't access");
        }
    }
}

function checkRole($roleid, $return_value = true)
{
    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->matchUserRole($roleid)) {
        return true;
    }
    if ($return_value) {
        return false;
    } else {
        exit("You can't access");
    }
}
