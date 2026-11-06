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

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    exit("You can't access");
}

function drawCalendar()
{
    checkPerm('view');

    $size = importVar('size', false, 'max');

    $width = '90%';
    if ($size == 'min') {
        $width = '200px';
    }

    addCss('calendar_' . $size);

    YuiLib::load('base,dragdrop');
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/calendar/calendar.js?v=' . filemtime(__DIR__ . '/calendar.js'), true, true);
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/calendar/calendar_helper.js?v=' . filemtime(__DIR__ . '/calendar_helper.js'), true, true);
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/calendar/calendar_event_dialog.js?v=' . filemtime(__DIR__ . '/calendar_event_dialog.js'), true, true);

    //permissions = permissions granted to the logged user according to his/her level and role
    //	2 => can create/delete/modify all events
    //	1 => can create/delete/modify only own events
    //	0 => can view only

    $permissions = 0;
    if (checkPerm('mod', true)) {
        $permissions = 2;
    } elseif (checkPerm('personal', true)) {
        $permissions = 1;
    }

    //mode="edit" => events can be added and edited according to given permissions
    //mode="view" => events can only be viewed regardless the permissions

    $GLOBALS['page']->add('<script type="text/javascript">'
        . '	setup_cal(	null, '
        . '\'lms\', '
        . '\'lms\', '
        . '\'edit\', '
        . '\'' . $permissions . '\', '
        . '\'' . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . '\' '
        . ');'
         . '</script>', 'page_head');

    $GLOBALS['page']->add("\n"
        . '<div id="displayCalendar" class="course-calendar-container" style="clear: both; width: 100%;"></div>'
        . '<div class="nofloat"></div>', 'content');
}
