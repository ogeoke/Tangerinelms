<?php

declare(strict_types=1);
/*
 * Emaillogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\EmailQueue;

use Tangerine365\lib\Get;

class email
{

    public static $ATTACHMENT_STORAGE_PATH = _files_ . '/email_attachments';

    public function name()
    {
        return Plugin::getName();
    }

    public function __construct() {}

    public static function queue(array $queueData)
    {
        if (empty($queueData)) {
            return false;
        }

        if (!is_dir(self::$ATTACHMENT_STORAGE_PATH)) {
            mkdir(self::$ATTACHMENT_STORAGE_PATH, 0777, true);
        }

        $finalAttachments = [];

        if (!empty($queueData['attachments'])) {
            foreach ($queueData['attachments'] as $path) {
                if (file_exists($path)) {
                    $filename = basename($path);
                    $safeName = uniqid('mail_', true) . '_' . $filename;
                    $destination = self::$ATTACHMENT_STORAGE_PATH . '/' . $safeName;

                    if (copy($path, $destination)) {
                        $finalAttachments[] = $destination;
                    } else {
                        $finalAttachments[] = $path;
                    }
                } else {
                    $finalAttachments[] = $path;
                }
            }
        }

        $sender     = sanitizeData($queueData['sender']);
        $subject    = sanitizeData($queueData['subject']);
        $body       = sanitizeData($queueData['body']);
        $attachments = json_encode($finalAttachments);
        $params      = json_encode($queueData['params']);
        $now         = date('Y-m-d H:i:s');
        $maxAttempts = (int)\Tangerine365\lib\Get::sett('emailqueue_maxmax_attempts', 3);

        foreach ($queueData['recipients'] as $recipient) {
            $recipient = sanitizeData($recipient);
            $query = "
            INSERT INTO core_email_queue (
                recipient, sender, subject, body, attachments, params, status,
                attempts, max_attempts, created_at, updated_at
            )
            VALUES (
                '$recipient', '$sender', '$subject', '$body', '$attachments', '$params',
                'pending', 0, $maxAttempts, '$now', '$now'
            );
            ";
            sql_query($query);
        }

        return true;
    }
}
