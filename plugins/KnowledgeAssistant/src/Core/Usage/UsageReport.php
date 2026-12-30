<?php

namespace Plugin\KnowledgeAssistant\Core\Usage;

use Plugin\KnowledgeAssistant\Core\Limit\AllowancePolicy;
use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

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
        'courseassistant' => 'Course help',
        'coursecreator' => 'SCORM Builder',
        'admininsights' => 'Admin Insights',
        'atrisknudges' => 'At-risk reminders',
        'coursereco' => 'Course recommendations',
        'talentmarketplace' => 'Talent Marketplace',
        'cvimport' => 'CV import',
    ];

    /**
     * @param int|null $tenant the tenant, or null for the platform
     *
     * @return array used (tokens this month), limit (0 = none; only known for the platform), percent (null without a limit), previous (tokens last month), daysLeft, resetsOn (Y-m-d), blocked
     */
    public function summary(?int $tenant, int $now): array
    {
        $used = $this->sum($tenant, date('Y-m-01 00:00:00', $now), $this->until($now));
        $previous = $this->sum($tenant, date('Y-m-01 00:00:00', strtotime('first day of last month', $now)), date('Y-m-01 00:00:00', $now));
        $policy = (new AllowancePolicy())->limitFor($tenant);
        $limit = $policy['limit'];
        $next = strtotime('first day of next month 00:00:00', $now);

        return [
            'used' => $used, 'limit' => $limit, 'percent' => $limit > 0 ? (int)floor($used * 100 / $limit) : null, 'previous' => $previous,
            'daysLeft' => (int)ceil(($next - $now) / 86400), 'resetsOn' => date('Y-m-d', $next), 'blocked' => $limit > 0 && $used >= $limit,
            'source' => $policy['source'], 'cost' => $this->cost($tenant, date('Y-m-01 00:00:00', $now), $this->until($now)),
        ];
    }

    /** @return array[] feature (name), plugin, tokens, calls, share (percent of the month), most tokens first */
    public function byFeature(?int $tenant, int $now): array
    {
        $rows = $this->rows('SELECT plugin, COUNT(*) AS calls, SUM(tokens) AS tokens FROM aicore_usage WHERE created_at >= ' . $this->q(date('Y-m-01 00:00:00', $now)) . ' AND created_at < ' . $this->q($this->until($now))
            . ' AND ' . $this->site($tenant) . ' GROUP BY plugin');
        $prices = CostEstimator::prices();
        $kinds = [];
        foreach ($this->rows('SELECT plugin, kind, SUM(tokens) AS tokens FROM aicore_usage WHERE created_at >= ' . $this->q(date('Y-m-01 00:00:00', $now)) . ' AND created_at < ' . $this->q($this->until($now)) . ' AND ' . $this->site($tenant) . ' GROUP BY plugin, kind') as $row) {
            $kinds[(string)$row['plugin']][(string)$row['kind']] = (int)$row['tokens'];
        }
        $total = array_sum(array_map('intval', array_column($rows, 'tokens')));
        $out = [];
        foreach ($rows as $row) {
            $tokens = (int)$row['tokens'];
            $out[] = ['feature' => self::FEATURES[$row['plugin']] ?? (string)$row['plugin'], 'plugin' => (string)$row['plugin'], 'tokens' => $tokens, 'calls' => (int)$row['calls'], 'share' => $total > 0 ? (int)round($tokens * 100 / $total) : 0,
                'cost' => CostEstimator::estimate($kinds[(string)$row['plugin']] ?? [], $prices)];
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
        $rows = $this->rows('SELECT ' . sql_get_date_format('created_at', 'yyyy-MM-dd') . ' AS usage_day, SUM(tokens) AS tokens FROM aicore_usage WHERE created_at >= ' . $this->q(date('Y-m-d 00:00:00', $from)) . ' AND created_at < ' . $this->q(date('Y-m-d 00:00:00', strtotime('+1 day', strtotime(date('Y-m-d', $now)))))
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

    /**
     * Every tenant (also those that used nothing, so that each can be given an allowance): id, name, tokens, calls, limit (0 = none), source (what decided the
     * limit), percent (null without a limit), cost (estimate or null). The ones that used the most first.
     */
    public function tenants(int $now): array
    {
        $month = $this->q(date('Y-m-01 00:00:00', $now)) . ' AND created_at < ' . $this->q($this->until($now));
        $used = [];
        foreach ($this->rows('SELECT tenant_id, COUNT(*) AS calls, SUM(tokens) AS tokens FROM aicore_usage WHERE tenant_id IS NOT NULL AND created_at >= ' . $month . ' GROUP BY tenant_id') as $row) {
            $used[(int)$row['tenant_id']] = ['tokens' => (int)$row['tokens'], 'calls' => (int)$row['calls']];
        }
        $kinds = [];
        foreach ($this->rows('SELECT tenant_id, kind, SUM(tokens) AS tokens FROM aicore_usage WHERE tenant_id IS NOT NULL AND created_at >= ' . $month . ' GROUP BY tenant_id, kind') as $row) {
            $kinds[(int)$row['tenant_id']][(string)$row['kind']] = (int)$row['tokens'];
        }
        $names = $this->allNames();
        foreach (array_keys($used) as $id) {
            $names[$id] = $names[$id] ?? 'Tenant ' . $id;
        }
        $policy = new AllowancePolicy();
        $prices = CostEstimator::prices();
        $out = [];
        foreach ($names as $id => $name) {
            $limit = $policy->limitFor((int)$id);
            $tokens = $used[$id]['tokens'] ?? 0;
            $out[] = ['id' => (int)$id, 'name' => $name, 'tokens' => $tokens, 'calls' => $used[$id]['calls'] ?? 0, 'limit' => $limit['limit'], 'source' => $limit['source'],
                'percent' => $limit['limit'] > 0 ? (int)floor($tokens * 100 / $limit['limit']) : null, 'cost' => CostEstimator::estimate($kinds[$id] ?? [], $prices)];
        }
        usort($out, static function (array $a, array $b): int {
            return [$b['tokens'], $a['id']] <=> [$a['tokens'], $b['id']];
        });

        return $out;
    }

    /** the estimate in money of a site's month so far, or null when no price is set */
    private function cost(?int $tenant, string $from, string $until): ?float
    {
        $kinds = [];
        foreach ($this->rows('SELECT kind, SUM(tokens) AS tokens FROM aicore_usage WHERE created_at >= ' . $this->q($from) . ' AND created_at < ' . $this->q($until) . ' AND ' . $this->site($tenant) . ' GROUP BY kind') as $row) {
            $kinds[(string)$row['kind']] = (int)$row['tokens'];
        }

        return CostEstimator::estimate($kinds, CostEstimator::prices());
    }

    /** the name of one tenant, or null when there is no such tenant that used the AI */
    public function tenantName(int $id): ?string
    {
        return $this->names([$id])[$id] ?? null;
    }

    /** the start of the month after the one $now is in: what is counted for a month stops there (so a month in the past counts only its own days) */
    private function until(int $now): string
    {
        return date('Y-m-01 00:00:00', strtotime('first day of next month', strtotime(date('Y-m-01', $now))));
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

    /** @return array [tenant id => name] of every tenant there is */
    private function allNames(): array
    {
        $out = [];
        foreach ($this->rows('SELECT orgId, title, domain FROM core_domain_configs') as $row) {
            $out[(int)$row['orgId']] = trim((string)$row['title']) !== '' ? trim((string)$row['title']) : (trim((string)$row['domain']) !== '' ? trim((string)$row['domain']) : 'Tenant ' . (int)$row['orgId']);
        }

        return $out;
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
