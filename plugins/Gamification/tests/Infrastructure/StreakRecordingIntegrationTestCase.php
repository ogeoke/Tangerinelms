<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Repositories\StreakRepository;
use Plugin\Gamification\Services\EventSubscribers;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Services\StreakTracker;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakCategory;

/**
 * Streak Tracking S2: qualifying days recorded from the trusted event
 * pipeline - event outbox -> RuleEngine (tenant membership) -> the plugin
 * subscribers (StreakTracker) - with actor attribution.
 */
abstract class StreakRecordingIntegrationTestCase extends CatalogIntegrationTestCase
{
    private const AT = '2026-10-14 09:30:00';
    private static int $enterpriseLearner = 30;

    private static function newLearner(?int $tenant, int $i = 1): int
    {
        return $tenant === null ? self::$enterpriseLearner++ : self::learner($tenant, $i);
    }

    private static function owner(?int $tenant): string
    {
        return $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant;
    }

    /** One event of each approved kind (+ the passes and a Poll), with valid registry fields. */
    private static function event(string $name, int $user, string $at = self::AT, string $occurrence = ''): NormalizedEvent
    {
        $fields = [
            'lo.completed' => ['lo_id' => 9, 'course_id' => 5], 'course.completed' => ['course_id' => 5], 'user.login' => [],
            'test.completed' => ['test_id' => 3, 'course_id' => 5, 'score' => 80.0, 'attempt' => 1], 'test.passed' => ['test_id' => 3, 'course_id' => 5, 'score' => 80.0, 'attempt' => 1],
            'quiz.completed' => ['quiz_id' => 4, 'score' => 90.0, 'attempt' => 1, 'perfect' => false, 'passed' => true], 'quiz.passed' => ['quiz_id' => 4, 'score' => 90.0, 'attempt' => 1, 'perfect' => false],
            'poll.completed' => ['poll_id' => 6, 'poll_type' => 'single_choice'], 'course.enrolled' => ['course_id' => 5], 'certificate.earned' => ['certificate_id' => 8], 'competency.earned' => ['competency_id' => 2],
        ][$name];
        $default = ['user.login' => 'login:' . str_replace([' ', '-', ':'], '', $at), 'test.completed' => 'track:31:attempt:1', 'test.passed' => 'track:31:attempt:1',
            'quiz.completed' => 'attempt:51', 'quiz.passed' => 'attempt:51', 'poll.completed' => 'response:61'][$name] ?? '';
        return NormalizedEvent::create($name, $user, new \DateTimeImmutable($at, new \DateTimeZone('UTC')), $fields, $occurrence !== '' ? $occurrence : $default);
    }

    /** Queue the event in the tenant's outbox and process it like the request / worker does. @return array processor stats */
    private function deliver(?int $tenant, NormalizedEvent $event): array
    {
        $id = (new OutboxRepository(self::db($tenant)))->enqueue($event, 'test.event', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $this->assertNotNull($id, 'queued: ' . $event->identity());
        return self::processor()->processIds([$id]);
    }

    private static function processor(): OutboxProcessor
    {
        return new OutboxProcessor(self::db(null)->withScope(TenantScope::forTenant(null)), static fn(Db $s): RuleEngine => new RuleEngine($s, null, new \DateTimeZone('UTC')), static function (): void {
        }, null, [], null, [EventSubscribers::class, 'for']);
    }

    /** @return array<string, int> day => categories */
    private function days(?int $tenant, int $user): array
    {
        $out = [];
        foreach (self::db($tenant)->select('SELECT activity_date AS d, categories AS c FROM {streak_log} WHERE {tenant} AND user_id = :u ORDER BY activity_date', ['u' => $user]) as $r) {
            $out[StreakCalculator::date((string)$r['d'])] = (int)$r['c'];
        }
        return $out;
    }

    private function summary(?int $tenant, int $user): array
    {
        $s = (new StreakService(self::db($tenant)))->summary($user);
        return [$s->lastDay, $s->run, $s->longest];
    }

    private function setting(?int $tenant, array $values): void
    {
        (new SettingsService(self::db($tenant)))->save($values, self::ADMIN);
    }

    // ------------------------------------------------------------------ actor attribution

    /** Genuine learner activity of every approved kind qualifies, each in its own category. */
    public function testLearnerInitiatedActivityOfEveryApprovedKindQualifies(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['streak_qualifying_activity' => 'any']);
        $at = ['lo.completed' => '2026-10-10 09:00:00', 'course.completed' => '2026-10-11 09:00:00', 'test.completed' => '2026-10-12 09:00:00', 'quiz.completed' => '2026-10-13 09:00:00', 'user.login' => '2026-10-14 09:00:00'];
        foreach ($at as $name => $when) {
            $stats = $this->deliver($t, self::event($name, $u, $when)->withActor(Actor::user($u)));
            $this->assertSame(1, $stats['processed'], $name);
        }
        $this->assertSame(['2026-10-10' => StreakCategory::PROGRESS, '2026-10-11' => StreakCategory::PROGRESS, '2026-10-12' => StreakCategory::ASSESSMENT,
            '2026-10-13' => StreakCategory::ASSESSMENT, '2026-10-14' => StreakCategory::LOGIN], $this->days($t, $u));
        $this->assertSame(['2026-10-14', 5, 5], $this->summary($t, $u), 'five consecutive days in "any" mode');
    }

