<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Integration\Tangerine365\Tangerine365EventBridge;

/**
 * Phase 4A invariants on the source of the LMS event integration:
 *  - Event.php registers the bridge for exactly the mapped Tangerine365 events and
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
        $this->assertSame(3, substr_count($code, 'Events::listen('), 'the bridge loop, the notification feed and the new-tenant defaults');
        // Default configuration: Tangerine365's core.tenant.created only marks the new tenant's defaults as owed (no seeding in core's transaction).
        $this->assertMatchesRegularExpression('/Events::listen\\(\'core\.tenant\.created\', static function \(\$event\): void \{\s*\\\\Plugin\\\\Gamification\\\\Install\\\\TenantDefaultsListener::onTenantCreated\(\$event\);\s*\}\);/', $code);
        // Notifications: Tangerine365's lms.layout.selecting only adds the toast feed; the listener never touches the layout.
        $this->assertSame('lms.layout.selecting', \Plugin\Gamification\Integration\NotificationFeed::EVENT);
        $this->assertMatchesRegularExpression('/Events::listen\(\\\\Plugin\\\\Gamification\\\\Integration\\\\NotificationFeed::EVENT, static function \(\$event\): void \{\s*\\\\Plugin\\\\Gamification\\\\Integration\\\\NotificationFeed::inject\(\);\s*\}\);/', $code);
        $this->assertDoesNotMatchRegularExpression('/\$event\[/', $code, 'no listener writes the event (e.g. the layout)');
        $this->assertStringContainsString('array_keys(\Plugin\Gamification\Integration\Tangerine365\Tangerine365EventBridge::ADAPTERS)', $code);
        $this->assertStringContainsString('Tangerine365EventBridge::receive($gamificationTangerine365Event, $event)', $code);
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
        ], array_keys(Tangerine365EventBridge::ADAPTERS));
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
            $path = 'src/Integration/Tangerine365/' . $adapter . '.php';
            $code = self::code($path);
            $this->assertStringContainsString('implements Tangerine365EventAdapter', $code, $path);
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
        $calls = array_values(array_unique($m[1]));
        sort($calls);
        // columnExists / scope: the course picker's tenant predicate (read-only metadata).
        $this->assertSame(['columnExists', 'scope', 'selectAcrossTenants'], $calls, 'SELECTs only');
        // Db itself refuses writes to {lms_*} / {core_*} tables (DbSqlGenerationTest).
    }

    public function testOnlyTheOutboxProcessorRunsRulesAndNothingRunsAtShutdown(): void
    {
        foreach (self::sources() as $path => $code) {
            if (preg_match('/->handle\(\$event, /', $code)) {
                $this->assertSame('src/Integration/OutboxProcessor.php', $path, 'RuleEngine is called for LMS events only by the outbox processor');
            }
            $this->assertStringNotContainsString('register_shutdown_function', $code, "$path: nothing is held in memory for the end of the request");
        }
        $dispatcher = self::code('src/Integration/LmsEventDispatcher.php');
        $this->assertDoesNotMatchRegularExpression('/RuleEngine|RewardEngine|BadgeService|XpLedger|UserState|->(insert|update|execute|transaction)\(/', $dispatcher, 'queues through OutboxRepository, processes through OutboxProcessor');
        $this->assertStringContainsString('connectionInTransaction()', $dispatcher, 'never processes inside an LMS transaction');
        $this->assertStringContainsString('->enqueue(', $dispatcher);
        $processor = self::code('src/Integration/OutboxProcessor.php');
        $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|XpLedger|UserState|TenantScope::current|\$_(GET|POST|REQUEST|COOKIE|SESSION)/', $processor, 'rewards only through RuleEngine; the tenant only from the row');
        $this->assertStringContainsString('TenantScope::forTenant(', $processor);
        $bridge = self::code('src/Integration/Tangerine365/Tangerine365EventBridge.php');
        $this->assertStringContainsString('TenantScope::current()', $bridge, 'the tenant comes from the trusted request scope');
        $this->assertDoesNotMatchRegularExpression('/\$_(GET|POST|REQUEST|COOKIE)|TenantContext|tenant_id/', $bridge);
        // The worker accepts no event, learner, XP or badge from its command line.
        $worker = self::code('tools/process-events.php');
        $this->assertDoesNotMatchRegularExpression('/->enqueue\(|NormalizedEvent::create|RewardEngine|BadgeService|--(xp|badge|event|user|payload)/', $worker);
    }
}
