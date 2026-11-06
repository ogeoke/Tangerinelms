<?php

// Only hide errors in browser, not CLI
if (php_sapi_name() !== 'cli') {
    ini_set('display_errors', 'off');
    error_reporting(0);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../../');

// base loader
require_once dirname(__DIR__, 3) . '/base.php';

// Initialize
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

// Other initializations
require_once _adm_ . '/lib/lib.permission.php';

$roleid = '/admin/view';
$GLOBALS['user_roles'][$roleid] = true;
$roleid = '/admin/view_all';

function processEmailQueue()
{
    $batchSize = (int)\Tangerine365\lib\Get::sett('emailqueue_batch_size', 5);
    $now = date('Y-m-d H:i:s');

    $query = "SELECT * FROM core_email_queue WHERE status = 'pending' AND attempts < max_attempts ORDER BY created_at ASC LIMIT $batchSize";
    $res = sql_query($query);

    if (!$res || sql_num_rows($res) === 0) {
        return [
            'success' => true,
            'message' => 'No pending emails.',
            'processed' => 0,
            'sent' => 0,
            'errors' => 0
        ];
    }

    $processedCount = 0;
    $sentCount = 0;
    $errorCount = 0;
    $mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

    while ($row = sql_fetch_assoc($res)) {
        $id          = (int)$row['id'];
        $recipients  = [$row['recipient']];
        $sender      = $row['sender'] ?? null;
        $subject     = $row['subject'];
        $body        = $row['body'];
        $attachments = json_decode($row['attachments'], true) ?? [];
        $params      = json_decode($row['params'], true) ?? [];

        $result = $mailer->SendMail($recipients, $subject, $body, $sender, $attachments, $params, false);

        $recipient = $row['recipient'];
        $sent = !empty($result[$recipient]) && $result[$recipient] === true;

        if ($sent) {
            sql_query("UPDATE core_email_queue SET status = 'sent', updated_at = '$now' WHERE id = $id");
            $sentCount++;
        } else {
            sql_query("UPDATE core_email_queue SET attempts = attempts + 1, status = 'failed', updated_at = '$now' WHERE id = $id");
            $errorCount++;
        }

        $processedCount++;
    }

    return [
        'success' => true,
        'message' => "Processed $processedCount queued emails: $sentCount sent, $errorCount failed.",
        'processed' => $processedCount,
        'sent' => $sentCount,
        'errors' => $errorCount
    ];
}

