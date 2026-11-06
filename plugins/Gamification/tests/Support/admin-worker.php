<?php

/*
 * Concurrency worker for the M8b tests: runs ONE admin operation through
 * LearnerAdministrationService on its own Tangerine365 driver connection, in its own
 * process, and prints the outcome as JSON. Arguments: <kind> <database>
 * <tenant|enterprise> <start unix time (float)> <operation JSON>. All workers
 * wait for the same start time so their transactions overlap.
 */

require dirname(__DIR__) . '/bootstrap.php';

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Services\LearnerAdministrationService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Tests\Support\TestConnection;

[, $kind, $database, $tenant, $start, $opJson] = $argv;
$op = json_decode($opJson, true);
try {
    $connection = TestConnection::attach($kind, $database);
    $db = new Db($connection->driver, Db::driverOf($connection->driver), TenantScope::forTenant($tenant === 'enterprise' ? null : (int)$tenant));
    $admin = new LearnerAdministrationService($db, new TerminologyService('XP', 'XP'));
    while (microtime(true) < (float)$start) {
        usleep(1000);
    }
    $a = $op['args'];
    $result = match ($op['op']) {
        'award_xp' => $admin->awardXp($a['user'], $a['amount'], 'Concurrent', 1, $a['token'] ?? null),
        'deduct_xp' => $admin->deductXp($a['user'], $a['amount'], 'Concurrent', 1, $a['token'] ?? null),
        'award_badge' => $admin->awardBadge($a['user'], $a['target'], 'Concurrent', 1, $a['token'] ?? null),
        'revoke_badge' => $admin->revokeBadge($a['user'], $a['target'], 'Concurrent', 1),
        'award_achievement' => $admin->awardAchievement($a['user'], $a['target'], 'Concurrent', 1),
        'revoke_achievement' => $admin->revokeAchievement($a['user'], $a['target'], 'Concurrent', 1),
    };
    echo json_encode(['ok' => true, 'message' => $result['message']]);
} catch (CatalogException $e) {
    echo json_encode(['ok' => false, 'status' => $e->status(), 'error' => $e->getMessage()]);
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'status' => 500, 'error' => get_class($e) . ': ' . $e->getMessage()]);
}
