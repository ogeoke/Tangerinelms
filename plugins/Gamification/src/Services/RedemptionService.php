<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\LmsSourceRepository;
use Plugin\Gamification\Repositories\RedemptionRepository;
use Plugin\Gamification\Repositories\RewardRepository;
use Plugin\Gamification\Repositories\ReservedPointsRepository;

/**
 * Points redemption (design: Docs/gamification-rewards-design.md).
 *
 * Points are held when a request is submitted and never touch xp_ledger,
 * xp_total, level or rank: the redemption row is the points transaction and
 * user_state.xp_spent_total is its cached sum (spendable = xp_total -
 * xp_spent_total). Reconciliation: xp_spent_total = SUM(points_cost) of
 * redemptions whose refunded_at IS NULL (pending .. fulfilled; fulfilled
 * stays counted). Rejecting or cancelling releases the points and the stock
 * exactly once: a guarded UPDATE (old status + refunded_at IS NULL in the
 * WHERE) must change one row before anything is released.
 *
 * Lock order everywhere: user_state, then rewards, then the redemption row.
 * A course reward's enrolment never runs here: approval queues a
 * reward_operations row in the same transaction and RewardOperationService
 * enrols after the commit.
 */
final class RedemptionService
{
    private Db $db;
    private RedemptionRepository $redemptions;
    private RewardRepository $rewards;
    private ReservedPointsRepository $users;
    /** @var callable(int, int): bool whether the learner is already enrolled in the course */
    private $isEnrolled;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    /** @var callable(int, int): bool|null the LMS enrolment call handed to RewardOperationService (null = Tangerine365's own) */
    private $enrol;

