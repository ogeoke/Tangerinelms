<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\LevelService;

/**
 * Level ladder persistence (M5): validation, threshold ordering and
 * numbering, the 0-XP starting level, safe delete, tenant isolation, and
 * learner level re-projection that never touches XP or the ledger.
 */
abstract class LevelCatalogIntegrationTestCase extends CatalogIntegrationTestCase
{
    private function service(?int $tenant): LevelCatalogService
    {
        return new LevelCatalogService(self::db($tenant));
    }

    /** A tenant with the default ladder 0 / 500 / 1,500 / 3,500 / 7,500. */
    private function seededTenant(): int
    {
        $tenant = self::freshTenant();
        $this->service($tenant)->ensureDefaults();
        return $tenant;
    }

    private function level(string $name, $minXp, bool $active = true, string $icon = 'star', string $description = ''): array
    {
        return ['name' => $name, 'min_xp' => (string)$minXp, 'icon' => $icon, 'description' => $description, 'active' => $active ? '1' : '0'];
    }

    /** [number => [name, min_xp, active]] of the tenant's ladder. */
    private function shape(int $tenant): array
    {
        $out = [];
        foreach ($this->service($tenant)->ladder() as $l) {
            $out[$l['level_number']] = [$l['name'], $l['min_xp'], $l['active']];
        }
        return $out;
    }

    private function learnerLevel(int $tenant, int $user): ?int
    {
        $row = self::db($tenant)->selectOne('SELECT l.level_number FROM {user_state} s LEFT JOIN {levels} l ON l.id = s.level_id WHERE {tenant:s} AND s.user_id = :u', ['u' => $user]);
        return $row === null || $row['level_number'] === null ? null : (int)$row['level_number'];
    }

    private function idOf(int $tenant, string $name): int
    {
        foreach ($this->service($tenant)->ladder() as $l) {
            if ($l['name'] === $name) {
                return $l['id'];
            }
        }
        $this->fail('no level ' . $name);
    }

    // ------------------------------------------------------------------ seeding

    public function testCloudTenantGetsTheDefaultLadderOnceAndEnterpriseKeepsTheSqlSeed(): void
    {
        $tenant = self::freshTenant();
        $this->assertSame([], $this->service($tenant)->ladder());
        $this->service($tenant)->ensureDefaults();
        $this->service($tenant)->ensureDefaults();
        $this->assertSame([1 => ['Beginner', 0, true], 2 => ['Explorer', 500, true], 3 => ['Achiever', 1500, true], 4 => ['Expert', 3500, true], 5 => ['Master', 7500, true]], $this->shape($tenant));
        $enterprise = $this->service(null)->ladder();
        $this->assertSame(array_column(LevelCatalogService::DEFAULT_LADDER, 'min_xp'), array_column($enterprise, 'min_xp'), 'DEFAULT_LADDER matches the SQL seed');
        $this->assertSame(array_column(LevelCatalogService::DEFAULT_LADDER, 'name'), array_column($enterprise, 'name'));
    }

    // ------------------------------------------------------------------ validation

    public function testInvalidInputIsRejectedWithFieldErrors(): void
    {
        $tenant = $this->seededTenant();
        $s = $this->service($tenant);
        $cases = [
            'name' => $this->level('', 100),
            'min_xp' => $this->level('Neg', -1),
            'icon' => $this->level('Bad icon', 100, true, '<svg onload=x>'),
            'description' => $this->level('Long', 100, true, 'star', str_repeat('d', 256)),
        ];
        foreach ($cases as $field => $input) {
            $e = $this->refused(fn() => $s->create($input, self::ADMIN));
            $this->assertArrayHasKey($field, $e->fields(), $field);
        }
        foreach (['1.5', '1e3', ' ', 'abc', '99999999999'] as $bad) {
            $this->assertArrayHasKey('min_xp', $this->refused(fn() => $s->create($this->level('X', $bad), self::ADMIN))->fields(), 'min_xp ' . $bad);
        }
        $this->assertArrayHasKey('name', $this->refused(fn() => $s->create($this->level(str_repeat('n', 101), 100), self::ADMIN))->fields());
        $this->assertCount(5, $s->ladder(), 'nothing was written');
    }

    public function testThresholdsAreUniquePerTenant(): void
    {
        $tenant = $this->seededTenant();
        $e = $this->refused(fn() => $this->service($tenant)->create($this->level('Also 500', 500), self::ADMIN));
        $this->assertStringContainsString('Explorer', $e->fields()['min_xp']);
        $other = $this->seededTenant();
        $this->service($other)->create($this->level('Other 600', 600), self::ADMIN);
        $this->service($tenant)->create($this->level('Mine 600', 600), self::ADMIN);
        $this->assertCount(6, $this->service($tenant)->ladder(), 'another tenant\'s thresholds do not collide');
    }

