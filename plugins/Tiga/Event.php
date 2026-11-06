<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

 use \Tangerine365\plugins\Tiga\Features\Events\TigaEvent;

Events::listen('core.tiga.incompleteprofile',function($event){
    $tigaEvent = new TigaEvent();
    $tigaEvent->run('incompleteProfile');
});

Events::listen('core.tiga.user_login',function($event){
    $tigaEvent = new TigaEvent();
    $eventData = [
        'action' => 'login',
        'lastEnter' => $event['lastEnter'],
        'userIdst' => $event['userIdst']
    ];
    $tigaEvent->run('gamificationHandler',[$eventData]);
});

Events::listen('core.tiga.course_completion',function($event){
    $tigaEvent = new TigaEvent();
    $eventData = [
        'action' => 'course',
        'courseId' => $event['courseId'],
        'userIdst' => $event['userIdst']
    ];
    $tigaEvent->run('gamificationHandler',[$eventData]);
});

Events::listen('core.tiga.certificate_issued',function($event){
    $tigaEvent = new TigaEvent();
    $eventData = [
        'action' => 'certificate',
        'certificateId' => $event['certificateId'],
        'userIdst' => $event['userIdst']
    ];
    $tigaEvent->run('gamificationHandler',[$eventData]);
});

Events::listen('core.tiga.test_completion',function($event){
    $tigaEvent = new TigaEvent();
    $eventData = [
        'action' => 'test',
        'testId' => $event['testId'],
        'userIdst' => $event['userIdst']
    ];
    $tigaEvent->run('gamificationHandler',[$eventData]);
});

Events::listen('core.tiga.discussion_initiated',function($event){
    $tigaEvent = new TigaEvent();
    $eventData = [
        'action' => 'discussion',
        'discussionId' => $event['discussionId'],
        'userIdst' => $event['userIdst']
    ];
    $tigaEvent->run('gamificationHandler',[$eventData]);
});

Events::listen('core.tiga.competence_attained',function($event){
    $tigaEvent = new TigaEvent();
    $eventData = [
        'action' => 'competence',
        'competenceId' => $event['competenceId'],
        'userIdst' => $event['userIdst']
    ];
    $tigaEvent->run('gamificationHandler',[$eventData]);
});

Events::listen('core.tiga.loadTiga',function($event){
    $tigaEvent = new TigaEvent();
    $tigaEvent->run('tigaHandler');
});

Events::listen('core.tiga.badgeNotify',function($event){
    $tigaEvent = new TigaEvent();
    $eventData = [
        'badgeId' => $event['badgeId'],
        'userIdst' => $event['userIdst']
    ];
    $tigaEvent->run('badgeNotifier',[$eventData]);
});

Events::listen('core.tenant.created', function($event) {
    $tigaEvent = new TigaEvent(false);

    $tenantId = (int) $event['tenantId'];

    $tigaEvent->run('createDefaultTigaBadgesForTenant', [$tenantId]);
});

