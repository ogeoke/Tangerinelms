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
    $summary = $idTrack > 0 ? (ProctorPro::trackSummaries($idTest)[$idTrack] ?? null) : null;
    if ($summary === null || !ProctorPro::canReview($idTest)) {
        return;
    }
    // a labelled chip, so staff see who needs attention before opening a review: risk level, flags, review status
    $level = $summary['flags'] > 0 || $summary['auto_submitted'] ? ProctorPro::riskLevel($summary['max_risk']) : 'clean';
    $label = ['high' => 'High risk', 'medium' => 'Medium risk', 'low' => 'Low risk', 'clean' => 'No flags'][$level];
    $flags = $summary['flags'] > 0 ? ' · ' . $summary['flags'] . ($summary['flags'] === 1 ? ' flag' : ' flags') : '';
    $status = $summary['to_review'] > 0 ? 'To review' : ($level === 'clean' ? '' : 'Reviewed');
    $title = 'ProctorPro: ' . $label . $flags . ($status ? ', ' . strtolower($status) : '') . ' (' . $summary['sessions'] . ($summary['sessions'] === 1 ? ' session' : ' sessions')
        . ($summary['auto_submitted'] ? ', auto-submitted' : '') . '). Open the review.';
    static $styled = false; // once per grade book response
    $css = $styled ? '' : '<style>'
        . '.pp-flag{display:inline-flex;align-items:center;gap:.3rem;margin-left:.35rem;padding:.15rem .5rem;border:1px solid transparent;border-radius:999px;font-size:.75rem;font-weight:600;line-height:1.4;white-space:nowrap;text-decoration:none!important;vertical-align:middle}'
        . '.pp-flag svg{width:.875rem;height:.875rem}'
        . '.pp-flag--high{background:#fef2f2;border-color:#fecaca;color:#b91c1c!important}'
        . '.pp-flag--medium{background:#fffbeb;border-color:#fde68a;color:#b45309!important}'
        . '.pp-flag--low,.pp-flag--clean{background:#f0fdf4;border-color:#bbf7d0;color:#15803d!important}'
        . '.pp-flag:hover{filter:brightness(.96)}.pp-flag:focus-visible{outline:2px solid currentColor;outline-offset:2px}'
        . '.pp-flag__status{padding-left:.3rem;border-left:1px solid currentColor;font-weight:500;opacity:.85}'
        . '</style>';
    $styled = true;
    $event->setArgument('html', $event->getArgument('html') . $css
        . ' <a class="pp-flag pp-flag--' . $level . '" href="index.php?r=lms/proctorpro/review&amp;id_track=' . $idTrack . '&amp;from=gradebook"'
        . ' title="' . htmlspecialchars($title, ENT_QUOTES) . '" aria-label="' . htmlspecialchars($title, ENT_QUOTES) . '">'
        . '<i data-lucide="' . ($level === 'clean' ? 'shield-check' : 'shield-alert') . '" aria-hidden="true"></i>' . $label . htmlspecialchars($flags)
        . ($status ? '<span class="pp-flag__status">' . $status . '</span>' : '') . '</a>');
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
    // the session's own learner gets their review results; staff get flags and appeals to review
    $groups = ['staff' => '', 'learner' => ''];
    foreach ($items as $n) {
        $mine = (int) $n['learner_id'] === (int) $user->getIdSt();
        $url = $mine
            ? ProctorPro::learnerUrl((int) $n['id_track'])
            : \Tangerine365\lib\Get::abs_path('lms') . 'index.php?r=lms/proctorpro/review&id_track=' . (int) $n['id_track'] . '&id_session=' . (int) $n['session_id'];
        $groups[$mine ? 'learner' : 'staff'] .= '<li><a href="' . htmlspecialchars($url, ENT_QUOTES) . '"><i data-lucide="' . ($mine ? 'shield-check' : 'shield-alert') . '" class="' . ($mine ? 'text-primary' : 'text-danger') . '" aria-hidden="true"></i> '
            . htmlspecialchars($n['title'], ENT_QUOTES) . '</a></li>';
    }
    $heading = static fn ($text) => '<li class="px-3 py-2 bg-light text-muted" style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;">' . $text . '</li>';
    $html = ($groups['learner'] ? $heading('Your proctoring reviews') . $groups['learner'] : '')
        . ($groups['staff'] ? $heading('Proctored attempts to review') . $groups['staff'] : '');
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

