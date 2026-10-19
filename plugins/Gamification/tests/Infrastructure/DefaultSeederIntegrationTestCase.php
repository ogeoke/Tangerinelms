<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Install\DefaultCatalogue;
use Plugin\Gamification\Install\DefaultDataSeeder;
use Plugin\Gamification\Install\DefaultsBootstrap;
use Plugin\Gamification\Install\DefaultsCommand;
use Plugin\Gamification\Install\TenantDefaultsListener;
use Plugin\Gamification\Repositories\DefaultsMarkerRepository;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\ChallengeEngine;
use Plugin\Gamification\Services\RuleEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Settings\SettingsSchema;
use Plugin\Gamification\Tests\Support\SchemaSetup;
use Plugin\Gamification\Tests\Support\TestConnection;

/**
 * The default Gamification configuration (DefaultDataSeeder and its
 * lifecycle): only a first installation or a newly created Cloud tenant is
 * seeded, exactly the approved catalogue, once, atomically, per scope, and
 * never with learner data.
 */
abstract class DefaultSeederIntegrationTestCase extends M7IntegrationTestCase
{
    /** Gamification tables that hold learner rewards or activity: a seed must leave all of them empty. */
    private const LEARNER_TABLES = ['xp_ledger', 'user_state', 'user_badges', 'user_achievements', 'challenge_participants', 'challenge_progress', 'streak_log', 'notifications', 'quiz_attempts', 'poll_responses', 'processed_events', 'event_log', 'event_outbox'];

    private static function where(?int $tenant): string
    {
        return $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant;
    }

    private function counts(?int $tenant): array
    {
        $w = self::where($tenant);
        return [
            'rules' => $this->rows('rules', $w), 'levels' => $this->rows('levels', $w), 'badges' => $this->rows('badges', $w),
            'achievements' => $this->rows('achievements', $w), 'challenges' => $this->rows('challenges', $w),
        ];
    }

    private function marker(?int $tenant): ?string
    {
        return (new DefaultsMarkerRepository(self::db($tenant)))->get();
    }

    /** Core's tenant creation: the listener runs inside core's own (driver) transaction. */
    private function createTenantInCore(int $tenant, bool $commit = true): bool
    {
        self::$connection->driver->start_transaction();
        $created = TenantDefaultsListener::onTenantCreated(['tenantId' => $tenant], self::db(null));
        $commit ? self::$connection->driver->commit() : self::$connection->driver->rollback();
        return $created;
    }

    private function assertNoLearnerData(?int $tenant = null): void
    {
        foreach (self::LEARNER_TABLES as $table) {
            $this->assertSame(0, $this->rows($table, $tenant === null ? '(tenant_id IS NULL OR tenant_id IS NOT NULL)' : self::where($tenant)), $table . ' holds no fabricated row');
        }
    }

    // ------------------------------------------------------------ first installation (Enterprise)

    public function testFirstInstallationSeedsEnterpriseOnceAndReinstallOrUpdateNever(): void
    {
        $fresh = static::open();
        try {
            $installer = SchemaSetup::installer($fresh);
            $this->assertTrue($installer->isFirstInstallation(), 'no Gamification table yet');
            SchemaSetup::install($fresh);
            $enterprise = new Db($fresh->driver, Db::driverOf($fresh->driver), TenantScope::forTenant(null));
            $result = DefaultsBootstrap::onFirstInstallation($enterprise);
            $this->assertSame('created', $result['state'], json_encode($result));
            $this->assertSame(['levels' => 3, 'rules' => 7, 'badges' => 13, 'achievements' => 11, 'challenges' => 4], $result['counts'], 'levels 6-8 on top of the schema.sql ladder');
            $this->assertMatchesRegularExpression('/^done:1:\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', (string)(new DefaultsMarkerRepository($enterprise))->get());
            $count = static fn(string $t, string $w = 'tenant_id IS NULL'): int => (int)$enterprise->selectAcrossTenants('SELECT COUNT(*) AS n FROM {' . $t . '} WHERE ' . $w)[0]['n'];
            $this->assertSame([8, 7, 13, 11, 4], [$count('levels'), $count('rules'), $count('badges'), $count('achievements'), $count('challenges')]);
            foreach (['levels', 'rules', 'badges', 'achievements', 'challenges', 'settings'] as $t) {
                $this->assertSame(0, $count($t, 'tenant_id = 0'), "$t: Enterprise is NULL, never 0");
                $this->assertSame(0, $count($t, 'tenant_id IS NOT NULL'), "$t: nothing for a Cloud tenant");
            }
            foreach (self::LEARNER_TABLES as $t) {
                $this->assertSame(0, $count($t, '(tenant_id IS NULL OR tenant_id IS NOT NULL)'), "$t: no learner data");
            }
            // Reinstallation over preserved data, an update, activation: never again.
            $this->assertFalse($installer->isFirstInstallation(), 'the schema was verified once');
            $this->assertTrue($installer->install()->ok, 'update / reinstall schema run');
            $this->assertSame('done', DefaultsBootstrap::completeEnterprise($enterprise)['state'], 'activate() / install() over preserved data');
            $this->assertSame([8, 7, 13, 11, 4], [$count('levels'), $count('rules'), $count('badges'), $count('achievements'), $count('challenges')]);
            $this->assertSame(0, DefaultsBootstrap::processPending($enterprise)['created'], 'worker: nothing pending');
        } finally {
            $fresh->drop();
        }
    }

