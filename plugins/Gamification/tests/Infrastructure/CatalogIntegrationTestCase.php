<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Tests\Support\Tangerine365DriverDatabase;
use Plugin\Gamification\Tests\Support\SchemaSetup;
use Plugin\Gamification\Tests\Support\SqlFile;
use Plugin\Gamification\Tests\Support\TestConnection;

/**
 * Shared fixture for the M5 catalog suites (levels, badges, achievements,
 * grants) on a real server through Tangerine365's driver: the real install.sql,
 * and core_user with Enterprise users 1-99, Tenant A (6001) users
 * 1000-1999, Tenant B (6002) users 2000-2999. Every test works in its own
 * tenant (freshTenant()) or with its own learners, so tests are independent.
 */
abstract class CatalogIntegrationTestCase extends TestCase
{
    protected const A = 6001;
    protected const B = 6002;
    protected const ADMIN = 1;

    protected static ?TestConnection $connection = null;
    protected static Tangerine365DriverDatabase $raw;
    private static int $nextTenant = 7000;

    abstract protected static function open(): ?TestConnection;

    abstract protected static function label(): string;

    public static function setUpBeforeClass(): void
    {
        self::$connection = static::open();
        // Every class gets its own database (and core_user fixture for tenants 7000-7099),
        // so the tenant counter restarts per class instead of running out across suites.
        self::$nextTenant = 7000;
        if (!self::$connection) {
            return;
        }
        self::$raw = new Tangerine365DriverDatabase(self::$connection);
        SchemaSetup::install(self::$connection);
        self::$raw->exec('CREATE TABLE core_user (idst INT NOT NULL PRIMARY KEY, tenant_id INT NULL)');
        $rows = [];
        foreach ([[1, 99, 'NULL'], [1000, 1999, (string)self::A], [2000, 2999, (string)self::B]] as [$from, $to, $tenant]) {
            for ($id = $from; $id <= $to; $id++) {
                $rows[] = "($id, $tenant)";
            }
        }
        // Tenants 7000+ (freshTenant()) get users <tenant> * 10 + 1 .. + 9.
        for ($t = 7000; $t < 7100; $t++) {
            for ($i = 1; $i <= 9; $i++) {
                $rows[] = '(' . ($t * 10 + $i) . ', ' . $t . ')';
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            self::$raw->exec('INSERT INTO core_user (idst, tenant_id) VALUES ' . implode(', ', $chunk));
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
        // Settings are cached per tenant id for a request; every class has its own database, so a tenant id
        // reused from an earlier class must not see that class's settings (or skip their first-read initialisation).
        SettingsService::flushCache();
    }

    protected static function db(?int $tenant): Db
    {
        return new Db(self::$connection->driver, Db::driverOf(self::$connection->driver), TenantScope::forTenant($tenant));
    }

    /** A tenant no other test uses (learners: tenant * 10 + 1 .. 9). */
    protected static function freshTenant(): int
    {
        if (self::$nextTenant >= 7100) {
            throw new \LogicException('Out of fixture tenants (7000-7099): a test class uses more than 100.');
        }
        return self::$nextTenant++;
    }

    protected static function learner(int $tenant, int $i = 1): int
    {
        return $tenant * 10 + $i;
    }

    protected function award(?int $tenant, int $user, int $amount): void
    {
        (new RewardEngine(self::db($tenant)))->award(RewardRequest::automaticAward($user, $amount, IdempotencyKey::forEvent('course.completed', $user, 'rule', 'ref:' . bin2hex(random_bytes(6)), 1)));
    }

    protected function rows(string $table, string $where = '1 = 1', array $params = []): int
    {
        return (int)self::db(null)->selectAcrossTenants('SELECT COUNT(*) AS n FROM {' . $table . '} WHERE ' . $where, $params)[0]['n'];
    }

    /** Runs $work and returns the CatalogException it must throw. */
    protected function refused(callable $work, int $status = CatalogException::INVALID): CatalogException
    {
        try {
            $work();
        } catch (CatalogException $e) {
            $this->assertSame($status, $e->status(), 'status for: ' . $e->getMessage());
            return $e;
        }
        $this->fail('expected a CatalogException (' . $status . ')');
    }

    /**
     * Runs grant operations in parallel processes (tests/Support/grant-worker.php)
     * whose transactions overlap; returns each worker's decoded result.
     */
    protected function runConcurrently(?int $tenant, array $operations): array
    {
        $start = sprintf('%.3f', microtime(true) + 2.0);
        $procs = [];
        foreach ($operations as $i => $op) {
            $cmd = [PHP_BINARY, dirname(__DIR__) . '/Support/grant-worker.php', self::$connection->kind, self::$connection->name, $tenant === null ? 'enterprise' : (string)$tenant, $start, json_encode($op)];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $procs[$i] = [$proc, $pipes];
        }
        $results = [];
        foreach ($procs as $i => [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
            $decoded = json_decode(trim((string)$out), true);
            $results[$i] = is_array($decoded) ? $decoded : ['ok' => false, 'error' => trim($out . ' ' . $err)];
        }
        return $results;
    }

    /** Ledger fingerprint of a tenant: [rows, SUM(applied), SUM(xp_total), SUM(xp_earned_total)]. */
    protected function xpFingerprint(?int $tenant): array
    {
        $db = self::db($tenant);
        return [
            (int)$db->scalar('SELECT COUNT(*) AS n FROM {xp_ledger} WHERE {tenant}'),
            (int)$db->scalar('SELECT COALESCE(SUM(applied_amount), 0) AS n FROM {xp_ledger} WHERE {tenant}'),
            (int)$db->scalar('SELECT COALESCE(SUM(xp_total), 0) AS n FROM {user_state} WHERE {tenant}'),
            (int)$db->scalar('SELECT COALESCE(SUM(xp_earned_total), 0) AS n FROM {user_state} WHERE {tenant}'),
        ];
    }
}
