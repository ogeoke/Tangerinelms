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

Events::listen('lms.course_user.updated', function ($event) {
    if ($event['new_data']['status'] == _CUS_END) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.aggregated_certificate.php');
        $ca = new AggregatedCertificate();
        $ca->releaseNewAggrCertCourses($event);
    }
}, Events::PRIORITY_CORE);

Events::listen('lms.coursepath_user.completed', function ($event) {
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.aggregated_certificate.php');
    $ca = new AggregatedCertificate();
    $ca->releaseNewAggrCertPaths($event);
}, Events::PRIORITY_CORE);
