<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class LmsloggerAlms extends Model
{
    private $logtypeMap = ['activity' => 1, 'system' => 2];
    private $severities = ['success', 'info', 'warning', 'error', 'critical', 'system'];

    public function __construct()
    {
        parent::__construct();
    }

    /** Permissions listed in Administrator Profiles (see AdminrulesAdm::createPerm). */
    public function getPerm()
    {
        return ['view' => ''];
    }

    private function esc($value)
    {
        return sql_escape_string((string)$value);
    }

    private function date($value)
    {
        $time = strtotime((string)$value);
        return $time ? date('Y-m-d', $time) : null;
    }

    private function where($logtype, array $filters)
    {
        $where = ' WHERE 1=1 ' . \Tangerine365\lib\Audit\AuditTenantScope::readCondition('a');
        if (isset($this->logtypeMap[$logtype])) $where .= ' AND a.logtype=' . (int)$this->logtypeMap[$logtype];
        if (!empty($filters['id'])) $where .= ' AND a.id=' . (int)$filters['id'];
        foreach (['userid', 'action', 'ip'] as $field) {
            if (!empty($filters[$field])) $where .= " AND a.$field='" . $this->esc($filters[$field]) . "'";
        }
        if (!empty($filters['severity']) && in_array(strtolower($filters['severity']), $this->severities, true)) {
            $where .= " AND LOWER(COALESCE(a.severity,'info'))='" . $this->esc(strtolower($filters['severity'])) . "'";
        }
        if (!empty($filters['start_date']) && ($date = $this->date($filters['start_date']))) {
            $where .= " AND a.created_at>='" . $this->esc($date . ' 00:00:00') . "'";
        }
        if (!empty($filters['end_date']) && ($date = $this->date($filters['end_date']))) {
            $where .= " AND a.created_at<'" . $this->esc(date('Y-m-d 00:00:00', strtotime($date . ' +1 day'))) . "'";
        }
        if (!empty($filters['search'])) {
            $term = $this->esc($filters['search']);
            $where .= " AND (a.userid LIKE '%$term%' OR a.action LIKE '%$term%' OR a.ip LIKE '%$term%' OR a.url LIKE '%$term%' OR a.detail LIKE '%$term%')";
        }
        return $where;
    }

    public function getAuditLogs($logtype = null, array $filters = [], $page = 1, $limit = 25, $sort = 'created_at', $direction = 'desc')
    {
        $sort = in_array($sort, ['created_at', 'userid', 'action', 'ip', 'severity'], true) ? $sort : 'created_at';
        $direction = strtolower($direction) === 'asc' ? 'ASC' : 'DESC';
        $limit = in_array((int)$limit, [25, 50, 100], true) ? (int)$limit : 25;
        $where = $this->where($logtype, $filters);
        $count = sql_query('SELECT COUNT(*) total FROM core_auditlogs a' . $where);
        $total = $count ? (int)(sql_fetch_assoc($count)['total'] ?? 0) : 0;
        $pages = max(1, (int)ceil($total / $limit));
        $page = min(max(1, (int)$page), $pages);
        $sql = 'SELECT a.* FROM core_auditlogs a' . $where . " ORDER BY a.$sort $direction, a.id $direction " . sql_get_limit($limit, ($page - 1) * $limit, true);
        $result = sql_query($sql);
        $rows = [];
        while ($result && ($row = sql_fetch_assoc($result))) {
            $numericType = (int)$row['logtype'];
            $row['severity'] = $this->displaySeverity($row);
            $row['logtype'] = $numericType === 2 ? 'system' : 'activity';
            $rows[] = $row;
        }
        return ['data' => $rows, 'pagination' => ['current_page' => $page, 'total_pages' => $pages, 'total_records' => $total, 'limit' => $limit]];
    }

    public function getLogById($id)
    {
        $result = $this->getAuditLogs(null, ['id' => (int)$id]);
        return $result['data'][0] ?? null;
    }

    public function getStatistics()
    {
        $tenant = \Tangerine365\lib\Audit\AuditTenantScope::readCondition('a');
        $result = sql_query("SELECT COUNT(*) AS total_count, SUM(CASE WHEN a.logtype=1 THEN 1 ELSE 0 END) AS activity_count, SUM(CASE WHEN a.logtype=2 THEN 1 ELSE 0 END) AS system_count, SUM(CASE WHEN LOWER(COALESCE(a.severity,'')) IN ('warning','error','critical') OR (a.severity IS NULL AND (LOWER(a.action) LIKE '%error%' OR LOWER(a.action) LIKE '%failed%')) THEN 1 ELSE 0 END) AS issue_count FROM core_auditlogs a WHERE 1=1 $tenant");
        $row = $result ? sql_fetch_assoc($result) : [];
        return ['total' => (int)($row['total_count'] ?? 0), 'activity' => (int)($row['activity_count'] ?? 0), 'system' => (int)($row['system_count'] ?? 0), 'issues' => (int)($row['issue_count'] ?? 0)];
    }

    public function insLogRecord($data)
    {
        if (empty($data['action'])) return false;
        $type = isset($this->logtypeMap[$data['logtype'] ?? '']) ? $data['logtype'] : 'activity';
        $severity = strtolower((string)($data['severity'] ?? ''));
        if (!in_array($severity, $this->severities, true)) $severity = $type === 'system' ? 'system' : 'info';
        $fields = ['userid', 'ip', 'osplatform', 'browser', 'action', 'detail', 'url', 'originatingfile', 'debuginfo', 'event_type', 'category', 'metadata'];
        $v = [];
        foreach ($fields as $field) $v[$field] = $this->esc($data[$field] ?? '');
        // the tenant is written with the entry, not added afterwards: an entry never exists without it
        $tenantId = \Tangerine365\lib\Audit\AuditTenantScope::writeTenantId();
        $tenantColumn = $tenantId !== null ? ',tenant_id' : '';
        $tenantValue = $tenantId !== null ? ',' . (int)$tenantId : '';
        $sql = "INSERT INTO core_auditlogs (userid,ip,osplatform,browser,action,detail,url,originatingfile,debuginfo,logtype,severity,event_type,category,metadata$tenantColumn) VALUES ('{$v['userid']}','{$v['ip']}','{$v['osplatform']}','{$v['browser']}','{$v['action']}','{$v['detail']}','{$v['url']}','{$v['originatingfile']}','{$v['debuginfo']}'," . (int)$this->logtypeMap[$type] . ",'" . $this->esc($severity) . "','{$v['event_type']}','{$v['category']}','{$v['metadata']}'$tenantValue)";
        $result = sql_query($sql);
        if (!$result) {
            // ponytail: pre-1.1.0 schema fallback; run the plugin update (db/*/update.sql) to restore the new columns
            $result = sql_query("INSERT INTO core_auditlogs (userid,ip,osplatform,browser,action,detail,url,originatingfile,debuginfo,logtype$tenantColumn) VALUES ('{$v['userid']}','{$v['ip']}','{$v['osplatform']}','{$v['browser']}','{$v['action']}','{$v['detail']}','{$v['url']}','{$v['originatingfile']}','{$v['debuginfo']}'," . (int)$this->logtypeMap[$type] . "$tenantValue)");
        }
        return $result;
    }

    public function getLogActions($type)
    {
        $tenant = \Tangerine365\lib\Audit\AuditTenantScope::readCondition('a');
        $result = sql_query('SELECT DISTINCT a.action FROM core_auditlogs a WHERE a.logtype=' . (int)$type . " AND a.action<>'' $tenant ORDER BY a.action");
        $actions = [];
        while ($result && ($row = sql_fetch_assoc($result))) $actions[] = $row['action'];
        return $actions;
    }

    public function clearSystemLogs()
    {
        // only this site's own system logs: never another tenant's
        $tenant = \Tangerine365\lib\Audit\AuditTenantScope::readCondition('');
        return sql_query("DELETE FROM core_auditlogs WHERE logtype=2 $tenant");
    }

    private function displaySeverity(array $row)
    {
        $severity = strtolower((string)($row['severity'] ?? ''));
        if (in_array($severity, $this->severities, true)) return $severity;
        $action = strtolower((string)($row['action'] ?? ''));
        if (strpos($action, 'error') !== false || strpos($action, 'failed') !== false) return 'error';
        return (int)($row['logtype'] ?? 1) === 2 ? 'system' : 'info';
    }
}