    public function testInterruptedFirstInstallationIsStillFirstButAPopulatedOrVerifiedSchemaIsNot(): void
    {
        $fresh = static::open();
        try {
            $installer = SchemaSetup::installer($fresh);
            $statements = $installer->statements();
            $raw = new \Plugin\Gamification\Tests\Support\FormaDriverDatabase($fresh);
            foreach (array_slice($statements, 0, intdiv(count($statements), 2)) as $sql) {
                $this->assertNull($raw->exec($sql));
            }
            $this->assertTrue($installer->isFirstInstallation(), 'half a schema, never verified, no data');
            foreach (array_slice($statements, intdiv(count($statements), 2)) as $sql) {
                $this->assertNull($raw->exec($sql));
            }
            $this->assertTrue($installer->isFirstInstallation(), 'all tables, schema.sql defaults only, never verified');
            $raw->exec("INSERT INTO learning_gamification_rules (tenant_id, name, trigger_event, frequency, status) VALUES (NULL, 'Custom', 'user.login', 'once', 'active')");
            $this->assertFalse($installer->isFirstInstallation(), 'never verified, but it holds data');
        } finally {
            $fresh->drop();
        }
        // A verified schema (the class fixture) with no data is NOT a first installation: a missing marker never authorises a seed.
        $this->assertFalse(SchemaSetup::installer(self::$connection)->isFirstInstallation());
    }

    // ------------------------------------------------------------ settings (lazy defaults, not seeded)

    /** [rows per key that appears more than once] for a scope: must stay empty. */
    private static function duplicateSettings(Db $any, ?int $tenant): array
    {
        return $any->selectAcrossTenants('SELECT st.setting_key AS k, COUNT(*) AS n FROM {settings} st WHERE ' . ($tenant === null ? 'st.tenant_id IS NULL' : 'st.tenant_id = ' . $tenant) . ' GROUP BY st.setting_key HAVING COUNT(*) > 1');
    }

