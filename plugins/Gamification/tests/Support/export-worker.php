<?php

/*
 * Concurrency worker for the M8a export test: on its own Tangerine365 driver
 * connection, in its own process, commits changes WHILE the test's export
 * is streaming. Arguments: <kind> <database> <tenant> <ops JSON>, ops:
 *   award      {user}            a new XP award (RewardEngine)
 *   reverse    {ledger}          a reversal (RewardEngine)
 *   revokeBadge {grant}          a badge grant revoked (persisted state)
 *   revokeAch  {unlock}          an achievement unlock revoked (persisted state)
 *   foreign    {tenant, user}    a new award in another tenant
 * Prints "done" or the error.
 */

require dirname(__DIR__) . '/bootstrap.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Tests\Support\TestConnection;

[, $kind, $database, $tenant, $opsJson] = $argv;
try {
    $connection = TestConnection::attach($kind, $database);
    $scoped = static fn(int $t): Db => new Db($connection->driver, Db::driverOf($connection->driver), TenantScope::forTenant($t));
    $db = $scoped((int)$tenant);
    $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
    foreach (json_decode($opsJson, true) as $op) {
        switch ($op['op']) {
            case 'award':
                (new RewardEngine($db))->award(RewardRequest::automaticAward($op['user'], 7, IdempotencyKey::forEvent('course.completed', $op['user'], 'rule', 'concurrent:' . bin2hex(random_bytes(4)), 1), 'Rule: Concurrent'));
                break;
            case 'reverse':
                (new RewardEngine($db))->reverse($op['ledger'], 1, 'Concurrent reversal');
                break;
            case 'revokeBadge':
                $db->update('user_badges', ['revoked_at' => $now, 'revoked_by' => SqlValue::int(1), 'revoke_reason' => SqlValue::string('Concurrent revoke')], 'id = :id', ['id' => $op['grant']]);
                break;
            case 'revokeAch':
                $db->update('user_achievements', ['revoked_at' => $now, 'revoked_by' => SqlValue::int(1), 'revoke_reason' => SqlValue::string('Concurrent revoke')], 'id = :id', ['id' => $op['unlock']]);
                break;
            case 'foreign':
                (new RewardEngine($scoped($op['tenant'])))->award(RewardRequest::automaticAward($op['user'], 9, IdempotencyKey::forEvent('course.completed', $op['user'], 'rule', 'foreign:' . bin2hex(random_bytes(4)), 1), 'Rule: Foreign'));
                break;
        }
    }
    echo 'done';
} catch (\Throwable $e) {
    echo 'error: ' . get_class($e) . ': ' . $e->getMessage();
}
