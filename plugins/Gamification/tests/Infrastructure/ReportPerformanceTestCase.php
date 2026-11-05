<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Reports\ReportCatalog;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Support\GamificationReportExporter;
use Plugin\Gamification\Support\GamificationReports;

/**
 * M9 measurement (run with GMF_PERF=1): one tenant with 10,000 learners,
 * 110,000 ledger rows, 10,000 badge grants (1,000 revoked), 5,000
 * achievement unlocks, 4,000 challenge participations (2,000 completed),
 * 4,000 completed quiz attempts (2,000 passed), 2,000 named poll answers,
 * 3,000 anonymous poll answers and 10,000 Tangerine365 enrolments (5,000
 * completed). Times all eight reports - page 1, search, a sort, a deep
 * page, a filter - and their full CSV exports (plus Excel and a capped
 * PDF), and checks totals against the data.
 * Prints the timings and the export memory; fails only on an unreasonable
 * regression.
 */
abstract class ReportPerformanceTestCase extends M7IntegrationTestCase
{
    private const LEARNERS = 10000;
    private const ROWS_PER_LEARNER = 11;
    private const FIRST = 500000;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('GMF_PERF') !== '1') {
            $this->markTestSkipped('Performance measurement: run with GMF_PERF=1.');
        }
        (new \ReflectionProperty(TerminologyService::class, 'current'))->setValue(null, new TerminologyService('XP', 'XP'));
    }

    protected function tearDown(): void
    {
        TerminologyService::reset();
        parent::tearDown();
    }

    private static function bulk(string $table, array $columns, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            self::$raw->exec('INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES ' . implode(', ', array_map(static fn($r) => '(' . implode(', ', $r) . ')', $chunk)));
        }
    }

    public function testReportsAtTenThousandLearnersAndHundredThousandLedgerRows(): void
    {
        $t = 7097;
        $db = self::db($t);
        (new LevelCatalogService($db))->ensureDefaults();
        $levels = array_column($db->select('SELECT id, level_number FROM {levels} WHERE {tenant} ORDER BY min_xp'), 'id', 'level_number');
        $badge = $this->newBadge($t, 'Perf Badge', 'Learning', 1, 10);
        $goal = (new AchievementCatalogService($db))->create(['name' => 'Perf Goal', 'description' => 'Goal.', 'icon' => 'trophy', 'type' => 'xp_earned', 'target' => '1000000', 'xp_reward' => '0', 'badge' => '', 'active' => '1', 'assessment_scope' => 'gamification'], self::ADMIN);
        $challenge = $db->insert('challenges', ['title' => 'Perf challenge', 'challenge_type' => 'activity', 'status' => 'active']);
        $quiz = $this->quiz($t, 'Perf quiz');
        $poll = $db->insert('polls', ['question' => 'Perf poll', 'status' => 'active']);
        $anonPoll = $db->insert('polls', ['question' => 'Perf anonymous survey', 'status' => 'active', 'is_anonymous' => 1]);
        $course = 880000;
        self::$raw->exec('INSERT INTO learning_course (idCourse, name) VALUES (' . $course . ", 'Perf course'), (" . ($course + 1) . ", 'Perf course 2')");
        $courseRows = $anonymous = [];
        $start = microtime(true);
        $users = $ledger = $state = $grants = $unlocks = $parts = $attempts = $answers = [];
        $dates = ['2026-01-10 09:00:00', '2026-02-11 09:00:00', '2026-03-02 09:00:00', '2026-03-10 09:00:00', '2026-03-12 09:00:00'];
        for ($i = 0; $i < self::LEARNERS; $i++) {
            $u = self::FIRST + $i;
            $users[] = [$u, $t, "'L" . ($i % 97) . "'", "'Learner$i'", "'/rperf$i'", "'rperf$i@example.test'", $i % 50 === 0 ? 0 : 1];
            $balance = 0;
            for ($k = 0; $k < self::ROWS_PER_LEARNER; $k++) {
                $amount = (($i * 7 + $k * 13) % 50 + 1) * 10;
                $balance += $amount;
                $ledger[] = [$t, $u, "'award'", $amount, $amount, $balance, "'rule'", "'Rule: Perf $k'", "'course.completed'", "'" . $dates[($i + $k) % count($dates)] . "'"];
            }
            $level = $balance >= 3500 ? 4 : ($balance >= 1500 ? 3 : ($balance >= 500 ? 2 : 1));
            $state[] = [$t, $u, $balance, $balance, $levels[$level]];
            $grants[] = [$t, $u, $badge, "'2026-03-0" . (1 + $i % 9) . " 10:00:00'", "'manual'", 1, $i % 10 === 0 ? "'2026-03-12 10:00:00'" : 'NULL'];
            if ($i % 2 === 0) {
                $unlocks[] = [$t, $goal, $u, 1, "'2026-03-05 10:00:00'"];
            }
            if ($i % 5 === 0) {
                $parts[] = [$t, $challenge, $u, 1, "'2026-03-01 10:00:00'", "'2026-03-04 10:00:00'"];
                $attempts[] = [$t, $quiz, $u, 1, "'completed'", "'2026-03-06 10:00:00'", "'2026-03-06 10:05:00'", 4, 4, 100, 1, 1];
                $answers[] = [$t, $poll, $u, "'2026-03-07 10:00:00'"];
            }
            if ($i % 5 === 1) {
                $parts[] = [$t, $challenge, $u, 0, "'2026-03-02 10:00:00'", 'NULL'];
                $attempts[] = [$t, $quiz, $u, 1, "'completed'", "'2026-03-06 10:00:00'", "'2026-03-06 10:05:00'", 4, 1, 25, 0, 0];
            }
            if ($i % 10 < 3) {
                $anonymous[] = [$t, $anonPoll, $u, "'2026-03-08 10:00:00'"];
            }
            $courseRows[] = [$u, $course, 3, "'2026-01-05 09:00:00'", $i % 2 === 0 ? "'2026-03-0" . (1 + $i % 9) . " 12:00:00'" : 'NULL', $i % 2 === 0 ? 2 : 1, 0];
        }
        self::bulk('core_user', ['idst', 'tenant_id', 'firstname', 'lastname', 'userid', 'email', 'valid'], $users);
        self::bulk('learning_gamification_xp_ledger', ['tenant_id', 'user_id', 'entry_type', 'amount', 'applied_amount', 'balance_after', 'source_type', 'description', 'event_name', 'created_at'], $ledger);
        self::bulk('learning_gamification_user_state', ['tenant_id', 'user_id', 'xp_total', 'xp_earned_total', 'level_id'], $state);
        self::bulk('learning_gamification_user_badges', ['tenant_id', 'user_id', 'badge_id', 'awarded_at', 'source_type', 'grant_seq', 'revoked_at'], $grants);
        self::bulk('learning_gamification_user_achievements', ['tenant_id', 'achievement_id', 'user_id', 'current_progress', 'unlocked_at'], $unlocks);
        self::bulk('learning_gamification_challenge_participants', ['tenant_id', 'challenge_id', 'user_id', 'progress', 'joined_at', 'completed_at'], $parts);
        self::bulk('learning_gamification_quiz_attempts', ['tenant_id', 'quiz_id', 'user_id', 'attempt_number', 'status', 'started_at', 'submitted_at', 'question_count', 'correct_count', 'score_pct', 'passed', 'is_perfect'], $attempts);
        self::bulk('learning_gamification_poll_responses', ['tenant_id', 'poll_id', 'user_id', 'submitted_at'], $answers);
        self::bulk('learning_gamification_poll_responses', ['tenant_id', 'poll_id', 'user_id', 'submitted_at'], $anonymous);
        self::bulk('learning_courseuser', ['idUser', 'idCourse', 'level', 'date_inscr', 'date_complete', 'status', 'waiting'], $courseRows);
        $loaded = microtime(true) - $start;

        $catalog = new ReportCatalog($db, new TerminologyService('XP', 'XP'));
        $march = ['range' => 'custom', 'from' => '2026-03-01', 'to' => '2026-03-31'];
        $run = static function (array $in, bool $all = false) use ($catalog): array {
            $p = GamificationReports::normalize($in, $catalog, '2026-03-15');
            return GamificationReports::run($p, $catalog, $all);
        };
        $time = static function (callable $work): array {
            $work(); // warm
            $s = microtime(true);
            $result = $work();
            return [$result, round((microtime(true) - $s) * 1000, 1)];
        };
        $ms = [];
        $mem = [];
        $export = function (array $in, string $label, int $expected) use ($run, &$ms, &$mem): void {
            $base = memory_get_usage();
            memory_reset_peak_usage();
            $s = microtime(true);
            $out = fopen('php://temp', 'w+');
            GamificationReportExporter::csv($run($in, true), $out);
            $lines = 0;
            rewind($out);
            while (fgets($out) !== false) {
                $lines++;
            }
            fclose($out);
            $ms[$label . ' CSV export'] = round((microtime(true) - $s) * 1000, 1);
            $mem[$label . ' CSV peak growth KB'] = round((memory_get_peak_usage() - $base) / 1024);
            $this->assertGreaterThanOrEqual($expected + 1, $lines, $label . ': every row exported (+ header)');
        };

        // Learner Summary: 10,000 learners + the tenant's 9 fixture users.
        [$ls, $ms['learner summary page 1']] = $time(fn() => $run(['report' => 'learner_summary'] + $march));
        [$lsDeep, $ms['learner summary page 1001']] = $time(fn() => $run(['report' => 'learner_summary', 'page' => '1001'] + $march));
        [$lsFind, $ms['learner summary search']] = $time(fn() => $run(['report' => 'learner_summary', 'q' => 'Learner4321'] + $march));
        [, $ms['learner summary sort by badges']] = $time(fn() => $run(['report' => 'learner_summary', 'sort' => 'badges', 'dir' => 'desc'] + $march));
        [, $ms['learner summary sort by polls']] = $time(fn() => $run(['report' => 'learner_summary', 'sort' => 'polls', 'dir' => 'desc'] + $march));
        [$lsInactive, $ms['learner summary status filter']] = $time(fn() => $run(['report' => 'learner_summary', 'status' => 'Inactive'] + $march));
        $this->assertSame([self::LEARNERS + 9, 1001, 1, 200], [$ls['total'], $lsDeep['page'], $lsFind['total'], $lsInactive['total']]);
        $this->assertSame(1, $ls['rows'][0]['rank']);
        // Learner 4321: one (unrevoked) grant; odd, so no unlock; 4321 % 5 = 1, so no challenge / quiz / poll.
        $this->assertSame([1, 0, 0, 0, 0], [$lsFind['rows'][0]['badges'], $lsFind['rows'][0]['achievements'], $lsFind['rows'][0]['challenges'], $lsFind['rows'][0]['quizzes'], $lsFind['rows'][0]['polls']]);
        $export(['report' => 'learner_summary'] + $march, 'learner summary', self::LEARNERS + 9);
        $s = microtime(true);
        $base = memory_get_usage();
        memory_reset_peak_usage();
        $xlsx = GamificationReportExporter::xlsx($run(['report' => 'learner_summary'] + $march, true), ['Report' => 'Learner Summary']);
        $ms['learner summary Excel export'] = round((microtime(true) - $s) * 1000, 1);
        $mem['learner summary Excel peak growth KB'] = round((memory_get_peak_usage() - $base) / 1024);
        @unlink($xlsx);

        // Leaderboard
        [$lb, $ms['leaderboard page 1']] = $time(fn() => $run(['report' => 'leaderboard']));
        [$lbDeep, $ms['leaderboard page 980']] = $time(fn() => $run(['report' => 'leaderboard', 'page' => '980']));
        [$lbFind, $ms['leaderboard search']] = $time(fn() => $run(['report' => 'leaderboard', 'q' => 'Learner4321']));
        [, $ms['leaderboard month']] = $time(fn() => $run(['report' => 'leaderboard', 'period' => 'month']));
        [, $ms['leaderboard sort by learner']] = $time(fn() => $run(['report' => 'leaderboard', 'sort' => 'learner']));
        $this->assertSame(self::LEARNERS - 200, $lb['total'], 'suspended learners are not on the board');
        $this->assertSame([1, 980], [$lb['rows'][0]['rank'], $lbDeep['page']]);
        $this->assertGreaterThan(1, $lbFind['rows'][0]['rank']);
        $export(['report' => 'leaderboard'], 'leaderboard', self::LEARNERS - 200);

        // Badges & Achievements: 10,000 grants + 5,000 unlocks.
        [$ba, $ms['badges & achievements page 1']] = $time(fn() => $run(['report' => 'badges_achievements'] + $march));
        [$baDeep, $ms['badges & achievements page 1500']] = $time(fn() => $run(['report' => 'badges_achievements', 'page' => '1500'] + $march));
        [$baFind, $ms['badges & achievements search']] = $time(fn() => $run(['report' => 'badges_achievements', 'q' => 'Learner4320'] + $march));
        [, $ms['badges & achievements sort by learner']] = $time(fn() => $run(['report' => 'badges_achievements', 'sort' => 'learner'] + $march));
        [$baBadges, $ms['badges & achievements type filter']] = $time(fn() => $run(['report' => 'badges_achievements', 'item_type' => 'badge'] + $march));
        $this->assertSame([15000, 1500, 2, 10000], [$ba['total'], $baDeep['page'], $baFind['total'], $baBadges['total']]);
        $export(['report' => 'badges_achievements'] + $march, 'badges & achievements', 15000);

        // XP / Transactions: 110,000 ledger rows + 10,000 grants + 5,000 unlocks (all time).
        [$tx, $ms['transactions page 1']] = $time(fn() => $run(['report' => 'xp_transactions', 'range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-03-31']));
        [$txDeep, $ms['transactions page 12500']] = $time(fn() => $run(['report' => 'xp_transactions', 'range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-03-31', 'page' => '12500']));
        [$txFind, $ms['transactions search']] = $time(fn() => $run(['report' => 'xp_transactions', 'q' => 'Learner4321', 'range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-03-31']));
        [$txRevoked, $ms['transactions status filter']] = $time(fn() => $run(['report' => 'xp_transactions', 'tx_status' => 'revoked', 'range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-03-31']));
        [, $ms['transactions sort by XP']] = $time(fn() => $run(['report' => 'xp_transactions', 'sort' => 'amount', 'range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-03-31']));
        $this->assertSame([125000, 12500, 1000], [$tx['total'], $txDeep['page'], $txRevoked['total']]);
        $this->assertSame(12, $txFind['total'], '11 ledger rows + 1 grant');
        $export(['report' => 'xp_transactions', 'range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-03-31'], 'transactions', 125000);

        // M9B2: Challenge Participation (4,000 March participations).
        [$cp, $ms['challenges page 1']] = $time(fn() => $run(['report' => 'challenge_participation'] + $march));
        [$cpDeep, $ms['challenges page 400']] = $time(fn() => $run(['report' => 'challenge_participation', 'page' => '400'] + $march));
        [$cpFind, $ms['challenges search']] = $time(fn() => $run(['report' => 'challenge_participation', 'q' => 'Learner4320'] + $march));
        [, $ms['challenges sort by status']] = $time(fn() => $run(['report' => 'challenge_participation', 'sort' => 'status'] + $march));
        [$cpDone, $ms['challenges status filter']] = $time(fn() => $run(['report' => 'challenge_participation', 'participation_status' => 'completed'] + $march));
        $this->assertSame([4000, 400, 1, 2000], [$cp['total'], $cpDeep['page'], $cpFind['total'], $cpDone['total']]);
        $export(['report' => 'challenge_participation'] + $march, 'challenges', 4000);

        // Quiz Performance (4,000 learner x quiz rows).
        [$qp, $ms['quizzes page 1']] = $time(fn() => $run(['report' => 'quiz_performance'] + $march));
        [$qpDeep, $ms['quizzes page 400']] = $time(fn() => $run(['report' => 'quiz_performance', 'page' => '400'] + $march));
        [$qpFind, $ms['quizzes search']] = $time(fn() => $run(['report' => 'quiz_performance', 'q' => 'Learner4320'] + $march));
        [, $ms['quizzes sort by best']] = $time(fn() => $run(['report' => 'quiz_performance', 'sort' => 'best'] + $march));
        [$qpFail, $ms['quizzes result filter']] = $time(fn() => $run(['report' => 'quiz_performance', 'result' => 'Failed'] + $march));
        $this->assertSame([4000, 400, 1, 2000], [$qp['total'], $qpDeep['page'], $qpFind['total'], $qpFail['total']]);
        $export(['report' => 'quiz_performance'] + $march, 'quizzes', 4000);

        // Poll Participation (2,000 named rows + 2 anonymous total rows; 3,000 anonymous answers never listed).
        [$pp, $ms['polls page 1']] = $time(fn() => $run(['report' => 'poll_participation'] + $march));
        [$ppDeep, $ms['polls page 200']] = $time(fn() => $run(['report' => 'poll_participation', 'page' => '200'] + $march));
        [, $ms['polls search']] = $time(fn() => $run(['report' => 'poll_participation', 'q' => 'Learner4320'] + $march));
        [, $ms['polls sort by xp']] = $time(fn() => $run(['report' => 'poll_participation', 'sort' => 'xp'] + $march));
        $this->assertSame([2001, 200], [$pp['total'], $ppDeep['page']]);
        $export(['report' => 'poll_participation'] + $march, 'polls', 2001);

        // Engagement (10,009 learners; 5,000 Tangerine365 completions).
        [$en, $ms['engagement page 1']] = $time(fn() => $run(['report' => 'engagement'] + $march));
        [$enDeep, $ms['engagement page 1001']] = $time(fn() => $run(['report' => 'engagement', 'page' => '1001'] + $march));
        [$enFind, $ms['engagement search']] = $time(fn() => $run(['report' => 'engagement', 'q' => 'Learner4320'] + $march));
        [, $ms['engagement sort by courses']] = $time(fn() => $run(['report' => 'engagement', 'sort' => 'courses', 'dir' => 'desc'] + $march));
        [, $ms['engagement sort by last activity']] = $time(fn() => $run(['report' => 'engagement', 'sort' => 'last_activity', 'dir' => 'desc'] + $march));
        [$enQuiz, $ms['engagement activity filter']] = $time(fn() => $run(['report' => 'engagement', 'activity_type' => 'quizzes'] + $march));
        $this->assertSame([self::LEARNERS + 9, 1001, 2000], [$en['total'], $enDeep['page'], $enQuiz['total']]);
        $this->assertSame([1, 1, 1, 1], [$enFind['rows'][0]['courses'], $enFind['rows'][0]['badges'], $enFind['rows'][0]['challenges'], $enFind['rows'][0]['quizzes']], 'Learner4320: course, badge, challenge, passed quiz');
        $export(['report' => 'engagement'] + $march, 'engagement', self::LEARNERS + 9);
        $s = microtime(true);
        $base = memory_get_usage();
        memory_reset_peak_usage();
        $xlsx = GamificationReportExporter::xlsx($run(['report' => 'engagement'] + $march, true), ['Report' => 'Engagement']);
        $ms['engagement Excel export'] = round((microtime(true) - $s) * 1000, 1);
        $mem['engagement Excel peak growth KB'] = round((memory_get_peak_usage() - $base) / 1024);
        @unlink($xlsx);
        if (!class_exists('TCPDF')) {
            require_once dirname(__DIR__, 4) . '/vendor/tecnickcom/tcpdf/tcpdf.php';
        }
        $s = microtime(true);
        $base = memory_get_usage();
        memory_reset_peak_usage();
        $pdf = GamificationReportExporter::pdf($run(['report' => 'engagement'] + $march, true), ['Report' => 'Engagement']);
        $ms['engagement PDF export (capped)'] = round((microtime(true) - $s) * 1000, 1);
        $mem['engagement PDF peak growth KB'] = round((memory_get_peak_usage() - $base) / 1024);
        $this->assertStringStartsWith('%PDF', $pdf);

        fwrite(STDERR, sprintf("\n[%s] reports with %d learners / %d ledger rows (loaded in %.1f s): %s; memory: %s\n", static::label(), self::LEARNERS, count($ledger), $loaded,
            implode(', ', array_map(static fn($k, $v) => $k . ' ' . $v . ' ms', array_keys($ms), $ms)), json_encode($mem)));
        $pages = array_filter($ms, static fn($k) => !str_contains($k, 'export'), ARRAY_FILTER_USE_KEY);
        $this->assertLessThan(5000, max($pages), 'every report page stays under the budget');
        $this->assertLessThan(120000, max(array_diff_key($ms, $pages)), 'exports finish');
        $this->assertLessThan(64 * 1024, max(array_diff_key($mem, ['engagement PDF peak growth KB' => 1])), 'streamed exports stay bounded in memory');
        $this->assertLessThan(160 * 1024, $mem['engagement PDF peak growth KB'], 'the PDF holds at most PDF_ROW_LIMIT rows');
    }
}
