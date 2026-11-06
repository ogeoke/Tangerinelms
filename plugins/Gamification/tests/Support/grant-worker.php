<?php

/*
 * Concurrency worker for the M5 grant, M6 rule, Phase 4A LMS event, Phase 5A challenge, Phase 5B poll, Phase 5C quiz, M7 achievement / leaderboard and Streak tests: runs ONE
 * BadgeService / AchievementService / RuleEngine call (or one Tangerine365 event through the bridge, or one event worker run) on its own Tangerine365 driver connection, in its own
 * process, and prints the result as JSON. Arguments: <kind> <database>
 * <tenant|enterprise> <start unix time (float)> <operation JSON>. All
 * workers wait for the same start time so their transactions overlap.
 */

require dirname(__DIR__) . '/bootstrap.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Services\AchievementService;
use Plugin\Gamification\Services\BadgeService;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Tests\Support\TestConnection;

[, $kind, $database, $tenant, $start, $opJson] = $argv;
$op = json_decode($opJson, true);
try {
    $connection = TestConnection::attach($kind, $database);
    $db = new Db($connection->driver, Db::driverOf($connection->driver), TenantScope::forTenant($tenant === 'enterprise' ? null : (int)$tenant));
    while (microtime(true) < (float)$start) {
        usleep(1000);
    }
    if ($op['type'] === 'allocate') {
        echo json_encode(['ok' => true, 'allocated' => (new \Plugin\Gamification\Services\GiftAwardService($db))->allocateWaiting((int)$op['reward'])]);
        exit;
    }
    if ($op['type'] === 'forma') {
        // One Tangerine365 event through the whole Phase 4A pipeline (adapter -> dispatcher -> RuleEngine).
        $lms = new \Plugin\Gamification\Tests\Support\LmsBridge($db, $tenant === 'enterprise' ? null : (int)$tenant);
        $lms->deliver($op['event'], $op['args']);
        echo json_encode(['ok' => true, 'outcomes' => $lms->outcomes(), 'log' => $lms->log]);
        exit;
    }
    if ($op['type'] === 'outbox') {
        // One event worker run (tools/process-events.php) over the shared outbox.
        $lms = new \Plugin\Gamification\Tests\Support\LmsBridge($db, null);
        $stats = $lms->worker()->run((int)$op['limit'], 60.0, (int)$op['batch']);
        echo json_encode(['ok' => true, 'stats' => $stats, 'log' => $lms->log]);
        exit;
    }
    if ($op['type'] === 'challenge') {
        // One qualifying event through the Phase 5A path: outbox -> RuleEngine -> ChallengeEngine -> challenge.completed -> reward.
        $event = NormalizedEvent::create($op['event'], $op['user'], new \DateTimeImmutable($op['at'], new \DateTimeZone('UTC')), $op['fields'], $op['occurrence'] ?? '');
        $id = (new \Plugin\Gamification\Repositories\OutboxRepository($db))->enqueue($event, 'test.event', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $processor = new \Plugin\Gamification\Integration\OutboxProcessor($db->withScope(TenantScope::forTenant(null)), static fn(Db $s): RuleEngine => new RuleEngine($s, null, new \DateTimeZone('UTC')), static function (): void {
        }, null, [], null, [\Plugin\Gamification\Services\EventSubscribers::class, 'for']);
        echo json_encode(['ok' => true, 'stats' => $id === null ? null : $processor->processIds([$id])]);
        exit;
    }
    if (in_array($op['type'], ['quiz_submit', 'quiz_close', 'quiz_edit'], true)) {
        // Phase 5C: one learner submission (QuizAttemptService) of a server-side run, or one admin Close / Edit, at a pinned
        // LMS time (UTC) - or on the real clock ("now" null), optionally after "delay_ms" (deadline races).
        if (!empty($op['delay_ms'])) {
            usleep((int)$op['delay_ms'] * 1000);
        }
        $clock = ($op['now'] ?? null) === null
            ? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
            : static fn(): \DateTimeImmutable => new \DateTimeImmutable($op['now'], new \DateTimeZone('UTC'));
        try {
            if ($op['type'] === 'quiz_close') {
                (new \Plugin\Gamification\Services\QuizCatalogService($db, $clock, new \DateTimeZone('UTC')))->close($op['quiz'], 1);
                echo json_encode(['ok' => true, 'status' => 'closed']);
                exit;
            }
            if ($op['type'] === 'quiz_edit') {
                (new \Plugin\Gamification\Services\QuizCatalogService($db, $clock, new \DateTimeZone('UTC')))->update($op['quiz'], $op['input'], 1);
                echo json_encode(['ok' => true, 'status' => 'edited']);
                exit;
            }
            $deliver = static function (Db $scoped, array $ids): void {
                (new \Plugin\Gamification\Integration\OutboxProcessor($scoped->withScope(TenantScope::forTenant(null)), static fn(Db $s): RuleEngine => new RuleEngine($s, null, new \DateTimeZone('UTC')), static function (): void {
                }, null, [], null, [\Plugin\Gamification\Services\EventSubscribers::class, 'for']))->processIds($ids);
            };
            $result = (new \Plugin\Gamification\Services\QuizAttemptService($db, new \Plugin\Gamification\Services\TerminologyService('XP', 'XP'), $clock, new \DateTimeZone('UTC'), $deliver))
                ->submit($op['quiz'], $op['user'], \Plugin\Gamification\Quizzes\QuizRun::fromArray($op['run']), $op['answers']);
            echo json_encode(['ok' => true, 'status' => $result['status'], 'result' => $result['result']]);
        } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
            echo json_encode(['ok' => false, 'code' => $e->status(), 'error' => $e->getMessage(), 'fields' => $e->toArray()['fields'] ?? null]);
        }
        exit;
    }
    if ($op['type'] === 'poll_vote' || $op['type'] === 'poll_close') {
        // Phase 5B: one learner response (PollResponseService) or one admin Close, at a pinned LMS time (UTC).
        $clock = static fn(): \DateTimeImmutable => new \DateTimeImmutable($op['now'], new \DateTimeZone('UTC'));
        try {
            if ($op['type'] === 'poll_close') {
                (new \Plugin\Gamification\Services\PollCatalogService($db, $clock, new \DateTimeZone('UTC')))->close($op['poll'], 1);
                echo json_encode(['ok' => true, 'status' => 'closed']);
                exit;
            }
            $deliver = static function (Db $scoped, array $ids): void {
                (new \Plugin\Gamification\Integration\OutboxProcessor($scoped->withScope(TenantScope::forTenant(null)), static fn(Db $s): RuleEngine => new RuleEngine($s, null, new \DateTimeZone('UTC')), static function (): void {
                }, null, [], null, [\Plugin\Gamification\Services\EventSubscribers::class, 'for']))->processIds($ids);
            };
            $result = (new \Plugin\Gamification\Services\PollResponseService($db, new \Plugin\Gamification\Services\TerminologyService('XP', 'XP'), $clock, new \DateTimeZone('UTC'), $deliver))->respond($op['poll'], $op['user'], $op['answer']);
            echo json_encode(['ok' => true, 'status' => $result['status'], 'my_vote' => $result['card']['my_vote']]);
        } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
            echo json_encode(['ok' => false, 'code' => $e->status(), 'error' => $e->getMessage()]);
        }
        exit;
    }
    if ($op['type'] === 'join') {
        $card = (new \Plugin\Gamification\Services\ChallengeLearnerService($db, new \Plugin\Gamification\Services\TerminologyService('XP', 'XP')))->join($op['challenge'], $op['user']);
        echo json_encode(['ok' => true, 'joined' => $card['joined']]);
        exit;
    }
    if ($op['type'] === 'rule') {
        $event = NormalizedEvent::create($op['event'], $op['user'], new \DateTimeImmutable($op['at'], new \DateTimeZone('UTC')), $op['fields'], $op['occurrence'] ?? '');
        $r = (new RuleEngine($db, null, new \DateTimeZone('UTC')))->handle($event);
        echo json_encode(['ok' => true, 'status' => $r->status, 'rules' => array_column($r->rules, 'status', 'rule_id'), 'xp' => $r->xpApplied]);
        exit;
    }
    if ($op['type'] === 'evaluate') {
        // M7: one achievement evaluation of a learner (AchievementEvaluator), as after a delivered event.
        $unlocked = (new \Plugin\Gamification\Services\AchievementEvaluator($db))->evaluate($op['user'], new \DateTimeImmutable($op['at'], new \DateTimeZone('UTC')));
        echo json_encode(['ok' => true, 'unlocked' => $unlocked]);
        exit;
    }
    if ($op['type'] === 'defaults_process') {
        // Default configuration: one worker pass over every pending scope (racing other workers).
        echo json_encode(['ok' => true] + \Plugin\Gamification\Install\DefaultsBootstrap::processPending($db->withScope(TenantScope::forTenant(null))));
        exit;
    }
    if ($op['type'] === 'historical_optin') {
        // Historical completion protection: an administrator turning it on, racing another one.
        $done = (new \Plugin\Gamification\Services\HistoricalProtectionService($db))->optIn((int)$op['actor']);
        echo json_encode(['ok' => true] + $done);
        exit;
    }
    if ($op['type'] === 'defaults_explicit') {
        // Explicit initialisation of an existing installation (seed --allow-activity --confirm), racing other administrators.
        $result = (new \Plugin\Gamification\Install\DefaultsCommand($db))->run('seed', true, true);
        echo json_encode(['ok' => true, 'exit' => $result['exit'], 'result' => $result['lines'][0]['result'] ?? null]);
        exit;
    }
    if ($op['type'] === 'defaults_explicit_crash') {
        // Explicit initialisation killed mid-transaction (after $op['after'] records).
        $count = 0;
        $seeder = new \Plugin\Gamification\Install\DefaultDataSeeder($db, static function () use (&$count, $op): void {
            if (++$count >= (int)$op['after']) {
                posix_kill(getmypid(), SIGKILL);
            }
        });
        $seeder->runExplicit();
        echo json_encode(['ok' => false, 'error' => 'not killed']);
        exit;
    }
    if ($op['type'] === 'defaults_crash') {
        // Default configuration: a worker killed mid-transaction (after $op['after'] records): the server must roll it back.
        $count = 0;
        $seeder = new \Plugin\Gamification\Install\DefaultDataSeeder($db, static function () use (&$count, $op): void {
            if (++$count >= (int)$op['after']) {
                posix_kill(getmypid(), SIGKILL);
            }
        });
        $seeder->run();
        echo json_encode(['ok' => false, 'error' => 'not killed']);
        exit;
    }
    if ($op['type'] === 'notify_hold') {
        // Notifications: another session holds the learner's notification rows locked for hold_ms, then rolls back.
        $connection->driver->start_transaction();
        $db->execute('UPDATE {notifications} SET kind = kind WHERE {tenant} AND user_id = :u', ['u' => $op['user']]);
        usleep((int)$op['hold_ms'] * 1000);
        $connection->driver->rollback();
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op['type'] === 'notify_deliver') {
        // Notifications: one delivery call of a learner, racing other tabs / requests.
        usleep((int)($op['delay_ms'] ?? 0) * 1000);
        $toasts = (new \Plugin\Gamification\Services\NotificationService($db, null, new \Plugin\Gamification\Services\TerminologyService('XP', 'XP')))->deliver($op['user']);
        echo json_encode(['ok' => true, 'ids' => array_column($toasts, 'id')]);
        exit;
    }
    if ($op['type'] === 'award') {
        // M7: one reward write (automatic award or manual deduction) racing the leaderboard reads.
        $engine = new \Plugin\Gamification\Services\RewardEngine($db);
        $r = $op['amount'] >= 0
            ? $engine->award(\Plugin\Gamification\Rewards\RewardRequest::automaticAward($op['user'], $op['amount'], \Plugin\Gamification\Rewards\IdempotencyKey::forEvent('course.completed', $op['user'], 'rule', $op['ref'], 1)))
            : $engine->deduct(\Plugin\Gamification\Rewards\RewardRequest::manualDeduction($op['user'], -$op['amount'], 1, 'concurrency test'));
        echo json_encode(['ok' => true, 'balance' => $r->currentBalance]);
        exit;
    }
    if ($op['type'] === 'rank') {
        // M7: leaderboard reads while rewards are written: each read must be one consistent ranking.
        $service = new \Plugin\Gamification\Services\LeaderboardService($db, new \Plugin\Gamification\Services\SettingsService($db), new \Plugin\Gamification\Services\TerminologyService('XP', 'XP'));
        $reads = [];
        for ($i = 0; $i < (int)$op['reads']; $i++) {
            $reads[] = array_map(static fn($r) => [$r['rank'], $r['xp']], $service->standings($op['viewer'], ['period' => 'all'])['rows']);
            usleep(20000);
        }
        echo json_encode(['ok' => true, 'reads' => $reads]);
        exit;
    }
    if ($op['type'] === 'streak_record') {
        // Streak Tracking S1: one day record (StreakRepository) racing others for the same learner and day.
        $changed = (new \Plugin\Gamification\Repositories\StreakRepository($db))->record($op['user'], $op['day'], $op['event']);
        echo json_encode(['ok' => true, 'changed' => $changed]);
        exit;
    }
    if ($op['type'] === 'streak_event') {
        // Streak Tracking S2: one qualifying event through the trusted pipeline (outbox -> RuleEngine -> subscribers, StreakTracker) racing others.
        $event = NormalizedEvent::create($op['event'], $op['user'], new \DateTimeImmutable($op['at'], new \DateTimeZone('UTC')), $op['fields'], $op['occurrence'] ?? '')
            ->withActor(\Plugin\Gamification\Events\Actor::fromStored($op['actor_kind'] ?? null, $op['actor_id'] ?? null));
        $id = (new \Plugin\Gamification\Repositories\OutboxRepository($db))->enqueue($event, 'test.event', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $processor = new \Plugin\Gamification\Integration\OutboxProcessor($db->withScope(TenantScope::forTenant(null)), static fn(Db $s): RuleEngine => new RuleEngine($s, null, new \DateTimeZone('UTC')), static function (): void {
        }, null, [], null, [\Plugin\Gamification\Services\EventSubscribers::class, 'for']);
        echo json_encode(['ok' => true, 'stats' => $id === null ? null : $processor->processIds([$id])]);
        exit;
    }
    if ($op['type'] === 'streak_recalculate') {
        // Streak Tracking S1: summary rebuilds racing each other (the learner's state row lock serialises them).
        $s = (new \Plugin\Gamification\Services\StreakService($db))->recalculate($op['user'], $op['mask']);
        echo json_encode(['ok' => true, 'summary' => $s === null ? null : [$s->lastDay, $s->run, $s->longest]]);
        exit;
    }
    if ($op['type'] === 'streak_rebuild') {
        // Streak Tracking S3: a tenant-wide rebuild (bounded batches) racing live recording and other rebuilds.
        $total = (new \Plugin\Gamification\Services\StreakRebuildService($db))->rebuildTenant($op['mask'], $op['after'] ?? 0, $op['batch'] ?? 200);
        echo json_encode(['ok' => true, 'total' => $total]);
        exit;
    }
    if ($op['type'] === 'streak_reconcile') {
        // Streak Tracking S6: a streak-achievement reconciliation racing live events and other workers.
        $r = (new \Plugin\Gamification\Services\StreakSummaryStatus($db))->reconcile($op['max'] ?? 1000, (float)($op['seconds'] ?? 0), isset($op['now']) ? new \DateTimeImmutable($op['now'], new \DateTimeZone('UTC')) : null);
        echo json_encode(['ok' => true, 'result' => $r]);
        exit;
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