    /**
     * Administrator, other-user, system (imports, scheduled tasks, CLI) and
     * unknown actors never qualify - including events queued before
     * attribution existed (no actor). The rules still run as before.
     */
    public function testOnlyTheLearnerCanQualifyEverythingElseFailsClosed(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $admin = self::newLearner($t, 9);
        $this->setting($t, ['streak_qualifying_activity' => 'any']);
        $cases = ['administrator' => Actor::user($admin), 'another learner' => Actor::user(self::newLearner($t, 8)), 'system / import' => Actor::system(), 'unknown' => Actor::unknown()];
        $n = 0;
        foreach ($cases as $label => $actor) {
            foreach (['lo.completed', 'course.completed', 'test.completed', 'quiz.completed', 'user.login'] as $name) {
                $n++;
                $at = sprintf('2026-10-%02d 10:00:%02d', 1 + $n % 9, $n);
                $stats = $this->deliver($t, self::event($name, $u, $at, $name === 'user.login' ? '' : 'occ:' . $n)->withActor($actor));
                $this->assertSame(1, $stats['processed'], "$label $name: processed normally");
            }
        }
        $this->deliver($t, self::event('lo.completed', $u, '2026-10-09 10:00:00', 'occ:legacy')); // queued without any actor (pre-attribution row)
        $this->assertSame([], $this->days($t, $u), 'no streak day from an administrator, the system, an unknown actor or a legacy row');
        $this->assertSame([null, 0, 0], $this->summary($t, $u));
        $this->assertSame(0, $this->rows('streak_log', self::owner($t)), 'not even for the acting administrator');
    }

    /** The actor is stored with the queued row and comes back when the worker processes it later (and NULL = unknown). */
    public function testTheActorTravelsThroughTheOutbox(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $db = self::db($t);
        $outbox = new OutboxRepository($db);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $learner = $outbox->enqueue(self::event('lo.completed', $u, '2026-10-12 08:00:00', 'occ:a')->withActor(Actor::user($u)), 'test.event', $now);
        $system = $outbox->enqueue(self::event('lo.completed', $u, '2026-10-13 08:00:00', 'occ:b')->withActor(Actor::system()), 'test.event', $now);
        $unknown = $outbox->enqueue(self::event('lo.completed', $u, '2026-10-14 08:00:00', 'occ:c'), 'test.event', $now);
        $stored = static fn(int $id): array => array_values(self::db(null)->selectAcrossTenants('SELECT actor_kind AS k, actor_id AS i FROM {event_outbox} WHERE id = :id', ['id' => $id])[0]);
        $this->assertSame(['user', $u], [$stored($learner)[0], (int)$stored($learner)[1]]);
        $this->assertSame(['system', null], $stored($system));
        $this->assertSame([null, null], $stored($unknown));
        // A redelivery by someone else keeps the first row (and its actor): the identity ignores the actor.
        $this->assertNull($outbox->enqueue(self::event('lo.completed', $u, '2026-10-12 08:00:00', 'occ:a')->withActor(Actor::user(999)), 'test.event', $now));
        self::processor()->processIds([$learner, $system, $unknown]);
        $this->assertSame(['2026-10-12' => StreakCategory::PROGRESS], $this->days($t, $u), 'only the learner-initiated row');
    }

    // ------------------------------------------------------------------ the allowlist

