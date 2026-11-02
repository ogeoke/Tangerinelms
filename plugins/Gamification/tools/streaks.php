<?php

/*
 * Gamification streak maintenance (Streak Tracking S3). Run from the LMS
 * root:
 *
 *   php plugins/Gamification/tools/streaks.php rebuild --tenant=<id>|enterprise [--user=<id>]
 *       [--after=<cursor>] [--batch=200] [--limit=0] [--max-runtime=0] [--scan-days]
 *
 *       Rebuilds cached streak summaries (user_state current_streak,
 *       longest_streak, last_activity_date) of ONE tenant from its stored
 *       qualifying days (streak_log), under the tenant's current
 *       qualifying-activity setting. --user rebuilds one learner;
 *       otherwise every learner of the tenant, in batches of --batch (max
 *       1000), starting after --after (the "next" cursor a previous,
 *       interrupted run printed; 0 = from the beginning). --scan-days also
 *       reads all the tenant's day records, after the batches, for learners
 *       without a state row (only needed when day rows were written outside
 *       the plugin; a full read of the tenant's day history).
 *       --limit (learners) and --max-runtime (seconds) stop at a batch
 *       boundary; 0 = no limit. Run it after changing the qualifying
 *       activity, or to repair summaries. Safe to repeat, to resume and to
 *       run beside live recording or another rebuild: it rewrites only
 *       summaries that differ from the days and awards nothing.
 *
 *   php plugins/Gamification/tools/streaks.php backfill --tenant=<id>|enterprise
 *       Audits the stored event history for a historical backfill and
 *       explains why none is possible: nothing is written (exit 3).
 *
 * --tenant is required and names the tenant explicitly: "enterprise"
 * (Enterprise / main instance, tenant_id NULL) or a Cloud tenant id, which
 * is accepted only on a Cloud instance and only for a tenant the LMS has
 * provisioned (TenantScope::forCommandLine). Every learner is checked
 * against core_user for that tenant before anything is written; a learner
 * of another tenant is skipped. No option injects a day, an event, XP or a
 * badge.
 *
 * Output: one JSON line per batch ("progress") and a final JSON line.
 * Exit status: 0 done, 1 failure (an error, or learners that could not be
 * rebuilt - listed in "failed"; rerun to retry them), 2 usage error,
 * 3 backfill unsupported (nothing written).
 * See Docs/gamification-plan.md, "Streak Tracking S3".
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
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakBackfillService;
use Plugin\Gamification\Services\StreakRebuildService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Streaks\StreakCalculator;

$usage = static function (string $why): void {
    fwrite(STDERR, $why . "\nUsage: php plugins/Gamification/tools/streaks.php rebuild|backfill --tenant=ID|enterprise [--user=N] [--after=N] [--batch=N] [--limit=N] [--max-runtime=S] [--scan-days]\n");
    exit(2);
};

$command = null;
$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(user|after|batch|limit|max-runtime)=(\d{1,10})$/', $arg, $m)) {
        $opts[$m[1]] = (int)$m[2];
    } elseif ($arg === '--scan-days') {
        $opts['scan-days'] = true;
    } elseif (preg_match('/^--tenant=(.+)$/', $arg, $m)) {
        $opts['tenant'] = $m[1];
    } elseif ($command === null && in_array($arg, ['rebuild', 'backfill'], true)) {
        $command = $arg;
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
if ($command === 'backfill' && array_diff(array_keys($opts), ['tenant']) !== []) {
    $usage('backfill takes only --tenant.');
}
if (isset($opts['user']) && (isset($opts['after']) || isset($opts['limit']) || isset($opts['batch']) || isset($opts['max-runtime']) || isset($opts['scan-days']))) {
    $usage('--user rebuilds one learner: no batch options.');
}
if (($opts['user'] ?? 1) < 1 || ($opts['batch'] ?? 1) < 1 || ($opts['user'] ?? 0) > 2147483647 || ($opts['after'] ?? 0) > 2147483647) {
    $usage('--user and --batch are positive; ids are at most 2147483647.');
}
$now = static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
$emit = static function (array $line) use ($now): void {
    echo json_encode(['at' => $now()->format('Y-m-d\TH:i:s\Z')] + $line, JSON_UNESCAPED_SLASHES), "\n";
};

try {
    $system = Db::system();
    try {
        $scope = TenantScope::forCommandLine($opts['tenant'], new Tangerine365TenantRegistry($system));
    } catch (TenantScopeException $e) {
        $usage($e->getMessage());
    }
    $db = $system->withScope($scope);
    $tenant = $scope->isEnterprise() ? 'enterprise' : $scope->tenantId();

    if ($command === 'backfill') {
        $emit(['command' => 'backfill', 'tenant' => $tenant] + (new StreakBackfillService($db))->backfill());
        exit(3);
    }

    $rebuild = new StreakRebuildService($db);
    $mask = $rebuild->mask();
    $mode = (string)(new SettingsService($db))->get('streak_qualifying_activity');
    if (isset($opts['user'])) {
        $out = $rebuild->rebuildLearner($opts['user'], $mask);
        if ($out['status'] !== 'skipped') {
            $summary = (new StreakService($db))->summary($opts['user']);
            $today = StreakCalculator::dayOf($now(), new \DateTimeZone(date_default_timezone_get()));
            $out['summary']['current'] = $summary->current($today);
            $out['summary']['at_risk'] = $summary->atRisk($today);
        }
        $emit(['command' => 'rebuild', 'tenant' => $tenant, 'mode' => $mode] + $out);
        exit(0);
    }
    $status = new \Plugin\Gamification\Services\StreakSummaryStatus($db);
    $before = $status->raw();
    $started = microtime(true);
    $total = $rebuild->rebuildTenant(
        $mask,
        $opts['after'] ?? 0,
        $opts['batch'] ?? StreakRebuildService::BATCH,
        $opts['limit'] ?? 0,
        (float)($opts['max-runtime'] ?? 0),
        static function (array $batch) use ($emit, $tenant): void {
            $emit(['progress' => 'batch', 'tenant' => $tenant] + $batch);
        },
        isset($opts['scan-days'])
    );
    // A complete, failure-free run for the current mode makes the summaries current (S5), unless a newer change superseded it.
    $total['summaries_current'] = $total['complete'] && $total['failed'] === [] && !isset($opts['after']) && $status->completedFullRebuild($before, $mode);
    $emit(['command' => 'rebuild', 'tenant' => $tenant, 'mode' => $mode, 'seconds' => round(microtime(true) - $started, 3),
        'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1)] + $total);
    exit($total['failed'] === [] ? 0 : 1);
} catch (\Throwable $e) {
    fwrite(STDERR, '[Gamification] streaks: ' . $e->getMessage() . "\n");
    exit(1);
}