    public function testAll26SettingsAreAvailableEditableAndIsolatedAfterAFreshInstallAndForANewTenant(): void
    {
        $this->assertCount(26, SettingsSchema::keys(), 'the approved 26 settings');
        $this->assertSame(48, SettingsSchema::defaults()['notification_expiry_hours']);

        // Fresh Enterprise installation: the seeder inserts no setting; every one is there on first use.
        $fresh = static::open();
        try {
            SchemaSetup::install($fresh);
            $enterprise = new Db($fresh->driver, Db::driverOf($fresh->driver), TenantScope::forTenant(null));
            $this->assertSame('created', DefaultsBootstrap::onFirstInstallation($enterprise)['state']);
            $publicRows = static fn(Db $db): int => (int)$db->scalar('SELECT COUNT(*) AS n FROM {settings} WHERE {tenant} AND setting_key IN (:keys)', ['keys' => SqlValue::stringList(SettingsSchema::keys(), 64)]);
            $this->assertSame(6, $publicRows($enterprise), 'only the schema.sql settings before first use: the seeder adds none');
            SettingsService::flushCache();
            $this->assertSame(SettingsSchema::defaults(), (new SettingsService($enterprise))->all(), 'all 26, with their defaults');
            $this->assertSame(26, $publicRows($enterprise));
            SettingsService::flushCache();
            (new SettingsService($enterprise))->initialise();
            (new SettingsService($enterprise))->initialise();
            $this->assertSame(26, $publicRows($enterprise), 'first use is idempotent');
            $this->assertSame([], self::duplicateSettings($enterprise, null));
            $this->assertSame(0, (int)$enterprise->selectAcrossTenants('SELECT COUNT(*) AS n FROM {settings} WHERE tenant_id IS NOT NULL')[0]['n'], 'Enterprise is NULL, never 0');
            $this->assertStringStartsWith('done:1:', (string)(new DefaultsMarkerRepository($enterprise))->get(), 'the marker sits beside the settings untouched');
            (new SettingsService($enterprise))->save(['notification_expiry_hours' => 72, 'xp_plural' => 'Points'], 1);
            SettingsService::flushCache();
            $this->assertSame(72, (new SettingsService($enterprise))->get('notification_expiry_hours'), 'persists');
            $this->assertSame('Points', (new SettingsService($enterprise))->get('xp_plural'));
            $this->assertSame(26, $publicRows($enterprise), 'a save updates, never duplicates');
        } finally {
            SettingsService::flushCache();
            $fresh->drop();
        }

        // A new Cloud tenant (core.tenant.created, then the worker): its own 26, independent of everyone else.
        $t = self::freshTenant();
        $other = self::freshTenant();
        $this->assertTrue($this->createTenantInCore($t));
        DefaultsBootstrap::processPending(self::db(null));
        $this->assertSame(7, $this->counts($t)['rules']);
        SettingsService::flushCache();
        $this->assertSame(SettingsSchema::defaults(), (new SettingsService(self::db($t)))->all());
        $this->assertSame(48, (new SettingsService(self::db($t)))->get('notification_expiry_hours'));
        $enterpriseBefore = (new SettingsService(self::db(null)))->all();
        (new SettingsService(self::db($t)))->save(['notification_expiry_hours' => 12, 'module_polls' => false], 1);
        SettingsService::flushCache();
        $this->assertSame(12, (new SettingsService(self::db($t)))->get('notification_expiry_hours'));
        $this->assertFalse((new SettingsService(self::db($t)))->get('module_polls'));
        $this->assertSame(48, (new SettingsService(self::db($other)))->get('notification_expiry_hours'), 'another tenant keeps its own value');
        $this->assertTrue((new SettingsService(self::db($other)))->get('module_polls'));
        $this->assertSame($enterpriseBefore, (new SettingsService(self::db(null)))->all(), 'Enterprise unaffected');
        $this->assertSame(26, $this->rows('settings', self::where($t) . ' AND setting_key IN (:keys)', ['keys' => SqlValue::stringList(SettingsSchema::keys(), 64)]));
        $this->assertSame([], self::duplicateSettings(self::db(null), $t));
        $this->assertStringStartsWith('done:1:', (string)$this->marker($t), 'settings use after seeding leaves the marker alone');
        SettingsService::flushCache();
    }

    public function testATenantWhoseSettingsWereUsedBeforeTheWorkerRanIsStillSeeded(): void
    {
        // A tenant admin signs in before the worker's next pass: settings rows exist, nothing else - still owed.
        $t = self::freshTenant();
        $this->assertTrue($this->createTenantInCore($t));
        SettingsService::flushCache();
        (new SettingsService(self::db($t)))->save(['xp_plural' => 'Coins'], 1);
        DefaultsBootstrap::processPending(self::db(null));
        $this->assertSame(['rules' => 7, 'levels' => 8, 'badges' => 13, 'achievements' => 11, 'challenges' => 4], $this->counts($t));
        SettingsService::flushCache();
        $this->assertSame('Coins', (new SettingsService(self::db($t)))->get('xp_plural'), 'the admin\'s setting is kept');
        SettingsService::flushCache();
    }

