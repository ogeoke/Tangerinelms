<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * M7 invariants, checked on the source:
 *  - achievement progress and unlocks are computed by AchievementEvaluator
 *    only, from AchievementSourceRepository; it runs from the event outbox
 *    (last subscriber) - never from a controller, view, page service or
 *    browser script, so a page view never evaluates or sets an earned time;
 *  - the learner card state is decided server-side;
 *  - leaderboards are ranked in the database (no window functions, no
 *    PHP-side sort of the whole board), tenant-scoped, and their rows carry
 *    no user id, username or e-mail;
 *  - the leaderboard pages, the Hub and the Overview read LeaderboardService,
 *    not mock data; the remaining leaderboard mocks feed only Reports.
 */
final class M7ArchitectureTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function code(string $relative): string
    {
        $out = '';
        foreach (token_get_all((string)file_get_contents(self::root() . '/' . $relative)) as $token) {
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
                    $relative = substr($file->getPathname(), strlen(self::root()) + 1);
                    $out[$relative] = $file->getExtension() === 'php' ? self::code($relative) : (string)file_get_contents($file->getPathname());
                }
            }
        }
        ksort($out);
        return $out;
    }

    private static function method(string $code, string $name): string
    {
        $start = strpos($code, 'function ' . $name . '(');
        self::assertNotFalse($start, $name . ' exists');
        $next = strpos($code, "\n    public function ", $start + 10);
        $nextPrivate = strpos($code, "\n    private function ", $start + 10);
        $ends = array_filter([$next, $nextPrivate, strlen($code)], static fn($p) => $p !== false);
        return substr($code, $start, min($ends) - $start);
    }

    public function testTheEvaluatorRunsLastFromTheOutboxOnly(): void
    {
        $subscribers = self::code('src/Services/EventSubscribers.php');
        $this->assertMatchesRegularExpression('/new QuizRewardService\(\$scoped\), new AchievementEvaluator\(\$scoped\)\]/', $subscribers, 'last, after the rewards of the same event');
        foreach (self::files(['Features', 'assets', 'src/Admin', 'src/Support'], ['php', 'js']) as $file => $code) {
            $this->assertDoesNotMatchRegularExpression('/AchievementEvaluator|unlockAutomatic|recordProgress|AchievementSourceRepository->count|->evaluate\(/', $code, $file . ' never evaluates or unlocks achievements');
        }
        $learner = self::code('src/Services/LearnerCatalogService.php');
        $this->assertStringNotContainsString('AchievementEvaluator', $learner, 'a page view never evaluates');
        $this->assertStringNotContainsString('->count(', self::method($learner, 'achievements'), 'the card shows recorded progress, nothing is counted on a view');
        foreach (['src/Services/AchievementEvaluator.php', 'src/Services/AchievementService.php'] as $file) {
            $this->assertStringNotContainsString('$_', self::code($file), $file . ' reads nothing from the request');
        }
    }

    public function testProgressComesFromTrustedSourcesAndEarnedTimeFromTheEvent(): void
    {
        $evaluator = self::code('src/Services/AchievementEvaluator.php');
        $this->assertStringContainsString('$this->evaluate($event->userId(), $event->occurredAt(), null, $live)', $evaluator, 'only the learner, the time and the live completion come from the event');
        // The live completion (historical completion protection): the LO id and the trusted completion time of an
        // lo.completed event - which row of the trusted source to count while Tangerine365 has not written its first_complete.
        $this->assertSame(1, substr_count($evaluator, '$event->fields()'), 'one event field is read');
        $this->assertStringContainsString("\$event->fields()['lo_id']", $evaluator, 'only the LO id');
        $this->assertStringNotContainsString('->field(', $evaluator, 'event payload fields are never counted');
        $this->assertStringContainsString('$this->achievements->lockLearner($userId)', $evaluator, 'runs for one learner are serialised');
        $this->assertStringContainsString('unlockAutomatic($userId, $id, $at)', $evaluator);
        $service = self::code('src/Services/AchievementService.php');
        $this->assertStringContainsString("IdempotencyKey::forEvent('achievement.unlocked', \$userId, 'achievement', 'achievement:' . \$achievementId)", $service, 'one reward per learner and achievement, ever');
        $this->assertStringContainsString('$this->achievements->lock($achievementId)', $service);
        $sources = self::code('src/Repositories/AchievementSourceRepository.php');
        foreach (['quiz_attempts', 'poll_responses', 'user_badges', 'user_state', 'lms_courseuser', 'lms_commontrack', 'lms_testtrack', 'lms_certificate_assign'] as $table) {
            $this->assertStringContainsString('{' . $table, $sources, 'source: ' . $table);
        }
        $this->assertStringContainsString('is_perfect = 1', $sources, 'perfect = the server-scored flag');
        $this->assertStringContainsString('new LevelService(', $sources, 'levels through LevelService');
    }

    public function testTheCardStateIsDecidedServerSide(): void
    {
        $this->assertStringContainsString("'state' => \$unlocked ? 'earned' : (\$current > 0 ? 'in_progress' : 'locked')", self::code('src/Services/LearnerCatalogService.php'));
        $view = self::code('Features/appLms/views/gamification/achievements.php');
        $this->assertStringContainsString("\$a['state'] === 'in_progress'", $view);
        $this->assertStringNotContainsString("\$a['tracked'] &&", $view);
    }

    public function testLeaderboardsAreRankedInTheDatabaseAndTenantScoped(): void
    {
        $repo = self::code('src/Repositories/LeaderboardRepository.php');
        $this->assertDoesNotMatchRegularExpression('/\b(RANK|DENSE_RANK|ROW_NUMBER)\s*\(|OVER\s*\(/i', $repo, 'portable: no window functions');
        $this->assertStringContainsString('{tenant:s0}', $repo);
        $this->assertStringContainsString('{tenant:l}', $repo);
        $this->assertStringContainsString("predicate('u')", $repo, 'the Tangerine365 user of the tenant');
        $this->assertStringContainsString('u.valid = 1', $repo, 'active users only');
        $this->assertStringContainsString('ORDER BY b.xp DESC, b.user_id', $repo, 'ties in a fixed order');
        $this->assertStringContainsString('b.xp > :above', $repo, 'competition rank by COUNT');
        $this->assertStringNotContainsString('email', $repo);
        $this->assertStringNotContainsString('userid', $repo);
        $service = self::code('src/Services/LeaderboardService.php');
        $this->assertDoesNotMatchRegularExpression('/\b(usort|uasort|sort|rsort)\s*\(/', $service, 'no PHP-side ranking');
        $this->assertStringNotContainsString("'user_id' =>", self::method($service, 'row'), 'rows carry no user id');
        $this->assertStringNotContainsString('new LevelService', $service, 'levels from the stored projection, no level maths');
    }

    public function testThePagesUseLeaderboardServiceNotMockData(): void
    {
        $lms = self::code('Features/appLms/controllers/GamificationLmsController.php');
        $this->assertStringContainsString('->standings($this->userId(), $query)', self::method($lms, 'leaderboard'));
        $this->assertStringContainsString('$this->leaderboards()->hub($userId)', self::method($lms, 'hub'));
        $adm = self::code('Features/appCore/controllers/GamificationAdmController.php');
        $this->assertStringNotContainsString('GamificationMockData', self::method($adm, 'leaderboards'));
        $this->assertStringContainsString('->topLearners(5)', self::method($adm, 'overview'));
        $this->assertStringNotContainsString('GamificationMockData::leaderboard', $adm);
        $mock = self::code('src/Support/GamificationMockData.php');
        $this->assertStringNotContainsString('function learnerLeaderboard', $mock);
        $this->assertStringNotContainsString('function leaderboard()', $mock);
        foreach (self::files(['Features', 'src/Services', 'src/Admin'], ['php']) as $file => $code) {
            $this->assertDoesNotMatchRegularExpression('/leaderboardStandings|leaderboardConfig|leaderboardDepartments/', $code, $file . ': the remaining leaderboard mocks are the Reports layer only');
        }
        $this->assertStringContainsString("'total_xp_awarded' => [\$this->ledger, 'awardedBetween']", self::code('src/Services/OverviewMetrics.php'), 'Total XP Awarded is the ledger');
        $this->assertStringContainsString("if (\$kpi['key'] === 'active_learners') {\n                return ['untracked' => 'Not tracked yet'] + \$kpi;", self::method($adm, 'overview'), 'an undefined KPI is never a fabricated number');
        $this->assertStringContainsString("\$row['is_you']", self::code('Features/appLms/views/gamification/hub.php'));
        $this->assertStringContainsString("\$you['pinned']", self::code('Features/appLms/views/gamification/hub.php'));
    }

    public function testTheAdminLeaderboardScriptSavesForRealAndEveryInitIsDefined(): void
    {
        $js = (string)file_get_contents(self::root() . '/assets/js/gamification-admin.js');
        $start = strpos($js, 'function initLeaderboardAdmin()');
        $this->assertNotFalse($start);
        $body = substr($js, $start, strpos($js, '// ------------------------------------------------------------ Polls table') - $start);
        $this->assertStringContainsString("op: 'config'", $body);
        $this->assertStringNotContainsString('demoSave(', $body, 'Save is real');
        $this->assertMatchesRegularExpression('/\n\s+initLeaderboardAdmin\(\);/', $js, 'called on load');
        foreach (['assets/js/gamification-admin.js', 'assets/js/gamification-learner.js'] as $file) {
            $code = (string)file_get_contents(self::root() . '/' . $file);
            preg_match_all('/^\s+(init[A-Z][A-Za-z]+)\(\);$/m', $code, $calls);
            foreach (array_unique($calls[1]) as $init) {
                $this->assertStringContainsString('function ' . $init . '(', $code, $file . ': ' . $init . ' is defined');
            }
        }
    }
}
