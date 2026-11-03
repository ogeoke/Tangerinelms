<?php

use Tangerine365\lib\Mailer\Tangerine365Mailer;

class SubscriptionMaintenanceTask extends AbstractTask
{
    protected int $intervalMinutes = 1440;

    public function getName(): string
    {
        return 'Subscription Maintenance Task';
    }

    public function run(): array
    {
        try {
            if (!isCloudInstance()) {
                return [
                    'success' => true,
                    'message' => 'This is not a cloud instance.'
                ];
            }

            $mailer = Tangerine365Mailer::getInstance();
            $now = date('Y-m-d H:i:s');
            $graceDays = 30;

            // 1. Find subscriptions that just crossed grace period
            $expireCutoff = date('Y-m-d H:i:s', strtotime("-$graceDays days", strtotime($now)));

            $sql = "
                SELECT s.id AS subscription_id, s.tenant_id, s.end_date, s.status,
                       d.title AS domain_title, d.admin_idst,
                       u.email AS admin_email, u.firstname AS admin_name
              FROM core_tenant_subscriptions s
                JOIN core_domain_configs d ON d.orgId = s.tenant_id
                LEFT JOIN core_user u ON u.idst = d.admin_idst
              WHERE s.status = 'active'
                AND s.end_date IS NOT NULL
                AND s.end_date < '$expireCutoff'
            ";
            $result = sql_query($sql);
            $expiredIds = [];

            if ($result) {
                while ($row = sql_fetch_assoc($result)) {
                    $expiredIds[] = (int)$row['subscription_id'];
                    $email = trim((string)($row['admin_email'] ?? ''));
                    $name = htmlspecialchars(trim((string)($row['admin_name'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $domainTitle = htmlspecialchars(trim((string)($row['domain_title'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $expiredOn = htmlspecialchars((string)($row['end_date'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                    if ($email === '') {
                        continue;
                    }

                    $subject = 'Subscription Fully Expired';
                    $params = ['use_recipient_aclname' => true];

                    $emailBody = "
                        <p>Hello <b>{$name}</b>,</p>
                        <p>The subscription for <b>{$domainTitle}</b> expired on <b>{$expiredOn}</b> after the {$graceDays}-day grace period.</p>
                        <p>Please renew to continue using the service.</p>
                        <p>Thank you!</p>
                        <p>Best Regards,</p>
                    ";

                    $mailer->SendMail([$email], $subject, $emailBody, null, [], $params);
                }
            }

            // 2. Update status to expired for those we just processed
            if (!empty($expiredIds)) {
                $ids = implode(',', $expiredIds);
                sql_query("
              UPDATE core_tenant_subscriptions
              SET status = 'expired', updated_at = '$now'
                  WHERE id IN ($ids)
            ");
            }

            // 3. Send warnings before expiry
            $intervals = [
                30 => 'Your subscription expires in 30 days.',
                7 => 'Your subscription expires in 7 days.',
                3 => 'Your subscription expires in 3 days.',
                1 => 'Your subscription expires tomorrow.'
            ];

            foreach ($intervals as $days => $message) {
                $targetDate = date('Y-m-d', strtotime("+$days days", strtotime($now)));
                $targetStart = $targetDate . ' 00:00:00';
                $targetEnd = date('Y-m-d H:i:s', strtotime($targetStart . ' +1 day'));

                $sql = "
                    SELECT s.id AS subscription_id, s.tenant_id, s.end_date,
                           d.title AS domain_title, d.admin_idst,
                           u.email AS admin_email, u.firstname AS admin_name
                  FROM core_tenant_subscriptions s
                    JOIN core_domain_configs d ON d.orgId = s.tenant_id
                    LEFT JOIN core_user u ON u.idst = d.admin_idst
                  WHERE s.status = 'active'
                    AND s.end_date IS NOT NULL
                    AND s.end_date >= '$targetStart'
                    AND s.end_date < '$targetEnd'
                ";
                $result = sql_query($sql);

                if (!$result) {
                    continue;
                }

                while ($row = sql_fetch_assoc($result)) {
                    $email = trim((string)($row['admin_email'] ?? ''));
                    if ($email === '') {
                        continue;
                    }

                    $name = htmlspecialchars(trim((string)($row['admin_name'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $domainTitle = htmlspecialchars(trim((string)($row['domain_title'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $endDate = htmlspecialchars((string)($row['end_date'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $subject = 'Subscription Expiry Notice';
                    $params = ['use_recipient_aclname' => true];

                    $emailBody = "
                        <p>Hello <b>{$name}</b>,</p>
                        <p>{$message}</p>
                        <p>The subscription for <b>{$domainTitle}</b> will end on <b>{$endDate}</b>.</p>
                        <p>Please renew to avoid service interruption.</p>
                        <p>Thank you!</p>
                        <p>Best Regards,</p>
                    ";

                    $mailer->SendMail([$email], $subject, $emailBody, null, [], $params);
                }
            }

            $this->lastRunTimestamp = time();
            $this->logLastRunTimestamp();

            return [
                'success' => true,
                'message' => 'Subscription maintenance completed'
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ];
        }
    }
}
