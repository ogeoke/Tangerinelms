<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Admin\AchievementActionHandler;
use Plugin\Gamification\Admin\BadgeActionHandler;
use Plugin\Gamification\Admin\CatalogActionHandler;
use Plugin\Gamification\Admin\LevelActionHandler;
use Plugin\Gamification\Admin\RuleActionHandler;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Tests\Support\FakeRequestContext;

/**
 * The Levels, Badges, Achievements and Rules write actions end to end (handler +
 * RequestGuard + tenant-scoped service + real database): signed out, no
 * manage permission, bad / missing CSRF, wrong method, a forged tenant_id
 * and another tenant's entity id are all refused without writing anything;
 * a valid request writes to the scope's tenant only.
 */
abstract class CatalogHandlerIntegrationTestCase extends CatalogIntegrationTestCase
{
    /** @return array<string, array{0: callable(int, FakeRequestContext): CatalogActionHandler, 1: array, 2: string}> page => [handler factory, valid create body, table] */
    private function pages(): array
    {
        return [
            'levels' => [
                fn(int $t, FakeRequestContext $c) => new LevelActionHandler(new RequestGuard($c), new LevelCatalogService(self::db($t))),
                ['op' => 'save', 'name' => 'Champion', 'min_xp' => '20000', 'icon' => 'crown', 'description' => '', 'active' => '1'],
                'levels',
            ],
            'badges' => [
                fn(int $t, FakeRequestContext $c) => new BadgeActionHandler(new RequestGuard($c), new BadgeCatalogService(self::db($t), new BadgeArtworkStorage(sys_get_temp_dir(), $t, static fn() => true)), null),
                ['op' => 'save', 'name' => 'Mentor', 'description' => 'Helps others.', 'icon' => 'hand', 'category' => 'Special', 'rarity' => 'Epic', 'criteria' => 'manual', 'xp_reward' => '50', 'max_obtainable' => '1', 'active' => '1'],
                'badges',
            ],
            'achievements' => [
                fn(int $t, FakeRequestContext $c) => new AchievementActionHandler(new RequestGuard($c), new AchievementCatalogService(self::db($t))),
                ['op' => 'save', 'name' => 'Explorer', 'description' => 'Complete 3 courses.', 'icon' => 'compass', 'type' => 'course_completion', 'target' => '3', 'course_scope' => 'all', 'xp_reward' => '10', 'badge' => '', 'active' => '1'],
                'achievements',
            ],
            'rules' => [
                fn(int $t, FakeRequestContext $c) => new RuleActionHandler(new RequestGuard($c), new RuleCatalogService(self::db($t))),
                ['op' => 'save', 'name' => 'Finisher', 'description' => '', 'event' => 'course.completed', 'conditions' => '[]', 'rewards' => '[{"type":"xp","amount":"50"}]', 'frequency' => 'once_per_course', 'max_per_learner' => '', 'cooldown_hours' => '0'],
                'rules',
            ],
        ];
    }

    private function tableRows(int $tenant, string $table): int
    {
        return (int)self::db($tenant)->scalar('SELECT COUNT(*) AS n FROM {' . $table . '} WHERE {tenant}');
    }

    private function send(callable $factory, int $tenant, array $body, ?callable $mutate = null): array
    {
        $ctx = new FakeRequestContext();
        $ctx->userId = self::learner($tenant, 9);
        $ctx->body = $body;
        if ($mutate) {
            $mutate($ctx);
        }
        return $factory($tenant, $ctx)->handle();
    }

    public function testRequestsWithoutTheRightsAreRefusedBeforeAnyWrite(): void
    {
        $cases = [
            'signed out' => [401, fn(FakeRequestContext $c) => $c->authenticated = false],
            'no user id' => [401, fn(FakeRequestContext $c) => $c->userId = null],
            'view only (no manage)' => [403, fn(FakeRequestContext $c) => $c->permissions = ['view']],
            'bad CSRF' => [419, fn(FakeRequestContext $c) => $c->submittedToken = 'forged'],
            'missing CSRF' => [419, fn(FakeRequestContext $c) => $c->submittedToken = null],
            'no session token' => [419, fn(FakeRequestContext $c) => $c->sessionToken = null],
            'GET' => [405, fn(FakeRequestContext $c) => $c->method = 'GET'],
            'PUT' => [405, fn(FakeRequestContext $c) => $c->method = 'PUT'],
        ];
        foreach ($this->pages() as $page => [$factory, $body, $table]) {
            $tenant = self::freshTenant();
            $before = $this->tableRows($tenant, $table);
            foreach ($cases as $name => [$status, $mutate]) {
                [$got, $payload] = $this->send($factory, $tenant, $body, $mutate);
                $this->assertSame($status, $got, "$page: $name");
                $this->assertFalse($payload['ok'], "$page: $name");
            }
            $this->assertSame($before, $this->tableRows($tenant, $table), "$page: nothing written");
            $this->assertSame(0, $this->rows('audit_log', 'tenant_id = :t', ['t' => $tenant]), "$page: nothing audited");
        }
    }

