<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\PollActionHandler;
use Plugin\Gamification\Admin\PollPresenter;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Integration\OutboxProcessor;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\ChallengeEngine;
use Plugin\Gamification\Services\ChallengeRewardService;
use Plugin\Gamification\Services\OverviewMetrics;
use Plugin\Gamification\Services\PollCatalogService;
use Plugin\Gamification\Services\PollResponseService;
use Plugin\Gamification\Services\PollRewardService;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Tests\Support\FakeRequestContext;

/**
 * Phase 5B end to end on a real server: Poll Builder persistence (admin
 * handler and service), learner responses (PollResponseService) and the
 * response's poll.completed through the real event outbox -> OutboxProcessor
 * -> RuleEngine (rules on poll.completed) + PollRewardService (participation
 * XP) + ChallengeEngine (poll challenges) -> RewardEngine / BadgeService.
 *
 * Times: "LMS timezone" UTC unless a test says otherwise; poll windows in
 * March 2026 with the clocks pinned inside them.
 */
abstract class PollIntegrationTestCase extends CatalogIntegrationTestCase
{
    private const NOW = '2026-03-10 12:00:00';
    private static int $seq = 100;

    private static function utc(string $at): \DateTimeImmutable
    {
        return new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
    }

    private static function clock(string $at = self::NOW): callable
    {
        return static fn(): \DateTimeImmutable => self::utc($at);
    }

    private function catalog(?int $t, string $now = self::NOW): PollCatalogService
    {
        return new PollCatalogService(self::db($t), self::clock($now), new \DateTimeZone('UTC'));
    }

    /** The production subscribers in an explicit LMS timezone. */
    private static function subscribers(string $zone = 'UTC', ?callable $reward = null): callable
    {
        return static fn(Db $s): array => [new ChallengeEngine($s, new \DateTimeZone($zone)), new ChallengeRewardService($s), $reward ? $reward($s) : new PollRewardService($s)];
    }

    private function processor(?callable $subscribers = null, ?callable $clock = null, array &$log = []): OutboxProcessor
    {
        return new OutboxProcessor(self::db(null), static fn(Db $db): RuleEngine => new RuleEngine($db, null, new \DateTimeZone('UTC')), static function (string $m) use (&$log): void {
            $log[] = $m;
        }, $clock, [], null, $subscribers ?? self::subscribers());
    }

    /** What the request does after the response commits: process its event inline. */
    private function inline(?callable $subscribers = null, array &$log = []): callable
    {
        return function (Db $db, array $ids) use ($subscribers, &$log): void {
            $this->processor($subscribers, null, $log)->processIds($ids);
        };
    }

    private function learnerView(?int $t, string $now = self::NOW, string $zone = 'UTC', ?callable $deliver = null): PollResponseService
    {
        return new PollResponseService(self::db($t), new TerminologyService('XP', 'XP'), self::clock($now), new \DateTimeZone($zone), $deliver ?? $this->inline());
    }

    private static function input(array $o = []): array
    {
        return $o + [
            'question' => 'Question ' . self::$seq++ . '?', 'description' => 'Tell us.', 'type' => 'single_choice',
            'options' => json_encode(['Alpha', 'Beta', 'Gamma']), 'max_selections' => '', 'low_label' => '', 'high_label' => '',
            'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'xp' => '20', 'anonymous' => '0', 'show_results' => '1',
        ];
    }

    private function poll(?int $t, array $o = []): int
    {
        return $this->catalog($t)->create(self::input($o), self::ADMIN);
    }

    /** @return array<string, int> label => option id */
    private function options(?int $t, int $poll): array
    {
        return array_map('intval', array_column(self::db($t)->select('SELECT id, label FROM {poll_options} WHERE {tenant} AND poll_id = :p ORDER BY sort_order', ['p' => $poll]), 'id', 'label'));
    }

    private function vote(?int $t, int $poll, int $user, array $answer, string $now = self::NOW, ?callable $deliver = null): array
    {
        return $this->learnerView($t, $now, 'UTC', $deliver)->respond($poll, $user, $answer);
    }