    public function __construct(Db $db, ?callable $isEnrolled = null, ?callable $clock = null, ?callable $enrol = null)
    {
        $this->enrol = $enrol;
        $this->db = $db;
        $this->redemptions = new RedemptionRepository($db);
        $this->rewards = new RewardRepository($db);
        $this->users = new ReservedPointsRepository($db);
        $this->isEnrolled = $isEnrolled ?? static fn(int $userId, int $courseId): bool => (new LmsSourceRepository($db))->enrollment($userId, $courseId) !== null;
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now');
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    /** A fresh idempotency UUID for one reward dialog (v4). */
    public static function newRequestUuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    public static function validUuid(string $uuid): bool
    {
        return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
    }

    /** @return array{xp_total: int, spent: int, spendable: int} */
    public function balance(int $userId): array
    {
        $row = $this->users->find($userId);
        $total = (int)($row['xp_total'] ?? 0);
        $spent = (int)($row['xp_spent_total'] ?? 0);
        return ['xp_total' => $total, 'spent' => $spent, 'spendable' => max(0, $total - $spent)];
    }

    /** @return array{ok: bool, spent: int, held: int} the cached total against the redemption rows */
    public function reconcile(int $userId): array
    {
        $spent = $this->balance($userId)['spent'];
        $held = $this->redemptions->heldPoints($userId);
        return ['ok' => $spent === $held, 'spent' => $spent, 'held' => $held];
    }

    /**
     * Why a learner can or cannot redeem a reward right now (also used to build the catalogue):
     * 'ok' | 'inactive' | 'not_started' | 'ended' | 'not_purchasable' | 'level' | 'out_of_stock' | 'limit' | 'insufficient'.
     */
    public function availability(array $reward, int $userId, array $balance, ?int $levelNumber, int $held): string
    {
        $now = ($this->clock)()->format('Y-m-d H:i:s');
        $elig = $reward['eligibility_json'] === null ? [] : (json_decode((string)$reward['eligibility_json'], true) ?: []);
        if ($reward['archived_at'] !== null || !(int)$reward['is_active']) {
            return 'inactive';
        }
        if ($reward['points_cost'] === null) {
            return 'not_purchasable';
        }
        if ($reward['available_from'] !== null && substr((string)$reward['available_from'], 0, 19) > $now) {
            return 'not_started';
        }
        if ($reward['available_until'] !== null && substr((string)$reward['available_until'], 0, 19) < $now) {
            return 'ended';
        }
        if (isset($elig['min_level']) && ($levelNumber ?? 0) < (int)$elig['min_level']) {
            return 'level';
        }
        if ($reward['stock_remaining'] !== null && (int)$reward['stock_remaining'] <= 0) {
            return 'out_of_stock';
        }
        if ($reward['max_per_learner'] !== null && $held >= (int)$reward['max_per_learner']) {
            return 'limit';
        }
        if ($balance['spendable'] < (int)$reward['points_cost']) {
            return 'insufficient';
        }
        return 'ok';
    }

    /**
     * Submits a request. The same $uuid again (a double click, a retry) returns
     * the existing redemption and charges nothing; another learner's or tenant's
     * UUID is refused.
     *
     * @return array{redemption: array, created: bool}
     */
    public function submit(int $userId, int $rewardId, string $uuid, ?string $learnerNote = null): array
    {
        if (!self::validUuid($uuid)) {
            throw CatalogException::invalid(['request' => 'Reload the page and try again.']);
        }
        $note = $learnerNote === null ? null : mb_substr(trim($learnerNote), 0, 255);
        if (!$this->users->ensure($userId)) {
            throw CatalogException::conflict('Your learner profile is not available here.');
        }
        $result = $this->db->transaction(function () use ($userId, $rewardId, $uuid, $note): array {
            $state = $this->users->lock($userId) ?? throw CatalogException::conflict('Your learner profile is not available here.');
            $reward = $this->rewards->lock($rewardId) ?? throw CatalogException::notFound('reward');
            $existing = $this->redemptions->findByUuid($uuid);
            if ($existing !== null) {
                return ['redemption' => $this->owned($existing, $userId), 'created' => false, 'queued' => false];
            }
            $balance = ['xp_total' => (int)$state['xp_total'], 'spent' => (int)$state['xp_spent_total'], 'spendable' => max(0, (int)$state['xp_total'] - (int)$state['xp_spent_total'])];
            $why = $this->availability($reward, $userId, $balance, $this->levelNumber($state['level_id']), $this->redemptions->heldCount($userId, $rewardId));
            if ($why !== 'ok') {
                throw CatalogException::conflict(self::refusal($why, $reward, $balance));
            }
            $cost = (int)$reward['points_cost'];
            $now = ($this->clock)();
            $id = $this->redemptions->insert([
                'request_uuid' => SqlValue::string($uuid, 36), 'reward_id' => SqlValue::int($rewardId), 'user_id' => SqlValue::int($userId),
                'status' => SqlValue::string(RewardStatus::PENDING, 24), 'points_cost' => SqlValue::int($cost),
                'requested_at' => SqlValue::dateTime($now), 'learner_note' => SqlValue::nullableString($note, 255),
            ] + $this->snapshotValues($reward));
            $this->users->adjust($userId, $cost);
            $this->rewards->adjustStock($rewardId, -1);
            $this->rewards->event('redemption', $id, null, RewardStatus::PENDING, 'learner', $userId, 'Points reserved: ' . $cost);
            $queued = false;
            if ($reward['reward_type'] === 'course' && (int)$reward['auto_approve']) {
                $queued = $this->approveLocked($id, null, 'system', $now);
            }
            return ['redemption' => $this->redemptions->find($id), 'created' => true, 'queued' => $queued];
        });
        $this->afterCommit($result);
        return ['redemption' => $result['redemption'], 'created' => $result['created']];
    }

    /** The learner cancels their own request, only while it is pending. */
    public function cancelOwn(int $userId, int $redemptionId): array
    {
        $row = $this->redemptions->find($redemptionId);
        if ($row === null || (int)$row['user_id'] !== $userId) {
            throw CatalogException::notFound('request');
        }
        return $this->release($redemptionId, RewardStatus::CANCELLED, 'learner', $userId, 'Cancelled by the learner');
    }

    public function approve(int $redemptionId, int $actorId): array
    {
        $queued = false;
        $row = $this->db->transaction(function () use ($redemptionId, $actorId, &$queued): array {
            $d = $this->lockInOrder($redemptionId);
            if (!RewardStatus::redemptionAllows((string)$d['status'], RewardStatus::APPROVED, 'admin')) {
                throw CatalogException::conflict('That request can no longer be approved.');
            }
            $queued = $this->approveLocked($redemptionId, $actorId, 'admin', ($this->clock)());
            return $this->redemptions->find($redemptionId);
        });
        $this->afterCommit(['redemption' => $row, 'queued' => $queued]);
        return $this->redemptions->find($redemptionId);
    }

    public function markReady(int $redemptionId, int $actorId): array
    {
        return $this->simple($redemptionId, RewardStatus::READY, $actorId);
    }

    public function fulfil(int $redemptionId, int $actorId): array
    {
        return $this->simple($redemptionId, RewardStatus::FULFILLED, $actorId);
    }

    public function reject(int $redemptionId, int $actorId, string $reason): array
    {
        return $this->release($redemptionId, RewardStatus::REJECTED, 'admin', $actorId, $reason);
    }

    public function cancel(int $redemptionId, int $actorId, string $reason): array
    {
        return $this->release($redemptionId, RewardStatus::CANCELLED, 'admin', $actorId, $reason);
    }

    // ------------------------------------------------------------------ internals

    /** Physical / custom: approved|ready -> ready|fulfilled by an admin (a course reward is fulfilled by its enrolment). */
    private function simple(int $id, string $to, int $actorId): array
    {
        return $this->db->transaction(function () use ($id, $to, $actorId): array {
            $d = $this->lockInOrder($id);
            if ($d['snap_type'] === 'course') {
                throw CatalogException::conflict('A course reward is fulfilled automatically when the learner is enrolled.');
            }
            if (!RewardStatus::redemptionAllows((string)$d['status'], $to, 'admin')) {
                throw CatalogException::conflict('That request cannot move to "' . RewardStatus::label($to) . '" from "' . RewardStatus::label((string)$d['status']) . '".');
            }
            $now = SqlValue::dateTime(($this->clock)());
            $extra = $to === RewardStatus::FULFILLED ? ['fulfilled_at' => $now, 'fulfilled_by' => SqlValue::int($actorId)] : ['decided_at' => $now, 'decided_by' => SqlValue::int($actorId)];
            if ($this->redemptions->transition($id, [(string)$d['status']], $to, $extra, true) !== 1) {
                throw CatalogException::conflict('That request was just changed by someone else. Reload and try again.');
            }
            $this->rewards->event('redemption', $id, (string)$d['status'], $to, 'admin', $actorId);
            return $this->redemptions->find($id);
        });
    }

    /**
     * Reject / cancel: releases the points and the stock exactly once.
     * A course reward whose enrolment is queued, running or done is refused;
     * one whose enrolment FAILED is first checked against the LMS - if the
     * learner is in fact enrolled it completes as fulfilled instead of refunding.
     */
    private function release(int $id, string $to, string $actorKind, int $actorId, string $reason): array
    {
        $reason = trim($reason);
        if ($actorKind === 'admin' && $reason === '') {
            throw CatalogException::invalid(['reason' => 'Give a reason; the learner can see it.']);
        }
        $result = $this->db->transaction(function () use ($id, $to, $actorKind, $actorId, $reason): array {
            $d = $this->lockInOrder($id);
            if ($actorKind === 'learner' && (int)$d['user_id'] !== $actorId) {
                throw CatalogException::notFound('request');
            }
            if (!RewardStatus::redemptionAllows((string)$d['status'], $to, $actorKind)) {
                throw CatalogException::conflict('That request can no longer be ' . ($to === RewardStatus::REJECTED ? 'rejected' : 'cancelled') . '.');
            }
            $op = $this->redemptions->lockOperation($id);
            if ($op !== null) {
                if ($op['status'] !== 'failed') {
                    throw CatalogException::conflict('The course enrolment for this request is in progress or already done, so it can\'t be refunded. Try again in a moment.');
                }
                if (($this->isEnrolled)((int)$d['user_id'], (int)$d['snap_course_id'])) {
                    $now = SqlValue::dateTime(($this->clock)());
                    $this->redemptions->updateOperation((int)$op['id'], ['failed'], ['status' => SqlValue::string('done', 16), 'done_at' => $now]);
                    $this->redemptions->transition($id, [RewardStatus::APPROVED], RewardStatus::FULFILLED, ['enrolled_at' => $now, 'fulfilled_at' => $now], true);
                    $this->rewards->event('redemption', $id, RewardStatus::APPROVED, RewardStatus::FULFILLED, 'system', null, 'Learner already enrolled; completed instead of refunding');
                    return ['redemption' => $this->redemptions->find($id), 'released' => false];
                }
            }
            $now = SqlValue::dateTime(($this->clock)());
            $set = ['refunded_at' => $now, 'decided_at' => $now, 'decided_by' => SqlValue::nullableInt($actorKind === 'admin' ? $actorId : null), 'admin_note' => SqlValue::nullableString($actorKind === 'admin' ? mb_substr($reason, 0, 500) : null, 500)];
            if ($this->redemptions->transition($id, RewardStatus::REDEMPTION_RELEASABLE, $to, $set, true) !== 1) {
                throw CatalogException::conflict('That request was just changed. Reload and try again.');
            }
            $this->users->adjust((int)$d['user_id'], -(int)$d['points_cost']);
            if ($this->rewards->find((int)$d['reward_id']) !== null) {
                $this->rewards->adjustStock((int)$d['reward_id'], 1);
            }
            $this->rewards->event('redemption', $id, (string)$d['status'], $to, $actorKind, $actorId, 'Points released: ' . (int)$d['points_cost'] . ($reason !== '' ? '. ' . $reason : ''));
            return ['redemption' => $this->redemptions->find($id), 'released' => true, 'stockReleased' => (int)$d['reward_id']];
        });
        if (!empty($result['stockReleased'])) {
            // A unit is back in stock: waiting gift awards of this reward may now be allocated (own transaction).
            (new GiftAwardService($this->db))->allocateWaiting((int)$result['stockReleased']);
        }
        return $result['redemption'];
    }

    /** Locks user_state, the reward, then the redemption (the global lock order) and returns the redemption. */
    private function lockInOrder(int $id): array
    {
        $peek = $this->redemptions->find($id) ?? throw CatalogException::notFound('request');
        $this->users->lock((int)$peek['user_id']);
        $this->rewards->lock((int)$peek['reward_id']);
        return $this->redemptions->lock($id) ?? throw CatalogException::notFound('request');
    }

    /** pending -> approved (in the caller's transaction); queues the enrolment for a course reward. Returns whether an operation was queued. */
    private function approveLocked(int $id, ?int $actorId, string $actorKind, \DateTimeImmutable $now): bool
    {
        $d = $this->redemptions->find($id);
        $values = ['decided_at' => SqlValue::dateTime($now), 'decided_by' => SqlValue::nullableInt($actorId)];
        if ($this->redemptions->transition($id, [RewardStatus::PENDING], RewardStatus::APPROVED, $values, true) !== 1) {
            throw CatalogException::conflict('That request can no longer be approved.');
        }
        $this->rewards->event('redemption', $id, RewardStatus::PENDING, RewardStatus::APPROVED, $actorKind, $actorId);
        if ($d['snap_type'] === 'course') {
            $uuid = (string)$d['request_uuid'];
            return $this->redemptions->addOperation($id, 'enroll:' . $uuid, $now);
        }
        return false;
    }

    private function afterCommit(array $result): void
    {
        if (!empty($result['queued']) && !empty($result['redemption'])) {
            (new RewardOperationService($this->db, $this->enrol, $this->clock))->attempt((int)$result['redemption']['id']);
        }
    }

    private function owned(array $row, int $userId): array
    {
        if ((int)$row['user_id'] !== $userId) {
            throw CatalogException::conflict('This request does not belong to you.');
        }
        return $row;
    }

    private function levelNumber($levelId): ?int
    {
        if ($levelId === null) {
            return null;
        }
        $n = $this->db->scalar('SELECT l.level_number FROM {levels} l WHERE {tenant:l} AND l.id = :id', ['id' => (int)$levelId]);
        return $n === null ? null : (int)$n;
    }

    private function snapshotValues(array $reward): array
    {
        $s = RewardCatalogService::snapshot($reward);
        return [
            'snap_type' => SqlValue::string($s['snap_type'], 16), 'snap_name' => SqlValue::string($s['snap_name'], 150),
            'snap_description' => SqlValue::nullableString($s['snap_description'], 1000), 'snap_image_path' => SqlValue::nullableString($s['snap_image_path'], 255),
            'snap_image_hash' => SqlValue::nullableString($s['snap_image_hash'], 16), 'snap_instructions' => SqlValue::nullableString($s['snap_instructions'], 1000),
            'snap_course_id' => SqlValue::nullableInt($s['snap_course_id']),
        ];
    }

    /** Learner-facing reason text. */
    public static function refusal(string $why, array $reward, array $balance): string
    {
        return [
            'inactive' => 'This reward is not available.', 'not_purchasable' => 'This reward is earned in a challenge and can\'t be redeemed with points.',
            'not_started' => 'This reward is not available yet.', 'ended' => 'This reward is no longer available.',
            'level' => 'You haven\'t reached the level needed for this reward.', 'out_of_stock' => 'This reward is out of stock.',
            'limit' => 'You have reached the limit for this reward.',
            'insufficient' => 'You need ' . number_format((int)$reward['points_cost']) . ' points; you currently have ' . number_format($balance['spendable']) . ' available.',
        ][$why] ?? 'This reward can\'t be redeemed right now.';
    }
}
