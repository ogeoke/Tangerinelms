<?php

/*
 * Concurrency worker for RewardEngine tests: runs ONE RewardEngine call on
 * its own Tangerine365 driver connection, in its own process, and prints the
 * result as JSON. Arguments: <kind> <database> <tenant|enterprise> <start
 * unix time (float)> <operation JSON>. All workers wait for the same start
 * time so their transactions overlap.
 */

require dirname(__DIR__) . '/bootstrap.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Tests\Support\TestConnection;

[, $kind, $database, $tenant, $start, $opJson] = $argv;
$op = json_decode($opJson, true);
try {
    $connection = TestConnection::attach($kind, $database);
    $db = new Db($connection->driver, Db::driverOf($connection->driver), TenantScope::forTenant($tenant === 'enterprise' ? null : (int)$tenant));
    $engine = new RewardEngine($db);
    while (microtime(true) < (float)$start) {
        usleep(1000);
    }
    $key = isset($op['key']) ? IdempotencyKey::forEvent($op['key']['event'], $op['user'], 'rule', $op['key']['ref'], $op['key']['rule'] ?? null, $op['key']['occurrence'] ?? '') : null;
    if ($op['type'] === 'award') {
        $result = $engine->award(RewardRequest::automaticAward($op['user'], $op['amount'], $key));
    } else {
        $result = $engine->deduct(RewardRequest::manualDeduction($op['user'], $op['amount'], 1, 'concurrency test'));
    }
    echo json_encode(['ok' => true] + $result->toArray());
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()]);
}
