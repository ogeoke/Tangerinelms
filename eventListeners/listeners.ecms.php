<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

// Learner progress for Gov ECMS. EcmsTask does nothing until ECMS_API_URL is set, and a failure there never stops the LMS action.

Events::listen('lms.course_user.updated', function ($event) {
    if (!isset($event['new_data']['status']) || (int) $event['new_data']['status'] !== _CUS_END) {
        return;
    }
    require_once _lms_ . '/lib/lib.ecms_task.php';
    $res = sql_query('SELECT score_given FROM %lms_courseuser WHERE idUser = ' . (int) $event['id_user'] . ' AND idCourse = ' . (int) $event['id_course']);
    $row = $res ? sql_fetch_row($res) : false;
    EcmsTask::progress((int) $event['id_user'], (int) $event['id_course'], 'completed', $row && $row[0] !== null ? (int) $row[0] : null);
}, Events::PRIORITY_CORE);

Events::listen('lms.course_user.deleted', function ($event) {
    require_once _lms_ . '/lib/lib.ecms_task.php';
    EcmsTask::progress((int) $event['id_user'], (int) $event['id_course'], 'withdrawn');
}, Events::PRIORITY_CORE);

Events::listen('lms.test.play.test.dispatch', function ($event) {
    if (!in_array($event['action'] ?? '', ['action_play', 'action_restart', 'action_delete_and_begin'], true)) {
        return;
    }
    require_once _lms_ . '/lib/lib.ecms_task.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    EcmsTask::assessmentStarted((int) $event['idst'], (int) $session->get('idCourse'), (int) $event['id_test']);
}, Events::PRIORITY_CORE);
