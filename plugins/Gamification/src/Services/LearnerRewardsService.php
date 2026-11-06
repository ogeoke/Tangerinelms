<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Admin\RulePresenter;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\LevelRepository;
use Plugin\Gamification\Repositories\RedemptionRepository;
use Plugin\Gamification\Repositories\RewardRepository;
use Plugin\Gamification\Repositories\ReservedPointsRepository;

/**
 * What a learner sees about rewards (view models only, nothing is changed here):
 * the points catalogue with the learner's balance and whether each reward can be
 * redeemed right now (and why not), their redemption history, the gifts they
 * earned in challenges, and the "How it works" guide built from the tenant's real
 * configuration (active XP rules, badge criteria, the level ladder).
 * Internal administrative data (stock counts of other learners, audit notes) never
 * reaches these models; a reject / cancel reason typed for the learner does.
 */
final class LearnerRewardsService
{
    private Db $db;
    private TerminologyService $terms;
    private RedemptionService $redemptions;

    public function __construct(Db $db, TerminologyService $terms, ?RedemptionService $redemptions = null)
    {
        $this->db = $db;
        $this->terms = $terms;
        $this->redemptions = $redemptions ?? new RedemptionService($db);
    }

    /**
     * The learner's points summary, from the authoritative backend values: available = xp_total - xp_spent_total
     * (RedemptionService::balance), reserved = held on requests still open, spent = fulfilled requests (permanently),
     * earned = lifetime XP earned. Rejected and cancelled requests are in none of them: their points are released.
     *
     * @return array{available: int, reserved: int, spent: int, earned: int, available_label: string}
     */
    public function summary(int $userId): array
    {
        $balance = $this->redemptions->balance($userId);
        $state = (new ReservedPointsRepository($this->db))->find($userId);
        $held = (new RedemptionRepository($this->db))->pointsBreakdown($userId);
        return [
            'available' => $balance['spendable'], 'reserved' => $held['reserved'], 'spent' => $held['spent'], 'earned' => (int)($state['xp_earned_total'] ?? 0),
            'available_label' => $this->terms->formatXp($balance['spendable']),
        ];
    }

    /** @return array{balance: array, rewards: list<array>} */
    public function catalogue(int $userId): array
    {
        $balance = $this->redemptions->balance($userId);
        $state = (new ReservedPointsRepository($this->db))->find($userId);
        $levelNumber = $state !== null && $state['level_id'] !== null
            ? ($this->db->scalar('SELECT l.level_number FROM {levels} l WHERE {tenant:l} AND l.id = :id', ['id' => (int)$state['level_id']]))
            : null;
        $repo = new RedemptionRepository($this->db);
        $cards = [];
        foreach ((new RewardRepository($this->db))->all() as $r) {
            if (!(int)$r['is_active'] || $r['points_cost'] === null) {
                continue; // inactive, archived and challenge-only rewards are not in the points catalogue
            }
            $why = $this->redemptions->availability($r, $userId, $balance, $levelNumber === null ? null : (int)$levelNumber, $repo->heldCount($userId, (int)$r['id']));
            $elig = $r['eligibility_json'] === null ? [] : (json_decode((string)$r['eligibility_json'], true) ?: []);
            $cost = (int)$r['points_cost'];
            $cards[] = [
                'id' => (int)$r['id'], 'name' => (string)$r['name'], 'description' => (string)($r['description'] ?? ''), 'type' => $r['reward_type'],
                'type_label' => RewardCatalogService::TYPES[$r['reward_type']] ?? (string)$r['reward_type'],
                'points' => $cost, 'points_label' => $this->terms->formatXp($cost), 'points_short' => number_format($cost) . ' ' . $this->terms->xpPlural(),
                'image' => RewardImageRoute::reward('lms', (int)$r['id'], $r['image_hash'], $r['image_path'] !== null),
                'instructions' => (string)($r['instructions'] ?? ''),
                'stock_left' => $r['stock_remaining'] === null ? null : (int)$r['stock_remaining'],
                'stock_label' => $r['stock_remaining'] === null ? 'Unlimited' : ((int)$r['stock_remaining'] > 0 ? (int)$r['stock_remaining'] . ' left' : 'Out of stock'),
                'min_level' => isset($elig['min_level']) ? (int)$elig['min_level'] : null,
                'from' => $r['available_from'] === null ? null : date('j M Y', strtotime((string)$r['available_from'])),
                'until' => $r['available_until'] === null ? null : date('j M Y', strtotime((string)$r['available_until'])),
                'limit' => $r['max_per_learner'] === null ? null : (int)$r['max_per_learner'],
                'criteria' => self::criteria($r),
                'state' => $why, 'can_redeem' => $why === 'ok',
                'reason' => $why === 'ok' ? '' : RedemptionService::refusal($why, $r, $balance),
                'short_by' => max(0, $cost - $balance['spendable']),
                'after_label' => $this->terms->formatXp(max(0, $balance['spendable'] - $cost)),
                'confirm_note' => $r['reward_type'] === 'course'
                    ? ((int)$r['auto_approve'] ? 'Your points are reserved now and you are enrolled in the course right away.' : 'Your points are reserved now. An administrator approves course rewards, and you are enrolled once it is approved.')
                    : 'Your points are reserved now. An administrator reviews the request, and the points are only spent when it is fulfilled. If it is rejected or cancelled they come back.',
                'uuid' => RedemptionService::newRequestUuid(),
            ];
        }
        return ['balance' => $balance + ['label' => $this->terms->formatXp($balance['spendable'])], 'rewards' => $cards];
    }

