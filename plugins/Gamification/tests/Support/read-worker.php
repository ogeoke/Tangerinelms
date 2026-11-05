<?php

/*
 * Concurrency worker for the M8a read-model tests: on its own Tangerine365 driver
 * connection, in its own process, awards XP inside a transaction, signals
 * that the uncommitted reward exists (creates <ready file>), holds it for
 * two seconds while the test reads, then rolls it back. Arguments: <kind>
 * <database> <tenant> <user> <ready file>. Prints "rolled back".
 */

require dirname(__DIR__) . '/bootstrap.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Tests\Support\TestConnection;

[, $kind, $database, $tenant, $user, $ready] = $argv;
try {
    $connection = TestConnection::attach($kind, $database);
    $db = new Db($connection->driver, Db::driverOf($connection->driver), TenantScope::forTenant((int)$tenant));
    $db->transaction(static function (Db $db) use ($user, $ready): void {
        (new RewardEngine($db))->award(RewardRequest::automaticAward((int)$user, 1000, IdempotencyKey::forEvent('course.completed', (int)$user, 'rule', 'uncommitted', 1), 'Rule: Uncommitted'));
        touch($ready);
        sleep(2);
        throw new \RuntimeException('roll back');
    });
} catch (\RuntimeException $e) {
    echo $e->getMessage() === 'roll back' ? 'rolled back' : 'error: ' . $e->getMessage();
} catch (\Throwable $e) {
    echo 'error: ' . get_class($e) . ': ' . $e->getMessage();
}
