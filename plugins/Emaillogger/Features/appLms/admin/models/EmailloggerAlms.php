<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once dirname(__FILE__) . '/../../../../Plugin.php';

class EmailloggerAlms extends Model
{
    public const SORTABLE = ['sent_at', 'recipient', 'sender', 'subject', 'status'];
    public const FILTERS = ['recipient' => '', 'sender' => '', 'subject' => '', 'status' => '', 'start_date' => '', 'end_date' => '', 'search' => ''];

    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    /**
     * Permissions listed in Administrator Profiles (see AdminrulesAdm::createPerm).
     */
    public function getPerm()
    {
        return array_fill_keys(\Plugin\Emaillogger\Plugin::ADMIN_PERMISSIONS, '');
    }

    public function logEmail($recipient, $sender, $subject, $body, $status, $extra = null, $errorMessage = null) {
        $status = $status === 'success' ? 'success' : 'failed';
        $now = date('Y-m-d H:i:s');
        $mailLoggerId = (int)($extra['params']['mailLoggerId'] ?? 0);
        $q = static function ($value) {
            return "'" . sanitizeData((string)$value) . "'";
        };

        // A resend updates the original log row
        if ($mailLoggerId > 0) {
            return (bool)sql_query("UPDATE core_email_logs SET error_message = {$q($errorMessage)}, status = '$status', updated_at = '$now' WHERE id = $mailLoggerId");
        }

        $res = sql_query("INSERT INTO core_email_logs (recipient, sender, subject, body, extra, sent_at, status, error_message, created_at, updated_at)"
            . " VALUES ({$q($recipient)}, {$q($sender)}, {$q($subject)}, {$q($body)}, {$q(serialize($extra))}, '$now', '$status', {$q($errorMessage)}, '$now', '$now')");
        if ($res && function_exists('updateTenantIdAfterInsert')) {
            updateTenantIdAfterInsert('core_email_logs');
        }

        return (bool)$res;
    }

    /**
     * Normalises request filters: unknown status and invalid dates are dropped, the date range is ordered.
     */
    public static function normaliseFilters(array $input)
    {
        $filters = [];
        foreach (self::FILTERS as $key => $default) {
            $filters[$key] = trim((string)($input[$key] ?? $default));
        }
        if (!in_array($filters['status'], ['success', 'failed'], true)) {
            $filters['status'] = '';
        }
        foreach (['start_date', 'end_date'] as $key) {
            $date = DateTime::createFromFormat('!Y-m-d', $filters[$key]);
            $filters[$key] = $date && $date->format('Y-m-d') === $filters[$key] ? $filters[$key] : '';
        }
        if ($filters['start_date'] !== '' && $filters['end_date'] !== '' && $filters['start_date'] > $filters['end_date']) {
            [$filters['start_date'], $filters['end_date']] = [$filters['end_date'], $filters['start_date']];
        }

        return $filters;
    }

    /**
     * Logs visible to the current tenant: main instance sees untenanted rows, a tenant only its own.
     */
    private function tenantScope()
    {
        return getTenantQuery('core_email_logs', '', 'tenant_id');
    }

