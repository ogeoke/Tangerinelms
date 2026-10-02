<?php

namespace Plugin\Gamification\Rules;

/**
 * What RuleEngine did with one NormalizedEvent - for the event log, tests
 * and (later) admin inspection. Reasons are safe to show; database errors
 * are never included (they are logged server-side).
 *
 * Per rule, status is one of:
 *   rewarded   XP (and the badge, if any) was awarded
 *   duplicate  this occurrence was already rewarded by this rule
 *   no_match   a condition did not hold
 *   skipped    frequency limit, cooldown, or the event cannot apply
 *   failed     an unexpected error; nothing of this rule was written
 */
final class RuleExecutionResult
{
    public const REWARDED = 'rewarded';
    public const DUPLICATE = 'duplicate';
    public const NO_MATCH = 'no_match';
    public const SKIPPED = 'skipped';
    public const FAILED = 'failed';

    public string $event;
    public string $identity;
    public int $userId;
    /** Overall: rewarded | duplicate | no_match | no_rules | skipped | failed | rejected */
    public string $status = 'no_rules';
    public ?string $reason = null;
    public int $rulesEvaluated = 0;
    public int $rulesMatched = 0;
    public int $xpApplied = 0;
    /** @var array<int, array{rule_id: int, rule: string, status: string, reason: ?string, xp: int, ledger_id: ?int, badge: ?string}> */
    public array $rules = [];
    public ?int $logId = null;

    public function __construct(string $event, string $identity, int $userId)
    {
        $this->event = $event;
        $this->identity = $identity;
        $this->userId = $userId;
    }

    public function add(Rule $rule, string $status, ?string $reason = null, int $xp = 0, ?int $ledgerId = null, ?string $badge = null): void
    {
        $this->rules[] = ['rule_id' => $rule->id, 'rule' => $rule->name, 'status' => $status, 'reason' => $reason, 'xp' => $xp, 'ledger_id' => $ledgerId, 'badge' => $badge];
        if ($status !== self::NO_MATCH) {
            $this->rulesMatched++;
        }
        $this->xpApplied += $xp;
    }

    /** Overall status: the "best" outcome across rules. */
    public function finish(): void
    {
        if ($this->status === 'rejected') {
            return;
        }
        $statuses = array_column($this->rules, 'status');
        foreach ([self::REWARDED, self::FAILED, self::DUPLICATE, self::SKIPPED, self::NO_MATCH] as $s) {
            if (in_array($s, $statuses, true)) {
                $this->status = $s;
                return;
            }
        }
        $this->status = 'no_rules';
    }

    /** @return array<int, array> per-rule outcomes with the given status */
    public function withStatus(string $status): array
    {
        return array_values(array_filter($this->rules, static fn($r) => $r['status'] === $status));
    }

    public function summary(): string
    {
        if ($this->rules === []) {
            return $this->reason ?? 'No active rule for this event.';
        }
        return implode('; ', array_map(static fn($r) => '#' . $r['rule_id'] . ' ' . $r['status'] . ($r['reason'] ? ' (' . $r['reason'] . ')' : '') . ($r['xp'] ? ' +' . $r['xp'] : '') . ($r['status'] === self::REWARDED && $r['badge'] === 'granted' ? ' +badge' : ''), $this->rules));
    }
}
