<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Repositories\RedemptionRepository;
use Plugin\Gamification\Repositories\RewardRepository;
use Plugin\Gamification\Repositories\RewardWorkerRepository;

/**
 * Gifts earned by completing a challenge (no points are involved). One award
 * per learner and challenge (unique key); who qualifies is decided only by the
 * existing challenge completion and max_winners, which also assigned the
 * winner rank copied here.
 *
 * award(): lock the reward row, insert the award (a redelivered completion
 * finds it and does nothing) and take one unit of stock - or, with none
 * left, keep the award as awaiting_stock. allocateWaiting() (cron, stock
 * edit, a released unit, an admin button) hands out freed stock to waiting
 * awards in qualified_at, winner_rank, id order, each in one transaction with
 * the reward lock, so stock and status change atomically and stock never goes
 * below zero. Lock order: reward row, then the award row.
 */
final class GiftAwardService
{
    public const BATCH = 200;

    private Db $db;
    private RedemptionRepository $awards;
    private RewardRepository $rewards;

    public function __construct(Db $db)
    {
        $this->db = $db;
        $this->awards = new RedemptionRepository($db);
        $this->rewards = new RewardRepository($db);
    }

    /**
     * Records the gift for a learner who completed a challenge. Idempotent.
     *
     * @return array|null the award row, or null when the challenge has no gift
     */
    public function award(int $challengeId, int $userId, ?int $winnerRank): ?array
    {
        $challenge = $this->db->selectOne('SELECT c.id, c.title, c.reward_id, c.config_json FROM {challenges} c WHERE {tenant:c} AND c.id = :id', ['id' => $challengeId]);
        if ($challenge === null || $challenge['reward_id'] === null) {
            return null;
        }
        return $this->db->transaction(function () use ($challenge, $challengeId, $userId, $winnerRank): ?array {
            $reward = $this->rewards->lock((int)$challenge['reward_id']);
            if ($reward === null) {
                return null;
            }
            if (($existing = $this->awards->awardFor($challengeId, $userId)) !== null) {
                return $existing;
            }
            $s = RewardCatalogService::snapshot($reward);
            $override = trim((string)(json_decode((string)($challenge['config_json'] ?? ''), true)['gift_instructions'] ?? ''));
            if ($override !== '') {
                $s['snap_instructions'] = mb_substr($override, 0, 1000); // the challenge's own collection / delivery text wins over the catalogue default
            }
            $hasStock = $reward['stock_remaining'] === null || (int)$reward['stock_remaining'] > 0;
            $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
            $id = $this->awards->insertAward([
                'challenge_id' => SqlValue::int($challengeId), 'user_id' => SqlValue::int($userId), 'reward_id' => SqlValue::int((int)$reward['id']),
                'status' => SqlValue::string($hasStock ? RewardStatus::QUALIFIED : RewardStatus::AWAITING_STOCK, 24), 'winner_rank' => SqlValue::nullableInt($winnerRank),
                'stock_held' => SqlValue::int($hasStock ? 1 : 0), 'qualified_at' => $now, 'allocated_at' => $hasStock ? $now : SqlValue::null(),
                'snap_challenge_title' => SqlValue::string(mb_substr((string)$challenge['title'], 0, 150), 150),
                'snap_type' => SqlValue::string($s['snap_type'], 16), 'snap_name' => SqlValue::string($s['snap_name'], 150),
                'snap_description' => SqlValue::nullableString($s['snap_description'], 1000), 'snap_image_path' => SqlValue::nullableString($s['snap_image_path'], 255),
                'snap_image_hash' => SqlValue::nullableString($s['snap_image_hash'], 16), 'snap_instructions' => SqlValue::nullableString($s['snap_instructions'], 1000),
                'snap_course_id' => SqlValue::nullableInt($s['snap_course_id']),
            ]);
            if ($id === null) {
                return $this->awards->awardFor($challengeId, $userId);
            }
            if ($hasStock) {
                $this->rewards->adjustStock((int)$reward['id'], -1);
            }
            $this->rewards->event('gift_award', $id, null, $hasStock ? RewardStatus::QUALIFIED : RewardStatus::AWAITING_STOCK, 'system', null, 'Challenge completed' . ($winnerRank !== null ? ', rank ' . $winnerRank : ''));
            return $this->awards->award($id);
        });
    }

