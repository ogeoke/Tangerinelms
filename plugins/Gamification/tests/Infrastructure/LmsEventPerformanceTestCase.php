<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Tests\Support\LmsBridge;

/**
 * Phase 4B cost measurement - NOT part of the default suite (run with
 * GMF_PERF=1). Counts what Gamification adds per LMS event: SQL statements,
 * writes and time, through a counting proxy around Tangerine365's driver, so the
 * numbers are Gamification's alone (the LMS's own work is not included).
 * Each event type runs with two active rules (the realistic case), first
 * delivery and redelivery. The bulk case: 1,000 enrolments inside one
 * LMS transaction (enrolment rules / course paths): what the LMS request
 * pays (normalize + enqueue into the event outbox) and what the event
 * worker pays to drain them. And a queue of 10,000 events: claim cost,
 * health query, one bounded worker run.
 *
 * Results are printed (STDERR) and bounded loosely, to catch an
 * architectural regression (an N+1, a per-event scan), not microseconds.
 */
abstract class LmsEventPerformanceTestCase extends CatalogIntegrationTestCase
{
    /** @var object counting proxy around the Tangerine365 driver */
    private static $counter;

    public static function setUpBeforeClass(): void
    {
        if (getenv('GMF_PERF') !== '1') {
            return;
        }
        parent::setUpBeforeClass();
        if (!self::$connection) {
            return;
        }
        $double = self::$connection->kind === 'mssql' ? 'FLOAT' : 'DOUBLE';
        foreach ([
            'ALTER TABLE core_user ADD lastenter DATETIME NULL',
            'CREATE TABLE learning_course (idCourse INT NOT NULL PRIMARY KEY, name VARCHAR(255) NULL)',
            'CREATE TABLE learning_courseuser (idUser INT NOT NULL, idCourse INT NOT NULL, level INT NOT NULL, date_inscr DATETIME NULL, date_complete DATETIME NULL, status INT NOT NULL, waiting INT NOT NULL, PRIMARY KEY (idUser, idCourse))',
            'CREATE TABLE learning_organization (idOrg INT NOT NULL PRIMARY KEY, idCourse INT NOT NULL, objectType VARCHAR(20) NOT NULL)',
            'CREATE TABLE learning_commontrack (idReference INT NOT NULL, idUser INT NOT NULL, idTrack INT NOT NULL, objectType VARCHAR(20) NOT NULL, dateAttempt DATETIME NULL, status VARCHAR(20) NOT NULL, first_complete DATETIME NULL, last_complete DATETIME NULL, PRIMARY KEY (idTrack, objectType))',
            'CREATE TABLE learning_test (idTest INT NOT NULL PRIMARY KEY, point_type INT NOT NULL, point_required ' . $double . ' NULL)',
            'CREATE TABLE learning_testtrack (idTrack INT NOT NULL PRIMARY KEY, idUser INT NOT NULL, idReference INT NOT NULL, idTest INT NOT NULL, date_attempt DATETIME NULL, date_end_attempt DATETIME NULL, number_of_attempt INT NOT NULL, score ' . $double . ' NULL, bonus_score ' . $double . ' NOT NULL DEFAULT 0, score_status VARCHAR(20) NOT NULL)',
        ] as $sql) {
            self::$raw->exec($sql);
        }
        $real = self::$connection->driver;
        self::$counter = new class($real) {
            public int $queries = 0;
            public int $writes = 0;
            private $real;

            public function __construct($real)
            {
                $this->real = $real;
            }

            public function query($sql)
            {
                $this->queries++;
                if (preg_match('/^\s*(INSERT|UPDATE|DELETE|MERGE)\b/i', (string)$sql)) {
                    $this->writes++;
                }
                return $this->real->query($sql);
            }

            public function __call($name, $args)
            {
                if (in_array($name, ['start_transaction', 'commit', 'rollback'], true)) {
                    $this->queries++;
                }
                return $this->real->$name(...$args);
            }
        };
    }

    protected function setUp(): void
    {
        if (getenv('GMF_PERF') !== '1') {
            $this->markTestSkipped('Performance measurement: run with GMF_PERF=1.');
        }
        parent::setUp();
    }

    private function counted(?int $tenant): Db
    {
        return new Db(self::$counter, Db::driverOf(self::$connection->driver), TenantScope::forTenant($tenant));
    }

    private function lms(?int $tenant): LmsBridge
    {
        $db = $this->counted(null);
        return new LmsBridge($db, $tenant, null, static fn(Db $scoped): RuleEngine => new RuleEngine($scoped, null, new \DateTimeZone('UTC')), null, static fn() => new \DateTimeImmutable('2026-10-01 08:30:00', new \DateTimeZone('UTC')));
    }