    private function like($value)
    {
        return "'%" . sanitizeData(strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_', '[' => '!['])) . "%' ESCAPE '!'";
    }

    private function whereClause(array $filters)
    {
        $where = ' WHERE 1=1' . $this->tenantScope();
        foreach (['recipient', 'sender', 'subject'] as $column) {
            if ($filters[$column] !== '') {
                $where .= " AND $column LIKE " . $this->like($filters[$column]);
            }
        }
        if ($filters['status'] !== '') {
            $where .= " AND status = '" . $filters['status'] . "'";
        }
        if ($filters['start_date'] !== '') {
            $where .= " AND sent_at >= '" . $filters['start_date'] . " 00:00:00'";
        }
        if ($filters['end_date'] !== '') {
            $where .= " AND sent_at <= '" . $filters['end_date'] . " 23:59:59'";
        }
        if ($filters['search'] !== '') {
            $like = $this->like($filters['search']);
            $where .= " AND (recipient LIKE $like OR sender LIKE $like OR subject LIKE $like)";
        }

        return $where;
    }

    /**
     * One page of logs (newest first by default) plus statistics for the same filters.
     */
    public function getLogs(array $filters, $page = 1, $limit = 20, $sort = 'sent_at', $direction = 'desc')
    {
        $where = $this->whereClause($filters);
        $res = sql_query("SELECT COUNT(*) AS total,"
            . " SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success,"
            . " SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,"
            . " COUNT(DISTINCT recipient) AS recipients"
            . " FROM core_email_logs $where");
        $stats = ($res ? sql_fetch_assoc($res) : null) ?: [];
        $stats = array_map('intval', $stats + ['total' => 0, 'success' => 0, 'failed' => 0, 'recipients' => 0]);

        $limit = max(1, (int)$limit);
        $totalPages = max(1, (int)ceil($stats['total'] / $limit));
        $page = min(max(1, (int)$page), $totalPages);
        $sort = in_array($sort, self::SORTABLE, true) ? $sort : 'sent_at';
        $direction = $direction === 'asc' ? 'ASC' : 'DESC';

        $records = [];
        if ($stats['total'] > 0) {
            $res = sql_query("SELECT id, recipient, sender, subject, sent_at, status, error_message FROM core_email_logs $where"
                . " ORDER BY $sort $direction, id $direction " . sql_get_limit($limit, ($page - 1) * $limit, true));
            while ($res && ($row = sql_fetch_assoc($res))) {
                $records[] = $row;
            }
        }

        return [
            'records' => $records,
            'stats' => $stats,
            'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_records' => $stats['total'], 'limit' => $limit],
        ];
    }

    /**
     * A log visible to the current tenant, or [] when it does not exist or belongs to another tenant.
     */
    public function getLogById($mailId)
    {
        $mailId = (int)$mailId;
        if ($mailId <= 0) {
            return [];
        }

        $res = sql_query("SELECT id, recipient, sender, subject, body, extra, sent_at, status, error_message, created_at, updated_at"
            . " FROM core_email_logs WHERE id = $mailId" . $this->tenantScope());

        return ($res && ($row = sql_fetch_assoc($res))) ? $row : [];
    }

    public function deleteLog($mailId)
    {
        $mailId = (int)$mailId;
        if (!$this->getLogById($mailId)) {
            return false;
        }

        return (bool)sql_query("DELETE FROM core_email_logs WHERE id = $mailId" . $this->tenantScope());
    }

    /**
     * Stored "extra" (attachments and mailer params); only plain arrays are restored.
     */
    public static function decodeExtra($extra)
    {
        $data = @unserialize((string)$extra, ['allowed_classes' => false]);

        return is_array($data) ? $data : [];
    }

    public function resendMail($mailId){
        $mailRec = $this->getLogById($mailId);
        if (!$mailRec) {
            return 0;
        }

        // Sensitive content is redacted when logged; resending it would deliver "[REDACTED]".
        if (strpos($mailRec['body'] . $mailRec['subject'], '[REDACTED]') !== false) {
            return 2;
        }

        $recipient = $mailRec['recipient'];
        $sender = !empty($mailRec['sender']) ? $mailRec['sender'] : null;
        $extra_data = self::decodeExtra($mailRec['extra']);
        $attachments = $extra_data['attachments'] ?? [];
        $params = $extra_data['params'] ?? [];
        $params['mailLoggerId'] = (int)$mailRec['id'];

        $mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

        $resp = $mailer->SendMail([$recipient], $mailRec['subject'], $mailRec['body'], $sender, $attachments, $params);

        return ($resp && ($resp[$recipient] ?? false) === true) ? 1 : 2;
    }
}
