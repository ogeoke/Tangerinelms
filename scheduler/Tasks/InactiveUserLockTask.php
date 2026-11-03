<?php

use Tangerine365\lib\Get;
use Tangerine365\lib\Mailer\Tangerine365Mailer;

class InactiveUserLockTask extends AbstractTask
{
    protected int $intervalMinutes = 1440;

    public function getName(): string
    {
        return 'Inactive User Lock Task';
    }

    public function run(): array
    {
        $mailer = Tangerine365Mailer::getInstance();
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

            // === CUTOFF DATE ===
            $cutoff = date(
                'Y-m-d H:i:s',
                strtotime("-{$inactiveDays} days")
            );

            /**
             * LOGIC:
             * - Use lastenter if available
             * - Otherwise use register_date
             * - Never lock users who registered recently
             */
            $sql = "
                SELECT idst, userid, email, firstname
                FROM core_user
                WHERE valid = 1
                  AND COALESCE(lastenter, register_date) < '$cutoff'
            ";

            $result = sql_query($sql);

            while ($row = sql_fetch_assoc($result)) {
                $lockedIds[] = (int)$row['idst'];

                $email = trim($row['email']);
                $firstname = trim($row['firstname']);
                $params = ['use_recipient_aclname' => true];
                $subject = 'LMS Account Locked Due to Inactivity';

                $emailBody = "
                    <p>Hello <b>{$firstname}</b>,</p>
                    <p>Your LMS account has been locked after <b>{$inactiveDays}</b> days of inactivity.</p>
                    <p>Please contact your LMS administrator to reactivate your account.</p>
                    <p>Best Regards,</p>
                ";

                if (!empty($email)) {
                    $mailer->SendMail([$email], $subject, $emailBody, null, [], $params);
                }
            }
            // === LOCK USERS ===
            if ($lockedIds) {
                $ids = implode(',', $lockedIds);
                sql_query("
                    UPDATE core_user
                    SET valid = 0, updated_at = '$now'
                    WHERE idst IN ($ids)
                ");
            }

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
