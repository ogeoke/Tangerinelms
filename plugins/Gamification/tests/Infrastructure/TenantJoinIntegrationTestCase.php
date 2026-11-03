<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\AchievementSourceRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\LeaderboardRepository;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * Cross-Tenant Join Hardening Audit: read models never resolve or count a
 * row that points across tenants. Every case is an inconsistent row (legacy
 * data, manual edits, old bugs, imports) that the schema's id-only foreign
 * keys allow: a row of one tenant referencing another tenant's definition,
 * with the same learner id on both sides.
 *
 * Each case runs in four directions - Cloud A -> B, Cloud B -> A,
 * Enterprise (tenant_id IS NULL) -> Cloud and Cloud -> Enterprise - and
 * shows the concrete leaked value (another tenant's level name, progress,
 * unlock state, badge category, holder / unlock counts), never only SQL
 * text. Legitimate same-tenant data must stay visible.
 */
abstract class TenantJoinIntegrationTestCase extends M7IntegrationTestCase
{
    /** @return list<array{0: ?int, 1: ?int, 2: string}> [viewer tenant, foreign tenant, label] */
    private function directions(): array
    {
        // Fresh tenants per direction: no direction sees another's legitimate data.
        return [[self::freshTenant(), self::freshTenant(), 'A->B'], [self::freshTenant(), self::freshTenant(), 'B->A'],
            [null, self::freshTenant(), 'Enterprise->Cloud'], [self::freshTenant(), null, 'Cloud->Enterprise']];
    }

    /** The i-th learner of a tenant in direction $n (Enterprise learners are users 1-99, ten per direction). */
    private static function user(?int $tenant, int $i, int $n): int
    {
        return $tenant === null ? 10 + $n * 10 + $i : self::learner($tenant, $i);
    }

    private static function t(?int $tenant): string
    {
        return $tenant === null ? 'NULL' : (string)$tenant;
    }

    private static function table(string $name): string
    {
        return Db::table($name);
    }

    private function goal(?int $tenant, string $name, string $type = 'xp_earned', string $target = '100000'): int
    {
        return (new AchievementCatalogService(self::db($tenant)))->create(['name' => $name, 'description' => 'Goal.', 'icon' => 'trophy', 'type' => $type, 'target' => $target,
            'xp_reward' => '0', 'badge' => '', 'active' => '1', 'assessment_scope' => 'gamification'], self::ADMIN);
    }

    /** A user_achievements row owned by $owner (raw SQL: the inconsistency itself). */
    private static function unlockRow(?int $owner, int $goal, int $user, int $progress, bool $unlocked): void
    {
        self::sql('INSERT INTO ' . self::table('user_achievements') . ' (tenant_id, achievement_id, user_id, current_progress, unlocked_at) VALUES ('
            . self::t($owner) . ", $goal, $user, $progress, " . ($unlocked ? "'2026-09-15 10:00:00'" : 'NULL') . ')');
    }

    /** A user_badges row owned by $owner. */
    private static function grantRow(?int $owner, int $badge, int $user): void
    {
        self::sql('INSERT INTO ' . self::table('user_badges') . ' (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq) VALUES ('
            . self::t($owner) . ", $user, $badge, '2026-09-15 10:00:00', 'manual', 1)");
    }

