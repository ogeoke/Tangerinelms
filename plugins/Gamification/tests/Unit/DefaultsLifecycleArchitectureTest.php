<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Where the default configuration (DefaultDataSeeder) may be owed and
 * created, checked on the source (Docs/gamification-default-seeder-proposal.md):
 *
 *  - Plugin::install() decides "first installation" BEFORE the schema runs;
 *    Plugin::update() never touches the defaults;
 *  - a pending marker is only created by the first installation, the
 *    core.tenant.created listener and the explicit CLI command;
 *  - the seeder runs only from install/activate, the event worker and the
 *    CLI - never from a page request (the admin pages read the status);
 *  - the listener writes the marker only: no transaction, no seeding;
 *  - Tangerine365's admin UI and REST API both create tenants through
 *    TenantHelper::createTenant(), which raises core.tenant.created inside
 *    its transaction, before the commit (read-only check of core).
 */
final class DefaultsLifecycleArchitectureTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 4);
    }

    /** A file without its comments (commented-out code and prose are not code). */
    private static function code(string $relative): string
    {
        return (string)preg_replace(['#^[ \t]*/\*.*?\*/#ms', '#^[ \t]*//.*$#m'], '', (string)file_get_contents(self::root() . '/' . $relative));
    }

    /** The body of a function / method, from its signature to the next declaration at the same or lower indentation. */
    private static function body(string $code, string $name): string
    {
        self::assertSame(1, preg_match('/^([ \t]*)(?:(?:public|private|protected|static|final)\s+)*function\s+&?' . preg_quote($name, '/') . '\s*\(/m', $code, $m, PREG_OFFSET_CAPTURE), "function $name exists");
        $start = $m[0][1];
        $indent = strlen($m[1][0]);
        if (preg_match('/^[ \t]{0,' . $indent . '}(?:(?:public|private|protected|static|final)\s+)*function\s/m', $code, $n, PREG_OFFSET_CAPTURE, $start + strlen($m[0][0]))) {
            return substr($code, $start, $n[0][1] - $start);
        }
        return substr($code, $start);
    }

    /** Plugin PHP files (relative paths) that contain $needle, tests and vendor excluded. */
    private static function filesUsing(string $needle): array
    {
        $plugin = self::root() . '/plugins/Gamification';
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($plugin, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = substr($file->getPathname(), strlen($plugin) + 1);
            if ($file->getExtension() !== 'php' || str_starts_with($path, 'tests/')) {
                continue;
            }
            if (str_contains((string)preg_replace('#^[ \t]*(//|\*|/\*).*$#m', '', (string)file_get_contents($file->getPathname())), $needle)) {
                $out[] = $path;
            }
        }
        sort($out);
        return $out;
    }

    public function testInstallDecidesFirstInstallationBeforeTheSchemaAndUpdateNeverSeeds(): void
    {
        $plugin = self::code('plugins/Gamification/Plugin.php');
        $install = self::body($plugin, 'install');
        $first = strpos($install, 'isFirstInstallation()');
        $schema = strpos($install, "applySchema('install')");
        $seed = strpos($install, 'DefaultsBootstrap::onFirstInstallation(');
        $this->assertNotFalse($first);
        $this->assertNotFalse($schema);
        $this->assertNotFalse($seed);
        $this->assertLessThan($schema, $first, 'decided before the schema creates tables');
        $this->assertLessThan($seed, $schema);
        $this->assertMatchesRegularExpression('/\$first\s*\?\s*\\\\Plugin\\\\Gamification\\\\Install\\\\DefaultsBootstrap::onFirstInstallation\(/', $install, 'only when first');
        $this->assertMatchesRegularExpression('/catch \(\\\\Throwable \$e\) \{\s*\$first = false;/', $install, 'unknown means not first');

        $update = self::body($plugin, 'update');
        $this->assertDoesNotMatchRegularExpression('/Defaults|Seeder|defaults\(/', $update, 'updates and upgrades never seed');
        $this->assertStringContainsString("applySchema('update')", $update);
        $this->assertDoesNotMatchRegularExpression('/Defaults|Seeder/', self::body($plugin, 'applySchema'));
        $this->assertStringContainsString('DefaultsBootstrap::onExistingInstallation(', self::body($plugin, 'activate'), 'activate completes a pending marker or initialises kept, empty tables');
        $this->assertStringNotContainsString('onFirstInstallation', self::body($plugin, 'activate'));
    }

    public function testPendingMarkersAndSeedingHaveOnlyTheApprovedEntryPoints(): void
    {
        $this->assertSame(['Plugin.php'], self::filesUsing('::onFirstInstallation('), 'first installation only from Plugin::install()');
        $this->assertSame(['src/Install/DefaultsBootstrap.php', 'src/Install/DefaultsCommand.php', 'src/Install/TenantDefaultsListener.php'], self::filesUsing('->createPending('));
        $this->assertSame(['src/Install/DefaultsBootstrap.php', 'src/Install/DefaultsCommand.php', 'src/Install/TenantDefaultsListener.php'], self::filesUsing('new DefaultDataSeeder('));
        $this->assertSame(['tools/process-events.php'], self::filesUsing('DefaultsBootstrap::processPending('), 'the event worker');
        $this->assertSame(['Plugin.php'], self::filesUsing('DefaultsBootstrap::onExistingInstallation('));
        $this->assertSame(['tools/defaults.php'], self::filesUsing('new DefaultsCommand('));
        // Explicit initialisation of an existing installation (--allow-activity): the CLI only, never implicitly.
        $this->assertSame(['src/Install/DefaultsBootstrap.php', 'src/Install/DefaultsCommand.php'], self::filesUsing('->runExplicit('));
        $this->assertSame(['src/Install/DefaultDataSeeder.php', 'src/Install/DefaultsBootstrap.php', 'src/Install/DefaultsCommand.php'], self::filesUsing('->activityBlockers('));
        $this->assertSame(['tools/defaults.php'], self::filesUsing("'--allow-activity'"));
        foreach (['Plugin.php', 'Event.php', 'tools/process-events.php', 'src/Install/TenantDefaultsListener.php'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/runExplicit|activityBlockers|allow.?activity/i', self::code('plugins/Gamification/' . $file), "$file never initialises an existing installation");
        }
        $this->assertSame(1, preg_match("/->run\\(\\\$command, !empty\\(\\\$opts\\['confirm'\\]\\), !empty\\(\\\$opts\\['allow_activity'\\]\\)\\)/", self::code('plugins/Gamification/tools/defaults.php')), 'only an explicit command-line flag enables it');
        foreach (self::filesUsing('DefaultsBootstrap::') as $file) {
            if (str_starts_with($file, 'Features/')) {
                $this->assertDoesNotMatchRegularExpression('/DefaultsBootstrap::(?!status\()/', self::code('plugins/Gamification/' . $file), "$file only reads the status");
            }
        }
    }

    public function testTheTenantListenerOnlyWritesTheMarkerInsideCoresTransaction(): void
    {
        $listener = self::code('plugins/Gamification/src/Install/TenantDefaultsListener.php');
        $this->assertStringNotContainsString('->transaction(', $listener, 'no transaction of its own');
        $this->assertStringNotContainsString('->run(', $listener, 'no seeding in core\'s transaction');
        $this->assertStringNotContainsString('DefaultsBootstrap', $listener);
        $this->assertSame(1, substr_count($listener, '->createPending('));
        $this->assertMatchesRegularExpression('/catch \(\\\\Throwable \$e\)/', $listener, 'never throws into tenant creation');
        $this->assertMatchesRegularExpression("/Events::listen\\('core\\.tenant\\.created',\\s*static function \\(\\\$event\\): void \\{\\s*\\\\Plugin\\\\Gamification\\\\Install\\\\TenantDefaultsListener::onTenantCreated\\(\\\$event\\);/",
            self::code('plugins/Gamification/Event.php'));
    }

    public function testTangerine365AdminAndApiCreateTenantsThroughTheTransactionThatRaisesTheEvent(): void
    {
        $helper = self::code('multitenancy/TenantHelper.php');
        $create = self::body($helper, 'createTenant');
        $begin = strpos($create, 'TransactionManager::beginTransaction(');
        $event = strpos($create, "Events::trigger('core.tenant.created'");
        $commit = strpos($create, 'TransactionManager::commit(');
        $this->assertNotFalse($begin);
        $this->assertNotFalse($event);
        $this->assertNotFalse($commit);
        $this->assertLessThan($event, $begin);
        $this->assertLessThan($commit, $event, 'raised before the commit: the marker commits or rolls back with the tenant');
        $this->assertMatchesRegularExpression("/'tenantId'\s*=>\s*\\\$orgId/", substr($create, $event, 200));
        $this->assertStringContainsString('TransactionManager::rollback(', $create);

        $this->assertStringContainsString('self::createTenant(', self::body($helper, 'createTenantViaApi'));
        $this->assertStringContainsString('TenantHelper::createTenantViaApi(', self::body(self::code('api/lib/api.tenant.php'), 'createTenant'), 'REST API path');
        $this->assertStringContainsString('TenantHelper::createTenant(', self::code('appCore/controllers/HomepageAdmController.php'), 'admin UI path');
    }
}
