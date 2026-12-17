<?php

/*
 * Attestation hooks. Core fires these events and never names the plugin.
 *
 *   lms.page.starting              course pages: required declarations first, reminder banner, Teacher Area item;
 *                                  learning objects: the ones that come before or were left open by an earlier one;
 *                                  landing pages: attestations still open in courses the learner finished
 *   lms.course_user.updating       course completion: held while a mandatory attestation is open
 *   lms.course_user.deleted        unenrolled: a held completion is forgotten
 *   lms.certificate_user.checking  certificate: held while a mandatory attestation is open
 *   lms.course.duplicated          the copy gets the attestations of the original
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/Features/lib/lib.attestation.php';

use Plugin\Attestation\Attestation;

Events::listen('lms.page.starting', static function ($event): void {
    $idUser = (int) $event['id_user'];
    $sessionCourse = (int) $event['id_course'];
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    if ($idUser <= 0) {
        return;
    }

    $h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && in_array(trim((string) $event['route'], '/'), ['lms/mycourses/show', 'lms/mycourses/home', 'lms/dashboard/show', 'lms/home/show'], true)) {
        $items = '';
        foreach (Attestation::toPrompt($idUser) as $a) {
            $items .= '<li><strong>' . $h($a['title']) . '</strong> for ' . $h($a['course_name']) . '. <a class="alert-link" href="index.php?r=lms/attestation/show&amp;id_course='
                . (int) $a['id_course'] . '&amp;id=' . (int) $a['id'] . '">Read and respond</a></li>';
        }
        if ($items !== '') {
            $GLOBALS['page']->add('<div class="alert alert-warning" role="status">Your attestation is needed for courses you have finished:<ul style="margin:0.5rem 0 0">' . $items . '</ul></div>', 'content');
        }

        return;
    }

    $due = null;
    $answered = false;
    $firstTime = static function (array $a) use ($session): bool {
        $shown = (array) $session->get('attestation_shown', []);
        $key = $a['id'] . ':' . $a['version'];
        if (in_array($key, $shown, true)) {
            return false;
        }
        $session->set('attestation_shown', array_merge($shown, [$key]));
        $session->save();

        return true;
    };
    // the course the user is in and the ones the requested objects belong to: neither can be used to get round the other
    $objects = Attestation::requestedObjects((string) $event['modname']);
    foreach (array_unique(array_filter(array_merge([$sessionCourse], array_values($objects)))) as $idCourse) {
        if (!Attestation::isCoursePage($idCourse, (string) $event['route'], (string) $event['modname'])) {
            continue;
        }
        if ($idCourse === $sessionCourse && (int) $session->get('levelCourse') >= 6) {
            Attestation::ensureCourseMenu($idCourse);
        }
        $mine = Attestation::forLearner($idCourse, $idUser);
        $next = Attestation::nextDue($mine);
        if ($next !== null && Attestation::blocksProgress($next)) {
            $idItem = (int) ($_GET['id_item'] ?? 0);
            Util::jump_to('index.php?r=lms/attestation/show&id_course=' . $idCourse . ($idItem > 0 ? '&id_item=' . $idItem : '')); // ends the request
        }
        foreach (array_keys($objects, $idCourse, true) as $idItem) {
            $before = Attestation::beforeObject($mine, $idItem);
            if ($before === null && $event['op'] === 'custom_playitem' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
                // not blocking: shown once per visit, on the way in and never inside the player
                $before = Attestation::beforeObject($mine, $idItem, true);
                $before = $before !== null && $firstTime($before) ? $before : null;
            }
            if ($before !== null) {
                Util::jump_to('index.php?r=lms/attestation/show&id_course=' . $idCourse . '&id=' . (int) $before['id'] . '&id_item=' . $idItem);
            }
        }
        if ($idCourse === $sessionCourse) {
            if ($event['route'] === 'lms/lo/show') {
                Attestation::release($idCourse, $idUser); // what held the completion may be gone, e.g. its learning object was removed
            }
            $due = $next;
            $answered = $mine !== [];
        }
    }

    // not blocking: shown once per visit when the learner opens a page of the course, then a reminder on its pages.
    // Never inside a player (those are modname requests), where a redirect or a banner would break the content.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || $event['route'] === '' || isset($_GET['no_redirect'])) {
        return;
    }
    $url = 'index.php?r=lms/attestation/show&id_course=' . $sessionCourse;
    if ($due === null) {
        if ($answered && $event['route'] === 'lms/lo/show') { // the way back to what they answered, and to answer again
            $GLOBALS['page']->add('<p><a href="' . htmlspecialchars($url, ENT_QUOTES) . '">My attestations in this course</a></p>', 'content');
        }

        return;
    }
    if ($firstTime($due)) {
        Util::jump_to($url);
    }
    $GLOBALS['page']->add('<div class="alert alert-warning" role="status">Your attestation is needed for this course: <strong>'
        . htmlspecialchars((string) $due['title'], ENT_QUOTES, 'UTF-8') . '</strong>. <a class="alert-link" href="' . htmlspecialchars($url, ENT_QUOTES) . '">Read and respond</a></div>', 'content');
});

Events::listen('lms.course_user.updating', static function ($event): void {
    $data = $event['new_data'];
    if (!isset($data['status']) || (int) $data['status'] !== _CUS_END) {
        return;
    }
    $idCourse = (int) $event['id_course'];
    if (is_array($event['id_user'])) {
        $event->setArgument('id_user', array_values(array_filter($event['id_user'],
            static fn ($idUser) => !Attestation::holdCompletion($idCourse, (int) $idUser))));

        return;
    }
    if (Attestation::holdCompletion($idCourse, (int) $event['id_user'])) {
        $data['status'] = Attestation::enrolment($idCourse, (int) $event['id_user'])['status'];
        $event->setArgument('new_data', $data);
    }
});

Events::listen('lms.course_user.deleted', static function ($event): void {
    Attestation::forgetHold((int) $event['id_course'], (int) $event['id_user']);
});

Events::listen('lms.certificate_user.checking', static function ($event): void {
    if ($event['available'] && Attestation::blocksCertificate((int) $event['id_course'], (int) $event['id_user'])) {
        $event->setArgument('available', false);
    }
});

Events::listen('lms.course.duplicated', static function ($event): void {
    Attestation::copyCourse((int) $event['id_source'], (int) $event['id_course'], (array) $event['objects'], (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
});
