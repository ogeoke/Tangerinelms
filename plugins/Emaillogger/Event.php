<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */


Events::listen('core.emaillogger.log', function ($event) {
    $recipient = $event['recipient'];
    $sender = $event['sender'] ?? null;
    $subject = $event['subject'] ?? '';
    $body = $event['body'] ?? '';
    $status = $event['status'];
    $extra = $event['extra'] ?? [];
    $errorMessage = $event['errorMessage'] ?? '';

    if (empty(trim($subject)) && empty(trim($body))) return;

    $pg = new \PluginManager('Emaillogger');
    if (!$pg::is_plugin_active("Emaillogger") || stripos($subject, 'Verify Your Login Attempt') !== false) {
        return;
    }

    $emailLogModel = new EmailloggerAlms();
    if (method_exists($emailLogModel, 'logEmail')) {
        $emailLogModel->logEmail($recipient, $sender, $subject, $body, $status, $extra, $errorMessage);
    }

});

