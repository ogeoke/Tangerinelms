<?php

/*
 * Concurrency worker for redemption tests: runs ONE RedemptionService::submit
 * on its own Tangerine365 driver connection, in its own process, and prints the
 * result as JSON. Arguments: <kind> <database> <tenant|enterprise> <start
 * unix time (float)> <operation JSON {user, reward, uuid}>.
 */

require dirname(__DIR__) . '/bootstrap.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Services\RedemptionService;
use Plugin\Gamification\Tests\Support\TestConnection;

[, $kind, $database, $tenant, $start, $opJson] = $argv;
$op = json_decode($opJson, true);
try {
    $connection = TestConnection::attach($kind, $database);
    $db = new Db($connection->driver, Db::driverOf($connection->driver), TenantScope::forTenant($tenant === 'enterprise' ? null : (int)$tenant));
    $service = new RedemptionService($db);
    while (microtime(true) < (float)$start) {
        usleep(1000);
    }
    $r = $service->submit($op['user'], $op['reward'], $op['uuid']);
    echo json_encode(['ok' => true, 'created' => $r['created'], 'id' => (int)$r['redemption']['id']]);
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()]);
}