    // ------------------------------------------------------------ new Cloud tenants

    public function testANewTenantIsMarkedInCoresTransactionAndSeededByTheWorker(): void
    {
        $t = self::freshTenant();
        $this->assertTrue($this->createTenantInCore($t));
        $this->assertSame('pending', $this->marker($t));
        $this->assertSame(['rules' => 0, 'levels' => 0, 'badges' => 0, 'achievements' => 0, 'challenges' => 0], $this->counts($t), 'nothing seeded inside core\'s transaction');
        $before = $this->counts(self::A);
        $out = DefaultsBootstrap::processPending(self::db(null));
        $this->assertGreaterThanOrEqual(1, $out['created']);
        $this->assertSame(['rules' => 7, 'levels' => 8, 'badges' => 13, 'achievements' => 11, 'challenges' => 4], $this->counts($t), 'a tenant without levels gets the whole 8-level ladder');
        $this->assertStringStartsWith('done:1:', (string)$this->marker($t));
        $this->assertSame($before, $this->counts(self::A), 'another tenant is untouched');
        $this->assertNoLearnerData($t);
        // A repeated event and another worker pass create nothing more.
        $this->assertFalse($this->createTenantInCore($t), 'the tenant now has data: no new marker');
        DefaultsBootstrap::processPending(self::db(null));
        $this->assertSame(['rules' => 7, 'levels' => 8, 'badges' => 13, 'achievements' => 11, 'challenges' => 4], $this->counts($t));
    }

    public function testRolledBackTenantCreationLeavesNoMarkerAndInvalidIdsAreIgnored(): void
    {
        $t = self::freshTenant();
        $this->assertTrue($this->createTenantInCore($t, false), 'marked inside the transaction');
        $this->assertNull($this->marker($t), 'core rolled the tenant back: the marker went with it');
        foreach ([0, -3, '0', 'x', null, '7a'] as $bad) {
            $this->assertFalse(TenantDefaultsListener::onTenantCreated(['tenantId' => $bad], self::db(null)));
        }
        $this->assertSame(0, $this->rows('settings', 'tenant_id = 0'), 'tenant 0 is never written');
        $this->assertFalse(TenantDefaultsListener::onTenantCreated('not an event', self::db(null)));
    }

    public function testExistingTenantsWithoutAMarkerAreNeverSeeded(): void
    {
        $empty = self::freshTenant();      // an existing tenant with an empty catalogue
        $this->assertSame('none', (new DefaultDataSeeder(self::db($empty)))->run()['state']);
        DefaultsBootstrap::processPending(self::db(null));
        $this->assertSame(['rules' => 0, 'levels' => 0, 'badges' => 0, 'achievements' => 0, 'challenges' => 0], $this->counts($empty));
        $this->assertNull($this->marker($empty));
        // A tenant that already has data when core.tenant.created fires is not marked either.
        $used = self::freshTenant();
        $this->newBadge($used, 'Existing badge');
        $this->assertFalse($this->createTenantInCore($used));
        $this->assertNull($this->marker($used));
    }

    // ------------------------------------------------------------ transactions, retries, concurrency

