<?php

use FormaLms\lib\Mailer\FormaMailer;

class SubscriptionMaintenanceTask extends AbstractTask
{
    protected int $intervalMinutes = 1440;

    public function getName(): string
    {
        return 'Subscription Maintenance Task';
    }

    public function run(): array
    {
        $mailer = FormaMailer::getInstance();

        try {
            $now = date('Y-m-d H:i:s');
            $graceDays = 30;

            if (!isCloudInstance()) {
                return [
                    'success' => true,
                    'message' => 'This is not a cloud instance.'
                ];
            }

            // 1. Find subscriptions that just crossed grace period
            $expireCutoff = date('Y-m-d H:i:s', strtotime("-$graceDays days", strtotime($now)));

            $sql = "
                SELECT s.id AS subscription_id, s.tenant_id, s.end_date, s.status,
                       d.title AS domain_title, d.admin_idst,
                       u.email AS admin_email, u.firstname AS admin_name
              FROM core_tenant_subscriptions s
                JOIN core_domain_configs d ON d.orgId = s.tenant_id
                JOIN core_user u ON u.idst = d.admin_idst
              WHERE s.status = 'active'
                AND s.end_date < '$expireCutoff'
            ";
            $result = sql_query($sql);
            $expiredIds = [];

            while ($row = sql_fetch_assoc($result)) {
                $expiredIds[] = (int)$row['subscription_id'];
                $email = $row['admin_email'];
                $name = $row['admin_name'];
                $domainTitle = $row['domain_title'];
                $subject = 'Subscription Fully Expired';
                $params = ['use_recipient_aclname' => true];

                $emailBody = "
                    <p>Hello <b>$name</b>,</p>
                    <p>The subscription for <b>{$domainTitle}</b> expired on <b>{$row['end_date']}</b> after the {$graceDays}-day grace period.</p>
                    <p>Please renew to continue using the service.</p>
                    <p>Thank you!</p>
                    <p>Best Regards,</p>
                ";

                $mailer->SendMail([$email], $subject, $emailBody, null, [], $params);
            }

            // 2. Update status to expired for those we just emailed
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

                $sql = "
                    SELECT s.id AS subscription_id, s.tenant_id, s.end_date,
                           d.title AS domain_title, d.admin_idst,
                           u.email AS admin_email, u.firstname AS admin_name
                  FROM core_tenant_subscriptions s
                    JOIN core_domain_configs d ON d.orgId = s.tenant_id
                    JOIN core_user u ON u.idst = d.admin_idst
                  WHERE s.status = 'active'
                    AND DATE(s.end_date) = '$targetDate'
                ";
                $result = sql_query($sql);

                while ($row = sql_fetch_assoc($result)) {
                    $email = $row['admin_email'];
                    $name = $row['admin_name'];
                    $domainTitle = $row['domain_title'];
                    $subject = 'Subscription Expiry Notice';
                    $params['use_recipient_aclname'] = true;

                    $emailBody = "
                        <p>Hello <b>$name</b>,</p>
                        <p>{$message}</p>
                        <p>The subscription for <b>{$domainTitle}</b> will end on <b>{$row['end_date']}</b>.</p>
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