    /**
     * Gives free stock to waiting awards of one reward, oldest qualifier first. Safe to run concurrently
     * and repeatedly. @return int awards allocated
     */
    public function allocateWaiting(int $rewardId): int
    {
        return (int)$this->db->transaction(function () use ($rewardId): int {
            $reward = $this->rewards->lock($rewardId);
            if ($reward === null || $reward['archived_at'] !== null) {
                return 0;
            }
            $stock = $reward['stock_remaining'];
            $limit = $stock === null ? self::BATCH : min(self::BATCH, (int)$stock);
            if ($limit <= 0) {
                return 0;
            }
            $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
            $done = 0;
            foreach ($this->awards->waiting($rewardId, $limit) as $a) {
                if ($this->awards->transitionAward((int)$a['id'], [RewardStatus::AWAITING_STOCK], RewardStatus::QUALIFIED, ['stock_held' => SqlValue::int(1), 'allocated_at' => $now]) !== 1) {
                    continue;
                }
                $this->rewards->adjustStock($rewardId, -1);
                $this->rewards->event('gift_award', (int)$a['id'], RewardStatus::AWAITING_STOCK, RewardStatus::QUALIFIED, 'system', null, 'Stock allocated, rank ' . ($a['winner_rank'] ?? '-'));
                $done++;
            }
            return $done;
        });
    }

    /** Cron: allocates for every tenant's rewards that have waiting awards and stock. @return int awards allocated */
    public static function allocateDue(Db $system, int $limit = 50): int
    {
        $n = 0;
        foreach ((new RewardWorkerRepository($system))->rewardsWithWaiting($limit) as $row) {
            try {
                $db = $system->withScope(TenantScope::forTenant($row['tenant_id'] === null ? null : (int)$row['tenant_id']));
                $n += (new self($db))->allocateWaiting((int)$row['id']);
            } catch (\Throwable $e) {
                error_log('[Gamification] Gift allocation failed: ' . get_class($e) . ': ' . $e->getMessage());
            }
        }
        return $n;
    }

    public function markReady(int $awardId, int $actorId): array
    {
        return $this->move($awardId, RewardStatus::READY, $actorId);
    }

    public function fulfil(int $awardId, int $actorId): array
    {
        return $this->move($awardId, RewardStatus::FULFILLED, $actorId);
    }

    /** Admin cancel: a held unit of stock goes back and the next waiting award may take it. */
    public function cancel(int $awardId, int $actorId, string $reason): array
    {
        if (trim($reason) === '') {
            throw CatalogException::invalid(['reason' => 'Give a reason.']);
        }
        $row = $this->move($awardId, RewardStatus::CANCELLED, $actorId, $reason);
        $this->allocateWaiting((int)$row['reward_id']);
        return $this->awards->award($awardId);
    }

    private function move(int $awardId, string $to, int $actorId, ?string $note = null): array
    {
        return $this->db->transaction(function () use ($awardId, $to, $actorId, $note): array {
            $peek = $this->awards->award($awardId) ?? throw CatalogException::notFound('award');
            $this->rewards->lock((int)$peek['reward_id']);
            $a = $this->awards->lockAward($awardId) ?? throw CatalogException::notFound('award');
            if (!RewardStatus::giftAllows((string)$a['status'], $to, 'admin')) {
                throw CatalogException::conflict('That award cannot move to "' . RewardStatus::label($to) . '" from "' . RewardStatus::label((string)$a['status']) . '".');
            }
            $extra = [];
            $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
            if ($to === RewardStatus::FULFILLED) {
                $extra = ['fulfilled_at' => $now, 'fulfilled_by' => SqlValue::int($actorId)];
            }
            if ($to === RewardStatus::CANCELLED) {
                $extra = ['stock_held' => SqlValue::int(0), 'admin_note' => SqlValue::nullableString($note === null ? null : mb_substr($note, 0, 500), 500)];
            }
            if ($this->awards->transitionAward($awardId, [(string)$a['status']], $to, $extra) !== 1) {
                throw CatalogException::conflict('That award was just changed. Reload and try again.');
            }
            if ($to === RewardStatus::CANCELLED && (int)$a['stock_held'] === 1) {
                $this->rewards->adjustStock((int)$a['reward_id'], 1);
            }
            $this->rewards->event('gift_award', $awardId, (string)$a['status'], $to, 'admin', $actorId, $note);
            return $this->awards->award($awardId);
        });
    }
}