    public function testAFailureRollsBackEverythingAndFiveFailuresStopAutomaticRetries(): void
    {
        $t = self::freshTenant();
        $this->createTenantInCore($t);
        $failAfter = static function (string $key) {
            if ($key === 'B5') {
                throw new \RuntimeException('injected failure');
            }
        };
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $result = (new DefaultDataSeeder(self::db($t), $failAfter))->run();
            $this->assertSame($attempt < 5 ? 'retry' : 'failed_now', $result['state']);
            $this->assertSame(['rules' => 0, 'levels' => 0, 'badges' => 0, 'achievements' => 0, 'challenges' => 0], $this->counts($t), 'attempt ' . $attempt . ': nothing half-created');
            $this->assertSame(0, $this->rows('audit_log', self::where($t)), 'no audit row survives a rollback');
        }
        $this->assertMatchesRegularExpression('/^failed:5:/', (string)$this->marker($t));
        $this->assertSame('failed', (new DefaultDataSeeder(self::db($t)))->run()['state'], 'no sixth automatic attempt');
        $this->assertSame(0, DefaultsBootstrap::processPending(self::db(null))['created']);
        $status = DefaultsBootstrap::status(self::db($t));
        $this->assertSame('failed', $status['state']);
        $this->assertStringContainsString('tools/defaults.php retry --tenant=' . $t . ' --confirm', (string)$status['message'], 'visible to administrators, with the way out');
        // Explicit administrative retry.
        $refused = (new DefaultsCommand(self::db($t)))->run('retry', false);
        $this->assertSame(3, $refused['exit'], 'retry needs --confirm');
        $this->assertSame(0, $this->counts($t)['rules']);
        $retry = (new DefaultsCommand(self::db($t)))->run('retry', true);
        $this->assertSame(0, $retry['exit'], json_encode($retry));
        $this->assertSame(['rules' => 7, 'levels' => 8, 'badges' => 13, 'achievements' => 11, 'challenges' => 4], $this->counts($t));
        $this->assertSame('done', DefaultsBootstrap::status(self::db($t))['state']);
        $this->assertNull(DefaultsBootstrap::status(self::db($t))['message']);
    }

    public function testATransientFailureIsRetriedByTheNextWorkerPass(): void
    {
        $t = self::freshTenant();
        $this->createTenantInCore($t);
        $once = static function (string $key) {
            if ($key === 'A3') {
                throw new \RuntimeException('transient');
            }
        };
        $this->assertSame('retry', (new DefaultDataSeeder(self::db($t), $once))->run()['state']);
        $this->assertSame('pending:1', $this->marker($t));
        $this->assertSame('pending', DefaultsBootstrap::status(self::db($t))['state']);
        DefaultsBootstrap::processPending(self::db(null));
        $this->assertSame(7, $this->counts($t)['rules']);
    }

    public function testConcurrentWorkersSeedAScopeOnce(): void
    {
        $t = self::freshTenant();
        $this->createTenantInCore($t);
        $results = $this->runConcurrently(null, array_fill(0, 4, ['type' => 'defaults_process']));
        $created = 0;
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
            $created += $r['created'];
        }
        $this->assertSame(1, $created, 'exactly one worker created the defaults');
        $this->assertSame(['rules' => 7, 'levels' => 8, 'badges' => 13, 'achievements' => 11, 'challenges' => 4], $this->counts($t));
    }

    public function testOneUnusableScopeDoesNotStopTheWorkerPass(): void
    {
        // A corrupt marker row (tenant 0 can never be a scope) must not block the other pending scopes.
        $raw = new \Plugin\Gamification\Tests\Support\FormaDriverDatabase(self::$connection);
        $this->assertNull($raw->exec("INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) VALUES (0, '_defaults_seed', 'pending')"));
        try {
            $t = self::freshTenant();
            $this->createTenantInCore($t);
            $out = DefaultsBootstrap::processPending(self::db(null));
            $this->assertGreaterThanOrEqual(1, $out['deferred'], 'the unusable scope is reported, not seeded');
            $this->assertGreaterThanOrEqual(1, $out['created']);
            $this->assertSame(7, $this->counts($t)['rules']);
            $this->assertSame(0, $this->rows('rules', 'tenant_id = 0'), 'nothing is ever written for tenant 0');
        } finally {
            $raw->exec("DELETE FROM learning_gamification_settings WHERE tenant_id = 0 AND setting_key = '_defaults_seed'");
        }
    }

    public function testAWorkerKilledMidSeedLeavesNothingAndTheNextWorkerRecovers(): void
    {
        $t = self::freshTenant();
        $this->createTenantInCore($t);
        $results = $this->runConcurrently($t, [['type' => 'defaults_crash', 'after' => 20]]);
        $this->assertFalse($results[0]['ok'] ?? false, 'the worker died');
        $this->assertSame(['rules' => 0, 'levels' => 0, 'badges' => 0, 'achievements' => 0, 'challenges' => 0], $this->counts($t), 'the server rolled the killed transaction back');
        $this->assertSame('pending', $this->marker($t), 'still owed (not consumed, not counted)');
        DefaultsBootstrap::processPending(self::db(null));
        $this->assertSame(7, $this->counts($t)['rules']);
    }

    public function testAPendingScopeThatHoldsDataIsSkippedNotMerged(): void
    {
        $t = self::freshTenant();
        $this->createTenantInCore($t);
        $this->newBadge($t, 'Created meanwhile');
        $result = (new DefaultDataSeeder(self::db($t)))->run();
        $this->assertSame('skipped_populated', $result['state']);
        $this->assertStringStartsWith('skipped:populated:', (string)$this->marker($t));
        $this->assertSame(['rules' => 0, 'levels' => 0, 'badges' => 1, 'achievements' => 0, 'challenges' => 0], $this->counts($t), 'custom data preserved, nothing added');
    }

    // ------------------------------------------------------------ manual command

    public function testTheManualCommandSeedsOnlyAnEmptyScopeWithConfirmation(): void
    {
        $t = self::freshTenant();
        $preview = (new DefaultsCommand(self::db($t)))->run('preview', false);
        $this->assertSame(0, $preview['exit']);
        $this->assertTrue($preview['lines'][0]['eligible']);
        $this->assertCount(13, $preview['lines'][0]['would_create']['badges']);
        $this->assertSame(['rules' => 0, 'levels' => 0, 'badges' => 0, 'achievements' => 0, 'challenges' => 0], $this->counts($t), 'preview changes nothing');
        $this->assertSame(3, (new DefaultsCommand(self::db($t)))->run('seed', false)['exit'], 'no --confirm, no change');
        $this->assertNull($this->marker($t));
        $seed = (new DefaultsCommand(self::db($t)))->run('seed', true);
        $this->assertSame(0, $seed['exit'], json_encode($seed));
        $this->assertSame(['rules' => 7, 'levels' => 8, 'badges' => 13, 'achievements' => 11, 'challenges' => 4], $this->counts($t));
        $again = (new DefaultsCommand(self::db($t)))->run('seed', true);
        $this->assertSame(0, $again['exit']);
        $this->assertSame('refused', $again['lines'][0]['result'] === 'already_done' ? 'refused' : 'x', 'idempotent: already done');
        $this->assertSame(7, $this->counts($t)['rules']);

        // A scope holding any Gamification data is refused, catalogue or learner activity alike, and nothing changes.
        $withRule = self::freshTenant();
        $this->newBadge($withRule, 'Custom');
        $activity = self::freshTenant();
        self::db($activity)->insert('streak_log', ['user_id' => \Plugin\Gamification\Infrastructure\SqlValue::int(self::learner($activity)), 'activity_date' => \Plugin\Gamification\Infrastructure\SqlValue::date('2026-10-01'), 'qualifying_event' => \Plugin\Gamification\Infrastructure\SqlValue::string('lo.completed'), 'categories' => \Plugin\Gamification\Infrastructure\SqlValue::int(1)]);
        foreach ([$withRule, $activity] as $scope) {
            $before = $this->counts($scope);
            $refused = (new DefaultsCommand(self::db($scope)))->run('seed', true);
            $this->assertSame(3, $refused['exit']);
            $this->assertNotSame([], $refused['lines'][0]['holds_data']);
            $this->assertSame($before, $this->counts($scope));
            $this->assertNull($this->marker($scope));
        }
        $this->assertSame(3, (new DefaultsCommand(self::db(self::freshTenant())))->run('retry', true)['exit'], 'nothing to retry');
    }

    // ------------------------------------------------------------ catalogue, behaviour, isolation

    public function testTheExactApprovedCatalogueIsCreated(): void
    {
        $t = self::freshTenant();
        $this->createTenantInCore($t);
        DefaultsBootstrap::processPending(self::db(null));
        $db = self::db($t);
        $rules = $db->select('SELECT name, trigger_event, actions_json, frequency, status, conditions_json FROM {rules} WHERE {tenant} ORDER BY id');
        $this->assertSame([
            ['Daily Sign-In', 'user.login', 5, 'once_per_day', 'active'], ['Course Completed', 'course.completed', 100, 'once_per_course', 'active'],
            ['Learning Object Completed', 'lo.completed', 10, 'once_per_source', 'active'], ['Course Test Passed', 'test.passed', 50, 'once_per_source', 'active'],
            ['Perfect Course Test', 'test.passed', 25, 'once_per_source', 'active'], ['Certificate Earned', 'certificate.earned', 75, 'repeatable', 'active'],
            ['Competency Earned', 'competency.earned', 50, 'once_per_source', 'disabled'],
        ], array_map(static fn($r) => [$r['name'], $r['trigger_event'], (int)json_decode((string)$r['actions_json'], true)['xp'], $r['frequency'], $r['status']], $rules));
        $this->assertStringContainsString('"score"', (string)$rules[4]['conditions_json']);
        $this->assertSame([['Beginner', 0], ['Explorer', 500], ['Achiever', 1500], ['Expert', 3500], ['Master', 7500], ['Mentor', 12000], ['Champion', 18000], ['Luminary', 25000]],
            array_map(static fn($r) => [$r['name'], (int)$r['min_xp']], $db->select('SELECT name, min_xp FROM {levels} WHERE {tenant} ORDER BY min_xp')));
        $badges = $db->select('SELECT name, category, rarity, xp_reward, max_obtainable, criteria_type, icon FROM {badges} WHERE {tenant} ORDER BY id');
        $this->assertSame(array_values(array_map(static fn($b) => [$b['name'], $b['category'], $b['rarity'], (int)$b['xp_reward'], (int)$b['max_obtainable'], 'manual', $b['icon']], DefaultCatalogue::BADGES)),
            array_map(static fn($r) => [$r['name'], $r['category'], $r['rarity'], (int)$r['xp_reward'], (int)$r['max_obtainable'], $r['criteria_type'], $r['icon']], $badges));
        $achievements = $db->select('SELECT a.name, a.progress_type, a.target, a.scope_ref, a.xp_reward, b.name AS badge FROM {achievements} a LEFT JOIN {badges} b ON b.id = a.badge_id AND {tenant:b} WHERE {tenant:a} ORDER BY a.id');
        $this->assertSame([
            ['First Course Completed', 'course_completion', 1, 50, 'First Steps'], ['Course Finisher', 'course_completion', 5, 150, 'Course Finisher'],
            ['Dedicated Learner', 'course_completion', 15, 400, 'Dedicated Learner'], ['Knowledge Builder', 'lo_completion', 25, 100, 'Knowledge Builder'],
            ['Assessment Ace', 'quiz_passed', 5, 150, 'Assessment Ace'], ['Flawless Performance', 'perfect_quiz', 1, 100, 'Flawless'],
            ['Certified Professional', 'certificate_earned', 3, 200, 'Certified Professional'], ['One-Week Streak', 'learning_streak', 7, 100, 'Consistent Learner'],
            ['One-Month Streak', 'learning_streak', 30, 400, 'Unstoppable'], ['Rising Star', 'level_reached', 1, 0, 'Rising Star'], ['Badge Collector', 'badge_earned', 5, 150, null],
        ], array_map(static fn($r) => [$r['name'], $r['progress_type'], (int)$r['target'], (int)$r['xp_reward'], $r['badge']], $achievements));
        $level3 = (int)$db->scalar('SELECT id FROM {levels} WHERE {tenant} AND name = :n', ['n' => 'Achiever']);
        $this->assertSame('level:' . $level3, $achievements[9]['scope_ref'], 'Rising Star targets this tenant\'s Achiever level');
        $this->assertSame('any', $achievements[4]['scope_ref']);
        $challenges = $db->select('SELECT title, challenge_type, trigger_event, target, max_winners, reward_xp, status, participation, start_at, end_at FROM {challenges} WHERE {tenant} ORDER BY id');
        $this->assertSame([
            ['Monthly Course Sprint', 'milestone', 'course.completed', 3, 0, 150], ['Seven-Day Learning Streak', 'streak', 'lo.completed', 7, 0, 100],
            ['Assessment Excellence', 'score', 'test.passed', 3, 0, 150], ['First to Certify', 'first_to_complete', 'certificate.earned', 1, 10, 200],
        ], array_map(static fn($r) => [$r['title'], $r['challenge_type'], $r['trigger_event'], (int)$r['target'], (int)$r['max_winners'], (int)$r['reward_xp']], $challenges));
        foreach ($challenges as $i => $c) {
            $this->assertSame('disabled', $c['status']);
            $this->assertSame('open', $c['participation']);
            $days = (new \DateTimeImmutable(substr((string)$c['start_at'], 0, 10)))->diff(new \DateTimeImmutable(substr((string)$c['end_at'], 0, 10)))->days;
            $this->assertSame(array_values(DefaultCatalogue::CHALLENGES)[$i]['days'], $days);
        }
        // Every seeded row and every cross-reference stays in the tenant.
        $this->assertSame(0, (int)$db->selectAcrossTenants('SELECT COUNT(*) AS n FROM {achievements} a JOIN {badges} b ON b.id = a.badge_id WHERE a.tenant_id = ' . $t . ' AND (b.tenant_id IS NULL OR b.tenant_id <> ' . $t . ')')[0]['n']);
        $this->assertSame(8 + 7 + 13 + 11 + 4, $this->rows('audit_log', self::where($t) . ' AND reason = :r', ['r' => 'Default configuration']), 'one audit row per record');
        $this->assertNoLearnerData($t);
    }

    public function testSeededRulesAndAchievementsWorkAndDisabledChallengesStayInert(): void
    {
        $t = self::freshTenant();
        $this->createTenantInCore($t);
        DefaultsBootstrap::processPending(self::db($t)->withScope(TenantScope::forTenant(null)));
        $db = self::db($t);
        $u = self::learner($t);
        $course = 880000 + $t;
        self::sql("INSERT INTO learning_course (idCourse, name) VALUES ($course, 'Seed course')");
        self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, status, waiting) VALUES ($u, $course, 3, 2, 0)");
        $at = new \DateTimeImmutable('2026-10-19 10:00:00', new \DateTimeZone('UTC'));
        $event = NormalizedEvent::create('course.completed', $u, $at, ['course_id' => $course], 'completed:20261019100000');
        (new RuleEngine($db))->handle($event);
        $this->assertSame(100, (int)$db->scalar('SELECT SUM(applied_amount) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $u]), 'R2 Course Completed');
        (new ChallengeEngine($db))->onEvent($event);
        $this->assertSame(0, $this->rows('challenge_progress', self::where($t)) + $this->rows('challenge_participants', self::where($t)), 'disabled challenges never count');
        $unlocked = (new AchievementEvaluator($db))->evaluate($u, $at);
        $this->assertCount(1, $unlocked, 'A1 First Course Completed');
        $this->assertSame(1, $this->rows('user_badges', self::where($t) . ' AND user_id = ' . $u), 'B1 First Steps through A1');
        $this->assertSame(150, (int)$db->scalar('SELECT SUM(applied_amount) AS n FROM {xp_ledger} WHERE {tenant} AND user_id = :u', ['u' => $u]), '100 + A1 50; the badge pays 0');
        // Badge earning text: achievement-earned badges name the achievement; manual ones stay manual.
        $catalog = new BadgeCatalogService($db, new BadgeArtworkStorage(sys_get_temp_dir(), $t));
        $byName = array_column($catalog->catalog(), null, 'name');
        $this->assertSame('Earned by unlocking "First Course Completed"', $catalog->criteriaText($byName['First Steps']));
        $this->assertSame('Earned by unlocking "One-Month Streak"', $catalog->criteriaText($byName['Unstoppable']));
        $this->assertSame('Awarded manually by an administrator', $catalog->criteriaText($byName['Team Mentor']));
    }

    public function testEnterpriseAndOtherTenantsAreIsolated(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $enterpriseBefore = $this->counts(null);
        $this->createTenantInCore($a);
        DefaultsBootstrap::processPending(self::db(null));
        $this->assertSame(7, $this->counts($a)['rules']);
        $this->assertSame(['rules' => 0, 'levels' => 0, 'badges' => 0, 'achievements' => 0, 'challenges' => 0], $this->counts($b));
        $this->assertSame($enterpriseBefore, $this->counts(null), 'Enterprise is untouched by a tenant\'s defaults');
        $this->assertSame(0, (new BadgeCatalogService(self::db($b), new BadgeArtworkStorage(sys_get_temp_dir(), $b)))->catalog() === [] ? 0 : 1, 'B sees none of A\'s badges');
    }
}
