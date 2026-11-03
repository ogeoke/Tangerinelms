<?php

/*
 * Historical completion protection for rules and achievements that predate
 * it (HistoricalProtectionService), run from the LMS root on the server -
 * the maintenance alternative to the Settings page action:
 *
 *   php plugins/Gamification/tools/historical-protection.php preview --tenant=<id>|enterprise
 *       The scope's active rules and achievements still counting every
 *       completion, however old (active_since empty). Changes nothing.
 *
 *   php plugins/Gamification/tools/historical-protection.php apply --tenant=<id>|enterprise [--rules|--achievements] --confirm
 *       Turns the protection on for them, now: from then on only activity
 *       completed afterwards earns or counts. Audited per item. Without
 *       --confirm nothing changes. Nothing already earned changes.
 *
 * --tenant is required: "enterprise" (tenant_id NULL) or a Cloud tenant id
 * the LMS has provisioned (TenantScope::forCommandLine). Command line only.
 * Output: JSON lines. Exit status: 0 done / nothing to do, 1 failure,
 * 2 usage error, 3 refused (no --confirm).
 * See Docs/gamification-default-seeder-proposal.md (historical completion protection).
 */

if (PHP_SAPI !== 'cli') {
    exit('Command line only.');
}

define('IN_TANGERINE365', true);
define('_deeppath_', '');
require dirname(__DIR__, 3) . '/base.php';
require _lib_ . '/lib.bootstrap.php';
Boot::init(BOOT_UTILITY);
require_once dirname(__DIR__) . '/src/bootstrap.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\Tangerine365TenantRegistry;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Infrastructure\TenantScopeException;
use Plugin\Gamification\Services\HistoricalProtectionService;

$usage = static function (string $why): void {
    fwrite(STDERR, $why . "\nUsage: php plugins/Gamification/tools/historical-protection.php preview|apply --tenant=ID|enterprise [--rules|--achievements] [--confirm]\n");
    exit(2);
};

$command = null;
$opts = ['kind' => 'all'];
foreach (array_slice($argv, 1) as $arg) {
    if (in_array($arg, ['preview', 'apply'], true) && $command === null) {
        $command = $arg;
    } elseif (preg_match('/^--tenant=(\S+)$/', $arg, $m)) {
        $opts['tenant'] = $m[1];
    } elseif ($arg === '--confirm') {
        $opts['confirm'] = true;
    } elseif (in_array($arg, ['--rules', '--achievements'], true) && $opts['kind'] === 'all') {
        $opts['kind'] = substr($arg, 2);
    } else {
        $usage('Unknown argument: ' . $arg);
    }
}
if ($command === null) {
    $usage('A command is required.');
}
if (!isset($opts['tenant'])) {
    $usage('--tenant is required (a Cloud tenant id, or enterprise).');
}

try {
    $system = Db::system();
    try {
        $scope = TenantScope::forCommandLine($opts['tenant'], new Tangerine365TenantRegistry($system));
    } catch (TenantScopeException $e) {
        $usage($e->getMessage());
    }
    $service = new HistoricalProtectionService($system->withScope($scope));
    $label = $scope->tenantId() === null ? 'enterprise' : 'tenant ' . $scope->tenantId();
    $legacy = $service->legacy();
    $pending = ['rules' => $opts['kind'] === 'achievements' ? [] : $legacy['rules'], 'achievements' => $opts['kind'] === 'rules' ? [] : $legacy['achievements']];
    $line = ['command' => $command, 'scope' => $label, 'kind' => $opts['kind'],
        'unprotected' => ['rules' => array_column($pending['rules'], 'name', 'id'), 'achievements' => array_column($pending['achievements'], 'name', 'id')]];
    if ($command === 'preview') {
        echo json_encode($line + ['result' => 'preview'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
        exit(0);
    }
    if (empty($opts['confirm'])) {
        echo json_encode($line + ['result' => 'refused', 'reason' => 'Nothing was changed. Review "preview", then re-run with --confirm.'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
        exit(3);
    }
    $done = $service->optIn(null, $opts['kind'], 'Historical completion protection enabled (command line)');
    echo json_encode(['command' => $command, 'scope' => $label, 'kind' => $opts['kind'], 'result' => 'applied', 'protected' => ['rules' => $done['rules'], 'achievements' => $done['achievements']], 'active_since' => $done['active_since'] . ' UTC'],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, '[Gamification] historical-protection: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}
