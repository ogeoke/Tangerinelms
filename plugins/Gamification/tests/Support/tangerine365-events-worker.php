<?php

/*
 * End-to-end worker for the Phase 4A tests: Tangerine365's REAL event system
 * (lib/lib.events.php, lib/lib.eventshandler.php, Symfony EventDispatcher)
 * with the plugin's REAL Event.php registering its listeners, so
 * Events::trigger() -> listener -> Tangerine365EventBridge -> adapter ->
 * LmsEventDispatcher -> event outbox -> RuleEngine runs exactly as in the LMS. Only the
 * bridge's collaborators point at the test connection.
 * Arguments: <kind> <database> <tenant|enterprise> <JSON list of
 * {event, args}> [broken]. Prints JSON: outcomes, what each trigger
 * returned, log.
 */

define('IN_TANGERINE365', true);
// Tangerine365's vendored Symfony triggers PHP 8.4 deprecations: keep them off stdout (the JSON result).
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 'stderr');
$root = dirname(__DIR__, 4);
spl_autoload_register(static function (string $class) use ($root): void {
    foreach ([
        'Symfony\\Component\\EventDispatcher\\' => '/vendor/symfony/event-dispatcher/',
        'Symfony\\Contracts\\EventDispatcher\\' => '/vendor/symfony/event-dispatcher-contracts/',
        'Psr\\EventDispatcher\\' => '/vendor/psr/event-dispatcher/src/',
    ] as $prefix => $dir) {
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            $file = $root . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    }
});
require $root . '/lib/lib.eventshandler.php';
require $root . '/lib/lib.events.php';
require dirname(__DIR__) . '/bootstrap.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\Tangerine365\Tangerine365EventBridge;
use Plugin\Gamification\Tests\Support\LmsBridge;
use Plugin\Gamification\Tests\Support\TestConnection;

[, $kind, $database, $tenant, $opsJson] = $argv;
$broken = ($argv[5] ?? '') === 'broken';
try {
    $connection = TestConnection::attach($kind, $database);
    $tenantId = $tenant === 'enterprise' ? null : (int)$tenant;
    $db = new Db($connection->driver, Db::driverOf($connection->driver), TenantScope::forTenant($tenantId));
    $lms = new LmsBridge($db, $tenantId, null, $broken ? static function (): void {
        throw new \RuntimeException('Gamification failure');
    } : null);
    Tangerine365EventBridge::useInstance($lms->bridge);
    require dirname(__DIR__, 2) . '/Event.php';
    $returned = [];
    foreach (json_decode($opsJson, true) as $op) {
        $args = LmsBridge::decode($op['args']);
        $out = Events::trigger($op['event'], $args);
        $returned[] = array_keys($out) === array_keys($args);
    }
    echo json_encode(['ok' => true, 'outcomes' => $lms->outcomes(), 'returned' => $returned, 'log' => $lms->log, 'events' => (string)(new ReflectionClass('Events'))->getFileName()]);
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()]);
}