    private function responses(?int $t, int $poll): int
    {
        return (int)self::db($t)->scalar('SELECT COUNT(*) AS n FROM {poll_responses} WHERE {tenant} AND poll_id = :p', ['p' => $poll]);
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

    private function outbox(int $t, string $event = EventRegistry::POLL_COMPLETED): array
    {
        return self::db(null)->selectAcrossTenants('SELECT status, occurrence, occurred_at, source_ref FROM {event_outbox} WHERE tenant_id = :t AND event_name = :e ORDER BY id', ['t' => $t, 'e' => $event]);
    }

    private function card(?int $t, int $user, int $poll, string $now = self::NOW): ?array
    {
        foreach ($this->learnerView($t, $now)->board($user)['polls'] as $c) {
            if ($c['id'] === $poll) {
                return $c;
            }
        }
        return null;
    }

    private function badge(int $t): int
    {
        return (new BadgeCatalogService(self::db($t), new BadgeArtworkStorage(sys_get_temp_dir(), $t, static fn() => true)))
            ->create(['name' => 'Badge ' . self::$seq++, 'description' => 'x', 'icon' => 'flag', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '0', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
    }

    private function rule(int $t, array $rewards, array $o = []): int
    {
        return (new RuleCatalogService(self::db($t)))->create([
            'name' => 'Poll rule ' . self::$seq++, 'event' => EventRegistry::POLL_COMPLETED, 'conditions' => json_encode($o['conditions'] ?? []),
            'rewards' => json_encode($rewards), 'frequency' => $o['frequency'] ?? 'repeatable', 'max_per_learner' => '', 'cooldown_hours' => '0',
        ], self::ADMIN);
    }

    // ------------------------------------------------------------------ admin

    public function testTheBuilderPersistsEachPollType(): void
    {
        $t = self::freshTenant();
        $single = $this->poll($t);
        $multi = $this->poll($t, ['type' => 'multiple_choice', 'options' => json_encode(['A', 'B', 'C', 'D']), 'max_selections' => '2']);
        $rating = $this->poll($t, ['type' => 'rating_scale', 'options' => '[]', 'low_label' => 'Very poor', 'high_label' => 'Excellent', 'anonymous' => '1']);
        $rows = array_column((new PollPresenter($this->catalog($t), self::db($t)))->rows(), null, 'id');
        $this->assertSame(['single_choice', ['Alpha', 'Beta', 'Gamma'], null, 'Active', 20], [$rows[$single]['type'], array_column($rows[$single]['options'], 'label'), $rows[$single]['max_selections'], $rows[$single]['status'], $rows[$single]['xp_reward']]);
        $this->assertSame(['multiple_choice', 2, 4], [$rows[$multi]['type'], $rows[$multi]['max_selections'], count($rows[$multi]['options'])]);
        $this->assertSame(['rating_scale', [], ['min' => 1, 'max' => 5, 'low_label' => 'Very poor', 'high_label' => 'Excellent'], true], [$rows[$rating]['type'], $rows[$rating]['options'], $rows[$rating]['rating'], $rows[$rating]['anonymous']]);
        $this->assertSame(0, $this->rows('poll_options', 'tenant_id = :t AND poll_id = :p', ['t' => $t, 'p' => $rating]), 'a rating poll stores no fake options');
        $this->assertSame(3, $this->rows('audit_log', 'tenant_id = :t AND action = :a', ['t' => $t, 'a' => 'poll.created']));
    }

    public function testInvalidBuilderInputIsRefusedFieldByField(): void
    {
        $t = self::freshTenant();
        $cases = [
            'question' => ['question' => ''],
            'type' => ['type' => 'ranking'],
            'options' => [['options' => json_encode(['Only one'])], ['options' => json_encode(['A', 'a'])], ['options' => json_encode(['A', ''])], ['options' => json_encode(array_map('strval', range(1, 7)))], ['options' => json_encode(['A', str_repeat('x', 101)])], ['options' => '{"bad":1}']],
            'max_selections' => [['type' => 'multiple_choice', 'max_selections' => '1'], ['type' => 'multiple_choice', 'max_selections' => '4']],
            'low_label' => ['type' => 'rating_scale', 'options' => '[]', 'low_label' => str_repeat('x', 41)],
            'start_date' => ['start_date' => '2026-02-30'],
            'end_date' => [['end_date' => '2026-03-01'], ['end_date' => '2026-02-01']],
            'xp' => [['xp' => '-1'], ['xp' => '1.5']],
            'description' => ['description' => str_repeat('d', 501)],
        ];
        foreach ($cases as $field => $variants) {
            foreach (isset($variants[0]) ? $variants : [$variants] as $o) {
                $e = $this->refused(fn() => $this->poll($t, $o));
                $this->assertArrayHasKey($field, $e->toArray()['fields'], $field . ' ' . json_encode($o));
            }
        }
        $this->assertArrayHasKey('end_date', $this->refused(fn() => $this->poll($t, ['start_date' => '2026-02-01', 'end_date' => '2026-02-20']))->toArray()['fields'], 'already over');
        $this->assertSame(0, $this->rows('polls', 'tenant_id = :t', ['t' => $t]));
    }

    public function testTheAdminHandlerIsTenantSafeAndRequiresAnAuthorisedPost(): void
    {
        $t = self::freshTenant();
        $send = function (array $body, ?callable $mutate = null) use ($t): array {
            $ctx = new FakeRequestContext();
            $ctx->userId = self::learner($t, 9);
            $ctx->body = $body;
            if ($mutate) {
                $mutate($ctx);
            }
            return (new PollActionHandler(new RequestGuard($ctx), $this->catalog($t)))->handle();
        };
        $body = ['op' => 'save'] + self::input();
        foreach ([[401, fn($c) => $c->authenticated = false], [403, fn($c) => $c->permissions = ['view']], [419, fn($c) => $c->submittedToken = 'forged'], [405, fn($c) => $c->method = 'GET']] as [$status, $mutate]) {
            $this->assertSame($status, $send($body, $mutate)[0]);
        }
        $this->assertSame(422, $send($body + ['tenant_id' => (string)self::freshTenant()])[0], 'a forged tenant is refused');
        $this->assertSame(0, $this->rows('polls', 'tenant_id = :t', ['t' => $t]));
        [$status, $payload] = $send($body);
        $this->assertSame([200, 'Poll created.'], [$status, $payload['message']]);
        $other = self::freshTenant();
        $theirs = $this->poll($other);
        foreach ([['op' => 'save', 'id' => (string)$theirs] + self::input(), ['op' => 'close', 'id' => (string)$theirs], ['op' => 'delete', 'id' => (string)$theirs]] as $request) {
            $this->assertSame(404, $send($request)[0], $request['op']);
        }
        $this->assertNotNull($this->catalog($other)->find($theirs));
        $this->assertNull($this->catalog($t)->find($theirs));
    }

    public function testEditingBeforeResponsesReplacesOptionsAndAfterResponsesLocksWhatWasAnswered(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->poll($t);
        $old = $this->options($t, $id);
        $this->catalog($t)->update($id, self::input(['options' => json_encode(['Red', 'Green'])]), self::ADMIN);
        $this->assertSame(['Red', 'Green'], array_keys($this->options($t, $id)));
        $this->refused(fn() => $this->vote($t, $id, $u, ['options' => [$old['Alpha']]]), CatalogException::INVALID);
        $this->vote($t, $id, $u, ['options' => [$this->options($t, $id)['Green']]]);

        $base = self::input(['options' => json_encode(['Red', 'Green']), 'question' => $this->catalog($t)->find($id)['question']]);
        foreach ([
            'type' => ['type' => 'multiple_choice'], 'question' => ['question' => 'Something else?'], 'options' => ['options' => json_encode(['Red', 'Blue'])],
            'start_date' => ['start_date' => '2026-03-02'], 'xp' => ['xp' => '500'], 'anonymous' => ['anonymous' => '1'],
        ] as $field => $o) {
            $e = $this->refused(fn() => $this->catalog($t)->update($id, $o + $base, self::ADMIN));
            $this->assertArrayHasKey($field, $e->toArray()['fields'], $field);
        }
        $this->assertArrayHasKey('options', $this->refused(fn() => $this->catalog($t)->update($id, ['options' => json_encode(['Green', 'Red'])] + $base, self::ADMIN))->toArray()['fields'], 'not even reordered');
        $this->catalog($t)->update($id, ['description' => 'New text', 'end_date' => '2026-04-30', 'show_results' => '0'] + $base, self::ADMIN);
        $p = $this->catalog($t)->find($id);
        $this->assertSame(['New text', '2026-04-30 23:59:59', false], [$p['description'], $p['end_at'], $p['show_results']]);
        $this->assertSame(['Red', 'Green'], array_keys($this->options($t, $id)), 'options untouched');
        $this->assertSame(1, $this->responses($t, $id));
    }

    public function testDeleteRemovesAnUnansweredPollAndArchivesOneWithResponses(): void
    {
        $t = self::freshTenant();
        $empty = $this->poll($t);
        $answered = $this->poll($t);
        $u = self::learner($t);
        $this->vote($t, $answered, $u, ['options' => [$this->options($t, $answered)['Beta']]]);
        $this->assertSame('deleted', $this->catalog($t)->delete($empty, self::ADMIN));
        $this->assertSame([0, 0], [$this->rows('polls', 'id = :id', ['id' => $empty]), $this->rows('poll_options', 'poll_id = :id', ['id' => $empty])]);
        $this->assertSame('archived', $this->catalog($t)->delete($answered, self::ADMIN));
        $this->assertSame([1, 1, 1], [$this->rows('polls', 'id = :id AND archived_at IS NOT NULL', ['id' => $answered]), $this->responses($t, $answered), count($this->outbox($t))], 'history kept');
        $this->assertSame([], array_column($this->catalog($t)->catalog(), 'id'), 'hidden from the admin list');
        $this->assertNull($this->card($t, $u, $answered), 'and from learners');
        $this->refused(fn() => $this->vote($t, $answered, self::learner($t, 2), ['options' => [$this->options($t, $answered)['Beta']]]), CatalogException::NOT_FOUND);
        $this->refused(fn() => $this->catalog($t)->delete($answered, self::ADMIN), CatalogException::NOT_FOUND);
        $this->assertSame(['poll.created', 'poll.created', 'poll.deleted', 'poll.archived'], array_column(self::db($t)->select('SELECT action FROM {audit_log} WHERE {tenant} AND target_type = :e ORDER BY id', ['e' => 'poll']), 'action'));
    }

    // ------------------------------------------------------------------ responses

    public function testSingleChoiceAcceptsExactlyOneOptionOfThisPoll(): void
    {
        $t = self::freshTenant();
        [$u, $v] = [self::learner($t), self::learner($t, 2)];
        $id = $this->poll($t);
        $other = $this->poll($t);
        $foreignTenant = self::freshTenant();
        $foreign = $this->poll($foreignTenant);
        $o = $this->options($t, $id);
        $bad = [
            'zero' => ['options' => []],
            'two' => ['options' => [$o['Alpha'], $o['Beta']]],
            'unknown id' => ['options' => [999999]],
            'another poll' => ['options' => [$this->options($t, $other)['Alpha']]],
            'another tenant' => ['options' => [$this->options($foreignTenant, $foreign)['Alpha']]],
            'not an id' => ['options' => ['1 OR 1=1']],
            'a rating instead' => ['rating' => '3'],
            'options and a rating' => ['options' => [$o['Alpha']], 'rating' => '3'],
            'duplicate' => ['options' => [$o['Alpha'], $o['Alpha']]],
        ];
        foreach ($bad as $name => $answer) {
            $this->refused(fn() => $this->vote($t, $id, $u, $answer), CatalogException::INVALID);
            $this->assertSame(0, $this->responses($t, $id), $name);
        }
        $result = $this->vote($t, $id, $u, ['options' => [(string)$o['Beta']]]);
        $this->assertSame(['recorded', [$o['Beta']]], [$result['status'], $result['card']['my_vote']]);
        $this->assertSame('recorded', $this->vote($t, $id, $v, ['options' => $o['Gamma']])['status'], 'a single value is accepted as one option');
        $this->assertSame([0, 0], [$this->responses($foreignTenant, $foreign), $this->responses($t, $other)]);
    }

    public function testMultipleAnswersRespectsTheMaximumAndStoresCanonicalOrder(): void
    {
        $t = self::freshTenant();
        $id = $this->poll($t, ['type' => 'multiple_choice', 'options' => json_encode(['A', 'B', 'C', 'D']), 'max_selections' => '2']);
        $o = $this->options($t, $id);
        $this->refused(fn() => $this->vote($t, $id, self::learner($t), ['options' => [$o['A'], $o['B'], $o['C']]]), CatalogException::INVALID);
        $this->refused(fn() => $this->vote($t, $id, self::learner($t), ['options' => [$o['A'], $o['A']]]), CatalogException::INVALID);
        $this->vote($t, $id, self::learner($t), ['options' => [$o['C'], $o['A']]]);
        $this->assertSame([$o['A'], $o['C']], array_map('intval', array_column(self::db($t)->select('SELECT option_id FROM {poll_response_options} WHERE {tenant} AND poll_id = :p ORDER BY id', ['p' => $id]), 'option_id')), 'stored in ascending option order');
        // No limit: any number up to the options.
        $open = $this->poll($t, ['type' => 'multiple_choice', 'options' => json_encode(['A', 'B', 'C'])]);
        $this->assertSame('recorded', $this->vote($t, $open, self::learner($t, 2), ['options' => array_values($this->options($t, $open))])['status']);
    }

    public function testRatingScaleAcceptsOneWholeNumberFromOneToFive(): void
    {
        $t = self::freshTenant();
        $id = $this->poll($t, ['type' => 'rating_scale', 'options' => '[]']);
        $choice = $this->poll($t);
        foreach (['0', '6', '3.5', 'abc', '', '-1', ['3']] as $bad) {
            $this->refused(fn() => $this->vote($t, $id, self::learner($t), ['rating' => $bad]), CatalogException::INVALID);
        }
        $this->refused(fn() => $this->vote($t, $id, self::learner($t), ['rating' => '4', 'options' => [$this->options($t, $choice)['Alpha']]]), CatalogException::INVALID);
        $this->assertSame(0, $this->responses($t, $id));
        $this->vote($t, $id, self::learner($t), ['rating' => '4']);
        $this->vote($t, $id, self::learner($t, 2), ['rating' => 5]);
        $this->assertSame([4, 5], array_map('intval', array_column(self::db($t)->select('SELECT rating FROM {poll_responses} WHERE {tenant} AND poll_id = :p ORDER BY rating', ['p' => $id]), 'rating')));
        $this->assertSame(0, $this->rows('poll_response_options', 'poll_id = :p', ['p' => $id]));
    }

    public function testOneResponsePerLearnerWithOneEventAndOneReward(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->poll($t, ['xp' => '30']);
        $o = $this->options($t, $id);
        $this->assertSame('recorded', $this->vote($t, $id, $u, ['options' => [$o['Alpha']]])['status']);
        $again = $this->vote($t, $id, $u, ['options' => [$o['Gamma']]], '2026-03-11 09:00:00');
        $this->assertSame(['already', [$o['Alpha']]], [$again['status'], $again['card']['my_vote']], 'the first response stands');
        $this->assertSame([1, 1, [1, 30]], [$this->responses($t, $id), count($this->outbox($t)), $this->xp($t, $u)]);
        $event = $this->outbox($t)[0];
        $response = (int)self::db($t)->scalar('SELECT id AS n FROM {poll_responses} WHERE {tenant} AND poll_id = :p', ['p' => $id]);
        $this->assertSame(['processed', 'response:' . $response, '2026-03-10 12:00:00', 'poll:' . $id], [$event['status'], $event['occurrence'], substr((string)$event['occurred_at'], 0, 19), $event['source_ref']]);
        $this->assertSame(1, $this->rows('event_log', 'tenant_id = :t AND event_name = :e', ['t' => $t, 'e' => EventRegistry::POLL_COMPLETED]), 'RuleEngine logged it once');
    }

    public function testTheResponseAndItsEventCommitOrRollBackTogether(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->poll($t);
        try {
            self::db($t)->transaction(function () use ($t, $id, $u): void {
                $this->vote($t, $id, $u, ['options' => [$this->options($t, $id)['Alpha']]]);
                throw new \RuntimeException('a later step failed');
            });
            $this->fail('expected the failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('a later step failed', $e->getMessage());
        }
        $this->assertSame([0, [], [0, 0]], [$this->responses($t, $id), $this->outbox($t), $this->xp($t, $u)], 'no response, no event, no reward');
        $this->vote($t, $id, $u, ['options' => [$this->options($t, $id)['Alpha']]]);
        $this->assertSame([1, 1], [$this->responses($t, $id), count($this->outbox($t))]);
    }

    public function testIfThePollCompletedEventCannotBeStoredTheResponseIsNotStoredEither(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t, 8);
        $id = $this->poll($t);
        // The outbox refuses this learner's rows (a database trigger): the vote must fail as a whole.
        $kind = self::$connection->kind;
        self::$raw->exec($kind === 'mssql'
            ? "CREATE TRIGGER gmf_test_fail_outbox ON learning_gamification_event_outbox AFTER INSERT AS BEGIN IF EXISTS (SELECT 1 FROM inserted WHERE user_id = $u) THROW 50001, 'outbox unavailable', 1; END"
            : "CREATE TRIGGER gmf_test_fail_outbox BEFORE INSERT ON learning_gamification_event_outbox FOR EACH ROW BEGIN IF NEW.user_id = $u THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'outbox unavailable'; END IF; END");
        try {
            $this->vote($t, $id, $u, ['options' => [$this->options($t, $id)['Alpha']]]);
            $this->fail('the vote must fail when its event cannot be stored');
        } catch (\Plugin\Gamification\Infrastructure\DbException $e) {
            if ($kind !== 'mssql') { // Tangerine365's SQL Server driver does not pass the server message through
                $this->assertStringContainsString('outbox unavailable', $e->getMessage() . ' ' . ($e->getPrevious() ? $e->getPrevious()->getMessage() : ''));
            }
        } finally {
            self::$raw->exec('DROP TRIGGER gmf_test_fail_outbox');
        }
        $this->assertSame([0, 0, []], [$this->responses($t, $id), $this->rows('poll_response_options', 'poll_id = :p', ['p' => $id]), $this->outbox($t)], 'no response without its event');
        $this->assertSame('recorded', $this->vote($t, $id, $u, ['options' => [$this->options($t, $id)['Alpha']]])['status'], 'and the learner can vote once the outbox is back');
    }

    public function testAvailabilityFollowsTheWindowAndTheLmsTimezone(): void
    {
        $t = self::freshTenant();
        $rome = new \DateTimeZone('Europe/Rome');
        $id = (new PollCatalogService(self::db($t), self::clock('2026-03-01 00:00:00'), $rome))->create(self::input(['start_date' => '2026-03-29', 'end_date' => '2026-03-30']), self::ADMIN);
        $alpha = $this->options($t, $id)['Alpha'];
        // Rome: CET until 29 March 02:00, then CEST. Window 29 March 00:00 - 30 March 23:59:59 Rome.
        $cases = [
            1 => ['2026-03-28 22:59:59', 409, 'one second before the start'],
            2 => ['2026-03-28 23:00:00', 200, 'exactly the start'],
            3 => ['2026-03-29 01:30:00', 200, 'across the DST jump'],
            4 => ['2026-03-30 21:59:59', 200, 'exactly the end'],
            5 => ['2026-03-30 22:00:00', 409, 'one second after the end'],
        ];
        foreach ($cases as $i => [$utc, $expect, $name]) {
            $view = new PollResponseService(self::db($t), new TerminologyService('XP', 'XP'), self::clock($utc), $rome, $this->inline());
            if ($expect === 200) {
                $this->assertSame('recorded', $view->respond($id, self::learner($t, $i), ['options' => [$alpha]])['status'], $name);
            } else {
                $this->refused(fn() => $view->respond($id, self::learner($t, $i), ['options' => [$alpha]]), CatalogException::CONFLICT);
            }
        }
        $this->assertSame('2026-03-29 00:00:00', substr((string)self::db($t)->scalar('SELECT submitted_at AS n FROM {poll_responses} WHERE {tenant} AND user_id = :u', ['u' => self::learner($t, 2)]), 0, 19), 'stored in LMS-local time');
        $this->assertSame(3, $this->responses($t, $id));
    }

    public function testClosedPollsRefuseResponsesAndLearnersCannotVoteForOtherTenants(): void
    {
        $t = self::freshTenant();
        $id = $this->poll($t);
        $scheduled = $this->poll($t, ['start_date' => '2026-03-20']);
        $this->catalog($t)->close($id, self::ADMIN);
        $this->refused(fn() => $this->vote($t, $id, self::learner($t), ['options' => [$this->options($t, $id)['Alpha']]]), CatalogException::CONFLICT);
        $this->refused(fn() => $this->vote($t, $scheduled, self::learner($t), ['options' => [$this->options($t, $scheduled)['Alpha']]]), CatalogException::CONFLICT);
        $this->refused(fn() => $this->catalog($t)->close($id, self::ADMIN), CatalogException::CONFLICT);
        $this->refused(fn() => $this->vote($t, 999999, self::learner($t), ['options' => [1]]), CatalogException::NOT_FOUND);
        $open = $this->poll($t);
        $this->refused(fn() => $this->vote($t, $open, self::learner(self::freshTenant()), ['options' => [$this->options($t, $open)['Alpha']]]), CatalogException::CONFLICT);
        $this->assertSame(0, $this->rows('poll_responses', 'tenant_id = :t', ['t' => $t]));
    }

    // ------------------------------------------------------------------ results

    public function testResultsUseRespondentsAsTheDenominator(): void
    {
        $t = self::freshTenant();
        $single = $this->poll($t);
        $multi = $this->poll($t, ['type' => 'multiple_choice', 'options' => json_encode(['A', 'B', 'C'])]);
        $rating = $this->poll($t, ['type' => 'rating_scale', 'options' => '[]']);
        $s = $this->options($t, $single);
        $m = $this->options($t, $multi);
        foreach ([[$s['Alpha']], [$s['Alpha']], [$s['Beta']]] as $i => $pick) {
            $this->vote($t, $single, self::learner($t, $i + 1), ['options' => $pick]);
        }
        foreach ([[$m['A'], $m['B']], [$m['A']], [$m['A'], $m['C']], [$m['B']]] as $i => $pick) {
            $this->vote($t, $multi, self::learner($t, $i + 1), ['options' => $pick]);
        }
        foreach ([5, 4, 4] as $i => $score) {
            $this->vote($t, $rating, self::learner($t, $i + 1), ['rating' => $score]);
        }
        $rows = array_column((new PollPresenter($this->catalog($t), self::db($t)))->rows(), null, 'id');
        $this->assertSame([[2, 67], [1, 33], [0, 0]], array_map(static fn($r) => [$r['votes'], $r['pct']], $rows[$single]['results']));
        $this->assertSame([[3, 75], [2, 50], [1, 25]], array_map(static fn($r) => [$r['votes'], $r['pct']], $rows[$multi]['results']), 'share of the 4 respondents; totals 150%');
        $this->assertSame(4, $rows[$multi]['votes']);
        $this->assertSame([[1, 33], [2, 67], [0, 0], [0, 0], [0, 0]], array_map(static fn($r) => [$r['votes'], $r['pct']], $rows[$rating]['results']), 'scores 5..1');
        $this->assertSame(4.3, $rows[$rating]['average']);
    }

    public function testLearnersSeeResultsOnlyWhenThePollSharesThemAndAfterVotingOrClosing(): void
    {
        $t = self::freshTenant();
        [$voter, $other] = [self::learner($t), self::learner($t, 2)];
        $shown = $this->poll($t, ['show_results' => '1', 'anonymous' => '1']);
        $hidden = $this->poll($t, ['show_results' => '0']);
        $this->assertNull($this->card($t, $voter, $shown)['results'], 'not before voting');
        $this->vote($t, $shown, $voter, ['options' => [$this->options($t, $shown)['Beta']]]);
        $this->vote($t, $hidden, $voter, ['options' => [$this->options($t, $hidden)['Beta']]]);
        $mine = $this->card($t, $voter, $shown);
        $this->assertSame([1, 100], [$mine['results']['participants'], $mine['results']['rows'][1]['pct']]);
        $this->assertNull($this->card($t, $voter, $hidden)['results'], 'never when the poll keeps them private');
        $this->assertNull($this->card($t, $other, $shown)['results'], 'not for a learner who has not voted');
        $this->catalog($t)->close($shown, self::ADMIN);
        $this->catalog($t)->close($hidden, self::ADMIN);
        $this->assertNotNull($this->card($t, $other, $shown)['results'], 'once closed, to everyone');
        $this->assertNull($this->card($t, $other, $hidden)['results']);
        $this->assertSame('closed', $this->card($t, $other, $shown)['state']);
        $encoded = json_encode($this->learnerView($t)->board($other));
        $this->assertStringNotContainsString('"user_id"', $encoded, 'no learner identity in learner view models');
        $this->assertStringNotContainsString((string)$voter, $encoded);
    }

    // ------------------------------------------------------------------ rewards and integration

    public function testRewardsXpOnlyBadgeOnlyXpAndBadgeAndNone(): void
    {
        $t = self::freshTenant();
        $badge = $this->badge($t);
        $cases = [
            'participation XP only' => [['xp' => '25'], null, [1, 25], 0],
            'rule: XP only' => [['xp' => '0'], [['type' => 'xp', 'amount' => '40']], [1, 40], 0],
            'rule: badge only' => [['xp' => '0'], [['type' => 'badge', 'badge' => (string)$badge]], [0, 0], 1],
            'rule: XP + badge, plus participation XP' => [['xp' => '10'], [['type' => 'xp', 'amount' => '40'], ['type' => 'badge', 'badge' => (string)$badge]], [2, 50], 1],
            'nothing: the response is still valid' => [['xp' => '0'], null, [0, 0], 0],
        ];
        $i = 1;
        foreach ($cases as $name => [$poll, $rewards, $xp, $badges]) {
            $u = self::learner($t, $i++);
            $id = $this->poll($t, $poll);
            $ruleId = $rewards ? $this->rule($t, $rewards, ['conditions' => [['field' => 'poll_id', 'operator' => 'equals', 'value' => (string)$id]]]) : null;
            $this->assertSame('recorded', $this->vote($t, $id, $u, ['options' => [$this->options($t, $id)['Alpha']]])['status'], $name);
            $this->assertSame([$xp, $badges], [$this->xp($t, $u), $this->badges($t, $u)], $name);
            // A redelivery pays nothing more.
            (new PollRewardService(self::db($t)))->onEvent(NormalizedEvent::create(EventRegistry::POLL_COMPLETED, $u, self::utc(self::NOW), ['poll_id' => $id, 'poll_type' => 'single_choice'], 'response:' . (int)self::db($t)->scalar('SELECT id AS n FROM {poll_responses} WHERE {tenant} AND poll_id = :p', ['p' => $id])));
            $this->assertSame([$xp, $badges], [$this->xp($t, $u), $this->badges($t, $u)], "$name: once");
            if ($ruleId) {
                (new RuleCatalogService(self::db($t)))->setActive($ruleId, false, self::ADMIN);
            }
        }
    }

    public function testForgedPollEventsPayNothing(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->poll($t, ['xp' => '99']);
        $service = new PollRewardService(self::db($t));
        $service->onEvent(NormalizedEvent::create(EventRegistry::POLL_COMPLETED, $u, self::utc(self::NOW), ['poll_id' => $id, 'poll_type' => 'single_choice'], 'response:424242'));
        $this->vote($t, $id, self::learner($t, 2), ['options' => [$this->options($t, $id)['Alpha']]]);
        $theirs = (int)self::db($t)->scalar('SELECT id AS n FROM {poll_responses} WHERE {tenant} AND poll_id = :p', ['p' => $id]);
        $service->onEvent(NormalizedEvent::create(EventRegistry::POLL_COMPLETED, $u, self::utc(self::NOW), ['poll_id' => $id, 'poll_type' => 'single_choice'], 'response:' . $theirs));
        $this->assertSame([0, 0], $this->xp($t, $u), 'no stored response, or another learner\'s response, pays nothing');
        $other = self::freshTenant();
        (new PollRewardService(self::db($other)))->onEvent(NormalizedEvent::create(EventRegistry::POLL_COMPLETED, self::learner($other), self::utc(self::NOW), ['poll_id' => $id, 'poll_type' => 'single_choice'], 'response:' . $theirs));
        $this->assertSame([0, 0], $this->xp($other, self::learner($other)), 'nor in another tenant');
    }

    public function testAFailedRewardRetriesAndIsPaidOnceWhileTheResponseStands(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->poll($t, ['xp' => '35']);
        $this->rule($t, [['type' => 'xp', 'amount' => '5']]);
        $fail = 2;
        $flaky = self::subscribers('UTC', static function (Db $s) use (&$fail): EventSubscriber {
            return new class ($s, $fail) implements EventSubscriber {
                private PollRewardService $inner;
                private int $fail;

                public function __construct(Db $db, int &$fail)
                {
                    $this->inner = new PollRewardService($db);
                    $this->fail = &$fail;
                }

                public function onEvent(NormalizedEvent $event): array
                {
                    if ($event->name() === EventRegistry::POLL_COMPLETED && $this->fail-- > 0) {
                        throw new \RuntimeException('reward store unavailable');
                    }
                    return $this->inner->onEvent($event);
                }
            };
        });
        $log = [];
        $this->assertSame('recorded', $this->vote($t, $id, $u, ['options' => [$this->options($t, $id)['Alpha']]], self::NOW, $this->inline($flaky, $log))['status']);
        $this->assertSame([1, 'pending'], [$this->responses($t, $id), $this->outbox($t)[0]['status']], 'the response stands; the event waits for a retry');
        $this->assertSame([1, 5], $this->xp($t, $u), 'the rule ran; the participation XP did not');
        $this->assertStringContainsString('reward store unavailable', implode("\n", $log));
        $later = static fn(int $minutes): callable => static fn(): \DateTimeImmutable => new \DateTimeImmutable('+' . $minutes . ' minutes', new \DateTimeZone('UTC'));
        $this->processor($flaky, $later(2))->run(10, 30.0, 10);
        $this->processor($flaky, $later(10))->run(10, 30.0, 10);
        $this->processor(null, $later(120))->run(10, 30.0, 10);
        $this->assertSame([[2, 40], 'processed', 1], [$this->xp($t, $u), $this->outbox($t)[0]['status'], $this->rows('event_log', 'tenant_id = :t AND event_name = :e AND result = :r', ['t' => $t, 'e' => EventRegistry::POLL_COMPLETED, 'r' => 'rewarded'])], 'paid once; the rule not paid again');
    }

    public function testFrequencyUsesTheResponseTimeNotTheProcessingTime(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $this->rule($t, [['type' => 'xp', 'amount' => '7']], ['frequency' => 'once_per_day']);
        $late = $this->poll($t);
        $early = $this->poll($t);
        $same = $this->poll($t);
        $queue = static function (Db $db, array $ids): void {
        }; // the worker processes them later
        $this->vote($t, $late, $u, ['options' => [$this->options($t, $late)['Alpha']]], '2026-03-10 23:59:59', $queue);
        $this->vote($t, $early, $u, ['options' => [$this->options($t, $early)['Alpha']]], '2026-03-11 00:05:00', $queue);
        $this->vote($t, $same, $u, ['options' => [$this->options($t, $same)['Alpha']]], '2026-03-11 09:00:00', $queue);
        $this->assertSame([0, 0], $this->xp($t, $u));
        $this->processor()->run(10, 30.0, 10); // processed on 3 October (now): long after midnight
        $this->assertSame(['processed', 'processed', 'processed'], array_column($this->outbox($t), 'status'));
        $this->assertSame([2 + 3, 2 * 7 + 3 * 20], $this->xp($t, $u), 'the rule pays once on 10 March and once on 11 March; participation XP 3 x 20');
    }

    public function testPollChallengesProgressFromPollCompleted(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $challenge = (new ChallengeCatalogService(self::db($t), self::clock(), new \DateTimeZone('UTC')))->create([
            'type' => 'milestone', 'title' => 'Poll fan', 'icon' => 'flag', 'description' => 'Answer two polls.', 'trigger' => EventRegistry::POLL_COMPLETED,
            'conditions' => '[]', 'target' => '2', 'xp' => '100', 'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '0',
            'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        ], self::ADMIN);
        [$a, $b] = [$this->poll($t, ['xp' => '0']), $this->poll($t, ['xp' => '0'])];
        $this->vote($t, $a, $u, ['options' => [$this->options($t, $a)['Alpha']]]);
        $this->vote($t, $a, $u, ['options' => [$this->options($t, $a)['Beta']]]);
        $this->assertSame(1, (int)self::db($t)->scalar('SELECT progress AS n FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c', ['c' => $challenge]), 'one poll, one unit');
        $this->vote($t, $b, $u, ['options' => [$this->options($t, $b)['Alpha']]]);
        $this->assertNotNull(self::db($t)->scalar('SELECT completed_at AS n FROM {challenge_participants} WHERE {tenant} AND challenge_id = :c', ['c' => $challenge]));
        $this->assertSame([1, 100], $this->xp($t, $u), 'the challenge reward, once');
    }

    // ------------------------------------------------------------------ tenants, overview

    public function testTenantsAndEnterpriseNeverSeeEachOthersPolls(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $poll = $this->poll($a);
        $ent = $this->poll(null, ['question' => 'Enterprise poll ' . self::$seq++ . '?']);
        $this->assertSame(1, $this->rows('polls', 'tenant_id IS NULL AND id = :id', ['id' => $ent]), 'Enterprise stores tenant_id NULL, never 0');
        $this->vote($a, $poll, self::learner($a), ['options' => [$this->options($a, $poll)['Alpha']]]);
        $this->vote(null, $ent, 77, ['options' => [$this->options(null, $ent)['Alpha']]]);
        $this->assertSame(1, $this->rows('poll_responses', 'tenant_id IS NULL AND poll_id = :p', ['p' => $ent]));
        foreach ([[$b, $poll], [$b, $ent], [null, $poll], [$a, $ent]] as [$scope, $id]) {
            $this->assertNull($this->catalog($scope)->find($id));
            $this->refused(fn() => $this->catalog($scope)->close($id, self::ADMIN), CatalogException::NOT_FOUND);
            $this->refused(fn() => $this->catalog($scope)->update($id, self::input(), self::ADMIN), CatalogException::NOT_FOUND);
            $this->refused(fn() => $this->catalog($scope)->delete($id, self::ADMIN), CatalogException::NOT_FOUND);
            $this->refused(fn() => $this->vote($scope, $id, $scope === null ? 78 : self::learner($scope), ['options' => [1]]), CatalogException::NOT_FOUND);
            $this->assertNotContains($id, array_column($this->learnerView($scope)->board($scope === null ? 78 : self::learner($scope))['polls'], 'id'), 'no foreign poll on the board');
        }
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], array_keys($this->options($a, $poll)));
        $this->assertSame([], $this->options($b, $poll), 'options are tenant-scoped too');
        $repo = new \Plugin\Gamification\Repositories\PollRepository(self::db($b));
        $this->assertSame([[], [], 0, null], [$repo->optionCounts($poll), $repo->responsesOf(self::learner($a)), $repo->responseCount($poll), $repo->response((int)self::db($a)->scalar('SELECT id AS n FROM {poll_responses} WHERE {tenant}'))]);
    }

    public function testOverviewParticipationCountsResponsesPerPeriod(): void
    {
        $t = self::freshTenant();
        $id = $this->poll($t);
        foreach ([1, 2, 3] as $i) {
            $this->vote($t, $id, self::learner($t, $i), ['options' => [$this->options($t, $id)['Alpha']]]);
        }
        $kpis = (new OverviewMetrics(self::db($t), self::utc('2026-03-20 12:00:00')))->kpis();
        $this->assertSame([0, 3], [$kpis['poll_participation']['values']['7d'], $kpis['poll_participation']['values']['30d']], 'the responses were 10 days earlier');
        $this->assertSame(0, (new OverviewMetrics(self::db(self::freshTenant()), self::utc('2026-03-20 12:00:00')))->kpis()['poll_participation']['values']['30d']);
    }

    // ------------------------------------------------------------------ concurrency

    public function testConcurrentSubmissionsOfOneLearnerStoreOneResponse(): void
    {
        $t = self::freshTenant();
        $u = self::learner($t);
        $id = $this->poll($t, ['xp' => '15']);
        $o = $this->options($t, $id);
        $ops = array_map(static fn($opt) => ['type' => 'poll_vote', 'poll' => $id, 'user' => $u, 'answer' => ['options' => [$opt]], 'now' => self::NOW], [$o['Alpha'], $o['Beta'], $o['Gamma'], $o['Alpha']]);
        $results = $this->runConcurrently($t, $ops);
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
        }
        $this->assertSame(['already', 'already', 'already', 'recorded'], (static function (array $s) { sort($s); return $s; })(array_column($results, 'status')), 'one recorded, the others answered with it - no error');
        $this->assertSame([1, 1, [1, 15]], [$this->responses($t, $id), count($this->outbox($t)), $this->xp($t, $u)]);
        $stored = (int)self::db($t)->scalar('SELECT option_id AS n FROM {poll_response_options} WHERE {tenant} AND poll_id = :p', ['p' => $id]);
        $winner = array_values(array_filter($results, static fn($r) => $r['status'] === 'recorded'))[0];
        $this->assertSame($winner['my_vote'], [$stored], 'the stored option is the winning request\'s');
    }

    public function testClosingWhileLearnersSubmitIsDeterministic(): void
    {
        $t = self::freshTenant();
        $id = $this->poll($t);
        $alpha = $this->options($t, $id)['Alpha'];
        $ops = [['type' => 'poll_close', 'poll' => $id, 'now' => self::NOW]];
        foreach ([1, 2, 3, 4, 5] as $i) {
            $ops[] = ['type' => 'poll_vote', 'poll' => $id, 'user' => self::learner($t, $i), 'answer' => ['options' => [$alpha]], 'now' => self::NOW];
        }
        $results = $this->runConcurrently($t, $ops);
        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $recorded = 0;
        foreach (array_slice($results, 1) as $r) {
            $this->assertTrue($r['ok'] ? $r['status'] === 'recorded' : $r['code'] === 409, json_encode($r));
            $recorded += $r['ok'] ? 1 : 0;
        }
        $this->assertSame($recorded, $this->responses($t, $id), 'every accepted vote is stored, every refused one is not');
        $this->assertSame($recorded, count($this->outbox($t)));
        $this->refused(fn() => $this->vote($t, $id, self::learner($t, 6), ['options' => [$alpha]]), CatalogException::CONFLICT);
    }
}
