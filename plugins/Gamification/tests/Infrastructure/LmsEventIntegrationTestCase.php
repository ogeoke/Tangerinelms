<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Infrastructure\TenantScopeException;
use Plugin\Gamification\Integration\Tangerine365\CertificateEarnedEventAdapter;
use Plugin\Gamification\Integration\Tangerine365\LearningObjectCompletionEventAdapter;
use Plugin\Gamification\Integration\Tangerine365\TestCompletionEventAdapter;
use Plugin\Gamification\Repositories\LmsSourceRepository;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Tests\Support\LmsBridge;

/**
 * Phase 4A end to end on a real server: Tangerine365 event payload -> adapter ->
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
            'CREATE TABLE learning_commontrack (idReference INT NOT NULL, idUser INT NOT NULL, idTrack INT NOT NULL, objectType VARCHAR(20) NOT NULL, dateAttempt DATETIME NULL, status VARCHAR(20) NOT NULL, first_complete DATETIME NULL, last_complete DATETIME NULL, PRIMARY KEY (idTrack, objectType))',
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
        return new LmsBridge(self::db(null), $tenant, $o['scope'] ?? null, $o['engines'] ?? null, $o['clock'] ?? null, $o['delivery'] ?? null, $o['actor'] ?? null);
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
        $this->assertSame(['user.login:rewarded', 'user.login:already-queued'], $lms->outcomes(), 'the same identity is queued once');
        $this->assertSame(['user.login:already-queued'], $this->lms($t)->deliver('core.user.logged_in', ['user' => ['__user' => $u]])->outcomes(), 'a reload / redelivery: the occurrence is already in the outbox');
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
        $this->assertSame(['course.enrolled:already-queued'], $this->lms($t)->deliver('lms.course_user.created', $payload($u))->outcomes());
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
        $this->assertSame(['course.completed:already-queued'], $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'date_complete' => '2026-09-30 12:00:00']])->outcomes());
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
        $this->assertSame(['course.completed:already-queued'], $deliver()->outcomes(), 'redelivery: no second grant, no second execution');
        $this->assertSame([1, 1, 2], [$this->rows('user_badges', 'tenant_id = :t AND user_id = :u', ['t' => $t, 'u' => $u]), $this->ledger($t, $u), $this->rows('processed_events', 'tenant_id = :t AND user_id = :u AND source_type = :s', ['t' => $t, 'u' => $u, 's' => 'rule_run'])]);
        $this->assertNotNull($both);
        $granted = array_values(array_filter((new \Plugin\Gamification\Admin\EventLogPresenter(self::db($t)))->rows(), static fn($r) => $r['result']['status'] === 'granted'));
        $this->assertSame(['Badge: Finisher', '+40 XP'], $granted[0]['result']['rewards'], 'the Event Log names the granted badge (once: max 1) and the XP');
    }

    // ------------------------------------------------------------------ learning objects

    public function testLearningObjectCompletionUsesTangerine365CompletionStatusesOnly(): void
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
        $this->assertSame(['lo.completed:already-queued'], $this->lms($t)->deliver('lms.lo_user.updated', $event('scormorg', 'completed'))->outcomes(), 'every later update of a completed LO is the same occurrence');
        // A first visit that completes at once creates the tracking row as completed (lms.lo_user.created), before Tangerine365
        // records the first completion (Track_Object::_setCourseCompleted writes first_complete right after, then raises a
        // status-less lms.lo_user.updated with it): the completion is emitted from the status event, completed now.
        [$link, $linkTrack] = [self::id(), self::id()];
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($link, $c, 'link')");
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete) VALUES ($link, $u, $linkTrack, 'link', '2026-09-30 14:00:00', 'completed', NULL)");
        $created = ['id_reference' => $link, 'id_user' => $u, 'object_type' => 'link', 'id_track' => $linkTrack, 'environment' => 'course_lo', 'data' => ['firstAttempt' => '2026-09-30 14:00:00', 'dateAttempt' => '2026-09-30 14:00:00', 'status' => 'completed']];
        $first = $this->lms($t)->deliver('lms.lo_user.created', $created);
        $this->assertSame(['lo.completed:rewarded'], $first->outcomes(), 'never completed before: the first completion, now');
        $this->assertSame(["lo.completed|$u|lo:$link|track:$linkTrack"], $this->identities($first), 'the same occurrence identity as before');
        self::sql("UPDATE learning_commontrack SET first_complete = '2026-09-30 14:00:00', last_complete = '2026-09-30 14:00:00' WHERE idTrack = $linkTrack");
        $recorded = ['id_reference' => $link, 'id_user' => $u, 'object_type' => 'link', 'id_track' => $linkTrack, 'environment' => 'course_lo',
            'old_data' => ['last_complete' => null, 'first_complete' => null], 'new_data' => ['last_complete' => '2026-09-30 14:00:00', 'first_complete' => '2026-09-30 14:00:00']];
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.updated', $recorded)->outcomes(), "Tangerine365's status-less first-completion record is not used");
        $this->assertSame([], $this->lms($t)->deliver('lms.lo_user.created', ['data' => ['status' => 'in-progress']] + $created)->outcomes(), 'created in progress');
        $this->assertSame(['lo.completed:already-queued'], $this->lms($t)->deliver('lms.lo_user.updated', ['new_data' => ['status' => 'completed']] + $created)->outcomes(), 'created, then updated: one occurrence');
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
        // Attempt 2 starts: Tangerine365 marks the track "doing"; the early dispatch of the end of the attempt sees nothing new.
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
        $this->assertSame(['test.completed:rewarded', 'test.passed:rewarded', 'test.completed:already-queued', 'test.passed:already-queued'], $second->outcomes(), 'the second dispatch of the same attempt in the request');
        $this->assertSame(['test.completed:already-queued', 'test.passed:already-queued'], $this->lms($t)->deliver('lms.test.complete', $payload)->outcomes(), 'reopening the test page later');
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
        $this->assertSame([['test.completed'], 90.0], $case(1, 60, 90, 'not_passed'), 'Tangerine365 says not passed');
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
        // Tangerine365 fires both events for one issue, one after the other.
        $lms = $this->lms($t)
            ->deliver('lms.certificate_user.assigned', ['id_user' => $u, 'id_certificate' => $cert, 'new_data' => ['on_date' => '2026-09-30 15:00:00', 'cert_file' => 'x.pdf']])
            ->deliver(CertificateEarnedEventAdapter::TIGA_EVENT, ['userIdst' => $u, 'certificateId' => $cert, 'courseId' => $c]);
        $this->assertSame(['certificate.earned:rewarded', 'certificate.earned:already-queued'], $lms->outcomes(), 'one logical certificate.earned');
        $this->assertSame(["certificate.earned|$u|certificate:$cert|course:$c"], $this->identities($lms));
        $this->assertSame(['certificate.earned:already-queued'], $this->lms($t)->deliver(CertificateEarnedEventAdapter::TIGA_EVENT, ['userIdst' => $u, 'certificateId' => $cert, 'courseId' => $c])->outcomes(), 'the Tiga twin alone: the same identity');
        // Re-issue (new file / date): the same assignment, a duplicate.
        self::sql("UPDATE learning_certificate_assign SET on_date = '2026-10-02 09:00:00' WHERE id_user = $u AND id_certificate = $cert");
        $this->assertSame(['certificate.earned:already-queued'], $this->lms($t)->deliver('lms.certificate_user.assigned', ['id_user' => $u, 'id_certificate' => $cert, 'new_data' => ['on_date' => '2026-10-02 09:00:00']])->outcomes());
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
        $users[1120] = 0;      // Tangerine365 does not insert scores <= 0
        $users[1121] = -1;
        $users[1122] = 3;      // no persisted row
        $this->rule($t, 'competency.earned', 7, ['conditions' => [['field' => 'competency_id', 'operator' => 'equals', 'value' => (string)$q]]]);
        $lms = $this->lms($t)->deliver('core.competence_user.assigned', ['id_competence' => $q, 'users' => $users]);
        $this->assertSame(array_fill(0, 20, 'competency.earned:rewarded'), $lms->outcomes(), '20 learners, 20 events');
        $ids = $this->identities($lms);
        $this->assertCount(20, array_unique($ids));
        $this->assertSame("competency.earned|1100|competency:$q|", $ids[0]);
        $this->assertSame(array_fill(0, 20, 'competency.earned:already-queued'), $this->lms($t)->deliver('core.competence_user.assigned', ['id_competence' => $q, 'users' => $users])->outcomes());
        $this->assertSame(20, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id BETWEEN 1100 AND 1122'));
    }

    // ------------------------------------------------------------------ transactions and the event outbox

    private function outboxRows(?int $tenant, ?string $status = null): int
    {
        $where = $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant;
        return (int)self::db(null)->selectAcrossTenants('SELECT COUNT(*) AS n FROM {event_outbox} o WHERE o.' . $where . ($status === null ? '' : ' AND o.status = :s'), $status === null ? [] : ['s' => $status])[0]['n'];
    }

    private function outboxRow(?int $tenant, string $event): array
    {
        $where = $tenant === null ? 'o.tenant_id IS NULL' : 'o.tenant_id = ' . $tenant;
        $row = self::db(null)->selectAcrossTenants('SELECT o.* FROM {event_outbox} o WHERE ' . $where . ' AND o.event_name = :e ORDER BY o.id DESC', ['e' => $event], 1)[0] ?? null;
        $this->assertNotNull($row, "an outbox row for $event");
        return $row;
    }

    private static function at(string $utc): callable
    {
        return static fn(): \DateTimeImmutable => new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    public function testInsideAnLmsTransactionEventsAreQueuedWithTheLmsWorkAndTheWorkerProcessesThem(): void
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
        $this->assertSame(['course.enrolled:queued', 'course.enrolled:already-queued'], $lms->outcomes(), 'queued in the LMS transaction (normalized from what it wrote), not processed');
        $this->assertTrue(self::db(null)->connectionInTransaction(), 'the LMS transaction is still open: the outbox INSERT joined it, nothing committed it');
        $this->assertCount(1, array_filter($lms->log, static fn($m) => str_contains($m, 'Queued for the event worker')), 'logged once per request, not per event');
        $driver->commit();
        $this->assertSame([1, 0], [$this->outboxRows($t, 'pending'), $this->ledger($t)], 'committed with the enrolment; no reward yet');
        // Outside a transaction: processed inline, in the request.
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($lo, $c, 'htmlpage')");
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete) VALUES ($lo, $u, $track, 'htmlpage', '2026-09-30 13:00:00', 'completed', '2026-09-30 13:00:00')");
        $lms->deliver('lms.lo_user.updated', ['id_reference' => $lo, 'id_user' => $u, 'object_type' => 'htmlpage', 'id_track' => $track, 'environment' => 'course_lo', 'new_data' => ['status' => 'completed']]);
        self::sql("UPDATE learning_courseuser SET status = 2, date_complete = '2026-09-30 13:01:00' WHERE idUser = $u AND idCourse = $c");
        $lms->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        $this->assertSame(['lo.completed:rewarded', 'course.completed:rewarded'], array_slice($lms->outcomes(), 2));
        // The worker processes the enrolment queued in the transaction.
        $stats = $lms->worker()->run(100, 10.0, 25, TenantScope::forTenant($t));
        $this->assertSame([1, 1, 0, 0], [$stats['claimed'], $stats['processed'], $stats['retried'], $stats['failed']]);
        $this->assertSame([3, 3, 0], [$this->ledger($t, $u), $this->outboxRows($t, 'processed'), $this->outboxRows($t, 'pending')]);
        $this->assertSame(0, $lms->worker()->run(100, 10.0, 25, TenantScope::forTenant($t))['claimed'], 'nothing left');
        // An inline budget: the rest of a large burst waits for the worker.
        $this->assertSame(25, \Plugin\Gamification\Integration\LmsEventDispatcher::INLINE_LIMIT);
    }

    public function testRolledBackLmsWorkLeavesNoOutboxRowAndCommittedWorkIsRewardedOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $this->rule($t, 'course.enrolled', 10);
        $driver = self::$connection->driver;
        $enrolment = ['id_user' => $u, 'id_course' => $c, 'level' => 3, 'waiting' => 0];
        // Rolled back: the outbox row goes with the enrolment.
        $lms = $this->lms($t);
        $driver->start_transaction();
        $this->enrol($u, $c);
        $lms->deliver('lms.course_user.created', $enrolment);
        $this->assertSame(['course.enrolled:queued'], $lms->outcomes());
        $this->assertSame(1, $this->outboxRows($t), 'visible inside the LMS transaction');
        $driver->rollback();
        $this->assertSame([0, 0, 0], [$this->outboxRows($t), $this->ledger($t), $this->rows('event_log', 'tenant_id = :t', ['t' => $t])], 'no row, no reward, no Event Log record');
        $this->assertSame(0, $lms->worker()->run(100, 10.0, 25, TenantScope::forTenant($t))['claimed']);
        // Repeated and committed: one row, the worker rewards it once.
        $lms = $this->lms($t);
        $driver->start_transaction();
        $this->enrol($u, $c);
        $lms->deliver('lms.course_user.created', $enrolment);
        $driver->commit();
        $this->assertSame([1, 0], [$this->outboxRows($t, 'pending'), $this->ledger($t)]);
        $this->assertSame(1, $lms->worker()->run(100, 10.0, 25, TenantScope::forTenant($t))['processed']);
        $this->assertSame(0, $lms->worker()->run(100, 10.0, 25, TenantScope::forTenant($t))['claimed']);
        $this->assertSame([1, 10, 1], [$this->ledger($t, $u), $this->balance($t, $u), $this->rows('event_log', 'tenant_id = :t AND result = :r', ['t' => $t, 'r' => 'rewarded'])]);
        // A lost enqueue race inside an LMS transaction (duplicate-key error) does not end that transaction.
        $this->assertSame(['course.enrolled:already-queued'], $this->lms($t)->deliver('lms.course_user.created', $enrolment)->outcomes());
        $hash = $this->outboxRow($t, 'course.enrolled')['dedupe_hash'];
        $at = new \DateTimeImmutable('2026-10-01 10:00:00');
        $org = self::id();
        $driver->start_transaction();
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($org, $c, 'htmlpage')");
        try {
            self::db($t)->insert('event_outbox', ['dedupe_hash' => $hash, 'event_name' => 'course.enrolled', 'user_id' => $u, 'source_ref' => 'course:' . $c, 'occurred_at' => $at, 'status' => 'pending', 'attempts' => 0, 'available_at' => $at, 'created_at' => $at]);
            $this->fail('duplicate identity');
        } catch (DbException $expected) {
        }
        $this->assertNull((new \Plugin\Gamification\Repositories\OutboxRepository(self::db($t)))->enqueue(
            \Plugin\Gamification\Events\NormalizedEvent::create('course.enrolled', $u, $at, ['course_id' => $c], 'enrolled:20260930100000'), null, $at
        ), 'insertIfAbsent: recognised as already queued');
        $this->assertTrue(self::db(null)->connectionInTransaction(), 'the LMS transaction survives the statement error');
        $driver->commit();
        $this->assertSame([1, 1], [$this->outboxRows($t), (int)self::db(null)->selectAcrossTenants('SELECT COUNT(*) AS n FROM {lms_organization} o WHERE o.idOrg = :o', ['o' => $org])[0]['n']], 'the LMS work committed');
    }

    public function testOutboxRowsAreUniquePerTenantOccurrenceAndEventIncludingEnterprise(): void
    {
        $at = new \DateTimeImmutable('2026-10-01 10:00:00', new \DateTimeZone('UTC'));
        $event = fn(string $name, int $user, string $occurrence = 'track:9:attempt:1') => \Plugin\Gamification\Events\NormalizedEvent::create($name, $user, $at, ['test_id' => 9, 'attempt' => 1], $occurrence);
        $a = self::freshTenant();
        $b = self::freshTenant();
        $enterprise = new \Plugin\Gamification\Repositories\OutboxRepository(self::db(null));
        $tenantA = new \Plugin\Gamification\Repositories\OutboxRepository(self::db($a));
        $tenantB = new \Plugin\Gamification\Repositories\OutboxRepository(self::db($b));
        $u = 70000 + self::id();
        $this->assertNotNull($enterprise->enqueue($event('test.completed', $u), 'lms.test.complete', $at));
        $this->assertNull($enterprise->enqueue($event('test.completed', $u), 'lms.test.complete', $at), 'Enterprise (tenant_id IS NULL): the same occurrence twice is one row');
        $this->assertNotNull($enterprise->enqueue($event('test.passed', $u), 'lms.test.complete', $at), 'same occurrence, other event: its own row');
        $this->assertNotNull($enterprise->enqueue($event('test.completed', $u, 'track:9:attempt:2'), 'lms.test.complete', $at), 'same learner, next attempt');
        $this->assertNotNull($enterprise->enqueue($event('test.completed', $u + 1), 'lms.test.complete', $at), 'another learner');
        $this->assertNotNull($tenantA->enqueue($event('test.completed', $u), 'lms.test.complete', $at), 'another tenant');
        $this->assertNull($tenantA->enqueue($event('test.completed', $u), 'lms.test.complete', $at));
        $this->assertNotNull($tenantB->enqueue($event('test.completed', $u), 'lms.test.complete', $at));
        $this->assertSame([3, 1, 1, 1], [$this->outboxRowsFor(null, $u), $this->outboxRowsFor(null, $u + 1), $this->outboxRowsFor($a, $u), $this->outboxRowsFor($b, $u)]);
        // The database itself refuses a second Enterprise row for one identity (the unique hash, not the pre-check).
        $row = self::db(null)->selectAcrossTenants('SELECT o.dedupe_hash FROM {event_outbox} o WHERE o.tenant_id IS NULL AND o.user_id = :u ORDER BY o.id', ['u' => $u], 1)[0];
        try {
            self::db(null)->insert('event_outbox', ['dedupe_hash' => $row['dedupe_hash'], 'event_name' => 'test.completed', 'user_id' => $u, 'source_ref' => 'test:9', 'occurred_at' => $at, 'status' => 'pending', 'attempts' => 0, 'available_at' => $at, 'created_at' => $at]);
            $this->fail('the unique index must refuse it');
        } catch (DbException $expected) {
            $this->assertSame(3, $this->outboxRowsFor(null, $u));
        }
        // Bounded payload; nothing but the normalized event is stored.
        $stored = self::db(null)->selectAcrossTenants('SELECT o.* FROM {event_outbox} o WHERE o.tenant_id IS NULL AND o.user_id = :u ORDER BY o.id', ['u' => $u], 1)[0];
        $this->assertSame(['{"test_id":9,"attempt":1}', 'test:9', 'track:9:attempt:1', 'lms.test.complete', '2026-10-01 10:00:00'], [$stored['fields_json'], $stored['source_ref'], $stored['occurrence'], $stored['raw_event'], substr((string)$stored['occurred_at'], 0, 19)]);
    }

    private function outboxRowsFor(?int $tenant, int $user): int
    {
        return (int)self::db(null)->selectAcrossTenants('SELECT COUNT(*) AS n FROM {event_outbox} o WHERE o.' . ($tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant) . ' AND o.user_id = :u', ['u' => $user])[0]['n'];
    }

    // ------------------------------------------------------------------ the worker: leases, crashes, retries

    /** Queues one completion for $users in tenant $t inside an LMS transaction (so nothing runs inline). */
    private function queueCompletions(?int $t, array $users, int $course): void
    {
        $lms = $this->lms($t, ['delivery' => self::at('2026-10-01 09:00:00')]);
        self::$connection->driver->start_transaction();
        foreach ($users as $user) {
            $this->enrol($user, $course, 2, '2026-09-30 12:00:00');
            $lms->deliver('lms.course_user.updated', ['id_user' => $user, 'id_course' => $course, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        }
        self::$connection->driver->commit();
    }

    public function testAWorkerThatDiesBeforeProcessingLeavesTheRowToTheNextClaimAfterTheLease(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $this->rule($t, 'course.completed', 40);
        $this->queueCompletions($t, [$u], $c);
        $lms = $this->lms($t);
        $crash = static function (string $stage): void {
            if ($stage === 'claimed') {
                throw new \LogicException('worker killed');
            }
        };
        try {
            $lms->worker(self::at('2026-10-01 10:00:00'), ['lease' => 300], $crash)->run(10, 10.0, 10, TenantScope::forTenant($t));
            $this->fail('the simulated crash');
        } catch (\LogicException $killed) {
        }
        $row = $this->outboxRow($t, 'course.completed');
        $this->assertSame(['processing', 1, 0], [$row['status'], (int)$row['attempts'], $this->ledger($t)], 'claimed, leased, not processed');
        $this->assertSame(0, $lms->worker(self::at('2026-10-01 10:04:59'))->run(10, 10.0, 10, TenantScope::forTenant($t))['claimed'], 'nobody else takes it while the lease holds');
        $stats = $lms->worker(self::at('2026-10-01 10:05:00'))->run(10, 10.0, 10, TenantScope::forTenant($t));
        $this->assertSame([1, 1], [$stats['claimed'], $stats['processed']], 'the expired lease is recovered');
        $this->assertSame(['processed', 2, 1, 40], [$this->outboxRow($t, 'course.completed')['status'], (int)$this->outboxRow($t, 'course.completed')['attempts'], $this->ledger($t, $u), $this->balance($t, $u)]);
    }

    public function testAWorkerThatDiesAfterTheRewardIsRetriedAsADuplicateAndPaysOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $badges = new BadgeCatalogService(self::db($t), new BadgeArtworkStorage(sys_get_temp_dir(), $t, static fn() => true));
        $badge = $badges->create(['name' => 'Done', 'description' => 'x', 'icon' => 'flag', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '0', 'max_obtainable' => '3', 'active' => '1'], null, self::ADMIN);
        $this->rule($t, 'course.completed', 40);
        $this->rule($t, 'course.completed', 0, ['rewards' => [['type' => 'badge', 'badge' => (string)$badge]]]);
        $this->rule($t, 'course.completed', 0, ['rewards' => [['type' => 'xp', 'amount' => '5'], ['type' => 'badge', 'badge' => (string)$badge]]]);
        $this->queueCompletions($t, [$u], $c);
        $lms = $this->lms($t);
        $crash = static function (string $stage): void {
            if ($stage === 'handled') {
                throw new \LogicException('worker killed after RuleEngine');
            }
        };
        try {
            $lms->worker(self::at('2026-10-01 10:00:00'), [], $crash)->run(10, 10.0, 10, TenantScope::forTenant($t));
            $this->fail('the simulated crash');
        } catch (\LogicException $killed) {
        }
        $this->assertSame(['processing', 2, 45, 2], [$this->outboxRow($t, 'course.completed')['status'], $this->ledger($t, $u), $this->balance($t, $u), $this->rows('user_badges', 'tenant_id = :t AND user_id = :u', ['t' => $t, 'u' => $u])], 'paid (XP only, badge only, XP + badge), not marked');
        $retry = $lms->worker(self::at('2026-10-01 10:06:00'));
        $this->assertSame(1, $retry->run(10, 10.0, 10, TenantScope::forTenant($t))['processed']);
        $this->assertSame('duplicate', $retry->results[0]->status, 'RuleEngine recognises the occurrence');
        $this->assertSame(['duplicate', 'duplicate', 'duplicate'], array_column($retry->results[0]->rules, 'status'));
        $this->assertSame(['processed', 2, 45, 2], [$this->outboxRow($t, 'course.completed')['status'], $this->ledger($t, $u), $this->balance($t, $u), $this->rows('user_badges', 'tenant_id = :t AND user_id = :u', ['t' => $t, 'u' => $u])], 'XP and badges exactly once');
        $this->assertSame(3, $this->rows('processed_events', 'tenant_id = :t AND user_id = :u AND source_type = :s', ['t' => $t, 'u' => $u, 's' => 'rule_run']));
    }

    public function testTransientFailuresBackOffPermanentOnesFailAndAPoisonEventNeverStopsTheBatch(): void
    {
        $t = self::freshTenant();
        $c = $this->course();
        $this->rule($t, 'course.completed', 10);
        $users = [];
        $users = $this->manyLearners($t, 30);
        $this->queueCompletions($t, $users, $c);
        $ids = array_map(static fn($r) => (int)$r['id'], self::db(null)->selectAcrossTenants('SELECT o.id FROM {event_outbox} o WHERE o.tenant_id = :t ORDER BY o.id', ['t' => $t]));
        $this->assertCount(30, $ids);
        // #20 is poison: tampered with after it was queued (no longer the event of its identity).
        self::sql('UPDATE learning_gamification_event_outbox SET user_id = 1 WHERE id = ' . $ids[19]);
        // #5's learner engine fails transiently (a database error inside RuleEngine).
        $flaky = $users[4];
        $engines = static fn(Db $db) => new class($db, $flaky) {
            private $engine;
            private int $flaky;

            public function __construct(Db $db, int $flaky)
            {
                $this->engine = new \Plugin\Gamification\Services\RuleEngine($db, null, new \DateTimeZone('UTC'));
                $this->flaky = $flaky;
            }

            public function handle($event, $raw = null)
            {
                if ($event->userId() === $this->flaky) {
                    throw new \RuntimeException('deadlock found when trying to get lock');
                }
                return $this->engine->handle($event, $raw);
            }
        };
        $lms = $this->lms($t, ['engines' => $engines]);
        $stats = $lms->worker(self::at('2026-10-01 10:00:00'), ['max_attempts' => 3])->run(100, 30.0, 7, TenantScope::forTenant($t));
        $this->assertSame([30, 28, 1, 1], [$stats['claimed'], $stats['processed'], $stats['retried'], $stats['failed']], 'every other event processed, in batches of 7');
        $poison = $this->outboxRowById($ids[19]);
        $this->assertSame('failed', $poison['status']);
        $this->assertStringStartsWith('Invalid event: the row does not match its identity', (string)$poison['last_error']);
        $flakyRow = $this->outboxRowById($ids[4]);
        $this->assertSame(['pending', 1, '2026-10-01 10:01:00'], [$flakyRow['status'], (int)$flakyRow['attempts'], substr((string)$flakyRow['available_at'], 0, 19)], 'retried after 1 minute, not in a tight loop');
        $this->assertSame(0, $lms->worker(self::at('2026-10-01 10:00:59'), ['max_attempts' => 3])->run(100, 10.0, 7, TenantScope::forTenant($t))['claimed'], 'not before its backoff');
        $lms->worker(self::at('2026-10-01 10:01:00'), ['max_attempts' => 3])->run(100, 10.0, 7, TenantScope::forTenant($t));
        $this->assertSame(['pending', 2, '2026-10-01 10:06:00'], [$this->outboxRowById($ids[4])['status'], (int)$this->outboxRowById($ids[4])['attempts'], substr((string)$this->outboxRowById($ids[4])['available_at'], 0, 19)], 'then 5 minutes');
        $lms->worker(self::at('2026-10-01 10:06:00'), ['max_attempts' => 3])->run(100, 10.0, 7, TenantScope::forTenant($t));
        $gaveUp = $this->outboxRowById($ids[4]);
        $this->assertSame(['failed', 3], [$gaveUp['status'], (int)$gaveUp['attempts']], 'terminal after max attempts - kept, not deleted');
        $this->assertStringContainsString('Gave up after 3 attempts', (string)$gaveUp['last_error']);
        $this->assertStringNotContainsString('SELECT', (string)$gaveUp['last_error']);
        $this->assertSame(28, $this->ledger($t));
        // A learner outside the row's tenant can never succeed: rejected -> failed at once.
        $stranger = self::learner(self::freshTenant());
        $this->enrol($stranger, $c, 2, '2026-09-30 12:00:00');
        $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $stranger, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        $rejected = $this->outboxRowsFor($t, $stranger);
        $this->assertSame(1, $rejected);
        $row = self::db(null)->selectAcrossTenants('SELECT o.status, o.attempts, o.last_error FROM {event_outbox} o WHERE o.tenant_id = :t AND o.user_id = :u', ['t' => $t, 'u' => $stranger])[0];
        $this->assertSame(['failed', 1], [$row['status'], (int)$row['attempts']]);
        $this->assertStringStartsWith('Rejected:', (string)$row['last_error']);
        // Manual retry: the same row, the same identity, a fresh attempt budget.
        $repo = new \Plugin\Gamification\Repositories\OutboxRepository(self::db(null));
        $hash = $gaveUp['dedupe_hash'];
        $this->assertSame(1, $repo->retryFailed(new \DateTimeImmutable('2026-10-01 11:00:00', new \DateTimeZone('UTC')), $ids[4]));
        $again = $this->outboxRowById($ids[4]);
        $this->assertSame(['pending', 0, $hash], [$again['status'], (int)$again['attempts'], $again['dedupe_hash']]);
        $this->assertSame(1, $this->lms($t)->worker(self::at('2026-10-01 11:00:00'))->run(100, 10.0, 7, TenantScope::forTenant($t))['processed'], 'the default engine now succeeds');
        $this->assertSame(29, $this->ledger($t));
        $this->assertSame(31, $this->outboxRows($t), 'retry cloned nothing');
    }

    /** @return list<int> $n new learners of tenant $t (beyond the fixture's nine) */
    private function manyLearners(int $t, int $n): array
    {
        $first = 2000000 + self::id() * 100;
        $ids = range($first, $first + $n - 1);
        self::sql('INSERT INTO core_user (idst, tenant_id) VALUES ' . implode(', ', array_map(static fn($id) => "($id, $t)", $ids)));
        return $ids;
    }

    /** Rows other tests left due must not be claimed by the cross-tenant runs below. */
    private function settleOtherRows(): void
    {
        self::sql("UPDATE learning_gamification_event_outbox SET status = 'processed', lock_token = NULL WHERE status IN ('pending', 'processing')");
    }

    private function outboxRowById(int $id): array
    {
        return (new \Plugin\Gamification\Repositories\OutboxRepository(self::db(null)))->find($id);
    }

    public function testAStaleWorkerCannotOverwriteTheRowsNewOwner(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $this->queueCompletions($t, [$u], $c);
        $repo = new \Plugin\Gamification\Repositories\OutboxRepository(self::db(null));
        $utc = static fn(string $at) => new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
        [$stale, $owner] = [str_repeat('a', 32), str_repeat('b', 32)];
        $first = $repo->claim(5, $stale, $utc('2026-10-01 10:00:00'), 60, null, TenantScope::forTenant($t));
        $this->assertCount(1, $first);
        $id = (int)$first[0]['id'];
        $this->assertCount(1, $repo->claim(5, $owner, $utc('2026-10-01 10:01:00'), 60, null, TenantScope::forTenant($t)), 'the lease expired: re-claimed');
        $this->assertFalse($repo->markProcessed($id, $stale, $utc('2026-10-01 10:01:30')), 'the stale worker no longer owns it');
        $this->assertFalse($repo->retryLater($id, $stale, $utc('2026-10-01 10:30:00'), 'late'));
        $this->assertFalse($repo->markFailed($id, $stale, $utc('2026-10-01 10:01:30'), 'late'));
        $row = $repo->find($id);
        $this->assertSame(['processing', $owner, 2], [$row['status'], $row['lock_token'], (int)$row['attempts']]);
        $this->assertTrue($repo->markProcessed($id, $owner, $utc('2026-10-01 10:01:40')));
        $this->assertSame('processed', $repo->find($id)['status']);
    }

    public function testARuleThatFailsKeepsTheEventForARetry(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $c = $this->course();
        $paid = $this->rule($t, 'course.completed', 10);
        $failing = $this->rule($t, 'course.completed', 20);
        $this->queueCompletions($t, [$u], $c);
        // The second rule hits a database error inside its own transaction: RuleEngine records it as failed.
        $engines = static fn(Db $db) => new \Plugin\Gamification\Services\RuleEngine($db, null, new \DateTimeZone('UTC'), static function (string $stage, int $rule) use ($failing): void {
            if ($rule === $failing) {
                throw new \RuntimeException('lock wait timeout exceeded');
            }
        });
        $stats = $this->lms($t, ['engines' => $engines])->worker(self::at('2026-10-01 10:00:00'))->run(10, 10.0, 10, TenantScope::forTenant($t));
        $this->assertSame([0, 1], [$stats['processed'], $stats['retried']], 'not processed: a rule could not be applied');
        $row = $this->outboxRow($t, 'course.completed');
        $this->assertSame('pending', $row['status']);
        $this->assertStringStartsWith('A rule could not be applied', (string)$row['last_error']);
        $this->assertSame([1, 10], [$this->ledger($t, $u), $this->balance($t, $u)], 'the healthy rule paid');
        $retry = $this->lms($t)->worker(self::at('2026-10-01 10:01:00'));
        $this->assertSame(1, $retry->run(10, 10.0, 10, TenantScope::forTenant($t))['processed']);
        $this->assertSame([[$paid => 'duplicate', $failing => 'rewarded'], 30], [array_column($retry->results[0]->rules, 'status', 'rule_id'), $this->balance($t, $u)], 'the retry pays the failed rule only');
    }

    public function testARequestProcessesAtMostItsInlineBudgetAndLeavesTheRestToTheWorker(): void
    {
        $t = self::freshTenant();
        $users = $this->manyLearners($t, 30);
        $q = self::id();
        foreach ($users as $user) {
            self::sql("INSERT INTO learning_competence_user (id_competence, id_user, score_got, last_assign_date) VALUES ($q, $user, 5, '2026-09-30 16:00:00')");
        }
        $this->rule($t, 'competency.earned', 7);
        $lms = $this->lms($t)->deliver('core.competence_user.assigned', ['id_competence' => $q, 'users' => array_fill_keys($users, 5)]);
        $this->assertSame(array_merge(array_fill(0, 25, 'competency.earned:rewarded'), array_fill(0, 5, 'competency.earned:queued')), $lms->outcomes(), '25 inline, the rest queued for the worker');
        $this->assertSame([25, 5], [$this->ledger($t), $this->outboxRows($t, 'pending')]);
        $this->assertSame(5, $lms->worker()->run(100, 10.0, 25, TenantScope::forTenant($t))['processed']);
        $this->assertSame(30, $this->ledger($t));
    }

    public function testDelayedProcessingKeepsTheEventsTimeForFrequencyWindows(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Rome');
        try {
            $t = self::freshTenant();
            $u = self::learner($t);
            $this->rule($t, 'user.login', 10, ['frequency' => 'once_per_day']);
            $lms = $this->lms($t, ['clock' => self::at('2026-10-05 21:59:00'), 'delivery' => self::at('2026-10-05 21:59:00')]); // Monday 23:59 in Rome (CEST); queued then, not at the wall clock
            self::sql("UPDATE core_user SET lastenter = '2026-10-05 23:59:00' WHERE idst = $u");
            self::$connection->driver->start_transaction();
            $lms->deliver('core.user.logged_in', ['user' => ['__user' => $u]]);
            self::$connection->driver->commit();
            $this->assertSame(['user.login:queued'], $lms->outcomes());
            // Tuesday 00:01: a new sign-in, processed at once.
            self::sql("UPDATE core_user SET lastenter = '2026-10-06 00:01:00' WHERE idst = $u");
            $this->assertSame(['user.login:rewarded'], $this->lms($t, ['clock' => self::at('2026-10-05 22:01:00'), 'delivery' => self::at('2026-10-05 22:01:00')])->deliver('core.user.logged_in', ['user' => ['__user' => $u]])->outcomes(), 'Tuesday');
            // The worker reaches Monday's event on Tuesday 00:05: it still belongs to Monday.
            $worker = $lms->worker(self::at('2026-10-05 22:05:00'));
            $worker->run(10, 10.0, 10, TenantScope::forTenant($t));
            $this->assertSame('rewarded', $worker->results[0]->status, "Monday's window, not Tuesday's");
            $this->assertSame([2, 20], [$this->ledger($t, $u), $this->balance($t, $u)]);
            $times = array_map(static fn($v) => substr((string)$v, 0, 19), array_column(self::db($t)->select('SELECT occurred_at FROM {event_log} WHERE {tenant} ORDER BY occurred_at'), 'occurred_at'));
            $this->assertSame(['2026-10-05 23:59:00', '2026-10-06 00:01:00'], $times, 'the event time, not the processing time');
            $monday = self::db(null)->selectAcrossTenants('SELECT o.occurred_at FROM {event_outbox} o WHERE o.tenant_id = :t AND o.occurrence = :o', ['t' => $t, 'o' => 'login:20261005235900'])[0];
            $this->assertSame('2026-10-05 21:59:00', substr((string)$monday['occurred_at'], 0, 19), 'stored as UTC');
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testOneWorkerProcessesMixedTenantRowsEachUnderItsOwnTenant(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        [$ua, $ub] = [self::learner($a), self::learner($b)];
        $ue = 97; // an Enterprise learner (users 1-99)
        $c = $this->course();
        $this->rule($a, 'course.completed', 11);
        $this->rule($b, 'course.completed', 22);
        $this->rule(null, 'course.completed', 33);
        // Interleaved in one queue: A, Enterprise, B, then a forged row claiming B's learner under tenant A.
        $this->settleOtherRows();
        $this->queueCompletions($a, [$ua], $c);
        $this->queueCompletions(null, [$ue], $c);
        $this->queueCompletions($b, [$ub], $c);
        $stats = $this->lms(null)->worker()->run(100, 20.0, 2);
        $this->assertSame(3, $stats['claimed'], 'one mixed queue, batches of 2: [A, Enterprise], [B]');
        $this->assertSame(0, $stats['failed']);
        $this->assertSame([11, 22, 33], [$this->balance($a, $ua), $this->balance($b, $ub), $this->balance(null, $ue)], "each row under its own tenant's rules");
        $this->assertSame([0, 0], [$this->ledger($a, $ub), $this->ledger($b, $ua)]);
        // A row of tenant A naming B's learner (cannot come from the bridge): refused, fail closed.
        $repo = new \Plugin\Gamification\Repositories\OutboxRepository(self::db($a));
        $repo->enqueue(\Plugin\Gamification\Events\NormalizedEvent::create('course.completed', $ub, new \DateTimeImmutable('2026-10-01 10:00:00', new \DateTimeZone('UTC')), ['course_id' => $c], 'completed:x'), 'lms.course_user.updated', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $this->assertSame(1, $this->lms(null)->worker()->run(100, 20.0, 2)['failed']);
        $this->assertSame([22, 0], [$this->balance($b, $ub), $this->ledger($a, $ub)]);
    }

    public function testConcurrentWorkersNeverProcessTheSameRowTwice(): void
    {
        $t = self::freshTenant();
        $c = $this->course();
        $this->rule($t, 'course.completed', 10);
        $users = $this->manyLearners($t, 40);
        $this->settleOtherRows();
        $this->queueCompletions($t, $users, $c);
        foreach ([1, 2, 4] as $workers) {
            self::sql("UPDATE learning_gamification_event_outbox SET status = 'pending', attempts = 0, available_at = '2026-01-01 00:00:00', lock_token = NULL WHERE tenant_id = $t");
            $results = $this->runConcurrently($t, array_fill(0, $workers, ['type' => 'outbox', 'limit' => 100, 'batch' => 3]));
            $claimed = 0;
            foreach ($results as $r) {
                $this->assertTrue($r['ok'], json_encode($r));
                $this->assertSame(0, $r['stats']['lost'] + $r['stats']['failed'] + $r['stats']['retried'], json_encode($r));
                $claimed += $r['stats']['claimed'];
            }
            $this->assertSame(40, $claimed, "$workers worker(s): every row claimed exactly once");
            $this->assertSame([40, 1], [$this->outboxRows($t, 'processed'), (int)self::db(null)->selectAcrossTenants('SELECT MAX(o.attempts) AS n FROM {event_outbox} o WHERE o.tenant_id = :t', ['t' => $t])[0]['n']]);
            $this->assertSame(40, $this->ledger($t), 'rewards stay exactly once');
        }
    }

    public function testCleanupRemovesOnlyFinishedRowsPastRetention(): void
    {
        $t = self::freshTenant();
        $c = $this->course();
        $this->rule($t, 'course.completed', 10);
        $users = [self::learner($t, 1), self::learner($t, 2), self::learner($t, 3), self::learner($t, 4)];
        $this->queueCompletions($t, $users, $c);
        $ids = array_map(static fn($r) => (int)$r['id'], self::db(null)->selectAcrossTenants('SELECT o.id FROM {event_outbox} o WHERE o.tenant_id = :t ORDER BY o.id', ['t' => $t]));
        self::sql("UPDATE learning_gamification_event_outbox SET status = 'processed', processed_at = '2026-01-01 00:00:00' WHERE id = {$ids[0]}");
        self::sql("UPDATE learning_gamification_event_outbox SET status = 'failed', processed_at = '2026-01-01 00:00:00' WHERE id = {$ids[1]}");
        self::sql("UPDATE learning_gamification_event_outbox SET status = 'processing', processed_at = '2026-01-01 00:00:00', available_at = '2026-01-01 00:00:00' WHERE id = {$ids[2]}");
        self::sql("UPDATE learning_gamification_event_outbox SET processed_at = '2026-01-01 00:00:00' WHERE id = {$ids[3]}"); // pending
        $repo = new \Plugin\Gamification\Repositories\OutboxRepository(self::db(null));
        $cut = new \DateTimeImmutable('2026-06-01 00:00:00', new \DateTimeZone('UTC'));
        $repo->cleanup($cut, null);
        $left = array_column(self::db(null)->selectAcrossTenants('SELECT o.id, o.status FROM {event_outbox} o WHERE o.tenant_id = :t ORDER BY o.id', ['t' => $t]), 'status', 'id');
        $this->assertSame([$ids[1] => 'failed', $ids[2] => 'processing', $ids[3] => 'pending'], array_map('strval', $left), 'processed past retention removed; failed kept (null); pending / processing never');
        $repo->cleanup($cut, $cut);
        $this->assertSame([$ids[2], $ids[3]], array_map('intval', array_column(self::db(null)->selectAcrossTenants('SELECT o.id FROM {event_outbox} o WHERE o.tenant_id = :t ORDER BY o.id', ['t' => $t]), 'id')));
        $health = $repo->health(new \DateTimeImmutable('2026-10-01 00:00:00', new \DateTimeZone('UTC')), TenantScope::forTenant($t));
        $this->assertSame([1, 1, 0, 0, 1], [$health['pending'], $health['processing'], $health['processed'], $health['failed'], $health['expired_leases']]);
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
        }, 'delivery' => self::at('2026-10-01 10:00:00')]);
        $broken->deliver('lms.course_user.updated', $completion);
        $this->assertStringContainsString('failed: engine down', implode("\n", $broken->log));
        $row = $this->outboxRow($t, 'course.completed');
        $this->assertSame(['pending', 1], [$row['status'], (int)$row['attempts']], 'kept in the outbox for a retry');
        $noTenant = $this->lms($t, ['scope' => static function (): TenantScope {
            throw new TenantScopeException('mismatch');
        }]);
        $noTenant->deliver('lms.course_user.updated', $completion);
        $this->assertStringContainsString('no trusted tenant', implode("\n", $noTenant->log));
        $this->assertSame([[], 0], [$noTenant->outcomes(), $this->ledger($t)]);
        // Garbage payloads for every connected event: no exception, nothing queued.
        $lms = $this->lms($t);
        foreach (array_keys(\Plugin\Gamification\Integration\Tangerine365\Tangerine365EventBridge::ADAPTERS) as $event) {
            foreach ([[], ['id_user' => 'x', 'id_course' => [], 'new_data' => 'y', 'users' => 'z', 'user' => 5, 'object_test' => null, 'idst' => -1], ['id_user' => PHP_INT_MAX, 'id_course' => 1.5]] as $args) {
                $lms->deliver($event, $args);
            }
        }
        $this->assertSame([], $lms->outcomes());
        $this->assertSame(1, $this->outboxRows($t));
        // The engine is fine again: the worker delivers the queued event after its backoff.
        $this->assertSame(1, $this->lms($t)->worker(self::at('2026-10-01 10:01:00'))->run(10, 10.0, 10, TenantScope::forTenant($t))['processed']);
        $this->assertSame(1, $this->ledger($t));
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
        // Tangerine365 used to raise "approved" before saving it: the row still waits, nothing happens.
        $this->assertSame([], $this->lms($t)->deliver('lms.course_user.approved', ['id_user' => $u, 'id_course' => $c, 'approved_by' => 1])->outcomes());
        // Waiting-list approval / e-commerce activation, then the event.
        self::sql("UPDATE learning_courseuser SET waiting = 0, status = 0, date_inscr = '2026-09-30 11:00:00' WHERE idUser = $u AND idCourse = $c");
        $approved = $this->lms($t)->deliver('lms.course_user.approved', ['id_user' => $u, 'id_course' => $c, 'approved_by' => 1]);
        $this->assertSame(['course.enrolled:rewarded'], $approved->outcomes());
        $this->assertSame(["course.enrolled|$u|course:$c|enrolled:20260930110000"], $this->identities($approved));
        $this->assertSame(['course.enrolled:already-queued'], $this->lms($t)->deliver('lms.course_user.approved', ['id_user' => $u, 'id_course' => $c, 'approved_by' => 1])->outcomes(), 'approved twice');
        $this->assertSame(['course.enrolled:already-queued'], $this->lms($t)->deliver('lms.course_user.created', ['waiting' => 0] + $created)->outcomes(), 'created and approved are one subscription');
        // E-commerce keeps date_inscr: the approval resolves to the same subscription occurrence as its creation.
        $this->enrol($v, $c, 0, null, 3, 0, '2026-09-30 09:30:00');
        $this->assertSame(['course.enrolled:rewarded'], $this->lms($t)->deliver('lms.course_user.created', ['id_user' => $v, 'id_course' => $c, 'level' => 3, 'waiting' => 0])->outcomes());
        $this->assertSame(['course.enrolled:already-queued'], $this->lms($t)->deliver('lms.course_user.approved', ['id_user' => $v, 'id_course' => $c, 'approved_by' => 1])->outcomes());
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
        $this->assertSame(['user.login:already-queued'], $this->lms($t)->deliver('core.user.logged_in', $otp)->outcomes(), 'an OTP completion delivered twice');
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
        $this->assertSame(['test.passed:already-queued'], $this->lms($t)->deliver('lms.lo_user.updated', $corrected($u, $track, 'passed'))->outcomes(), 'saving the corrected pass again');
        $this->assertSame(['test.completed:already-queued', 'test.passed:already-queued'], $this->lms($t)->deliver('lms.test.complete', ['object_test' => ['__test' => $test], 'idst' => $u])->outcomes(), 'reopening the test: same attempt');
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
            $this->assertSame([['user.login', '2026-03-28 23:10:00'], ['course.completed', '2026-03-28 23:10:00']], array_map(static fn($r) => [$r['event_name'], substr((string)$r['occurred_at'], 0, 19)], $logged), 'one clock: when Tangerine365 raised the event, in the LMS timezone');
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
            // The outbox merges redeliveries while it holds the occurrence; once retention removed the
            // processed row, a revisit reaches RuleEngine again and is logged as a duplicate.
            self::sql("DELETE FROM learning_gamification_event_outbox WHERE tenant_id = $t");
            $this->lms($t, ['clock' => static fn() => new \DateTimeImmutable('2026-09-30 ' . $hhmm . ':00')])->deliver('lms.lo_user.updated', $visit);
        }
        $this->assertSame(5, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {event_log} WHERE {tenant}'), 'every processing is kept (audit)');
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
        // A redelivery after the outbox retention removed the processed row: RuleEngine logs a duplicate.
        self::sql("DELETE FROM learning_gamification_event_outbox WHERE tenant_id = $t");
        $this->lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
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
        $this->assertSame(['event', 'event_id', 'lms_event', 'occurred_at', 'tenant', 'user', 'source', 'occurrence', 'fields'], array_keys($ada['raw']), 'normalized data only, no Tangerine365 payload');
        $dup = array_values(array_filter($rows, static fn($r) => $r['result']['status'] === 'duplicate'))[0];
        $this->assertSame('Already rewarded', $dup['result']['label']);
        $this->assertSame([], $dup['result']['rewards']);

        $top = (new \Plugin\Gamification\Repositories\RuleRepository(self::db($t)))->mostTriggered(5);
        $this->assertSame([['id' => $completion, 'name' => self::db($t)->scalar('SELECT name FROM {rules} WHERE {tenant} AND id = :id', ['id' => $completion]), 'count' => 3]], $top, 'successful executions only (the duplicate does not count)');
        $this->assertSame([], (new \Plugin\Gamification\Repositories\RuleRepository(self::db(self::freshTenant())))->mostTriggered(5));
    }

    // ------------------------------------------------------------------ real Tangerine365 event system

    /** Runs Tangerine365 events through lib.events.php + the plugin's Event.php in a separate process. */
    private function triggerThroughTangerine365(?int $tenant, array $ops, bool $broken = false): array
    {
        $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/tangerine365-events-worker.php', self::$connection->kind, self::$connection->name, $tenant === null ? 'enterprise' : (string)$tenant, json_encode($ops)];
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

    public function testRealTangerine365EventsReachRuleEngineThroughEventPhp(): void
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
        $r = $this->triggerThroughTangerine365($t, $ops);
        $this->assertStringEndsWith('lib/lib.events.php', $r['events'], "Tangerine365's own Events class");
        $this->assertSame(['user.login:rewarded', 'course.enrolled:rewarded', 'course.completed:rewarded', 'certificate.earned:rewarded'], $r['outcomes']);
        $this->assertSame(array_fill(0, 6, true), $r['returned'], 'every trigger returned its arguments to the LMS');
        $this->assertSame([4, 40], [$this->ledger($t, $u), $this->balance($t, $u)]);
        $this->assertSame(4, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {event_log} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'each event logged');
        // A reload / second request: duplicates only.
        $again = $this->triggerThroughTangerine365($t, $ops);
        $this->assertSame(['user.login:already-queued', 'course.enrolled:already-queued', 'course.completed:already-queued', 'certificate.earned:already-queued'], $again['outcomes']);
        $this->assertSame(4, $this->ledger($t, $u));
        // Gamification broken: the LMS action still completes (the trigger returns normally); the event waits in the outbox.
        $c2 = $this->course();
        $this->enrol($u, $c2, 2, '2026-09-30 12:30:00');
        $broken = $this->triggerThroughTangerine365($t, [['event' => 'lms.course_user.updated', 'args' => ['id_user' => $u, 'id_course' => $c2, 'new_data' => ['status' => 2, 'prev_status' => 1]]]], true);
        $this->assertSame([true], $broken['returned']);
        $this->assertStringContainsString('failed: Gamification failure', implode("\n", $broken['log']));
        $this->assertSame(['pending', 4], [$this->outboxRow($t, 'course.completed')['status'], $this->ledger($t, $u)]);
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
        $this->assertSame([$event . ':already-queued', $event . ':already-queued', $event . ':already-queued', $event . ':rewarded'], $outcomes, 'one outbox row, processed once');
        $this->assertSame(1, $this->outboxRows($t));
        $this->assertSame([1, 25], [$this->ledger($t, $u), $this->balance($t, $u)]);
    }

    // ------------------------------------------------------------------ Streak Tracking S2: actor attribution

    /** [day => categories] the learner has in the tenant's streak day log. */
    private function streakDays(?int $tenant, int $user): array
    {
        $out = [];
        foreach (self::db($tenant)->select('SELECT activity_date AS d, categories AS c FROM {streak_log} WHERE {tenant} AND user_id = :u ORDER BY activity_date', ['u' => $user]) as $r) {
            $out[substr((string)$r['d'], 0, 10)] = (int)$r['c'];
        }
        return $out;
    }

    /**
     * Through the real Tangerine365 adapters, with the actor the bridge captures
     * when Tangerine365 raises the event: the learner's own LO / course completion
     * and sign-in are streak days; the same completions by an administrator
     * (status change, bulk action) or by the system (import, scheduled
     * task) are not - and their rules still pay exactly as before.
     */
    public function testOnlyLearnerInitiatedLmsActivityRecordsStreakDays(): void
    {
        $t = self::freshTenant();
        [$u, $admin] = [self::learner($t), self::learner($t, 9)];
        $this->rule($t, 'lo.completed', 20);
        $c = $this->course();
        $lo = [];
        foreach (['learner', 'admin', 'system', 'unknown'] as $who) {
            $lo[$who] = [self::id(), self::id()];
            self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ({$lo[$who][0]}, $c, 'htmlpage')");
            self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete) VALUES ({$lo[$who][0]}, $u, {$lo[$who][1]}, 'htmlpage', '2026-10-14 09:00:00', 'completed', '2026-10-14 09:05:00')");
        }
        $at = static fn(string $when): callable => static fn(): \DateTimeImmutable => new \DateTimeImmutable($when, new \DateTimeZone('UTC'));
        $completion = static fn(array $lo): array => ['id_reference' => $lo[0], 'id_user' => $u, 'object_type' => 'htmlpage', 'id_track' => $lo[1], 'environment' => 'course_lo',
            'old_data' => ['dateAttempt' => '2026-10-14 09:00:00', 'status' => 'completed'], 'new_data' => ['dateAttempt' => '2026-10-14 09:00:00', 'status' => 'completed']];
        $actors = ['learner' => \Plugin\Gamification\Events\Actor::user($u), 'admin' => \Plugin\Gamification\Events\Actor::user($admin), 'system' => \Plugin\Gamification\Events\Actor::system(), 'unknown' => \Plugin\Gamification\Events\Actor::unknown()];
        $days = ['learner' => '2026-10-11 10:00:00', 'admin' => '2026-10-12 10:00:00', 'system' => '2026-10-13 10:00:00', 'unknown' => '2026-10-14 10:00:00'];
        foreach ($actors as $who => $actor) {
            $lms = $this->lms($t, ['actor' => static fn() => $actor, 'clock' => $at($days[$who])])->deliver('lms.lo_user.updated', $completion($lo[$who]));
            $this->assertSame(['lo.completed:rewarded'], $lms->outcomes(), "$who: the rule pays exactly as before attribution");
            $stored = self::db(null)->selectAcrossTenants('SELECT actor_kind AS k, actor_id AS i FROM {event_outbox} WHERE user_id = :u AND source_ref = :s', ['u' => $u, 's' => 'lo:' . $lo[$who][0]])[0];
            $this->assertSame([$actor->kind() === 'unknown' ? null : $actor->kind(), $actor->userId()], [$stored['k'], $stored['i'] === null ? null : (int)$stored['i']], "$who: the captured actor is queued with the event");
        }
        $this->assertSame([4, 80], [$this->ledger($t, $u), $this->balance($t, $u)], 'four completions, four rewards: rewards ignore the actor');
        $this->assertSame(['2026-10-11' => 1], $this->streakDays($t, $u), 'only the learner\'s own completion is a streak day');
        $this->assertSame([], $this->streakDays($t, $admin), 'never a day for the acting administrator');
        // Course completion: an administrator's bulk / manual completion is not a streak day; the learner's own is.
        $c2 = $this->course();
        $this->enrol($u, $c2, 2, '2026-10-14 12:00:00');
        $this->lms($t, ['actor' => static fn() => $actors['admin'], 'clock' => $at('2026-10-12 12:00:00')])->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c2, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        $this->assertSame(['2026-10-11' => 1], $this->streakDays($t, $u), 'administrator course completion: no day');
        $c3 = $this->course();
        $this->enrol($u, $c3, 2, '2026-10-14 13:00:00');
        $this->lms($t, ['actor' => static fn() => $actors['learner'], 'clock' => $at('2026-10-12 13:00:00')])->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $c3, 'new_data' => ['status' => 2, 'prev_status' => 1]]);
        $this->assertSame(['2026-10-11' => 1, '2026-10-12' => 1], $this->streakDays($t, $u), 'the learner\'s own course completion');
        // A completed, authenticated sign-in (second factor done) by the learner is a login day.
        self::sql("UPDATE core_user SET lastenter = '2026-10-13 08:00:00' WHERE idst = $u");
        $this->lms($t, ['actor' => static fn() => $actors['learner'], 'clock' => $at('2026-10-13 08:00:00')])->deliver('core.user.logged_in', ['user' => ['__user' => $u]]);
        $this->assertSame(['2026-10-11' => 1, '2026-10-12' => 1, '2026-10-13' => 4], $this->streakDays($t, $u), 'login recorded (its own category)');
        // The default mode (course progress) counts progress days only.
        $s = (new \Plugin\Gamification\Services\StreakService(self::db($t)))->summary($u);
        $this->assertSame(['2026-10-12', 2, 2], [$s->lastDay, $s->run, $s->longest]);
    }
}
