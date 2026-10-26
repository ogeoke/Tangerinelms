<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Rules\RuleExecutionResult;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\RuleEngine;

/**
 * Rules (M6) end to end on a real server: CRUD validation against the event
 * registry, NormalizedEvent -> RuleEngine -> RewardEngine, conditions,
 * every frequency on frozen times, limits, idempotency, tenant isolation,
 * historical safety, failure isolation and concurrency.
 */
abstract class RuleEngineIntegrationTestCase extends CatalogIntegrationTestCase
{
    private function catalog(?int $tenant): RuleCatalogService
    {
        return new RuleCatalogService(self::db($tenant));
    }

    private function engine(?int $tenant, ?callable $checkpoint = null, ?RewardEngine $rewards = null): RuleEngine
    {
        return new RuleEngine(self::db($tenant), $rewards, new \DateTimeZone('UTC'), $checkpoint);
    }

    private function rule(?int $tenant, array $o = []): int
    {
        return $this->catalog($tenant)->create($this->input($o), self::ADMIN);
    }

    private function input(array $o = []): array
    {
        return $o + ['name' => 'Course bonus', 'event' => 'course.completed', 'conditions' => '[]', 'rewards' => json_encode([['type' => 'xp', 'amount' => '100']]), 'frequency' => 'once_per_course', 'max_per_learner' => '', 'cooldown_hours' => '0'];
    }

    private static function at(string $when): \DateTimeImmutable
    {
        return new \DateTimeImmutable($when, new \DateTimeZone('UTC'));
    }

    private static function completed(int $user, int $course = 55, string $when = '2026-09-29 10:00:00', string $occurrence = ''): NormalizedEvent
    {
        return NormalizedEvent::create('course.completed', $user, self::at($when), ['course_id' => $course], $occurrence);
    }