    // ------------------------------------------------------------------ ordering follows thresholds

    public function testNumbersAlwaysFollowThresholds(): void
    {
        $tenant = $this->seededTenant();
        $s = $this->service($tenant);
        $id = $s->create($this->level('Rookie', 100), self::ADMIN);
        $this->assertSame(2, $s->find($id)['level_number'], 'inserted between 0 and 500');
        $this->assertSame(['Beginner', 'Rookie', 'Explorer', 'Achiever', 'Expert', 'Master'], array_column($s->ladder(), 'name'));
        $s->update($id, $this->level('Rookie', 5000), self::ADMIN);
        $this->assertSame(5, $s->find($id)['level_number'], 'moving the threshold moves the level');
        foreach ($s->ladder() as $i => $l) {
            $this->assertSame($i + 1, $l['level_number']);
        }
        $thresholds = array_column($s->ladder(), 'min_xp');
        $sorted = $thresholds;
        sort($sorted);
        $this->assertSame($sorted, $thresholds);
    }

    public function testMoveSwapsThresholdsWithTheNeighbour(): void
    {
        $tenant = $this->seededTenant();
        $s = $this->service($tenant);
        $s->move($this->idOf($tenant, 'Expert'), 'up', self::ADMIN);
        $this->assertSame([1 => ['Beginner', 0, true], 2 => ['Explorer', 500, true], 3 => ['Expert', 1500, true], 4 => ['Achiever', 3500, true], 5 => ['Master', 7500, true]], $this->shape($tenant));
        $this->refused(fn() => $s->move($this->idOf($tenant, 'Master'), 'down', self::ADMIN), CatalogException::CONFLICT);
        $this->refused(fn() => $s->move($this->idOf($tenant, 'Explorer'), 'sideways', self::ADMIN));
        $s->move($this->idOf($tenant, 'Explorer'), 'up', self::ADMIN);
        $this->assertSame('Explorer', $s->ladder()[0]['name'], 'an active level can become the starting level');
        $this->assertSame(0, $s->ladder()[0]['min_xp']);
    }

    // ------------------------------------------------------------------ the starting level

    public function testStartingLevelStaysActiveAtZero(): void
    {
        $tenant = $this->seededTenant();
        $s = $this->service($tenant);
        $base = $this->idOf($tenant, 'Beginner');
        $this->assertStringContainsString('starting level can\'t be disabled', $this->refused(fn() => $s->setActive($base, false, self::ADMIN), CatalogException::CONFLICT)->getMessage());
        $this->assertArrayHasKey('min_xp', $this->refused(fn() => $s->update($base, $this->level('Beginner', 10), self::ADMIN))->fields());
        $this->assertArrayHasKey('active', $this->refused(fn() => $s->update($base, $this->level('Beginner', 0, false), self::ADMIN))->fields());
        $this->refused(fn() => $s->delete($base, self::ADMIN), CatalogException::CONFLICT);
        $s->setActive($this->idOf($tenant, 'Explorer'), false, self::ADMIN);
        $this->refused(fn() => $s->move($this->idOf($tenant, 'Explorer'), 'up', self::ADMIN), CatalogException::CONFLICT);
        $this->refused(fn() => $s->move($base, 'down', self::ADMIN), CatalogException::CONFLICT);
        $s->update($base, $this->level('Newcomer', 0, true, 'sprout', 'Welcome!'), self::ADMIN);
        $this->assertSame(['Newcomer', 0, true], $this->shape($tenant)[1]);
    }

    public function testFirstLevelOfAnEmptyLadderMustStartAtZero(): void
    {
        $tenant = self::freshTenant();
        $s = $this->service($tenant);
        $this->assertArrayHasKey('min_xp', $this->refused(fn() => $s->create($this->level('First', 100), self::ADMIN))->fields());
        $s->create($this->level('First', 0), self::ADMIN);
        $this->assertSame([1 => ['First', 0, true]], $this->shape($tenant));
    }

    // ------------------------------------------------------------------ recalculation