    /** Polls (named or anonymous) never qualify; passes never double-count their completions; enrolments etc. never qualify. */
    public function testPollsPassesAndOtherEventsNeverQualify(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['streak_qualifying_activity' => 'any']);
        foreach (['poll.completed', 'test.passed', 'quiz.passed', 'course.enrolled', 'certificate.earned', 'competency.earned'] as $i => $name) {
            $this->deliver($t, self::event($name, $u, sprintf('2026-10-%02d 09:00:00', 1 + $i))->withActor(Actor::user($u)));
        }
        $this->assertSame([], $this->days($t, $u), 'none of these is learning-streak activity');
        // A completion and its pass on the same day: one day, one category, recorded once.
        $this->deliver($t, self::event('test.completed', $u, '2026-10-14 09:00:00', 'track:40:attempt:1')->withActor(Actor::user($u)));
        $this->deliver($t, self::event('test.passed', $u, '2026-10-14 09:00:00', 'track:40:attempt:1')->withActor(Actor::user($u)));
        $this->deliver($t, self::event('quiz.completed', $u, '2026-10-14 09:05:00', 'attempt:70')->withActor(Actor::user($u)));
        $this->deliver($t, self::event('quiz.passed', $u, '2026-10-14 09:05:00', 'attempt:70')->withActor(Actor::user($u)));
        $this->assertSame(['2026-10-14' => StreakCategory::ASSESSMENT], $this->days($t, $u));
        $this->assertSame(['2026-10-14', 1, 1], $this->summary($t, $u));
        $this->assertSame(0, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {streak_log} WHERE {tenant} AND qualifying_event = :e', ['e' => 'poll.completed']), 'no Poll trace in the day log');
    }

    // ------------------------------------------------------------------ modes, module toggle

