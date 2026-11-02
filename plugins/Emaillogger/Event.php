<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

require_once _plugins_ . '/Emaillogger/lib/EmailLogRedactor.php';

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
        // Redact OTPs, reset links and tokens before they reach the database.
        $isHtml = array_key_exists('is_html', $extra['params'] ?? []) ? (bool)$extra['params']['is_html'] : $body !== strip_tags($body);
        $body = \Plugin\Emaillogger\EmailLogRedactor::redact($body, $isHtml);
        $subject = \Plugin\Emaillogger\EmailLogRedactor::redact($subject);
        $errorMessage = \Plugin\Emaillogger\EmailLogRedactor::redact((string)$errorMessage);
        $extra = \Plugin\Emaillogger\EmailLogRedactor::redactValue($extra);

        $emailLogModel = new EmailloggerAlms();
        $emailLogModel->logEmail($recipient, $sender, $subject, $body, $status, $extra, $errorMessage);
    } catch (\Throwable $e) {
        error_log('Emaillogger: unable to log email (' . get_class($e) . ')');
    }

});