    /** @return list<array> the learner's redemptions, newest first, each with its status history */
    public function history(int $userId): array
    {
        $rows = (new RedemptionRepository($this->db))->forUser($userId);
        $events = (new RewardRepository($this->db))->eventsFor('redemption', array_map(static fn($d) => (int)$d['id'], $rows));
        $out = [];
        foreach ($rows as $d) {
            $s = (string)$d['status'];
            $course = $d['snap_type'] === 'course';
            $out[] = [
                'id' => (int)$d['id'], 'name' => (string)$d['snap_name'], 'description' => (string)($d['snap_description'] ?? ''), 'type' => $d['snap_type'],
                'type_label' => RewardCatalogService::TYPES[$d['snap_type']] ?? (string)$d['snap_type'],
                'image' => RewardImageRoute::redemption('lms', (int)$d['id'], $d['snap_image_hash'], $d['snap_image_path'] !== null),
                'points' => (int)$d['points_cost'], 'points_label' => $this->terms->formatXp((int)$d['points_cost']), 'released' => $d['refunded_at'] !== null,
                'points_state' => $d['refunded_at'] !== null ? 'Returned to you' : ($s === RewardStatus::FULFILLED ? 'Spent' : 'Reserved'),
                'status' => $s, 'status_label' => RewardStatus::label($s),
                'status_help' => self::redemptionHelp($s, $course),
                'requested' => date('j M Y', strtotime((string)$d['requested_at'])), 'requested_time' => date('H:i', strtotime((string)$d['requested_at'])),
                'instructions' => in_array($s, [RewardStatus::PENDING, RewardStatus::APPROVED, RewardStatus::READY, RewardStatus::FULFILLED], true) ? (string)($d['snap_instructions'] ?? '') : '',
                'message' => in_array($s, [RewardStatus::REJECTED, RewardStatus::CANCELLED], true) ? (string)($d['admin_note'] ?? '') : '',
                'learner_note' => (string)($d['learner_note'] ?? ''),
                'can_cancel' => $s === RewardStatus::PENDING,
                'timeline' => self::timeline($events[(int)$d['id']] ?? []),
            ];
        }
        return $out;
    }

