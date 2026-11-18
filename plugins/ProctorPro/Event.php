<?php

/*
 * ProctorPro hooks. Core fires these events and never names the plugin.
 *
 *   lms.defmodality.updating    test options form: proctoring section
 *   lms.defmodality.updated     test options saved: per-test configuration
 *   lms.test.intro.render       intro page: rules, consent, pre-flight checks
 *   lms.test.play.starting      test page: refused outside an active proctoring session
 *   lms.coursereport.test.cell  course report: review link for proctored attempts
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
            (int) ($_POST['proctorpro_auto_submit_after'] ?? 0)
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
