<?php

/*
 * Gamification default configuration (DefaultDataSeeder), run from the LMS
 * root on the server:
 *
 *   php plugins/Gamification/tools/defaults.php status --tenant=<id>|enterprise
 *       The scope's default-configuration marker and whether it holds any
 *       Gamification data. Changes nothing.
 *
 *   php plugins/Gamification/tools/defaults.php preview --tenant=<id>|enterprise
 *       Dry run: every record "seed" would create, and whether this scope
 *       is eligible. Changes nothing.
 *
 *   php plugins/Gamification/tools/defaults.php seed --tenant=<id>|enterprise --confirm
 *       Creates the default configuration for ONE scope that holds no
 *       Gamification data at all (no catalogue, reward or learner activity
 *       rows; at most the untouched 5-level default ladder and settings) -
 *       e.g. a Cloud tenant created while Gamification was inactive. It
 *       marks the scope pending and seeds it in one transaction. A scope
 *       already done is reported and left alone (idempotent); a failed one
 *       needs "retry".
 *
 *   php plugins/Gamification/tools/defaults.php retry --tenant=<id>|enterprise --confirm
 *       After automatic attempts failed (failed:<n>, or pending:<n>): shows
 *       the recorded state, re-checks that the scope holds no data, resets
 *       the attempt count and seeds again. The same protections apply.
 *
 *   seed|retry|preview ... --allow-activity
 *       An EXISTING installation (installed, updated or reinstalled over
 *       preserved tables, so never seeded automatically) whose catalogue was
 *       never configured but that already holds reward-free activity - e.g.
 *       an administrator's sign-in. Every Gamification table is checked
 *       (DefaultDataSeeder::activityBlockers): no rule, badge, achievement,
 *       challenge, quiz, poll, ledger entry, grant, unlock, participation or
 *       notification; no learner with XP; the untouched 5-level ladder or
 *       none; no event still to be processed or retried. The activity is
 *       kept exactly as it is; nothing is awarded for it. Run preview first.
 *       Never used by the installer or the event worker.
 *
 * "--dry-run" is accepted for "preview" and "--retry" for "retry".
 *
 * --tenant is required and names the scope explicitly: "enterprise" (the
 * main instance, tenant_id NULL) or a Cloud tenant id, which is accepted
 * only on a Cloud instance and only for a tenant the LMS has provisioned
 * (TenantScope::forCommandLine). Like the other Gamification tools it is
 * command-line only: running it requires shell access to the LMS server.
 * Nothing is ever deleted, truncated, overwritten or reset in the catalogue
 * or in learner data; no learner reward or history is created.
 *
 * Output: JSON lines. Exit status: 0 done / nothing to do, 1 failure,
 * 2 usage error, 3 refused (the scope holds data, or a confirmation or a
 * retry is needed).
 * See Docs/gamification-default-seeder-proposal.md.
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
use Plugin\Gamification\Install\DefaultsCommand;

$usage = static function (string $why): void {
    fwrite(STDERR, $why . "\nUsage: php plugins/Gamification/tools/defaults.php status|preview|seed|retry --tenant=ID|enterprise [--confirm] [--allow-activity]  (--dry-run = preview, --retry = retry)\n");
    exit(2);
};

$command = null;
$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (in_array($arg, ['status', 'preview', 'seed', 'retry'], true) && $command === null) {
        $command = $arg;
    } elseif (preg_match('/^--tenant=(\S+)$/', $arg, $m)) {
        $opts['tenant'] = $m[1];
    } elseif ($arg === '--confirm') {
        $opts['confirm'] = true;
    } elseif ($arg === '--allow-activity') {
        $opts['allow_activity'] = true;
    } elseif (in_array($arg, ['--retry', '--dry-run'], true) && $command === null) {
        $command = $arg === '--retry' ? 'retry' : 'preview';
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
    $result = (new DefaultsCommand($system->withScope($scope)))->run($command, !empty($opts['confirm']), !empty($opts['allow_activity']));
    foreach ($result['lines'] as $line) {
        echo json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    }
    exit($result['exit']);
} catch (\Throwable $e) {
    fwrite(STDERR, '[Gamification] defaults: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}
