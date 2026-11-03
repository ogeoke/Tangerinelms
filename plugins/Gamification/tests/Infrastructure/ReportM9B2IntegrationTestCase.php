<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Reports\PollParticipationReport;
use Plugin\Gamification\Reports\ReportCatalog;
use Plugin\Gamification\Repositories\DatabaseClock;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\LearnerAdministrationService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\RewardEngine;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Support\GamificationReportExporter;
use Plugin\Gamification\Support\GamificationReports;

/**
 * M9B2 Reports on real data, one database engine per subclass: Challenge
 * Participation (canonical statuses, paid rewards, joined-date range),
 * Quiz Performance (in-range aggregation, paid quiz XP once), Poll
 * Participation (named rows; anonymous totals behind the threshold of 5,
 * resistant to filters, search, sort, paging and every export format, fixed
 * at export start), Engagement (each column from its own source, Net XP,
 * Tangerine365 course completions) and tenant isolation including another tenant's
 * rows on the same learner id. learning_course has a tenant column here, as
 * on a Cloud Tangerine365 (the M9B1 suite covers the column-less Enterprise path).
 */
abstract class ReportM9B2IntegrationTestCase extends M7IntegrationTestCase
{
    private const TODAY = '2026-03-15';
    private const MARCH = ['range' => 'custom', 'from' => '2026-03-01', 'to' => '2026-03-31'];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$connection) {
            self::$raw->exec('ALTER TABLE learning_course ADD tenant_id INT NULL');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        (new \ReflectionProperty(TerminologyService::class, 'current'))->setValue(null, new TerminologyService('XP', 'XP'));
    }

    protected function tearDown(): void
    {
        TerminologyService::reset();
        parent::tearDown();
    }

    // ================================================================ helpers

    private function catalog(?int $tenant): ReportCatalog
    {
        return new ReportCatalog(self::db($tenant), new TerminologyService('XP', 'XP'));
    }

    private function params(?int $tenant, array $in): array
    {
        $p = GamificationReports::normalize($in + ['range' => 'custom', 'from' => '2000-01-01', 'to' => '2099-12-31'], $this->catalog($tenant), self::TODAY);
        $this->assertSame([], $p['errors'], 'valid parameters: ' . json_encode($in));
        return $p;
    }

    private function report(?int $tenant, array $in): array
    {
        return GamificationReports::run($this->params($tenant, $in), $this->catalog($tenant));
    }

    private function exported(?int $tenant, array $in): array
    {
        $result = GamificationReports::run($this->params($tenant, $in), $this->catalog($tenant), true);
        return iterator_to_array((static fn() => yield from $result['rows'])(), false);
    }

    private static function col(array $rows, string $key): array
    {
        return array_map(static fn(array $r) => $r[$key], $rows);
    }

    /** Screen JSON (every page), CSV, Excel sheet and PDF text of a report. */
    private function outputs(?int $tenant, array $in): array
    {
        $p = $this->params($tenant, $in);
        $screen = [];
        $first = GamificationReports::run($p, $this->catalog($tenant));
        for ($page = 1; $page <= $first['pages']; $page++) {
            $screen[] = json_encode(GamificationReports::run(['page' => $page] + $p, $this->catalog($tenant)));
        }
        $out = fopen('php://memory', 'w+');
        GamificationReportExporter::csv(GamificationReports::run($p, $this->catalog($tenant), true), $out);
        rewind($out);
        $csv = (string)stream_get_contents($out);
        $xlsx = GamificationReportExporter::xlsx(GamificationReports::run($p, $this->catalog($tenant), true), ['Report' => $p['report']]);
        $zip = new \ZipArchive();
        $zip->open($xlsx);
        $sheet = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($xlsx);
        if (!class_exists('TCPDF')) {
            require_once dirname(__DIR__, 4) . '/vendor/tecnickcom/tcpdf/tcpdf.php'; // Tangerine365's bundled TCPDF
        }
        $pdf = self::pdfText(GamificationReportExporter::pdf(GamificationReports::run($p, $this->catalog($tenant), true), ['Report' => $p['report']]));
        return ['screen' => implode("\n", $screen), 'csv' => $csv, 'xlsx' => $sheet, 'pdf' => $pdf];
    }

    /** The PDF's text (content streams inflated, UTF-16 text made searchable). */
    private static function pdfText(string $pdf): string
    {
        $text = $pdf;
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m)) {
            foreach ($m[1] as $stream) {
                $inflated = @gzuncompress($stream);
                // TCPDF writes Unicode text as UTF-16BE strings: dropping the NUL bytes leaves searchable text.
                $text .= "\n" . ($inflated === false ? '' : str_replace("\0", '', $inflated));
            }
        }
        return $text;
    }

    private static function lit(string $value): string
    {
        return "'" . $value . "'";
    }

    private static function at(string $local): SqlValue
    {
        return SqlValue::dateTime(new \DateTimeImmutable($local));
    }

    /** Puts ledger rows on an LMS-local instant (the ledger is on the database clock). */
    private static function ledgerAt(?int $tenant, int $ledgerId, string $local): void
    {
        $db = (new DatabaseClock(self::db($tenant)))->toDatabase(new \DateTimeImmutable($local))->format('Y-m-d H:i:s');
        self::sql('UPDATE ' . Db::table('xp_ledger') . ' SET created_at = ' . self::lit($db) . ' WHERE id = ' . $ledgerId);
    }

    /** A domain reward through RewardEngine (source "<source>:<id>"), returns the ledger id. */
    private function reward(?int $tenant, int $user, int $xp, string $event, string $source, int $id, string $occurrence = ''): int
    {
        return (int)(new RewardEngine(self::db($tenant)))->award(RewardRequest::automaticAward($user, $xp,
            IdempotencyKey::forEvent($event, $user, $source, $source . ':' . $id, null, $occurrence), ucfirst($source) . ' reward'))->transactionId;
    }

    private function admin(?int $tenant): LearnerAdministrationService
    {
        return new LearnerAdministrationService(self::db($tenant), new TerminologyService('XP', 'XP'));
    }

    private function challenge(?int $tenant, string $title, string $type, int $target, int $winners, ?string $endAt, string $status = 'active', int $rewardXp = 0): int
    {
        return self::db($tenant)->insert('challenges', ['title' => SqlValue::string($title), 'challenge_type' => SqlValue::string($type), 'trigger_event' => SqlValue::string('course.completed'),
            'target' => SqlValue::int($target), 'max_winners' => SqlValue::int($winners), 'end_at' => $endAt === null ? SqlValue::null() : self::at($endAt),
            'status' => SqlValue::string($status), 'reward_xp' => SqlValue::int($rewardXp)]);
    }

    private function participant(?int $tenant, int $challenge, int $user, int $progress, string $joined, ?string $completed = null, ?int $rank = null): int
    {
        return self::db($tenant)->insert('challenge_participants', ['challenge_id' => SqlValue::int($challenge), 'user_id' => SqlValue::int($user), 'progress' => SqlValue::int($progress),
            'joined_at' => self::at($joined), 'completed_at' => $completed === null ? SqlValue::null() : self::at($completed), 'winner_rank' => $rank === null ? SqlValue::null() : SqlValue::int($rank)]);
    }

    private function quizRow(?int $tenant, string $title, int $passScore = 70, ?string $archivedAt = null): int
    {
        return self::db($tenant)->insert('quizzes', ['title' => SqlValue::string($title), 'status' => SqlValue::string('active'), 'pass_score' => SqlValue::int($passScore),
            'archived_at' => $archivedAt === null ? SqlValue::null() : self::at($archivedAt)]);
    }

    private function attemptAt(?int $tenant, int $quiz, int $user, int $n, int $pct, bool $passed, string $submitted, string $status = 'completed'): void
    {
        self::db($tenant)->insert('quiz_attempts', ['quiz_id' => SqlValue::int($quiz), 'user_id' => SqlValue::int($user), 'attempt_number' => SqlValue::int($n), 'status' => SqlValue::string($status),
            'started_at' => self::at($submitted), 'submitted_at' => $status === 'completed' ? self::at($submitted) : SqlValue::null(), 'question_count' => SqlValue::int(4),
            'correct_count' => SqlValue::int(intdiv($pct * 4, 100)), 'score_pct' => $status === 'completed' ? SqlValue::int($pct) : SqlValue::null(),
            'passed' => $status === 'completed' ? SqlValue::bool($passed) : SqlValue::null(), 'is_perfect' => SqlValue::bool($pct === 100)]);
    }

    private function poll(?int $tenant, string $question, bool $anonymous, string $status = 'active', ?string $start = null, ?string $end = null): int
    {
        return self::db($tenant)->insert('polls', ['question' => SqlValue::string($question), 'status' => SqlValue::string($status), 'is_anonymous' => SqlValue::int($anonymous ? 1 : 0),
            'start_at' => $start === null ? SqlValue::null() : self::at($start), 'end_at' => $end === null ? SqlValue::null() : self::at($end), 'xp_reward' => SqlValue::int(10)]);
    }

    /** A response with an answer (option + rating) and, optionally, its reward. */
    private function respond(?int $tenant, int $poll, int $user, string $submitted, string $answer = 'SECRET-ANSWER', int $xp = 0): void
    {
        $db = self::db($tenant);
        $option = $db->insert('poll_options', ['poll_id' => SqlValue::int($poll), 'label' => SqlValue::string($answer . '-' . $user)]);
        $response = $db->insert('poll_responses', ['poll_id' => SqlValue::int($poll), 'user_id' => SqlValue::int($user), 'rating' => SqlValue::int(2), 'submitted_at' => self::at($submitted)]);
        $db->insert('poll_response_options', ['response_id' => SqlValue::int($response), 'poll_id' => SqlValue::int($poll), 'option_id' => SqlValue::int($option)]);
        if ($xp > 0) {
            $this->reward($tenant, $user, $xp, 'poll.completed', 'poll', $poll);
        }
    }

    // ================================================================ Challenge Participation

    public function testChallengeParticipationUsesCanonicalStatusesAndPaidRewards(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        [$a, $b, $c, $d, $e, $f] = array_map(static fn($i) => self::learner($t, $i), [1, 2, 3, 4, 5, 6]);
        foreach ([[$a, 'Ann'], [$b, 'Bob'], [$c, 'Cat'], [$d, 'Dan'], [$e, 'Eve'], [$f, 'Fay']] as [$u, $n]) {
            self::learnerName($u, $n, 'Runner');
        }
        $race = $this->challenge($t, 'Race', 'first_to_complete', 3, 2, null, 'active', 100);
        $marathon = $this->challenge($t, 'Marathon', 'milestone', 5, 0, '2026-03-20 23:59:59', 'active', 50);
        $paused = $this->challenge($t, 'Paused', 'streak', 7, 0, null, 'disabled');
        $this->participant($t, $race, $a, 3, '2026-03-02 09:00:00', '2026-03-05 10:00:00', 1);
        $this->participant($t, $race, $b, 3, '2026-03-02 09:30:00', '2026-03-06 10:00:00', 2);
        $this->participant($t, $race, $c, 1, '2026-03-03 09:00:00');
        $this->participant($t, $marathon, $d, 5, '2026-03-04 09:00:00', '2026-03-10 10:00:00');
        $this->participant($t, $marathon, $e, 2, '2026-03-04 10:00:00');
        $this->participant($t, $paused, $f, 4, '2026-03-05 09:00:00');
        // Paid rewards: A 100; B 100 then reversed (net 0); D 50 - then the definition changes; nothing for C / E / F.
        $this->reward($t, $a, 100, 'challenge.completed', 'challenge', $race);
        $bPaid = $this->reward($t, $b, 100, 'challenge.completed', 'challenge', $race);
        (new RewardEngine(self::db($t)))->reverse($bPaid, self::ADMIN, 'Correction');
        $this->reward($t, $d, 50, 'challenge.completed', 'challenge', $marathon);
        self::sql('UPDATE ' . Db::table('challenges') . ' SET reward_xp = 999 WHERE id = ' . $marathon);
        // Unrelated XP is never challenge reward XP.
        $this->admin($t)->awardXp($a, 77, 'Unrelated', self::ADMIN, null);
        $this->reward($t, $c, 33, 'challenge.completed', 'rule', $race);

        $rows = array_column($this->exported($t, ['report' => 'challenge_participation'] + self::MARCH), null, 'learner');
        $this->assertCount(6, $rows, 'one row per persisted participation');
        $this->assertSame(['Winner #1', 'Winner #2', 'In progress', 'Completed', 'Did not finish', 'In progress'],
            array_map(static fn($n) => $rows[$n . ' Runner']['status'], ['Ann', 'Bob', 'Cat', 'Dan', 'Eve', 'Fay']), 'ChallengePresenter wording: ranks from winner_rank; ended -> Did not finish; disabled stays In progress');
        $this->assertSame([100, 0, null, 50, null, null], array_map(static fn($n) => $rows[$n . ' Runner']['xp'], ['Ann', 'Bob', 'Cat', 'Dan', 'Eve', 'Fay']), 'paid reward net of reversals; never the configured 999');
        $this->assertSame(['3 / 3 courses', '1 / 3 courses', '2 / 5 courses', '4 / 7 days'], [$rows['Ann Runner']['progress'], $rows['Cat Runner']['progress'], $rows['Eve Runner']['progress'], $rows['Fay Runner']['progress']]);
        $this->assertSame(['First to Complete', 'Milestone', 'Streak'], [$rows['Ann Runner']['challenge_type'], $rows['Dan Runner']['challenge_type'], $rows['Fay Runner']['challenge_type']]);
        $this->assertSame(['2026-03-02 09:00:00', '2026-03-05 10:00:00'], [$rows['Ann Runner']['joined_at'], $rows['Ann Runner']['completed_at']]);
        $this->assertNull($rows['Cat Runner']['completed_at']);
        // Filters: status (SQL, the canonical classes), challenge, learner, search; sorts.
        $status = fn(string $s) => self::col($this->exported($t, ['report' => 'challenge_participation', 'participation_status' => $s] + self::MARCH), 'learner');
        $this->assertEqualsCanonicalizing(['Ann Runner', 'Bob Runner', 'Dan Runner'], $status('completed'));
        $this->assertEqualsCanonicalizing(['Cat Runner', 'Fay Runner'], $status('in_progress'));
        $this->assertSame(['Eve Runner'], $status('did_not_finish'));
        $this->assertSame(['Bob Runner', 'Ann Runner'], self::col($this->exported($t, ['report' => 'challenge_participation', 'challenge' => (string)$race, 'participation_status' => 'completed', 'sort' => 'status', 'dir' => 'desc'] + self::MARCH), 'learner'));
        $this->assertSame(['Eve Runner'], self::col($this->exported($t, ['report' => 'challenge_participation', 'learner' => (string)$e] + self::MARCH), 'learner'));
        $this->assertSame(['Fay Runner'], self::col($this->exported($t, ['report' => 'challenge_participation', 'q' => 'paus'] + self::MARCH), 'learner'));
        $this->assertSame(['Ann Runner', 'Dan Runner', 'Bob Runner'], array_slice(self::col($this->exported($t, ['report' => 'challenge_participation', 'sort' => 'xp', 'dir' => 'desc'] + self::MARCH), 'learner'), 0, 3));
        $this->assertSame(['First to Complete', 'First to Complete', 'First to Complete', 'Milestone', 'Milestone', 'Streak'], self::col($this->exported($t, ['report' => 'challenge_participation', 'sort' => 'challenge_type', 'dir' => 'asc'] + self::MARCH), 'challenge_type'));
        // Date range = joined_at, both edges.
        $edges = $this->challenge($t, 'Edges', 'milestone', 1, 0, null);
        foreach (['2026-02-28 23:59:59' => 7, '2026-03-01 00:00:00' => 8, '2026-03-31 23:59:59' => 9, '2026-04-01 00:00:00' => 1] as $joined => $i) {
            $this->participant($t, $edges, self::learner($t, $i), 0, $joined);
        }
        $inMarch = self::col($this->exported($t, ['report' => 'challenge_participation', 'challenge' => (string)$edges] + self::MARCH), 'learner_id');
        $this->assertEqualsCanonicalizing([self::learner($t, 8), self::learner($t, 9)], $inMarch);
        // Pagination: 8 March rows -> one page of 10; screen equals export order.
        $page = $this->report($t, ['report' => 'challenge_participation'] + self::MARCH);
        $this->assertSame([8, 1], [$page['total'], $page['pages']]);
        $this->assertSame(self::col($page['rows'], 'learner'), self::col($this->exported($t, ['report' => 'challenge_participation'] + self::MARCH), 'learner'));
    }

    public function testChallengeExportKeepsItsMembershipWhileParticipationChanges(): void
    {
        $t = self::freshTenant();
        $ch = $this->challenge($t, 'Busy', 'milestone', 2, 0, null);
        $this->participant($t, $ch, self::learner($t, 1), 0, '2026-03-02 09:00:00');
        $this->participant($t, $ch, self::learner($t, 2), 1, '2026-03-02 10:00:00');
        $result = GamificationReports::run($this->params($t, ['report' => 'challenge_participation'] + self::MARCH), $this->catalog($t), true);
        $rows = $result['rows'];
        $first = $rows->current(); // the snapshot is taken here
        $this->participant($t, $ch, self::learner($t, 3), 0, '2026-03-03 09:00:00');
        $rest = [];
        for ($rows->next(); $rows->valid(); $rows->next()) {
            $rest[] = $rows->current();
        }
        $this->assertCount(1, $rest, 'a participation added mid-export is not in this export');
        $this->assertSame(self::learner($t, 2), $first['learner_id']);
    }

    // ================================================================ Quiz Performance

    public function testQuizPerformanceAggregatesOnlyAttemptsInTheRange(): void
    {
        $t = self::freshTenant();
        [$a, $b, $c] = [self::learner($t, 1), self::learner($t, 2), self::learner($t, 3)];
        foreach ([[$a, 'Ada'], [$b, 'Bea'], [$c, 'Cal']] as [$u, $n]) {
            self::learnerName($u, $n, 'Quizzer');
        }
        $quiz = $this->quizRow($t, 'Safety Quiz', 70);
        $old = $this->quizRow($t, 'Retired Quiz', 60, '2026-09-30 10:00:00');
        // Ada: five September attempts (one pass), one in October.
        foreach ([[1, 40, false, '2026-09-02'], [2, 55, false, '2026-09-05'], [3, 80, true, '2026-09-10'], [4, 65, false, '2026-09-12'], [5, 75, true, '2026-09-20']] as [$n, $pct, $ok, $day]) {
            $this->attemptAt($t, $quiz, $a, $n, $pct, $ok, $day . ' 10:00:00');
        }
        $this->attemptAt($t, $quiz, $a, 6, 90, true, '2026-10-03 10:00:00');
        $this->attemptAt($t, $quiz, $a, 7, 0, false, '2026-09-25 10:00:00', 'in_progress');
        // Bea: all failed in September. Cal: a failure then a pass; history on the archived quiz.
        $this->attemptAt($t, $quiz, $b, 1, 30, false, '2026-09-03 10:00:00');
        $this->attemptAt($t, $quiz, $b, 2, 60, false, '2026-09-30 23:59:59');
        $this->attemptAt($t, $quiz, $c, 1, 50, false, '2026-09-04 10:00:00');
        $this->attemptAt($t, $quiz, $c, 2, 100, true, '2026-09-05 10:00:00');
        $this->attemptAt($t, $old, $c, 1, 61, true, '2026-09-06 10:00:00');
        // Paid: Ada's pass reward + perfect bonus once (September), Cal's pass reward; a rule's XP on quiz.passed is not the quiz's reward.
        self::ledgerAt($t, $this->reward($t, $a, 40, 'quiz.passed', 'quiz', $quiz), '2026-09-10 10:00:05');
        self::ledgerAt($t, $this->reward($t, $c, 40, 'quiz.passed', 'quiz', $quiz), '2026-09-05 10:00:05');
        self::ledgerAt($t, $this->reward($t, $c, 15, 'quiz.passed', 'quiz', $quiz, 'perfect'), '2026-09-05 10:00:06');
        self::ledgerAt($t, $this->reward($t, $a, 25, 'quiz.passed', 'rule', $quiz), '2026-09-10 10:00:07');
        self::sql('UPDATE ' . Db::table('quizzes') . ' SET xp_reward = 999 WHERE id = ' . $quiz);

        $sept = ['range' => 'custom', 'from' => '2026-09-01', 'to' => '2026-09-30'];
        $rows = [];
        foreach ($this->exported($t, ['report' => 'quiz_performance'] + $sept) as $r) {
            $rows[$r['learner'] . '|' . $r['quiz']] = $r;
        }
        $this->assertCount(4, $rows);
        $ada = $rows['Ada Quizzer|Safety Quiz'];
        $this->assertSame([5, 80, 'Passed', 40, '2026-09-20 10:00:00', 70], [$ada['attempts'], $ada['best'], $ada['result'], $ada['xp'], $ada['last_at'], $ada['pass_score']],
            'September keeps its five attempts though the latest-ever attempt is in October; best of the range; any pass; one reward');
        $bea = $rows['Bea Quizzer|Safety Quiz'];
        $this->assertSame([2, 60, 'Failed', null, '2026-09-30 23:59:59'], [$bea['attempts'], $bea['best'], $bea['result'], $bea['xp'], $bea['last_at']]);
        $cal = $rows['Cal Quizzer|Safety Quiz'];
        $this->assertSame([2, 100, 'Passed', 55], [$cal['attempts'], $cal['best'], $cal['result'], $cal['xp']], 'pass reward + perfect bonus, not attempts x reward');
        $this->assertArrayHasKey('Cal Quizzer|Retired Quiz (archived)', $rows, 'archived quizzes keep their history, labelled');
        $oct = $this->exported($t, ['report' => 'quiz_performance', 'range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31']);
        $this->assertSame([['Ada Quizzer', 1, 90, 'Passed', null]], array_map(static fn($r) => [$r['learner'], $r['attempts'], $r['best'], $r['result'], $r['xp']], $oct), 'October: its own attempt; the reward was paid in September');
        // Filters, search, sort, foreign / unknown quiz.
        $this->assertSame(['Bea Quizzer'], self::col($this->exported($t, ['report' => 'quiz_performance', 'result' => 'Failed'] + $sept), 'learner'));
        $this->assertSame(['Retired Quiz (archived)'], self::col($this->exported($t, ['report' => 'quiz_performance', 'quiz' => (string)$old] + $sept), 'quiz'));
        $this->assertCount(2, $this->exported($t, ['report' => 'quiz_performance', 'learner' => (string)$c] + $sept));
        $this->assertSame(['Bea Quizzer'], self::col($this->exported($t, ['report' => 'quiz_performance', 'q' => 'bea'] + $sept), 'learner'));
        $this->assertSame([5, 2, 2, 1], self::col($this->exported($t, ['report' => 'quiz_performance', 'sort' => 'attempts', 'dir' => 'desc'] + $sept), 'attempts'));
        $this->assertSame([100, 80, 61, 60], self::col($this->exported($t, ['report' => 'quiz_performance', 'sort' => 'best', 'dir' => 'desc'] + $sept), 'best'));
        $other = self::freshTenant();
        $foreign = $this->quizRow($other, 'Foreign Quiz');
        $this->assertNotSame([], GamificationReports::normalize(['report' => 'quiz_performance', 'quiz' => (string)$foreign], $this->catalog($t), self::TODAY)['errors']);
        $this->assertNotSame([], GamificationReports::normalize(['report' => 'quiz_performance', 'quiz' => '999999'], $this->catalog($t), self::TODAY)['errors']);
    }

    // ================================================================ Poll Participation

    public function testNamedPollsAreLearnerLevel(): void
    {
        $t = self::freshTenant();
        [$a, $b] = [self::learner($t, 1), self::learner($t, 2)];
        self::learnerName($a, 'Nia', 'Named');
        self::learnerName($b, 'Ned', 'Named');
        $poll = $this->poll($t, 'Lunch options?', false);
        $this->respond($t, $poll, $a, '2026-03-01 00:00:00', 'Pizza', 10);
        $this->respond($t, $poll, $b, '2026-03-31 23:59:59');
        $this->respond($t, $this->poll($t, 'Earlier?', false), $a, '2026-02-28 23:59:59');
        $rows = $this->exported($t, ['report' => 'poll_participation'] + self::MARCH);
        $this->assertSame([['Ned Named', 'Lunch options?', 'Answered', null], ['Nia Named', 'Lunch options?', 'Answered', 10]],
            array_map(static fn($r) => [$r['learner'], $r['poll'], $r['participation'], $r['xp']], $rows), 'one row per named response, both date edges, paid reward');
        $this->assertSame(['Nia Named'], self::col($this->exported($t, ['report' => 'poll_participation', 'learner' => (string)$a] + self::MARCH), 'learner'));
        $this->assertStringNotContainsString('Pizza', json_encode($rows), 'no answer content, even for named polls');
    }

    public function testAnonymousPollsAreTotalsBehindTheThresholdOfFive(): void
    {
        $t = self::freshTenant();
        $counts = [0, 1, 4, 5, 6];
        $polls = [];
        foreach ($counts as $n) {
            $polls[$n] = $this->poll($t, 'Survey ' . $n, true);
            for ($i = 1; $i <= $n; $i++) {
                $u = self::learner($t, $i);
                self::learnerName($u, 'Secret' . $i, 'Voter');
                $this->respond($t, $polls[$n], $u, '2026-03-1' . ($i % 9) . ' 10:00:00', 'Strongly disagree', 10);
            }
        }
        $rows = array_column($this->exported($t, ['report' => 'poll_participation'] + self::MARCH), null, 'poll');
        $this->assertCount(5, $rows, 'one aggregate row per anonymous poll - 0 respondents included');
        foreach ([0, 1, 4] as $n) {
            $r = $rows['Survey ' . $n];
            $this->assertSame(['Anonymous poll', PollParticipationReport::SUPPRESSED, null, null, null], [$r['learner'], $r['participation'], $r['submitted_at'], $r['xp'], $r['learner_id']], $n . ' respondents');
        }
        $this->assertSame(['5 respondents', 50], [$rows['Survey 5']['participation'], $rows['Survey 5']['xp']]);
        $this->assertSame(['6 respondents', 60], [$rows['Survey 6']['participation'], $rows['Survey 6']['xp']]);
        $this->assertNull($rows['Survey 6']['learner_id']);
        $this->assertSame(5, PollParticipationReport::DISCLOSURE_MIN);
        // The record count never moves with hidden respondents.
        $before = $this->report($t, ['report' => 'poll_participation'] + self::MARCH)['total'];
        $this->respond($t, $polls[1], self::learner($t, 9), '2026-03-20 10:00:00');
        $this->assertSame($before, $this->report($t, ['report' => 'poll_participation'] + self::MARCH)['total']);
        // Drafts and polls outside the range have no row; their metadata, not their responses, decides.
        $this->poll($t, 'Draft survey', true, 'draft');
        $this->poll($t, 'Old survey', true, 'active', '2025-01-01 00:00:00', '2025-02-01 00:00:00');
        $this->assertSame($before, $this->report($t, ['report' => 'poll_participation'] + self::MARCH)['total']);
    }

    public function testAnonymousPollPrivacyCannotBeBypassed(): void
    {
        $t = self::freshTenant();
        $survey = $this->poll($t, 'Employee survey', true);
        $names = [];
        foreach ([1, 2, 3, 4] as $i) {
            $u = self::learner($t, $i);
            self::learnerName($u, 'Hidden' . $i, 'Respondent');
            $names[] = 'Hidden' . $i;
            $this->respond($t, $survey, $u, '2026-03-1' . $i . ' 10:00:00', 'Strongly disagree', 25);
        }
        $named = $this->poll($t, 'Open question', false);
        self::learnerName(self::learner($t, 5), 'Visible', 'Voter');
        $this->respond($t, $named, self::learner($t, 5), '2026-03-12 10:00:00');
        $forbidden = array_merge($names, ['Strongly disagree', '1 respondent', '2 respondents', '3 respondents', '4 respondents', '"rating"', '100 XP']);
        foreach (array_map(static fn($i) => (string)(self::learner($t, $i)), [1, 2, 3, 4]) as $id) {
            $forbidden[] = '"learner_id":' . $id;
        }
        $attacks = [
            'all' => [], 'one learner' => ['learner' => (string)self::learner($t, 1)], 'one poll' => ['poll' => (string)$survey],
            'one day' => ['range' => 'custom', 'from' => '2026-03-11', 'to' => '2026-03-11'], 'search a respondent' => ['q' => 'Hidden1'],
            'search the poll' => ['q' => 'survey'], 'sort xp' => ['sort' => 'xp', 'dir' => 'desc'], 'sort learner' => ['sort' => 'learner', 'dir' => 'asc'],
            'sort date' => ['sort' => 'submitted_at', 'dir' => 'asc'], 'deep page' => ['page' => '999'],
        ];
        // The admin's own input (the chosen learner, the typed search) is echoed in the applied-filters header: not a disclosure.
        $echo = ['one learner' => ['Hidden1'], 'search a respondent' => ['Hidden1']];
        foreach ($attacks as $label => $in) {
            foreach ($this->outputs($t, ['report' => 'poll_participation'] + $in + self::MARCH) as $format => $text) {
                foreach (array_diff($forbidden, $echo[$label] ?? []) as $secret) {
                    $this->assertStringNotContainsString($secret, $text, $label . ' / ' . $format . ': ' . $secret);
                }
            }
        }
        // A learner filter shows named polls only - whoever the learner is.
        $this->assertSame([], $this->exported($t, ['report' => 'poll_participation', 'learner' => (string)self::learner($t, 1)] + self::MARCH));
        $this->assertSame(['Visible Voter'], self::col($this->exported($t, ['report' => 'poll_participation', 'learner' => (string)self::learner($t, 5)] + self::MARCH), 'learner'));
        $this->assertSame(1, $this->report($t, ['report' => 'poll_participation', 'learner' => (string)self::learner($t, 1)] + self::MARCH)['pages']);
        // Searching a respondent's name never selects the anonymous row; searching its question shows it suppressed.
        $this->assertSame([], $this->exported($t, ['report' => 'poll_participation', 'q' => 'Hidden1'] + self::MARCH));
        $this->assertSame([PollParticipationReport::SUPPRESSED], self::col($this->exported($t, ['report' => 'poll_participation', 'q' => 'Employee'] + self::MARCH), 'participation'));
        // Every format shows the suppression itself.
        foreach ($this->outputs($t, ['report' => 'poll_participation', 'poll' => (string)$survey] + self::MARCH) as $format => $text) {
            $this->assertStringContainsString('Suppressed for privacy', $text, $format);
        }
        // The XP ledger stays auditable: Transactions names who received the anonymous poll's XP - never the answer.
        $tx = $this->exported($t, ['report' => 'xp_transactions', 'event_type' => 'poll', 'range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-12-31']); // the rewards were paid today
        $this->assertEqualsCanonicalizing(array_map(static fn($n) => $n . ' Respondent', $names), self::col($tx, 'learner'));
        $this->assertStringNotContainsString('Strongly disagree', json_encode($tx));
        // Foreign / unknown poll ids are refused.
        $this->assertNotSame([], GamificationReports::normalize(['report' => 'poll_participation', 'poll' => (string)$this->poll(self::freshTenant(), 'Elsewhere', true)], $this->catalog($t), self::TODAY)['errors']);
    }

    public function testAnExportFixesTheAnonymousDisclosureAtItsStart(): void
    {
        $t = self::freshTenant();
        $survey = $this->poll($t, 'Pulse', true);
        foreach ([1, 2, 3, 4] as $i) {
            $this->respond($t, $survey, self::learner($t, $i), '2026-03-1' . $i . ' 10:00:00');
        }
        $named = $this->poll($t, 'Named pulse', false);
        $this->respond($t, $named, self::learner($t, 6), '2026-03-20 10:00:00');
        $result = GamificationReports::run($this->params($t, ['report' => 'poll_participation', 'sort' => 'submitted_at', 'dir' => 'desc'] + self::MARCH), $this->catalog($t), true);
        $rows = $result['rows'];
        $first = $rows->current(); // export start: membership and disclosure fixed
        $this->respond($t, $survey, self::learner($t, 5), '2026-03-15 10:00:00'); // the cohort crosses 4 -> 5 mid-export
        $all = [$first];
        for ($rows->next(); $rows->valid(); $rows->next()) {
            $all[] = $rows->current();
        }
        $anon = array_values(array_filter($all, static fn($r) => !empty($r['_aggregate'])));
        $this->assertSame([PollParticipationReport::SUPPRESSED], self::col($anon, 'participation'), 'decided at export start, never partially');
        $this->assertSame(['5 respondents'], self::col(array_values(array_filter($this->exported($t, ['report' => 'poll_participation'] + self::MARCH), static fn($r) => !empty($r['_aggregate']))), 'participation'), 'the next export discloses the total');
    }

    // ================================================================ Engagement + course completions

    public function testEngagementColumnsComeFromTheirOwnSources(): void
    {
        $t = self::freshTenant();
        (new LevelCatalogService(self::db($t)))->ensureDefaults();
        $u = static fn(int $i) => self::learner($t, $i);
        foreach (range(1, 8) as $i) {
            self::learnerName($u($i), 'L' . $i, 'Engaged');
        }
        $admin = $this->admin($t);
        $march = static fn(string $day) => '2026-03-' . $day . ' 10:00:00';
        // L1: +100 in range. L2: +100 and -30 in range. L3: +200 before the range, -50 in it (negative period).
        $admin->awardXp($u(1), 100, 'x', self::ADMIN, null);
        $admin->awardXp($u(2), 100, 'x', self::ADMIN, null);
        $admin->deductXp($u(2), 30, 'x', self::ADMIN, null);
        $admin->awardXp($u(3), 200, 'x', self::ADMIN, null);
        $admin->deductXp($u(3), 50, 'x', self::ADMIN, null);
        $ledger = self::db($t)->select('SELECT id, user_id, amount FROM {xp_ledger} WHERE {tenant} ORDER BY id');
        foreach ($ledger as $row) {
            self::ledgerAt($t, (int)$row['id'], (int)$row['user_id'] === $u(3) && (int)$row['amount'] > 0 ? '2026-02-10 10:00:00' : $march('05'));
        }
        // L4: challenge completed, quiz passed, named poll, anonymous poll - and rewards for them in the ledger.
        $ch = $this->challenge($t, 'Sprint', 'milestone', 1, 0, null);
        $this->participant($t, $ch, $u(4), 1, $march('02'), $march('03'));
        $quiz = $this->quizRow($t, 'Q');
        $this->attemptAt($t, $quiz, $u(4), 1, 40, false, $march('04'));
        $this->attemptAt($t, $quiz, $u(4), 2, 90, true, $march('06'));
        $this->respond($t, $this->poll($t, 'Named', false), $u(4), $march('07'));
        $this->respond($t, $this->poll($t, 'Anon', true), $u(4), $march('20'));
        // L5: reward rows WITHOUT the domain action (a challenge / quiz / course reward alone counts nothing).
        foreach ([$this->reward($t, $u(5), 10, 'challenge.completed', 'challenge', $ch), $this->reward($t, $u(5), 10, 'quiz.passed', 'quiz', $quiz),
                     $this->reward($t, $u(5), 10, 'course.completed', 'rule', 4242)] as $id) {
            self::ledgerAt($t, $id, $march('05'));
        }
        // L6: badge awarded then revoked, achievement unlocked then revoked (both historical activity).
        $badge = $this->newBadge($t, 'B');
        $goal = (new AchievementCatalogService(self::db($t)))->create(['name' => 'G', 'description' => 'G.', 'icon' => 'trophy', 'type' => 'xp_earned', 'target' => '1000000', 'xp_reward' => '0', 'badge' => '', 'active' => '1', 'assessment_scope' => 'gamification'], self::ADMIN);
        $admin->awardBadge($u(6), $badge, 'x', self::ADMIN, null);
        $admin->revokeBadge($u(6), $badge, 'x', self::ADMIN);
        $admin->awardAchievement($u(6), $goal, 'x', self::ADMIN);
        $admin->revokeAchievement($u(6), $goal, 'x', self::ADMIN);
        foreach (['user_badges' => 'awarded_at', 'user_achievements' => 'unlocked_at'] as $table => $column) {
            self::sql('UPDATE ' . Db::table($table) . ' SET ' . $column . ' = ' . self::lit($march('08')) . ', revoked_at = ' . self::lit($march('09')) . ' WHERE user_id = ' . $u(6));
        }
        // L7 / L8: Tangerine365 course completions (status 2 + date_complete, database clock), this tenant's courses.
        $clock = new DatabaseClock(self::db($t));
        $dbTime = static fn(string $local) => self::lit($clock->toDatabase(new \DateTimeImmutable($local))->format('Y-m-d H:i:s'));
        $courses = [];
        foreach (['own1' => $t, 'own2' => $t, 'own3' => $t, 'own4' => $t, 'own5' => $t, 'foreign' => $t + 1] as $name => $owner) {
            $courses[$name] = 990000 + count($courses) + $t * 10;
            self::sql('INSERT INTO learning_course (idCourse, name, tenant_id) VALUES (' . $courses[$name] . ', ' . self::lit($name) . ', ' . $owner . ')');
        }
        $enrol = static fn(int $user, int $course, int $status, ?string $done) => self::sql('INSERT INTO learning_courseuser (idUser, idCourse, level, date_inscr, date_complete, status, waiting) VALUES ('
            . $user . ', ' . $course . ', 3, ' . self::lit('2026-01-01 09:00:00') . ', ' . ($done === null ? 'NULL' : $dbTime($done)) . ', ' . $status . ', 0)');
        $enrol($u(7), $courses['own1'], 2, $march('10'));            // completed in range, no Gamification reward
        $enrol($u(7), $courses['own2'], 2, '2026-02-27 10:00:00');   // completed before the range
        $enrol($u(7), $courses['own3'], 1, null);                    // enrolled, in progress
        $enrol($u(7), $courses['own5'], 1, $march('15'));            // a completion date but no longer completed (status reset): not a completion
        $enrol($u(7), $courses['foreign'], 2, $march('11'));         // another tenant's course
        $enrol($u(8), $courses['own4'], 2, '2026-03-31 23:59:59');   // completed in range, with a Gamification reward
        self::ledgerAt($t, $this->reward($t, $u(8), 20, 'course.completed', 'rule', $courses['own4']), $march('31'));

        $rows = array_column($this->exported($t, ['report' => 'engagement'] + self::MARCH), null, 'learner');
        $get = static fn(int $i, string $k) => $rows['L' . $i . ' Engaged'][$k];
        $this->assertSame([100, 70, -50], [$get(1, 'xp'), $get(2, 'xp'), $get(3, 'xp')], 'Net XP: signed applied XP in the range, can be negative');
        $this->assertSame([1, 1, 1, 0], [$get(4, 'challenges'), $get(4, 'quizzes'), $get(4, 'polls'), $get(4, 'badges')], 'L4: one each; the anonymous poll is not counted');
        $this->assertSame([0, 0, 0, 30], [$get(5, 'challenges'), $get(5, 'quizzes'), $get(5, 'courses'), $get(5, 'xp')], 'reward rows alone are XP, not domain activity');
        $this->assertSame([1, 1], [$get(6, 'badges'), $get(6, 'achievements')], 'revoked awards stay historical activity');
        $this->assertSame([1, 1], [$get(7, 'courses'), $get(8, 'courses')], 'Tangerine365 completions in range, this tenant\'s courses, counted once, reward or not');
        $this->assertSame(0, $get(1, 'streak'), 'no qualifying activity (Streak Tracking S5)');
        $this->assertSame('2026-03-07 10:00:00', $get(4, 'last_activity'), 'the later anonymous answer (Mar 20) is never a learner\'s last activity');
        // Filters and sort.
        $this->assertSame(['L4 Engaged'], self::col($this->exported($t, ['report' => 'engagement', 'activity_type' => 'quizzes'] + self::MARCH), 'learner'));
        $this->assertSame(['L4 Engaged'], self::col($this->exported($t, ['report' => 'engagement', 'activity_type' => 'polls'] + self::MARCH), 'learner'));
        $this->assertEqualsCanonicalizing(['L1 Engaged', 'L2 Engaged', 'L5 Engaged', 'L8 Engaged'], self::col($this->exported($t, ['report' => 'engagement', 'activity_type' => 'xp'] + self::MARCH), 'learner'));
        $this->assertSame(['L1 Engaged', 'L2 Engaged'], array_slice(self::col($this->exported($t, ['report' => 'engagement', 'sort' => 'xp', 'dir' => 'desc'] + self::MARCH), 'learner'), 0, 2));
        $this->assertSame('L3 Engaged', self::col($this->exported($t, ['report' => 'engagement', 'sort' => 'xp', 'dir' => 'asc'] + self::MARCH), 'learner')[0]);
        $this->assertSame(['L7 Engaged'], self::col($this->exported($t, ['report' => 'engagement', 'learner' => (string)$u(7)] + self::MARCH), 'learner'));
        $page = $this->report($t, ['report' => 'engagement'] + self::MARCH);
        $this->assertSame([9, 1], [$page['total'], $page['pages']], 'every eligible learner of the tenant');
        // Enterprise: its own learner and course (tenant_id NULL), never a Cloud tenant's.
        self::sql('INSERT INTO learning_course (idCourse, name, tenant_id) VALUES (' . (980000 + $t) . ', ' . self::lit('ent') . ', NULL)');
        self::sql('INSERT INTO learning_courseuser (idUser, idCourse, level, date_inscr, date_complete, status, waiting) VALUES (11, ' . (980000 + $t) . ', 3, NULL, ' . $dbTime($march('12')) . ', 2, 0)');
        self::sql('INSERT INTO learning_courseuser (idUser, idCourse, level, date_inscr, date_complete, status, waiting) VALUES (12, ' . $courses['own1'] . ', 3, NULL, ' . $dbTime($march('12')) . ', 2, 0)');
        $ent = array_column($this->exported(null, ['report' => 'engagement'] + self::MARCH), 'courses', 'learner_id');
        $this->assertSame([1, 0], [$ent[11], $ent[12]], 'Enterprise counts its own course, not a Cloud tenant\'s');
    }

    // ================================================================ tenants

    public function testTheNewReportsIgnoreAnotherTenantsRowsOnTheSameLearner(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $ua = self::learner($a, 1);
        self::learnerName($ua, 'Tess', 'Tenant');
        $chA = $this->challenge($a, 'A challenge', 'milestone', 1, 0, null);
        $this->participant($a, $chA, $ua, 1, '2026-03-02 09:00:00', '2026-03-03 09:00:00');
        $quizA = $this->quizRow($a, 'A quiz');
        $this->attemptAt($a, $quizA, $ua, 1, 80, true, '2026-03-04 10:00:00');
        $namedA = $this->poll($a, 'A named', false);
        $this->respond($a, $namedA, $ua, '2026-03-05 10:00:00');
        $anonA = $this->poll($a, 'A anonymous', true);
        foreach ([2, 3, 4, 5] as $i) {
            $this->respond($a, $anonA, self::learner($a, $i), '2026-03-05 10:00:00');
        }
        $snapshot = fn(?int $tenant): array => array_map(fn(string $r) => json_encode(array_values(array_filter($this->exported($tenant, ['report' => $r] + self::MARCH),
            static fn($row) => $row['learner_id'] !== null || !empty($row['_aggregate'])))), ['challenge_participation', 'quiz_performance', 'poll_participation', 'engagement']);
        [$beforeA, $beforeE] = [$snapshot($a), $snapshot(null)];
        // Tenant B rows on A's learner (and on A's challenge / quiz / poll ids), tenant A rows on Enterprise learner 21.
        foreach ([[$b, $ua], [$a, 21]] as [$owner, $user]) {
            $ch = $this->challenge($owner, 'Foreign challenge', 'milestone', 1, 0, null);
            $this->participant($owner, $ch, $user, 1, '2026-03-02 09:00:00', '2026-03-03 09:00:00');
            self::sql('INSERT INTO ' . Db::table('challenge_participants') . ' (tenant_id, challenge_id, user_id, progress, joined_at) VALUES (' . $owner . ', ' . $chA . ', ' . ($user + 1) . ', 0, ' . self::lit('2026-03-02 09:00:00') . ')');
            $qz = $this->quizRow($owner, 'Foreign quiz');
            $this->attemptAt($owner, $qz, $user, 1, 99, true, '2026-03-04 10:00:00');
            self::sql('INSERT INTO ' . Db::table('quiz_attempts') . ' (tenant_id, quiz_id, user_id, attempt_number, status, started_at, submitted_at, score_pct, passed) VALUES ('
                . $owner . ', ' . $quizA . ', ' . $user . ', 9, ' . self::lit('completed') . ', ' . self::lit('2026-03-04 10:00:00') . ', ' . self::lit('2026-03-04 10:00:00') . ', 99, 1)');
            $this->respond($owner, $this->poll($owner, 'Foreign poll', false), $user, '2026-03-05 10:00:00', 'x');
            // Rows of this owner pointing at tenant A's polls (named and anonymous) and challenge, and a plain XP row.
            foreach ($owner === $b ? [$namedA, $anonA] : [] as $pollA) {
                foreach ([6, 7, 8] as $i) {
                    self::sql('INSERT INTO ' . Db::table('poll_responses') . ' (tenant_id, poll_id, user_id, submitted_at) VALUES (' . $owner . ', ' . $pollA . ', ' . ($user + $i) . ', ' . self::lit('2026-03-05 11:00:00') . ')');
                }
            }
            self::sql('INSERT INTO ' . Db::table('xp_ledger') . ' (tenant_id, user_id, entry_type, amount, applied_amount, balance_after, source_type, created_at) VALUES ('
                . $owner . ', ' . $user . ', ' . self::lit('award') . ', 700, 700, 700, ' . self::lit('rule') . ', ' . self::lit('2026-03-07 10:00:00') . ')');
            foreach (['challenge:' . $chA, 'quiz:' . $quizA] as $ref) {
                self::sql('INSERT INTO ' . Db::table('xp_ledger') . ' (tenant_id, user_id, entry_type, amount, applied_amount, balance_after, source_type, source_ref, created_at) VALUES ('
                    . $owner . ', ' . $user . ', ' . self::lit('award') . ', 500, 500, 500, ' . self::lit(explode(':', $ref)[0]) . ', ' . self::lit($ref) . ', ' . self::lit('2026-03-06 10:00:00') . ')');
            }
        }
        // Tenant A activity of learner 6 pointing ONLY at tenant B's objects: no Last activity may come from any of them.
        $u6 = self::learner($a, 6);
        $when = self::lit('2026-03-09 10:00:00');
        $badgeB = $this->newBadge($b, 'B badge');
        $goalB = (new AchievementCatalogService(self::db($b)))->create(['name' => 'B goal', 'description' => 'G.', 'icon' => 'trophy', 'type' => 'xp_earned', 'target' => '1000000', 'xp_reward' => '0', 'badge' => '', 'active' => '1', 'assessment_scope' => 'gamification'], self::ADMIN);
        self::sql('INSERT INTO ' . Db::table('user_badges') . " (tenant_id, user_id, badge_id, awarded_at, source_type, grant_seq, revoked_at) VALUES ($a, $u6, $badgeB, $when, " . self::lit('manual') . ", 1, $when)");
        self::sql('INSERT INTO ' . Db::table('user_achievements') . " (tenant_id, achievement_id, user_id, current_progress, unlocked_at, revoked_at) VALUES ($a, $goalB, $u6, 1, $when, $when)");
        self::sql('INSERT INTO ' . Db::table('challenge_participants') . " (tenant_id, challenge_id, user_id, progress, joined_at, completed_at) VALUES ($a, "
            . $this->challenge($b, 'B race', 'milestone', 1, 0, null) . ", $u6, 1, " . self::lit('2026-02-01 10:00:00') . ", $when)");
        self::sql('INSERT INTO ' . Db::table('quiz_attempts') . " (tenant_id, quiz_id, user_id, attempt_number, status, started_at, submitted_at, score_pct, passed) VALUES ($a, "
            . $this->quizRow($b, 'B quiz') . ", $u6, 1, " . self::lit('completed') . ", $when, $when, 90, 1)");
        self::sql('INSERT INTO ' . Db::table('poll_responses') . " (tenant_id, poll_id, user_id, submitted_at) VALUES ($a, " . $this->poll($b, 'B named', false) . ", $u6, $when)");
        // A tenant A participation pointing at tenant B's challenge: excluded by the challenge's own predicate.
        self::sql('INSERT INTO ' . Db::table('challenge_participants') . ' (tenant_id, challenge_id, user_id, progress, joined_at) VALUES ('
            . $a . ', ' . $this->challenge($b, 'B challenge', 'milestone', 1, 0, null) . ', ' . self::learner($a, 9) . ', 0, ' . self::lit('2026-03-02 09:00:00') . ')');
        $this->assertSame($beforeA, $snapshot($a), 'tenant A unchanged');
        $this->assertSame($beforeE, $snapshot(null), 'Enterprise unchanged');
        // Foreign ids are refused.
        foreach ([['report' => 'challenge_participation', 'challenge' => (string)$this->challenge($b, 'B only', 'milestone', 1, 0, null)],
                     ['report' => 'quiz_performance', 'quiz' => (string)$this->quizRow($b, 'B only')], ['report' => 'poll_participation', 'poll' => (string)$this->poll($b, 'B only', false)],
                     ['report' => 'engagement', 'learner' => (string)self::learner($b, 1)], ['report' => 'challenge_participation', 'participation_status' => 'Expired'],
                     ['report' => 'engagement', 'activity_type' => 'department']] as $in) {
            $this->assertNotSame([], GamificationReports::normalize($in, $this->catalog($a), self::TODAY)['errors'], json_encode($in));
        }
    }

    public function testArbitrarySortAndDirectionFallBackForTheNewReports(): void
    {
        $t = self::freshTenant();
        foreach (['challenge_participation', 'quiz_performance', 'poll_participation', 'engagement'] as $report) {
            $p = GamificationReports::normalize(['report' => $report, 'sort' => 'u.pass; DROP', 'dir' => 'sideways', 'page' => '99999999999'], $this->catalog($t), self::TODAY);
            $this->assertSame(GamificationReports::definitions()[$report]['sort'][0], $p['sort'], $report);
            $this->assertContains($p['dir'], ['asc', 'desc']);
            $this->assertIsArray(GamificationReports::run($p, $this->catalog($t)));
        }
    }
}