    private function balance(?int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT COALESCE(MAX(xp_total), 0) AS n FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function ledgerRows(?int $tenant, int $user): int
    {
        return (int)self::db($tenant)->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $user]);
    }

    private function statuses(RuleExecutionResult $r): array
    {
        return array_column($r->rules, 'status', 'rule_id');
    }

    // ------------------------------------------------------------------ CRUD

    public function testRulesAreValidatedAgainstTheRegistry(): void
    {
        $tenant = self::freshTenant();
        $c = $this->catalog($tenant);
        $bad = [
            'event' => ['event' => 'quiz.perfect'],
            'event ' => ['event' => 'manual.adjustment'],
            'conditions' => ['conditions' => json_encode([['field' => 'department', 'operator' => 'equals', 'value' => 'Sales']])],
            'conditions ' => ['conditions' => json_encode([['field' => 'course_id', 'operator' => 'gte', 'value' => '5']])],
            'conditions  ' => ['conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '10abc']])],
            'conditions   ' => ['conditions' => '{"not":"a list"}'],
            'frequency' => ['frequency' => 'weekly'],
            'frequency ' => ['event' => 'user.login', 'frequency' => 'once_per_course'],
            'rewards' => ['rewards' => json_encode([['type' => 'xp', 'amount' => '0']])],
            'rewards ' => ['rewards' => json_encode([['type' => 'xp', 'amount' => '-5']])],
            'rewards  ' => ['rewards' => json_encode([['type' => 'xp', 'amount' => (string)(RewardRequest::MAX_AMOUNT + 1)]])],
            'rewards   ' => ['rewards' => json_encode([['type' => 'badge', 'badge' => '1']])],
            'rewards    ' => ['rewards' => json_encode([['type' => 'xp', 'amount' => '5'], ['type' => 'xp', 'amount' => '5']])],
            'rewards     ' => ['rewards' => json_encode([['type' => 'xp', 'amount' => '5'], ['type' => 'badge', 'badge' => '999999']])],
            'rewards      ' => ['rewards' => json_encode([['type' => 'coupon', 'amount' => '5']])],
            'rewards       ' => ['rewards' => '[]'],
            'max_per_learner' => ['max_per_learner' => '0'],
            'cooldown_hours' => ['frequency' => 'repeatable', 'cooldown_hours' => '-1'],
            'name' => ['name' => ''],
        ];
        foreach ($bad as $field => $override) {
            $this->assertArrayHasKey(trim($field), $this->refused(fn() => $c->create($this->input($override), self::ADMIN))->fields(), json_encode($override));
        }
        $this->assertSame([], $c->catalog(), 'nothing written');
        $id = $c->create($this->input(['conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '55']])]), self::ADMIN);
        $rule = $c->find($id);
        $this->assertSame(['course.completed', 100, 'once_per_course', true, 55], [$rule->event, $rule->xp, $rule->frequency, $rule->active, $rule->conditions[0]->value]);
        // "once" ignores a max; only repeatable keeps a cooldown.
        $once = $c->find($c->create($this->input(['frequency' => 'once', 'max_per_learner' => '5', 'cooldown_hours' => '12']), self::ADMIN));
        $this->assertSame([null, 0], [$once->maxPerLearner, $once->cooldownHours]);
    }

    public function testCrudIsTenantScopedIncludingEnterpriseNull(): void
    {
        $mine = self::freshTenant();
        $theirs = self::freshTenant();
        $foreign = $this->rule($theirs);
        $enterprise = $this->rule(null, ['name' => 'Enterprise rule ' . bin2hex(random_bytes(3))]);
        $c = $this->catalog($mine);
        foreach ([$foreign, $enterprise] as $id) {
            $this->refused(fn() => $c->update($id, $this->input(['name' => 'Hacked']), self::ADMIN), CatalogException::NOT_FOUND);
            $this->refused(fn() => $c->setActive($id, false, self::ADMIN), CatalogException::NOT_FOUND);
            $this->refused(fn() => $c->delete($id, self::ADMIN), CatalogException::NOT_FOUND);
            $this->assertNull($c->find($id));
        }
        $this->assertNull($this->catalog(null)->find($foreign), 'Enterprise does not see tenant rules');
        $this->assertNotNull($this->catalog(null)->find($enterprise));
        $this->assertSame(1, $this->rows('rules', 'id = :id AND tenant_id IS NULL', ['id' => $enterprise]), 'Enterprise rule stored with tenant_id NULL, never 0');
        $this->assertSame('Course bonus', $this->catalog($theirs)->find($foreign)->name);
    }

    public function testBadgeEditorListsRealRulesAndLinkedRulesCannotBeDeleted(): void
    {
        $tenant = self::freshTenant();
        $badges = new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant, static fn() => true));
        $this->assertSame(['manual'], array_column($badges->criteriaOptions(), 'value'));
        $rule = $this->rule($tenant, ['name' => 'Finisher rule']);
        $this->assertSame(['manual', 'rule:' . $rule], array_column($badges->criteriaOptions(), 'value'), 'the badge editor reads the real rules');
        $badge = $badges->create(['name' => 'Finisher', 'description' => 'x', 'icon' => 'flag', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'rule:' . $rule, 'xp_reward' => '0', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
        $this->assertStringContainsString('badge', $this->refused(fn() => $this->catalog($tenant)->delete($rule, self::ADMIN), CatalogException::CONFLICT)->getMessage());
        // A badge a rule awards cannot be deleted either.
        $awarded = $badges->create(['name' => 'Prize', 'description' => 'x', 'icon' => 'gift', 'category' => 'Special', 'rarity' => 'Epic', 'criteria' => 'manual', 'xp_reward' => '0', 'max_obtainable' => '1', 'active' => '1'], null, self::ADMIN);
        $this->rule($tenant, ['name' => 'Gives prize', 'rewards' => json_encode([['type' => 'xp', 'amount' => '5'], ['type' => 'badge', 'badge' => (string)$awarded]])]);
        $this->assertStringContainsString('rule', $this->refused(fn() => $badges->delete($awarded, self::ADMIN), CatalogException::CONFLICT)->getMessage());
        $unused = $this->rule($tenant, ['name' => 'Unused']);
        $this->catalog($tenant)->delete($unused, self::ADMIN);
        $this->assertNull($this->catalog($tenant)->find($unused));
        $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a', ['t' => $tenant, 'a' => 'rule.deleted']));
        $this->assertNotNull($badges->find($badge));
    }

    // ------------------------------------------------------------------ engine

    public function testMatchingRuleRewardsThroughRewardEngineAndIsLogged(): void
    {
        $tenant = self::freshTenant();
        $rule = $this->rule($tenant, ['name' => 'Course bonus']);
        $user = self::learner($tenant);
        $r = $this->engine($tenant)->handle(self::completed($user), 'lms.course_user.updated');
        $this->assertSame([RuleExecutionResult::REWARDED, 1, 1, 100], [$r->status, $r->rulesEvaluated, $r->rulesMatched, $r->xpApplied]);
        $entry = self::db($tenant)->selectOne('SELECT source_type, source_ref, rule_id, event_name, course_id, description, entry_type FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $r->rules[0]['ledger_id']]);
        $this->assertSame(['rule', 'course:55', $rule, 'course.completed', 55, 'Rule: Course bonus', 'award'], [$entry['source_type'], $entry['source_ref'], (int)$entry['rule_id'], $entry['event_name'], (int)$entry['course_id'], $entry['description'], $entry['entry_type']]);
        $this->assertSame(100, $this->balance($tenant, $user));
        $log = self::db($tenant)->selectOne('SELECT event_name, raw_event, user_id, source_ref, course_id, rules_matched, result, occurred_at FROM {event_log} WHERE {tenant} AND id = :id', ['id' => $r->logId]);
        $this->assertSame(['course.completed', 'lms.course_user.updated', $user, 'course:55', 55, 1, 'rewarded', '2026-09-29 10:00:00'], [$log['event_name'], $log['raw_event'], (int)$log['user_id'], $log['source_ref'], (int)$log['course_id'], (int)$log['rules_matched'], $log['result'], substr((string)$log['occurred_at'], 0, 19)]);
        $stored = $this->catalog($tenant)->find($rule);
        $this->assertSame([1, '2026-09-29 10:00:00'], [$stored->timesTriggered, $stored->lastTriggeredAt]);
        // The rule's execution record (authority for frequency / limits) and RewardEngine's XP receipt.
        $receipts = self::db($tenant)->select('SELECT rule_id, source_type, occurred_at FROM {processed_events} WHERE {tenant} AND user_id = :u ORDER BY source_type', ['u' => $user]);
        $this->assertSame([[$rule, 'rule', '2026-09-29 10:00:00'], [$rule, 'rule_run', '2026-09-29 10:00:00']], array_map(fn($x) => [(int)$x['rule_id'], $x['source_type'], substr((string)$x['occurred_at'], 0, 19)], $receipts));
    }

    public function testConditionsInactiveRulesAndNoRules(): void
    {
        $tenant = self::freshTenant();
        $user = self::learner($tenant);
        $this->assertSame('no_rules', $this->engine($tenant)->handle(self::completed($user))->status);
        $only56 = $this->rule($tenant, ['conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '56']])]);
        $off = $this->rule($tenant, ['name' => 'Off']);
        $this->catalog($tenant)->setActive($off, false, self::ADMIN);
        $r = $this->engine($tenant)->handle(self::completed($user));
        $this->assertSame([1, 0, 'no_match'], [$r->rulesEvaluated, $r->rulesMatched, $r->status], 'the disabled rule is not evaluated');
        $this->assertSame([$only56 => 'no_match'], $this->statuses($r));
        $this->assertSame(0, $this->ledgerRows($tenant, $user));
        $this->assertSame(RuleExecutionResult::REWARDED, $this->engine($tenant)->handle(self::completed($user, 56))->status);
        $quiz = $this->rule($tenant, ['name' => 'Quiz 80+', 'event' => 'test.passed', 'frequency' => 'repeatable', 'conditions' => json_encode([['field' => 'score', 'operator' => 'gte', 'value' => '80']])]);
        $low = NormalizedEvent::create('test.passed', $user, self::at('2026-09-29 11:00'), ['test_id' => 4, 'score' => 79.99], 'attempt:1');
        $high = NormalizedEvent::create('test.passed', $user, self::at('2026-09-29 12:00'), ['test_id' => 4, 'score' => '80'], 'attempt:2');
        $this->assertSame([$quiz => 'no_match'], $this->statuses($this->engine($tenant)->handle($low)));
        $this->assertSame([$quiz => 'rewarded'], $this->statuses($this->engine($tenant)->handle($high)));
    }

    public function testSameEventTwoRulesRewardsTwiceAndRedeliveryIsDuplicate(): void
    {
        $tenant = self::freshTenant();
        $a = $this->rule($tenant, ['name' => 'A']);
        $b = $this->rule($tenant, ['name' => 'B', 'rewards' => json_encode([['type' => 'xp', 'amount' => '30']]), 'frequency' => 'once']);
        $user = self::learner($tenant);
        $first = $this->engine($tenant)->handle(self::completed($user));
        $this->assertSame([$a => 'rewarded', $b => 'rewarded'], $this->statuses($first));
        $again = $this->engine($tenant)->handle(self::completed($user, 55, '2026-09-30 08:00:00'));
        $this->assertSame([$a => 'duplicate', $b => 'duplicate'], $this->statuses($again), 'the same occurrence delivered again');
        $this->assertSame([2, 130], [$this->ledgerRows($tenant, $user), $this->balance($tenant, $user)]);
        $other = $this->engine($tenant)->handle(self::completed($user, 57));
        $this->assertSame([$a => 'rewarded', $b => 'duplicate'], $this->statuses($other), 'per course vs once per learner');
    }

    public function testFrequencyBoundariesOnFrozenTimes(): void
    {
        $tenant = self::freshTenant();
        $user = self::learner($tenant);
        $e = $this->engine($tenant);
        $daily = $this->rule($tenant, ['name' => 'Daily login', 'event' => 'user.login', 'frequency' => 'once_per_day', 'rewards' => json_encode([['type' => 'xp', 'amount' => '5']])]);
        $login = fn(string $at, string $session) => NormalizedEvent::create('user.login', $user, self::at($at), [], $session);
        $seq = [];
        foreach ([['2026-09-29 00:00:00', 's1'], ['2026-09-29 23:59:59', 's2'], ['2026-09-30 00:00:00', 's3'], ['2026-10-01 12:00:00', 's4']] as [$at, $s]) {
            $seq[] = $this->statuses($e->handle($login($at, $s)))[$daily];
        }
        $this->assertSame(['rewarded', 'duplicate', 'rewarded', 'rewarded'], $seq, 'calendar days, not rolling 24 h');

        $per = $this->rule($tenant, ['name' => 'Per test', 'event' => 'test.completed', 'frequency' => 'once_per_source', 'rewards' => json_encode([['type' => 'xp', 'amount' => '7']])]);
        $test = fn(int $id, string $attempt) => NormalizedEvent::create('test.completed', $user, self::at('2026-09-29 10:00'), ['test_id' => $id, 'score' => 50], $attempt);
        $this->assertSame(['rewarded', 'duplicate', 'rewarded'], [$this->statuses($e->handle($test(1, 'a:1')))[$per], $this->statuses($e->handle($test(1, 'a:2')))[$per], $this->statuses($e->handle($test(2, 'a:3')))[$per]]);

        $rep = $this->rule($tenant, ['name' => 'Every pass', 'event' => 'test.passed', 'frequency' => 'repeatable', 'max_per_learner' => '2', 'rewards' => json_encode([['type' => 'xp', 'amount' => '3']])]);
        $pass = fn(string $attempt, string $at = '2026-09-29 10:00') => NormalizedEvent::create('test.passed', $user, self::at($at), ['test_id' => 9, 'score' => 90], $attempt);
        $this->assertSame(['rewarded', 'duplicate', 'rewarded', 'skipped'], [$this->statuses($e->handle($pass('a:1')))[$rep], $this->statuses($e->handle($pass('a:1')))[$rep], $this->statuses($e->handle($pass('a:2')))[$rep], $this->statuses($e->handle($pass('a:3')))[$rep]], 'repeatable per occurrence, max 2');

        $cool = $this->rule($tenant, ['name' => 'Cooldown', 'event' => 'lo.completed', 'frequency' => 'repeatable', 'cooldown_hours' => '24', 'rewards' => json_encode([['type' => 'xp', 'amount' => '2']])]);
        $lo = fn(string $at, string $occ) => NormalizedEvent::create('lo.completed', $user, self::at($at), ['lo_id' => 3, 'course_id' => 55, 'lo_type' => 'video'], $occ);
        $this->assertSame(['rewarded', 'skipped', 'rewarded'], [
            $this->statuses($e->handle($lo('2026-09-29 10:00:00', 't:1')))[$cool],
            $this->statuses($e->handle($lo('2026-09-30 09:59:59', 't:2')))[$cool],
            $this->statuses($e->handle($lo('2026-09-30 10:00:00', 't:3')))[$cool],
        ], 'cooldown measured on event times: 23:59:59 later is too early, 24:00:00 is fine');
        $this->assertStringContainsString('cooldown', $e->handle($lo('2026-09-30 11:00:00', 't:4'))->rules[0]['reason']);

        $pc = $this->rule($tenant, ['name' => 'Per course cert', 'event' => 'certificate.earned', 'frequency' => 'once_per_course']);
        $cert = fn(?int $course, string $occ) => NormalizedEvent::create('certificate.earned', $user, self::at('2026-09-29'), ['certificate_id' => 1] + ($course ? ['course_id' => $course] : []), $occ);
        $this->assertSame('skipped', $this->statuses($e->handle($cert(null, '')))[$pc], 'no course on the event');
        $this->assertSame('rewarded', $this->statuses($e->handle($cert(55, 'course:55')))[$pc]);
    }

    public function testRuleBadgeRewardIsGrantedOnceWithTheXp(): void
    {
        $tenant = self::freshTenant();
        $badges = new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant, static fn() => true));
        $badge = $badges->create(['name' => 'Finisher', 'description' => 'x', 'icon' => 'flag', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => '10', 'max_obtainable' => '5', 'active' => '1'], null, self::ADMIN);
        $this->rule($tenant, ['rewards' => json_encode([['type' => 'xp', 'amount' => '100'], ['type' => 'badge', 'badge' => (string)$badge]])]);
        $user = self::learner($tenant);
        $first = $this->engine($tenant)->handle(self::completed($user));
        $this->assertSame('granted', $first->rules[0]['badge']);
        $again = $this->engine($tenant)->handle(self::completed($user))->rules[0];
        $this->assertSame(['duplicate', 'duplicate'], [$again['status'], $again['badge']]);
        $this->assertSame(1, $this->rows('user_badges', 'user_id = :u AND badge_id = :b', ['u' => $user, 'b' => $badge]));
        $this->assertSame(110, $this->balance($tenant, $user), 'rule XP + badge XP, once');
    }

    public function testTenantIsolation(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $this->rule($a, ['name' => 'A only']);
        $this->assertSame('no_rules', $this->engine($b)->handle(self::completed(self::learner($b)))->status, 'tenant B has no rule');
        $rejected = $this->engine($a)->handle(self::completed(self::learner($b)));
        $this->assertSame('rejected', $rejected->status, 'a learner of another tenant');
        $this->assertSame(0, $this->ledgerRows($a, self::learner($b)) + $this->ledgerRows($b, self::learner($b)));
        // Same rule shape in two tenants: independent rewards (the identity is tenant-bound).
        $this->rule($b, ['name' => 'B too']);
        $this->assertSame('rewarded', $this->engine($a)->handle(self::completed(self::learner($a)))->status);
        $this->assertSame('rewarded', $this->engine($b)->handle(self::completed(self::learner($b)))->status);
        // Enterprise (NULL) rules only for Enterprise learners.
        $enterpriseUser = 51;
        $this->rule(null, ['name' => 'Enterprise course ' . bin2hex(random_bytes(3)), 'conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '901']])]);
        $this->assertSame('rewarded', $this->engine(null)->handle(self::completed($enterpriseUser, 901))->status);
        $this->assertSame('rejected', $this->engine(null)->handle(self::completed(self::learner($a), 901))->status);
    }

    public function testEditingOrDisablingARuleNeverRewritesHistory(): void
    {
        $tenant = self::freshTenant();
        $rule = $this->rule($tenant, ['name' => 'Original name']);
        $user = self::learner($tenant);
        $ledgerId = $this->engine($tenant)->handle(self::completed($user))->rules[0]['ledger_id'];
        $before = self::db($tenant)->selectOne('SELECT amount, applied_amount, description, rule_id, balance_after FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $ledgerId]);
        $c = $this->catalog($tenant);
        $c->update($rule, $this->input(['name' => 'Renamed', 'rewards' => json_encode([['type' => 'xp', 'amount' => '999']]), 'conditions' => json_encode([['field' => 'course_id', 'operator' => 'equals', 'value' => '1']])]), self::ADMIN);
        $c->setActive($rule, false, self::ADMIN);
        $this->assertSame($before, self::db($tenant)->selectOne('SELECT amount, applied_amount, description, rule_id, balance_after FROM {xp_ledger} WHERE {tenant} AND id = :id', ['id' => $ledgerId]), 'ledger row unchanged');
        $this->assertSame('Rule: Original name', $before['description'], 'history names the rule as it was');
        $this->assertSame(100, $this->balance($tenant, $user));
        $this->assertStringContainsString('Disable it instead', $this->refused(fn() => $c->delete($rule, self::ADMIN), CatalogException::CONFLICT)->getMessage());
        $this->assertSame(1, $this->ledgerRows($tenant, $user));
        $c->setActive($rule, true, self::ADMIN);
        $this->assertSame('no_match', $this->engine($tenant)->handle(self::completed($user))->status, 'new conditions apply to future events only');
        $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a', ['t' => $tenant, 'a' => 'rule.updated']));
    }

    public function testOneRuleFailingDoesNotUndoAnother(): void
    {
        $tenant = self::freshTenant();
        $a = $this->rule($tenant, ['name' => 'Breaks']);
        $b = $this->rule($tenant, ['name' => 'Works', 'frequency' => 'once']);
        $user = self::learner($tenant);
        $engine = $this->engine($tenant, static function (string $stage, int $ruleId) use ($a): void {
            if ($stage === 'rewarded' && $ruleId === $a) {
                throw new \RuntimeException('secret database detail');
            }
        });
        $r = $engine->handle(self::completed($user));
        $this->assertSame([$a => 'failed', $b => 'rewarded'], $this->statuses($r));
        $this->assertSame('the reward could not be applied', $r->rules[0]['reason']);
        $this->assertStringNotContainsString('secret', json_encode($r->rules));
        $this->assertSame([1, 100], [$this->ledgerRows($tenant, $user), $this->balance($tenant, $user)], 'the failed rule wrote nothing');
        $this->assertSame([$a => 'rewarded', $b => 'duplicate'], $this->statuses($this->engine($tenant)->handle(self::completed($user))), 'retrying pays only what was missing');
    }

    public function testRuleEngineRefusesToRunInsideACallersTransaction(): void
    {
        $tenant = self::freshTenant();
        $this->expectException(\LogicException::class);
        self::db($tenant)->transaction(fn() => $this->engine($tenant)->handle(self::completed(self::learner($tenant))));
    }

    // ------------------------------------------------------------------ reward shapes (XP only, badge only, both)

    private function badge(?int $tenant, string $name, int $max = 5, bool $active = true, int $xp = 0): int
    {
        $badges = new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant ?? 0, static fn() => true));
        return $badges->create(['name' => $name, 'description' => 'x', 'icon' => 'award', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'manual', 'xp_reward' => (string)$xp, 'max_obtainable' => (string)$max, 'active' => $active ? '1' : '0'], null, self::ADMIN);
    }

    private function badgeRule(?int $tenant, int $badge, array $o = []): int
    {
        return $this->rule($tenant, $o + ['name' => 'Badge only ' . $badge, 'rewards' => json_encode([['type' => 'badge', 'badge' => (string)$badge]])]);
    }

    private function grants(?int $tenant, int $user, int $badge): int
    {
        return (int)self::db($tenant)->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND user_id = :u AND badge_id = :b', ['u' => $user, 'b' => $badge]);
    }

    private function executions(?int $tenant, int $rule, ?int $user = null): int
    {
        return (int)self::db($tenant)->scalar('SELECT COUNT(*) AS n FROM {processed_events} WHERE {tenant} AND rule_id = :r AND source_type = :t' . ($user ? ' AND user_id = :u' : ''), ['r' => $rule, 't' => 'rule_run'] + ($user ? ['u' => $user] : []));
    }

    public function testRulesAwardXpOnlyBadgeOnlyOrBothButNeverNothing(): void
    {
        $tenant = self::freshTenant();
        $badge = $this->badge($tenant, 'Shapes');
        $xpOnly = $this->rule($tenant, ['name' => 'XP only', 'rewards' => json_encode([['type' => 'xp', 'amount' => '40']])]);
        $badgeOnly = $this->badgeRule($tenant, $badge);
        $both = $this->rule($tenant, ['name' => 'Both', 'rewards' => json_encode([['type' => 'xp', 'amount' => '7'], ['type' => 'badge', 'badge' => (string)$badge]])]);
        $stored = $this->catalog($tenant);
        $this->assertSame([[40, null], [0, $badge], [7, $badge]], [[$stored->find($xpOnly)->xp, $stored->find($xpOnly)->badgeId], [$stored->find($badgeOnly)->xp, $stored->find($badgeOnly)->badgeId], [$stored->find($both)->xp, $stored->find($both)->badgeId]]);
        $this->assertNull($stored->find($badgeOnly)->invalid, 'a badge-only rule is valid');
        foreach (['[]', json_encode([['type' => 'xp', 'amount' => '0']])] as $nothing) {
            $this->assertArrayHasKey('rewards', $this->refused(fn() => $stored->create($this->input(['name' => 'Nothing', 'rewards' => $nothing]), self::ADMIN))->fields(), 'a rule must award something: ' . $nothing);
        }
        // A stored rule with neither reward (e.g. edited in the database) never runs.
        self::db($tenant)->execute('UPDATE {rules} SET actions_json = :a WHERE {tenant} AND id = :id', ['a' => '{"xp":0,"badge_id":null}', 'id' => $xpOnly]);
        $this->assertSame('no reward', $stored->find($xpOnly)->invalid);

        $user = self::learner($tenant);
        $r = $this->engine($tenant)->handle(self::completed($user));
        $this->assertSame([$xpOnly => 'skipped', $badgeOnly => 'rewarded', $both => 'rewarded'], $this->statuses($r));
        $byRule = array_column($r->rules, null, 'rule_id');
        $this->assertSame([0, null, 'granted'], [$byRule[$badgeOnly]['xp'], $byRule[$badgeOnly]['ledger_id'], $byRule[$badgeOnly]['badge']], 'badge only: no XP transaction');
        $this->assertSame([7, 'granted'], [$byRule[$both]['xp'], $byRule[$both]['badge']]);
        $this->assertSame(2, $this->grants($tenant, $user, $badge));
        $this->assertSame([1, 7], [$this->ledgerRows($tenant, $user), $this->balance($tenant, $user)], 'no fake 0-XP ledger row for the badge-only rule');
        $this->assertSame([1, 1, 0], [$this->executions($tenant, $badgeOnly), $this->executions($tenant, $both), $this->executions($tenant, $xpOnly)]);
        $this->assertSame(1, $stored->find($badgeOnly)->timesTriggered);
        $this->assertSame(1, $this->rows('rules', 'id = :id AND last_triggered_at IS NOT NULL', ['id' => $badgeOnly]));
        // A badge-only rule with history cannot be deleted either.
        $this->assertStringContainsString('Disable it instead', $this->refused(fn() => $stored->delete($badgeOnly, self::ADMIN), CatalogException::CONFLICT)->getMessage());
    }

    public function testBadgeOnlyDuplicatesFrequencyAndMax(): void
    {
        $tenant = self::freshTenant();
        $user = self::learner($tenant);
        // Duplicate delivery of the same occurrence.
        $b1 = $this->badge($tenant, 'Per course', 5);
        $perCourse = $this->badgeRule($tenant, $b1);
        $this->assertSame('rewarded', $this->engine($tenant)->handle(self::completed($user, 11))->status);
        $again = $this->engine($tenant)->handle(self::completed($user, 11));
        $this->assertSame(['duplicate', 'duplicate'], [$again->rules[0]['status'], $again->rules[0]['badge']]);
        $this->assertSame([1, 1], [$this->grants($tenant, $user, $b1), $this->executions($tenant, $perCourse)]);
        $this->assertSame('rewarded', $this->engine($tenant)->handle(self::completed($user, 12))->status, 'another course is another occurrence');
        $this->catalog($tenant)->setActive($perCourse, false, self::ADMIN);

        // Daily frequency.
        $b2 = $this->badge($tenant, 'Daily', 5);
        $daily = $this->badgeRule($tenant, $b2, ['event' => 'user.login', 'frequency' => 'once_per_day']);
        $login = fn(string $at) => $this->engine($tenant)->handle(NormalizedEvent::create('user.login', $user, self::at($at), [], 'login:' . str_replace([' ', ':'], ['T', ''], $at)));
        $this->assertSame(['rewarded', 'duplicate', 'rewarded'], [$login('2026-09-29 08:00:00')->status, $login('2026-09-29 21:00:00')->status, $login('2026-09-30 08:00:00')->status]);
        $this->assertSame([2, 2], [$this->grants($tenant, $user, $b2), $this->executions($tenant, $daily)]);

        // Max per learner and cooldown count executions, not XP.
        $b3 = $this->badge($tenant, 'Max two', 5);
        $max = $this->badgeRule($tenant, $b3, ['event' => 'test.passed', 'frequency' => 'repeatable', 'max_per_learner' => '2', 'cooldown_hours' => '1']);
        $attempt = fn(int $n, string $at) => $this->engine($tenant)->handle(NormalizedEvent::create('test.passed', $user, self::at($at), ['test_id' => 3, 'score' => 90], 'attempt:' . $n))->rules[0];
        $this->assertSame('rewarded', $attempt(1, '2026-09-29 10:00:00')['status']);
        $this->assertSame(['skipped', 'cooldown of 1 h not over'], array_values(array_intersect_key($attempt(2, '2026-09-29 10:30:00'), ['status' => 1, 'reason' => 1])));
        $this->assertSame('rewarded', $attempt(3, '2026-09-29 11:00:00')['status']);
        $this->assertSame(['skipped', 'maximum of 2 per learner reached'], array_values(array_intersect_key($attempt(4, '2026-09-29 13:00:00'), ['status' => 1, 'reason' => 1])));
        $this->assertSame([2, 2, 0], [$this->grants($tenant, $user, $b3), $this->executions($tenant, $max), $this->ledgerRows($tenant, $user)]);
    }

    public function testAFailedOrRefusedBadgeGrantRecordsNoExecution(): void
    {
        $tenant = self::freshTenant();
        $user = self::learner($tenant);
        // Refused: the badge is disabled -> skipped, nothing recorded, so the rule is not "used up".
        $badge = $this->badge($tenant, 'Later', 5, false);
        $rule = $this->badgeRule($tenant, $badge, ['frequency' => 'once']);
        $r = $this->engine($tenant)->handle(self::completed($user));
        $this->assertSame(['skipped', 'badge not awarded (inactive)'], [$r->rules[0]['status'], $r->rules[0]['reason']]);
        $this->assertSame([0, 0, 0], [$this->grants($tenant, $user, $badge), $this->executions($tenant, $rule), $this->catalog($tenant)->find($rule)->timesTriggered]);
        self::db($tenant)->execute('UPDATE {badges} SET is_active = 1 WHERE {tenant} AND id = :id', ['id' => $badge]);
        $this->assertSame('rewarded', $this->engine($tenant)->handle(self::completed($user))->status, 'the rule runs once the badge can be granted');

        // Failed: the transaction breaks after the grant -> grant, XP and execution all roll back.
        $b2 = $this->badge($tenant, 'Fragile', 5, true, 15);
        $both = $this->rule($tenant, ['name' => 'Fragile', 'event' => 'test.completed', 'frequency' => 'repeatable', 'rewards' => json_encode([['type' => 'xp', 'amount' => '20'], ['type' => 'badge', 'badge' => (string)$b2]])]);
        $event = NormalizedEvent::create('test.completed', $user, self::at('2026-09-29 12:00:00'), ['test_id' => 8, 'score' => 10], 'attempt:1');
        $before = [$this->ledgerRows($tenant, $user), $this->balance($tenant, $user)];
        $failed = $this->engine($tenant, function (string $stage) {
            if ($stage === 'rewarded') {
                throw new \RuntimeException('database went away');
            }
        })->handle($event);
        $this->assertSame('failed', $failed->rules[0]['status']);
        $this->assertSame([0, 0], [$this->grants($tenant, $user, $b2), $this->executions($tenant, $both)]);
        $this->assertSame($before, [$this->ledgerRows($tenant, $user), $this->balance($tenant, $user)]);
        $this->assertSame('rewarded', $this->engine($tenant)->handle($event)->status, 'a redelivery after the failure pays');
        $this->assertSame([1, 1], [$this->grants($tenant, $user, $b2), $this->executions($tenant, $both)]);
    }

    public function testConcurrentBadgeOnlyDeliveriesAndMax(): void
    {
        $tenant = self::freshTenant();
        $user = self::learner($tenant);
        $once = $this->badge($tenant, 'Concurrent once', 5);
        $onceRule = $this->badgeRule($tenant, $once);
        $capped = $this->badge($tenant, 'Concurrent capped', 10);
        $cappedRule = $this->badgeRule($tenant, $capped, ['event' => 'test.passed', 'frequency' => 'repeatable', 'max_per_learner' => '2']);
        $ops = array_fill(0, 12, ['type' => 'rule', 'event' => 'course.completed', 'user' => $user, 'at' => '2026-09-29 10:00:00', 'fields' => ['course_id' => 5]]);
        for ($i = 1; $i <= 8; $i++) {
            $ops[] = ['type' => 'rule', 'event' => 'test.passed', 'user' => $user, 'at' => '2026-09-29 1' . $i . ':00:00', 'fields' => ['test_id' => 4, 'score' => 95], 'occurrence' => 'attempt:' . $i];
        }
        shuffle($ops);
        $results = $this->runConcurrently($tenant, $ops);
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $this->assertSame(0, array_sum(array_map(fn($r) => count(array_keys($r['rules'], 'failed', true)), $results)), 'no rule failed: a redelivery is a duplicate, never an error');
        $count = fn(int $rule, string $status) => count(array_filter($results, fn($r) => ($r['rules'][$rule] ?? null) === $status));
        $this->assertSame([1, 11], [$count($onceRule, 'rewarded'), $count($onceRule, 'duplicate')], 'one execution for 12 deliveries');
        $this->assertSame([2, 6], [$count($cappedRule, 'rewarded'), $count($cappedRule, 'skipped')], 'max 2 holds for a badge-only rule');
        $this->assertSame([1, 2, 1, 2, 0], [$this->grants($tenant, $user, $once), $this->grants($tenant, $user, $capped), $this->executions($tenant, $onceRule), $this->executions($tenant, $cappedRule), $this->ledgerRows($tenant, $user)]);
    }

    // ------------------------------------------------------------------ concurrency

    public function testConcurrentDeliveriesPayOncePerRule(): void
    {
        $tenant = self::freshTenant();
        $this->rule($tenant, ['name' => 'Per course']);
        $this->rule($tenant, ['name' => 'Once', 'frequency' => 'once', 'rewards' => json_encode([['type' => 'xp', 'amount' => '30']])]);
        $user = self::learner($tenant);
        $op = ['type' => 'rule', 'event' => 'course.completed', 'user' => $user, 'at' => '2026-09-29 10:00:00', 'fields' => ['course_id' => 77]];
        $results = $this->runConcurrently($tenant, array_fill(0, 20, $op));
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $this->assertSame(0, array_sum(array_map(fn($r) => count(array_keys($r['rules'], 'failed', true)), $results)), 'no rule failed: a redelivery is a duplicate, never an error');
        $rewarded = array_sum(array_map(fn($r) => count(array_filter($r['rules'], fn($s) => $s === 'rewarded')), $results));
        $this->assertSame(2, $rewarded, 'one reward per rule across 20 deliveries');
        $this->assertSame([2, 130], [$this->ledgerRows($tenant, $user), $this->balance($tenant, $user)]);
    }

    public function testConcurrentDistinctOccurrencesRespectMaxAndDaily(): void
    {
        $tenant = self::freshTenant();
        $max = $this->rule($tenant, ['name' => 'Max 3', 'event' => 'test.passed', 'frequency' => 'repeatable', 'max_per_learner' => '3', 'rewards' => json_encode([['type' => 'xp', 'amount' => '10']])]);
        $daily = $this->rule($tenant, ['name' => 'Daily', 'event' => 'test.passed', 'frequency' => 'once_per_day', 'rewards' => json_encode([['type' => 'xp', 'amount' => '1']])]);
        $user = self::learner($tenant);
        $ops = [];
        for ($i = 1; $i <= 10; $i++) {
            $ops[] = ['type' => 'rule', 'event' => 'test.passed', 'user' => $user, 'at' => '2026-09-29 1' . ($i % 10) . ':00:00', 'fields' => ['test_id' => 4, 'score' => 95], 'occurrence' => 'attempt:' . $i];
        }
        $results = $this->runConcurrently($tenant, $ops);
        $this->assertSame([], array_values(array_filter(array_map(fn($r) => $r['ok'] ? null : $r['error'], $results))), 'no worker failed');
        $this->assertSame(0, array_sum(array_map(fn($r) => count(array_keys($r['rules'], 'failed', true)), $results)), 'no rule failed: a redelivery is a duplicate, never an error');
        $count = fn(int $rule, string $status) => count(array_filter($results, fn($r) => ($r['rules'][$rule] ?? null) === $status));
        $this->assertSame([3, 7], [$count($max, 'rewarded'), $count($max, 'skipped')], 'max 3 holds under concurrency');
        $this->assertSame([1, 9], [$count($daily, 'rewarded'), $count($daily, 'duplicate')], 'one reward for the day');
        $this->assertSame([4, 31], [$this->ledgerRows($tenant, $user), $this->balance($tenant, $user)]);
    }
}
