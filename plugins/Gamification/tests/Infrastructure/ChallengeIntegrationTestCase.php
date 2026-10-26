<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\ChallengeActionHandler;
use Plugin\Gamification\Admin\ChallengePresenter;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\ChallengeEngine;
use Plugin\Gamification\Services\ChallengeLearnerService;
use Plugin\Gamification\Services\ChallengeRewardService;
use Plugin\Gamification\Services\OverviewMetrics;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Tests\Support\FakeRequestContext;

/**
 * Phase 5A end to end on a real server: Challenge Builder persistence (the
 * admin handler and service), learner Join and the learner board / Hub, and
 * progress + completion + rewards driven by NormalizedEvents through the
 * real event outbox: OutboxRepository -> OutboxProcessor -> RuleEngine ->
 * ChallengeEngine -> challenge.completed (outbox) -> RuleEngine rules on
 * challenge.completed + ChallengeRewardService -> RewardEngine /
 * BadgeService. Nothing below the outbox is mocked.
 *
 * Times: the "LMS timezone" is UTC unless a test says otherwise; challenge
 * windows are in March 2026 and the admin / learner clocks are pinned
 * inside them.
 */
abstract class ChallengeIntegrationTestCase extends CatalogIntegrationTestCase
{
    private const NOW = '2026-03-10 12:00:00';
    private static int $seq = 100;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!self::$connection) {
            return;
        }
        // The learner names the admin participant list shows, and the courses the builder offers.
        foreach (['firstname', 'lastname', 'userid'] as $column) {
            self::$raw->exec('ALTER TABLE core_user ADD ' . $column . ' VARCHAR(255) NULL');
        }
        self::$raw->exec('CREATE TABLE learning_course (idCourse INT NOT NULL PRIMARY KEY, name VARCHAR(255) NULL)');
        self::$raw->exec("INSERT INTO learning_course (idCourse, name) VALUES (42, 'Data Protection'), (55, 'Cybersecurity Essentials')");
    }

    private static function utc(string $at): \DateTimeImmutable
    {
        return new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
    }

    private static function clock(string $at = self::NOW): callable
    {
        return static fn(): \DateTimeImmutable => self::utc($at);
    }

    private function catalog(?int $t, string $now = self::NOW, string $zone = 'UTC'): ChallengeCatalogService
    {
        return new ChallengeCatalogService(self::db($t), self::clock($now), new \DateTimeZone($zone));
    }

    private function learnerView(?int $t, string $now = self::NOW): ChallengeLearnerService
    {
        return new ChallengeLearnerService(self::db($t), new TerminologyService('XP', 'XP'), self::clock($now), new \DateTimeZone('UTC'));
    }

    private static function input(array $o = []): array
    {
        return $o + [
            'type' => 'milestone', 'title' => 'Challenge ' . self::$seq++, 'icon' => 'flag', 'description' => 'Do the thing.',
            'trigger' => 'course.completed', 'conditions' => '[]', 'target' => '1', 'xp' => '100', 'badge' => '',
            'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '0', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        ];
    }

    private function challenge(?int $t, array $o = []): int
    {
        return $this->catalog($t)->create(self::input($o), self::ADMIN);
    }

    private function badge(?int $t, int $xp = 0): int
    {
        return (new BadgeCatalogService(self::db($t), new BadgeArtworkStorage(sys_get_temp_dir(), $t, static fn() => true)))
            ->create(['name' => 'Badge ' . self::$seq++, 'description' => 'x', 'icon' => 'flag', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => (string)$xp, 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
    }

    /** @param list<array> $rewards */
    private function completionRule(?int $t, int $challengeId, array $rewards): int
    {
        return (new RuleCatalogService(self::db($t)))->create([
            'name' => 'On challenge ' . $challengeId . ' ' . self::$seq++, 'event' => EventRegistry::CHALLENGE_COMPLETED,
            'conditions' => json_encode([['field' => 'challenge_id', 'operator' => 'equals', 'value' => (string)$challengeId]]),
            'rewards' => json_encode($rewards), 'frequency' => 'repeatable', 'max_per_learner' => '', 'cooldown_hours' => '0',
        ], self::ADMIN);
    }

    /** The production subscribers, in an explicit LMS timezone. */
    private static function subscribers(string $zone = 'UTC'): callable
    {
        return static fn(Db $scoped): array => [new ChallengeEngine($scoped, new \DateTimeZone($zone)), new ChallengeRewardService($scoped)];
    }

    private function processor(?callable $subscribers = null, ?callable $clock = null, array &$log = []): OutboxProcessor
    {
        return new OutboxProcessor(
            self::db(null),
            static fn(Db $db): RuleEngine => new RuleEngine($db, null, new \DateTimeZone('UTC')),
            static function (string $m) use (&$log): void {
                $log[] = $m;
            },
            $clock,
            [],
            null,
            $subscribers ?? self::subscribers()
        );
    }

    private static function event(string $name, int $user, string $at, array $fields = [], string $occurrence = ''): NormalizedEvent
    {
        return NormalizedEvent::create($name, $user, self::utc($at), $fields, $occurrence);
    }

    private static function course(int $user, int $course, string $at = '2026-03-12 09:00:00'): NormalizedEvent
    {
        return self::event('course.completed', $user, $at, ['course_id' => $course], 'completed:' . preg_replace('/\D/', '', $at));
    }

    /** Queues the event in the tenant's outbox and processes it inline, as a request would. */
    private function deliver(?int $t, NormalizedEvent $event, ?OutboxProcessor $processor = null): array
    {
        $id = (new OutboxRepository(self::db($t)))->enqueue($event, 'test.event', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        return $id === null ? ['claimed' => 0] : ($processor ?? $this->processor())->processIds([$id]);
    }

    private function participant(?int $t, int $challenge, int $user): ?array
    {
        return self::db($t)->selectOne('SELECT progress, joined_at, completed_at, winner_rank FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c AND user_id = :u', ['c' => $challenge, 'u' => $user]);
    }

    private function completions(?int $t, int $challenge): int
    {
        return (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c AND completed_at IS NOT NULL', ['c' => $challenge]);
    }

    private function xp(?int $t, int $user): array
    {
        $db = self::db($t);
        return [
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $user]),
            (int)$db->scalar('SELECT COALESCE(MAX(xp_total), 0) AS n FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]),
        ];
    }

    private function badges(?int $t, int $user): int
    {
        return (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND user_id = :u AND revoked_at IS NULL', ['u' => $user]);
    }

    private function outboxOf(?int $t, string $event): array
    {
        return array_column(self::db(null)->selectAcrossTenants('SELECT status FROM {event_outbox} WHERE tenant_id = :t AND event_name = :e', ['t' => $t, 'e' => $event]), 'status');
    }

    private function card(?int $t, int $user, int $challenge, string $now = self::NOW): ?array
    {
        foreach ($this->learnerView($t, $now)->board($user)['sections'] as $cards) {
            foreach ($cards as $card) {
                if ($card['id'] === $challenge) {
                    return $card;
                }
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ admin persistence

    public function testTheBuilderPersistsAValidatedChallenge(): void
    {
        $t = self::freshTenant();
        $badge = $this->badge($t);
        $id = $this->challenge($t, ['type' => 'first_to_complete', 'max_winners' => '3', 'target' => '2', 'badge' => (string)$badge, 'xp' => '250', 'opt_in' => '1',
            'conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '55']])]);
        $c = $this->catalog($t)->find($id);
        $this->assertSame(['first_to_complete', 'course.completed', 2, true, 3, 250, $badge, 'all', 'active', '2026-03-01 00:00:00', '2026-03-31 23:59:59'],
            [$c['type'], $c['trigger'], $c['target'], $c['opt_in'], $c['max_winners'], $c['reward_xp'], $c['reward_badge_id'], $c['eligibility'], $c['status'], $c['start_at'], $c['end_at']]);
        $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'challenge.created']));
        $row = (new ChallengePresenter($this->catalog($t), self::db($t), new TerminologyService('XP', 'XP')))->rows()[0];
        $this->assertSame([$id, 'Active'], [$row['id'], $row['status']]);
    }

    public function testInvalidBuilderInputIsRefusedFieldByField(): void
    {
        $t = self::freshTenant();
        $cases = [
            'type' => ['type' => 'team'],
            'title' => ['title' => ''],
            'icon' => ['icon' => '<script>'],
            'description' => ['description' => str_repeat('x', 256)],
            'trigger' => ['trigger' => 'challenge.completed'],
            'conditions' => ['conditions' => json_encode([['field' => 'department', 'operator' => 'equals', 'value' => 'x']])],
            'target' => ['target' => '0'],
            'xp' => ['xp' => '-5'],
            'badge' => ['badge' => '999999'],
            'max_winners' => ['type' => 'first_to_complete', 'max_winners' => '0'],
            'eligibility' => ['eligibility' => 'department:5'],
            'start_date' => ['start_date' => '2026-02-30'],
            'end_date' => ['end_date' => '2026-02-01'],
        ];
        foreach ($cases as $field => $override) {
            $e = $this->refused(fn() => $this->challenge($t, $override));
            $this->assertArrayHasKey($field, $e->toArray()['fields'], $field);
        }
        // Score: a test trigger and a score condition.
        $this->assertArrayHasKey('trigger', $this->refused(fn() => $this->challenge($t, ['type' => 'score']))->toArray()['fields']);
        $this->assertArrayHasKey('conditions', $this->refused(fn() => $this->challenge($t, ['type' => 'score', 'trigger' => 'test.passed']))->toArray()['fields']);
        $this->assertGreaterThan(0, $this->challenge($t, ['type' => 'score', 'trigger' => 'test.passed', 'conditions' => json_encode([['field' => 'score', 'operator' => 'gte', 'value' => '90']])]));
        // A window that is already over cannot be created.
        $this->assertArrayHasKey('end_date', $this->refused(fn() => $this->challenge($t, ['start_date' => '2026-02-01', 'end_date' => '2026-02-28']))->toArray()['fields']);
        $this->assertSame(1, $this->rows('challenges', 'tenant_id = :t', ['t' => $t]));
    }

    public function testTheAdminHandlerWritesOnlyForAnAuthorisedCsrfCheckedPost(): void
    {
        $t = self::freshTenant();
        $send = function (array $body, ?callable $mutate = null) use ($t): array {
            $ctx = new FakeRequestContext();
            $ctx->userId = self::learner($t, 9);
            $ctx->body = $body;
            if ($mutate) {
                $mutate($ctx);
            }
            return (new ChallengeActionHandler(new RequestGuard($ctx), $this->catalog($t)))->handle();
        };
        $body = ['op' => 'save'] + self::input();
        foreach ([[401, fn($c) => $c->authenticated = false], [403, fn($c) => $c->permissions = ['view']], [419, fn($c) => $c->submittedToken = 'forged'], [405, fn($c) => $c->method = 'GET']] as [$status, $mutate]) {
            $this->assertSame($status, $send($body, $mutate)[0]);
        }
        $this->assertSame(422, $send($body + ['tenant_id' => (string)self::freshTenant()])[0], 'a forged tenant is refused');
        $this->assertSame(0, $this->rows('challenges', 'tenant_id = :t', ['t' => $t]));
        [$status, $payload] = $send($body);
        $this->assertSame([200, 'Challenge created.'], [$status, $payload['message']]);
        $id = $payload['id'];
        $this->assertSame(422, $send(['op' => 'delete', 'id' => (string)$id])[0], 'there is no delete');
        $this->assertSame([200, 200], [$send(['op' => 'disable', 'id' => (string)$id])[0], $send(['op' => 'enable', 'id' => (string)$id])[0]]);

        // Another tenant's challenge is not found, for every operation.
        $other = self::freshTenant();
        $theirs = $this->challenge($other);
        foreach ([['op' => 'save', 'id' => (string)$theirs] + self::input(), ['op' => 'disable', 'id' => (string)$theirs], ['op' => 'end', 'id' => (string)$theirs]] as $request) {
            $this->assertSame(404, $send($request)[0], $request['op']);
        }
        $this->assertSame('active', $this->catalog($other)->find($theirs)['status']);
        $this->assertNull($this->catalog($t)->find($theirs));
    }

    public function testEditingAfterParticipationLocksWhatIsCountedAndKeepsProgress(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['target' => '3']);
        $this->catalog($t)->update($id, self::input(['target' => '2', 'title' => 'Renamed before anyone took part']), self::ADMIN);
        $this->deliver($t, self::course($u, 501));
        $this->assertSame(1, (int)$this->participant($t, $id, $u)['progress']);
        $this->assertTrue($this->catalog($t)->hasHistory($id));

        $base = self::input(['target' => '2']);
        foreach (['type' => ['type' => 'streak'], 'trigger' => ['trigger' => 'course.enrolled'], 'target' => ['target' => '1'], 'xp' => ['xp' => '5'],
            'opt_in' => ['opt_in' => '1'], 'max_winners' => ['max_winners' => '1'], 'start_date' => ['start_date' => '2026-03-02'],
            'conditions' => ['conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '9']])]] as $field => $o) {
            $e = $this->refused(fn() => $this->catalog($t)->update($id, $o + $base, self::ADMIN));
            $this->assertArrayHasKey($field, $e->toArray()['fields'], $field);
        }
        $this->assertArrayHasKey('end_date', $this->refused(fn() => $this->catalog($t)->update($id, ['end_date' => '2026-03-05'] + $base, self::ADMIN))->toArray()['fields'], 'not into the past');
        $this->catalog($t)->update($id, ['title' => 'New title', 'description' => 'New text', 'icon' => 'star', 'end_date' => '2026-04-30'] + $base, self::ADMIN);
        $c = $this->catalog($t)->find($id);
        $this->assertSame(['New title', 2, '2026-04-30 23:59:59'], [$c['title'], $c['target'], $c['end_at']]);
        $this->assertSame([1, 1], [(int)$this->participant($t, $id, $u)['progress'], $this->rows('challenge_progress', 'tenant_id = :t', ['t' => $t])], 'progress kept');
        $this->deliver($t, self::course($u, 502));
        $this->assertNotNull($this->participant($t, $id, $u)['completed_at'], 'and counting continues');
    }

    public function testDisableEnableAndEndEarlyKeepHistory(): void
    {
        $t = self::freshTenant();
        [$a, $b, $c] = [self::learner($t), self::learner($t, 2), self::learner($t, 3)];
        $id = $this->challenge($t);
        $this->deliver($t, self::course($a, 601));
        $this->catalog($t)->setEnabled($id, false, self::ADMIN);
        $this->deliver($t, self::course($b, 601));
        $this->assertNull($this->participant($t, $id, $b), 'a disabled challenge counts nothing');
        $this->assertNull($this->card($t, $b, $id), 'and is hidden from learners who did not complete it');
        $this->assertSame('completed', $this->card($t, $a, $id)['section'], 'a completion stays visible');
        $this->assertSame(409, $this->refused(fn() => $this->catalog($t)->endEarly($id, self::ADMIN), CatalogException::CONFLICT)->status());
        $this->catalog($t)->setEnabled($id, true, self::ADMIN);
        $this->deliver($t, self::course($b, 602));
        $this->assertNotNull($this->participant($t, $id, $b)['completed_at']);
        $this->catalog($t)->endEarly($id, self::ADMIN);
        $this->deliver($t, self::course($c, 603));
        $this->assertNull($this->participant($t, $id, $c), 'an ended challenge counts nothing');
        $this->assertSame([2, 2], [$this->completions($t, $id), $this->rows('challenge_progress', 'tenant_id = :t', ['t' => $t])]);
        $this->assertSame(['challenge.created', 'challenge.disabled', 'challenge.enabled', 'challenge.ended'], array_column(self::db($t)->select('SELECT action FROM {audit_log} WHERE {tenant} AND target_type = :e ORDER BY id', ['e' => 'challenge']), 'action'));
    }

    // ------------------------------------------------------------------ learner: join

    public function testJoinIsIdempotentAndRefusedWhenTheChallengeIsNotOpen(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $view = $this->learnerView($t);
        $open = $this->challenge($t, ['opt_in' => '1']);
        $card = $view->join($open, $u);
        $this->assertSame([true, 'progress', 'View Progress'], [$card['joined'], $card['action'], $card['action_label']]);
        $view->join($open, $u);
        $this->assertSame(1, $this->rows('challenge_participants', 'tenant_id = :t', ['t' => $t]), 'joining twice is one participation');
        $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'challenge.joined']));

        $future = $this->challenge($t, ['opt_in' => '1', 'start_date' => '2026-03-20']);
        $ended = $this->challenge($t, ['opt_in' => '1', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31']);
        $this->catalog($t)->endEarly($ended, self::ADMIN);
        $expired = $this->catalog($t, '2026-03-01 00:00:00')->create(self::input(['opt_in' => '1', 'start_date' => '2026-03-01', 'end_date' => '2026-03-09']), self::ADMIN);
        $disabled = $this->challenge($t, ['opt_in' => '1']);
        $this->catalog($t)->setEnabled($disabled, false, self::ADMIN);
        $automatic = $this->challenge($t, ['opt_in' => '0']);
        $full = $this->challenge($t, ['opt_in' => '1', 'type' => 'first_to_complete', 'max_winners' => '1']);
        $view->join($full, self::learner($t, 5));
        $this->deliver($t, self::course(self::learner($t, 5), 701));
        foreach (['scheduled' => [$future, 409], 'ended' => [$ended, 409], 'expired' => [$expired, 409], 'disabled' => [$disabled, 404], 'automatic' => [$automatic, 409], 'closed' => [$full, 409], 'unknown' => [999999, 404]] as $name => [$id, $status]) {
            $this->refused(fn() => $view->join($id, $u), $status);
        }
        $theirs = $this->challenge(self::freshTenant(), ['opt_in' => '1']);
        $this->refused(fn() => $view->join($theirs, $u), CatalogException::NOT_FOUND);
        // $u in $open; learner 5 in $full (joined) and in $automatic (its qualifying event counted there too).
        $this->assertSame(3, $this->rows('challenge_participants', 'tenant_id = :t', ['t' => $t]), 'no refused join wrote anything');
        // A learner of another tenant cannot join through this tenant's scope.
        $this->refused(fn() => $view->join($open, self::learner(self::freshTenant())), CatalogException::CONFLICT);
    }

    public function testOptInCountsOnlyActivityAfterJoining(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['opt_in' => '1', 'target' => '2']);
        $this->deliver($t, self::course($u, 801, '2026-03-05 10:00:00'));
        $this->assertNull($this->participant($t, $id, $u), 'not joined: nothing counted');
        $this->assertSame('join', $this->card($t, $u, $id)['action']);
        $this->learnerView($t)->join($id, $u); // joined at 2026-03-10 12:00
        $this->deliver($t, self::course($u, 802, '2026-03-10 11:59:59'));
        $this->assertSame(0, (int)$this->participant($t, $id, $u)['progress'], 'an event from before joining does not count, even when delivered later');
        $this->deliver($t, self::course($u, 803, '2026-03-10 12:00:00'));
        $this->deliver($t, self::course($u, 804, '2026-03-11 08:00:00'));
        $this->assertNotNull($this->participant($t, $id, $u)['completed_at']);
    }

    // ------------------------------------------------------------------ progress and completion

    public function testProgressComesOnlyFromTrustedEventsAndCompletesOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['target' => '3', 'xp' => '300']);
        $this->deliver($t, self::course($u, 901));
        $this->assertSame([1, 'progress', '1 / 3 courses'], [(int)$this->participant($t, $id, $u)['progress'], $this->card($t, $u, $id)['action'], $this->card($t, $u, $id)['progress_label']], 'automatic: taking part from the first event');
        $this->deliver($t, self::course($u, 901, '2026-03-13 09:00:00'));
        $this->assertSame(1, (int)$this->participant($t, $id, $u)['progress'], 'the same course again is the same unit');
        $this->assertSame(['claimed' => 0], $this->deliver($t, self::course($u, 901)), 'a redelivered occurrence is not queued twice');
        $this->deliver($t, self::course($u, 902));
        $this->assertNull($this->participant($t, $id, $u)['completed_at']);
        $this->assertSame([0, 0], $this->xp($t, $u));
        $this->deliver($t, self::course($u, 903));
        $p = $this->participant($t, $id, $u);
        $this->assertSame([3, '2026-03-12 09:00:00', 1], [(int)$p['progress'], substr((string)$p['completed_at'], 0, 19), (int)$p['winner_rank']], 'completed at the qualifying event time');
        $this->assertSame([1, 300], $this->xp($t, $u), 'the challenge reward, once');
        $this->assertSame(['processed'], $this->outboxOf($t, EventRegistry::CHALLENGE_COMPLETED), 'one challenge.completed, delivered through the outbox');
        $this->deliver($t, self::course($u, 904, '2026-03-14 09:00:00'));
        $p = $this->participant($t, $id, $u);
        $this->assertSame([1, [1, 300], '2026-03-12 09:00:00', 1], [$this->completions($t, $id), $this->xp($t, $u), substr((string)$p['completed_at'], 0, 19), (int)$p['winner_rank']], 'activity after completion changes nothing');
        $card = $this->card($t, $u, $id);
        $this->assertSame(['completed', 100, '+300 XP'], [$card['section'], $card['percent'], $card['reward_label']]);
        // The event log lists challenge.completed (no rule matched it).
        $this->assertSame(1, $this->rows('event_log', 'tenant_id = :t AND event_name = :e', ['t' => $t, 'e' => EventRegistry::CHALLENGE_COMPLETED]));
    }

    public function testConditionsFilterWhatCounts(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '42']])]);
        $this->deliver($t, self::course($u, 41));
        $this->assertNull($this->participant($t, $id, $u));
        $this->deliver($t, self::course($u, 42));
        $this->assertNotNull($this->participant($t, $id, $u)['completed_at']);
    }

    public function testScoreChallengesCountDistinctTestsMeetingTheScore(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['type' => 'score', 'trigger' => 'test.completed', 'target' => '2', 'conditions' => json_encode([['field' => 'score', 'operator' => 'gte', 'value' => '90']])]);
        $test = fn(int $test, float $score, int $attempt) => self::event('test.completed', $u, '2026-03-12 10:0' . $attempt . ':00', ['test_id' => $test, 'score' => $score, 'attempt' => $attempt], "track:$test:attempt:$attempt");
        $this->deliver($t, $test(1, 80.0, 1));
        $this->assertNull($this->participant($t, $id, $u), 'below the score');
        $this->deliver($t, $test(1, 95.0, 2));
        $this->deliver($t, $test(1, 100.0, 3));
        $this->assertSame(1, (int)$this->participant($t, $id, $u)['progress'], 'one test, however many attempts');
        $this->deliver($t, $test(2, 90.0, 1));
        $this->assertNotNull($this->participant($t, $id, $u)['completed_at']);
    }

    public function testStreaksCountConsecutiveLocalDays(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['type' => 'streak', 'trigger' => 'user.login', 'target' => '3']);
        $login = fn(string $at) => self::event('user.login', $u, $at, [], 'login:' . preg_replace('/\D/', '', $at));
        $this->deliver($t, $login('2026-03-02 08:00:00'));
        $this->deliver($t, $login('2026-03-02 18:00:00'));
        $this->assertSame(1, (int)$this->participant($t, $id, $u)['progress'], 'two sign-ins on one day are one day');
        $this->deliver($t, $login('2026-03-03 08:00:00'));
        $this->deliver($t, $login('2026-03-05 08:00:00'));
        $this->assertSame([1, null], [(int)$this->participant($t, $id, $u)['progress'], $this->participant($t, $id, $u)['completed_at']], 'a gap breaks the run');
        $this->assertSame(0, $this->card($t, $u, $id, '2026-03-08 12:00:00')['current'], 'shown as broken once a day is missed');
        $this->deliver($t, $login('2026-03-04 08:00:00'));
        $this->assertNotNull($this->participant($t, $id, $u)['completed_at'], 'a late-delivered day joins the runs: 2-5 March');
    }

    public function testMilestoneWithWinnerSlotsAndFirstToComplete(): void
    {
        $t = self::freshTenant();
        [$a, $b, $c] = [self::learner($t), self::learner($t, 2), self::learner($t, 3)];
        $first = $this->challenge($t, ['type' => 'first_to_complete', 'max_winners' => '2']);
        foreach ([$a, $b, $c] as $i => $u) {
            $this->deliver($t, self::course($u, 1001, '2026-03-12 09:0' . $i . ':00'));
        }
        $this->assertSame([1, 2, null], [(int)$this->participant($t, $first, $a)['winner_rank'], (int)$this->participant($t, $first, $b)['winner_rank'], $this->participant($t, $first, $c)]);
        $this->assertSame([[1, 100], [1, 100], [0, 0]], [$this->xp($t, $a), $this->xp($t, $b), $this->xp($t, $c)]);
        $this->assertSame(['details', true], [$this->card($t, $c, $first)['action'], $this->card($t, $c, $first)['closed']], 'closed for the rest');
        $this->assertSame('Completed', (new ChallengePresenter($this->catalog($t), self::db($t), new TerminologyService('XP', 'XP')))->rows()[0]['status']);
    }

    // ------------------------------------------------------------------ rewards

    public function testRewardsXpOnlyBadgeOnlyXpAndBadgeAndNoRule(): void
    {
        $t = self::freshTenant();
        $badge = $this->badge($t);
        $ruleBadge = $this->badge($t);
        $cases = [
            'xp only' => [['xp' => '100'], [], [1, 100], 0],
            'badge only' => [['xp' => '0', 'badge' => (string)$badge], [], [0, 0], 1],
            'xp + badge' => [['xp' => '100', 'badge' => (string)$badge], [], [1, 100], 1],
            'no reward, no rule' => [['xp' => '0'], [], [0, 0], 0],
            'rule: xp' => [['xp' => '0'], [['type' => 'xp', 'amount' => '40']], [1, 40], 0],
            'rule: badge' => [['xp' => '0'], [['type' => 'badge', 'badge' => (string)$ruleBadge]], [0, 0], 1],
            'rule: xp + badge, and the challenge xp' => [['xp' => '100'], [['type' => 'xp', 'amount' => '40'], ['type' => 'badge', 'badge' => (string)$ruleBadge]], [2, 140], 1],
        ];
        $i = 1;
        foreach ($cases as $name => [$challenge, $rule, $xp, $badges]) {
            $u = self::learner($t, $i++);
            $id = $this->challenge($t, $challenge + ['conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => (string)(1100 + $i)]])]);
            if ($rule) {
                $this->completionRule($t, $id, $rule);
            }
            $this->deliver($t, self::course($u, 1100 + $i));
            $this->assertNotNull($this->participant($t, $id, $u)['completed_at'], "$name: completed");
            $this->assertSame([$xp, $badges], [$this->xp($t, $u), $this->badges($t, $u)], $name);
            // Redelivering challenge.completed itself pays nothing more.
            $this->processor()->processIds([]);
            (new ChallengeRewardService(self::db($t)))->onEvent(self::event(EventRegistry::CHALLENGE_COMPLETED, $u, '2026-03-12 09:00:00', ['challenge_id' => $id]));
            $this->assertSame([$xp, $badges], [$this->xp($t, $u), $this->badges($t, $u)], "$name: paid once");
        }
    }

    public function testTheRewardServicePaysOnlyRecordedCompletions(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['xp' => '500']);
        $forged = self::event(EventRegistry::CHALLENGE_COMPLETED, $u, '2026-03-12 09:00:00', ['challenge_id' => $id]);
        $this->deliver($t, $forged);
        $this->assertSame([0, 0], $this->xp($t, $u), 'a challenge.completed without a completion in the challenge domain pays nothing');
        $other = self::freshTenant();
        $this->deliver($other, self::event(EventRegistry::CHALLENGE_COMPLETED, self::learner($other), '2026-03-12 09:00:00', ['challenge_id' => $id]));
        $this->assertSame([0, 0], $this->xp($other, self::learner($other)), 'nor for another tenant');
    }

    public function testAFailedRewardRetriesAndIsPaidOnceWhileTheCompletionStands(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $badge = $this->badge($t);
        $id = $this->challenge($t, ['xp' => '200', 'badge' => (string)$badge]);
        $this->completionRule($t, $id, [['type' => 'xp', 'amount' => '30']]);
        $fail = 2;
        $flaky = static function (Db $scoped) use (&$fail): array {
            return [new ChallengeEngine($scoped, new \DateTimeZone('UTC')), new class ($scoped, $fail) implements EventSubscriber {
                private ChallengeRewardService $inner;
                private int $fail;

                public function __construct(Db $db, int &$fail)
                {
                    $this->inner = new ChallengeRewardService($db);
                    $this->fail = &$fail;
                }

                public function onEvent(NormalizedEvent $event): array
                {
                    if ($event->name() === EventRegistry::CHALLENGE_COMPLETED && $this->fail-- > 0) {
                        throw new \RuntimeException('reward store unavailable');
                    }
                    return $this->inner->onEvent($event);
                }
            }];
        };
        $log = [];
        $this->deliver($t, self::course($u, 1201), $this->processor($flaky, null, $log));
        $this->assertNotNull($this->participant($t, $id, $u)['completed_at'], 'the completion is committed');
        $this->assertSame(['pending'], $this->outboxOf($t, EventRegistry::CHALLENGE_COMPLETED), 'the reward waits for a retry');
        $this->assertSame([1, 30], $this->xp($t, $u), 'the rule on challenge.completed ran; the challenge reward did not');
        $this->assertStringContainsString('reward store unavailable', implode("\n", $log));
        // The worker, after the backoff: fails once more, then pays.
        $later = static fn(int $minutes): callable => static fn(): \DateTimeImmutable => new \DateTimeImmutable('+' . $minutes . ' minutes', new \DateTimeZone('UTC'));
        $this->processor($flaky, $later(2))->run(10, 30.0, 10);
        $this->assertSame([[1, 30], 0], [$this->xp($t, $u), $this->badges($t, $u)]);
        $this->processor($flaky, $later(10))->run(10, 30.0, 10);
        $this->assertSame([[2, 230], 1, ['processed']], [$this->xp($t, $u), $this->badges($t, $u), $this->outboxOf($t, EventRegistry::CHALLENGE_COMPLETED)], 'paid once, the rule not paid again');
        $this->processor(null, $later(120))->run(10, 30.0, 10);
        $this->assertSame([[2, 230], 1, 1], [$this->xp($t, $u), $this->badges($t, $u), $this->completions($t, $id)]);
    }

    public function testAFailureWhileCountingRetriesTheSourceEventWithoutDoubleCounting(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['target' => '1', 'xp' => '70']);
        $broken = static fn(Db $scoped): array => [new class implements EventSubscriber {
            public function onEvent(NormalizedEvent $event): array
            {
                throw new \RuntimeException('challenge store unavailable');
            }
        }];
        $this->deliver($t, self::course($u, 1301), $this->processor($broken));
        $this->assertNull($this->participant($t, $id, $u));
        $this->assertSame(['pending'], $this->outboxOf($t, 'course.completed'));
        $this->processor(null, static fn() => new \DateTimeImmutable('+2 minutes', new \DateTimeZone('UTC')))->run(10, 30.0, 10);
        $this->assertSame([1, [1, 70]], [$this->completions($t, $id), $this->xp($t, $u)]);
        $this->assertSame(1, $this->rows('challenge_progress', 'tenant_id = :t', ['t' => $t]));
    }

    // ------------------------------------------------------------------ dates

    public function testWindowBoundariesInTheLmsTimezone(): void
    {
        $t = self::freshTenant();
        $id = $this->catalog($t, '2026-03-01 00:00:00', 'Europe/Rome')->create(self::input(['start_date' => '2026-03-29', 'end_date' => '2026-03-29', 'target' => '1']), self::ADMIN);
        $rome = self::subscribers('Europe/Rome');
        // Rome: CET (+1) until 2026-03-29 02:00, then CEST (+2). The window is 29 March 00:00:00 - 23:59:59 Rome time.
        $cases = [
            1 => ['2026-03-28 22:59:59', false, 'one second before the start (23:59:59 Rome)'],
            2 => ['2026-03-28 23:00:00', true, 'exactly the start (00:00:00 Rome)'],
            3 => ['2026-03-29 01:00:00', true, 'across the DST jump (03:00 CEST)'],
            4 => ['2026-03-29 21:59:59', true, 'exactly the end (23:59:59 CEST)'],
            5 => ['2026-03-29 22:00:00', false, 'after the end (00:00 on the 30th)'],
        ];
        foreach ($cases as $i => [$utc, $counts, $name]) {
            $u = self::learner($t, $i);
            $this->deliver($t, self::course($u, 1400 + $i, $utc), $this->processor($rome));
            $p = $this->participant($t, $id, $u);
            $this->assertSame($counts, $p !== null && $p['completed_at'] !== null, $name);
        }
        $this->assertSame('2026-03-29 00:00:00', substr((string)$this->participant($t, $id, self::learner($t, 2))['completed_at'], 0, 19), 'stored in LMS-local time');
    }

    public function testTheLearnerBoardFollowsTheWindow(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['opt_in' => '1', 'start_date' => '2026-03-15', 'end_date' => '2026-03-20']);
        $this->assertSame(['upcoming', 'details'], [$this->card($t, $u, $id, '2026-03-14 23:59:59')['section'], $this->card($t, $u, $id, '2026-03-14 23:59:59')['action']]);
        $this->assertSame(['active', 'join'], [$this->card($t, $u, $id, '2026-03-15 00:00:00')['section'], $this->card($t, $u, $id, '2026-03-15 00:00:00')['action']]);
        $this->assertSame('active', $this->card($t, $u, $id, '2026-03-20 23:59:59')['section']);
        $this->assertNull($this->card($t, $u, $id, '2026-03-21 00:00:00'), 'ended without completing: not listed');
        $this->refused(fn() => $this->learnerView($t, '2026-03-21 00:00:00')->join($id, $u), CatalogException::CONFLICT);
    }

    // ------------------------------------------------------------------ hub, overview, tenant isolation

    public function testHubOverviewAndAdminFiguresComeFromTheChallengeDomain(): void
    {
        $t = self::freshTenant();
        [$a, $b] = [self::learner($t), self::learner($t, 2)];
        $hub = $this->learnerView($t)->hub($a);
        $this->assertSame(['resume' => null, 'featured' => null], $hub, 'no challenges: nothing to show');
        $join = $this->challenge($t, ['opt_in' => '1', 'title' => 'Join me']);
        $this->assertSame([null, $join], [$this->learnerView($t)->hub($a)['resume'], $this->learnerView($t)->hub($a)['featured']['id']]);
        $auto = $this->challenge($t, ['target' => '2', 'title' => 'Running']);
        $this->deliver($t, self::course($a, 1501));
        $hub = $this->learnerView($t)->hub($a);
        $this->assertSame([$auto, $auto, 50], [$hub['resume']['id'], $hub['featured']['id'], $hub['resume']['percent']]);
        $this->deliver($t, self::course($b, 1501));
        $this->deliver($t, self::course($b, 1502));

        $presenter = new ChallengePresenter($this->catalog($t), self::db($t), new TerminologyService('XP', 'XP'));
        $summary = array_column($presenter->summary($presenter->rows()), 'value', 'key');
        $this->assertSame(['2', '2', '2'], [$summary['total_challenges'], $summary['active_challenges'], $summary['total_participants']]);
        $list = $presenter->participants($auto);
        $this->assertSame([2, 'completed', 'scheduled'], [$list['total'], $list['rows'][0]['status'], $list['rows'][1]['status']], 'completed first, then in progress');
        $this->assertNull($presenter->participants($this->challenge(self::freshTenant())), "another tenant's challenge");

        $kpis = (new OverviewMetrics(self::db($t), self::utc('2026-03-31 12:00:00')))->kpis();
        $this->assertSame([2, 1], [$kpis['active_challenges']['values']['30d'], $kpis['challenge_completions']['values']['30d']]);
        $this->assertSame([0, 0], array_values(array_map(static fn($k) => $k['values']['30d'], array_intersect_key((new OverviewMetrics(self::db(self::freshTenant()), self::utc(self::NOW)))->kpis(), ['active_challenges' => 1, 'challenge_completions' => 1]))), 'another tenant sees none of it');
    }

    public function testATenantsEventsNeverTouchAnotherTenantsChallenges(): void
    {
        $t = self::freshTenant();
        $other = self::freshTenant();
        $mine = $this->challenge($t);
        $theirs = $this->challenge($other);
        $this->deliver($t, self::course(self::learner($t), 1601));
        $this->deliver($t, self::course(self::learner($other), 1601)); // a foreign learner in this tenant's request: rejected
        $this->assertSame([1, 0], [$this->completions($t, $mine), $this->completions($other, $theirs)]);
        $this->assertSame(0, $this->rows('challenge_participants', 'tenant_id = :t', ['t' => $other]));
        $this->assertSame([], $this->learnerView($other)->board(self::learner($t))['sections']['completed']);
    }

    public function testEnterpriseChallengesUseTenantIdNullAndStaySeparateFromTenants(): void
    {
        $u = 77; // an Enterprise learner (core_user.tenant_id IS NULL)
        $id = $this->challenge(null, ['xp' => '60', 'conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '1901']])]);
        $this->assertSame(1, $this->rows('challenges', 'tenant_id IS NULL AND id = :id', ['id' => $id]), 'stored with tenant_id NULL, never 0');
        $this->deliver(null, self::course($u, 1901));
        $this->assertNotNull($this->participant(null, $id, $u)['completed_at']);
        $this->assertSame([1, 60], $this->xp(null, $u));
        $this->assertSame([1, 1], [
            $this->rows('challenge_participants', 'tenant_id IS NULL AND challenge_id = :c', ['c' => $id]),
            $this->rows('challenge_progress', 'tenant_id IS NULL AND challenge_id = :c', ['c' => $id]),
        ]);
        $this->assertSame(0, $this->rows('challenge_participants', 'tenant_id = 0'), 'no row uses 0 for Enterprise');
        // A tenant sees nothing of it, and its events never reach it.
        $t = self::freshTenant();
        $this->assertNull($this->catalog($t)->find($id));
        $this->refused(fn() => $this->learnerView($t)->join($id, self::learner($t)), CatalogException::NOT_FOUND);
        $this->deliver($t, self::course(self::learner($t), 1901));
        $this->assertSame(1, $this->completions(null, $id));
        // And the Enterprise scope does not see a tenant's challenge.
        $theirs = $this->challenge($t);
        $this->assertNull($this->catalog(null)->find($theirs));
    }

    public function testATenantCannotReadAnotherTenantsParticipantsOrProgress(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $ua = self::learner($a);
        $id = $this->challenge($a, ['target' => '2']);
        $this->deliver($a, self::course($ua, 2001));
        $repoA = new \Plugin\Gamification\Repositories\ChallengeRepository(self::db($a));
        $repoB = new \Plugin\Gamification\Repositories\ChallengeRepository(self::db($b));
        $this->assertSame([1, 1], [$repoA->distinctUnits($id, $ua), count($repoA->activityDates($id, $ua))]);
        $this->assertSame([null, [], 0, [], 0, []], [
            $repoB->find($id), $repoB->participantsOf($id, 100), $repoB->distinctUnits($id, $ua), $repoB->activityDates($id, $ua),
            $repoB->completedCount($id), $repoB->participationOf($ua),
        ]);
        $this->assertNull((new ChallengePresenter($this->catalog($b), self::db($b), new TerminologyService('XP', 'XP')))->participants($id));
        $this->assertSame(['learners' => 0, 'participations' => 0, 'completions' => 0], $repoB->totals());
        $this->assertNull($this->card($b, $ua, $id));
    }

    // ------------------------------------------------------------------ concurrency

    public function testConcurrentQualifyingEventsCompleteAndPayOnce(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['xp' => '100']);
        $op = fn(int $course) => ['type' => 'challenge', 'event' => 'course.completed', 'user' => $u, 'at' => '2026-03-12 09:00:00', 'fields' => ['course_id' => $course], 'occurrence' => 'completed:' . $course];
        $results = $this->runConcurrently($t, [$op(1701), $op(1702), $op(1703), $op(1704)]);
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
        }
        $this->assertSame([1, [1, 100]], [$this->completions($t, $id), $this->xp($t, $u)]);
        $this->assertSame(['processed', 'processed', 'processed', 'processed'], $this->outboxOf($t, 'course.completed'), 'no event needed a retry');
        $this->assertSame(1, $this->rows('event_outbox', 'tenant_id = :t AND event_name = :e', ['t' => $t, 'e' => EventRegistry::CHALLENGE_COMPLETED]));
    }

    public function testConcurrentLearnersRaceForTheLastWinnerSlot(): void
    {
        $t = self::freshTenant();
        $id = $this->challenge($t, ['type' => 'first_to_complete', 'max_winners' => '1', 'xp' => '100']);
        $ops = [];
        foreach ([1, 2, 3, 4] as $i) {
            $ops[] = ['type' => 'challenge', 'event' => 'course.completed', 'user' => self::learner($t, $i), 'at' => '2026-03-12 09:00:00', 'fields' => ['course_id' => 1801], 'occurrence' => 'completed:' . $i];
        }
        foreach ($this->runConcurrently($t, $ops) as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
        }
        $this->assertSame(1, $this->completions($t, $id), 'one winner');
        $this->assertSame(1, (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant}'), 'one reward');
        // Serialised by the challenge lock: no worker lost a race on the unique winner rank and had to retry.
        $this->assertSame(['processed', 'processed', 'processed', 'processed'], $this->outboxOf($t, 'course.completed'));
    }

    public function testConcurrentCompletionsOfUnlimitedChallengesGetDistinctRanks(): void
    {
        $t = self::freshTenant();
        $id = $this->challenge($t, ['xp' => '10']);
        $ops = [];
        foreach ([1, 2, 3, 4] as $i) {
            $ops[] = ['type' => 'challenge', 'event' => 'course.completed', 'user' => self::learner($t, $i), 'at' => '2026-03-12 09:00:00', 'fields' => ['course_id' => 2101], 'occurrence' => 'completed:' . $i];
        }
        foreach ($this->runConcurrently($t, $ops) as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
        }
        $ranks = array_map('intval', array_column(self::db($t)->select('SELECT winner_rank FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c ORDER BY winner_rank', ['c' => $id]), 'winner_rank'));
        $this->assertSame([1, 2, 3, 4], $ranks);
        $this->assertSame(['processed', 'processed', 'processed', 'processed'], $this->outboxOf($t, 'course.completed'), 'no worker lost a rank race');
    }

    public function testConcurrentJoinsAreOneParticipation(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->challenge($t, ['opt_in' => '1', 'start_date' => '2026-03-01', 'end_date' => '2099-12-31']);
        $results = $this->runConcurrently($t, array_fill(0, 4, ['type' => 'join', 'challenge' => $id, 'user' => $u]));
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
        }
        $this->assertSame(1, $this->rows('challenge_participants', 'tenant_id = :t', ['t' => $t]));
    }
}