    public function testForgedTenantIdIsRefusedAndWritesNothingAnywhere(): void
    {
        foreach ($this->pages() as $page => [$factory, $body, $table]) {
            $tenant = self::freshTenant();
            $victim = self::freshTenant();
            $before = [$this->tableRows($tenant, $table), $this->tableRows($victim, $table)];
            foreach (['tenant_id', 'TENANT_ID', 'tenant', 'created_by', 'actor_id'] as $key) {
                [$status, $payload] = $this->send($factory, $tenant, $body + [$key => (string)$victim]);
                $this->assertSame(422, $status, "$page: $key");
                $this->assertArrayHasKey(strtolower($key), $payload['fields'], "$page: $key");
            }
            $this->assertSame($before, [$this->tableRows($tenant, $table), $this->tableRows($victim, $table)], "$page: nothing written for either tenant");
        }
    }

    public function testAnotherTenantsEntityIdIsNotFound(): void
    {
        foreach ($this->pages() as $page => [$factory, $body, $table]) {
            $theirs = self::freshTenant();
            (new LevelCatalogService(self::db($theirs)))->ensureDefaults();
            [$status] = $this->send($factory, $theirs, $body);
            $this->assertSame(200, $status, "$page: owner can create");
            $foreignId = (int)self::db($theirs)->scalar('SELECT MAX(id) AS n FROM {' . $table . '} WHERE {tenant}');
            $mine = self::freshTenant();
            $ops = [
                'save' => ['id' => (string)$foreignId] + $body,
                'toggle' => ['op' => 'toggle', 'id' => (string)$foreignId, 'active' => '0'],
                'delete' => ['op' => 'delete', 'id' => (string)$foreignId],
            ];
            if ($page === 'levels') {
                $ops['move'] = ['op' => 'move', 'id' => (string)$foreignId, 'direction' => 'down'];
            }
            foreach ($ops as $op => $request) {
                [$status, $payload] = $this->send($factory, $mine, $request);
                $this->assertSame(404, $status, "$page $op: " . json_encode($payload));
            }
            $active = $table === 'rules' ? 'status' : 'is_active';
            $row = self::db($theirs)->selectOne('SELECT name, ' . $active . ' AS active FROM {' . $table . '} WHERE {tenant} AND id = :id', ['id' => $foreignId]);
            $this->assertSame([$body['name'], $table === 'rules' ? 'active' : '1'], [$row['name'], (string)$row['active']], "$page: the other tenant's row is untouched");
        }
    }

    public function testUnknownOperationsAndBadIdsAreRejected(): void
    {
        foreach ($this->pages() as $page => [$factory, $body]) {
            $tenant = self::freshTenant();
            foreach ([['op' => 'drop'], ['op' => ''], [], ['op' => 'toggle', 'id' => 'abc'], ['op' => 'toggle', 'id' => '-1'], ['op' => 'delete', 'id' => '1 OR 1=1'], ['op' => ['save']]] as $request) {
                [$status] = $this->send($factory, $tenant, $request);
                $this->assertSame(422, $status, $page . ' ' . json_encode($request));
            }
        }
    }

    public function testValidRequestsWriteToTheScopeTenantAndAreAudited(): void
    {
        foreach ($this->pages() as $page => [$factory, $body, $table]) {
            $tenant = self::freshTenant();
            (new LevelCatalogService(self::db($tenant)))->ensureDefaults();
            $before = $this->tableRows($tenant, $table);
            [$status, $payload] = $this->send($factory, $tenant, $body);
            $this->assertSame(200, $status, $page . ' ' . json_encode($payload));
            $this->assertTrue($payload['ok']);
            $this->assertIsInt($payload['id']);
            $this->assertSame($before + 1, $this->tableRows($tenant, $table));
            $actor = (int)self::db($tenant)->scalar('SELECT actor_user_id FROM {audit_log} WHERE {tenant} AND target_id = :id AND action LIKE :a', ['id' => (string)$payload['id'], 'a' => substr($table, 0, -1) . '.created']);
            $this->assertSame(self::learner($tenant, 9), $actor, "$page: audited with the signed-in user");
            [$status, $payload] = $this->send($factory, $tenant, ['op' => 'save', 'id' => (string)$payload['id']] + array_replace($body, ['name' => '']));
            $this->assertSame(422, $status);
            $this->assertArrayHasKey('name', $payload['fields']);
        }
    }
}
