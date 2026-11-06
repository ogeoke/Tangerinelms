<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Install\DefaultsBootstrap;
use Plugin\Gamification\Install\DefaultsCommand;
use Plugin\Gamification\Install\TenantDefaultsListener;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Repositories\LevelRepository;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Rules\ActivationCutoff;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\HistoricalProtectionService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Admin\HistoricalProtectionHandler;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Tests\Support\FakeRequestContext;
use Plugin\Gamification\Tests\Support\LmsBridge;
use Plugin\Gamification\Tests\Support\SchemaSetup;

/**
 * Historical completion protection, through the production pipeline (Tangerine365
 * event -> adapter -> outbox -> RuleEngine / achievements / challenges):
 * an activity completed before a rule or achievement became active - or
 * whose original completion time is unknown - earns and counts nothing,
 * however often Tangerine365 reports it; genuine new completions work as before;
 * legacy items (active_since NULL) keep their behaviour until opted in.
 *
 * Times: activations are pinned (ActivationCutoff::useClock, UTC); LMS
 * completion times are LMS local strings, the PHP default zone.
 */
abstract class HistoricalProtectionIntegrationTestCase extends M7IntegrationTestCase
{
    private const ACTIVATED = '2026-10-01 00:00:00';
    private const BEFORE = '2026-09-01 10:00:00';
    private const AFTER = '2026-10-05 10:00:00';

    private static int $seq = 0;
    private static int $ids = 500000;

    /** A fresh LMS id (course, object, track...) for this class's database. */
    private static function id(): int
    {
        return ++self::$ids;
    }

    protected function tearDown(): void
    {
        ActivationCutoff::useClock(static fn(): \DateTimeImmutable => new \DateTimeImmutable('2000-01-01 00:00:00', new \DateTimeZone('UTC')));
        parent::tearDown();
    }

    /** New activations from now on happen at $utc. */
    private static function activateAt(string $utc): void
    {
        ActivationCutoff::useClock(static fn(): \DateTimeImmutable => new \DateTimeImmutable($utc, new \DateTimeZone('UTC')));
    }

