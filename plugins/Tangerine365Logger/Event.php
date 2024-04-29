<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

use \FormaLms\plugins\Tangerine365Logger\Features\Events\LoggerEvent;

// Events::listen('core.tiga.incompleteprofile',function($event){
//     loggerEvent = new LoggerEvent();
//     loggerEvent->run('incompleteProfile');
// });

// Events::listen('core.tiga.user_login',function($event){
//     loggerEvent = new LoggerEvent();
//     $eventData = [
//         'action' => 'login',
//         'lastEnter' => $event['lastEnter'],
//         'userIdst' => $event['userIdst']
//     ];
//     loggerEvent->run('gamificationHandler',[$eventData]);
// });

// Events::listen('core.tiga.course_completion',function($event){
//     loggerEvent = new LoggerEvent();
//     $eventData = [
//         'action' => 'course',
//         'courseId' => $event['courseId'],
//         'userIdst' => $event['userIdst']
//     ];
//     loggerEvent->run('gamificationHandler',[$eventData]);
// });

// Events::listen('core.tiga.certificate_issued',function($event){
//     loggerEvent = new LoggerEvent();
//     $eventData = [
//         'action' => 'certificate',
//         'certificateId' => $event['certificateId'],
//         'userIdst' => $event['userIdst']
//     ];
//     loggerEvent->run('gamificationHandler',[$eventData]);
// });

// Events::listen('core.tiga.test_completion',function($event){
//     loggerEvent = new LoggerEvent();
//     $eventData = [
//         'action' => 'test',
//         'testId' => $event['testId'],
//         'userIdst' => $event['userIdst']
//     ];
//     loggerEvent->run('gamificationHandler',[$eventData]);
// });

// Events::listen('core.tiga.discussion_initiated',function($event){
//     loggerEvent = new LoggerEvent();
//     $eventData = [
//         'action' => 'discussion',
//         'discussionId' => $event['discussionId'],
//         'userIdst' => $event['userIdst']
//     ];
//     loggerEvent->run('gamificationHandler',[$eventData]);
// });

// Events::listen('core.tiga.competence_attained',function($event){
//     loggerEvent = new LoggerEvent();
//     $eventData = [
//         'action' => 'competence',
//         'competenceId' => $event['competenceId'],
//         'userIdst' => $event['userIdst']
//     ];
//     loggerEvent->run('gamificationHandler',[$eventData]);
// });