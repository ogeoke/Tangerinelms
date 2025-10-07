<?php

use FormaLms\lib\Get;
use FormaLms\lib\Mailer\FormaMailer;

class InactiveUserLockTask extends AbstractTask
{
    protected int $intervalMinutes = 1440;

    public function getName(): string
    {
        return 'Inactive User Lock Task';
    }

    public function run(): array
    {
        $mailer = FormaMailer::getInstance();
        $lockedIds = [];

        try {
            $now = date('Y-m-d H:i:s');

            // === SETTINGS ===
            $lockEnabled = (Get::sett('lock_inactive_users', 'off') === 'on');
            $inactiveDays = (int)Get::sett('inactive_user_lock_days', 30);

            if (!$lockEnabled) {
                return [
                    'success' => true,
                    'message' => 'Lock inactive users is disabled.',
                ];
            }

            // === DETERMINE CUTOFF ===
            $cutoff = date('Y-m-d H:i:s', strtotime("-{$inactiveDays} days", strtotime($now)));

            // === FETCH USERS ===
            $sql = "
                SELECT idst, userid, email,firstname, lastenter
                FROM core_user
                WHERE valid = 1
                  AND (lastenter IS NULL OR lastenter < '$cutoff')
            ";

            logError($sql);
            $result = sql_query($sql);

            while ($row = sql_fetch_assoc($result)) {
                $lockedIds[] = (int)$row['idst'];

                // Email details
                $email = trim($row['email']);
                $firstname = trim($row['firstname']);
                $params = ['use_recipient_aclname' => true];
                $subject = 'LMS Account Locked Due to Inactivity';

                $emailBody = "
                    <p>Hello <b>{$firstname}</b>,</p>
                    <p>Your LMS account has been locked after <b>{$inactiveDays}</b> days of inactivity.</p>
                    <p>Please contact your LMS administrator to reactivate your account.</p>
                    <p>Thank you!</p>
                    <p>Best Regards,</p>
                ";

                if (!empty($email)) {
                    $mailer->SendMail([$email], $subject, $emailBody, null, [], $params);
                }
            }
            logError(print_r($lockedIds, true));
            // === LOCK USERS ===
            if (!empty($lockedIds)) {
                $ids = implode(',', $lockedIds);
                sql_query("
                    UPDATE core_user
                    SET valid = 0, updated_at = '$now'
                    WHERE idst IN ($ids)
                ");
            }

            // === LOG AND RETURN ===
            $this->lastRunTimestamp = time();
            $this->logLastRunTimestamp();

            return [
                'success' => true,
                'message' => 'Locked ' . count($lockedIds) . ' inactive user(s).',
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ];
        }
    }
}
