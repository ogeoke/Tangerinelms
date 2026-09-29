<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Infrastructure\TenantScopeException;
use Plugin\Gamification\Repositories\SettingsRepository;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\SettingsValidationException;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Settings\SettingsSaveHandler;
use Plugin\Gamification\Settings\SettingsSchema;
use Plugin\Gamification\Tests\Support\FakeRequestContext;
use Plugin\Gamification\Tests\Support\FakeTenantEnvironment;
use Plugin\Gamification\Tests\Support\FormaDriverDatabase;
use Plugin\Gamification\Tests\Support\SqlFile;
use Plugin\Gamification\Tests\Support\TestConnection;

/**
 * Settings persistence, tenant isolation, legacy core_setting migration and
 * the Settings save action, on a real server through Forma's driver.
 * Each test uses its own tenant ids, so tests do not share state.
 */
abstract class SettingsIntegrationTestCase extends TestCase
{
    private static ?TestConnection $connection = null;
    private static FormaDriverDatabase $raw;

    abstract protected static function open(): ?TestConnection;

    abstract protected static function label(): string;

    public static function setUpBeforeClass(): void
    {
        self::$connection = static::open();
        if (self::$connection) {
            self::$raw = new FormaDriverDatabase(self::$connection);
            foreach (SqlFile::statements(self::$connection->kind, 'install') as $sql) {
                if (($error = self::$raw->exec($sql)) !== null) {
                    throw new \RuntimeException('Schema install failed: ' . $error);
                }
            }
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$connection?->drop();
        self::$connection = null;
    }

    protected function setUp(): void
    {
        if (!self::$connection) {
            $this->markTestSkipped(static::label() . ' is not configured (see tests/README.md).');
        }
        SettingsService::flushCache();
        TerminologyService::reset();
        $this->createLegacyTable(true);
    }

    private function db(?int $tenant): Db
    {
        return new Db(self::$connection->driver, Db::driverOf(self::$connection->driver), TenantScope::forTenant($tenant));
    }

    private function service(?int $tenant): SettingsService
    {
        SettingsService::flushCache();
        return new SettingsService($this->db($tenant));
    }

    private function exec(string $sql): void
    {
        $error = self::$raw->exec($sql);
        $this->assertNull($error, $sql . "\n" . $error);
    }

    /** A pre-M3 style core_setting table, with or without a tenant_id column. */
    private function createLegacyTable(bool $withTenantColumn): void
    {
        $mssql = self::$connection->kind === 'mssql';
        self::$raw->exec($mssql ? "IF OBJECT_ID('core_setting', 'U') IS NOT NULL DROP TABLE core_setting" : 'DROP TABLE IF EXISTS core_setting');
        $this->exec('CREATE TABLE core_setting (param_name VARCHAR(255) NOT NULL, param_value ' . ($mssql ? 'NVARCHAR(MAX)' : 'TEXT') . ' NOT NULL' . ($withTenantColumn ? ', tenant_id INT NULL' : '') . ')');
    }

    private function legacy(string $name, string $value, ?int $tenant = null, bool $withTenant = true): void
    {
        $this->exec('INSERT INTO core_setting (param_name, param_value' . ($withTenant ? ', tenant_id' : '') . ") VALUES ('$name', '$value'" . ($withTenant ? ', ' . ($tenant === null ? 'NULL' : $tenant) : '') . ')');
    }

    private function rowCount(?int $tenant): int
    {
        return (int)$this->db($tenant)->scalar('SELECT COUNT(*) FROM {settings} WHERE {tenant}');
    }

    /** Enterprise rows are shared by the whole class; reset them to a known "just installed" state. */
    private function resetEnterprise(): void
    {
        $this->exec('DELETE FROM learning_gamification_settings WHERE tenant_id IS NULL');
        foreach (SqlFile::statements(self::$connection->kind, 'install') as $sql) {
            if (str_starts_with($sql, 'INSERT INTO learning_gamification_settings')) {
                $this->exec($sql);
            }
        }
    }

    // ------------------------------------------------------------------ defaults and isolation

    public function testEnterpriseDefaultsFromTheSqlSeedAreCompletedOnFirstUse(): void
    {
        $this->resetEnterprise();
        $this->assertSame(6, $this->rowCount(null), 'M1 seed');
        $settings = $this->service(null)->all();
        $this->assertSame(SettingsSchema::defaults(), $settings);
        $this->assertSame(26, $this->rowCount(null), '25 settings + migration marker');
        $this->assertSame(0, (int)$this->db(null)->scalar('SELECT COUNT(*) FROM {settings} WHERE {tenant} AND setting_key = :k AND tenant_id = 0', ['k' => 'enabled']));
    }

    public function testCloudTenantsAreSeededIndependentlyAndIdempotently(): void
    {
        foreach ([1101, 1102] as $tenant) {
            $this->assertSame(0, $this->rowCount($tenant));
            $this->assertSame(SettingsSchema::defaults(), $this->service($tenant)->all());
            $this->assertSame(26, $this->rowCount($tenant));
            $this->service($tenant)->initialise();
            $this->service($tenant)->initialise();
            $this->assertSame(26, $this->rowCount($tenant), 'running the seeding again adds nothing');
        }
    }

    public function testPartiallySeededTenantOnlyGainsTheMissingKeys(): void
    {
        $repo = new SettingsRepository($this->db(1103));
        $repo->insertIfMissing('xp_plural', 'Coins');
        $this->assertSame('Coins', $this->service(1103)->get('xp_plural'), 'existing row kept');
        $this->assertSame(26, $this->rowCount(1103));
        $this->assertFalse($repo->insertIfMissing('xp_plural', 'Stars'), 'insertIfMissing never replaces');
    }

    public function testTenantUpdatesNeverLeakAcrossTenantsOrEnterprise(): void
    {
        $this->resetEnterprise();
        $a = $this->service(1201);
        $b = $this->service(1202);
        $e = $this->service(null);
        $a->all();
        $b->all();
        $e->all();
        $this->service(1201)->save(['xp_plural' => 'Points', 'module_polls' => false], 7);
        $this->assertSame('Points', $this->service(1201)->get('xp_plural'));
        $this->assertFalse($this->service(1201)->get('module_polls'));
        $this->assertSame('XP', $this->service(1202)->get('xp_plural'), 'Tenant B unaffected by A');
        $this->assertTrue($this->service(1202)->get('module_polls'));
        $this->assertSame('XP', $this->service(null)->get('xp_plural'), 'Enterprise unaffected by Cloud');

        $this->service(null)->save(['xp_plural' => 'Credits'], 8);
        $this->assertSame('Credits', $this->service(null)->get('xp_plural'));
        $this->assertSame('Points', $this->service(1201)->get('xp_plural'), 'Cloud unaffected by Enterprise');
        $this->assertSame('XP', $this->service(1202)->get('xp_plural'));
    }

    public function testRequestCacheIsPerTenant(): void
    {
        SettingsService::flushCache();
        $a = new SettingsService($this->db(1301));
        $e = new SettingsService($this->db(null));
        $a->save(['xp_plural' => 'Stars'], 1);
        $this->assertSame('Stars', $a->get('xp_plural'));
        $this->assertNotSame('Stars', $e->get('xp_plural'), 'Enterprise does not read the tenant cache entry');
        $this->assertSame('Stars', (new SettingsService($this->db(1301)))->get('xp_plural'), 'saved value visible to a new instance in the same request');
    }

    // ------------------------------------------------------------------ repository API

    public function testRepositoryGetSetSetManyExistsAndUnknownKeys(): void
    {
        $repo = new SettingsRepository($this->db(1401));
        $this->assertFalse($repo->exists('xp_symbol'));
        $this->assertNull($repo->get('xp_symbol'));
        $repo->set('xp_symbol', 'pt', 5);
        $this->assertTrue($repo->exists('xp_symbol'));
        $this->assertSame('pt', $repo->get('xp_symbol'));
        $repo->setMany(['xp_symbol' => '$', 'xp_plural' => 'Coins', 'enabled' => 'off'], 5);
        $all = $repo->getAll();
        $this->assertSame(['enabled' => 'off', 'xp_plural' => 'Coins', 'xp_symbol' => '$'], ['enabled' => $all['enabled'], 'xp_plural' => $all['xp_plural'], 'xp_symbol' => $all['xp_symbol']]);
        $this->assertNotNull($repo->rows()['xp_symbol']['updated_at'], 'admin writes are stamped');
        $this->assertNull((new SettingsRepository($this->db(1402)))->get('xp_symbol'), 'another tenant sees nothing');
        foreach (['bogus', 'tenant_id'] as $bad) {
            try {
                $repo->set($bad, 'x', 5);
                $this->fail('unknown key accepted: ' . $bad);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testInvalidValuesAreRejectedAndNothingIsWritten(): void
    {
        $service = $this->service(1501);
        $service->all();
        try {
            $service->save(['xp_plural' => 'Valid', 'notification_position' => 'center', 'xp_singular' => str_repeat('x', 41), 'bogus' => 1, 'enabled' => 'yes'], 1);
            $this->fail('invalid values accepted');
        } catch (SettingsValidationException $e) {
            $this->assertSame(['notification_position', 'xp_singular', 'bogus', 'enabled'], array_keys($e->errors()));
        }
        $this->assertSame('XP', $this->service(1501)->get('xp_plural'), 'the valid value in the same batch was not written either');
        $this->assertSame(0, (int)$this->db(1501)->scalar('SELECT COUNT(*) FROM {audit_log} WHERE {tenant} AND action = :a', ['a' => 'settings.update']));
    }

    public function testSavesAreAudited(): void
    {
        $this->service(1502)->save(['xp_plural' => 'Coins', 'show_popups' => false], 99);
        $row = $this->db(1502)->selectOne('SELECT actor_user_id, before_json, after_json FROM {audit_log} WHERE {tenant} AND action = :a', ['a' => 'settings.update']);
        $this->assertSame(99, (int)$row['actor_user_id']);
        $this->assertSame(['xp_plural' => 'XP', 'show_popups' => true], json_decode($row['before_json'], true));
        $this->assertSame(['xp_plural' => 'Coins', 'show_popups' => false], json_decode($row['after_json'], true));
    }

    // ------------------------------------------------------------------ legacy core_setting migration

    public function testCustomisedEnterpriseLegacyValuesMigrateOnce(): void
    {
        $this->resetEnterprise();
        $this->legacy('gamification_xp_plural', 'Points', null);
        $this->legacy('gamification_xp_singular', 'Point', null);
        $this->legacy('Enable_Gamification', 'off', null);
        $this->legacy('gamification_notification_position', 'sideways', null); // invalid: ignored
        $s = $this->service(null)->all();
        $this->assertSame('Points', $s['xp_plural']);
        $this->assertSame('Point', $s['xp_singular']);
        $this->assertFalse($s['enabled']);
        $this->assertSame('top-right', $s['notification_position'], 'invalid legacy value → default');
        $this->assertSame('standard', $s['celebration_level'], 'missing legacy value → default');

        // Runs once: a later change in core_setting is not copied again.
        $this->exec("UPDATE core_setting SET param_value = 'Stars' WHERE param_name = 'gamification_xp_plural'");
        $this->service(null)->initialise();
        $this->assertSame('Points', $this->service(null)->get('xp_plural'));
        $this->assertSame(26, $this->rowCount(null));
    }

    public function testAnAdminSavedValueIsNeverOverwrittenByMigration(): void
    {
        $this->resetEnterprise();
        (new SettingsRepository($this->db(null)))->set('xp_plural', 'Credits', 3); // saved by an admin before the migration ran
        $this->legacy('gamification_xp_plural', 'Points', null);
        $this->legacy('gamification_xp_symbol', 'pt', null);
        $s = $this->service(null)->all();
        $this->assertSame('Credits', $s['xp_plural'], 'admin value kept');
        $this->assertSame('pt', $s['xp_symbol'], 'seeded default replaced by the customised legacy value');
    }

    public function testRepositoryReplaceSeededNeverTouchesAnAdminValue(): void
    {
        $repo = new SettingsRepository($this->db(1650));
        $repo->insertIfMissing('xp_plural', 'XP');
        $this->assertTrue($repo->replaceSeeded('xp_plural', 'Points'), 'a seeded value can be replaced once');
        $repo->set('xp_singular', 'Credit', 4);
        $this->assertFalse($repo->replaceSeeded('xp_singular', 'Point'), 'an admin value is refused');
        $this->assertSame('Credit', $repo->get('xp_singular'));
    }

    public function testLegacyTableWithoutTenantColumnMigratesToEnterpriseOnly(): void
    {
        $this->resetEnterprise();
        $this->createLegacyTable(false);
        $this->legacy('gamification_xp_plural', 'Coins', null, false);
        $this->assertSame('Coins', $this->service(null)->get('xp_plural'), 'install-wide value → Enterprise / main instance');
        $this->assertSame('XP', $this->service(1601)->get('xp_plural'), 'ownership unknown → Cloud tenant keeps the default');
    }

    public function testLegacyTableWithTenantColumnMigratesOnlyToTheOwner(): void
    {
        $this->legacy('gamification_xp_plural', 'Coins', 1701);
        $this->legacy('gamification_xp_plural', 'Stars', 1702);
        $this->legacy('gamification_celebration_level', 'none', 1701);
        $this->assertSame('Coins', $this->service(1701)->get('xp_plural'));
        $this->assertSame('none', $this->service(1701)->get('celebration_level'));
        $this->assertSame('Stars', $this->service(1702)->get('xp_plural'));
        $this->assertSame('standard', $this->service(1702)->get('celebration_level'), 'tenant 1701\'s value does not leak');
        $this->assertSame('XP', $this->service(1703)->get('xp_plural'), 'a tenant without legacy rows gets defaults');
    }

    public function testAmbiguousLegacyRowsAreNotCopied(): void
    {
        $this->legacy('gamification_xp_plural', 'Coins', 1801);
        $this->legacy('gamification_xp_plural', 'Stars', 1801);
        $this->assertSame('XP', $this->service(1801)->get('xp_plural'));
    }

    public function testMissingCoreSettingTableFallsBackToDefaults(): void
    {
        self::$raw->exec(self::$connection->kind === 'mssql' ? "IF OBJECT_ID('core_setting', 'U') IS NOT NULL DROP TABLE core_setting" : 'DROP TABLE IF EXISTS core_setting');
        $this->assertSame(SettingsSchema::defaults(), $this->service(1901)->all());
    }

    // ------------------------------------------------------------------ terminology from real settings

    public function testTerminologyFollowsTheTenantsSettings(): void
    {
        $this->service(2001)->save(['xp_singular' => 'Point', 'xp_plural' => 'Points'], 1);
        $t = TerminologyService::fromSettings($this->service(2001));
        $this->assertSame('3,750 Points', $t->formatXp(3750));
        $this->assertSame('1 Point', $t->formatXp(1));
        $this->assertSame('3,750 XP', TerminologyService::fromSettings($this->service(2002))->formatXp(3750));
    }

    // ------------------------------------------------------------------ the Settings save action

    private function validBody(): array
    {
        return [
            'enable_gamification' => 'on', 'xp_singular' => 'Coin', 'xp_plural' => 'Coins', 'xp_symbol' => '',
            'show_on_dashboard' => 'on', 'show_popups' => 'on',
            'modules' => array_fill_keys(['leaderboards', 'challenges', 'achievements', 'streaks', 'polls', 'quizzes', 'notifications'], 'on'),
            'notifications' => ['position' => 'top-right', 'celebration' => 'standard', 'xp' => 'on', 'badge' => 'on', 'achievement' => 'on', 'level_up' => 'on'],
            'leaderboard' => ['default_period' => 'all-time', 'default_scope' => 'global', 'show_department' => 'on'],
            'streak' => ['qualifying_activity' => 'course_progress'],
            'privacy' => ['leaderboard_visibility' => 'everyone'],
            'authentic_request' => 'tok-123',
        ];
    }

    private function save(int $tenant, FakeRequestContext $ctx): array
    {
        return (new SettingsSaveHandler(new RequestGuard($ctx), $this->service($tenant)))->handle();
    }

    public function testSaveActionStoresTheFormForTheScopeTenant(): void
    {
        $ctx = new FakeRequestContext();
        $ctx->body = $this->validBody();
        [$status, $payload] = $this->save(2101, $ctx);
        $this->assertSame(200, $status, json_encode($payload));
        $this->assertSame('Coins', $payload['terminology']['plural']);
        $this->assertSame('Coins', $this->service(2101)->get('xp_plural'));
    }

    public function testSaveActionRejectsMissingPermissionBadCsrfAndWrongMethodWithoutWriting(): void
    {
        $cases = [
            'no manage' => [403, function (FakeRequestContext $c) { $c->permissions = ['view']; }],
            'bad csrf' => [419, function (FakeRequestContext $c) { $c->submittedToken = 'forged'; }],
            'missing csrf' => [419, function (FakeRequestContext $c) { $c->submittedToken = null; }],
            'GET' => [405, function (FakeRequestContext $c) { $c->method = 'GET'; }],
            'signed out' => [401, function (FakeRequestContext $c) { $c->authenticated = false; }],
        ];
        foreach ($cases as $name => [$expected, $mutate]) {
            $ctx = new FakeRequestContext();
            $ctx->body = $this->validBody();
            $mutate($ctx);
            [$status] = $this->save(2201, $ctx);
            $this->assertSame($expected, $status, $name);
        }
        $this->assertSame('XP', $this->service(2201)->get('xp_plural'), 'nothing was written');
    }

    public function testSubmittedTenantIdCannotChangeTheScope(): void
    {
        $ctx = new FakeRequestContext();
        $ctx->body = $this->validBody() + ['tenant_id' => '2302'];
        [$status, $payload] = $this->save(2301, $ctx);
        $this->assertSame(422, $status);
        $this->assertArrayHasKey('tenant_id', $payload['fields']);
        $this->assertSame(0, $this->rowCount(2302), 'nothing written for the submitted tenant');
        $this->assertSame('XP', $this->service(2301)->get('xp_plural'), 'nothing written for the real tenant either');
    }

    public function testValidationErrorsComeBackPerField(): void
    {
        $ctx = new FakeRequestContext();
        $ctx->body = array_replace_recursive($this->validBody(), ['xp_plural' => '', 'notifications' => ['position' => 'nowhere']]);
        [$status, $payload] = $this->save(2401, $ctx);
        $this->assertSame(422, $status);
        $this->assertSame(['xp_plural', 'notifications[position]'], array_keys($payload['fields']));
    }

    public function testForgedTenantContextIsRefusedBeforeAnySettingsAccess(): void
    {
        $this->expectException(TenantScopeException::class);
        TenantScope::fromEnvironment(new FakeTenantEnvironment(true, true, 2501, 2502));
    }
}
