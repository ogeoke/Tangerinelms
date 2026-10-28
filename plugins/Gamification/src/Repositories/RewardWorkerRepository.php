<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * What the cron worker may read ACROSS tenants for rewards: due enrolment
 * operations and rewards that have waiting gift awards and stock. Only the
 * ids come back; every row is then processed under its own tenant's scope
 * (Db::withScope), so nothing here writes. Uses the explicit
 * *AcrossTenants helpers only (asserted by TenantJoinArchitectureTest).
 */
final class RewardWorkerRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** @return list<array{id: int, tenant_id: ?int, redemption_id: int}> */
    public function dueOperations(\DateTimeImmutable $now, int $limit): array
    {
        return $this->db->selectAcrossTenants(
            'SELECT o.id, o.tenant_id, o.redemption_id FROM {reward_operations} o WHERE o.status IN (:st) AND o.available_at <= :now ORDER BY o.available_at, o.id',
            ['st' => SqlValue::stringList(['pending', 'processing'], 16), 'now' => SqlValue::dateTime($now)], $limit
        );
    }

    /** @return list<array{id: int, tenant_id: ?int}> */
    public function rewardsWithWaiting(int $limit): array
    {
        return $this->db->selectAcrossTenants(
            'SELECT r.id, r.tenant_id FROM {rewards} r WHERE r.stock_remaining > 0 AND r.archived_at IS NULL AND EXISTS (SELECT 1 FROM {challenge_gift_awards} g WHERE g.reward_id = r.id AND g.status = :s) ORDER BY r.id',
            ['s' => 'awaiting_stock'], $limit
        );
    }
}
