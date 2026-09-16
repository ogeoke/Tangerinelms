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
        'parsed_query' => isset($event['parsed_query']) ? $event['parsed_query'] : '',
        'severity' => isset($event['severity']) ? $event['severity'] : 'system',
        'event_type' => isset($event['event_type']) ? $event['event_type'] : '',
        'category' => isset($event['category']) ? $event['category'] : '',
        'metadata' => isset($event['metadata']) ? $event['metadata'] : []
    ];
    $loggerEvent->run('createLog', [$logInfo]);
    // also write structured filesystem error log (best-effort)
    try {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        ApplicationLogger::logError($logInfo['action'] ?? 'system', [
            'details' => $logInfo['details'] ?? '',
            'page_url' => $logInfo['page_url'] ?? '',
            'debuginfo' => $logInfo['debuginfo'] ?? '',
            'exception' => $logInfo['exception'] ?? null,
        ]);
    } catch (\Throwable $_) {
        // ignore
    }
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
        'other_info' => isset($event['other_info']) ? $event['other_info'] : '',
        'severity' => isset($event['severity']) ? $event['severity'] : 'info',
        'event_type' => isset($event['event_type']) ? $event['event_type'] : '',
        'category' => isset($event['category']) ? $event['category'] : '',
        'metadata' => isset($event['metadata']) ? $event['metadata'] : []
    ];
    $loggerEvent->run('createLog', [$logInfo]);
});
