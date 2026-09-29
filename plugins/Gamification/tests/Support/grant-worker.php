<?php

/*
 * Concurrency worker for the M5 grant tests: runs ONE BadgeService /
 * AchievementService call on its own Forma driver connection, in its own
 * process, and prints the result as JSON. Arguments: <kind> <database>
 * <tenant|enterprise> <start unix time (float)> <operation JSON>. All
 * workers wait for the same start time so their transactions overlap.
 */

require dirname(__DIR__) . '/bootstrap.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Services\AchievementService;
use Plugin\Gamification\Services\BadgeService;
use Plugin\Gamification\Tests\Support\TestConnection;

[, $kind, $database, $tenant, $start, $opJson] = $argv;
$op = json_decode($opJson, true);
try {
    $connection = TestConnection::attach($kind, $database);
    $db = new Db($connection->driver, Db::driverOf($connection->driver), TenantScope::forTenant($tenant === 'enterprise' ? null : (int)$tenant));
    while (microtime(true) < (float)$start) {
        usleep(1000);
    }
    if ($op['type'] === 'badge') {
        $result = (new BadgeService($db))->grantAutomatic($op['user'], $op['badge'], 'rule', $op['ref'], $op['occurrence'] ?? '');
    } else {
        $result = (new AchievementService($db))->unlockManual($op['user'], $op['achievement'], 1, 'concurrency test');
    }
    echo json_encode(['ok' => true, 'status' => $result->status, 'grantId' => $result->grantId, 'sequence' => $result->sequence, 'ledgerId' => $result->ledgerId]);
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()]);
}