    private function rules(int $tenant, string $event): void
    {
        foreach ([10, 20] as $xp) {
            (new RuleCatalogService(self::db($tenant)))->create(['name' => "$event $xp", 'event' => $event, 'conditions' => '[]', 'rewards' => json_encode([['type' => 'xp', 'amount' => (string)$xp]]), 'frequency' => 'repeatable', 'max_per_learner' => '', 'cooldown_hours' => '0'], self::ADMIN);
        }
    }

    /** @return array{0: int, 1: int, 2: float} queries, writes, ms */
    private function measure(callable $work): array
    {
        [$q, $w] = [self::$counter->queries, self::$counter->writes];
        $t = hrtime(true);
        $work();
        return [self::$counter->queries - $q, self::$counter->writes - $w, (hrtime(true) - $t) / 1e6];
    }

    private static function report(string $what, array $m, string $extra = ''): void
    {
        fwrite(STDERR, sprintf("  %-44s %5d queries %4d writes %9.1f ms%s\n", $what, $m[0], $m[1], $m[2], $extra));
    }

    public function testCostPerEvent(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = 9001;
        [$lo, $track, $test, $ttrack] = [9101, 9201, 9301, 9401];
        self::$raw->exec("UPDATE core_user SET lastenter = '2026-10-01 08:00:00' WHERE idst = $u");
        self::$raw->exec("INSERT INTO learning_course (idCourse, name) VALUES ($c, 'Perf')");
        self::$raw->exec("INSERT INTO learning_courseuser (idUser, idCourse, level, date_inscr, status, waiting) VALUES ($u, $c, 3, '2026-10-01 08:00:00', 0, 0)");
        self::$raw->exec("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($lo, $c, 'htmlpage'), ($test, $c, 'test')");
        self::$raw->exec("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete) VALUES ($lo, $u, $track, 'htmlpage', '2026-10-01 08:10:00', 'completed', '2026-10-01 08:10:00')");
        self::$raw->exec("INSERT INTO learning_test (idTest, point_type, point_required) VALUES ($test, 1, 60)");
        self::$raw->exec("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, date_attempt, date_end_attempt, number_of_attempt, score, score_status) VALUES ($ttrack, $u, $test, $test, '2026-10-01 08:20:00', '2026-10-01 08:30:00', 1, 80, 'valid')");
        foreach (['user.login', 'course.enrolled', 'lo.completed', 'test.completed', 'test.passed'] as $event) {
            $this->rules($t, $event);
        }
        $cases = [
            'single login' => ['core.user.logged_in', ['user' => ['__user' => $u]]],
            'single enrolment' => ['lms.course_user.created', ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0]],
            'single LO completion' => ['lms.lo_user.updated', ['id_reference' => $lo, 'id_user' => $u, 'object_type' => 'htmlpage', 'id_track' => $track, 'environment' => 'course_lo', 'new_data' => ['status' => 'completed']]],
            'single test completion (completed + passed)' => ['lms.test.complete', ['object_test' => ['__test' => $test], 'idst' => $u]],
        ];
        fwrite(STDERR, "\n  Gamification cost per LMS event (" . static::label() . ", 2 active rules per normalized event)\n");
        foreach ($cases as $what => [$tangerine365Event, $args]) {
            $first = $this->measure(fn() => $this->lms($t)->deliver($tangerine365Event, $args));
            $again = $this->measure(fn() => $this->lms($t)->deliver($tangerine365Event, $args));
            self::report($what, $first);
            self::report($what . ' - redelivery (duplicate)', $again);
            $this->assertLessThan(150, $first[0], "$what: queries");
            $this->assertLessThan(40, $first[1], "$what: writes");
        }
        $none = $this->measure(fn() => $this->lms($t)->deliver('lms.lo_user.updated', ['environment' => 'course_lo', 'new_data' => ['status' => 'incomplete']]));
        self::report('LO progress (not a completion)', $none);
        $this->assertSame([0, 0], [$none[0], $none[1]], 'events that do not normalize cost nothing');
    }

    public function testBulkEnrolmentOfAThousandLearnersInOneLmsTransaction(): void
    {
        $t = self::A; // users 1000-1999
        $c = 9002;
        self::$raw->exec("INSERT INTO learning_course (idCourse, name) VALUES ($c, 'Bulk')");
        $this->rules($t, 'course.enrolled');
        $lms = $this->lms($t);
        $real = self::$connection->driver;
        $mem = memory_get_usage();
        // The enrolment-rule / course-path bulk path: one LMS transaction, 1,000 INSERTs, 1,000 events.
        $request = $this->measure(function () use ($real, $c, $lms): void {
            $real->start_transaction();
            foreach (array_chunk(range(1000, 1999), 250) as $chunk) {
                $values = implode(', ', array_map(static fn($u) => "($u, $c, 3, '2026-10-01 09:00:00', 0, 0)", $chunk));
                $real->query("INSERT INTO learning_courseuser (idUser, idCourse, level, date_inscr, status, waiting) VALUES $values");
                foreach ($chunk as $u) {
                    $lms->deliver('lms.course_user.created', ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0]);
                }
            }
            $real->commit();
        });
        $requestMemory = memory_get_usage() - $mem;
        $this->assertSame(1000, $lms->dispatcher->queued());
        $this->assertSame(0, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id BETWEEN 1000 AND 1999'), 'the request paid nothing itself');
        $runs = [];
        $drain = $this->measure(function () use ($lms, &$runs): void {
            do {
                $stats = $lms->worker()->run(500, 300.0, 25, TenantScope::forTenant(self::A));
                $runs[] = $stats;
            } while ($stats['claimed'] > 0);
        });
        fwrite(STDERR, "\n  Bulk: 1,000 enrolments in one LMS transaction (" . static::label() . ", 2 rules)\n");
        self::report('LMS request: normalize + enqueue (in the LMS transaction)', $request, sprintf('  %.1f queries / event, request memory +%.0f KB', $request[0] / 1000, $requestMemory / 1024));
        self::report('event worker: drain (runs of 500)', $drain, sprintf('  %d runs, %.2f ms / event, %.1f queries / event, peak %.1f MB', count($runs) - 1, $drain[2] / 1000, $drain[0] / 1000, memory_get_peak_usage() / 1048576));
        $this->assertSame(2000, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id BETWEEN 1000 AND 1999'));
        $this->assertSame([500, 500, 0], array_column($runs, 'claimed'), 'bounded runs');
        $this->assertLessThanOrEqual(6000, $request[0], 'a few lightweight statements per event in the LMS request');
        $this->assertLessThan(3 * 1024 * 1024, $requestMemory, 'nothing accumulates in memory');
    }

    public function testAQueueOfTenThousandEventsIsClaimedInBoundedBatches(): void
    {
        $t = self::B; // users 2000-2999
        $this->rules($t, 'course.enrolled');
        $outbox = new \Plugin\Gamification\Repositories\OutboxRepository(self::db($t));
        $at = new \DateTimeImmutable('2026-10-01 08:00:00', new \DateTimeZone('UTC'));
        $fill = $this->measure(function () use ($outbox, $at): void {
            $db = self::db(self::B);
            for ($course = 0; $course < 10; $course++) {
                $db->transaction(function () use ($outbox, $at, $course): void {
                    foreach (range(2000, 2999) as $u) {
                        $outbox->enqueue(\Plugin\Gamification\Events\NormalizedEvent::create('course.enrolled', $u, $at->modify('+' . $course . ' minutes'), ['course_id' => 9100 + $course], 'enrolled:x'), 'lms.course_user.created', $at);
                    }
                });
            }
        });
        $this->assertSame(10000, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {event_outbox} WHERE {tenant}'));
        $repo = new \Plugin\Gamification\Repositories\OutboxRepository($this->counted(null));
        $now = new \DateTimeImmutable('2026-10-01 09:00:00', new \DateTimeZone('UTC'));
        $claim = $this->measure(function () use ($repo, $now): void {
            $rows = $repo->claim(25, bin2hex(random_bytes(16)), $now, 300);
            $this->assertCount(25, $rows);
            $this->assertSame('2026-10-01 08:00:00', substr((string)$rows[0]['occurred_at'], 0, 19), 'oldest first');
        });
        $health = $this->measure(fn() => $repo->health($now));
        $mem = memory_get_usage();
        $lms = $this->lms($t);
        $run = null;
        $drain = $this->measure(function () use ($lms, &$run): void {
            $run = $lms->worker(static fn() => new \DateTimeImmutable('2026-10-01 09:00:00', new \DateTimeZone('UTC')))->run(500, 300.0, 25);
        });
        fwrite(STDERR, "\n  Queue of 10,000 events (" . static::label() . ", 2 rules)\n");
        self::report('fill: 10,000 enqueues (10 transactions)', $fill);
        self::report('claim 25 (of 10,000 due)', $claim);
        self::report('health (counts, oldest)', $health);
        self::report('one worker run (limit 500, batches of 25)', $drain, sprintf('  %d processed, %.0f events/s, run memory +%.1f MB', $run['processed'], $run['processed'] / max(0.001, $drain[2] / 1000), (memory_get_usage() - $mem) / 1048576));
        $plan = self::$connection->kind === 'mssql' ? '' : json_encode(array_map(static fn($r) => array_intersect_key($r, array_flip(['type', 'key', 'rows', 'Extra'])), self::$raw->rows("EXPLAIN SELECT o.id FROM learning_gamification_event_outbox o WHERE o.status = 'pending' AND o.available_at <= '2026-10-01 09:00:00' ORDER BY o.occurred_at, o.id LIMIT 25")));
        if ($plan !== '') {
            fwrite(STDERR, '  claim plan: ' . $plan . "\n");
        }
        $this->assertSame(500, $run['processed'], 'one bounded run, not the whole queue');
        $this->assertLessThan(10, $claim[0], 'a claim is a handful of statements whatever the queue size');
        $this->assertSame(9475, $repo->health($now)['pending']);
    }
}
