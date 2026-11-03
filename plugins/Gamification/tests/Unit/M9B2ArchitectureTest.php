<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * M9B2 invariants, checked on the source:
 *  - Poll Participation: the anonymous branch carries no learner field and
 *    discloses its three values only from the threshold (5); a learner
 *    filter or an export chunk never includes it; its rows are fixed at
 *    export start;
 *  - Challenge Participation reuses ChallengePresenter::outcome (no status
 *    wording of its own); Quiz Performance reads server-stored scores only
 *    and never a configured reward; Engagement's figures come from their
 *    own sources (courses from Tangerine365's enrolments, never the ledger or the
 *    Event Log);
 *  - every Reports query is portable (no window functions) and scoped per
 *    table; no query runs per row.
 */
final class M9B2ArchitectureTest extends TestCase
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

    private static function method(string $code, string $name): string
    {
        $start = strpos($code, 'function ' . $name . '(');
        self::assertNotFalse($start, $name . ' exists');
        $ends = array_filter([strpos($code, "\n    public ", $start + 10), strpos($code, "\n    private ", $start + 10), strpos($code, "\n    protected ", $start + 10), strlen($code)], static fn($p) => $p !== false);
        return substr($code, $start, min($ends) - $start);
    }

    public function testAnonymousPollsAreTotalsBehindTheThreshold(): void
    {
        $this->assertSame(5, \Plugin\Gamification\Reports\PollParticipationReport::DISCLOSURE_MIN);
        $poll = self::code('src/Reports/PollParticipationReport.php');
        $query = self::method($poll, 'query');
        $anon = substr($query, (int)strpos($query, "'SELECT :ppka AS kind"), (int)strpos($query, "' FROM {polls} pl LEFT JOIN") - (int)strpos($query, "'SELECT :ppka AS kind"));
        $this->assertStringContainsString('NULL AS user_id, NULL AS known, NULL AS firstname, NULL AS lastname', $anon, 'no learner field on an anonymous row');
        $this->assertSame(3, substr_count($anon, ">= ' . \$min . '"), 'count, date and XP each behind the threshold');
        $this->assertStringNotContainsString('pr.', $anon);
        $this->assertStringContainsString('if ($learner === null && $named === null) {', $query, 'never with a learner filter, never in an export chunk');
        $this->assertMatchesRegularExpression("/'ppmin1' => self::DISCLOSURE_MIN, 'ppmin2' => self::DISCLOSURE_MIN, 'ppmin3' => self::DISCLOSURE_MIN/", $query);
        $this->assertStringContainsString("WHERE {tenant:pl} AND pl.is_anonymous = :ppanon AND pl.status <> :ppdraft", $query, 'which anonymous rows exist: poll metadata only');
        $export = self::method($poll, 'export');
        $this->assertStringContainsString('$anonymous[(int)$r[\'ref\']] = $r;', $export, 'anonymous rows read once, at export start');
        $this->assertStringContainsString('yield $this->row($anonymous[$ref]);', $export);
        $row = self::method($poll, 'row');
        $this->assertStringContainsString("'learner_id' => null, 'learner' => 'Anonymous poll'", $row);
        foreach (['rating', 'poll_response_options', 'poll_options', 'label'] as $answer) {
            $this->assertStringNotContainsString($answer, $poll, 'no answer content is read');
        }
    }

    public function testChallengeStatusesAreTheChallengePresentersWording(): void
    {
        $report = self::code('src/Reports/ChallengeParticipationReport.php');
        $this->assertStringContainsString('ChallengePresenter::outcome(', $report);
        $this->assertStringContainsString('ChallengeState::of($c, $now) === ChallengeState::ENDED', $report);
        $rowsAndOrder = self::method($report, 'row') . self::method($report, 'order') . self::method($report, 'query');
        foreach (['Winner #', "'Did not finish'", "'Completed'", "'In progress'", 'Expired', "'Joined'", 'reward_xp'] as $own) {
            $this->assertStringNotContainsString($own, $rowsAndOrder, 'no status wording or configured reward of its own: ' . $own);
        }
        $this->assertStringNotContainsString('Expired', $report, 'no preview vocabulary');
        $this->assertStringContainsString('self::outcome(', self::method(self::code('src/Admin/ChallengePresenter.php'), 'participants'), 'the admin dialog uses the same outcome');
        $this->assertStringContainsString("Figures::paidReward(\$this->catalog->db(), 'cpr', 'challenge', null)", $report, 'the reward actually paid');
    }

    public function testQuizPerformanceUsesInRangeAttemptsAndPaidRewardsOnly(): void
    {
        $quiz = self::code('src/Reports/QuizPerformanceReport.php');
        $query = self::method($quiz, 'query');
        $this->assertStringContainsString("WHERE {tenant:qa} AND qa.status = :qpdone AND qa.submitted_at >= :qpf AND qa.submitted_at < :qpt", $query, 'the range filters the attempts before grouping');
        $this->assertStringContainsString('MAX(qa.score_pct) AS best', $query);
        $this->assertStringContainsString('MAX(CASE WHEN qa.passed = 1 THEN 1 ELSE 0 END) AS passed', $query, 'Passed if any attempt passed');
        $this->assertStringContainsString("Figures::paidReward(\$this->catalog->db(), 'qpr', 'quiz', \$range)", $query);
        foreach (['xp_reward', 'perfect_bonus', 'quiz_answers', 'quiz_options', 'is_correct', 'correct_count'] as $secret) {
            $this->assertStringNotContainsString($secret, $quiz, $secret);
        }
    }

    public function testEngagementFiguresComeFromTheirOwnSources(): void
    {
        $figures = self::code('src/Reports/Figures.php');
        $this->assertStringContainsString('FROM {lms_courseuser} cu JOIN {lms_course} lc', self::method($figures, 'coursesCompleted'));
        $this->assertStringNotContainsString('xp_ledger', self::method($figures, 'coursesCompleted'), 'course completion is Tangerine365\'s record, never a reward');
        foreach (['challengesCompleted' => 'challenge_participants', 'quizzesPassed' => 'quiz_attempts', 'namedPolls' => 'poll_responses', 'badgesAwarded' => 'user_badges', 'achievementsUnlocked' => 'user_achievements'] as $figure => $table) {
            $body = self::method($figures, $figure);
            $this->assertStringContainsString('{' . $table . '}', $body, $figure);
            $this->assertStringNotContainsString('xp_ledger', $body, $figure . ' is not derived from the ledger');
            $this->assertStringNotContainsString('revoked_at IS NULL', $body, $figure . ' keeps revoked history');
        }
        $this->assertStringContainsString('pl.is_anonymous = :', self::method($figures, 'namedPolls'));
        $this->assertStringContainsString('SUM(xl.applied_amount)', self::method($figures, 'netXp'), 'Net XP: signed applied amounts');
        $this->assertStringNotContainsString('entry_type', self::method($figures, 'netXp'), 'every ledger row counts (deductions, reversals)');
        $engagement = self::code('src/Reports/EngagementReport.php');
        foreach (['event_log', 'xp_total', 'xp_earned_total', 'GamificationMockData'] as $wrong) {
            $this->assertStringNotContainsString($wrong, $engagement, $wrong);
        }
        $this->assertStringContainsString("AND po.is_anonymous = :lpnamed", self::method(self::code('src/Repositories/ActivityRepository.php'), 'latestPerLearner'), 'no anonymous answer dates a learner');
    }

    public function testReportsQueriesArePortableScopedAndSetBased(): void
    {
        foreach (glob(self::root() . '/src/Reports/*.php') as $file) {
            $code = self::code('src/Reports/' . basename($file));
            $this->assertDoesNotMatchRegularExpression('/\b(RANK|DENSE_RANK|ROW_NUMBER)\s*\(|OVER\s*\(/i', $code, basename($file) . ': portable, no window functions');
            if (str_contains($code, 'function row(')) {
                $this->assertDoesNotMatchRegularExpression('/->(select|selectOne|scalar|selectEach)\(/', self::method($code, 'row'), basename($file) . ': no query per row');
            }
            // Every plugin table in a FROM / JOIN carries its own tenant predicate.
            preg_match_all('/(?:FROM|JOIN) \{([a-z_]+)\} ([a-z0-9]+)/', $code, $m, PREG_SET_ORDER);
            foreach ($m as [, $table, $alias]) {
                if (str_starts_with($table, 'lms_') || $table === 'core_user') {
                    continue;
                }
                $scoped = str_contains($code, '{tenant:' . $alias . '}') || (str_contains($code, "{tenant:' . \$a . '}") && in_array($alias, ['ub', 'ua'], true));
                $this->assertTrue($scoped, basename($file) . ': {' . $table . '} ' . $alias . ' is tenant-scoped');
            }
        }
        $this->assertDoesNotMatchRegularExpression('/OVER\s*\(/i', self::method(self::code('src/Repositories/ActivityRepository.php'), 'latestPerLearner'));
        // The read models Reports and Activity share: every joined object is scoped by its own predicate (M9B2 tenant hardening).
        foreach (['src/Repositories/ActivityRepository.php', 'src/Repositories/TransactionRepository.php'] as $file) {
            $code = self::code($file);
            preg_match_all('/(?:FROM|JOIN) \{([a-z_]+)\} ([a-z0-9]+)\b/', $code, $m, PREG_SET_ORDER);
            foreach ($m as [, $table, $alias]) {
                if ($table !== 'core_user' && !str_starts_with($table, 'lms_')) {
                    $this->assertStringContainsString('{tenant:' . $alias . '}', $code, $file . ': {' . $table . '} ' . $alias);
                }
            }
            preg_match_all('/JOIN \{(badges|achievements|challenges|quizzes|polls|xp_ledger|rules)\} ([a-z0-9]+) ON (.*?)(?= WHERE| LEFT| JOIN|\')/', $code, $joins, PREG_SET_ORDER);
            foreach ($joins as [, $table, $alias, $on]) {
                $this->assertStringContainsString('{tenant:' . $alias . '}', $on, $file . ': JOIN {' . $table . '} ' . $alias . ' carries its own predicate in its ON clause');
            }
        }
    }
}
