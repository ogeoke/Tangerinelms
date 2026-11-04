<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\Db;

/**
 * Cross-Tenant Join Hardening Audit: every SQL reference to a Gamification
 * table in production code carries ITS OWN tenant predicate. The Db guard
 * only requires one {tenant} token per statement, which is how a scoped
 * row could still resolve (or count) another tenant's object.
 *
 * Statements are rebuilt from PHP string literals with the tokenizer
 * (concatenation chains), not parsed as SQL:
 *   - every JOIN of a Gamification table must carry {tenant:alias} in its
 *     ON clause (keeps LEFT JOIN semantics, scopes the referenced object);
 *   - every FROM of a Gamification table must carry its predicate in the
 *     same statement chain;
 *   - the few statements whose predicate is assembled in a separate
 *     variable, and the outbox worker's deliberate cross-tenant queries,
 *     are listed below with targeted assertions instead.
 * Behaviour is proven by TenantJoinIntegrationTestCase; this test keeps the
 * pattern from coming back.
 */
final class TenantJoinArchitectureTest extends TestCase
{
    /** FROM references whose predicate is built in a separate $where variable: file => [alias => the predicate it must contain]. */
    private const SEPARATE_WHERE = [
        'src/Reports/QuizPerformanceReport.php' => ['qa' => "' WHERE {tenant:qa} AND qa.status = :qpdone"],
        'src/Reports/AwardsReport.php' => ['ub' => "' WHERE {tenant:' . \$a . '}'", 'ua' => "' WHERE {tenant:' . \$a . '}'"],
        'src/Reports/ChallengeParticipationReport.php' => ['p' => "' WHERE {tenant:p} AND p.joined_at >= :cpf"],
    ];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<array{line: int, sql: string}> SQL-looking string concatenation chains of a PHP file */
    private static function chains(string $file): array
    {
        $src = (string)file_get_contents($file);
        // A PHP-side predicate('x') call is the same scope as a {tenant:x} token.
        $src = (string)preg_replace("/\\$[A-Za-z_>()-]*?->predicate\\('(\\w*)'\\)/", "'{tenant:$1}'", $src);
        $chains = [];
        $cur = null;
        $depth = 0;
        foreach (token_get_all($src) as $t) {
            $text = is_array($t) ? $t[1] : $t;
            if (in_array($text, ['(', '[', '{'], true) || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true)) {
                $depth--;
                if ($cur !== null && $depth < $cur['depth']) {
                    $chains[] = $cur;
                    $cur = null;
                }
            }
            if (is_array($t) && in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                $cur ??= ['depth' => $depth, 'line' => $t[2], 'sql' => ''];
                $cur['sql'] .= $t[0] === T_CONSTANT_ENCAPSED_STRING ? substr($t[1], 1, -1) : $t[1];
            } elseif ($cur !== null && $depth === $cur['depth'] && (in_array($text, [';', ','], true) || (is_array($t) && $t[0] === T_DOUBLE_ARROW))) {
                $chains[] = $cur;
                $cur = null;
            }
        }
        if ($cur !== null) {
            $chains[] = $cur;
        }
        return array_values(array_filter($chains, static fn(array $c): bool => (bool)preg_match('/\b(FROM|JOIN)\s+\{[a-z_]+\}/', $c['sql'])));
    }

    /** @return list<string> production PHP files that may hold SQL */
    private static function files(): array
    {
        $out = [];
        foreach (['src', 'Features'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (str_ends_with($f->getPathname(), '.php')) {
                    $out[] = $f->getPathname();
                }
            }
        }
        foreach (glob(self::root() . '/*.php') ?: [] as $f) {
            $out[] = $f;
        }
        sort($out);
        return $out;
    }

    public function testEveryJoinedGamificationTableCarriesItsOwnPredicateInItsOnClause(): void
    {
        $joins = 0;
        foreach (self::files() as $file) {
            $rel = substr($file, strlen(self::root()) + 1);
            foreach (self::chains($file) as $c) {
                preg_match_all('/\bJOIN\s+\{([a-z_]+)\}\s+([a-z_]\w*)\s+ON\s+(.*?)(?=\b(?:LEFT JOIN|INNER JOIN|JOIN|WHERE|GROUP BY|ORDER BY|UNION|HAVING)\b|$)/s', $c['sql'], $m, PREG_SET_ORDER);
                foreach ($m as [, $table, $alias, $on]) {
                    if (!in_array($table, Db::TABLES, true)) {
                        continue; // core / LMS tables: their own tenant rule (core_user tenant column), not a Gamification object
                    }
                    $joins++;
                    $this->assertStringContainsString('{tenant:' . $alias . '}', $on, $rel . ':' . $c['line'] . ': JOIN {' . $table . '} ' . $alias . ' carries its own tenant predicate in its ON clause');
                }
            }
        }
        $this->assertGreaterThanOrEqual(58, $joins, 'the scan saw the plugin\'s joins');
    }

    public function testEveryGamificationTableInAFromCarriesItsOwnPredicate(): void
    {
        $froms = 0;
        foreach (self::files() as $file) {
            $rel = substr($file, strlen(self::root()) + 1);
            foreach (self::chains($file) as $c) {
                preg_match_all('/\bFROM\s+\{([a-z_]+)\}(?:\s+(?!ON\b|WHERE\b|JOIN\b|LEFT\b|INNER\b|GROUP\b|ORDER\b|UNION\b|\{)([a-z_]\w*))?/', $c['sql'], $m, PREG_SET_ORDER);
                foreach ($m as $hit) {
                    [$table, $alias] = [$hit[1], $hit[2] ?? ''];
                    if (!in_array($table, Db::TABLES, true)) {
                        continue;
                    }
                    $froms++;
                    if ($table === 'event_outbox') {
                        continue; // the outbox worker reads ACROSS tenants on purpose (asserted below)
                    }
                    if ($rel === 'src/Repositories/RewardWorkerRepository.php') {
                        continue; // the reward worker lists due work ACROSS tenants on purpose; rows run under their own scope (asserted below)
                    }
                    if ($table === 'settings' && $rel === 'src/Repositories/StreakSummaryStateRepository.php' && $alias === 'st') {
                        continue; // the worker's streak-summary maintenance reads every tenant's marker on purpose (asserted below)
                    }
                    if ($table === 'settings' && $rel === 'src/Repositories/DefaultsMarkerRepository.php' && $alias === 'st') {
                        continue; // the worker's default-configuration scan reads every scope's marker on purpose (asserted below)
                    }
                    if (isset(self::SEPARATE_WHERE[$rel][$alias])) {
                        continue; // asserted below
                    }
                    $token = $alias === '' ? '{tenant}' : '{tenant:' . $alias . '}';
                    $declared = $alias === '' ? 1 : preg_match_all('/\}\s+' . preg_quote($alias, '/') . '\b(?!\.)/', $c['sql']);
                    $scoped = $alias === '' ? (int)str_contains($c['sql'], '{tenant}') : substr_count($c['sql'], $token);
                    $this->assertGreaterThanOrEqual($declared, $scoped, $rel . ':' . $c['line'] . ': FROM {' . $table . '} ' . $alias . ' is tenant-scoped (one predicate per declared alias)');
                }
            }
        }
        $this->assertGreaterThanOrEqual(190, $froms, 'the scan saw the plugin\'s queries');
    }

    public function testTheListedExceptionsAreScopedOrDeliberatelyCrossTenant(): void
    {
        // Streak Tracking S5: the only cross-tenant settings read is the worker's marker scan (allTenants),
        // used only by StreakSummaryStatus::advanceAll, which then works under each tenant's own TenantScope.
        $markers = (string)file_get_contents(self::root() . '/src/Repositories/StreakSummaryStateRepository.php');
        $this->assertSame(1, substr_count($markers, 'selectAcrossTenants('), 'one deliberate cross-tenant read');
        $this->assertSame(1, preg_match_all('/->allTenants\(\)/', (string)file_get_contents(self::root() . '/src/Services/StreakSummaryStatus.php')));
        $this->assertStringContainsString('->withScope(\\Plugin\\Gamification\\Infrastructure\\TenantScope::forTenant($row[\'tenant\']))', (string)file_get_contents(self::root() . '/src/Services/StreakSummaryStatus.php'));
        // Default configuration: the only other cross-tenant settings read is the worker's pending-marker scan,
        // used only by DefaultsBootstrap::processPending, which then seeds each scope under its own TenantScope.
        $defaults = (string)file_get_contents(self::root() . '/src/Repositories/DefaultsMarkerRepository.php');
        $this->assertSame(1, substr_count($defaults, 'selectAcrossTenants('), 'one deliberate cross-tenant read');
        $users = [];
        foreach (self::files() as $file) {
            if (str_contains((string)file_get_contents($file), '->pendingScopes()')) {
                $users[] = substr($file, strlen(self::root()) + 1);
            }
        }
        $this->assertSame(['src/Install/DefaultsBootstrap.php'], $users);
        $this->assertStringContainsString("->withScope(TenantScope::forTenant(\$row['tenant']))", (string)file_get_contents(self::root() . '/src/Install/DefaultsBootstrap.php'));
        foreach (self::SEPARATE_WHERE as $file => $aliases) {
            $code = (string)file_get_contents(self::root() . '/' . $file);
            foreach ($aliases as $alias => $predicate) {
                $this->assertStringContainsString($predicate, $code, $file . ': ' . $alias . ' is scoped in its WHERE');
            }
        }
        $rewardWorker = (string)file_get_contents(self::root() . '/src/Repositories/RewardWorkerRepository.php');
        preg_match_all('/\$(?:this->)?db->(\w+)\(/', $rewardWorker, $workerCalls);
        $this->assertSame(['selectAcrossTenants'], array_values(array_unique($workerCalls[1])), 'the reward worker lists work only through selectAcrossTenants and writes nothing');
        $outbox = (string)file_get_contents(self::root() . '/src/Repositories/OutboxRepository.php');
        preg_match_all('/\$(?:this->)?db->(\w+)\(/', $outbox, $calls);
        $this->assertSame([], array_values(array_filter(array_unique($calls[1]), static fn(string $m): bool => in_array($m, ['select', 'selectOne', 'scalar', 'selectEach', 'selectForUpdate'], true))),
            'the outbox reads only through the explicit *AcrossTenants helpers (each row is processed under its own tenant)');
    }

    /**
     * Aggregates spanning every definition (catalog cards, Overview KPIs, the
     * Hub counters, the leaderboard badge column, achievement sources) join
     * the referenced definition with ITS predicate: a row of this tenant that
     * points at another tenant's definition never counts. (Counts keyed to
     * one already-scoped definition id - e.g. "attempts of quiz :q" - need no
     * join: the id is this tenant's.)
     */
    public function testCrossDefinitionAggregatesJoinTheirScopedDefinition(): void
    {
        $code = static fn(string $f): string => (string)file_get_contents(self::root() . '/src/Repositories/' . $f);
        foreach ([
            'BadgeRepository.php' => ['COUNT(DISTINCT g.user_id) AS n FROM {user_badges} g JOIN {badges} b ON b.id = g.badge_id AND {tenant:b} WHERE {tenant:g}',
                'COUNT(*) AS n FROM {user_badges} g JOIN {badges} b ON b.id = g.badge_id AND {tenant:b} WHERE {tenant:g} AND g.revoked_at IS NULL AND g.awarded_at >= :f'],
            'AchievementRepository.php' => ['COUNT(DISTINCT u.user_id) AS n FROM {user_achievements} u JOIN {achievements} a ON a.id = u.achievement_id AND {tenant:a} WHERE {tenant:u}',
                'COUNT(*) AS n FROM {user_achievements} u JOIN {achievements} a ON a.id = u.achievement_id AND {tenant:a} WHERE {tenant:u} AND u.revoked_at IS NULL AND u.unlocked_at >= :f',
                'FROM {user_achievements} u JOIN {achievements} a ON a.id = u.achievement_id AND {tenant:a} WHERE {tenant:u} AND u.user_id = :u'],
            'ChallengeRepository.php' => ['AS completions FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p}',
                'COUNT(*) AS n FROM {challenge_participants} p JOIN {challenges} c ON c.id = p.challenge_id AND {tenant:c} WHERE {tenant:p} AND p.completed_at >= :f'],
            'PollRepository.php' => ['COUNT(*) AS n FROM {poll_responses} r JOIN {polls} p ON p.id = r.poll_id AND {tenant:p} WHERE {tenant:r} AND r.submitted_at >= :f'],
            'QuizRepository.php' => ['COUNT(*) AS n FROM {quiz_attempts} a JOIN {quizzes} z ON z.id = a.quiz_id AND {tenant:z} WHERE {tenant:a} AND a.status = :s AND a.submitted_at >= :f'],
            'UserBadgeRepository.php' => ['FROM {user_badges} g JOIN {badges} b ON b.id = g.badge_id AND {tenant:b} WHERE {tenant:g} AND g.user_id = :u AND g.revoked_at IS NULL GROUP BY g.badge_id'],
            'LeaderboardRepository.php' => ['FROM {user_badges} ub JOIN {badges} bb ON bb.id = ub.badge_id AND {tenant:bb} WHERE'],
            'AchievementSourceRepository.php' => ['FROM {quiz_attempts} a JOIN {quizzes} z ON z.id = a.quiz_id AND {tenant:z} WHERE {tenant:a} AND a.user_id = :u AND a.status = :s AND a.is_perfect = 1',
                'FROM {poll_responses} r JOIN {polls} p ON p.id = r.poll_id AND {tenant:p} WHERE {tenant:r} AND r.user_id = :u',
                'FROM {quiz_attempts} a JOIN {quizzes} z ON z.id = a.quiz_id AND {tenant:z} WHERE {tenant:a} AND a.user_id = :u AND a.status = :s AND a.passed = 1'],
        ] as $file => $needles) {
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $code($file), $file . ': the aggregate joins its definition under its own predicate');
            }
        }
    }

    public function testTheDeferredM9B2FindingsAreScoped(): void
    {
        $code = static fn(string $f): string => (string)file_get_contents(self::root() . '/src/Repositories/' . $f);
        $this->assertStringContainsString('LEFT JOIN {user_achievements} u ON u.achievement_id = a.id AND u.user_id = :u AND {tenant:u}', $code('AchievementRepository.php'), 'openFor: the learner row is this tenant\'s');
        $this->assertStringContainsString('JOIN {user_achievements} u ON u.achievement_id = a.id AND {tenant:u}', $code('AchievementRepository.php'), 'stats');
        $this->assertSame(2, substr_count($code('AchievementRepository.php'), 'FROM {user_achievements} u WHERE {tenant:u} AND u.achievement_id = a.id'), 'all() / find() unlock counts');
        $this->assertStringContainsString('JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b}', $code('AchievementSourceRepository.php'), 'badge achievement source');
        $this->assertStringContainsString('JOIN {user_badges} g ON g.badge_id = b.id AND {tenant:g}', $code('BadgeRepository.php'), 'badge stats');
        $this->assertSame(2, substr_count($code('BadgeRepository.php'), 'FROM {user_badges} g WHERE {tenant:g} AND g.badge_id = b.id'), 'all() / find() holder counts');
        $this->assertStringContainsString('LEFT JOIN {levels} lv ON lv.id = s.level_id AND {tenant:lv}', $code('LeaderboardRepository.php'), 'leaderboard level (ON keeps the LEFT JOIN)');
    }
}