    /** @return list<array> gifts earned in challenges (separate from points redemptions; no points involved) */
    public function gifts(int $userId): array
    {
        $rows = (new RedemptionRepository($this->db))->awardsForUser($userId);
        $events = (new RewardRepository($this->db))->eventsFor('gift_award', array_map(static fn($g) => (int)$g['id'], $rows));
        $out = [];
        foreach ($rows as $g) {
            $s = (string)$g['status'];
            $out[] = [
                'id' => (int)$g['id'], 'challenge' => (string)($g['snap_challenge_title'] ?? ''), 'name' => (string)$g['snap_name'], 'description' => (string)($g['snap_description'] ?? ''),
                'type_label' => RewardCatalogService::TYPES[$g['snap_type']] ?? (string)$g['snap_type'],
                'image' => RewardImageRoute::award('lms', (int)$g['id'], $g['snap_image_hash'], $g['snap_image_path'] !== null),
                'status' => $s, 'status_label' => RewardStatus::label($s),
                'status_help' => [
                    RewardStatus::AWAITING_STOCK => 'You\'ve qualified for this gift and are waiting for stock.',
                    RewardStatus::QUALIFIED => 'You\'ve qualified for this gift. You\'ll be told when it is ready for collection.',
                    RewardStatus::READY => 'Your gift is ready for collection.',
                    RewardStatus::FULFILLED => 'You have received this gift.',
                    RewardStatus::CANCELLED => 'This award was cancelled.',
                ][$s] ?? '',
                'instructions' => $s === RewardStatus::CANCELLED ? '' : (string)($g['snap_instructions'] ?? ''),
                'awarded' => date('j M Y', strtotime((string)$g['qualified_at'])), 'awarded_time' => date('H:i', strtotime((string)$g['qualified_at'])),
                'timeline' => self::timeline($events[(int)$g['id']] ?? []),
            ];
        }
        return $out;
    }

    private static function redemptionHelp(string $status, bool $course): string
    {
        return [
            RewardStatus::PENDING => 'Waiting for an administrator to review your request. You can cancel it until then.',
            RewardStatus::APPROVED => $course ? 'Approved. You are being enrolled in the course.' : 'Approved. You\'ll be told when it is ready for collection.',
            RewardStatus::READY => 'Your reward is ready for collection.',
            RewardStatus::FULFILLED => $course ? 'You are enrolled in the course.' : 'You have received this reward.',
            RewardStatus::REJECTED => 'This request was rejected and your points were returned.',
            RewardStatus::CANCELLED => 'This request was cancelled and your points were returned.',
        ][$status] ?? '';
    }

    /** The learner's view of a status history: what happened and when. @return list<array{label: string, when: string, note: string}> */
    private static function timeline(array $events): array
    {
        return array_map(static fn(array $e): array => [
            'label' => RewardStatus::label((string)$e['to_status']),
            'when' => date('j M Y, H:i', strtotime((string)$e['created_at'])),
            'note' => (string)($e['note'] ?? ''),
        ], $events);
    }

