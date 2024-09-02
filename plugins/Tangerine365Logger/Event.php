<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */


require_once _plugins_ . '/Tangerine365Logger/Features/Events/LoggerEvent.php';

Events::listen('core.logger.systemlog', function ($event) {
    $loggerEvent = LoggerEvent::getInstance(); // Get the singleton instance
    $logInfo = [
        'logtype' => 'system',
        'action' => isset($event['action']) ? $event['action'] : '',
        'userid' => isset($event['userid']) ? $event['userid'] : '',
        'details' => isset($event['details']) ? $event['details'] : '',
        'page_url' => isset($event['page_url']) ? $event['page_url'] : '',
        'debuginfo' => isset($event['debuginfo']) ? $event['debuginfo'] : '',
        'other_info' => isset($event['other_info']) ? $event['other_info'] : '',
        'exception' => isset($event['exception']) ? $event['exception'] : '',
        'parsed_query' => isset($event['parsed_query']) ? $event['parsed_query'] : ''
    ];
    $loggerEvent->run('createLog', [$logInfo]);
});

Events::listen('core.logger.activitylog', function ($event) {
    $loggerEvent = LoggerEvent::getInstance(); // Get the singleton instance
    $logInfo = [
        'logtype' => 'activity',
        'action' => isset($event['action']) ? $event['action'] : '',
        'userid' => isset($event['userid']) ? $event['userid'] : '',
        'details' => isset($event['details']) ? $event['details'] : '',
        'page_url' => isset($event['page_url']) ? $event['page_url'] : '',
        'debuginfo' => isset($event['debuginfo']) ? $event['debuginfo'] : '',
        'other_info' => isset($event['other_info']) ? $event['other_info'] : ''
    ];
    $loggerEvent->run('createLog', [$logInfo]);
});