    /** Finding 1 - AchievementRepository::openFor: another tenant's row on the same learner and goal id. */
    public function testOpenAchievementsIgnoreAnotherTenantsLearnerRows(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = self::user($viewer, 1, $n);
            $hidden = $this->goal($viewer, $label . ' hidden goal');
            $progress = $this->goal($viewer, $label . ' progress goal');
            $own = $this->goal($viewer, $label . ' own goal');
            self::unlockRow($foreign, $hidden, $user, 777, true);    // "unlocked" in the foreign tenant
            self::unlockRow($foreign, $progress, $user, 888, false); // foreign progress
            self::unlockRow($viewer, $own, $user, 5, false);         // legitimate progress
            $open = [];
            foreach ((new AchievementRepository(self::db($viewer)))->openFor($user) as $a) {
                $open[$a['id']] = $a['recorded'];
            }
            $this->assertArrayHasKey($hidden, $open, $label . ': a foreign unlock never hides this tenant\'s achievement');
            $this->assertNull($open[$hidden], $label . ': no foreign progress (777)');
            $this->assertArrayHasKey($progress, $open, $label);
            $this->assertNull($open[$progress], $label . ': a foreign row\'s progress (888) never becomes this learner\'s');
            $this->assertSame(5, $open[$own] ?? null, $label . ': legitimate progress stays');
        }
    }

    /** Finding 2 (+ all() / find()) - achievement unlock counts never include another tenant's rows. */
    public function testAchievementCountsIgnoreAnotherTenantsUnlocks(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $goal = $this->goal($viewer, $label . ' counted goal');
            foreach ([1, 2, 3] as $i) {
                self::unlockRow($foreign, $goal, self::user($foreign, $i, $n), 1, true);
            }
            $repo = new AchievementRepository(self::db($viewer));
            $this->assertNull($repo->stats()['top'], $label . ': three foreign unlocks never make the most-unlocked achievement');
            $this->assertSame(0, $repo->find($goal)['unlocked_count'], $label . ': find() counts only this tenant\'s unlocks');
            $this->assertSame(0, array_column($repo->all(), 'unlocked_count', 'id')[$goal], $label . ': all() likewise');
            // A legitimate unlock still counts.
            self::unlockRow($viewer, $goal, self::user($viewer, 2, $n), 1, true);
            $this->assertSame(['id' => $goal, 'name' => $label . ' counted goal', 'unlocked' => 1], $repo->stats()['top'], $label);
            $this->assertSame(1, $repo->find($goal)['unlocked_count'], $label);
            $this->assertSame(1, array_column($repo->all(), 'unlocked_count', 'id')[$goal], $label);
        }
    }

    /** Finding 3 - AchievementSourceRepository::badges: a grant row pointing at another tenant's badge. */
    public function testBadgeAchievementSourceIgnoresAnotherTenantsBadges(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = self::user($viewer, 3, $n);
            $theirs = $this->newBadge($foreign, $label . ' foreign badge', 'Special');
            $mine = $this->newBadge($viewer, $label . ' own badge', 'Onboarding');
            self::grantRow($viewer, $theirs, $user); // this tenant's row, another tenant's badge
            self::grantRow($viewer, $mine, $user);
            $sources = new AchievementSourceRepository(self::db($viewer));
            $count = static fn(?string $scope): ?int => $sources->count($user, ['type' => 'badge_earned', 'scope_ref' => $scope, 'config' => []]);
            $this->assertSame(0, $count('category:Special'), $label . ': another tenant\'s badge category never credits this learner');
            $this->assertSame(1, $count(null), $label . ': only badges of this tenant count');
            $this->assertSame(1, $count('category:Onboarding'), $label . ': a legitimate badge still counts');
        }
    }

    /** Finding 4 (+ all() / find()) - badge holder counts never include another tenant's grants. */
    public function testBadgeHolderCountsIgnoreAnotherTenantsGrants(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $badge = $this->newBadge($viewer, $label . ' held badge', 'Learning', 5);
            foreach ([1, 2, 3] as $i) {
                self::grantRow($foreign, $badge, self::user($foreign, $i, $n));
            }
            $repo = new BadgeRepository(self::db($viewer));
            $this->assertSame([], array_values(array_filter($repo->stats()['top'], static fn($r) => $r['id'] === $badge)), $label . ': three foreign grants never make a top badge');
            $this->assertSame(0, $repo->find($badge)['earned_count'], $label . ': find() counts only this tenant\'s holders');
            $this->assertSame(0, array_column($repo->all(), 'earned_count', 'id')[$badge], $label . ': all() likewise');
            self::grantRow($viewer, $badge, self::user($viewer, 4, $n));
            $top = array_values(array_filter($repo->stats()['top'], static fn($r) => $r['id'] === $badge));
            $this->assertSame(1, $top[0]['holders'] ?? null, $label . ': a legitimate holder still counts');
            $this->assertSame(1, $repo->find($badge)['earned_count'], $label);
            $this->assertSame(1, array_column($repo->all(), 'earned_count', 'id')[$badge], $label);
        }
    }

    /**
     * Count / page / hydration parity: with this tenant's rows pointing at
     * every kind of foreign object, each server-side paginated model reports
     * exactly the rows it returns (no count that hydration later drops), with
     * and without a search.
     */
    public function testPaginatedModelsCountExactlyTheRowsTheyReturn(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = self::user($viewer, 7, $n);
            self::learnerName($user, 'Count' . $n, 'Er');
            $db = self::db($viewer);
            $theirBadge = $this->newBadge($foreign, $label . ' foreign badge', 'Learning');
            $theirGoal = $this->goal($foreign, $label . ' foreign goal');
            $theirLevel = self::db($foreign)->insert('levels', ['level_number' => SqlValue::int(700 + $n), 'name' => SqlValue::string($label . ' foreign level'), 'min_xp' => SqlValue::int(7000000 + $n)]);
            self::grantRow($viewer, $theirBadge, $user);
            self::unlockRow($viewer, $theirGoal, $user, 1, true);
            self::sql('INSERT INTO ' . self::table('user_state') . ' (tenant_id, user_id, xp_total, xp_earned_total, level_id) VALUES (' . self::t($viewer) . ", $user, 70, 70, $theirLevel)");
            $this->award($viewer, $user, 70);
            foreach (['', 'Count' . $n] as $q) {
                $board = new LeaderboardRepository($db);
                $this->assertSame($board->count(null, $q), count($board->page(null, $q, 1000, 0)), $label . ': leaderboard count = rows (q="' . $q . '")');
                $activity = new \Plugin\Gamification\Repositories\ActivityRepository($db);
                $this->assertSame($activity->count($user, null, false, ''), count($activity->page($user, null, false, '', 1000, 0)), $label . ': activity count = rows');
                $directory = new \Plugin\Gamification\Repositories\LearnerDirectoryRepository($db);
                $this->assertSame($directory->count($q, null, null), count($directory->page($q, null, null, 1000, 0)), $label . ': directory count = rows (q="' . $q . '")');
                $tx = new \Plugin\Gamification\Repositories\TransactionRepository($db);
                $f = $q === '' ? ['user' => $user] : ['user' => $user, 'q' => $q];
                $this->assertSame($tx->count($f), count($tx->page($f, 'newest', 1000, 0)), $label . ': transactions count = rows (q="' . $q . '")');
            }
            $this->assertSame(1, (new \Plugin\Gamification\Repositories\TransactionRepository($db))->count(['user' => $user]), $label . ': only the legitimate award, never the foreign-badge / foreign-goal grant rows');
        }
    }

    /**
     * Write and event paths: every write resolves the objects it references
     * under the trusted scope first. Another tenant's badge, achievement,
     * challenge, poll or quiz id - passed directly, or stored in this
     * tenant's rule by an inconsistent edit - never writes a row against it.
     */
    public function testWriteAndEventPathsNeverResolveAnotherTenantsObjects(): void
    {
        $terms = new TerminologyService('XP', 'XP');
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = self::user($viewer, 8, $n);
            $fdb = self::db($foreign);
            $badge = $this->newBadge($foreign, $label . ' foreign badge', 'Learning');
            $goal = $this->goal($foreign, $label . ' foreign goal');
            $challenge = $fdb->insert('challenges', ['title' => SqlValue::string($label . ' foreign challenge'), 'challenge_type' => SqlValue::string('milestone'), 'target' => SqlValue::int(3), 'status' => SqlValue::string('active')]);
            $poll = $fdb->insert('polls', ['question' => SqlValue::string($label . ' foreign poll'), 'status' => SqlValue::string('active')]);
            $quiz = $this->quiz($foreign, $label . ' foreign quiz');
            $db = self::db($viewer);
            // Refused as NOT FOUND (the scoped lookup), not by some unrelated validation.
            $refused = static function (callable $write): bool {
                try {
                    $write();
                } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
                    return $e->status() === \Plugin\Gamification\Catalog\CatalogException::NOT_FOUND;
                }
                return false;
            };
            $this->assertTrue($refused(fn() => (new \Plugin\Gamification\Services\BadgeService($db))->grantAutomatic($user, $badge, 'rule', 'rule:x' . $n)), $label . ': automatic badge grant');
            $this->assertTrue($refused(fn() => (new \Plugin\Gamification\Services\BadgeService($db))->grantManual($user, $badge, self::ADMIN, 'test')), $label . ': manual badge grant');
            $this->assertTrue($refused(fn() => (new \Plugin\Gamification\Services\AchievementService($db))->unlockAutomatic($user, $goal)), $label . ': achievement unlock');
            $this->assertTrue($refused(fn() => (new \Plugin\Gamification\Services\ChallengeLearnerService($db, $terms))->join($challenge, $user)), $label . ': challenge join');
            $this->assertTrue($refused(fn() => (new \Plugin\Gamification\Services\PollResponseService($db, $terms))->respond($poll, $user, ['option' => 1])), $label . ': poll response');
            $this->assertTrue($refused(fn() => (new \Plugin\Gamification\Services\QuizAttemptService($db, $terms))->start($quiz, $user)), $label . ': quiz attempt');
            // A rule of this tenant whose stored badge id was edited to another tenant's badge.
            $own = $this->newBadge($viewer, $label . ' own badge', 'Learning');
            $rule = (new \Plugin\Gamification\Services\RuleCatalogService($db))->create(['name' => $label . ' rule', 'event' => 'course.completed', 'conditions' => '[]',
                'rewards' => json_encode([['type' => 'badge', 'badge' => (string)$own]]), 'frequency' => 'once_per_course', 'max_per_learner' => '', 'cooldown_hours' => '0'], self::ADMIN);
            $e = $this->refused(fn() => (new \Plugin\Gamification\Services\RuleCatalogService($db))->create(['name' => $label . ' bad rule', 'event' => 'course.completed', 'conditions' => '[]',
                'rewards' => json_encode([['type' => 'badge', 'badge' => (string)$badge]]), 'frequency' => 'once_per_course', 'max_per_learner' => '', 'cooldown_hours' => '0'], self::ADMIN));
            $this->assertSame('Select a badge from the list.', $e->fields()['rewards'] ?? null, $label . ': a rule cannot be saved with another tenant\'s badge');
            self::sql('UPDATE ' . self::table('rules') . ' SET actions_json = ' . "'" . json_encode(['xp' => 0, 'badge_id' => $badge]) . "'" . ' WHERE id = ' . $rule);
            try {
                (new \Plugin\Gamification\Services\RuleEngine($db, null, new \DateTimeZone('UTC')))->handle(\Plugin\Gamification\Events\NormalizedEvent::create('course.completed', $user, new \DateTimeImmutable('2026-09-29 10:00:00', new \DateTimeZone('UTC')), ['course_id' => 55], ''));
            } catch (\Throwable $e) {
                // refusing is fine; writing is not
            }
            foreach (['user_badges' => "badge_id = $badge", 'user_achievements' => "achievement_id = $goal", 'challenge_participants' => "challenge_id = $challenge", 'poll_responses' => "poll_id = $poll", 'quiz_attempts' => "quiz_id = $quiz"] as $table => $where) {
                $this->assertSame(0, $this->rows($table, $where), $label . ': no ' . $table . ' row was written against another tenant\'s object');
            }
        }
    }

    /**
     * M9B2 hardening, reward ledger joins (Activity badge / achievement
     * branches): a legitimate grant or unlock of this tenant whose ledger_id
     * points at another tenant's ledger row never shows that row's XP.
     * (The M9B2 test made the definition foreign too, which already hid the
     * row - so the ledger predicate had no behavioural test of its own.)
     */
    public function testActivityNeverShowsAnotherTenantsRewardEntry(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = self::user($viewer, 8, $n); // the write-path test leaves learner 8 without rows
            $badge = $this->newBadge($viewer, $label . ' own badge', 'Learning');
            $goal = $this->goal($viewer, $label . ' own goal');
            $amount = 6543 + 111 * $n;
            $ledger = static fn(?int $t, int $xp): int => self::db($t)->insert('xp_ledger', ['user_id' => SqlValue::int($user), 'entry_type' => SqlValue::string('award'), 'amount' => SqlValue::int($xp),
                'applied_amount' => SqlValue::int($xp), 'balance_after' => SqlValue::int($xp), 'source_type' => SqlValue::string('badge'), 'description' => SqlValue::string('reward')]);
            $theirs = $ledger($foreign, $amount);
            self::sql('INSERT INTO ' . self::table('user_badges') . ' (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq, ledger_id) VALUES (' . self::t($viewer) . ", $user, $badge, '2026-09-15 10:00:00', 'manual', 1, $theirs)");
            self::sql('INSERT INTO ' . self::table('user_achievements') . ' (tenant_id, achievement_id, user_id, current_progress, unlocked_at, ledger_id) VALUES (' . self::t($viewer) . ", $goal, $user, 1, '2026-09-15 10:00:00', $theirs)");
            $activity = new \Plugin\Gamification\Services\ActivityService(self::db($viewer), new TerminologyService('XP', 'XP'));
            $outputs = [json_encode($activity->page($user, [])), json_encode($activity->recent(50)), json_encode($activity->forLearner($user, 50))];
            foreach ($outputs as $i => $out) {
                $this->assertStringContainsString($label . ' own badge', $out, $label . ': the legitimate grant is listed (output ' . $i . ')');
                $this->assertStringContainsString($label . ' own goal', $out, $label . ': the legitimate unlock is listed (output ' . $i . ')');
                $this->assertStringNotContainsString(number_format($amount), $out, $label . ': another tenant\'s reward entry never shows (output ' . $i . ')');
                $this->assertStringNotContainsString('"xp":' . $amount, $out, $label . ' (output ' . $i . ')');
            }
        }
    }

    /**
     * M9B2 hardening, Learner Summary badges / achievements earned: this
     * tenant's rows pointing at another tenant's badge or achievement never
     * count (the M9B1 fixture's foreign achievement id did not exist, so the
     * achievement predicate had no behavioural test of its own).
     */
    public function testLearnerSummaryCountsOnlyThisTenantsBadgesAndAchievements(): void
    {
        // The report definitions read the terminology singleton (Tangerine365 settings outside tests).
        (new \ReflectionProperty(TerminologyService::class, 'current'))->setValue(null, new TerminologyService('XP', 'XP'));
        try {
            $this->learnerSummaryCases();
        } finally {
            TerminologyService::reset();
        }
    }

    private function learnerSummaryCases(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = self::user($viewer, 9, $n);
            self::learnerName($user, 'Sum' . $n, 'Mary');
            foreach ([[$this->newBadge($viewer, $label . ' own badge', 'Learning'), $this->goal($viewer, $label . ' own goal')],
                         [$this->newBadge($foreign, $label . ' foreign badge', 'Learning'), $this->goal($foreign, $label . ' foreign goal')]] as [$badge, $goal]) {
                self::grantRow($viewer, $badge, $user);
                self::unlockRow($viewer, $goal, $user, 1, true);
            }
            $catalog = new \Plugin\Gamification\Reports\ReportCatalog(self::db($viewer), new TerminologyService('XP', 'XP'));
            $p = \Plugin\Gamification\Support\GamificationReports::normalize(['report' => 'learner_summary', 'learner' => (string)$user, 'range' => 'custom', 'from' => '2000-01-01', 'to' => '2099-12-31'], $catalog, '2026-10-07');
            $this->assertSame([], $p['errors'], $label);
            $result = \Plugin\Gamification\Support\GamificationReports::run($p, $catalog, true);
            $rows = iterator_to_array((static fn() => yield from $result['rows'])(), false);
            $this->assertSame([[1, 1]], array_map(static fn($r) => [$r['badges'], $r['achievements']], $rows), $label . ': badges / achievements earned count only this tenant\'s definitions');
        }
    }

    /**
     * Full-scan class: aggregates that span every definition (catalog cards,
     * Overview KPIs, the Hub counters, the leaderboard's badge column,
     * achievement sources) never count this tenant's own rows that point at
     * another tenant's badge, achievement, challenge, poll or quiz - the same
     * rule as Figures / Learner Summary / Transactions (M9B2): a referenced
     * definition is scoped independently. Legitimate rows still count.
     */
    public function testCrossDefinitionAggregatesIgnoreRowsPointingAtAnotherTenant(): void
    {
        $now = new \DateTimeImmutable('now');
        $at = $now->modify('-1 hour')->format('Y-m-d H:i:s');
        $window = [$now->modify('-1 day'), $now->modify('+1 day')];
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = $viewer === null ? 60 + $n : self::learner($viewer, 4); // an Enterprise learner no other case uses
            $db = self::db($viewer);
            $fdb = self::db($foreign);
            self::sql('INSERT INTO ' . self::table('user_state') . ' (tenant_id, user_id, xp_total, xp_earned_total) VALUES (' . self::t($viewer) . ", $user, 10, 10)");
            $fBadge = $this->newBadge($foreign, $label . ' foreign badge', 'Learning');
            $fGoal = $this->goal($foreign, $label . ' foreign goal');
            $fChallenge = $fdb->insert('challenges', ['title' => SqlValue::string($label . ' fc'), 'challenge_type' => SqlValue::string('milestone'), 'target' => SqlValue::int(3), 'status' => SqlValue::string('active')]);
            $fPoll = $fdb->insert('polls', ['question' => SqlValue::string($label . ' fp'), 'status' => SqlValue::string('active')]);
            $fQuiz = $this->quiz($foreign, $label . ' fq');
            $v = self::t($viewer);
            $badges = new BadgeRepository($db);
            $goals = new AchievementRepository($db);
            $sources = new AchievementSourceRepository($db);
            $source = static fn(string $type, ?string $scope = null): ?int => $sources->count($user, ['type' => $type, 'scope_ref' => $scope, 'config' => []]);
            $observe = fn(): array => [
                'badge holders' => $badges->stats()['holders'],
                'badges awarded (Overview, cards)' => $badges->awardedBetween(...$window),
                'achievement learners' => $goals->stats()['learners'],
                'achievements unlocked (Overview, cards)' => $goals->unlockedBetween(...$window),
                'challenge totals' => array_values((new \Plugin\Gamification\Repositories\ChallengeRepository($db))->totals()),
                'challenge completions (Overview)' => (new \Plugin\Gamification\Repositories\ChallengeRepository($db))->completionsBetween(...$window),
                'poll responses (Overview)' => (new \Plugin\Gamification\Repositories\PollRepository($db))->responsesBetween(...$window),
                'quiz attempts (Overview)' => (new \Plugin\Gamification\Repositories\QuizRepository($db))->attemptsBetween(...$window),
                'Hub counters' => array_values((new \Plugin\Gamification\Services\LearnerCatalogService($db, $this->badgeCatalog($viewer), "/files"))->counts($user)),
                'leaderboard badges' => array_column((new LeaderboardRepository($db))->page(null, null, 1000, 0, $user), 'badges'),
                'source perfect_quiz' => $source('perfect_quiz'),
                'source quiz_passed' => $source('quiz_passed', 'gamification'),
                'source poll_answered' => $source('poll_answered'),
            ];
            // Relative to what the tenant already holds (the Enterprise tenant is shared by the other cases).
            $before = $observe();
            // THIS tenant's rows referencing the foreign definitions (the inconsistency).
            self::sql('INSERT INTO ' . self::table('user_badges') . " (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq) VALUES ($v, $user, $fBadge, '$at', 'manual', 1)");
            self::sql('INSERT INTO ' . self::table('user_achievements') . " (tenant_id, achievement_id, user_id, current_progress, unlocked_at) VALUES ($v, $fGoal, $user, 1, '$at')");
            self::sql('INSERT INTO ' . self::table('challenge_participants') . " (tenant_id, challenge_id, user_id, progress, joined_at, completed_at) VALUES ($v, $fChallenge, $user, 3, '$at', '$at')");
            self::sql('INSERT INTO ' . self::table('poll_responses') . " (tenant_id, poll_id, user_id, submitted_at) VALUES ($v, $fPoll, $user, '$at')");
            self::sql('INSERT INTO ' . self::table('quiz_attempts') . " (tenant_id, quiz_id, user_id, attempt_number, status, started_at, submitted_at, score_pct, passed, is_perfect) VALUES ($v, $fQuiz, $user, 1, 'completed', '$at', '$at', 100, 1, 1)");
            $this->assertSame($before, $observe(), $label . ': rows pointing at another tenant\'s definitions never count');
            // The same rows against this tenant's own definitions count.
            $badge = $this->newBadge($viewer, $label . ' own badge', 'Learning');
            $goal = $this->goal($viewer, $label . ' own goal');
            $challenge = $db->insert('challenges', ['title' => SqlValue::string($label . ' oc'), 'challenge_type' => SqlValue::string('milestone'), 'target' => SqlValue::int(3), 'status' => SqlValue::string('active')]);
            $poll = $db->insert('polls', ['question' => SqlValue::string($label . ' op'), 'status' => SqlValue::string('active')]);
            $quiz = $this->quiz($viewer, $label . ' oq');
            self::sql('INSERT INTO ' . self::table('user_badges') . " (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq) VALUES ($v, $user, $badge, '$at', 'manual', 1)");
            self::sql('INSERT INTO ' . self::table('user_achievements') . " (tenant_id, achievement_id, user_id, current_progress, unlocked_at) VALUES ($v, $goal, $user, 1, '$at')");
            self::sql('INSERT INTO ' . self::table('challenge_participants') . " (tenant_id, challenge_id, user_id, progress, joined_at, completed_at) VALUES ($v, $challenge, $user, 3, '$at', '$at')");
            self::sql('INSERT INTO ' . self::table('poll_responses') . " (tenant_id, poll_id, user_id, submitted_at) VALUES ($v, $poll, $user, '$at')");
            self::sql('INSERT INTO ' . self::table('quiz_attempts') . " (tenant_id, quiz_id, user_id, attempt_number, status, started_at, submitted_at, score_pct, passed, is_perfect) VALUES ($v, $quiz, $user, 1, 'completed', '$at', '$at', 100, 1, 1)");
            $plus = static fn(array $base, array $delta): array => array_map(static fn($x, $d) => is_array($x) ? array_map(static fn($y, $e) => $y + $e, $x, $d) : $x + $d, $base, $delta);
            $m = (int)str_starts_with($at, date('Y-m'));
            $expected = array_combine(array_keys($before), $plus($before, [1, 1, 1, 1, [1, 1, 1], 1, 1, 1, [1, $m, 1, $m], [1], 1, 1, 1]));
            $this->assertSame($expected, $observe(), $label . ': legitimate rows still count');
        }
    }

    /** Finding 5 - LeaderboardRepository::page: a state row pointing at another tenant's level. */
    public function testLeaderboardNeverShowsAnotherTenantsLevel(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = self::user($viewer, 5, $n);
            $peer = self::user($viewer, 6, $n);
            self::learnerName($user, 'Lead' . $n, 'Er');
            self::learnerName($peer, 'Peer' . $n, 'Er');
            $theirs = self::db($foreign)->insert('levels', ['level_number' => SqlValue::int(900 + $n), 'name' => SqlValue::string($label . ' FOREIGN LEVEL'), 'min_xp' => SqlValue::int(9000000 + $n)]);
            $mine = self::db($viewer)->insert('levels', ['level_number' => SqlValue::int(800 + $n), 'name' => SqlValue::string($label . ' own level'), 'min_xp' => SqlValue::int(8000000 + $n)]);
            foreach ([[$user, 9500, $theirs], [$peer, 9400, $mine]] as [$u, $xp, $level]) {
                self::sql('INSERT INTO ' . self::table('user_state') . " (tenant_id, user_id, xp_total, xp_earned_total, level_id) VALUES (" . self::t($viewer) . ", $u, $xp, $xp, $level)");
            }
            $rows = array_column((new LeaderboardRepository(self::db($viewer)))->page(null, null, 50, 0), null, 'user_id');
            $this->assertArrayHasKey($user, $rows, $label . ': the learner stays on the board (LEFT JOIN semantics kept)');
            $this->assertSame('', $rows[$user]['level_name'], $label . ': another tenant\'s level name never shows');
            $this->assertNull($rows[$user]['level_number'], $label . ': nor its number');
            $this->assertSame($label . ' own level', $rows[$peer]['level_name'], $label . ': a legitimate level still shows');
            $service = new LeaderboardService(self::db($viewer), new SettingsService(self::db($viewer)), new TerminologyService('XP', 'XP'));
            $this->assertStringNotContainsString('FOREIGN LEVEL', (string)json_encode($service->standings($user, ['period' => 'all'])), $label . ': the learner Leaderboard');
            $this->assertNotContains(900 + $n, array_column($service->adminStandings([], 50)['standings'], 'level'), $label . ': the admin Leaderboards page');
        }
    }

    /**
     * Tenant-Aware Grant Uniqueness: a stray row of another tenant on this
     * tenant's badge / achievement (same learner id, same grant number) no
     * longer collides with the legitimate grant or unlock - the unique keys
     * include the tenant (Enterprise NULL as its own tenant). Duplicates
     * within one tenant are still refused by the keys, and the domain rules
     * (max_obtainable, one unlock per learner) are unchanged.
     */
    public function testAnotherTenantsStrayRowNeverBlocksALegitimateGrantOrUnlock(): void
    {
        foreach ($this->directions() as $n => [$viewer, $foreign, $label]) {
            $user = self::user($viewer, $viewer === null ? 0 : 9, $n); // fresh Cloud tenant; Enterprise learner 0 is used by no other case
            $db = self::db($viewer);
            $once = $this->newBadge($viewer, $label . ' once badge');
            $twice = $this->newBadge($viewer, $label . ' repeatable badge', 'Learning', 2);
            $goal = $this->goal($viewer, $label . ' goal');
            // The stray rows: another tenant, this tenant's definitions and learner id, grant number 1.
            self::grantRow($foreign, $once, $user);
            self::grantRow($foreign, $twice, $user);
            self::sql('INSERT INTO ' . self::table('user_badges') . ' (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq) VALUES ('
                . self::t($foreign) . ", $user, $twice, '2026-09-15 10:00:00', 'manual', 2)");
            self::unlockRow($foreign, $goal, $user, 1, true);

            $badges = new \Plugin\Gamification\Services\BadgeService($db);
            $first = $badges->grantManual($user, $once, self::ADMIN, 'test');
            $this->assertSame([\Plugin\Gamification\Rewards\GrantResult::GRANTED, 1], [$first->status, $first->sequence], $label . ': the legitimate grant is not blocked by the stray row');
            $this->assertSame([\Plugin\Gamification\Rewards\GrantResult::GRANTED, 1], [($r = $badges->grantAutomatic($user, $twice, 'rule', 'rule:tu' . $n, 'a'))->status, $r->sequence], $label . ': repeatable, first grant');
            $this->assertSame([\Plugin\Gamification\Rewards\GrantResult::GRANTED, 2], [($r = $badges->grantAutomatic($user, $twice, 'rule', 'rule:tu' . $n, 'b'))->status, $r->sequence], $label . ': repeatable, second grant (the stray seq 2 is no obstacle)');
            $this->assertSame(\Plugin\Gamification\Rewards\GrantResult::LIMIT, $badges->grantAutomatic($user, $twice, 'rule', 'rule:tu' . $n, 'c')->status, $label . ': max_obtainable unchanged');
            $this->refused(fn() => $badges->grantManual($user, $once, self::ADMIN, 'again'), \Plugin\Gamification\Catalog\CatalogException::CONFLICT); // max_obtainable
            $unlock = (new \Plugin\Gamification\Services\AchievementService($db))->unlockManual($user, $goal, self::ADMIN, 'test');
            $this->assertSame(\Plugin\Gamification\Rewards\GrantResult::GRANTED, $unlock->status, $label . ': the legitimate unlock is not blocked by the stray row');

            $owner = $viewer === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $viewer;
            $this->assertSame(1, $this->rows('user_badges', "$owner AND badge_id = $once AND user_id = $user"), $label);
            $this->assertSame(2, $this->rows('user_badges', "$owner AND badge_id = $twice AND user_id = $user"), $label);
            $this->assertSame(1, $this->rows('user_achievements', "$owner AND achievement_id = $goal AND user_id = $user AND unlocked_at IS NOT NULL"), $label);
            $this->assertSame(4, $this->rows('user_badges', "user_id = $user AND badge_id IN ($once, $twice) AND " . ($foreign === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $foreign))
                + $this->rows('user_achievements', "user_id = $user AND achievement_id = $goal AND " . ($foreign === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $foreign)), $label . ': the stray rows are untouched');
            // Same-tenant duplicates are still refused by the keys themselves.
            foreach (['INSERT INTO ' . self::table('user_badges') . ' (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq) VALUES (' . self::t($viewer) . ", $user, $once, '2026-09-15 10:00:00', 'manual', 1)",
                'INSERT INTO ' . self::table('user_achievements') . ' (tenant_id, achievement_id, user_id, current_progress) VALUES (' . self::t($viewer) . ", $goal, $user, 0)"] as $sql) {
                $this->assertNotNull(self::$raw->exec($sql), $label . ': a same-tenant duplicate is refused: ' . $sql);
            }
        }
    }
}
