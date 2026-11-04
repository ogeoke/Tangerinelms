<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Installer invariant: no Gamification controller, repository, service,
 * listener, scheduled process or learner page may operate when the database
 * schema has not been verified for this plugin version.
 *
 * Enforced structurally: runtime code reaches the database only through
 * Db::current(), which asks SchemaGuard first; only the installer / guard
 * touch Tangerine365's raw connection; the controllers check the guard before
 * anything else reads data. (Behaviour of the guard itself:
 * SchemaUpgradeTestCase::testTheRuntimeGuardOnlyAcceptsAVerifiedSchemaOfThisVersion.)
 */
final class SchemaGuardArchitectureTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return array<string, string> relative path => source without comments */
    private static function sources(): array
    {
        $out = [];
        foreach (['src', 'Features'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() === 'php') {
                    $out[substr($file->getPathname(), strlen(self::root()) + 1)] = self::strip((string)file_get_contents($file->getPathname()));
                }
            }
        }
        foreach (['Plugin.php', 'Event.php', 'Gamification.php'] as $file) {
            $out[$file] = self::strip((string)file_get_contents(self::root() . '/' . $file));
        }
        ksort($out);
        return $out;
    }

    private static function strip(string $code): string
    {
        $out = '';
        foreach (token_get_all($code) as $t) {
            $out .= is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t;
        }
        return $out;
    }

    public function testDbCurrentRefusesAnUnverifiedSchemaBeforeReturning(): void
    {
        $code = self::sources()['src/Infrastructure/Db.php'];
        $this->assertSame(1, preg_match('/public static function current\(\): self\s*\{(.*?)\n    \}/s', $code, $m));
        $body = $m[1];
        $guard = strpos($body, 'SchemaGuard::assertReady(');
        $this->assertNotFalse($guard, 'Db::current() checks the schema');
        $this->assertLessThan(strpos($body, 'return new self'), $guard, 'before handing out a Db');
    }

    public function testRuntimeCodeReachesTheDatabaseOnlyThroughDbCurrent(): void
    {
        $raw = ['src/Infrastructure/Db.php', 'src/Install/SchemaInstaller.php', 'src/Install/SchemaGuard.php'];
        foreach (self::sources() as $path => $code) {
            $this->assertDoesNotMatchRegularExpression('/\bsql_(query|fetch_\w+|insert_id)\s*\(|\$GLOBALS\[.dbConn/', $code, "$path: no Tangerine365 query helpers");
            if (!in_array($path, $raw, true)) {
                $this->assertStringNotContainsString('DbConn::getInstance', $code, "$path: no raw LMS connection");
            }
            if ($path !== 'src/Infrastructure/Db.php') {
                $this->assertDoesNotMatchRegularExpression('/new\s+(\\\\?Plugin\\\\Gamification\\\\Infrastructure\\\\)?Db\s*\(/', $code, "$path: Db is obtained from Db::current()");
            }
        }
    }

    public function testControllersCheckTheGuardBeforeReadingData(): void
    {
        foreach ([
            'Features/appCore/controllers/GamificationAdmController.php' => 'TenantScope::current()',
            'Features/appLms/controllers/GamificationLmsController.php' => 'SettingsService::current()',
        ] as $path => $firstDataAccess) {
            $code = self::sources()[$path];
            $this->assertSame(1, preg_match('/public function init\(\)\s*\{(.*?)\n    \}/s', $code, $m), $path);
            $guard = strpos($m[1], 'SchemaGuard::readyForLms()');
            $this->assertNotFalse($guard, "$path checks the schema in init()");
            $this->assertLessThan(strpos($m[1], $firstDataAccess), $guard, "$path: before $firstDataAccess");
        }
    }

    public function testActivationAndInstallationVerifyTheSchema(): void
    {
        $plugin = self::sources()['Plugin.php'];
        foreach (['install', 'update', 'activate'] as $method) {
            $this->assertSame(1, preg_match('/public static function ' . $method . '\(\)\s*\{(.*?)\n    \}/s', $plugin, $m), $method);
            $this->assertMatchesRegularExpression('/applySchema\(|->verify\(\)/', $m[1], "$method verifies the schema");
            $this->assertMatchesRegularExpression('/return false|return self::applySchema\(/', $m[1], "$method reports failure to the Plugin Manager");
        }
    }
}
