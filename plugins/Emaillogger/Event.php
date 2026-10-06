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
    // Tangerine365Mailer sends 'error_message'
    $errorMessage = $event['error_message'] ?? $event['errorMessage'] ?? '';

    if (empty(trim($subject)) && empty(trim($body))) return;

    $pg = new \PluginManager('Emaillogger');
    if (!$pg::is_plugin_active("Emaillogger") || stripos($subject, 'Verify Your Login Attempt') !== false) {
        return;
    }

    // Logging must never interrupt delivery to the remaining recipients.
    try {
        $emailLogModel = new EmailloggerAlms();
        $emailLogModel->logEmail($recipient, $sender, $subject, $body, $status, $extra, $errorMessage);
    } catch (\Throwable $e) {
        error_log('Emaillogger: unable to log email (' . get_class($e) . ')');
    }

});
