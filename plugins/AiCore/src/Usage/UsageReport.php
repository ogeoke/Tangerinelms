<?php

namespace Plugin\AiCore\Usage;

use Plugin\AiCore\Support\Settings;
use Plugin\AiCore\Support\SqlRepository;

/**
 * What the AI plugins have spent, for the screen of the platform administrator: tokens only, never what was asked or answered (the table does not
 * hold it). A site is the platform (tenant_id is empty) or one tenant. Every figure is for the calendar month the clock is in, except the daily
 * figures, which cover the last days.
 */
class UsageReport extends SqlRepository
{
    public const DAYS = 30;

    /** the plugin names the table holds, as people know them */
    private const FEATURES = [
        'knowledgeassistant' => 'Knowledge Assistant',
        'courseassistant' => 'Course Assistant',
        'coursecreator' => 'Course Creator',
        'admininsights' => 'Admin Insights',
        'coursereco' => 'Course recommendations',
    ];

    /**
     * @param int|null $tenant the tenant, or null for the platform
     *
     * @return array used (tokens this month), limit (0 = none; only known for the platform), percent (null without a limit), previous (tokens last month), daysLeft, resetsOn (Y-m-d), blocked
     */
    public function summary(?int $tenant, int $now): array
    {
        $used = $this->sum($tenant, date('Y-m-01 00:00:00', $now), null);
        $previous = $this->sum($tenant, date('Y-m-01 00:00:00', strtotime('first day of last month', $now)), date('Y-m-01 00:00:00', $now));
        $limit = $tenant === null ? Settings::monthlyTokenLimit() : 0;
        $next = strtotime('first day of next month 00:00:00', $now);

        return [
            'used' => $used, 'limit' => $limit, 'percent' => $limit > 0 ? (int)floor($used * 100 / $limit) : null, 'previous' => $previous,
            'daysLeft' => (int)ceil(($next - $now) / 86400), 'resetsOn' => date('Y-m-d', $next), 'blocked' => $limit > 0 && $used >= $limit,
        ];
    }

    /** @return array[] feature (name), plugin, tokens, calls, share (percent of the month), most tokens first */
    public function byFeature(?int $tenant, int $now): array
    {
        $rows = $this->rows('SELECT plugin, COUNT(*) AS calls, SUM(tokens) AS tokens FROM aicore_usage WHERE created_at >= ' . $this->q(date('Y-m-01 00:00:00', $now))
            . ' AND ' . $this->site($tenant) . ' GROUP BY plugin');
        $total = array_sum(array_map('intval', array_column($rows, 'tokens')));
        $out = [];
        foreach ($rows as $row) {
            $tokens = (int)$row['tokens'];
            $out[] = ['feature' => self::FEATURES[$row['plugin']] ?? (string)$row['plugin'], 'plugin' => (string)$row['plugin'], 'tokens' => $tokens, 'calls' => (int)$row['calls'], 'share' => $total > 0 ? (int)round($tokens * 100 / $total) : 0];
        }
        usort($out, static function (array $a, array $b): int {
            return [$b['tokens'], $a['feature']] <=> [$a['tokens'], $b['feature']];
        });

        return $out;
    }

    /** @return array[] date (Y-m-d), tokens, for each of the last DAYS days, today last, with the days that used nothing as 0 */
    public function byDay(?int $tenant, int $now): array
    {
        $from = strtotime('-' . (self::DAYS - 1) . ' days', strtotime(date('Y-m-d', $now)));
        $rows = $this->rows('SELECT ' . sql_get_date_format('created_at', 'yyyy-MM-dd') . ' AS usage_day, SUM(tokens) AS tokens FROM aicore_usage WHERE created_at >= ' . $this->q(date('Y-m-d 00:00:00', $from))
            . ' AND ' . $this->site($tenant) . ' GROUP BY ' . sql_get_date_format('created_at', 'yyyy-MM-dd'));
        $by = [];
        foreach ($rows as $row) {
            $by[substr(trim((string)$row['usage_day']), 0, 10)] = (int)$row['tokens'];
        }
        $out = [];
        for ($i = 0; $i < self::DAYS; ++$i) {
            $day = date('Y-m-d', strtotime('+' . $i . ' days', $from));
            $out[] = ['date' => $day, 'tokens' => $by[$day] ?? 0];
        }

        return $out;
    }

    /** @return array[] id, name (the tenant's title, or its domain, or "Tenant N"), tokens, calls: this month, the biggest first. Tenants that used nothing are not listed. */
    public function tenants(int $now): array
    {
        $rows = $this->rows('SELECT tenant_id, COUNT(*) AS calls, SUM(tokens) AS tokens FROM aicore_usage WHERE tenant_id IS NOT NULL AND created_at >= ' . $this->q(date('Y-m-01 00:00:00', $now)) . ' GROUP BY tenant_id');
        $names = $this->names(array_map('intval', array_column($rows, 'tenant_id')));
        $out = [];
        foreach ($rows as $row) {
            $id = (int)$row['tenant_id'];
            $out[] = ['id' => $id, 'name' => $names[$id] ?? 'Tenant ' . $id, 'tokens' => (int)$row['tokens'], 'calls' => (int)$row['calls']];
        }
        usort($out, static function (array $a, array $b): int {
            return [$b['tokens'], $a['id']] <=> [$a['tokens'], $b['id']];
        });

        return $out;
    }

    /** the name of one tenant, or null when there is no such tenant that used the AI */
    public function tenantName(int $id): ?string
    {
        return $this->names([$id])[$id] ?? null;
    }

    private function sum(?int $tenant, string $from, ?string $before): int
    {
        $row = $this->row('SELECT SUM(tokens) AS total FROM aicore_usage WHERE created_at >= ' . $this->q($from) . ($before !== null ? ' AND created_at < ' . $this->q($before) : '') . ' AND ' . $this->site($tenant));

        return (int)($row['total'] ?? 0);
    }

    private function site(?int $tenant): string
    {
        return $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . (int)$tenant;
    }

    /** @return array [tenant id => name]; an installation that is not multi-tenant has no such table, and then no names */
    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach ($this->rows('SELECT orgId, title, domain FROM core_domain_configs WHERE orgId IN (' . implode(',', array_map('intval', $ids)) . ')') as $row) {
            $out[(int)$row['orgId']] = trim((string)$row['title']) !== '' ? trim((string)$row['title']) : (trim((string)$row['domain']) !== '' ? trim((string)$row['domain']) : 'Tenant ' . (int)$row['orgId']);
        }

        return $out;
    }
}