    /** Every approved category is recorded whatever the mode; the mode only selects what the summary counts. */
    public function testEveryCategoryIsRecordedWhateverTheModeAndTheModeOnlyChangesTheSummary(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['streak_qualifying_activity' => 'login']);
        $this->deliver($t, self::event('lo.completed', $u, '2026-10-12 09:00:00')->withActor(Actor::user($u)));
        $this->deliver($t, self::event('quiz.completed', $u, '2026-10-13 09:00:00')->withActor(Actor::user($u)));
        $this->deliver($t, self::event('user.login', $u, '2026-10-14 09:00:00')->withActor(Actor::user($u)));
        $this->assertSame(['2026-10-12' => StreakCategory::PROGRESS, '2026-10-13' => StreakCategory::ASSESSMENT, '2026-10-14' => StreakCategory::LOGIN], $this->days($t, $u), 'complete category history in login mode');
        $this->assertSame(['2026-10-14', 1, 1], $this->summary($t, $u), 'login mode counts the login day only');
        $this->assertSame(['2026-10-14', 3, 3], array_values((array)(static fn($s) => [$s->lastDay, $s->run, $s->longest])((new StreakService(self::db($t)))->recalculate($u, StreakCategory::maskFor('any')))), 'the same rows serve "any"');
        $this->assertSame(['2026-10-12', 1, 1], array_values((array)(static fn($s) => [$s->lastDay, $s->run, $s->longest])((new StreakService(self::db($t)))->recalculate($u, StreakCategory::maskFor('course_progress')))));
    }

    /** Recording continues while the Streaks module is off (approved decision 1.3): the toggle is visibility and rewards only. */
    public function testActivityIsRecordedWhileTheStreaksModuleIsDisabled(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['module_streaks' => false, 'streak_qualifying_activity' => 'course_progress']);
        $this->assertFalse((new SettingsService(self::db($t)))->get('module_streaks'));
        $this->deliver($t, self::event('lo.completed', $u, '2026-10-13 09:00:00')->withActor(Actor::user($u)));
        $this->deliver($t, self::event('course.completed', $u, '2026-10-14 09:00:00')->withActor(Actor::user($u)));
        $this->assertSame(['2026-10-13' => StreakCategory::PROGRESS, '2026-10-14' => StreakCategory::PROGRESS], $this->days($t, $u));
        $this->assertSame(['2026-10-14', 2, 2], $this->summary($t, $u));
    }

    // ------------------------------------------------------------------ time, order, duplicates

    /** A delayed, retried or out-of-order event lands on the day it HAPPENED (LMS timezone), never the processing day. */
    public function testDelayedAndOutOfOrderEventsUseTheirOriginalDay(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['streak_qualifying_activity' => 'course_progress']);
        // Processed today (real clock), occurred days ago, delivered newest first.
        foreach (['2026-10-06', '2026-10-04', '2026-10-05', '2026-10-01', '2026-10-02'] as $i => $day) {
            $this->deliver($t, self::event('lo.completed', $u, $day . ' 12:00:00', 'occ:' . $i)->withActor(Actor::user($u)));
        }
        $this->assertSame(['2026-10-01', '2026-10-02', '2026-10-04', '2026-10-05', '2026-10-06'], array_keys($this->days($t, $u)));
        $this->assertSame(['2026-10-06', 3, 3], $this->summary($t, $u));
        // The missing day arrives last: the two runs join.
        $this->deliver($t, self::event('course.completed', $u, '2026-10-03 12:00:00')->withActor(Actor::user($u)));
        $this->assertSame(['2026-10-06', 6, 6], $this->summary($t, $u));
    }

    /** Around midnight the LMS timezone decides: 23:30 UTC is already the next day in Lagos (UTC+1). */
    public function testTheDayIsTheEventInstantInTheLmsTimezone(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['streak_qualifying_activity' => 'course_progress']);
        $previous = date_default_timezone_get();
        date_default_timezone_set('Africa/Lagos'); // the installation's LMS timezone
        try {
            $this->deliver($t, self::event('lo.completed', $u, '2026-10-13 22:59:30', 'occ:a')->withActor(Actor::user($u))); // 23:59:30 Lagos
            $this->deliver($t, self::event('lo.completed', $u, '2026-10-13 23:30:00', 'occ:b')->withActor(Actor::user($u))); // 00:30 Lagos, 14 Oct
        } finally {
            date_default_timezone_set($previous);
        }
        $this->assertSame(['2026-10-13', '2026-10-14'], array_keys($this->days($t, $u)));
        $this->assertSame(['2026-10-14', 2, 2], $this->summary($t, $u));
    }

    /** Redelivery, a worker retry and a second identical event change nothing. */
    public function testDuplicatesAndRetriesAreIdempotent(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['streak_qualifying_activity' => 'course_progress']);
        $event = self::event('lo.completed', $u, '2026-10-14 09:00:00', 'occ:dup')->withActor(Actor::user($u));
        $this->deliver($t, $event);
        $this->assertNull((new OutboxRepository(self::db($t)))->enqueue($event, 'test.event', new \DateTimeImmutable('now', new \DateTimeZone('UTC'))), 'a redelivery is already queued');
        $before = self::db($t)->selectOne('SELECT * FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]);
        $tracker = new StreakTracker(self::db($t));
        $this->assertSame([], $tracker->onEvent($event), 'a retried subscriber run queues nothing');
        $tracker->onEvent($event);
        $tracker->onEvent(self::event('course.completed', $u, '2026-10-14 15:00:00')->withActor(Actor::user($u)));
        $this->assertSame(['2026-10-14' => StreakCategory::PROGRESS], $this->days($t, $u));
        $this->assertSame($before, self::db($t)->selectOne('SELECT * FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'nothing rewritten');
    }

    /** Overlapping qualifying events of one learner (separate connections): one row per day, a consistent summary. */
    public function testConcurrentEventsKeepOneRowPerDayAndAConsistentSummary(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['streak_qualifying_activity' => 'any']);
        $ops = [];
        $days = ['2026-10-10', '2026-10-11', '2026-10-12', '2026-10-13', '2026-10-14'];
        foreach ($days as $i => $day) {
            foreach (['lo.completed' => ['lo_id' => 9, 'course_id' => 5], 'user.login' => []] as $name => $fields) {
                $ops[] = ['type' => 'streak_event', 'event' => $name, 'user' => $u, 'at' => $day . ' 09:00:0' . $i, 'fields' => $fields,
                    'occurrence' => $name === 'user.login' ? 'login:' . $i : 'occ:' . $i, 'actor_kind' => 'user', 'actor_id' => $u];
            }
        }
        $ops[] = ['type' => 'streak_event', 'event' => 'lo.completed', 'user' => $u, 'at' => '2026-10-12 10:00:00', 'fields' => ['lo_id' => 9, 'course_id' => 5], 'occurrence' => 'occ:admin', 'actor_kind' => 'user', 'actor_id' => self::newLearner($t, 9)];
        $results = $this->runConcurrently($t, $ops);
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $this->assertSame(array_fill_keys($days, StreakCategory::PROGRESS | StreakCategory::LOGIN), $this->days($t, $u));
        $this->assertSame(['2026-10-14', 5, 5], $this->summary($t, $u), 'the summary matches the stored days');
        $this->assertSame(5, $this->rows('streak_log', self::owner($t) . " AND user_id = $u"));
    }

    // ------------------------------------------------------------------ tenants, rewards

    /** An event for a learner outside the scope's tenant is refused before any subscriber; tenants never see each other's days. */
    public function testTenantIsolationCloudAndEnterpriseInEveryDirection(): void
    {
        foreach ([[self::freshTenant(), self::freshTenant(), 'A->B'], [self::freshTenant(), self::freshTenant(), 'B->A'], [null, self::freshTenant(), 'Enterprise->Cloud'], [self::freshTenant(), null, 'Cloud->Enterprise']] as [$scope, $other, $label]) {
            $outsider = self::newLearner($other, 7);
            $member = self::newLearner($scope, 6);
            $this->setting($scope, ['streak_qualifying_activity' => 'course_progress']);
            $this->setting($other, ['streak_qualifying_activity' => 'course_progress']);
            $this->deliver($scope, self::event('lo.completed', $outsider, '2026-10-14 09:00:00', 'occ:x')->withActor(Actor::user($outsider)));
            $this->assertSame([], $this->days($scope, $outsider), "$label: not recorded in the scope's tenant");
            $this->assertSame([], $this->days($other, $outsider), "$label: nor in the learner's own tenant");
            $this->assertSame(0, $this->rows('user_state', self::owner($scope) . " AND user_id = $outsider"), "$label: no state row created");
            // The learner's own tenant records the learner's own activity; the other tenant's member is unaffected.
            $this->deliver($other, self::event('lo.completed', $outsider, '2026-10-14 09:00:00', 'occ:y')->withActor(Actor::user($outsider)));
            $this->deliver($scope, self::event('lo.completed', $member, '2026-10-14 09:00:00', 'occ:z')->withActor(Actor::user($member)));
            $this->assertSame(['2026-10-14' => StreakCategory::PROGRESS], $this->days($other, $outsider), $label);
            $this->assertSame(['2026-10-14' => StreakCategory::PROGRESS], $this->days($scope, $member), $label);
            $this->assertSame(1, $this->rows('streak_log', "user_id = $outsider"), "$label: one row, in the learner's tenant");
        }
    }

    /**
     * Defence in depth: even called directly (bypassing RuleEngine's tenant
     * check), recording refuses a learner who is not a member of the Db's
     * tenant - nothing is written in either tenant.
     */
    public function testRecordingADayRefusesALearnerOfAnotherTenantEvenWhenCalledDirectly(): void
    {
        foreach ([[self::freshTenant(), self::freshTenant(), 'A->B'], [null, self::freshTenant(), 'Enterprise->Cloud'], [self::freshTenant(), null, 'Cloud->Enterprise']] as [$scope, $other, $label]) {
            $outsider = self::newLearner($other, 5);
            $this->assertFalse((new StreakService(self::db($scope)))->recordDay($outsider, '2026-10-14', 'lo.completed', StreakCategory::ALL), $label);
            (new StreakTracker(self::db($scope)))->onEvent(self::event('lo.completed', $outsider)->withActor(Actor::user($outsider)));
            $this->assertSame(0, $this->rows('streak_log', "user_id = $outsider"), "$label: no day anywhere");
            $this->assertSame(0, $this->rows('user_state', self::owner($scope) . " AND user_id = $outsider"), "$label: no state row in the scope's tenant");
        }
        $this->assertFalse((new StreakService(self::db(self::freshTenant())))->recordDay(999999, '2026-10-14', 'lo.completed', StreakCategory::ALL), 'an unknown learner');
    }

    /** Recording a day awards nothing: no XP, no badge, no achievement, no notification - with or without the module. */
    public function testRecordingAwardsNothing(): void
    {
        $t = self::freshTenant();
        $u = self::newLearner($t);
        $this->setting($t, ['streak_qualifying_activity' => 'any']);
        $before = [$this->xpFingerprint($t), $this->rows('user_badges', self::owner($t)), $this->rows('user_achievements', self::owner($t)), $this->rows('notifications', self::owner($t))];
        foreach (['2026-10-12', '2026-10-13', '2026-10-14'] as $i => $day) {
            $this->deliver($t, self::event('lo.completed', $u, $day . ' 09:00:00', 'occ:' . $i)->withActor(Actor::user($u)));
        }
        $this->assertSame(['2026-10-14', 3, 3], $this->summary($t, $u));
        $this->assertSame($before, [$this->xpFingerprint($t), $this->rows('user_badges', self::owner($t)), $this->rows('user_achievements', self::owner($t)), $this->rows('notifications', self::owner($t))]);
    }
}
