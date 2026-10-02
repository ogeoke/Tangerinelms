<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Infrastructure\TenantScopeException;
use Plugin\Gamification\Integration\Forma\CertificateEarnedEventAdapter;
use Plugin\Gamification\Integration\Forma\LearningObjectCompletionEventAdapter;
use Plugin\Gamification\Integration\Forma\TestCompletionEventAdapter;
use Plugin\Gamification\Repositories\LmsSourceRepository;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Tests\Support\LmsBridge;

/**
 * Phase 4A end to end on a real server: Forma event payload -> adapter ->
 * LmsEventDispatcher -> NormalizedEvent -> RuleEngine -> RewardEngine /
 * BadgeService -> ledger / grants / event log, with the persisted LMS state
 * in real learning_* / core_user tables. Nothing below RuleEngine is mocked.
 *
 * Covers per event: valid, wrong status, unknown learner, other tenant,
 * stable identity, redelivery; the deferral inside an LMS transaction,
 * insertion order, rollback, end-of-request flush with a closed connection
 * (reopen safety), failure isolation, and concurrent duplicate delivery.
 */
abstract class LmsEventIntegrationTestCase extends CatalogIntegrationTestCase
{
    private static int $seq = 500;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!self::$connection) {
            return;
        }
        $double = self::$connection->kind === 'mssql' ? 'FLOAT' : 'DOUBLE';
        foreach ([
            'ALTER TABLE core_user ADD lastenter DATETIME NULL',
            'ALTER TABLE core_user ADD firstname VARCHAR(255) NULL',
            'ALTER TABLE core_user ADD lastname VARCHAR(255) NULL',
            'ALTER TABLE core_user ADD userid VARCHAR(255) NULL',
            'CREATE TABLE learning_course (idCourse INT NOT NULL PRIMARY KEY, name VARCHAR(255) NULL)',
            'CREATE TABLE learning_courseuser (idUser INT NOT NULL, idCourse INT NOT NULL, level INT NOT NULL, date_inscr DATETIME NULL, date_complete DATETIME NULL, status INT NOT NULL, waiting INT NOT NULL, PRIMARY KEY (idUser, idCourse))',
            'CREATE TABLE learning_organization (idOrg INT NOT NULL PRIMARY KEY, idCourse INT NOT NULL, objectType VARCHAR(20) NOT NULL)',
            'CREATE TABLE learning_commontrack (idReference INT NOT NULL, idUser INT NOT NULL, idTrack INT NOT NULL, objectType VARCHAR(20) NOT NULL, dateAttempt DATETIME NULL, status VARCHAR(20) NOT NULL, first_complete DATETIME NULL, PRIMARY KEY (idTrack, objectType))',
            'CREATE TABLE learning_test (idTest INT NOT NULL PRIMARY KEY, point_type INT NOT NULL, point_required ' . $double . ' NULL)',
            'CREATE TABLE learning_testtrack (idTrack INT NOT NULL PRIMARY KEY, idUser INT NOT NULL, idReference INT NOT NULL, idTest INT NOT NULL, date_attempt DATETIME NULL, date_end_attempt DATETIME NULL, number_of_attempt INT NOT NULL, score ' . $double . ' NULL, bonus_score ' . $double . ' NOT NULL DEFAULT 0, score_status VARCHAR(20) NOT NULL)',
            'CREATE TABLE learning_certificate_assign (id_certificate INT NOT NULL, id_course INT NOT NULL, id_user INT NOT NULL, on_date DATETIME NULL)',
            'CREATE TABLE learning_aggregated_cert_assign (idUser INT NOT NULL, idCertificate INT NOT NULL, idAssociation INT NOT NULL, on_date DATETIME NULL)',
            'CREATE TABLE learning_competence_user (id_competence INT NOT NULL, id_user INT NOT NULL, score_got ' . $double . ' NOT NULL, last_assign_date DATETIME NULL)',
        ] as $sql) {
            self::$raw->exec($sql);
        }
    }

    private static function id(): int
    {
        return self::$seq++;
    }

    private static function sql(string $sql): void
    {
        self::$raw->exec($sql);
    }

    private function lms(?int $tenant, array $o = []): LmsBridge
    {
        return new LmsBridge(self::db(null), $tenant, $o['scope'] ?? null, $o['engines'] ?? null, $o['reopen'] ?? null, $o['clock'] ?? null);
    }

    private function rule(?int $tenant, string $event, int $xp = 10, array $o = []): int
    {
        return (new RuleCatalogService(self::db($tenant)))->create([
            'name' => $event . ' rule ' . self::id(), 'event' => $event,
            'conditions' => json_encode($o['conditions'] ?? []),
            'rewards' => json_encode($o['rewards'] ?? [['type' => 'xp', 'amount' => (string)$xp]]),
            'frequency' => $o['frequency'] ?? 'repeatable', 'max_per_learner' => '', 'cooldown_hours' => '0',
        ], self::ADMIN);
    }

    private function ledger(?int $tenant, ?int $user = null): int
    {
        $db = self::db($tenant);
        return $user === null
            ? (int)$db->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant}')
            : (int)$db->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function balance(?int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT COALESCE(MAX(xp_total), 0) AS n FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function course(): int
    {
        $c = self::id();
        self::sql("INSERT INTO learning_course (idCourse, name) VALUES ($c, 'Course $c')");
        return $c;
    }

    private function enrol(int $user, int $course, int $status = 0, ?string $completed = null, int $level = 3, int $waiting = 0, string $enrolled = '2026-09-30 10:00:00'): void
    {
        $done = $completed === null ? 'NULL' : "'$completed'";
        self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, date_inscr, date_complete, status, waiting) VALUES ($user, $course, $level, '$enrolled', $done, $status, $waiting)");
    }

    private function identities(LmsBridge $lms): array
    {
        return array_map(static fn($r) => $r->identity, $lms->dispatcher->results);
    }

    // ------------------------------------------------------------------ login

    public function testLoginRewardsEachSignInOnceAndOnlyCompletedSignIns(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $this->rule($t, 'user.login', 10);
        self::sql("UPDATE core_user SET lastenter = '2026-09-30 08:00:00' WHERE idst = $u");
        $lms = $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $u]]);
        $this->assertSame(['user.login:rewarded'], $lms->outcomes());
        $this->assertSame(["user.login|$u|login|login:20260930080000"], $this->identities($lms), 'occurrence = the persisted sign-in time');
        $lms->deliver('core.user.logged_in', ['user' => ['__user' => $u]]);
        $this->assertCount(1, $lms->outcomes(), 'the same identity is not handed to RuleEngine twice in one request');
        $this->assertSame(['user.login:duplicate'], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $u]])->outcomes(), 'a reload / redelivery is a duplicate');
        self::sql("UPDATE core_user SET lastenter = '2026-09-30 09:30:00' WHERE idst = $u");
        $this->assertSame(['user.login:rewarded'], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $u]])->outcomes(), 'a new sign-in');
        $this->assertSame([2, 20], [$this->ledger($t, $u), $this->balance($t, $u)]);

        $u2 = self::learner($t, 2);
        self::sql("UPDATE core_user SET lastenter = '2026-09-30 08:00:00' WHERE idst = $u2");
        $this->assertSame([], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $u2, '2fa' => true]])->outcomes(), 'second factor pending');
        $this->assertSame([], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $u2, 'anonymous' => true]])->outcomes(), 'anonymous');
        $this->assertSame([], $this->lms($t)->deliver('core.user.logged_in', ['user' => 'not a user'])->outcomes(), 'invalid payload');
        $this->assertSame([], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => 999999]])->outcomes(), 'unknown learner: no persisted sign-in');
        $other = self::learner(self::freshTenant());
        self::sql("UPDATE core_user SET lastenter = '2026-09-30 08:00:00' WHERE idst = $other");
        $this->assertSame(['user.login:rejected'], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $other]])->outcomes(), 'a learner of another tenant is refused (fail closed)');
        $this->assertSame(0, $this->ledger($t, $u2) + $this->ledger($t, $other));
    }

    // ------------------------------------------------------------------ enrolment

    public function testEnrollmentOfALearnerIsRewardedOnce(): void
    {
        $t = self::freshTenant();
        [$u, $teacher, $waiting, $missing] = [self::learner($t), self::learner($t, 2), self::learner($t, 3), self::learner($t, 4)];
        $c = $this->course();
        $this->rule($t, 'course.enrolled', 15);
        $this->enrol($u, $c);
        $this->enrol($teacher, $c, 0, null, 6);
        $this->enrol($waiting, $c, 0, null, 3, 1);
        $payload = fn(int $user, int $level = 3, int $wait = 0) => ['id_user' => $user, 'id_course' => $c, 'level' => $level, 'waiting' => $wait, 'date_begin_validity' => null, 'date_expire_validity' => null];
        $lms = $this->lms($t)->deliver('lms.course_user.created', $payload($u));
        $this->assertSame(['course.enrolled:rewarded'], $lms->outcomes());
        $this->assertSame(["course.enrolled|$u|course:$c|enrolled:20260930100000"], $this->identities($lms));
        $this->assertSame(['course.enrolled:duplicate'], $this->lms($t)->deliver('lms.course_user.created', $payload($u))->outcomes());
        $this->assertSame([], $this->lms($t)->deliver('lms.course_user.created', $payload($teacher, 6))->outcomes(), 'not a learner');
        $this->assertSame([], $this->lms($t)->deliver('lms.course_user.created', $payload($waiting, 3, 1))->outcomes(), 'waiting for approval');
        $this->assertSame([], $this->lms($t)->deliver('lms.course_user.created', $payload($waiting))->outcomes(), 'the persisted row is still waiting');
        $this->assertSame([], $this->lms($t)->deliver('lms.course_user.created', $payload($missing))->outcomes(), 'no persisted enrolment');
        $this->assertSame([1, 15], [$this->ledger($t), $this->balance($t, $u)]);
    }

    // ------------------------------------------------------------------ course completion

    public function testCourseCompletionNeedsAStatusTransitionAndThePersistedCompletion(): void
    {
        $t = self::freshTenant();
        [$u, $a, $b, $notDone] = [self::learner($t), self::learner($t, 2), self::learner($t, 3), self::learner($t, 4)];
        $c = $this->course();
        $this->rule($t, 'course.completed', 100);
        foreach ([$u, $a, $b] as $user) {
            $this->enrol($user, $c, 2, '2026-09-30 12:00:00');
        }
        $this->enrol($notDone, $c, 1);
        $lms = $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        $this->assertSame(['course.completed:rewarded'], $lms->outcomes(), 'lib.stats saveTrackStatusChange');
        $this->assertSame(["course.completed|$u|course:$c|completed:20260930120000"], $this->identities($lms));
        // Re-saves of an already completed enrolment, and updates that do not set the status.
        foreach ([['status' => 2, 'prev_status' => 2], ['status' => '2', 'prev_status' => '2'], ['level' => 3], ['date_begin' => '2026-10-01'], ['status' => 1, 'prev_status' => 2]] as $data) {
            $this->assertSame([], $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => $data])->outcomes(), json_encode($data));
        }
        // The variant without a previous status resolves to the same persisted completion.
        $this->assertSame(['course.completed:duplicate'], $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'date_complete' => '2026-09-30 12:00:00']])->outcomes());
        // updateUserStatusInCourse with a list of users: one event per learner.
        $this->assertSame(['course.completed:rewarded', 'course.completed:rewarded'], $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => [$a, $b], 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1, 'new_date_complete' => '']])->outcomes());
        $this->assertSame([], $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $notDone, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]])->outcomes(), 'the persisted enrolment is not completed');
        $this->assertSame(3, $this->ledger($t));
        // A genuine re-completion after a reset has a new completion date: a new occurrence.
        self::sql("UPDATE learning_courseuser SET date_complete = '2026-10-05 09:00:00' WHERE idUser = $u AND idCourse = $c");
        $this->assertSame(['course.completed:rewarded'], $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]])->outcomes());
    }

    public function testBadgeOnlyRulesWorkThroughTheLmsPath(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $badges = new BadgeCatalogService(self::db($t), new BadgeArtworkStorage(sys_get_temp_dir(), $t, static fn() => true));
        $badge = $badges->create(['name' => 'Finisher', 'description' => 'x', 'icon' => 'flag', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '0', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
        $this->rule($t, 'course.completed', 0, ['rewards' => [['type' => 'badge', 'badge' => (string)$badge]]]);
        $both = $this->rule($t, 'course.completed', 0, ['rewards' => [['type' => 'xp', 'amount' => '40'], ['type' => 'badge', 'badge' => (string)$badge]]]);
        $this->enrol($u, $c, 2, '2026-09-30 12:00:00');
        $deliver = fn() => $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        $first = $deliver();
        $this->assertSame(['course.completed:rewarded'], $first->outcomes());
        $this->assertSame(1, $this->rows('user_badges', 'tenant_id = :t AND user_id = :u', ['t' => $t, 'u' => $u]), 'one badge (max 1)');
        $this->assertSame([1, 40], [$this->ledger($t, $u), $this->balance($t, $u)], 'XP only from the rule that awards XP; no 0-XP ledger row');
        $this->assertSame(2, $this->rows('processed_events', 'tenant_id = :t AND user_id = :u AND source_type = :s', ['t' => $t, 'u' => $u, 's' => 'rule_run']), 'one execution record per applied rule');
        $this->assertSame(['course.completed:duplicate'], $deliver()->outcomes(), 'redelivery: no second grant, no second execution');
        $this->assertSame([1, 1, 2], [$this->rows('user_badges', 'tenant_id = :t AND user_id = :u', ['t' => $t, 'u' => $u]), $this->ledger($t, $u), $this->rows('processed_events', 'tenant_id = :t AND user_id = :u AND source_type = :s', ['t' => $t, 'u' => $u, 's' => 'rule_run'])]);
        $this->assertNotNull($both);
        $granted = array_values(array_filter((new \Plugin\Gamification\Admin\EventLogPresenter(self::db($t)))->rows(), static fn($r) => $r['result']['status'] === 'granted'));
        $this->assertSame(['Badge: Finisher', '+40 XP'], $granted[0]['result']['rewards'], 'the Event Log names the granted badge (once: max 1) and the XP');
    }

    // ------------------------------------------------------------------ learning objects

    public function testLearningObjectCompletionUsesFormaCompletionStatusesOnly(): void
    {
        $t = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $c = $this->course();
        $this->rule($t, 'lo.completed', 20);
        $scormOnly = $this->rule($t, 'lo.completed', 5, ['conditions' => [['field' => 'lo_type', 'operator' => 'equals', 'value' => 'scormorg']]]);
        $tracks = [];
        foreach (['scormorg' => 'completed', 'test' => 'passed', 'htmlpage' => 'incomplete', 'customlo' => 'completed', 'item' => 'attempted'] as $type => $status) {
            $lo = self::id();
            $track = self::id();
            self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($lo, $c, '$type')");
            self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete) VALUES ($lo, $u, $track, '$type', '2026-09-30 13:00:00', '$status', '2026-09-30 13:05:00')");
            $tracks[$type] = [$lo, $track];
        }
        $event = fn(string $type, string $status, string $env = 'course_lo', ?int $user = null) => ['id_reference' => $tracks[$type][0], 'id_user' => $user ?? $u, 'object_type' => $type, 'id_track' => $tracks[$type][1], 'environment' => $env,
            'old_data' => ['dateAttempt' => '2026-09-30 13:00:00', 'status' => $status], 'new_data' => ['dateAttempt' => '2026-09-30 13:00:00', 'status' => $status]];
        $lms = $this->lms($t)->deliver('lms.lo_user.updated', $event('scormorg', 'completed'));
        $this->assertSame(['lo.completed:rewarded'], $lms->outcomes());
        [$lo, $track] = $tracks['scormorg'];
        $this->assertSame(["lo.completed|$u|lo:$lo|track:$track"], $this->identities($lms));
        $this->assertSame(['rewarded', 'rewarded'], array_column($lms->dispatcher->results[0]->rules, 'status'), 'lo_type = scormorg matched');
        $this->assertSame(['lo.completed:rewarded'], $this->lms($t)->deliver('lms.lo_user.updated', $event('test', 'passed'))->outcomes(), '"passed" is a completion');
        $unfamiliar = $this->lms($t)->deliver('lms.lo_user.updated', $event('customlo', 'completed'));
        $this->assertSame(['lo.completed:rewarded'], $unfamiliar->outcomes(), 'an LO type outside the registry still completes');
        $this->assertSame('no_match', array_column($unfamiliar->dispatcher->results[0]->rules, 'status', 'rule_id')[$scormOnly], 'no lo_type: the lo_type condition does not match');
        foreach ([['htmlpage', 'incomplete'], ['item', 'attempted'], ['htmlpage', 'failed'], ['htmlpage', 'ab-initio']] as [$type, $status]) {
            $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.updated', $event($type, $status))->outcomes(), "progress ($status) is not completion");
        }
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.updated', $event('htmlpage', 'completed'))->outcomes(), 'the persisted tracking row is not completed');
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.updated', $event('scormorg', 'completed', 'games'))->outcomes(), 'not a course LO');
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.updated', $event('scormorg', 'completed', 'course_lo', $v))->outcomes(), 'the tracking row belongs to another learner');
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.updated', ['id_reference' => $lo, 'id_user' => $u, 'new_data' => ['last_complete' => '2026-09-30 13:05:00']])->outcomes(), 'status-less variant');
        $this->assertSame(['lo.completed:duplicate'], $this->lms($t)->deliver('lms.lo_user.updated', $event('scormorg', 'completed'))->outcomes(), 'every later update of a completed LO is the same occurrence');
        // A first visit that completes at once creates the tracking row as completed (lms.lo_user.created).
        [$link, $linkTrack] = [self::id(), self::id()];
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($link, $c, 'link')");
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete) VALUES ($link, $u, $linkTrack, 'link', '2026-09-30 14:00:00', 'completed', NULL)");
        $created = ['id_reference' => $link, 'id_user' => $u, 'object_type' => 'link', 'id_track' => $linkTrack, 'environment' => 'course_lo', 'data' => ['firstAttempt' => '2026-09-30 14:00:00', 'dateAttempt' => '2026-09-30 14:00:00', 'status' => 'completed']];
        $this->assertSame(['lo.completed:rewarded'], $this->lms($t)->deliver('lms.lo_user.created', $created)->outcomes());
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.created', ['data' => ['status' => 'in-progress']] + $created)->outcomes(), 'created in progress');
        $this->assertSame(['lo.completed:duplicate'], $this->lms($t)->deliver('lms.lo_user.updated', ['new_data' => ['status' => 'completed']] + $created)->outcomes(), 'created, then updated: one occurrence');
        $this->assertSame(5, $this->ledger($t, $u));
        // The adapter's normalized fields.
        $fields = (new LearningObjectCompletionEventAdapter())->normalize(['user_id' => $u, 'lo_id' => $lo, 'track_id' => $track, 'object_type' => 'scormorg'], new LmsSourceRepository(self::db(null)), new \DateTimeImmutable())[0]->fields();
        $this->assertSame(['lo_id' => $lo, 'course_id' => $c, 'lo_type' => 'scormorg'], $fields);
    }

    // ------------------------------------------------------------------ tests

    public function testTestAttemptsCompleteAlwaysAndPassOnlyOnTheServerSidePassMark(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        [$test, $ref, $track] = [self::id(), self::id(), self::id()];
        self::sql("INSERT INTO learning_test (idTest, point_type, point_required) VALUES ($test, 1, 60)");
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($ref, $c, 'test')");
        self::sql("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, date_attempt, date_end_attempt, number_of_attempt, score, score_status) VALUES ($track, $u, $ref, $test, '2026-09-30 10:00:00', '2026-09-30 10:20:00', 1, 40, 'valid')");
        $this->rule($t, 'test.completed', 5);
        $this->rule($t, 'test.passed', 50);
        $payload = ['object_test' => ['__test' => $test], 'idst' => $u, 'test_score' => '', 'date' => '2026-09-30 10:20:00'];
        $lms = $this->lms($t)->deliver('lms.test.complete', $payload);
        $this->assertSame(['test.completed:rewarded'], $lms->outcomes(), 'attempt 1 failed: completed, not passed');
        $this->assertSame(["test.completed|$u|test:$test|track:$track:attempt:1"], $this->identities($lms));
        // Attempt 2 starts: Forma marks the track "doing"; the early dispatch of the end of the attempt sees nothing new.
        self::sql("UPDATE learning_testtrack SET date_attempt = '2026-09-30 11:00:00', score_status = 'doing' WHERE idTrack = $track");
        $this->assertSame([], $this->lms($t)->deliver('lms.test.complete', $payload)->outcomes(), 'attempt not saved yet');
        // Even if the status were left "valid", an attempt started after the last end is not ended.
        self::sql("UPDATE learning_testtrack SET score_status = 'valid' WHERE idTrack = $track");
        $this->assertSame([], $this->lms($t)->deliver('lms.test.complete', $payload)->outcomes(), 'a restarted attempt is not resolved to the previous end');
        // Saved: score exactly at the pass mark.
        self::sql("UPDATE learning_testtrack SET date_end_attempt = '2026-09-30 11:20:00', number_of_attempt = 2, score = 60, score_status = 'valid' WHERE idTrack = $track");
        $second = $this->lms($t)->deliver('lms.test.complete', $payload);
        $this->assertSame(['test.completed:rewarded', 'test.passed:rewarded'], $second->outcomes());
        $this->assertSame(["test.completed|$u|test:$test|track:$track:attempt:2", "test.passed|$u|test:$test|track:$track:attempt:2"], $this->identities($second));
        $second->deliver('lms.test.complete', $payload);
        $this->assertCount(2, $second->outcomes(), 'the second dispatch of the same attempt in the request');
        $this->assertSame(['test.completed:duplicate', 'test.passed:duplicate'], $this->lms($t)->deliver('lms.test.complete', $payload)->outcomes(), 'reopening the test page later');
        $this->assertSame([3, 5 + 5 + 50], [$this->ledger($t, $u), $this->balance($t, $u)]);
        $this->assertSame([], $this->lms($t)->deliver('lms.test.complete', ['object_test' => ['__test' => $test], 'idst' => self::learner($t, 5)])->outcomes(), 'no attempt of this learner');
        $this->assertSame([], $this->lms($t)->deliver('lms.test.complete', ['object_test' => 'x', 'idst' => $u])->outcomes(), 'invalid payload');
    }

    public function testTheTestPassDecisionAndScoreComeFromPersistedState(): void
    {
        $c = $this->course();
        $source = new LmsSourceRepository(self::db(null));
        $adapter = new TestCompletionEventAdapter();
        $case = function (int $pointType, ?float $required, ?float $score, string $status) use ($c, $source, $adapter): array {
            [$test, $ref, $track, $user] = [self::id(), self::id(), self::id(), 100000 + self::id()];
            $req = $required === null ? 'NULL' : $required;
            $sc = $score === null ? 'NULL' : $score;
            self::sql("INSERT INTO learning_test (idTest, point_type, point_required) VALUES ($test, $pointType, $req)");
            self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($ref, $c, 'test')");
            self::sql("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, date_attempt, date_end_attempt, number_of_attempt, score, score_status) VALUES ($track, $user, $ref, $test, '2026-09-30 10:00:00', '2026-09-30 10:20:00', 1, $sc, '$status')");
            $events = $adapter->normalize(['user_id' => $user, 'test_id' => $test], $source, new \DateTimeImmutable());
            return [array_map(static fn($e) => $e->name(), $events), $events[0]->fields()['score'] ?? null];
        };
        $this->assertSame([['test.completed', 'test.passed'], 75.0], $case(1, 60, 75, 'valid'));
        $this->assertSame([['test.completed'], 59.99], $case(1, 60, 59.99, 'valid'), 'just under the pass mark');
        $this->assertSame([['test.completed', 'test.passed'], 60.0], $case(1, 60, 60, 'valid'), 'exactly the pass mark');
        $this->assertSame([['test.completed'], 90.0], $case(1, 60, 90, 'not_checked'), 'manual correction pending: not passed yet');
        $this->assertSame([['test.completed'], 90.0], $case(1, 60, 90, 'not_passed'), 'Forma says not passed');
        $this->assertSame([['test.completed', 'test.passed'], null], $case(1, 60, null, 'passed'), 'status-only test: passed, no score');
        $this->assertSame([['test.completed'], 90.0], $case(1, null, 90, 'valid'), 'no pass mark: cannot decide, completed only');
        $this->assertSame([['test.completed', 'test.passed'], null], $case(0, 12, 15, 'valid'), 'points test: pass on points, no percentage score');
        $this->assertSame([['test.completed'], null], $case(0, 12, null, 'valid'), 'no score: never inferred as passed');
    }

    // ------------------------------------------------------------------ certificates

    public function testCertificateEventsResolveToOneOccurrence(): void
    {
        $t = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $c = $this->course();
        [$cert, $aggCert, $assoc] = [self::id(), self::id(), self::id()];
        self::sql("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user, on_date) VALUES ($cert, $c, $u, '2026-09-30 15:00:00')");
        self::sql("INSERT INTO learning_aggregated_cert_assign (idUser, idCertificate, idAssociation, on_date) VALUES ($v, $aggCert, $assoc, '2026-09-30 15:30:00')");
        $this->rule($t, 'certificate.earned', 30);
        // Forma fires both events for one issue, one after the other.
        $lms = $this->lms($t)
            ->deliver('lms.certificate_user.assigned', ['id_user' => $u, 'id_certificate' => $cert, 'new_data' => ['on_date' => '2026-09-30 15:00:00', 'cert_file' => 'x.pdf']])
            ->deliver(CertificateEarnedEventAdapter::TIGA_EVENT, ['userIdst' => $u, 'certificateId' => $cert, 'courseId' => $c]);
        $this->assertSame(['certificate.earned:rewarded'], $lms->outcomes(), 'one logical certificate.earned');
        $this->assertSame(["certificate.earned|$u|certificate:$cert|course:$c"], $this->identities($lms));
        $this->assertSame(['certificate.earned:duplicate'], $this->lms($t)->deliver(CertificateEarnedEventAdapter::TIGA_EVENT, ['userIdst' => $u, 'certificateId' => $cert, 'courseId' => $c])->outcomes(), 'the Tiga twin alone: the same identity');
        // Re-issue (new file / date): the same assignment, a duplicate.
        self::sql("UPDATE learning_certificate_assign SET on_date = '2026-10-02 09:00:00' WHERE id_user = $u AND id_certificate = $cert");
        $this->assertSame(['certificate.earned:duplicate'], $this->lms($t)->deliver('lms.certificate_user.assigned', ['id_user' => $u, 'id_certificate' => $cert, 'new_data' => ['on_date' => '2026-10-02 09:00:00']])->outcomes());
        $agg = $this->lms($t)->deliver('lms.certificate_user.assigned', ['id_user' => $v, 'id_certificate' => $aggCert, 'new_data' => ['on_date' => '2026-09-30 15:30:00']]);
        $this->assertSame(["certificate.earned|$v|certificate:$aggCert|association:$assoc"], $this->identities($agg), 'course path certificate');
        $this->assertSame([], $this->lms($t)->deliver('lms.certificate_user.assigned', ['id_user' => $u, 'id_certificate' => $cert, 'new_data' => ['on_date' => '2026-01-01 00:00:00']])->outcomes(), 'no assignment issued at that time');
        $this->assertSame([], $this->lms($t)->deliver('lms.certificate_user.assigned', ['id_user' => $u, 'id_certificate' => $cert])->outcomes(), 'no issue date');
        $this->assertSame(2, $this->ledger($t));
    }

    // ------------------------------------------------------------------ competencies

    public function testCompetencyBulkAssignmentFansOutOneEventPerLearner(): void
    {
        $t = self::A;
        $q = self::id();
        $users = [];
        foreach (range(1100, 1119) as $user) {
            $users[$user] = 5;
            self::sql("INSERT INTO learning_competence_user (id_competence, id_user, score_got, last_assign_date) VALUES ($q, $user, 5, '2026-09-30 16:00:00')");
        }
        $users[1120] = 0;      // Forma does not insert scores <= 0
        $users[1121] = -1;
        $users[1122] = 3;      // no persisted row
        $this->rule($t, 'competency.earned', 7, ['conditions' => [['field' => 'competency_id', 'operator' => 'equals', 'value' => (string)$q]]]);
        $lms = $this->lms($t)->deliver('core.competence_user.assigned', ['id_competence' => $q, 'users' => $users]);
        $this->assertSame(array_fill(0, 20, 'competency.earned:rewarded'), $lms->outcomes(), '20 learners, 20 events');
        $ids = $this->identities($lms);
        $this->assertCount(20, array_unique($ids));
        $this->assertSame("competency.earned|1100|competency:$q|", $ids[0]);
        $this->assertSame(array_fill(0, 20, 'competency.earned:duplicate'), $this->lms($t)->deliver('core.competence_user.assigned', ['id_competence' => $q, 'users' => $users])->outcomes());
        $this->assertSame(20, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id BETWEEN 1100 AND 1122'));
    }

    // ------------------------------------------------------------------ transactions, order, deferral

    public function testInsideAnLmsTransactionEventsWaitAndKeepTheirOrder(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        [$lo, $track] = [self::id(), self::id()];
        foreach (['course.enrolled', 'lo.completed', 'course.completed'] as $event) {
            $this->rule($t, $event, 10);
        }
        $lms = $this->lms($t);
        $driver = self::$connection->driver;
        $driver->start_transaction();
        $this->enrol($u, $c);
        $lms->deliver('lms.course_user.created', ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0]);
        $lms->deliver('lms.course_user.created', ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0]);
        $this->assertSame([[], 2], [$lms->outcomes(), $lms->dispatcher->pending()], 'deferred: the LMS transaction is open');
        $this->assertCount(1, array_filter($lms->log, static fn($m) => str_contains($m, 'Deferred until the LMS transaction ends')), 'logged once per request, not per event');
        $driver->commit();
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($lo, $c, 'htmlpage')");
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete) VALUES ($lo, $u, $track, 'htmlpage', '2026-09-30 13:00:00', 'completed', '2026-09-30 13:00:00')");
        $lms->deliver('lms.lo_user.updated', ['id_reference' => $lo, 'id_user' => $u, 'object_type' => 'htmlpage', 'id_track' => $track, 'environment' => 'course_lo', 'new_data' => ['status' => 'completed']]);
        self::sql("UPDATE learning_courseuser SET status = 2, date_complete = '2026-09-30 13:01:00' WHERE idUser = $u AND idCourse = $c");
        $lms->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        $this->assertSame(['course.enrolled:rewarded', 'lo.completed:rewarded', 'course.completed:rewarded'], $lms->outcomes(), 'insertion order kept');
        $this->assertSame(0, $lms->dispatcher->pending());
        $lms->endRequest();
        $this->assertSame(3, $this->ledger($t, $u));
    }

    public function testRolledBackLmsWorkYieldsNoEventAndAnOpenTransactionIsNeverJoined(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $this->rule($t, 'course.enrolled', 10);
        $driver = self::$connection->driver;
        // Rolled back: processed at the end of the request against committed data - nothing there.
        $lms = $this->lms($t);
        $driver->start_transaction();
        $this->enrol($u, $c);
        $lms->deliver('lms.course_user.created', ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0]);
        $driver->rollback();
        $this->assertCount(1, $lms->shutdown, 'one shutdown hook');
        $lms->endRequest();
        $this->assertSame([[], 0], [$lms->outcomes(), $this->ledger($t)]);
        // Still open at the end of the request (the request died before commit): dropped, logged, never joined.
        $lms = $this->lms($t);
        $driver->start_transaction();
        $this->enrol($u, $c);
        $lms->deliver('lms.course_user.created', ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0]);
        $lms->endRequest();
        $this->assertTrue(self::db(null)->connectionInTransaction(), 'the LMS transaction is untouched');
        $driver->rollback();
        $this->assertSame([[], 0, 0], [$lms->outcomes(), $lms->dispatcher->pending(), $this->ledger($t)]);
        $this->assertStringContainsString('Dropped at end of request, the LMS transaction was never committed', implode("\n", $lms->log));
    }

    public function testEndOfRequestFlushReopensTheClosedConnectionWithTheCapturedTenant(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $this->rule($t, 'course.enrolled', 10);
        $driver = self::$connection->driver;
        $requestEnded = false;
        $scope = static function () use (&$requestEnded, $t): TenantScope {
            if ($requestEnded) {
                throw new TenantScopeException('no session at shutdown');
            }
            return TenantScope::forTenant($t);
        };
        $credentials = self::$connection->credentials();
        $lms = $this->lms(null, ['scope' => $scope, 'reopen' => static fn(): bool => Db::reopenIfClosed($driver, $credentials)]);
        $driver->start_transaction();
        $this->enrol($u, $c);
        $lms->deliver('lms.course_user.created', ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0]);
        $driver->commit();
        // Boot::finalize(): Forma closes its connection before PHP runs shutdown functions.
        $driver->close();
        $requestEnded = true;
        $this->assertFalse(Db::isOpen($driver));
        $lms->endRequest();
        $this->assertTrue(Db::isOpen($driver));
        $this->assertSame([['course.enrolled:rewarded'], 1, 1], [$lms->outcomes(), $lms->reopened, $lms->closed], 'processed on the reopened connection, then closed');
        $this->assertSame(1, $this->ledger($t, $u), 'in the tenant captured when the event fired');
    }

    public function testReopeningTheConnectionIsSafe(): void
    {
        $driver = self::$connection->driver;
        $credentials = self::$connection->credentials();
        $this->assertTrue(Db::isOpen($driver));
        $this->assertFalse(Db::reopenIfClosed($driver, $credentials), 'an open connection is left alone');
        // A transaction left open when the connection closed does not leak into the reopened session.
        $c = $this->course();
        $driver->start_transaction();
        self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, status, waiting) VALUES (1, $c, 3, 0, 0)");
        $driver->close();
        $this->assertTrue(Db::reopenIfClosed($driver, $credentials));
        $db = self::db(null);
        $this->assertFalse($db->connectionInTransaction(), 'a new session: no transaction');
        $this->assertSame(0, (int)$db->selectAcrossTenants('SELECT COUNT(*) AS n FROM {lms_courseuser} cu WHERE cu.idCourse = :c', ['c' => $c])[0]['n'], 'the uncommitted write was rolled back');
        // The plugin's own transactions still run at READ COMMITTED on the reopened session.
        $level = $db->transaction(function (Db $tx) use ($driver): string {
            $tx->selectAcrossTenants('SELECT COUNT(*) AS n FROM {settings} s');
            $sql = self::$connection->kind === 'mssql'
                ? 'SELECT transaction_isolation_level AS l FROM sys.dm_exec_sessions WHERE session_id = @@SPID'
                : 'SELECT trx_isolation_level AS l FROM information_schema.innodb_trx WHERE trx_mysql_thread_id = CONNECTION_ID()';
            return (string)($driver->fetch_assoc($driver->query($sql))['l'] ?? '');
        });
        $this->assertContains($level, ['READ COMMITTED', '2'], 'READ COMMITTED (SQL Server: 2)');
        // The reopened connection must be on the configured database.
        $driver->close();
        try {
            Db::reopenIfClosed($driver, ['name' => 'gmf_no_such_db_' . bin2hex(random_bytes(3))] + $credentials);
            $this->fail('expected the reopen to be refused');
        } catch (DbException $expected) {
            $this->assertFalse(Db::isOpen($driver), 'left closed');
        } finally {
            Db::reopenIfClosed($driver, $credentials);
        }
        $this->assertTrue(Db::isOpen($driver));
    }

    // ------------------------------------------------------------------ failure isolation

    public function testFailuresAreLoggedAndNeverReachTheLmsAction(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $this->enrol($u, $c, 2, '2026-09-30 12:00:00');
        $this->rule($t, 'course.completed', 10);
        $completion = ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]];
        $broken = $this->lms($t, ['engines' => static function (): void {
            throw new \RuntimeException('engine down');
        }]);
        $broken->deliver('lms.course_user.updated', $completion);
        $this->assertStringContainsString('Rule processing failed', implode("\n", $broken->log));
        $noTenant = $this->lms($t, ['scope' => static function (): TenantScope {
            throw new TenantScopeException('mismatch');
        }]);
        $noTenant->deliver('lms.course_user.updated', $completion);
        $this->assertStringContainsString('no trusted tenant', implode("\n", $noTenant->log));
        $this->assertSame([[], 0], [$noTenant->outcomes(), $this->ledger($t)]);
        // Garbage payloads for every connected event: no exception, nothing processed.
        $lms = $this->lms($t);
        foreach (array_keys(\Plugin\Gamification\Integration\Forma\FormaEventBridge::ADAPTERS) as $event) {
            foreach ([[], ['id_user' => 'x', 'id_course' => [], 'new_data' => 'y', 'users' => 'z', 'user' => 5, 'object_test' => null, 'idst' => -1], ['id_user' => PHP_INT_MAX, 'id_course' => 1.5]] as $args) {
                $lms->deliver($event, $args);
            }
        }
        $this->assertSame([], $lms->outcomes());
        // The engine is fine again: the event is processed normally.
        $this->assertSame(['course.completed:rewarded'], $this->lms($t)->deliver('lms.course_user.updated', $completion)->outcomes());
    }

    // ------------------------------------------------------------------ Phase 4B: coverage

    public function testAWaitingSubscriptionIsEnrolledOnceWhenApproved(): void
    {
        $t = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $c = $this->course();
        $this->rule($t, 'course.enrolled', 15);
        // Self-enrolment on a course that needs approval (or a paid cart line): created waiting.
        $this->enrol($u, $c, -2, null, 3, 1, '2026-09-30 09:00:00');
        $created = ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 1];
        $this->assertSame([], $this->lms($t)->deliver('lms.course_user.created', $created)->outcomes(), 'waiting: not enrolled yet');
        // Forma used to raise "approved" before saving it: the row still waits, nothing happens.
        $this->assertSame([], $this->lms($t)->deliver('lms.course_user.approved', ['id_user' => $u, 'id_course' => $c, 'approved_by' => 1])->outcomes());
        // Waiting-list approval / e-commerce activation, then the event.
        self::sql("UPDATE learning_courseuser SET waiting = 0, status = 0, date_inscr = '2026-09-30 11:00:00' WHERE idUser = $u AND idCourse = $c");
        $approved = $this->lms($t)->deliver('lms.course_user.approved', ['id_user' => $u, 'id_course' => $c, 'approved_by' => 1]);
        $this->assertSame(['course.enrolled:rewarded'], $approved->outcomes());
        $this->assertSame(["course.enrolled|$u|course:$c|enrolled:20260930110000"], $this->identities($approved));
        $this->assertSame(['course.enrolled:duplicate'], $this->lms($t)->deliver('lms.course_user.approved', ['id_user' => $u, 'id_course' => $c, 'approved_by' => 1])->outcomes(), 'approved twice');
        $this->assertSame(['course.enrolled:duplicate'], $this->lms($t)->deliver('lms.course_user.created', ['waiting' => 0] + $created)->outcomes(), 'created and approved are one subscription');
        // E-commerce keeps date_inscr: the approval resolves to the same subscription occurrence as its creation.
        $this->enrol($v, $c, 0, null, 3, 0, '2026-09-30 09:30:00');
        $this->assertSame(['course.enrolled:rewarded'], $this->lms($t)->deliver('lms.course_user.created', ['id_user' => $v, 'id_course' => $c, 'level' => 3, 'waiting' => 0])->outcomes());
        $this->assertSame(['course.enrolled:duplicate'], $this->lms($t)->deliver('lms.course_user.approved', ['id_user' => $v, 'id_course' => $c, 'approved_by' => 1])->outcomes());
        $this->assertSame(2, $this->ledger($t));
    }

    public function testOnlyCompleteAuthenticationIsASignIn(): void
    {
        $t = self::freshTenant();
        [$u, $v, $w] = [self::learner($t), self::learner($t, 2), self::learner($t, 3)];
        $this->rule($t, 'user.login', 10);
        self::sql("UPDATE core_user SET lastenter = '2026-09-30 08:00:00' WHERE idst IN ($u, $v, $w)");
        // Password step with a second factor required: the canonical payload says not authenticated.
        $pending = ['user' => ['__user' => $u, '2fa' => true], 'authenticated' => false, 'method' => 'password'];
        $this->assertSame([], $this->lms($t)->deliver('core.user.logged_in', $pending)->outcomes());
        // Failed / requested OTPs raise nothing. The verified OTP completes the sign-in.
        $otp = ['user' => ['__user' => $u, '2fa' => true], 'authenticated' => true, 'method' => 'otp'];
        $done = $this->lms($t)->deliver('core.user.logged_in', $otp);
        $this->assertSame(['user.login:rewarded'], $done->outcomes(), 'required2FA() stays true on the user object: the explicit flag decides');
        $this->assertSame(["user.login|$u|login|login:20260930080000"], $this->identities($done), 'the same sign-in as the password step');
        $this->assertSame(['user.login:duplicate'], $this->lms($t)->deliver('core.user.logged_in', $otp)->outcomes(), 'an OTP completion delivered twice');
        // SSO token sign-in.
        $this->assertSame(['user.login:rewarded'], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $v], 'authenticated' => true, 'method' => 'sso'])->outcomes());
        // Anything but true is not a complete sign-in; an emitter without the key falls back to required2FA().
        foreach ([null, 0, 'yes', 1] as $flag) {
            $this->assertSame([], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $w], 'authenticated' => $flag])->outcomes(), json_encode($flag));
        }
        $this->assertSame([], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $w, '2fa' => true]])->outcomes());
        $this->assertSame(['user.login:rewarded'], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $w]])->outcomes());
        $this->assertSame(3, $this->ledger($t));
    }

    public function testACorrectionThatPassesYieldsTestPassedOnceForTheSameAttempt(): void
    {
        $t = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $c = $this->course();
        [$test, $ref, $track, $track2] = [self::id(), self::id(), self::id(), self::id()];
        self::sql("INSERT INTO learning_test (idTest, point_type, point_required) VALUES ($test, 1, 60)");
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($ref, $c, 'test')");
        self::sql("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, date_attempt, date_end_attempt, number_of_attempt, score, score_status) VALUES ($track, $u, $ref, $test, '2026-09-30 10:00:00', '2026-09-30 10:20:00', 1, 40, 'valid')");
        self::sql("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, date_attempt, date_end_attempt, number_of_attempt, score, score_status) VALUES ($track2, $v, $ref, $test, '2026-09-30 10:00:00', '2026-09-30 10:20:00', 1, 70, 'not_checked')");
        $this->rule($t, 'test.completed', 5);
        $this->rule($t, 'test.passed', 50);
        $this->assertSame(['test.completed:rewarded'], $this->lms($t)->deliver('lms.test.complete', ['object_test' => ['__test' => $test], 'idst' => $u])->outcomes(), 'failed attempt');
        $corrected = fn(int $user, int $tr, string $status) => ['id_reference' => $ref, 'id_user' => $user, 'object_type' => 'test', 'id_track' => $tr, 'environment' => 'course_lo',
            'old_data' => ['status' => $status], 'new_data' => ['dateAttempt' => '2026-09-30 12:00:00', 'status' => $status]];
        // Correction that is still a fail: bonus 10 -> effective 50 < 60.
        self::sql("UPDATE learning_testtrack SET bonus_score = 10, score_status = 'valid' WHERE idTrack = $track");
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.updated', $corrected($u, $track, 'failed'))->outcomes(), 'still failed');
        // Correction to a pass: bonus 25 -> effective 65 >= 60 (TestManagement::saveTestUsersScores).
        self::sql("UPDATE learning_testtrack SET bonus_score = 25 WHERE idTrack = $track");
        $pass = $this->lms($t)->deliver('lms.lo_user.updated', $corrected($u, $track, 'passed'));
        $this->assertSame(['test.passed:rewarded'], $pass->outcomes(), 'test.passed only: no second test.completed');
        $this->assertSame(["test.passed|$u|test:$test|track:$track:attempt:1"], $this->identities($pass), 'the original attempt identity');
        $this->assertSame(['test.passed:duplicate'], $this->lms($t)->deliver('lms.lo_user.updated', $corrected($u, $track, 'passed'))->outcomes(), 'saving the corrected pass again');
        $this->assertSame(['test.completed:duplicate', 'test.passed:duplicate'], $this->lms($t)->deliver('lms.test.complete', ['object_test' => ['__test' => $test], 'idst' => $u])->outcomes(), 'reopening the test: same attempt');
        // Manual review pending (not_checked) then validated with a pass: completed once, passed once.
        $this->assertSame(['test.completed:rewarded'], $this->lms($t)->deliver('lms.test.complete', ['object_test' => ['__test' => $test], 'idst' => $v])->outcomes());
        self::sql("UPDATE learning_testtrack SET score_status = 'valid' WHERE idTrack = $track2");
        $this->assertSame(['test.passed:rewarded'], $this->lms($t)->deliver('lms.lo_user.updated', $corrected($v, $track2, 'passed'))->outcomes());
        // A correction event for someone else's tracking row resolves to nothing.
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.updated', $corrected($v, $track, 'passed'))->outcomes());
        $this->assertSame([2 * 5 + 2 * 50, 4], [$this->balance($t, $u) + $this->balance($t, $v), $this->ledger($t)]);
        // The effective score is what a percentage condition sees.
        $fields = (new TestCompletionEventAdapter())->normalize(['user_id' => $u, 'test_id' => $test], new LmsSourceRepository(self::db(null)), new \DateTimeImmutable())[0]->fields();
        $this->assertSame(65.0, $fields['score']);
    }

    public function testTimestampsAreTheApplicationClockInTheLmsTimezoneAndIdentitiesAreVerbatim(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Rome');
        try {
            $t = self::freshTenant();
            $u = self::learner($t);
            $c = $this->course();
            $daily = $this->rule($t, 'user.login', 10, ['frequency' => 'once_per_day']);
            // core_user.lastenter written by PHP, courseuser.date_complete by the database's NOW() - an hour apart.
            self::sql("UPDATE core_user SET lastenter = '2026-03-28 23:10:00' WHERE idst = $u");
            $this->enrol($u, $c, 2, '2026-03-28 22:10:00');
            $this->rule($t, 'course.completed', 100);
            $clock = static fn(string $utc) => static fn(): \DateTimeImmutable => new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
            // 22:10 UTC on 28 March = 23:10 in Rome (CET, UTC+1).
            $first = $this->lms($t, ['clock' => $clock('2026-03-28 22:10:00')])
                ->deliver('core.user.logged_in', ['user' => ['__user' => $u]])
                ->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
            $this->assertSame(['user.login:rewarded', 'course.completed:rewarded'], $first->outcomes());
            $this->assertSame(["user.login|$u|login|login:20260328231000", "course.completed|$u|course:$c|completed:20260328221000"], $this->identities($first), 'stored values, verbatim (no timezone conversion)');
            $logged = self::db($t)->select('SELECT event_name, occurred_at FROM {event_log} WHERE {tenant} ORDER BY id');
            $this->assertSame([['user.login', '2026-03-28 23:10:00'], ['course.completed', '2026-03-28 23:10:00']], array_map(static fn($r) => [$r['event_name'], substr((string)$r['occurred_at'], 0, 19)], $logged), 'one clock: when Forma raised the event, in the LMS timezone');
            // The next sign-in 50 minutes later crosses the local midnight: a new day for "once per day".
            self::sql("UPDATE core_user SET lastenter = '2026-03-29 00:00:00' WHERE idst = $u");
            $this->assertSame(['user.login:rewarded'], $this->lms($t, ['clock' => $clock('2026-03-28 23:00:00')])->deliver('core.user.logged_in', ['user' => ['__user' => $u]])->outcomes(), '00:00 on 29 March in Rome');
            // DST starts at 01:00 UTC on 29 March: 01:30 UTC is 03:30 CEST, still the same local day.
            self::sql("UPDATE core_user SET lastenter = '2026-03-29 03:30:00' WHERE idst = $u");
            $this->assertSame(['user.login:duplicate'], $this->lms($t, ['clock' => $clock('2026-03-29 01:30:00')])->deliver('core.user.logged_in', ['user' => ['__user' => $u]])->outcomes(), 'once per local day across the DST change');
            $times = array_column(self::db($t)->select('SELECT occurred_at FROM {event_log} WHERE {tenant} AND event_name = :e ORDER BY id', ['e' => 'user.login']), 'occurred_at');
            $this->assertSame(['2026-03-28 23:10:00', '2026-03-29 00:00:00', '2026-03-29 03:30:00'], array_map(static fn($v) => substr((string)$v, 0, 19), $times), 'wall-clock time in the LMS timezone, DST-aware');
            $this->assertNotNull($daily);
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testTheEventLogGroupsRepeatedDuplicateDeliveries(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        [$lo, $track] = [self::id(), self::id()];
        $this->rule($t, 'lo.completed', 20);
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($lo, $c, 'htmlpage')");
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete) VALUES ($lo, $u, $track, 'htmlpage', '2026-09-30 13:00:00', 'completed', '2026-09-30 13:00:00')");
        $visit = ['id_reference' => $lo, 'id_user' => $u, 'object_type' => 'htmlpage', 'id_track' => $track, 'environment' => 'course_lo', 'new_data' => ['status' => 'completed']];
        foreach (['10:00', '10:05', '10:10', '10:15', '10:20'] as $hhmm) {
            $this->lms($t, ['clock' => static fn() => new \DateTimeImmutable('2026-09-30 ' . $hhmm . ':00')])->deliver('lms.lo_user.updated', $visit);
        }
        $this->assertSame(5, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {event_log} WHERE {tenant}'), 'every delivery is kept (audit)');
        $rows = (new \Plugin\Gamification\Admin\EventLogPresenter(self::db($t)))->rows();
        $this->assertSame(['duplicate', 'granted'], array_column(array_column($rows, 'result'), 'status'), 'one row per outcome of the occurrence');
        $this->assertStringContainsString('delivered 4 times since 2026-09-30 10:05', $rows[0]['result']['note']);
        $this->assertSame([4, '2026-09-30T10:05:00'], [$rows[0]['raw']['duplicate_deliveries'], $rows[0]['raw']['first_delivery_at']]);
        $this->assertSame(1, $this->ledger($t));
        // Limits apply after grouping.
        $this->assertCount(1, (new \Plugin\Gamification\Admin\EventLogPresenter(self::db($t)))->rows(1));
    }

    // ------------------------------------------------------------------ admin Event Log / Overview

    public function testEventLogAndMostTriggeredRulesShowThisTenantsRealData(): void
    {
        $t = self::freshTenant();
        $other = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $c = $this->course();
        self::sql("UPDATE core_user SET firstname = 'Ada', lastname = 'Lovelace', userid = '/ada' WHERE idst = $u");
        self::sql("UPDATE core_user SET firstname = '', lastname = '', userid = '/vlearner' WHERE idst = $v");
        $completion = $this->rule($t, 'course.completed', 100);
        $c2 = $this->course();
        foreach ([[$u, $c], [$v, $c], [$u, $c2]] as [$user, $course]) {
            $this->enrol($user, $course, 2, '2026-09-30 12:00:00');
            $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $user, 'id_course' => $course, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        }
        $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]); // duplicate
        // Another tenant's activity never shows.
        $ou = self::learner($other);
        $this->rule($other, 'course.completed', 5);
        $this->enrol($ou, $c, 2, '2026-09-30 12:00:00');
        $this->lms($other)->deliver('lms.course_user.updated', ['id_user' => $ou, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]);

        $rows = (new \Plugin\Gamification\Admin\EventLogPresenter(self::db($t)))->rows();
        $this->assertCount(4, $rows, 'only this tenant');
        $this->assertNotContains($ou, array_column(array_column($rows, 'raw'), 'user'));
        $byStatus = array_count_values(array_column(array_column($rows, 'result'), 'status'));
        $this->assertSame(['granted' => 3, 'duplicate' => 1], [ 'granted' => $byStatus['granted'] ?? 0, 'duplicate' => $byStatus['duplicate'] ?? 0]);
        $ada = array_values(array_filter($rows, static fn($r) => $r['raw']['user']['id'] === $u && $r['result']['status'] === 'granted'))[0];
        $this->assertSame(['Ada Lovelace', 'AL', 'ada', 'course.completed', 'Course', 'Tenant ' . $t], [$ada['learner'], $ada['initials'], $ada['department'], $ada['event'], $ada['category'], $ada['tenant']]);
        $this->assertSame(['+100 XP'], $ada['result']['rewards']);
        $this->assertSame([['Course ID', (string)$ada['raw']['fields']['course_id']], ['LMS event', 'lms.course_user.updated']], $ada['context']);
        $this->assertSame('matched', $ada['rules'][0]['outcome']);
        $this->assertSame('vlearner', array_values(array_filter($rows, static fn($r) => $r['raw']['user']['id'] === $v))[0]['learner'], 'no name: the username');
        $this->assertSame(['event', 'event_id', 'lms_event', 'occurred_at', 'tenant', 'user', 'source', 'occurrence', 'fields'], array_keys($ada['raw']), 'normalized data only, no Forma payload');
        $dup = array_values(array_filter($rows, static fn($r) => $r['result']['status'] === 'duplicate'))[0];
        $this->assertSame('Already rewarded', $dup['result']['label']);
        $this->assertSame([], $dup['result']['rewards']);

        $top = (new \Plugin\Gamification\Repositories\RuleRepository(self::db($t)))->mostTriggered(5);
        $this->assertSame([['id' => $completion, 'name' => self::db($t)->scalar('SELECT name FROM {rules} WHERE {tenant} AND id = :id', ['id' => $completion]), 'count' => 3]], $top, 'successful executions only (the duplicate does not count)');
        $this->assertSame([], (new \Plugin\Gamification\Repositories\RuleRepository(self::db(self::freshTenant())))->mostTriggered(5));
    }

    // ------------------------------------------------------------------ real Forma event system

    /** Runs Forma events through lib.events.php + the plugin's Event.php in a separate process. */
    private function triggerThroughForma(?int $tenant, array $ops, bool $broken = false): array
    {
        $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/forma-events-worker.php', self::$connection->kind, self::$connection->name, $tenant === null ? 'enterprise' : (string)$tenant, json_encode($ops)];
        if ($broken) {
            $cmd[] = 'broken';
        }
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $decoded = json_decode(trim((string)$out), true);
        $this->assertIsArray($decoded, $out . $err);
        $this->assertTrue($decoded['ok'], $decoded['error'] ?? '');
        return $decoded;
    }

    public function testRealFormaEventsReachRuleEngineThroughEventPhp(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        foreach (['user.login', 'course.enrolled', 'course.completed', 'certificate.earned'] as $event) {
            $this->rule($t, $event, 10);
        }
        self::sql("UPDATE core_user SET lastenter = '2026-09-30 07:00:00' WHERE idst = $u");
        $this->enrol($u, $c, 2, '2026-09-30 12:00:00');
        $cert = self::id();
        self::sql("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user, on_date) VALUES ($cert, $c, $u, '2026-09-30 15:00:00')");
        $ops = [
            ['event' => 'core.user.logged_in', 'args' => ['user' => ['__user' => $u]]],
            ['event' => 'lms.course_user.created', 'args' => ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0]],
            ['event' => 'lms.course_user.updated', 'args' => ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]],
            ['event' => 'lms.certificate_user.assigned', 'args' => ['id_user' => $u, 'id_certificate' => $cert, 'new_data' => ['on_date' => '2026-09-30 15:00:00']]],
            // Not registered: the Tiga twin and an unrelated event reach no Gamification listener.
            ['event' => 'core.tiga.certificate_issued', 'args' => ['userIdst' => $u, 'certificateId' => $cert, 'courseId' => $c]],
            ['event' => 'lms.course.created', 'args' => ['id_course' => $c]],
        ];
        $r = $this->triggerThroughForma($t, $ops);
        $this->assertStringEndsWith('lib/lib.events.php', $r['events'], "Forma's own Events class");
        $this->assertSame(['user.login:rewarded', 'course.enrolled:rewarded', 'course.completed:rewarded', 'certificate.earned:rewarded'], $r['outcomes']);
        $this->assertSame(array_fill(0, 6, true), $r['returned'], 'every trigger returned its arguments to the LMS');
        $this->assertSame([4, 40], [$this->ledger($t, $u), $this->balance($t, $u)]);
        $this->assertSame(4, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {event_log} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'each event logged');
        // A reload / second request: duplicates only.
        $again = $this->triggerThroughForma($t, $ops);
        $this->assertSame(['user.login:duplicate', 'course.enrolled:duplicate', 'course.completed:duplicate', 'certificate.earned:duplicate'], $again['outcomes']);
        $this->assertSame(4, $this->ledger($t, $u));
        // Gamification broken: the LMS action still completes (the trigger returns normally).
        $broken = $this->triggerThroughForma($t, [['event' => 'lms.course_user.updated', 'args' => ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]]], true);
        $this->assertSame([true], $broken['returned']);
        $this->assertStringContainsString('Rule processing failed', implode("\n", $broken['log']));
    }

    // ------------------------------------------------------------------ concurrency

    /** @return array<string, array{0: string}> */
    public static function concurrentDeliveries(): array
    {
        return [
            'course.completed' => ['course.completed'],
            'test.completed' => ['test.completed'],
            'certificate.earned' => ['certificate.earned'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('concurrentDeliveries')]
    public function testConcurrentDuplicateDeliveryRewardsOnce(string $event): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $this->rule($t, $event, 25);
        if ($event === 'course.completed') {
            $this->enrol($u, $c, 2, '2026-09-30 12:00:00');
            $forma = ['lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]];
        } elseif ($event === 'test.completed') {
            [$test, $ref, $track] = [self::id(), self::id(), self::id()];
            self::sql("INSERT INTO learning_test (idTest, point_type, point_required) VALUES ($test, 1, 60)");
            self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($ref, $c, 'test')");
            self::sql("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, date_attempt, date_end_attempt, number_of_attempt, score, score_status) VALUES ($track, $u, $ref, $test, '2026-09-30 10:00:00', '2026-09-30 10:20:00', 1, 50, 'valid')");
            $forma = ['lms.test.complete', ['object_test' => ['__test' => $test], 'idst' => $u]];
        } else {
            $cert = self::id();
            self::sql("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user, on_date) VALUES ($cert, $c, $u, '2026-09-30 15:00:00')");
            $forma = ['lms.certificate_user.assigned', ['id_user' => $u, 'id_certificate' => $cert, 'new_data' => ['on_date' => '2026-09-30 15:00:00']]];
        }
        $results = $this->runConcurrently($t, array_fill(0, 4, ['type' => 'forma', 'event' => $forma[0], 'args' => $forma[1]]));
        $outcomes = [];
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
            $this->assertSame([], $r['log'], 'no failure in any worker');
            $outcomes = array_merge($outcomes, $r['outcomes']);
        }
        sort($outcomes);
        $this->assertSame([$event . ':duplicate', $event . ':duplicate', $event . ':duplicate', $event . ':rewarded'], $outcomes);
        $this->assertSame([1, 25], [$this->ledger($t, $u), $this->balance($t, $u)]);
    }
}
