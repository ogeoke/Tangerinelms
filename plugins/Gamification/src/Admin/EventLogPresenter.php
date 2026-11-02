<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\EventLogRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\RuleRepository;

/**
 * The admin Event Log rows (Features/appCore/views/gamification/eventlog.php
 * and initEventLog in gamification-admin.js) from the real event log of the
 * current tenant: what RuleEngine recorded for each NormalizedEvent the LMS
 * integration delivered. Learner names come from Tangerine365's user table
 * (LearnerRepository); the "raw" section shows only the normalized,
 * bounded event data the log stores (typed fields, source, occurrence) -
 * never a Tangerine365 payload.
 *
 * The page filters client-side (search / event type / result / dates), so
 * it receives at most LIMIT rows built from the most recent SCAN entries.
 *
 * Duplicates: every processing attempt stays in event_log (audit). On the
 * page, repeated "already rewarded" deliveries of the same occurrence
 * (learner revisits of a completed LO, reopened test pages, re-issued
 * certificates...) collapse onto one row - the most recent - whose note and
 * raw data say how many deliveries it stands for and since when. The
 * granted (or other) outcome of that occurrence keeps its own row.
 */
final class EventLogPresenter
{
    public const LIMIT = 500;
    public const SCAN = 2000;

    /** Engine status => [view status, label]. */
    private const RESULTS = [
        'rewarded' => ['granted', 'Granted'],
        'duplicate' => ['duplicate', 'Already rewarded'],
        'skipped' => ['skipped', 'Skipped'],
        'no_match' => ['no_reward', 'Conditions not met'],
        'no_rules' => ['no_matching_rule', 'No matching rule'],
        'failed' => ['failed', 'Failed'],
        'rejected' => ['rejected', 'Rejected'],
    ];

    private const RULE_OUTCOMES = ['rewarded' => 'Rewarded', 'duplicate' => 'Already rewarded for this occurrence', 'skipped' => 'Skipped', 'no_match' => 'Conditions not met', 'failed' => 'Reward could not be applied'];

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** @return list<array<string, mixed>> */
    public function rows(int $limit = self::LIMIT, int $scan = self::SCAN): array
    {
        $entries = self::collapseDuplicates((new EventLogRepository($this->db))->recent(max($limit, $scan)), $limit);
        if ($entries === []) {
            return [];
        }
        $learners = (new LearnerRepository($this->db))->profiles(array_map(static fn($e) => (int)$e['user_id'], $entries));
        $rules = [];
        foreach ((new RuleRepository($this->db))->all() as $rule) {
            $rules[$rule->id] = $rule;
        }
        $badges = array_column((new BadgeRepository($this->db))->all(), 'name', 'id');
        $tenant = $this->db->scope()->tenantId();
        $out = [];
        foreach ($entries as $e) {
            $out[] = $this->row($e, $learners, $rules, $badges, $tenant === null ? 'Enterprise' : 'Tenant ' . $tenant);
        }
        return $out;
    }

    /**
     * Newest first: keeps every non-duplicate entry, and per occurrence only
     * the newest duplicate, carrying the number of duplicate deliveries and
     * the oldest one's time; then at most $limit entries.
     *
     * @param list<array<string, mixed>> $entries newest first
     * @return list<array<string, mixed>>
     */
    public static function collapseDuplicates(array $entries, int $limit): array
    {
        $out = [];
        $index = [];
        foreach ($entries as $e) {
            if ((string)$e['result'] !== 'duplicate') {
                $out[] = $e;
                continue;
            }
            $payload = json_decode((string)$e['payload_json'], true);
            $key = implode('|', [$e['event_name'], $e['user_id'], $e['source_ref'], is_array($payload) ? (string)($payload['occurrence'] ?? '') : '']);
            if (isset($index[$key])) {
                $out[$index[$key]]['deliveries']++;
                $out[$index[$key]]['first_delivery_at'] = $e['occurred_at'];
                continue;
            }
            $e['deliveries'] = 1;
            $e['first_delivery_at'] = $e['occurred_at'];
            $index[$key] = count($out);
            $out[] = $e;
        }
        return array_slice($out, 0, $limit);
    }

