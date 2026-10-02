<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Integration\Forma\FormaEventBridge;

/**
 * Phase 4A invariants on the source of the LMS event integration:
 *  - Event.php registers the bridge for exactly the mapped Forma events and
 *    contains no logic;
 *  - adapters only build NormalizedEvents from the payload and the read-only
 *    LmsSourceRepository: no RuleEngine, RewardEngine, BadgeService, ledger /
 *    balance repositories, SQL, request input, tenant resolution or
 *    shutdown hooks;
 *  - LmsSourceRepository only reads;
 *  - only the dispatcher hands events to RuleEngine, only the bridge wires
 *    it (and registers the one shutdown function);
 *  - poll / quiz / challenge events stay disconnected.
 */
final class LmsIntegrationArchitectureTest extends TestCase
{
    private const ADAPTERS = [
        'LoginEventAdapter', 'CourseEnrollmentEventAdapter', 'CourseCompletionEventAdapter', 'LearningObjectCompletionEventAdapter',
        'TestCompletionEventAdapter', 'CertificateEarnedEventAdapter', 'CompetencyEarnedEventAdapter',
    ];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function code(string $relative): string
    {
        $out = '';
        foreach (token_get_all((string)file_get_contents(self::root() . '/' . $relative)) as $t) {
            $out .= is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t;
        }
        return $out;
    }

    /** @return array<string, string> */
    private static function sources(): array
    {
        $out = [];
        foreach (['src', 'Features'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() === 'php') {
                    $path = substr($file->getPathname(), strlen(self::root()) + 1);
                    $out[$path] = self::code($path);
                }
            }
        }
        foreach (['Event.php', 'Plugin.php', 'Gamification.php'] as $file) {
            $out[$file] = self::code($file);
        }
        return $out;
    }

    public function testEventPhpOnlyRegistersTheBridge(): void
    {
        $code = self::code('Event.php');
        $this->assertSame(1, substr_count($code, 'Events::listen('), 'one registration loop');
        $this->assertStringContainsString('array_keys(\Plugin\Gamification\Integration\Forma\FormaEventBridge::ADAPTERS)', $code);
        $this->assertStringContainsString('FormaEventBridge::receive($gamificationFormaEvent, $event)', $code);
        $this->assertDoesNotMatchRegularExpression('/RuleEngine|RewardEngine|BadgeService|NormalizedEvent|Db::|register_shutdown_function|->(select|insert|update)\(/', $code);
        foreach (['Plugin.php', 'Gamification.php'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/Events::listen|addListener/', self::code($file), $file);
        }
    }

    public function testExactlyTheApprovedEventsAreConnected(): void
    {
        $this->assertSame([
            'core.user.logged_in', 'lms.course_user.created', 'lms.course_user.approved', 'lms.course_user.updated', 'lms.lo_user.created', 'lms.lo_user.updated',
            'lms.test.complete', 'lms.certificate_user.assigned', 'core.competence_user.assigned',
        ], array_keys(FormaEventBridge::ADAPTERS));
        foreach (self::sources() as $path => $code) {
            if (strncmp($path, 'src/Integration/', 16) === 0 || $path === 'Event.php') {
                $this->assertDoesNotMatchRegularExpression('/[\'"](poll\.completed|quiz\.completed|quiz\.passed|challenge\.completed)[\'"]/', $code, "$path: poll / quiz / challenge stay disconnected");
            }
        }
    }

    public function testAdaptersOnlyNormalize(): void
    {
        $forbidden = [
            '/RuleEngine|RewardEngine|BadgeService|AchievementService|XpLedgerRepository|UserStateRepository|UserBadgeRepository|ProcessedEventRepository|EventLogRepository|RuleRepository/' => 'reward / rule code',
            '/Infrastructure\\\\Db\b|\bDb::|->(select\w*|selectOne|scalar|insert|update|execute|transaction)\(|sql_query|DbConn/' => 'SQL',
            '/\$_(GET|POST|REQUEST|COOKIE|SERVER|SESSION)\b|RequestGuard|SessionManager/' => 'request input',
            '/TenantScope|TenantContext|getTenantId|tenant_id/' => 'tenant resolution',
            '/register_shutdown_function|Events::/' => 'dispatch / shutdown hooks',
            '/xp|amount/i' => 'XP',
        ];
        foreach (self::ADAPTERS as $adapter) {
            $path = 'src/Integration/Forma/' . $adapter . '.php';
            $code = self::code($path);
            $this->assertStringContainsString('implements FormaEventAdapter', $code, $path);
            foreach ($forbidden as $pattern => $what) {
                $this->assertDoesNotMatchRegularExpression($pattern, $code, "$path: no $what");
            }
        }
    }

    public function testTheSourceRepositoryOnlyReads(): void
    {
        $code = self::code('src/Repositories/LmsSourceRepository.php');
        $this->assertDoesNotMatchRegularExpression('/->(insert|update|execute|delete|selectForUpdate|transaction|run)\(|\b(INSERT|UPDATE|DELETE|MERGE|TRUNCATE|DROP|ALTER)\b/', $code);
        preg_match_all('/\$this->db->(\w+)\(/', $code, $m);
        $this->assertSame(['selectAcrossTenants'], array_values(array_unique($m[1])), 'SELECTs only');
        // Db itself refuses writes to {lms_*} / {core_*} tables (DbSqlGenerationTest).
    }

    public function testOnlyTheDispatcherRunsRulesAndOnlyTheBridgeWiresThem(): void
    {
        foreach (self::sources() as $path => $code) {
            if (preg_match('/->handle\(\$event, \$pending->formaEvent\)|RuleEngine\)\(/', $code)) {
                $this->assertSame('src/Integration/LmsEventDispatcher.php', $path);
            }
            if (strpos($code, 'register_shutdown_function') !== false) {
                $this->assertSame('src/Integration/Forma/FormaEventBridge.php', $path, 'one shutdown hook, owned by the bridge');
            }
        }
        $dispatcher = self::code('src/Integration/LmsEventDispatcher.php');
        $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|XpLedger|UserState|->(insert|update|execute)\(/', $dispatcher);
        $this->assertStringContainsString('connectionInTransaction()', $dispatcher, 'checks for an LMS transaction before processing');
        $bridge = self::code('src/Integration/Forma/FormaEventBridge.php');
        $this->assertStringContainsString('TenantScope::current()', $bridge, 'the tenant comes from the trusted request scope');
        $this->assertDoesNotMatchRegularExpression('/\$_(GET|POST|REQUEST|COOKIE)|TenantContext|tenant_id/', $bridge);
    }
}
