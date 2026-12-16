<?php

/*
 * Gamification event worker: processes the event outbox
 * (learning_gamification_event_outbox) - the LMS events that were queued
 * inside an LMS transaction (bulk enrolments, enrolment rules, course
 * paths), beyond a request's inline limit, or that failed and wait for a
 * retry. The LMS scheduler runs it every minute ("Gamification Events Task", scheduler/Tasks/GamificationEventsTask.php)
 * while the plugin is active, so no cron of its own is needed. It can still be run from the LMS root, e.g. from cron:
 *
 *   * * * * * cd /path/to/lms && php plugins/Gamification/tools/process-events.php run >> /var/log/gamification-events.log 2>&1
 *
 * Commands (default: run):
 *
 *   run [--limit=500] [--max-runtime=50] [--batch=25] [--tenant=<id>|enterprise]
 *       [--streak-learners=5000] [--streak-seconds=20]
 *       Claims due events (oldest first) in batches and hands each to
 *       RuleEngine under the event's own tenant, until --limit events were
 *       claimed, --max-runtime seconds passed or nothing is due. Then
 *       removes up to 1,000 rows past retention (see cleanup), and advances
 *       the rebuild of cached streak summaries that a qualifying-activity
 *       change made stale, then reconciles the streak achievements of
 *       tenants whose summaries became current (up to --streak-learners
 *       learners / --streak-seconds seconds together, StreakSummaryStatus;
 *       a larger budget finishes a big catch-up in fewer runs, and every run
 *       resumes where the previous one stopped).
 *       Bounded:
 *       safe to start every minute, and several workers may run at once
 *       (each row has one owner at a time).
 *
 *   status [--tenant=...]
 *       Rows per status, the oldest pending event, expired leases.
 *
 *   retry-failed [--id=<row id>] [--tenant=...]
 *       Puts terminal failures back to pending with a fresh attempt budget:
 *       the same rows, the same event identity.
 *
 *   cleanup [--processed-days=14] [--failed-days=90]
 *       Deletes processed rows older than --processed-days and failed rows
 *       older than --failed-days (0 keeps failed rows), in batches. Pending
 *       and processing rows are never deleted.
 *
 * run also retries due reward enrolments (RewardOperationService) and allocates waiting
 * challenge gifts when stock allows (GiftAwardService), each under its own tenant.
 *
 * run also completes owed default configurations first (fresh installation,
 * new Cloud tenant: src/Install/DefaultsBootstrap.php) - never one that is
 * not explicitly pending.
 *
 * Only events already validated and stored in the outbox can be processed:
 * no option injects an event, a learner, XP or a badge. --tenant only
 * narrows which stored rows are considered. Output: one JSON line.
 * Exit status: 0 done, 1 failure (e.g. the plugin schema is not installed
 * or not up to date), 2 usage error.
 * See Docs/gamification-plan.md, "Phase 4C - Persistent event outbox".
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
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Services\RuleEngine;

$usage = static function (string $why): void {
    fwrite(STDERR, $why . "\nUsage: php plugins/Gamification/tools/process-events.php [run|status|retry-failed|cleanup] [--limit=N] [--max-runtime=S] [--batch=N] [--tenant=ID|enterprise] [--id=N] [--processed-days=N] [--failed-days=N] [--streak-learners=N] [--streak-seconds=S]\n");
    exit(2);
};

$command = 'run';
$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(limit|max-runtime|batch|id|processed-days|failed-days|streak-learners|streak-seconds)=(\d{1,9})$/', $arg, $m)) {
        $opts[$m[1]] = (int)$m[2];
    } elseif (preg_match('/^--tenant=([1-9]\d{0,9}|enterprise)$/', $arg, $m)) {
        $opts['tenant'] = $m[1];
    } elseif (in_array($arg, ['run', 'status', 'retry-failed', 'cleanup'], true)) {
        $command = $arg;
    } else {
        $usage('Unknown argument: ' . $arg);
    }
}
$only = isset($opts['tenant']) ? TenantScope::forTenant($opts['tenant'] === 'enterprise' ? null : (int)$opts['tenant']) : null;
$now = static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
$log = static function (string $message): void {
    error_log('[Gamification] ' . $message);
};

try {
    $db = Db::system();
    $outbox = new OutboxRepository($db);
    $cleanup = static function () use ($outbox, $now, $opts): int {
        $failedDays = $opts['failed-days'] ?? 90;
        return $outbox->cleanup(
            $now()->modify('-' . max(1, $opts['processed-days'] ?? 14) . ' days'),
            $failedDays > 0 ? $now()->modify('-' . $failedDays . ' days') : null
        );
    };
    switch ($command) {
        case 'run':
            // Default configuration first (fresh installs, new Cloud tenants): a new tenant's first events are then
            // processed with its default rules in place. Each pending scope in its own transaction.
            try {
                $defaults = \Plugin\Gamification\Install\DefaultsBootstrap::processPending($db);
            } catch (\Throwable $e) { // never blocks event processing
                error_log('[Gamification] Default configuration pass failed: ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300));
                $defaults = ['error' => get_class($e)];
            }
            $processor = new OutboxProcessor($db, static fn(Db $scoped): RuleEngine => new RuleEngine($scoped), $log, $now, [], null, [\Plugin\Gamification\Services\EventSubscribers::class, 'for']);
            $out = $processor->run(max(1, $opts['limit'] ?? 500), (float)max(1, $opts['max-runtime'] ?? 50), max(1, min(500, $opts['batch'] ?? OutboxProcessor::BATCH)), $only);
            $out['cleaned'] = $cleanup();
            $out['defaults'] = $defaults;
            // Streak Tracking S5: rebuild cached streak summaries made stale by a qualifying-activity change (bounded);
            // S6: then reconcile streak achievements against the summaries that became current (same budget).
            $out['streak_summaries'] = \Plugin\Gamification\Services\StreakSummaryStatus::advanceAll($db,
                max(1, min(100000, $opts['streak-learners'] ?? 5000)), (float)max(1, min(3600, $opts['streak-seconds'] ?? 20)));
            // Rewards: due course-enrolment operations (retried with backoff, then failed for an admin) and waiting
            // challenge gifts that stock now covers (original winner order). Each runs under its row's own tenant; neither blocks the rest.
            foreach (['reward_enrolments' => static fn() => \Plugin\Gamification\Services\RewardOperationService::runDue($db), 'gift_allocations' => static fn() => \Plugin\Gamification\Services\GiftAwardService::allocateDue($db)] as $key => $job) {
                try {
                    $out[$key] = $job();
                } catch (\Throwable $e) {
                    error_log('[Gamification] Reward worker ' . $key . ' failed: ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300));
                    $out[$key] = ['error' => get_class($e)];
                }
            }
            break;
        case 'status':
            $out = $outbox->health($now(), $only);
            break;
        case 'retry-failed':
            $out = ['reset' => $outbox->retryFailed($now(), $opts['id'] ?? null, $only)];
            break;
        default:
            $out = ['deleted' => $cleanup()];
    }
    echo json_encode(['command' => $command, 'at' => $now()->format('Y-m-d\TH:i:s\Z')] + $out, JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, '[Gamification] event worker: ' . $e->getMessage() . "\n");
    exit(1);
}
