<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\TenantRegistry;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Infrastructure\TenantScopeException;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Streaks\StreakSummary;

/**
 * Streak Tracking S3: the command-line tenant selection
 * (TenantScope::forCommandLine) and the safety rules of tools/streaks.php.
 */
final class StreakRebuildCommandTest extends TestCase
{
    private static function registry(bool $cloud, array $tenants): TenantRegistry
    {
        return new class ($cloud, $tenants) implements TenantRegistry {
            public array $asked = [];

            public function __construct(private bool $cloud, private array $tenants)
            {
            }

            public function isCloudInstance(): bool
            {
                return $this->cloud;
            }

            public function exists(int $tenantId): bool
            {
                $this->asked[] = $tenantId;
                return in_array($tenantId, $this->tenants, true);
            }
        };
    }

    public function testEnterpriseIsAlwaysNullNeverZero(): void
    {
        foreach ([true, false] as $cloud) {
            $scope = TenantScope::forCommandLine('enterprise', self::registry($cloud, []));
            $this->assertTrue($scope->isEnterprise());
            $this->assertNull($scope->tenantId());
        }
    }

    public function testAProvisionedCloudTenantIsAccepted(): void
    {
        $registry = self::registry(true, [7, 42]);
        $this->assertSame(42, TenantScope::forCommandLine('42', $registry)->tenantId());
        $this->assertSame([42], $registry->asked, 'checked against the LMS tenant registry');
    }

    /** @return array<string, array{0: string, 1: bool, 2: string}> */
    public static function refused(): array
    {
        return [
            'unknown tenant' => ['43', true, 'No Cloud tenant 43'],
            'zero (Enterprise is never 0)' => ['0', true, 'positive tenant id'],
            'negative' => ['-7', true, 'positive tenant id'],
            'leading zero' => ['042', true, 'positive tenant id'],
            'beyond INT' => ['2147483648', true, 'positive tenant id'],
            'expression' => ['7 OR 1=1', true, 'positive tenant id'],
            'list' => ['7,42', true, 'positive tenant id'],
            'empty' => ['', true, 'positive tenant id'],
            'NULL spelled out' => ['null', true, 'positive tenant id'],
            'Enterprise case' => ['Enterprise', true, 'positive tenant id'],
            'tenant id on an Enterprise install' => ['7', false, 'not a Cloud instance'],
        ];
    }

    /** @dataProvider refused */
    public function testAnythingElseIsRefusedBeforeAnyDatabaseWork(string $option, bool $cloud, string $message): void
    {
        $registry = self::registry($cloud, [7, 42]);
        try {
            TenantScope::forCommandLine($option, $registry);
            $this->fail('accepted: ' . $option);
        } catch (TenantScopeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        if ($message !== 'No Cloud tenant 43') {
            $this->assertSame([], $registry->asked, 'malformed options never reach the registry');
        }
    }

    /** A corrupt stored summary - an unreadable date included - is stale, never an error that blocks the rebuild. */
    public function testCorruptStoredSummariesAreStale(): void
    {
        $right = new StreakSummary('2026-10-03', 3, 5);
        $this->assertFalse(StreakService::stale(['current_streak' => '3', 'longest_streak' => '5', 'last_activity_date' => '2026-10-03'], $right));
        $this->assertFalse(StreakService::stale(['current_streak' => 3, 'longest_streak' => 5, 'last_activity_date' => '2026-10-03 00:00:00.000'], $right), 'SQL Server date text');
        foreach ([
            'zero date' => ['3', '5', '0000-00-00'],
            'garbage' => ['3', '5', 'not a date'],
            'other day' => ['3', '5', '2026-10-04'],
            'no day' => ['3', '5', null],
            'run' => ['2', '5', '2026-10-03'],
            'negative run' => ['-3', '5', '2026-10-03'],
            'longest' => ['3', '6', '2026-10-03'],
        ] as $label => [$run, $longest, $day]) {
            $this->assertTrue(StreakService::stale(['current_streak' => $run, 'longest_streak' => $longest, 'last_activity_date' => $day], $right), $label);
        }
        $this->assertTrue(StreakService::stale(['current_streak' => 0, 'longest_streak' => 0, 'last_activity_date' => '2026-10-03'], StreakSummary::none()));
        $this->assertFalse(StreakService::stale(['current_streak' => 0, 'longest_streak' => 0, 'last_activity_date' => null], StreakSummary::none()));
    }

    /**
     * tools/streaks.php: command line only; the tenant is required and goes
     * through forCommandLine (never the request scope, never 0); it can only
     * rebuild or audit - no option records a day, an event, XP or a badge.
     */
    public function testTheCommandIsSafeByConstruction(): void
    {
        $cli = file_get_contents(dirname(__DIR__, 2) . '/tools/streaks.php');
        $this->assertStringContainsString("if (PHP_SAPI !== 'cli')", $cli);
        $this->assertStringContainsString('TenantScope::forCommandLine($opts[\'tenant\'], new Tangerine365TenantRegistry($system))', $cli);
        $this->assertStringContainsString("--tenant is required", $cli);
        $this->assertStringContainsString('$db = $system->withScope($scope);', $cli);
        $this->assertDoesNotMatchRegularExpression('/TenantScope::(current|forTenant)|Db::current|\$_(GET|POST|REQUEST|COOKIE|SERVER)|getenv|TenantContext/', $cli);
        $this->assertDoesNotMatchRegularExpression('/RewardEngine|->award|BadgeService|AchievementService|AchievementEvaluator|RuleEngine|recordDay|->record\(|OutboxProcessor|enqueue|notifications/i', $cli);
        $this->assertSame(1, preg_match_all("/in_array\(\\\$arg, \['rebuild', 'backfill'\], true\)/", $cli), 'only two commands');

        foreach (['StreakRebuildService', 'StreakBackfillService'] as $class) {
            $code = file_get_contents(dirname(__DIR__, 2) . '/src/Services/' . $class . '.php');
            $this->assertDoesNotMatchRegularExpression('/->award|->deduct|->revoke|->grant|->unlock|enqueue|NotificationRepository|RuleEngine|AchievementEvaluator|recordDay|->record\(|->insert\(|->execute\(|->update\(/', $code, "$class never rewards, notifies or records");
        }
        $backfill = file_get_contents(dirname(__DIR__, 2) . '/src/Services/StreakBackfillService.php');
        $this->assertStringContainsString("'supported' => false", $backfill);
        $this->assertStringContainsString("'written' => 0", $backfill);
    }
}
