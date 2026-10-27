<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Phase 5A invariants, checked on the source:
 *  - no controller, view, admin handler or browser script awards XP or
 *    badges, or writes challenge progress / completion;
 *  - progress and completion are written by ChallengeEngine alone, and it
 *    pays nothing: it queues challenge.completed in the event outbox;
 *  - the intrinsic reward is paid by ChallengeRewardService through
 *    RewardEngine / BadgeService with a deterministic idempotency key;
 *  - challenge SQL is tenant scoped by Db, and nothing deletes challenge
 *    history;
 *  - the learner and Hub screens read ChallengeLearnerService, not mock data.
 */
final class ChallengeArchitectureTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function code(string $relative): string
    {
        return self::strip((string)file_get_contents(self::root() . '/' . $relative));
    }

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

    /** @return array<string, string> */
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

    public function testNoControllerOrAdminCodeRewardsOrProgressesChallenges(): void
    {
        foreach (self::files(['Features', 'src/Admin'], ['php']) + self::files(['assets/js'], ['js']) as $path => $code) {
            $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|ChallengeEngine|ChallengeRewardService|->award\(|grantAutomatic|->(setProgress|addProgress|complete)\(/', $code, $path);
        }
    }

    public function testOnlyTheEngineWritesProgressAndCompletion(): void
    {
        foreach (self::files(['src', 'Features', 'tools'], ['php']) as $path => $code) {
            if ($path === 'src/Repositories/ChallengeRepository.php' || $path === 'src/Services/ChallengeEngine.php') {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/->(setProgress|addProgress|complete)\(/', $code, $path);
        }
        $engine = self::code('src/Services/ChallengeEngine.php');
        $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|->award\(|grantAutomatic|RuleEngine/', $engine, 'the engine pays nothing');
        $this->assertStringContainsString('$this->challenges->lock($challengeId)', $engine, 'completion is decided under the challenge lock');
        $this->assertStringContainsString('new OutboxRepository($this->db))->enqueue(', $engine, 'challenge.completed goes through the outbox');
        $this->assertStringContainsString('EventRegistry::CHALLENGE_COMPLETED', $engine);
        $this->assertDoesNotMatchRegularExpression('/\$_(GET|POST|REQUEST|COOKIE)\b|RequestGuard/', $engine, 'no request input');
    }

    public function testTheIntrinsicRewardGoesThroughRewardEngineOnce(): void
    {
        $code = self::code('src/Services/ChallengeRewardService.php');
        $this->assertSame(1, substr_count($code, '$this->rewards->award('));
        $this->assertStringContainsString('RewardRequest::automaticAward(', $code);
        $this->assertStringContainsString("IdempotencyKey::forEvent(EventRegistry::CHALLENGE_COMPLETED, \$event->userId(), 'challenge', \$ref)", $code);
        $this->assertStringContainsString("->grantAutomatic(\$event->userId(), \$challenge['reward_badge_id'], 'challenge', \$ref)", $code);
        $this->assertStringContainsString("\$participant['completed_at'] === null", $code, 'pays recorded completions only');
        $this->assertDoesNotMatchRegularExpression('/xp_ledger|user_state|->(insert|update|execute)\(/', $code);
    }

    public function testChallengeSqlIsTenantScopedAndKeepsHistory(): void
    {
        $code = self::code('src/Repositories/ChallengeRepository.php');
        preg_match_all('/\'((?:SELECT|UPDATE|DELETE)\b[^\']*)\'/', $code, $m);
        $this->assertNotEmpty($m[1]);
        // The column / count fragments (COLUMNS, COUNTS) are checked inside the queries that use them.
        $code = str_replace(['self::COLUMNS . self::COUNTS . ', 'self::COLUMNS . '], '', $code);
        $code = str_replace("' . '", '', $code);
        preg_match_all('/\'((?:SELECT|UPDATE|DELETE)\b[^\']*)\'/', $code, $m);
        foreach ($m[1] as $sql) {
            if (!preg_match('/\bFROM\b/', $sql)) {
                continue;
            }
            $this->assertMatchesRegularExpression('/\{tenant(:\w+)?\}/', $sql, $sql);
            $this->assertSame(substr_count($sql, '{challenge'), substr_count($sql, '{tenant'), "every table reference scoped: $sql");
        }
        $this->assertStringContainsString('{challenge_participants} p WHERE {tenant:p}', $code, 'the count subqueries are scoped too');
        $this->assertStringContainsString('{challenge_participants} q WHERE {tenant:q}', $code);
        $this->assertDoesNotMatchRegularExpression('/->delete\(|\bDELETE\b|tenant_id\s*=|TenantContext|getTenantId/', $code);
        foreach (['src/Services/ChallengeCatalogService.php', 'src/Admin/ChallengeActionHandler.php'] as $path) {
            $this->assertDoesNotMatchRegularExpression('/->delete\(|\bDELETE\b|\'delete\'/', self::code($path), "$path: challenges are disabled or ended, never deleted");
        }
    }

    public function testLearnerScreensUseTheChallengeService(): void
    {
        $controller = self::code('Features/appLms/controllers/GamificationLmsController.php');
        $this->assertStringContainsString('->board(', $controller);
        $this->assertStringContainsString('->hub($userId)', $controller);
        $this->assertStringContainsString('learnerWrite()', $controller, 'Join is a CSRF-checked POST');
        $this->assertDoesNotMatchRegularExpression('/GamificationMockData::(challenges|learnerChallengeBoard|challengeCatalog)/', $controller);
        foreach (['Features/appCore/controllers/GamificationAdmController.php', 'Features/appLms/views/gamification/hub.php', 'Features/appLms/views/gamification/challenges.php', 'Features/appCore/views/gamification/challenges.php'] as $path) {
            $this->assertDoesNotMatchRegularExpression('/GamificationMockData::(challenge|learnerChallenge|CHALLENGE)/', self::code($path), $path);
        }
        $js = self::code('assets/js/gamification-learner.js');
        $this->assertDoesNotMatchRegularExpression('/progress\s*[:=]|completed_at\s*[:=]/', substr($js, (int)strpos($js, 'function join'), 1500), 'Join sends no progress');
    }

    public function testEveryInitialiserCalledOnLoadIsDefined(): void
    {
        foreach (['assets/js/gamification-admin.js', 'assets/js/gamification-learner.js'] as $path) {
            $js = (string)file_get_contents(self::root() . '/' . $path);
            preg_match_all('/^\s{8}(init[A-Z]\w*)\(\);/m', $js, $called);
            $this->assertNotEmpty($called[1], $path);
            foreach (array_unique($called[1]) as $name) {
                $this->assertMatchesRegularExpression('/function ' . $name . '\(/', $js, "$path: $name() is called on load but not defined");
            }
        }
    }
}