    public function testLadderChangesReprojectLearnerLevelsWithoutTouchingXp(): void
    {
        $tenant = $this->seededTenant();
        [$u1, $u2, $u3] = [self::learner($tenant, 1), self::learner($tenant, 2), self::learner($tenant, 3)];
        $this->award($tenant, $u1, 100);   // Beginner
        $this->award($tenant, $u2, 600);   // Explorer
        $this->award($tenant, $u3, 2000);  // Achiever
        $this->assertSame([1, 2, 3], [$this->learnerLevel($tenant, $u1), $this->learnerLevel($tenant, $u2), $this->learnerLevel($tenant, $u3)]);
        $before = $this->xpFingerprint($tenant);
        $auditBefore = $this->rows('audit_log', 'tenant_id = :t', ['t' => $tenant]);

        $s = $this->service($tenant);
        $s->create($this->level('Rookie', 50), self::ADMIN);                          // u1 now Rookie (2)
        $this->assertSame([2, 3, 4], [$this->learnerLevel($tenant, $u1), $this->learnerLevel($tenant, $u2), $this->learnerLevel($tenant, $u3)]);
        $s->update($this->idOf($tenant, 'Explorer'), $this->level('Explorer', 700), self::ADMIN); // u2 (600) falls back to Rookie
        $this->assertSame([2, 2, 4], [$this->learnerLevel($tenant, $u1), $this->learnerLevel($tenant, $u2), $this->learnerLevel($tenant, $u3)]);
        $s->setActive($this->idOf($tenant, 'Achiever'), false, self::ADMIN);       // u3 (2000) back to Explorer
        $this->assertSame('Explorer', (new LevelService(self::db($tenant)))->levelFor(2000)['name']);
        $this->assertSame(3, $this->learnerLevel($tenant, $u3));
        $s->delete($this->idOf($tenant, 'Rookie'), self::ADMIN);                    // u1, u2 back to Beginner
        $this->assertSame([1, 1], [$this->learnerLevel($tenant, $u1), $this->learnerLevel($tenant, $u2)]);

        $this->assertSame($before, $this->xpFingerprint($tenant), 'no XP, earned total or ledger row changed');
        $this->assertSame($auditBefore + 4, $this->rows('audit_log', 'tenant_id = :t', ['t' => $tenant]), 'every change audited');
        $this->assertSame(1, $this->rows('audit_log', 'tenant_id = :t AND action = :a', ['t' => $tenant, 'a' => 'level.deleted']));
    }

    // ------------------------------------------------------------------ delete

    public function testDeleteOnlyWhenSafe(): void
    {
        $tenant = $this->seededTenant();
        $s = $this->service($tenant);
        $master = $this->idOf($tenant, 'Master');
        self::db($tenant)->insert('achievements', ['name' => 'Reach Master', 'progress_type' => 'level_reached', 'scope_type' => 'level', 'scope_ref' => 'level:' . $master]);
        $e = $this->refused(fn() => $s->delete($master, self::ADMIN), CatalogException::CONFLICT);
        $this->assertStringContainsString('achievement', $e->getMessage());
        $s->delete($this->idOf($tenant, 'Expert'), self::ADMIN);
        $this->assertSame([1 => ['Beginner', 0, true], 2 => ['Explorer', 500, true], 3 => ['Achiever', 1500, true], 4 => ['Master', 7500, true]], $this->shape($tenant), 'renumbered after delete');
    }

    // ------------------------------------------------------------------ tenant isolation

    public function testAnotherTenantsLevelIsNotFound(): void
    {
        $mine = $this->seededTenant();
        $theirs = $this->seededTenant();
        $foreign = $this->idOf($theirs, 'Explorer');
        $s = $this->service($mine);
        $this->refused(fn() => $s->update($foreign, $this->level('Hacked', 600), self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $s->setActive($foreign, false, self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $s->move($foreign, 'up', self::ADMIN), CatalogException::NOT_FOUND);
        $this->refused(fn() => $s->delete($foreign, self::ADMIN), CatalogException::NOT_FOUND);
        $this->assertNull($s->find($foreign));
        $this->refused(fn() => $this->service(null)->delete($foreign, self::ADMIN), CatalogException::NOT_FOUND);
        $this->assertSame([1 => ['Beginner', 0, true], 2 => ['Explorer', 500, true], 3 => ['Achiever', 1500, true], 4 => ['Expert', 3500, true], 5 => ['Master', 7500, true]], $this->shape($theirs), 'untouched');
    }

    public function testReprojectionStaysInsideTheTenant(): void
    {
        $mine = $this->seededTenant();
        $theirs = $this->seededTenant();
        $this->award($theirs, self::learner($theirs), 600);
        $this->assertSame(2, $this->learnerLevel($theirs, self::learner($theirs)));
        $this->service($mine)->create($this->level('Low', 10), self::ADMIN);
        $this->service($mine)->update($this->idOf($mine, 'Explorer'), $this->level('Explorer', 900), self::ADMIN);
        $this->assertSame(2, $this->learnerLevel($theirs, self::learner($theirs)), 'other tenant\'s learner untouched');
    }
}
