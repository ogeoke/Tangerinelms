<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Events\EventRegistry;

/**
 * M6 architecture invariants, checked on the source:
 *  - RuleEngine rewards only through RewardEngine (automatic requests with
 *    a deterministic IdempotencyKey) and knows nothing of HTTP or Tangerine365;
 *  - no controller, admin handler or view runs rules or builds events;
 *  - the event vocabulary lives in EventRegistry alone;
 *  - rule / receipt / event-log SQL is always tenant scoped.
 * The LMS listeners (Phase 4A) have their own: LmsIntegrationArchitectureTest.
 */
final class RuleArchitectureTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function code(string $relative): string
    {
        return self::strip((string)file_get_contents(self::root() . '/' . $relative));
    }

    /** PHP source without comments, so prose can name things freely. */
    private static function strip(string $code): string
    {
        $out = '';
        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }
        return $out;
    }

    /** @return array<string, string> relative path => contents (PHP without comments) */
    private static function files(array $dirs, array $extensions): array
    {
        $out = [];
        foreach ($dirs as $dir) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (in_array($file->getExtension(), $extensions, true)) {
                    $code = (string)file_get_contents($file->getPathname());
                    $out[substr($file->getPathname(), strlen(self::root()) + 1)] = $file->getExtension() === 'php' ? self::strip($code) : $code;
                }
            }
        }
        ksort($out);
        return $out;
    }

    public function testRuleEngineRewardsOnlyThroughRewardEngine(): void
    {
        $code = self::code('src/Services/RuleEngine.php');
        $forbidden = [
            '/xp_ledger|user_state|XpLedgerRepository|UserStateRepository|UserStateService/i' => 'ledger / balance access',
            '/->(insert|update|execute|select|selectOne|selectForUpdate|scalar)\(/' => 'direct SQL',
            '/\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)\b|RequestGuard|RequestContext|\bGet::/' => 'HTTP input',
            '/Tangerine365Lms|Events::|DbConn|sql_query/' => 'Tangerine365 classes',
            '/manualAdjustment|manualAward/' => 'manual (admin) rewards',
        ];
        foreach ($forbidden as $pattern => $what) {
            $this->assertDoesNotMatchRegularExpression($pattern, $code, "RuleEngine: $what");
        }
        $this->assertSame(1, substr_count($code, '$this->rewards->award('), 'one RewardEngine call');
        $this->assertStringContainsString('RewardRequest::automaticAward(', $code);
        $this->assertStringContainsString("IdempotencyKey::forEvent(\$event->name(), \$event->userId(), 'rule', \$sourceRef, \$rule->id, \$occurrence)", $code);
        $this->assertStringContainsString('$this->rules->lock($rule->id)', $code, 'limits are checked under the rule lock');
    }

    public function testEventsAndRulesDomainHaveNoIo(): void
    {
        foreach (self::files(['src/Events', 'src/Rules'], ['php']) as $path => $code) {
            $this->assertDoesNotMatchRegularExpression('/Infrastructure\\\\Db;|->(insert|update|execute|select|scalar)\(|\$_(GET|POST|REQUEST|COOKIE|SERVER)\b|Tangerine365Lms|Services\\\\RewardEngine;|new RewardEngine/', $code, $path);
        }
    }

    public function testNoControllerOrAdminCodeRunsRules(): void
    {
        foreach (self::files(['Features', 'src/Admin'], ['php']) + self::files(['assets/js'], ['js']) as $path => $code) {
            $this->assertDoesNotMatchRegularExpression('/RuleEngine|NormalizedEvent|RewardRequest::automatic/', $code, $path);
        }
        // Nor does anything else outside the engine itself, except the LMS
        // event bridge (Phase 4A), which composes the request's pipeline.
        foreach (self::files(['src'], ['php']) as $path => $code) {
            // InlineDelivery (Phase 5B) composes the same pipeline for events the plugin queues itself (poll responses).
            if (!in_array($path, ['src/Services/RuleEngine.php', 'src/Integration/Tangerine365/Tangerine365EventBridge.php', 'src/Integration/InlineDelivery.php'], true)) {
                $this->assertStringNotContainsString('new RuleEngine', $code, $path);
                $this->assertStringNotContainsString('RuleEngine::current', $code, $path);
            }
        }
    }

    public function testTheEventVocabularyLivesInTheRegistryOnly(): void
    {
        $names = array_map('preg_quote', EventRegistry::names());
        $pattern = '/[\'"](' . implode('|', $names) . ')[\'"]/';
        // The Phase 2 mock data (Reports, Polls, Quizzes) and RewardEngine's
        // own manual adjustment key.
        $exempt = [
            'src/Events/EventRegistry.php' => null,
            'src/Support/GamificationMockData.php' => null,
            'src/Rewards/RewardRequest.php' => ['manual.adjustment'],
            'src/Rewards/IdempotencyKey.php' => ['manual.adjustment', 'course.completed'], // an example in a validation message
            // Each LMS adapter names exactly the events it emits (Phase 4A).
            'src/Integration/Tangerine365/LoginEventAdapter.php' => ['user.login'],
            'src/Integration/Tangerine365/CourseEnrollmentEventAdapter.php' => ['course.enrolled'],
            'src/Integration/Tangerine365/CourseCompletionEventAdapter.php' => ['course.completed'],
            'src/Integration/Tangerine365/LearningObjectCompletionEventAdapter.php' => ['lo.completed'],
            'src/Integration/Tangerine365/TestCompletionEventAdapter.php' => ['test.completed', 'test.passed'],
            'src/Integration/Tangerine365/CertificateEarnedEventAdapter.php' => ['certificate.earned'],
            'src/Integration/Tangerine365/CompetencyEarnedEventAdapter.php' => ['competency.earned'],
            // The approved default configuration's rules and challenges (DefaultSeederTest validates every record through the catalog services).
            'src/Install/DefaultCatalogue.php' => ['user.login', 'course.completed', 'lo.completed', 'test.passed', 'certificate.earned', 'competency.earned'],
            // The registry events a challenge can count (ChallengeTypesTest checks each is a registry trigger).
            'src/Challenges/ChallengeTypes.php' => ['course.completed', 'course.enrolled', 'lo.completed', 'test.completed', 'test.passed', 'certificate.earned', 'competency.earned', 'user.login', 'poll.completed', 'quiz.completed', 'quiz.passed'],
            // Historical completion protection: an lo.completed event's own LO counts while Tangerine365 has not written its first_complete.
            'src/Services/AchievementEvaluator.php' => ['lo.completed'],
            // The approved streak-qualifying events (StreakCategoryTest checks each is a registry event, and that polls never qualify).
            'src/Streaks/StreakCategory.php' => ['lo.completed', 'course.completed', 'test.completed', 'quiz.completed', 'user.login'],
        ];
        $found = [];
        foreach (self::files(['src', 'Features'], ['php']) + self::files(['assets/js'], ['js']) as $path => $code) {
            if (array_key_exists($path, $exempt) && $exempt[$path] === null) {
                continue;
            }
            preg_match_all($pattern, $code, $m);
            foreach (array_diff(array_unique($m[1]), $exempt[$path] ?? []) as $name) {
                $found[] = "$path: $name";
            }
        }
        $this->assertSame([], $found, 'event names are read from EventRegistry, never hardcoded');
        $this->assertTrue(EventRegistry::isTrigger(EventRegistry::DEFAULT_RULE_EVENT));
    }

    public function testRuleSqlIsTenantScoped(): void
    {
        foreach (['src/Repositories/RuleRepository.php', 'src/Repositories/ProcessedEventRepository.php', 'src/Repositories/EventLogRepository.php'] as $path) {
            preg_match_all('/\'((?:SELECT|UPDATE|DELETE)\b[^\']*)\'/', self::code($path), $m);
            $this->assertNotEmpty($m[1], $path);
            foreach ($m[1] as $sql) {
                if (preg_match('/\b(FROM|UPDATE)\s+\{/', $sql)) {
                    $this->assertMatchesRegularExpression('/\{tenant(:\w+)?\}/', $sql, "$path: $sql");
                }
            }
            $this->assertDoesNotMatchRegularExpression('/tenant_id\s*=|TenantContext|getTenantId/', self::code($path), "$path: the tenant comes from the Db scope only");
        }
    }
}