    /** An LMS completion time (LMS local) for a UTC instant. */
    private static function local(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    private function rule(int $t, string $event, int $xp, string $frequency = 'repeatable'): int
    {
        return (new RuleCatalogService(self::db($t)))->create([
            'name' => $event . ' rule ' . ++self::$seq, 'event' => $event, 'conditions' => '[]',
            'rewards' => json_encode([['type' => 'xp', 'amount' => (string)$xp]]), 'frequency' => $frequency, 'max_per_learner' => '', 'cooldown_hours' => '0',
        ], self::ADMIN);
    }

    private function achievement(int $t, string $type, int $target, int $xp = 20): int
    {
        return (new AchievementCatalogService(self::db($t)))->create([
            'name' => $type . ' ' . ++self::$seq, 'description' => 'Goal.', 'icon' => 'trophy', 'type' => $type, 'target' => (string)$target,
            'xp_reward' => (string)$xp, 'badge' => '', 'active' => '1',
        ], self::ADMIN);
    }

    private function xp(int $t, int $u): int
    {
        return (int)self::db($t)->scalar('SELECT COALESCE(SUM(applied_amount), 0) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $u]);
    }

    private function unlocked(int $t, int $u): int
    {
        return $this->rows('user_achievements', 'tenant_id = ' . $t . ' AND user_id = ' . $u . ' AND unlocked_at IS NOT NULL');
    }

    private function since(string $table, int $id): ?string
    {
        $v = self::db(null)->selectAcrossTenants('SELECT t.active_since AS s FROM {' . $table . '} t WHERE t.id = :id', ['id' => $id])[0]['s'] ?? null;
        return $v === null ? null : substr((string)$v, 0, 19);
    }

    private static function lms(int $t): LmsBridge
    {
        return new LmsBridge(self::db(null), $t);
    }

    /** A course with one learning object; [course, lo, track]. */
    private static function learningObject(int $u, ?string $first, ?string $last, string $status = 'completed'): array
    {
        [$course, $lo, $track] = [self::id(), self::id(), self::id()];
        self::sql("INSERT INTO learning_course (idCourse, name) VALUES ($course, 'C$course')");
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($lo, $course, 'htmlpage')");
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete, last_complete) VALUES ($lo, $u, $track, 'htmlpage', '2026-10-18 09:00:00', '$status', "
            . ($first === null ? 'NULL' : "'$first'") . ', ' . ($last === null ? 'NULL' : "'$last'") . ')');
        return [$course, $lo, $track];
    }

    /** Tangerine365's track update with a completion status (a re-opened or re-saved object raises it too). */
    private static function statusUpdate(int $u, int $lo, int $track): array
    {
        return ['id_reference' => $lo, 'id_user' => $u, 'object_type' => 'htmlpage', 'id_track' => $track, 'environment' => 'course_lo',
            'old_data' => ['dateAttempt' => '2026-10-18 09:00:00', 'status' => 'completed'], 'new_data' => ['dateAttempt' => '2026-10-18 09:00:00', 'status' => 'completed']];
    }

    /** Tangerine365's first-completion record (Track_Object::_setCourseCompleted), after it wrote first_complete. */
    private static function firstCompletion(int $u, int $lo, int $track, string $at): array
    {
        return ['id_reference' => $lo, 'id_user' => $u, 'object_type' => 'htmlpage', 'id_track' => $track, 'environment' => 'course_lo',
            'old_data' => ['last_complete' => null, 'first_complete' => null], 'new_data' => ['last_complete' => $at, 'first_complete' => $at]];
    }

    private function latestDetail(int $t): string
    {
        return (string)(self::db($t)->select('SELECT result_detail FROM {event_log} WHERE {tenant} ORDER BY id DESC')[0]['result_detail'] ?? '');
    }

    // ------------------------------------------------------------ learning objects

    public function testAHistoricalLearningObjectReopenedAfterActivationEarnsAndCountsNothing(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'lo.completed', 10);
        $this->achievement($t, 'lo_completion', 1);
        [, $lo, $track] = self::learningObject($u, self::local(self::BEFORE), self::local(self::BEFORE));
        foreach ([1, 2, 3] as $replay) {
            $out = self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track))->outcomes();
            $this->assertContains($out, [['lo.completed:skipped'], ['lo.completed:already-queued']], "replay $replay: " . json_encode($out));
        }
        $this->assertSame(0, $this->xp($t, $u), 'no retroactive XP');
        $this->assertSame(0, $this->unlocked($t, $u), 'no retroactive achievement');
        $this->assertSame(0, $this->rows('user_badges', 'tenant_id = ' . $t), 'no badge');
        $this->assertStringContainsString('historical protection', $this->latestDetail($t));
        $this->assertStringContainsString('before this rule became active', $this->latestDetail($t));
    }

    public function testAGenuineNewLearningObjectCompletionEarnsOnceCompletedNow(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'lo.completed', 10);
        $this->achievement($t, 'lo_completion', 1, 20);
        [, $lo, $track] = self::learningObject($u, null, null);
        // Tangerine365 raises the status event BEFORE writing first_complete: a track never completed before is completed now.
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track))->outcomes());
        $this->assertSame(30, $this->xp($t, $u), 'rule 10 + achievement 20');
        $this->assertSame(1, $this->unlocked($t, $u));
        // Tangerine365 then writes first_complete and raises its status-less record: not used. Re-saving later: the same occurrence.
        $at = self::local(self::AFTER);
        self::sql("UPDATE learning_commontrack SET first_complete = '$at', last_complete = '$at' WHERE idTrack = $track");
        $this->assertSame([], self::lms($t)->deliver('lms.lo_user.updated', self::firstCompletion($u, $lo, $track, $at))->outcomes());
        $this->assertSame(['lo.completed:already-queued'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track))->outcomes());
        $this->assertSame(30, $this->xp($t, $u));
        $outbox = self::db($t)->select('SELECT completed_at, occurred_at FROM {event_outbox} WHERE {tenant}');
        $this->assertCount(1, $outbox);
        $this->assertNotNull($outbox[0]['completed_at']);
        $this->assertSame(substr((string)$outbox[0]['occurred_at'], 0, 19), substr((string)$outbox[0]['completed_at'], 0, 19), 'completed when Tangerine365 recorded it');
    }

    /**
     * The real Tangerine365 sequence found on a clone: Track_Object::_setCourseCompleted reads and writes the completion dates
     * by idTrack ALONE, and track ids are unique only per object type. A learner's new link track sharing its idTrack
     * with another learner's completed test track gets that track's dates in Tangerine365's first-completion record, and its
     * own first_complete is never written. The completion is still rewarded - once, from the status event.
     */
    public function testAFirstCompletionIsRewardedWhenTangerine365MixesUpTracksSharingAnIdTrack(): void
    {
        $t = self::freshTenant();
        [$u, $other, $third] = [self::learner($t, 1), self::learner($t, 2), self::learner($t, 3)];
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'lo.completed', 10);
        $this->achievement($t, 'lo_completion', 1, 20);
        [$course, $test, $track] = self::learningObject($other, self::local(self::BEFORE), self::local(self::BEFORE));
        self::sql("UPDATE learning_commontrack SET objectType = 'test' WHERE idTrack = $track");
        $link = self::id();
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($link, $course, 'link')");
        // createTrack: INSERT as completed, then lms.lo_user.created.
        $now = self::local('2026-10-18 09:00:00');
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete, last_complete) VALUES ($link, $u, $track, 'link', '$now', 'completed', NULL, NULL)");
        $created = ['id_reference' => $link, 'id_user' => $u, 'object_type' => 'link', 'id_track' => $track, 'environment' => 'course_lo',
            'data' => ['firstAttempt' => $now, 'dateAttempt' => $now, 'status' => 'completed']];
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.created', $created)->outcomes());
        // _setCourseCompleted read the TEST track's dates (first_complete set, so none for the link) and moves
        // last_complete on both rows; its record carries the test track's previous last_complete.
        self::sql("UPDATE learning_commontrack SET last_complete = '$now' WHERE idTrack = $track");
        $record = ['id_reference' => $link, 'id_user' => $u, 'object_type' => 'link', 'id_track' => $track, 'environment' => 'course_lo',
            'old_data' => ['last_complete' => self::local(self::BEFORE)], 'new_data' => ['last_complete' => $now, 'first_complete' => '']];
        $this->assertSame([], self::lms($t)->deliver('lms.lo_user.updated', $record)->outcomes());
        $this->assertSame(30, $this->xp($t, $u), 'rewarded once: rule 10 + achievement 20 (its first_complete is never written)');
        $this->assertSame(1, $this->unlocked($t, $u));
        $this->assertSame(0, $this->xp($t, $other), "the other learner's track earns nothing");
        // The other learner re-opening the old test later is still historical.
        $reopen = ['id_reference' => $test, 'id_user' => $other, 'object_type' => 'test', 'id_track' => $track, 'environment' => 'course_lo',
            'old_data' => ['status' => 'passed'], 'new_data' => ['status' => 'passed']];
        self::sql("UPDATE learning_commontrack SET status = 'passed' WHERE idTrack = $track AND objectType = 'test'");
        $this->assertSame(['lo.completed:skipped'], self::lms($t)->deliver('lms.lo_user.updated', $reopen)->outcomes());
        $this->assertSame(0, $this->xp($t, $other));
        // DOCUMENTED LIMITATION: the same Tangerine365 defect copies dates onto a third learner's not-yet-completed track that
        // shares the idTrack; its genuine completion then has a last_complete without a first_complete - unknown, so it
        // fails closed (earns nothing) rather than guessing.
        $scorm = self::id();
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($scorm, $course, 'scormorg')");
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, first_complete, last_complete) VALUES ($scorm, $third, $track, 'scormorg', '$now', 'completed', NULL, '$now')");
        $scormEvent = ['id_reference' => $scorm, 'id_user' => $third, 'object_type' => 'scormorg', 'id_track' => $track, 'environment' => 'course_lo',
            'old_data' => ['status' => 'completed'], 'new_data' => ['status' => 'completed']];
        $this->assertSame(['lo.completed:skipped'], self::lms($t)->deliver('lms.lo_user.updated', $scormEvent)->outcomes(), 'documented limitation: fails closed');
        $this->assertStringContainsString('original completion time is unknown', $this->latestDetail($t));
        $this->assertSame(0, $this->xp($t, $third));
        $this->assertSame(0, $this->unlocked($t, $third), 'not counted for the achievement either');
        $this->assertSame(0, $this->unlocked($t, $other));
    }

    // ------------------------------------------------------------ courses, certificates, tests

    public function testAHistoricalCourseCompletionRaisedAgainEarnsNothingAndANewOneEarnsNormally(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'course.completed', 100, 'once_per_course');
        foreach ([[self::BEFORE, ['course.completed:skipped'], 0], [self::AFTER, ['course.completed:rewarded'], 100]] as [$utc, $outcome, $xp]) {
            $course = self::id();
            self::sql("INSERT INTO learning_course (idCourse, name) VALUES ($course, 'C')");
            self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, status, waiting, date_complete) VALUES ($u, $course, 3, 2, 0, '" . self::local($utc) . "')");
            $this->assertSame($outcome, self::lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $course, 'new_data' => ['status' => 2]])->outcomes(), $utc);
            $this->assertSame($xp, $this->xp($t, $u), $utc);
        }
    }

    public function testAHistoricalCertificateReplayEarnsNothingAndANewlyEarnedOneDoes(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'certificate.earned', 75);
        foreach ([[self::BEFORE, ['certificate.earned:skipped'], 0], [self::AFTER, ['certificate.earned:rewarded'], 75]] as [$utc, $outcome, $xp]) {
            [$course, $certificate] = [self::id(), self::id()];
            $on = self::local($utc);
            self::sql("INSERT INTO learning_course (idCourse, name) VALUES ($course, 'C')");
            self::sql("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user, on_date) VALUES ($certificate, $course, $u, '$on')");
            $this->assertSame($outcome, self::lms($t)->deliver('lms.certificate_user.assigned', ['id_user' => $u, 'id_certificate' => $certificate, 'new_data' => ['on_date' => $on]])->outcomes(), $utc);
            $this->assertSame($xp, $this->xp($t, $u), $utc);
        }
    }

    // ------------------------------------------------------------ activation semantics

    public function testRuleActivationCreateDisableReEnableAndEdit(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $catalog = new RuleCatalogService(self::db($t));
        self::activateAt(self::ACTIVATED);
        $rule = $this->rule($t, 'lo.completed', 10);
        $this->assertSame(self::ACTIVATED, $this->since('rules', $rule), 'created enabled: active now');
        // Editing keeps the activation.
        self::activateAt('2026-10-03 00:00:00');
        $catalog->update($rule, ['name' => 'Renamed', 'event' => 'lo.completed', 'conditions' => '[]', 'rewards' => json_encode([['type' => 'xp', 'amount' => '15']]), 'frequency' => 'repeatable', 'max_per_learner' => '', 'cooldown_hours' => '0'], self::ADMIN);
        $this->assertSame(self::ACTIVATED, $this->since('rules', $rule), 'an edit never resets it');
        [, $lo1, $track1] = self::learningObject($u, self::local('2026-10-02 10:00:00'), self::local('2026-10-02 10:00:00'));
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo1, $track1))->outcomes(), 'completed after the original activation');
        // Disabled: kept, but nothing counts; re-enabled: active from then on.
        $catalog->setActive($rule, false, self::ADMIN);
        $this->assertSame(self::ACTIVATED, $this->since('rules', $rule), 'disabling keeps it');
        [, $lo2, $track2] = self::learningObject($u, self::local('2026-10-10 10:00:00'), self::local('2026-10-10 10:00:00'));
        self::activateAt('2026-10-20 00:00:00');
        $catalog->setActive($rule, true, self::ADMIN);
        $this->assertSame('2026-10-20 00:00:00', $this->since('rules', $rule), 're-enabling resets it');
        $catalog->setActive($rule, true, self::ADMIN);
        $this->assertSame('2026-10-20 00:00:00', $this->since('rules', $rule), 'enabling an enabled rule changes nothing');
        $this->assertSame(['lo.completed:skipped'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo2, $track2))->outcomes(), 'completed while it was off');
        [, $lo3, $track3] = self::learningObject($u, self::local('2026-10-21 10:00:00'), self::local('2026-10-21 10:00:00'));
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo3, $track3))->outcomes());
        $this->assertSame(30, $this->xp($t, $u), '15 + 15, never the completion made while disabled');
        // A rule created disabled is activated when enabled.
        $disabled = $this->rule($t, 'course.completed', 5);
        $catalog->setActive($disabled, false, self::ADMIN);
        self::db($t)->execute('UPDATE {rules} SET active_since = NULL WHERE {tenant} AND id = :id', ['id' => $disabled]);
        self::activateAt('2026-10-22 00:00:00');
        $catalog->setActive($disabled, true, self::ADMIN);
        $this->assertSame('2026-10-22 00:00:00', $this->since('rules', $disabled));
    }

    public function testAchievementActivationCreateDisableReEnableAndEdit(): void
    {
        $t = self::freshTenant();
        $catalog = new AchievementCatalogService(self::db($t));
        self::activateAt(self::ACTIVATED);
        $a = $this->achievement($t, 'course_completion', 1);
        $this->assertSame(self::ACTIVATED, $this->since('achievements', $a));
        $input = ['name' => 'Edited', 'description' => 'Goal.', 'icon' => 'trophy', 'type' => 'course_completion', 'target' => '2', 'xp_reward' => '20', 'badge' => '', 'active' => '1'];
        self::activateAt('2026-10-03 00:00:00');
        $catalog->update($a, $input, self::ADMIN);
        $this->assertSame(self::ACTIVATED, $this->since('achievements', $a), 'an edit that keeps it enabled keeps its activation');
        $catalog->setActive($a, false, self::ADMIN);
        $this->assertSame(self::ACTIVATED, $this->since('achievements', $a), 'disabling keeps it');
        self::activateAt('2026-10-20 00:00:00');
        $catalog->update($a, $input, self::ADMIN);
        $this->assertSame('2026-10-20 00:00:00', $this->since('achievements', $a), 'an edit that switches it on activates it now');
        $catalog->setActive($a, false, self::ADMIN);
        self::activateAt('2026-10-25 00:00:00');
        $catalog->setActive($a, true, self::ADMIN);
        $this->assertSame('2026-10-25 00:00:00', $this->since('achievements', $a), 're-enabling resets it');
    }

    public function testAchievementsCountOnlyActivityCompletedFromTheirActivation(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        self::activateAt(self::ACTIVATED);
        $courses = $this->achievement($t, 'course_completion', 2);
        $los = $this->achievement($t, 'lo_completion', 2);
        $certificates = $this->achievement($t, 'certificate_earned', 2);
        $tests = $this->achievement($t, 'quiz_passed', 2);
        $streak = $this->achievement($t, 'learning_streak', 3);
        $legacy = $this->achievement($t, 'course_completion', 3);
        self::db($t)->execute('UPDATE {achievements} SET active_since = NULL WHERE {tenant} AND id = :id', ['id' => $legacy]);
        // Three historical completions of each kind and ten consecutive historical streak days; then ONE new of each.
        foreach (['2026-09-01', '2026-09-02', '2026-09-03', '2026-10-05'] as $day) {
            $at = self::local($day . ' 10:00:00');
            [$course, $lo, $track] = self::learningObject($u, $at, $at);
            self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, status, waiting, date_complete) VALUES ($u, $course, 3, 2, 0, '$at')");
            self::sql("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user, on_date) VALUES (" . self::id() . ", $course, $u, '$at')");
            $test = self::id();
            self::sql("INSERT INTO learning_test (idTest, point_type, point_required) VALUES ($test, 1, 50)");
            self::sql("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, number_of_attempt, score, bonus_score, score_status, date_end_attempt) VALUES (" . self::id() . ", $u, $lo, $test, 1, 80, 0, 'passed', '$at')");
        }
        $mask = StreakCategory::maskFor('course_progress');
        foreach (array_merge(array_map(static fn(int $d) => sprintf('2026-09-%02d', $d), range(1, 10)), ['2026-10-02', '2026-10-03']) as $day) {
            self::db($t)->insert('streak_log', ['user_id' => SqlValue::int($u), 'activity_date' => SqlValue::date($day), 'qualifying_event' => SqlValue::string('lo.completed'), 'categories' => SqlValue::int($mask)]);
        }
        $unlocked = (new AchievementEvaluator(self::db($t)))->evaluate($u, new \DateTimeImmutable('2026-10-06 09:00:00', new \DateTimeZone('UTC')));
        $this->assertSame([$legacy], $unlocked, 'only the legacy achievement counts history (3 of 3); the protected ones see 1 of 2 (streak: 2 of 3)');
        $progress = array_column(self::db($t)->select('SELECT achievement_id, current_progress FROM {user_achievements} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'current_progress', 'achievement_id');
        foreach ([$courses, $los, $certificates, $tests] as $id) {
            $this->assertSame(1, (int)$progress[$id], "achievement $id: only the new completion counts");
        }
        $this->assertSame(2, (int)$progress[$streak], 'the streak counts from the activation day only');
    }

    // ------------------------------------------------------------ legacy rules and the opt-in

    public function testLegacyItemsKeepTheirBehaviourUntilOptedInAndOptingInChangesNothingEarned(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $rule = $this->rule($t, 'lo.completed', 10);
        $achievement = $this->achievement($t, 'lo_completion', 5);
        self::db($t)->execute('UPDATE {rules} SET active_since = NULL WHERE {tenant}');
        self::db($t)->execute('UPDATE {achievements} SET active_since = NULL WHERE {tenant}');
        [, $lo, $track] = self::learningObject($u, self::local(self::BEFORE), self::local(self::BEFORE));
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track))->outcomes(), 'legacy: as before this protection');
        [, $lo2, $track2] = self::learningObject($u, null, self::local(self::BEFORE));
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo2, $track2))->outcomes(), 'legacy: an unknown time is not refused');
        $ledger = self::db($t)->select('SELECT id, applied_amount, balance_after FROM {xp_ledger} WHERE {tenant} ORDER BY id');
        $state = self::db($t)->select('SELECT xp_total, xp_earned_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $service = new HistoricalProtectionService(self::db($t));
        $this->assertSame([[$rule], [$achievement]], [array_column($service->legacy()['rules'], 'id'), array_column($service->legacy()['achievements'], 'id')]);
        self::activateAt(self::ACTIVATED);
        $done = $service->optIn(self::ADMIN);
        $this->assertSame(['rules' => 1, 'achievements' => 1], ['rules' => $done['rules'], 'achievements' => $done['achievements']]);
        $this->assertSame([self::ACTIVATED, self::ACTIVATED], [$this->since('rules', $rule), $this->since('achievements', $achievement)]);
        $this->assertSame(2, $this->rows('audit_log', 'tenant_id = ' . $t . ' AND action IN (:a) AND actor_user_id = ' . self::ADMIN,
            ['a' => SqlValue::stringList(['rule.historical_protection', 'achievement.historical_protection'])]), 'audited per item');
        $this->assertSame(['rules' => 0, 'achievements' => 0], array_slice($service->optIn(self::ADMIN), 0, 2), 'idempotent');
        $this->assertSame($ledger, self::db($t)->select('SELECT id, applied_amount, balance_after FROM {xp_ledger} WHERE {tenant} ORDER BY id'), 'nothing earned changes');
        $this->assertSame($state, self::db($t)->select('SELECT xp_total, xp_earned_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]));
        [, $lo3, $track3] = self::learningObject($u, self::local('2026-09-05 10:00:00'), self::local('2026-09-05 10:00:00'));
        $this->assertSame(['lo.completed:skipped'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo3, $track3))->outcomes(), 'opted in: history no longer pays');
        [, $lo4, $track4] = self::learningObject($u, self::local(self::AFTER), self::local(self::AFTER));
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo4, $track4))->outcomes());
        // Disabled legacy items are not opted in by it (enabling them activates them).
        $off = $this->rule($t, 'course.completed', 5);
        (new RuleCatalogService(self::db($t)))->setActive($off, false, self::ADMIN);
        self::db($t)->execute('UPDATE {rules} SET active_since = NULL WHERE {tenant} AND id = :id', ['id' => $off]);
        $service->optIn(self::ADMIN);
        $this->assertNull($this->since('rules', $off));
    }

    public function testTheAdminOptInNeedsManageCsrfPostAndAnExplicitConfirmation(): void
    {
        $t = self::freshTenant();
        $rule = $this->rule($t, 'lo.completed', 10);
        self::db($t)->execute('UPDATE {rules} SET active_since = NULL WHERE {tenant}');
        $run = function (callable $mutate) use ($t): array {
            $ctx = new FakeRequestContext();
            $ctx->body = ['confirm' => '1', 'kind' => 'all'];
            $mutate($ctx);
            return (new HistoricalProtectionHandler(new RequestGuard($ctx), new HistoricalProtectionService(self::db($t))))->handle();
        };
        foreach ([
            'no manage' => [403, function (FakeRequestContext $c) { $c->permissions = ['view']; }],
            'bad csrf' => [419, function (FakeRequestContext $c) { $c->submittedToken = 'forged'; }],
            'GET' => [405, function (FakeRequestContext $c) { $c->method = 'GET'; }],
            'signed out' => [401, function (FakeRequestContext $c) { $c->authenticated = false; }],
            'not confirmed' => [422, function (FakeRequestContext $c) { $c->body = ['kind' => 'all']; }],
            'unknown kind' => [422, function (FakeRequestContext $c) { $c->body = ['confirm' => '1', 'kind' => 'everything']; }],
        ] as $name => [$expected, $mutate]) {
            $this->assertSame($expected, $run($mutate)[0], $name);
            $this->assertNull($this->since('rules', $rule), $name . ': nothing changed');
        }
        self::activateAt(self::ACTIVATED);
        [$status, $payload] = $run(static function (): void {
        });
        $this->assertSame(200, $status, json_encode($payload));
        $this->assertSame(1, $payload['result']['rules']);
        $this->assertSame(self::ACTIVATED, $this->since('rules', $rule));
    }

    public function testConcurrentAdministratorsOptInEachItemExactlyOnce(): void
    {
        $t = self::freshTenant();
        $rules = [$this->rule($t, 'lo.completed', 10), $this->rule($t, 'course.completed', 20), $this->rule($t, 'test.passed', 30)];
        $achievements = [$this->achievement($t, 'lo_completion', 2), $this->achievement($t, 'course_completion', 2)];
        self::db($t)->execute('UPDATE {rules} SET active_since = NULL WHERE {tenant}');
        self::db($t)->execute('UPDATE {achievements} SET active_since = NULL WHERE {tenant}');
        $results = $this->runConcurrently($t, [
            ['type' => 'historical_optin', 'actor' => 101], ['type' => 'historical_optin', 'actor' => 102],
            ['type' => 'historical_optin', 'actor' => 103], ['type' => 'historical_optin', 'actor' => 104],
        ]);
        $changed = ['rules' => 0, 'achievements' => 0];
        foreach ($results as $r) {
            $this->assertTrue($r['ok'] ?? false, json_encode($r));
            $changed['rules'] += $r['rules'];
            $changed['achievements'] += $r['achievements'];
        }
        $this->assertSame(['rules' => 3, 'achievements' => 2], $changed, 'each item changed by exactly one administrator: ' . json_encode($results));
        foreach (['rule' => ['rules', $rules], 'achievement' => ['achievements', $achievements]] as $type => [$table, $ids]) {
            foreach ($ids as $id) {
                $audits = self::db($t)->select('SELECT actor_user_id, after_json FROM {audit_log} WHERE {tenant} AND action = :a AND target_id = :id', ['a' => $type . '.historical_protection', 'id' => (string)$id]);
                $this->assertCount(1, $audits, "$type $id: one audit record");
                $since = $this->since($table, $id);
                $this->assertNotNull($since);
                $this->assertStringContainsString($since, (string)$audits[0]['after_json'], "$type $id: the stored activation is the audited one");
            }
        }
        $this->assertSame(5, $this->rows('audit_log', 'tenant_id = ' . $t . ' AND action IN (:a)', ['a' => SqlValue::stringList(['rule.historical_protection', 'achievement.historical_protection'])]), 'no duplicate audit');
        $this->assertSame([[], []], array_values((new HistoricalProtectionService(self::db($t)))->legacy()));

        // Deterministic interleaving: administrator A has read the legacy items when B (another process) opts them all
        // in; A's compare-and-set then changes and audits nothing - its list is stale, the stored activation is B's.
        $u = self::freshTenant();
        $rule = $this->rule($u, 'lo.completed', 10);
        $achievement = $this->achievement($u, 'lo_completion', 2);
        self::db($u)->execute('UPDATE {rules} SET active_since = NULL WHERE {tenant}');
        self::db($u)->execute('UPDATE {achievements} SET active_since = NULL WHERE {tenant}');
        $b = null;
        self::activateAt(self::ACTIVATED); // A's clock differs from B's (another process), so an overwrite would show
        $a = (new HistoricalProtectionService(self::db($u), function () use ($u, &$b): void {
            $b = $this->runConcurrently($u, [['type' => 'historical_optin', 'actor' => 202]])[0];
        }))->optIn(201);
        $this->assertSame(['rules' => 1, 'achievements' => 1], ['rules' => $b['rules'] ?? null, 'achievements' => $b['achievements'] ?? null], 'B opted both in: ' . json_encode($b));
        $this->assertSame(['rules' => 0, 'achievements' => 0], ['rules' => $a['rules'], 'achievements' => $a['achievements']], 'A changed nothing');
        $this->assertSame(2, $this->rows('audit_log', 'tenant_id = ' . $u . ' AND action IN (:a)', ['a' => SqlValue::stringList(['rule.historical_protection', 'achievement.historical_protection'])]));
        $this->assertSame(0, $this->rows('audit_log', 'tenant_id = ' . $u . ' AND actor_user_id = 201'), 'no audit record by A');
        $this->assertSame((string)$b['active_since'], (string)$this->since('rules', $rule), "the stored activation is B's");
        $this->assertSame((string)$b['active_since'], (string)$this->since('achievements', $achievement));
    }

    public function testLegacyLearningObjectTracksWithoutFirstComplete(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'lo.completed', 10);
        $now = self::local('2026-10-18 09:00:00');
        // (a) Completed before by older Tangerine365 data: last_complete set, first_complete NULL. Re-opened: the status event
        // reports it with an unknown original time (fail closed); Tangerine365 then records first_complete = now, but its
        // status-less record is not used - so it is not taken for a first completion. No XP, whatever the order.
        $before = self::local(self::BEFORE);
        [, $lo, $track] = self::learningObject($u, null, $before);
        $this->assertSame(['lo.completed:skipped'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track))->outcomes());
        self::sql("UPDATE learning_commontrack SET first_complete = '$now', last_complete = '$now' WHERE idTrack = $track");
        $record = ['id_reference' => $lo, 'id_user' => $u, 'object_type' => 'htmlpage', 'id_track' => $track, 'environment' => 'course_lo',
            'old_data' => ['last_complete' => $before, 'first_complete' => null], 'new_data' => ['last_complete' => $now, 'first_complete' => $now]];
        $this->assertSame([], self::lms($t)->deliver('lms.lo_user.updated', $record)->outcomes(), "Tangerine365's status-less record is not used");
        [, $lo2, $track2] = self::learningObject($u, $now, $now);
        $record2 = ['old_data' => ['last_complete' => $before, 'first_complete' => null]] + $record;
        $record2['id_reference'] = $lo2;
        $record2['id_track'] = $track2;
        $this->assertSame([], self::lms($t)->deliver('lms.lo_user.updated', $record2)->outcomes(), 'the record alone, for a previously completed track, emits nothing either');
        $this->assertSame(0, $this->xp($t, $u));
        // (b) DOCUMENTED LIMITATION: completed under Tangerine365 data that stored NO completion date at all (first_ and
        // last_complete NULL). Tangerine365 itself records the re-opening as the first completion, and nothing persisted tells
        // it apart from a genuine one (the track's earlier status is overwritten before any event, and Tangerine365's old_data
        // status is not reliable) - it is treated as a first completion, now.
        [, $lo3, $track3] = self::learningObject($u, null, null);
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo3, $track3))->outcomes(),
            'indistinguishable from a genuine first completion (documented limitation)');
        self::sql("UPDATE learning_commontrack SET first_complete = '$now', last_complete = '$now' WHERE idTrack = $track3");
        $this->assertSame([], self::lms($t)->deliver('lms.lo_user.updated', self::firstCompletion($u, $lo3, $track3, $now))->outcomes());
        $this->assertSame(10, $this->xp($t, $u));
    }

    public function testAMissingOrUnreliableCompletionTimeFailsClosedWithAnExplainedReason(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'course.completed', 100);
        $this->rule($t, 'lo.completed', 10);
        $course = self::id();
        self::sql("INSERT INTO learning_course (idCourse, name) VALUES ($course, 'C')");
        self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, status, waiting, date_complete) VALUES ($u, $course, 3, 2, 0, NULL)");
        $this->assertSame(['course.completed:skipped'], self::lms($t)->deliver('lms.course_user.updated', ['id_user' => $u, 'id_course' => $course, 'new_data' => ['status' => 2]])->outcomes());
        $detail = $this->latestDetail($t);
        $this->assertStringContainsString('original completion time is unknown', $detail);
        $this->assertStringNotContainsString((string)$u, $detail, 'no learner identifier in the reason');
        // Only last_complete (older Tangerine365 data): never used as the original time.
        [, $lo, $track] = self::learningObject($u, null, self::local(self::AFTER));
        $this->assertSame(['lo.completed:skipped'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track))->outcomes());
        $this->assertSame(0, $this->xp($t, $u));
    }

    public function testChallengesCountOnlyCompletionsMadeInsideTheirWindow(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $clock = static fn(): \DateTimeImmutable => new \DateTimeImmutable('2026-10-01 08:00:00', new \DateTimeZone('UTC'));
        $challenge = (new ChallengeCatalogService(self::db($t), $clock, new \DateTimeZone('UTC')))->create([
            'type' => 'milestone', 'title' => 'October', 'icon' => 'flag', 'description' => 'x', 'trigger' => 'lo.completed', 'conditions' => '[]', 'target' => '1', 'xp' => '0',
            'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '0', 'start_date' => '2026-10-01', 'end_date' => '2027-12-31',
        ], self::ADMIN);
        $progress = fn(): int => $this->rows('challenge_progress', 'tenant_id = ' . $t . ' AND challenge_id = ' . $challenge);
        [, $lo, $track] = self::learningObject($u, self::local(self::BEFORE), self::local(self::BEFORE));
        self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track));
        $this->assertSame(0, $progress(), 'completed before the window: reported during it, it does not count');
        [, $lo2, $track2] = self::learningObject($u, null, self::local(self::AFTER));
        self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo2, $track2));
        $this->assertSame(0, $progress(), 'unknown original time: not counted');
        [, $lo3, $track3] = self::learningObject($u, self::local(self::AFTER), self::local(self::AFTER));
        self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo3, $track3));
        $this->assertSame(1, $progress());
        $this->assertSame(1, $this->rows('challenge_participants', 'tenant_id = ' . $t . ' AND challenge_id = ' . $challenge . ' AND completed_at IS NOT NULL'));
    }

    // ------------------------------------------------------------ delivery, replays, concurrency

    public function testDelayedProcessingOfAGenuineEventIsRewardedAndAQueuedHistoricalOneIsNot(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $queue = static function (int $t, int $u, string $completed, string $occurrence): void {
            $event = NormalizedEvent::create('lo.completed', $u, new \DateTimeImmutable('2026-10-06 09:00:00', new \DateTimeZone('UTC')), ['lo_id' => self::id(), 'course_id' => self::id()], $occurrence)
                ->withCompletedAt(new \DateTimeImmutable($completed, new \DateTimeZone('UTC')));
            (new OutboxRepository(self::db($t)))->enqueue($event, 'lms.lo_user.updated', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        };
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'lo.completed', 10);
        $queue($t, $u, self::AFTER, 'track:' . self::id());   // genuine, processed late by the worker
        $queue($t, $u, self::BEFORE, 'track:' . self::id());  // historical, queued before activation, processed after
        $worker = new OutboxProcessor(self::db(null), static fn(Db $db): RuleEngine => new RuleEngine($db), static function (): void {
        }, null, [], null, [\Plugin\Gamification\Services\EventSubscribers::class, 'for']);
        $worker->run(100, 10.0, 50, TenantScope::forTenant($t));
        $this->assertSame(10, $this->xp($t, $u));
        $worker->run(100, 10.0, 50, TenantScope::forTenant($t));
        $this->assertSame(10, $this->xp($t, $u), 'processed rows are never replayed');
    }

    public function testConcurrentAndReplayedDeliveriesPayAGenuineCompletionOnceAndAHistoricalOneNever(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        self::activateAt(self::ACTIVATED);
        $this->rule($t, 'lo.completed', 10);
        [, $lo, $track] = self::learningObject($u, null, null); // being completed for the first time
        [, $old, $oldTrack] = self::learningObject($u, self::local(self::BEFORE), self::local(self::BEFORE));
        $results = $this->runConcurrently($t, array_merge(
            array_fill(0, 3, ['type' => 'forma', 'event' => 'lms.lo_user.updated', 'args' => self::statusUpdate($u, $lo, $track)]),
            array_fill(0, 3, ['type' => 'forma', 'event' => 'lms.lo_user.updated', 'args' => self::statusUpdate($u, $old, $oldTrack)])
        ));
        foreach ($results as $r) {
            $this->assertTrue($r['ok'] ?? false, json_encode($r));
        }
        $this->assertSame(10, $this->xp($t, $u), 'once for the genuine completion, never for the historical one');
        $this->assertSame(1, $this->rows('xp_ledger', 'tenant_id = ' . $t . ' AND user_id = ' . $u));
    }

    // ------------------------------------------------------------ installations and tenants

    public function testAFreshEnterpriseInstallationActivatesItsDefaultsAtInstallTime(): void
    {
        $fresh = static::open();
        try {
            SchemaSetup::install($fresh);
            $enterprise = new Db($fresh->driver, Db::driverOf($fresh->driver), TenantScope::forTenant(null));
            self::activateAt(self::ACTIVATED);
            $this->assertSame('created', DefaultsBootstrap::onFirstInstallation($enterprise)['state']);
            $rules = $enterprise->select('SELECT name, status, active_since FROM {rules} WHERE {tenant} ORDER BY id');
            foreach ($rules as $r) {
                $expected = $r['status'] === 'active' ? self::ACTIVATED : null;
                $this->assertSame($expected, $r['active_since'] === null ? null : substr((string)$r['active_since'], 0, 19), $r['name'] . ': an LMS with history earns nothing for it');
            }
            $this->assertSame(1, count(array_filter($rules, static fn($r) => $r['active_since'] === null)), 'only the disabled Competency rule waits for its enabling');
            $this->assertSame(11, (int)$enterprise->scalar('SELECT COUNT(*) AS n FROM {achievements} WHERE {tenant} AND active_since = :s', ['s' => SqlValue::dateTime(new \DateTimeImmutable(self::ACTIVATED))]));
        } finally {
            $fresh->drop();
        }
    }

    public function testANewCloudTenantIsProtectedFromItsOwnInitialisationAndOtherTenantsAreUntouched(): void
    {
        $t = self::freshTenant();
        $other = self::freshTenant();
        $u = self::learner($t);
        $v = self::learner($other);
        $legacy = $this->rule($other, 'lo.completed', 7);
        self::db($other)->execute('UPDATE {rules} SET active_since = NULL WHERE {tenant} AND id = :id', ['id' => $legacy]);
        self::activateAt(self::ACTIVATED);
        self::$connection->driver->start_transaction();
        $this->assertTrue(TenantDefaultsListener::onTenantCreated(['tenantId' => $t], self::db(null)));
        self::$connection->driver->commit();
        $this->assertGreaterThanOrEqual(1, DefaultsBootstrap::processPending(self::db(null))['created']);
        $this->assertSame(6, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {rules} WHERE {tenant} AND active_since IS NOT NULL'));
        [, $lo, $track] = self::learningObject($u, self::local(self::BEFORE), self::local(self::BEFORE));
        $this->assertSame(['lo.completed:skipped'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track))->outcomes(), 'the new tenant: history earns nothing');
        [, $lo2, $track2] = self::learningObject($u, self::local(self::AFTER), self::local(self::AFTER));
        $this->assertSame(['lo.completed:rewarded'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo2, $track2))->outcomes());
        $this->assertSame(10, $this->xp($t, $u), 'Learning Object Completed');
        [, $lo3, $track3] = self::learningObject($v, self::local(self::BEFORE), self::local(self::BEFORE));
        $this->assertSame(['lo.completed:rewarded'], self::lms($other)->deliver('lms.lo_user.updated', self::statusUpdate($v, $lo3, $track3))->outcomes(), "another tenant's legacy rule keeps its behaviour");
        $this->assertNull($this->since('rules', $legacy));
        $this->assertSame(0, (int)self::db(null)->scalar('SELECT COUNT(*) AS n FROM {rules} WHERE {tenant} AND active_since = :s', ['s' => SqlValue::dateTime(new \DateTimeImmutable(self::ACTIVATED))]), 'Enterprise untouched');
    }

    public function testAnExistingInstallationInitialisedWithAllowActivityIsProtected(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $levels = new LevelRepository(self::db($t));
        foreach (LevelCatalogService::DEFAULT_LADDER as $i => $l) {
            $levels->insert(['name' => $l['name'], 'description' => $l['description'], 'min_xp' => $l['min_xp'], 'icon' => $l['icon'], 'tone' => $l['tone'], 'active' => true], $i + 1, null);
        }
        [, $lo, $track] = self::learningObject($u, self::local(self::BEFORE), self::local(self::BEFORE));
        self::activateAt(self::ACTIVATED);
        $r = (new DefaultsCommand(self::db($t)))->run('seed', true, true);
        $this->assertSame(0, $r['exit'], json_encode($r));
        $this->assertSame(6, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {rules} WHERE {tenant} AND active_since = :s', ['s' => SqlValue::dateTime(new \DateTimeImmutable(self::ACTIVATED))]));
        $this->assertSame(['lo.completed:skipped'], self::lms($t)->deliver('lms.lo_user.updated', self::statusUpdate($u, $lo, $track))->outcomes(), 'history re-reported after initialisation earns nothing');
        $this->assertSame(0, $this->xp($t, $u));
        $this->assertSame(0, $this->unlocked($t, $u));
    }
}