    private function row(array $e, array $learners, array $rules, array $badges, string $tenant): array
    {
        $id = (int)$e['id'];
        $event = (string)$e['event_name'];
        $userId = (int)$e['user_id'];
        $reference = 'EVT-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $payload = json_decode((string)$e['payload_json'], true);
        $payload = is_array($payload) ? $payload : [];
        $fields = is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
        $known = EventRegistry::has($event);
        $definitions = $known ? EventRegistry::fields($event) : [];

        $context = [];
        foreach ($fields as $key => $value) {
            $label = $definitions[$key]['label'] ?? (string)$key;
            $unit = $definitions[$key]['unit'] ?? '';
            $context[] = [$label, (is_bool($value) ? ($value ? 'yes' : 'no') : (string)$value) . ($unit === '%' ? '%' : '')];
        }
        if ((string)($e['raw_event'] ?? '') !== '') {
            // Events the plugin raises itself (challenge.completed: "gamification.challenge") are not LMS events.
            $context[] = [strncmp((string)$e['raw_event'], 'gamification.', 13) === 0 ? 'Raised by' : 'LMS event', (string)$e['raw_event']];
        }

        $ruleRows = [];
        $rewards = [];
        $note = '';
        foreach ($this->parseDetail((string)$e['result_detail']) as $r) {
            $rule = $rules[$r['id']] ?? null;
            $outcome = $r['status'] === 'no_match' ? 'not_matched' : (str_starts_with($r['reason'], 'rule cannot run') || str_contains($r['reason'], 'disabled or removed') ? 'disabled' : 'matched');
            $ruleRows[] = [
                'name' => $rule !== null ? $rule->name : 'Rule #' . $r['id'] . ' (deleted)',
                'outcome' => $outcome,
                'conditions' => array_values(array_filter([self::RULE_OUTCOMES[$r['status']] ?? $r['status'], $r['reason'] !== '' ? ucfirst($r['reason']) : ''])),
            ];
            if ($r['xp'] > 0) {
                $rewards[] = '+' . number_format($r['xp']) . ' XP';
            }
            if ($r['badge']) {
                $name = $rule !== null && $rule->badgeId !== null ? ($badges[$rule->badgeId] ?? null) : null;
                $rewards[] = 'Badge: ' . ($name ?? 'awarded');
            }
            if ($note === '' && $r['reason'] !== '' && $r['status'] !== 'rewarded') {
                $note = ucfirst($r['reason']);
            }
        }
        $status = (string)$e['result'];
        [$viewStatus, $label] = self::RESULTS[$status] ?? [$status, ucfirst(str_replace('_', ' ', $status))];
        if ($ruleRows === [] && $note === '') {
            $note = (string)$e['result_detail'];
        }
        $deliveries = (int)($e['deliveries'] ?? 1);
        if ($deliveries > 1) {
            $note = 'Already rewarded - delivered ' . $deliveries . ' times since ' . substr((string)$e['first_delivery_at'], 0, 16);
        }

        $at = substr((string)$e['occurred_at'], 0, 16);
        $learner = $learners[$userId] ?? null;
        $name = $learner['name'] ?? 'User #' . $userId;
        return [
            'id' => $id,
            'reference' => $reference,
            'event' => $event,
            'category' => $known ? (string)EventRegistry::definition($event)['category'] : 'Other',
            'learner' => $name,
            'initials' => self::initials($name),
            'department' => $learner !== null ? $learner['username'] : '',
            'context' => $context,
            'rules' => $ruleRows,
            'result' => ['status' => $viewStatus, 'label' => $label, 'rewards' => $rewards, 'note' => $note],
            'tenant' => $tenant,
            'at' => $at,
            'raw' => [
                'event' => $event,
                'event_id' => $reference,
                'lms_event' => $e['raw_event'] ?? null,
                'occurred_at' => str_replace(' ', 'T', substr((string)$e['occurred_at'], 0, 19)),
                'tenant' => $tenant,
                'user' => ['id' => $userId],
                'source' => $payload['source'] ?? $e['source_ref'] ?? null,
                'occurrence' => $payload['occurrence'] ?? null,
                'fields' => $fields,
            ] + ($deliveries > 1 ? ['duplicate_deliveries' => $deliveries, 'first_delivery_at' => str_replace(' ', 'T', substr((string)$e['first_delivery_at'], 0, 19))] : []),
        ];
    }

    /**
     * RuleExecutionResult::summary() back into its parts:
     * "#12 rewarded +100 +badge; #13 no_match (score is 40)".
     *
     * @return list<array{id: int, status: string, reason: string, xp: int, badge: bool}>
     */
    private function parseDetail(string $detail): array
    {
        $out = [];
        foreach (preg_split('/; (?=#\d+ )/', $detail) ?: [] as $part) {
            if (preg_match('/^#(\d+) ([a-z_]+)(?: \((.*)\))?(?: \+(\d+))?( \+badge)?$/s', trim($part), $m)) {
                $out[] = ['id' => (int)$m[1], 'status' => $m[2], 'reason' => $m[3] ?? '', 'xp' => (int)($m[4] ?? 0), 'badge' => ($m[5] ?? '') !== ''];
            }
        }
        return $out;
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = '';
        foreach (array_slice(array_values(array_filter($parts)), 0, 2) as $p) {
            $letters .= mb_strtoupper(mb_substr($p, 0, 1));
        }
        return $letters !== '' ? $letters : '?';
    }
}
