<?php

/*
 * ProctorPro hooks. Core fires these events and never names the plugin.
 *
 *   lms.defmodality.updating    test options form: proctoring section
 *   lms.defmodality.updated     test options saved: per-test configuration
 *   lms.test.intro.render       intro page: rules, consent, pre-flight checks
 *   lms.test.play.starting      test page: refused outside an active proctoring session
 *   lms.coursereport.test.cell  course report: review link for proctored attempts
 *   core.notifications.collect  notification bell: flagged attempts for course staff
 *   lms.lo_user.deleted         attempt reset: its proctoring data is deleted
 *   lms.test.deleted            test deleted: its sessions and settings are deleted
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/Features/lib/lib.proctorpro.php';

use Plugin\ProctorPro\ProctorPro;

Events::listen('lms.defmodality.updating', static function ($event): void {
    $html = $event->hasArgument('htmlData') ? $event->getArgument('htmlData') : '';
    $event->setArgument('htmlData', $html . ProctorPro::optionsHtml((int) $event->getArgument('idTest')));
});

Events::listen('lms.defmodality.updated', static function ($event): void {
    if (!empty($_POST['proctorpro_form'])) {
        ProctorPro::saveTestConfig(
            (int) $event->getArgument('idTest'),
            !empty($_POST['proctorpro_enabled']),
            ($_POST['proctorpro_mode'] ?? 'global') !== 'custom',
            (array) ($_POST['proctorpro_detectors'] ?? []),
            (int) ($_POST['proctorpro_auto_submit_after'] ?? 0),
            !empty($_POST['proctorpro_notify_email']),
            !empty($_POST['proctorpro_notify_app'])
        );
    }
});

Events::listen('lms.test.intro.render', static function ($event): void {
    $idTrack = (int) $event->getArgument('id_track');
    $config = ProctorPro::testConfig((int) $event->getArgument('id_test'));
    if ($config !== null && $idTrack > 0) {
        $event->setArgument('html', $event->getArgument('html') . ProctorPro::introHtml((int) $event->getArgument('id_test'), $idTrack, $config));
    }
});

Events::listen('lms.test.play.starting', static function ($event): void {
    if (!$event->getArgument('allow') || ProctorPro::testConfig((int) $event->getArgument('id_test')) === null) {
        return;
    }
    $token = strtolower((string) \Tangerine365\lib\Get::req('pp_token', DOTY_ALPHANUM, ''));
    if (ProctorPro::activeSessionForTrack((int) $event->getArgument('id_track'), (int) $event->getArgument('id_user'), $token) === null) {
        error_log('ProctorPro: test page refused (test ' . (int) $event->getArgument('id_test') . '): '
            . ProctorPro::gateRefusalReason((int) $event->getArgument('id_track'), (int) $event->getArgument('id_user'), $token));
        $event->setArgument('allow', false);
        $event->setArgument('message', 'This test is proctored. Start it from the test introduction page so the proctoring checks can run.');

        return;
    }
    $event->setArgument('html', $event->getArgument('html')
        . '<link rel="stylesheet" href="' . ProctorPro::assetUrl('proctorpro.css') . '">'
        . '<script src="' . ProctorPro::assetUrl('bridge.js') . '"></script>');
});

Events::listen('lms.coursereport.test.cell', static function ($event): void {
    $idTest = (int) $event->getArgument('id_test');
    $idTrack = (int) $event->getArgument('id_track');
    if ($idTrack > 0 && !empty(ProctorPro::trackIdsWithSessions($idTest)[$idTrack]) && ProctorPro::canReview($idTest)) {
        $event->setArgument('html', $event->getArgument('html')
            . ' <a class="gb-camera" href="index.php?r=lms/proctorpro/review&amp;id_track=' . $idTrack . '" target="_blank" rel="noopener"'
            . ' title="ProctorPro: recordings and violations of this attempt" aria-label="ProctorPro review of this attempt"><i data-lucide="scan-face" aria-hidden="true"></i></a>');
    }
});

Events::listen('core.notifications.collect', static function ($event): void {
    $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
    if ($user->isAnonymous()) {
        return;
    }
    $items = ProctorPro::unreadNotifications((int) $user->getIdSt());
    if (!$items) {
        return;
    }
    $html = '<li class="px-3 py-2 bg-light text-muted" style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;">Flagged proctored attempts</li>';
    foreach ($items as $n) {
        $url = \Tangerine365\lib\Get::abs_path('lms') . 'index.php?r=lms/proctorpro/review&id_track=' . (int) $n['id_track'] . '&id_session=' . (int) $n['session_id'];
        $html .= '<li><a href="' . htmlspecialchars($url, ENT_QUOTES) . '"><i data-lucide="shield-alert" class="text-danger" aria-hidden="true"></i> '
            . htmlspecialchars($n['title'], ENT_QUOTES) . '</a></li>';
    }
    $event->setArgument('html', $event->getArgument('html') . $html);
    $event->setArgument('count', (int) $event->getArgument('count') + count($items));
});

// a reset attempt or a deleted test takes its recordings, photos, flags and decisions with it
Events::listen('lms.lo_user.deleted', function ($event) {
    if ($event->hasArgument('object_type') && $event->getArgument('object_type') === 'test' && $event->hasArgument('id_track')) { // other trackers fire it without these
        ProctorPro::deleteForTracks([(int) $event->getArgument('id_track')]);
    }
});
Events::listen('lms.test.deleted', function ($event) {
    ProctorPro::deleteForTracks((array) $event->getArgument('id_tracks'));
    sql_query('DELETE FROM proctorpro_test WHERE id_test = ' . (int) $event->getArgument('id_test'));
});