    /**
     * The "How it works" page, from live configuration only.
     *
     * @return array{points: list<array>, badges: list<array>, levels: array, rewards: array}
     */
    public function guide(int $userId, LearnerCatalogService $learner, BadgeCatalogService $badgeCatalog, RuleCatalogService $rules): array
    {
        $points = [];
        foreach ($rules->catalog() as $rule) {
            if (!$rule->active || $rule->invalid !== null || $rule->xp <= 0) {
                continue; // disabled, broken and badge-only rules are not a way to earn points
            }
            $event = EventRegistry::has($rule->event) ? EventRegistry::definition($rule->event) : null;
            $conditions = RulePresenter::conditionsText($rule);
            $points[] = [
                'name' => $rule->name, 'description' => (string)($rule->description ?? ''), 'icon' => (string)($event['icon'] ?? 'sparkles'),
                'what' => ($event['label'] ?? $rule->event) . ($conditions !== '' ? ' (' . $conditions . ')' : ''),
                'amount' => $rule->xp, 'amount_label' => '+' . $this->terms->formatXp($rule->xp),
                'conditions' => $conditions, 'limits' => RulePresenter::frequencyText($rule),
            ];
        }
        $achievements = [];
        foreach ($learner->achievements($userId) as $a) {
            $achievements[(int)$a['id']] = $a;
        }
        $byBadge = [];
        foreach ((new AchievementRepository($this->db))->all() as $a) {
            if ($a['badge_id'] !== null && $a['active'] && isset($achievements[(int)$a['id']])) {
                $byBadge[(int)$a['badge_id']][] = $achievements[(int)$a['id']];
            }
        }
        $badges = [];
        foreach ($learner->badgeGallery($userId, $this->terms)['badges'] as $b) {
            $manual = str_starts_with((string)$b['requirement'], 'Awarded manually');
            $progress = null;
            foreach ($byBadge[(int)$b['id']] ?? [] as $a) {
                if ($a['state'] !== 'earned' && $a['tracked']) {
                    $progress = ['current' => (int)$a['current'], 'target' => (int)$a['target'], 'percent' => (int)floor($a['current'] * 100 / max(1, $a['target']))];
                    break;
                }
            }
            $badges[] = ['id' => $b['id'], 'name' => $b['name'], 'description' => $b['description'], 'requirement' => $b['requirement'], 'icon' => $b['icon'], 'tone' => $b['tone'],
                'artwork_url' => $b['artwork_url'], 'earned' => $b['earned'], 'manual' => $manual, 'progress' => $b['earned'] ? null : $progress];
        }
        $level = $learner->level($userId);
        // Completed / current / upcoming come from where the learner's XP stands on the configured ladder.
        $currentNumber = $level['level'] === null ? 0 : (int)$level['level']['number'];
        $ladder = array_map(fn(array $l): array => [
            'number' => (int)$l['level_number'], 'name' => (string)$l['name'], 'min_xp' => (int)$l['min_xp'], 'min_label' => $this->terms->formatXp((int)$l['min_xp']),
            'current' => $currentNumber === (int)$l['level_number'],
            'state' => (int)$l['level_number'] < $currentNumber ? 'completed' : ((int)$l['level_number'] === $currentNumber ? 'current' : 'upcoming'),
        ], (new LevelRepository($this->db))->activeLadder());
        $redeemable = 0;
        foreach ((new RewardRepository($this->db))->all() as $r) {
            $redeemable += (int)$r['is_active'] && $r['points_cost'] !== null ? 1 : 0;
        }
        $giftChallenges = (int)$this->db->scalar('SELECT COUNT(*) FROM {challenges} c WHERE {tenant:c} AND c.reward_id IS NOT NULL AND c.status = :s AND c.archived_at IS NULL', ['s' => 'active']);
        return [
            'points' => $points, 'badges' => $badges,
            'levels' => ['ladder' => $ladder, 'current' => $level['level'], 'next' => $level['next'], 'percent' => $level['percent'], 'remaining_label' => $this->terms->formatXp(max(0, (int)$level['remaining'])), 'xp_label' => $this->terms->formatXp((int)$level['xp'])],
            'rewards' => ['redeemable' => $redeemable, 'gift_challenges' => $giftChallenges],
        ];
    }

    private static function criteria(array $r): array
    {
        $out = [];
        $elig = $r['eligibility_json'] === null ? [] : (json_decode((string)$r['eligibility_json'], true) ?: []);
        if (isset($elig['min_level'])) {
            $out[] = 'Level ' . (int)$elig['min_level'] . ' or higher';
        }
        if ($r['available_from'] !== null) {
            $out[] = 'Available from ' . date('j M Y', strtotime((string)$r['available_from']));
        }
        if ($r['available_until'] !== null) {
            $out[] = 'Available until ' . date('j M Y', strtotime((string)$r['available_until']));
        }
        if ($r['max_per_learner'] !== null) {
            $out[] = 'Limit of ' . (int)$r['max_per_learner'] . ' per learner';
        }
        if ($r['reward_type'] === 'course') {
            $out[] = 'An administrator approves course rewards' . ((int)$r['auto_approve'] ? ' automatically' : '');
        }
        return $out;
    }
}
