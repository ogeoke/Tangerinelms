<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Install\CanonicalSchema;
use Plugin\Gamification\Reports\ReportCatalog;
use Plugin\Gamification\Repositories\StreakSummaryStateRepository;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\LearnerDirectoryService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakRebuildService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Services\StreakSummaryStatus;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Streaks\StreakCategory;
use Plugin\Gamification\Support\GamificationReportExporter;
use Plugin\Gamification\Support\GamificationReports;

/**
 * Streak Tracking S5: admin learner directory and profile, admin
 * leaderboard, the Learner Summary / Leaderboard / Engagement reports
 * (values, effective-streak sorting before paging, exports) and the
 * qualifying-mode change workflow (StreakSummaryStatus).
 */
abstract class StreakAdminIntegrationTestCase extends M7IntegrationTestCase
{
    private const TODAY = '2026-10-15';

    /** Enterprise learners of this class (core_user 20-99, tenant_id NULL), handed out in order. */
    private static int $enterpriseLearner = 20;

    protected function setUp(): void
    {
        parent::setUp();
        SettingsService::flushCache();
        (new \ReflectionProperty(TerminologyService::class, 'current'))->setValue(null, new TerminologyService('XP', 'XP'));
    }

    protected function tearDown(): void
    {
        TerminologyService::reset();
        parent::tearDown();
    }

    private static function enterpriseLearners(int $n): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            if (self::$enterpriseLearner > 99) {
                throw new \LogicException('Out of Enterprise fixture learners.');
            }
            $out[] = self::$enterpriseLearner++;
        }
        return $out;
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::TODAY . ' 12:00:00', new \DateTimeZone(date_default_timezone_get()));
    }

    /** $n consecutive days ending $offset days before TODAY. */
    private static function span(int $n, int $offset = 0): array
    {
        $end = new \DateTimeImmutable(self::TODAY);
        return array_map(static fn(int $i): string => $end->modify('-' . ($offset + $i) . ' days')->format('Y-m-d'), range($n - 1, 0, -1));
    }

    /** Live recording (day + cached summary under the current mode). */
    private function record(?int $tenant, int $user, array $days, string $event = 'lo.completed'): void
    {
        $streaks = new StreakService(self::db($tenant));
        foreach ($days as $day) {
            $this->assertTrue($streaks->recordDay($user, $day, $event, $streaks->mask()), "record $user $day");
        }
    }

    private function settings(?int $tenant, array $values): void
    {
        (new SettingsService(self::db($tenant)))->save($values, self::ADMIN);
        SettingsService::flushCache();
    }

    private function directory(?int $tenant): LearnerDirectoryService
    {
        return new LearnerDirectoryService(self::db($tenant), new TerminologyService('XP', 'XP'), $this->badgeCatalog($tenant), null, self::now());
    }

    private function catalog(?int $tenant): ReportCatalog
    {
        return new ReportCatalog(self::db($tenant), new TerminologyService('XP', 'XP'), self::now());
    }

    private function params(?int $tenant, array $in): array
    {
        $p = GamificationReports::normalize($in + ['range' => 'custom', 'from' => '2000-01-01', 'to' => '2099-12-31'], $this->catalog($tenant), self::TODAY);
        $this->assertSame([], $p['errors']);
        return $p;
    }

    /** Every page of a report, in order. */
    private function pages(?int $tenant, array $in): array
    {
        $rows = [];
        for ($page = 1; ; $page++) {
            $r = GamificationReports::run($this->params($tenant, $in + ['page' => $page]), $this->catalog($tenant));
            $rows = array_merge($rows, $r['rows']);
            if ($page >= $r['pages']) {
                return $rows;
            }
        }
    }

    private function csv(?int $tenant, array $in): array
    {
        $out = fopen('php://memory', 'w+');
        GamificationReportExporter::csv(GamificationReports::run($this->params($tenant, $in), $this->catalog($tenant), true), $out);
        rewind($out);
        $lines = [];
        while (($line = fgetcsv($out, 0, ',', '"', '')) !== false) {
            $lines[] = $line;
        }
        fclose($out);
        $lines[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', $lines[0][0]);
        return $lines;
    }

    private static function pdfText(string $pdf): string
    {
        $text = $pdf;
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m)) {
            foreach ($m[1] as $stream) {
                $inflated = @gzuncompress($stream);
                $text .= "\n" . ($inflated === false ? '' : str_replace("\0", '', $inflated));
            }
        }
        return $text;
    }

    private function marker(?int $tenant): ?array
    {
        return StreakSummaryStateRepository::decode((new StreakSummaryStateRepository(self::db($tenant)))->raw());
    }

    /** Every table's content except the cached streak summary columns and the settings (marker) rows. */
    private function fingerprint(): array
    {
        $out = [];
        foreach (CanonicalSchema::TABLES as $table => $spec) {
            if ($table === 'settings') {
                continue;
            }
            $columns = array_keys($spec['columns']);
            if ($table === 'user_state') {
                $columns = array_values(array_diff($columns, ['current_streak', 'longest_streak', 'last_activity_date', 'updated_at']));
            }
            $out[$table] = hash('sha256', json_encode(self::db(null)->selectAcrossTenants('SELECT ' . implode(', ', $columns) . ' FROM {' . $table . '} ORDER BY id')));
        }
        return $out;
    }

    // ------------------------------------------------------------------ learner directory and profile

    /** The directory and the profile show the effective current streak, the longest run, the last qualifying day and at risk. */
    public function testDirectoryAndProfileShowTheLearnersRealStreak(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        $names = [1 => 'Ann', 2 => 'Bob', 3 => 'Cat', 4 => 'Dan', 5 => 'Eve'];
        foreach ($names as $i => $n) {
            self::learnerName(self::learner($t, $i), $n, 'Learner');
        }
        $this->record($t, self::learner($t, 2), self::span(3));                                     // active, today
        $this->record($t, self::learner($t, 3), self::span(4, 1));                                  // grace day: at risk
        $this->record($t, self::learner($t, 4), self::span(6, 3));                                  // expired
        $this->record($t, self::learner($t, 5), array_merge(['2026-09-01', '2026-09-02', '2026-09-03', '2026-09-04', '2026-09-05', '2026-09-06', '2026-09-07', '2026-09-08'], self::span(2)));
        // Days that must not count: learner 1's sign-ins (not course progress) and learner 2's day after today (clock skew).
        foreach ([[1, self::TODAY, StreakCategory::LOGIN], [1, '2026-10-14', StreakCategory::LOGIN], [2, '2026-10-16', StreakCategory::PROGRESS]] as [$i, $day, $cat]) {
            self::$raw->exec('INSERT INTO learning_gamification_streak_log (tenant_id, user_id, activity_date, qualifying_event, categories, created_at) VALUES ('
                . $t . ', ' . self::learner($t, $i) . ", '$day', 'test.day', $cat, '2026-10-01 00:00:00')");
        }
        $rows = [];
        foreach ($this->directory($t)->directory(['q' => '', 'level' => 0, 'page' => 1, 'id' => 0])['rows'] as $r) {
            $rows[$r['id']] = $r['streak'];
        }
        $pick = static fn(array $s): array => [$s['tracked'], $s['current'], $s['longest'], $s['last_day'], $s['at_risk']];
        $this->assertSame([false, 0, 0, null, false], $pick($rows[self::learner($t, 1)]), 'new learner: sign-in days do not qualify under course_progress');
        $this->assertSame([true, 3, 3, self::TODAY, false], $pick($rows[self::learner($t, 2)]), 'active; a day after today is not counted');
        $this->assertSame([true, 4, 4, '2026-10-14', true], $pick($rows[self::learner($t, 3)]), 'yesterday: grace, at risk');
        $this->assertSame([true, 0, 6, '2026-10-12', false], $pick($rows[self::learner($t, 4)]), 'expired: 0, never the old run');
        $this->assertSame([true, 2, 8, self::TODAY, false], $pick($rows[self::learner($t, 5)]), 'longest from an older run');
        $this->assertSame('Oct 14, 2026', $rows[self::learner($t, 3)]['last_day_label']);

        $profile = $this->directory($t)->profile(self::learner($t, 3));
        $this->assertSame([true, 4, 4, '2026-10-14', true], $pick($profile['streak']));
        $this->assertTrue($this->directory($t)->showStreaks());

        $this->settings($t, ['module_streaks' => false]);
        $this->assertFalse($this->directory($t)->showStreaks());
        $this->assertNull($this->directory($t)->profile(self::learner($t, 3))['streak'], 'module off: no streak');
        $this->assertSame([null], array_unique(array_column($this->directory($t)->directory(['q' => '', 'level' => 0, 'page' => 1, 'id' => 0])['rows'], 'streak')));
        $this->assertSame(4, $this->rows('streak_log', "tenant_id = $t AND user_id = " . self::learner($t, 3)), 'history kept');
    }

    /** The profile is the tenant's own learner only, and never counts another tenant's day records. */
    public function testProfileIsTenantScoped(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        $this->settings($a, ['streak_qualifying_activity' => 'any']);
        $this->settings($b, ['streak_qualifying_activity' => 'any']);
        $this->record($b, self::learner($b, 1), self::span(5));
        $this->assertNull($this->directory($a)->profile(self::learner($b, 1)), 'another tenant\'s learner is not found');
        // Stray rows: tenant A's learner id with days stored under tenant B.
        (new \Plugin\Gamification\Repositories\StreakRepository(self::db($b)))->record(self::learner($a, 2), self::TODAY, 'lo.completed');
        $this->assertSame([false, 0], [$this->directory($a)->profile(self::learner($a, 2))['streak']['tracked'], $this->directory($a)->profile(self::learner($a, 2))['streak']['current']]);
        $this->assertNull($this->directory(null)->profile(self::learner($a, 2)), 'Enterprise does not see a Cloud learner');
    }

    // ------------------------------------------------------------------ reports: values, sorting, paging, exports

    /**
     * Learner Summary, Leaderboard and Engagement sort by the effective
     * current streak IN THE DATABASE before paging (three pages of ten),
     * expired streaks sort as 0, ties keep each report's tie order, the
     * leaderboard's ranks stay the XP ranks, and CSV / Excel / PDF carry the
     * same rows in the same order as the screen.
     */
    public function testReportsSortByEffectiveStreakBeforePagingAndExportsAgree(): void
    {
        $this->settings(null, ['streak_qualifying_activity' => 'course_progress', 'module_streaks' => true]);
        $users = self::enterpriseLearners(25);
        $expected = [];
        foreach ($users as $k => $u) {
            self::learnerName($u, 'Sorter' . chr(65 + $k), 'Streak');
            $this->award(null, $u, 10 + ($k % 4) * 5); // XP ties of several learners
            $run = [0, 1, 2, 3, 5][$k % 5];
            if ($run > 0) {
                $this->record(null, $u, self::span($run, $k % 2)); // half end yesterday (grace)
            }
            if ($k % 7 === 3) {
                $this->record(null, $u, self::span(12, 20)); // an older, expired run: longest only
            }
            $expected[$u] = $run;
        }
        // An expired long run must sort as 0: cached run 30, ending 3 days ago.
        $expired = self::enterpriseLearners(1)[0];
        self::learnerName($expired, 'Sorter~', 'Expired');
        $this->award(null, $expired, 10);
        $this->record(null, $expired, self::span(30, 3));
        $expected[$expired] = 0;
        $this->assertTrue((new StreakSummaryStatus(self::db(null)))->isCurrent());

        foreach (['learner_summary', 'leaderboard', 'engagement'] as $report) {
            $in = ['report' => $report, 'sort' => 'streak', 'dir' => 'desc'];
            $rows = array_values(array_filter($this->pages(null, $in), static fn(array $r): bool => isset($expected[$r['learner_id']])));
            $this->assertSame(array_map(static fn(array $r) => $expected[$r['learner_id']], $rows), array_column($rows, 'streak'), "$report: effective values");
            $this->assertSame(array_column($rows, 'streak'), self::sortedDesc(array_column($rows, 'streak')), "$report: sorted by current streak across pages");
            $this->assertSame(0, $rows[array_search($expired, array_column($rows, 'learner_id'), true)]['streak'], "$report: expired = 0");
            // The whole report (screen, all pages) and the CSV are the same rows in the same order.
            $screen = $this->pages(null, $in);
            $csv = $this->csv(null, $in);
            $streakCol = array_search('Current streak (days)', $csv[0], true);
            $this->assertSame(array_column($screen, 'learner'), array_column(array_slice($csv, 1), array_search('Learner', $csv[0], true)), "$report: CSV order = screen");
            $this->assertSame(array_map('strval', array_column($screen, 'streak')), array_column(array_slice($csv, 1), $streakCol), "$report: CSV values = screen");
            // Excel and PDF: the learners appear in the screen's order.
            $run = GamificationReports::run($this->params(null, $in), $this->catalog(null), true);
            $xlsx = GamificationReportExporter::xlsx($run, ['Report' => $report]);
            $zip = new \ZipArchive();
            $zip->open($xlsx);
            $sheet = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            @unlink($xlsx);
            if (!class_exists('TCPDF')) {
                require_once dirname(__DIR__, 4) . '/vendor/tecnickcom/tcpdf/tcpdf.php'; // Tangerine365's bundled TCPDF
            }
            $pdf = self::pdfText(GamificationReportExporter::pdf(GamificationReports::run($this->params(null, $in), $this->catalog(null), true), ['Report' => $report]));
            $last = [-1, -1];
            foreach (array_column($screen, 'learner') as $name) {
                if (!str_starts_with($name, 'Sorter')) {
                    continue;
                }
                $pos = [strpos($sheet, '>' . $name . '<'), strpos($pdf, $name)];
                $this->assertNotFalse($pos[0], "$report: $name in Excel");
                $this->assertNotFalse($pos[1], "$report: $name in PDF");
                $this->assertGreaterThan($last[0], $pos[0], "$report: Excel order");
                $this->assertGreaterThan($last[1], $pos[1], "$report: PDF order");
                $last = $pos;
            }
        }

        // Ascending, and the ties: Learner Summary / Engagement by name, then id; Leaderboard in board order (XP desc, id).
        $asc = array_values(array_filter($this->pages(null, ['report' => 'learner_summary', 'sort' => 'streak', 'dir' => 'asc']), static fn(array $r): bool => isset($expected[$r['learner_id']])));
        $this->assertSame(array_column($asc, 'streak'), self::sortedDesc(array_column($asc, 'streak'), true));
        $nameOrder = array_flip(array_column($this->pages(null, ['report' => 'learner_summary', 'sort' => 'learner', 'dir' => 'asc']), 'learner_id'));
        for ($i = 1; $i < count($asc); $i++) {
            if ($asc[$i - 1]['streak'] === $asc[$i]['streak']) {
                $this->assertLessThan($nameOrder[$asc[$i]['learner_id']], $nameOrder[$asc[$i - 1]['learner_id']], 'tie in the report\'s name order (database collation), then id');
            }
        }
        $board = array_values(array_filter($this->pages(null, ['report' => 'leaderboard', 'sort' => 'streak', 'dir' => 'desc']), static fn(array $r): bool => isset($expected[$r['learner_id']])));
        for ($i = 1; $i < count($board); $i++) {
            if ($board[$i - 1]['streak'] === $board[$i]['streak']) {
                $this->assertTrue($board[$i - 1]['xp'] > $board[$i]['xp'] || ($board[$i - 1]['xp'] === $board[$i]['xp'] && $board[$i - 1]['learner_id'] < $board[$i]['learner_id']), 'tie in board order');
            }
        }
        $byRank = [];
        foreach ($this->pages(null, ['report' => 'leaderboard']) as $r) {
            $byRank[$r['learner_id']] = $r['rank'];
        }
        foreach ($board as $r) {
            $this->assertSame($byRank[$r['learner_id']], $r['rank'], 'sorting by streak never changes the XP rank');
        }
    }

    private static function sortedDesc(array $values, bool $asc = false): array
    {
        $asc ? sort($values) : rsort($values);
        return $values;
    }

    // ------------------------------------------------------------------ qualifying-mode change workflow

    /**
     * Changing the qualifying activity marks the cached summaries
     * "updating" in the same save: reports show "Updating" and cannot sort by
     * streak (never a stale value), the directory (day records) follows the
     * new mode at once, and once the worker's rebuild completes reports are
     * current again under the new mode.
     */
    public function testModeChangeIsNeverPresentedStaleAndCompletesInTheBackground(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        $u = self::learner($t, 1);
        self::learnerName($u, 'Mode', 'Changer');
        $this->record($t, $u, self::span(2), 'lo.completed');
        $this->record($t, $u, self::span(5), 'user.login');
        $this->assertSame(['current', 2], [(new StreakSummaryStatus(self::db($t)))->state()['state'], $this->pages($t, ['report' => 'learner_summary'])[0]['streak']]);

        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        $state = (new StreakSummaryStatus(self::db($t)))->state();
        $this->assertSame(['updating', 'login', 1, 0], [$state['state'], $state['mode'], $state['total'], $state['done']], 'marked in the same save (1 learner state row to rebuild)');
        $defs = GamificationReports::definitions($this->catalog($t)->streaks());
        $this->assertSame(['streak_pending', false], array_slice(array_values(array_filter($defs['learner_summary']['columns'], static fn($c) => $c[0] === 'streak'))[0], 2, 2));
        $this->assertStringStartsWith('Updating', $defs['learner_summary']['notes']['Current streak']);
        $p = $this->params($t, ['report' => 'learner_summary', 'sort' => 'streak', 'dir' => 'desc']);
        $this->assertSame(['rank', 'asc'], [$p['sort'], $p['dir']], 'streak sorting is unavailable while updating: the default order, never rank reversed');
        $row = GamificationReports::run($p, $this->catalog($t))['rows'][0];
        $this->assertNull($row['streak'], 'no stale value');
        $this->assertSame('Updating', GamificationReports::cellText(['streak', 'Current streak (days)', 'streak_pending', false], $row));
        $csv = $this->csv($t, ['report' => 'learner_summary']);
        $this->assertSame(['Updating', 'Updating'], [$csv[1][array_search('Current streak (days)', $csv[0], true)], $csv[1][array_search('Longest streak (days)', $csv[0], true)]], 'the CSV says what the screen says, never a blank or a stale value');
        $this->assertSame(5, $this->directory($t)->profile($u)['streak']['current'], 'the directory follows the new mode at once (day records)');

        $result = (new StreakSummaryStatus(self::db($t)))->advance(1000);
        $this->assertSame('current', $result['state']);
        SettingsService::flushCache();
        $this->assertSame(5, $this->pages($t, ['report' => 'learner_summary', 'sort' => 'streak', 'dir' => 'desc'])[0]['streak'], 'current again, under the new mode');
        $this->assertSame(5, (int)self::db($t)->scalar('SELECT current_streak FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]));
        $this->assertSame(5, $this->rows('streak_log', "tenant_id = $t AND user_id = $u"), 'day history kept (one row per day, both categories on 2 of them)');
    }

    /** The rebuild is bounded and resumable, and a newer change supersedes a running one (from the start, for the newest mode). */
    public function testRebuildIsBoundedResumableAndSupersededByANewerChange(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'any']);
        for ($i = 1; $i <= 7; $i++) {
            $this->record($t, self::learner($t, $i), self::span($i), 'user.login');
            $this->record($t, self::learner($t, $i), self::span(1), 'lo.completed');
        }
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        $status = new StreakSummaryStatus(self::db($t));
        $first = $status->advance(2);
        $this->assertSame(['rebuilding', 2], [$first['state'], $first['learners']], 'bounded');
        $this->assertSame([2, 7], [$status->state()['done'], $status->state()['total']], 'progress');
        $token = $this->marker($t)['token'];
        $second = $status->advance(3);
        $this->assertSame([3, 5, $token], [$second['learners'], $status->state()['done'], $this->marker($t)['token']], 'resumed from its cursor');

        $this->settings($t, ['streak_qualifying_activity' => 'login']); // supersedes
        $this->assertNotSame($token, $this->marker($t)['token']);
        $this->assertSame([0, 'login'], [$this->marker($t)['cursor'], $this->marker($t)['mode']], 'restarts from the beginning for the newest mode');
        $this->assertSame('current', $status->advance(100)['state']);
        for ($i = 1; $i <= 7; $i++) {
            $this->assertSame($i, (int)self::db($t)->scalar('SELECT current_streak FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => self::learner($t, $i)]), "learner $i under login");
        }
        $this->assertSame('current', $status->advance(100)['state'], 'nothing more to do');
    }

    /**
     * A tenant without a marker (installed before S5) is not trusted until
     * rebuilt; a corrupted cache is repaired by a rebuild; a full CLI rebuild
     * marks current only if no newer change happened meanwhile.
     */
    public function testUnmarkedAndCorruptedCachesAndTheCliCompareAndSet(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        $u = self::learner($t, 1);
        $this->record($t, $u, self::span(3));
        self::db($t)->execute('UPDATE {user_state} SET current_streak = 99, longest_streak = 99 WHERE {tenant} AND user_id = :u', ['u' => $u]);
        self::db($t)->execute('DELETE FROM {settings} WHERE {tenant} AND setting_key = :k', ['k' => StreakSummaryStateRepository::KEY]);
        $this->assertFalse((new StreakSummaryStatus(self::db($t)))->isCurrent(), 'no marker: not trusted');
        $this->assertNull($this->pages($t, ['report' => 'leaderboard'])[0]['streak'] ?? null);
        $this->assertSame('current', (new StreakSummaryStatus(self::db($t)))->advance(100)['state']);
        $this->assertSame([3, 3], [(int)self::db($t)->scalar('SELECT current_streak FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u]), (int)self::db($t)->scalar('SELECT longest_streak FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $u])], 'corruption repaired by the rebuild');

        // tools/streaks.php: a full rebuild marks current - unless a newer change came in between.
        $status = new StreakSummaryStatus(self::db($t));
        $before = $status->raw();
        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        (new StreakRebuildService(self::db($t)))->rebuildTenant(StreakCategory::maskFor('course_progress'));
        $this->assertFalse($status->completedFullRebuild($before, 'course_progress'), 'mode changed meanwhile');
        $this->assertFalse($status->isCurrent());
        $before = $status->raw();
        (new StreakRebuildService(self::db($t)))->rebuildTenant(StreakCategory::maskFor('login'));
        $this->assertTrue($status->completedFullRebuild($before, 'login'));
        $this->assertTrue($status->isCurrent());
    }

    /** The worker step advances each tenant under its own scope; a tenant that is current (and reconciled, S6) is not touched. */
    public function testWorkerAdvancesEveryTenantInItsOwnScope(): void
    {
        $a = self::freshTenant();
        $b = self::freshTenant();
        foreach ([$a, $b] as $t) {
            $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
            $this->record($t, self::learner($t, 1), self::span(2), 'lo.completed');
            $this->record($t, self::learner($t, 1), self::span(4), 'user.login');
        }
        $this->settings($a, ['streak_qualifying_activity' => 'login']);
        $bMarker = (new StreakSummaryStateRepository(self::db($b)))->raw();
        $result = StreakSummaryStatus::advanceAll(self::db(null), 10000, 30);
        $this->assertGreaterThanOrEqual(1, $result['tenants']);
        $this->assertSame(0, $result['pending']);
        $this->assertTrue((new StreakSummaryStatus(self::db($a)))->isCurrent());
        $bAfter = StreakSummaryStateRepository::decode((new StreakSummaryStateRepository(self::db($b)))->raw());
        $this->assertSame(StreakSummaryStateRepository::decode($bMarker) + ['reconciled' => true], $bAfter, 'a current tenant: summaries untouched; only its one S6 achievement reconciliation recorded');
        $bMarker = (new StreakSummaryStateRepository(self::db($b)))->raw();
        StreakSummaryStatus::advanceAll(self::db(null), 10000, 30);
        $this->assertSame($bMarker, (new StreakSummaryStateRepository(self::db($b)))->raw(), 'a current, reconciled tenant is untouched');
        $this->assertSame(4, (int)self::db($a)->scalar('SELECT current_streak FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => self::learner($a, 1)]), 'A rebuilt under login');
        $this->assertSame(2, (int)self::db($b)->scalar('SELECT current_streak FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => self::learner($b, 1)]), 'B unchanged (course progress)');
        $this->assertTrue((new StreakSummaryStatus(self::db(null)))->isCurrent(), 'Enterprise as well');
    }

    // ------------------------------------------------------------------ module, isolation, side effects

    /** Module off: no streak columns or streak sorting in reports, none on the admin leaderboard; recording and history continue. */
    public function testModuleDisabled(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress', 'module_streaks' => false]);
        $u = self::learner($t, 1);
        $this->award($t, $u, 10);
        $this->record($t, $u, self::span(3));
        foreach (['learner_summary', 'leaderboard', 'engagement'] as $report) {
            $defs = GamificationReports::definitions($this->catalog($t)->streaks());
            $this->assertNotContains('streak', array_column($defs[$report]['columns'], 0), $report);
            $this->assertArrayNotHasKey('Current streak', $defs[$report]['notes'] ?? []);
            $this->assertNotSame('streak', $this->params($t, ['report' => $report, 'sort' => 'streak'])['sort']);
            $this->assertArrayNotHasKey('streak', array_filter(GamificationReports::run($this->params($t, ['report' => $report]), $this->catalog($t))['rows'][0], static fn($v) => $v !== null), $report);
        }
        $board = new LeaderboardService(self::db($t), new SettingsService(self::db($t)), new TerminologyService('XP', 'XP'), self::now());
        $this->assertFalse($board->showStreaks());
        $this->assertNull($board->adminStandings([], 10)['standings'][0]['streak']);
        $this->assertSame(3, $this->rows('streak_log', "tenant_id = $t AND user_id = $u"), 'recorded and kept while off');
    }

    /** Reports read only their own tenant's cached summaries, in every direction. */
    public function testReportsAreTenantIsolated(): void
    {
        foreach ([[self::freshTenant(), self::freshTenant(), 'A->B'], [null, self::freshTenant(), 'Enterprise->Cloud'], [self::freshTenant(), null, 'Cloud->Enterprise']] as [$scope, $other, $label]) {
            foreach ([$scope, $other] as $tenant) {
                $this->settings($tenant, ['streak_qualifying_activity' => 'any']);
                (new StreakSummaryStatus(self::db($tenant)))->advance(1000); // the mode change's rebuild (empty)
            }
            $outsider = $other === null ? self::enterpriseLearners(1)[0] : self::learner($other, 4);
            $this->record($other, $outsider, self::span(6));
            $this->award($other, $outsider, 10);
            foreach (['learner_summary', 'leaderboard', 'engagement'] as $report) {
                $this->assertNotContains($outsider, array_column($this->pages($scope, ['report' => $report, 'sort' => 'streak', 'dir' => 'desc']), 'learner_id'), "$label $report");
            }
            $this->assertSame(6, array_column($this->pages($other, ['report' => 'leaderboard', 'sort' => 'streak', 'dir' => 'desc']), 'streak', 'learner_id')[$outsider], "$label: own tenant");
        }
    }

    /** Admin views, reports, exports and the rebuild workflow award nothing: only the cached streak columns and the marker change. */
    public function testNoRewardOrNotificationSideEffects(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'any']);
        self::db($t)->insert('achievements', ['name' => 'Seven-day streak', 'progress_type' => 'streak_days', 'target' => \Plugin\Gamification\Infrastructure\SqlValue::int(7)]);
        for ($i = 1; $i <= 3; $i++) {
            $this->award($t, self::learner($t, $i), 10 * $i);
            $this->record($t, self::learner($t, $i), self::span(8), 'user.login');
        }
        $before = $this->fingerprint();
        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        (new StreakSummaryStatus(self::db($t)))->advance(100);
        $this->directory($t)->directory(['q' => '', 'level' => 0, 'page' => 1, 'id' => 0]);
        $this->directory($t)->profile(self::learner($t, 1));
        foreach (['learner_summary', 'leaderboard', 'engagement'] as $report) {
            $this->pages($t, ['report' => $report, 'sort' => 'streak', 'dir' => 'desc']);
            $this->csv($t, ['report' => $report, 'sort' => 'streak', 'dir' => 'desc']);
        }
        $after = $this->fingerprint();
        $this->assertSame(array_diff_key($before, ['audit_log' => 1]), array_diff_key($after, ['audit_log' => 1]), 'nothing but the cached summaries and the settings changed');
        $this->assertSame(0, $this->rows('user_achievements', "tenant_id = $t"), 'no streak achievement unlocked (S6)');
    }

    /** No N+1: a directory page adds the same statements for its streaks whether 1 or 8 of its learners have one. */
    public function testDirectoryStreaksAreBatchedPerPage(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        foreach (range(1, 8) as $i) {
            self::learnerName(self::learner($t, $i), 'Batch' . chr(64 + $i), 'Learner');
        }
        $this->record($t, self::learner($t, 1), self::span(3));
        $cost = function () use ($t): array {
            [$on, $offCount] = [null, null];
            foreach ([true, false] as $shown) {
                $this->settings($t, ['module_streaks' => $shown]);
                SettingsService::flushCache();
                [$db, $proxy] = $this->countingDb($t);
                $service = new LearnerDirectoryService($db, new TerminologyService('XP', 'XP'), $this->badgeCatalog($t), null, self::now());
                $service->showStreaks(); // settings read (cached) outside the measurement
                $proxy->queries = 0;
                $rows = $service->directory(['q' => '', 'level' => 0, 'page' => 1, 'id' => 0])['rows'];
                $shown ? $on = $proxy->queries : $offCount = $proxy->queries;
                $this->assertGreaterThan(5, count($rows));
            }
            return [$on, $offCount];
        };
        [$oneOn, $oneOff] = $cost();
        foreach (range(2, 8) as $i) {
            $this->record($t, self::learner($t, $i), self::span($i));
        }
        [$allOn, $allOff] = $cost();
        $this->assertSame($oneOn - $oneOff, $allOn - $allOff, 'the same extra statements for 1 or 8 learners of the page with a streak');
        $this->assertSame(1, $allOn - $allOff, 'one batched day-record query per page');
    }

    /** @return array{0: Db, 1: object} a Db on a driver proxy that counts statements (->queries) */
    private function countingDb(?int $tenant): array
    {
        $real = self::$connection->driver;
        $proxy = new class($real) {
            public int $queries = 0;
            private $real;

            public function __construct($real)
            {
                $this->real = $real;
            }

            public function query($sql)
            {
                $this->queries++;
                return $this->real->query($sql);
            }

            public function __call($name, $args)
            {
                return $this->real->$name(...$args);
            }
        };
        return [new Db($proxy, Db::driverOf($real), TenantScope::forTenant($tenant)), $proxy];
    }

    /**
     * The marker is trusted only for the tenant's current mode; a CLI rebuild
     * cannot mark current over a change made while it ran (same mode, new
     * request); and a marker write never touches another tenant's marker,
     * even one holding an identical value.
     */
    public function testMarkerTrustCompareAndSetAndTenantScope(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        $u = self::learner($t, 1);
        self::learnerName($u, 'Trust', 'Learner');
        $this->record($t, $u, self::span(2));
        $repo = new StreakSummaryStateRepository(self::db($t));
        $repo->replace(StreakSummaryStatus::marker('login', 'current'));
        $this->assertFalse((new StreakSummaryStatus(self::db($t)))->isCurrent(), 'a current marker for another mode is not trusted');
        $this->assertNull($this->pages($t, ['report' => 'learner_summary'])[0]['streak']);
        $this->assertSame('current', (new StreakSummaryStatus(self::db($t)))->advance(100)['state'], 'rebuilt for the current mode');

        // The CLI read the marker, then an admin changed the mode and back while it ran: same mode, new request.
        $status = new StreakSummaryStatus(self::db($t));
        $before = $status->raw();
        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        $this->assertSame('rebuilding', $this->marker($t)['state']);
        $this->assertFalse($status->completedFullRebuild($before, 'course_progress'), 'a newer request is never overwritten');
        $this->assertFalse($status->isCurrent());

        // Two tenants whose markers hold the same bytes: a compare-and-set in one never writes the other.
        foreach ([[self::freshTenant(), self::freshTenant(), 'A->B'], [self::freshTenant(), null, 'Cloud->Enterprise'], [null, self::freshTenant(), 'Enterprise->Cloud']] as [$a, $b, $label]) {
            $enterprise = (new StreakSummaryStateRepository(self::db(null)))->raw();
            foreach ([$a, $b] as $tenant) {
                (new SettingsService(self::db($tenant)))->all(); // initialised: a marker row exists
                SettingsService::flushCache();
            }
            $shared = StreakSummaryStateRepository::encode(StreakSummaryStatus::marker('course_progress', 'rebuilding', 5));
            foreach ([$a, $b] as $tenant) {
                self::db($tenant)->execute('UPDATE {settings} SET setting_value = :v WHERE {tenant} AND setting_key = :k', ['v' => $shared, 'k' => StreakSummaryStateRepository::KEY]);
            }
            $this->assertTrue((new StreakSummaryStateRepository(self::db($a)))->compareAndSet($shared, StreakSummaryStatus::marker('course_progress', 'current')), $label);
            $this->assertSame($shared, (new StreakSummaryStateRepository(self::db($b)))->raw(), "$label: the other tenant's identical marker untouched");
            if ($enterprise !== null) {
                (new StreakSummaryStateRepository(self::db(null)))->replace(StreakSummaryStateRepository::decode($enterprise));
            }
        }
    }

    /** A learner whose rebuild fails keeps the summaries "updating": another full pass retries, and only a clean pass marks current. */
    public function testAFailedLearnerKeepsTheSummariesUpdating(): void
    {
        $t = self::freshTenant();
        $this->settings($t, ['streak_qualifying_activity' => 'course_progress']);
        foreach ([1, 2, 3] as $i) {
            $this->record($t, self::learner($t, $i), self::span($i), 'user.login');
        }
        $this->settings($t, ['streak_qualifying_activity' => 'login']);
        $poisoned = self::learner($t, 2);
        $fault = static function (string $stage, ?int $user) use ($poisoned): void {
            if ($user === $poisoned) {
                throw new \RuntimeException('injected failure');
            }
        };
        $faulty = new StreakSummaryStatus(self::db($t), null, new StreakRebuildService(self::db($t), $fault));
        $result = $faulty->advance(100);
        $this->assertSame(['rebuilding', 1], [$result['state'], $result['failed']], 'a full pass with a failed learner ends this run (no retry loop within it)');
        $this->assertSame(['rebuilding', 1], [$faulty->advance(100)['state'], $faulty->advance(100)['failed']], 'still failing: still updating, one pass per run');
        $this->assertFalse($faulty->isCurrent(), 'never current while a learner may hold another mode\'s summary');
        $this->assertSame([3, 0], [$this->marker($t)['retried'], $this->marker($t)['cursor']], 'another full pass is scheduled each time');
        $this->assertNull($this->pages($t, ['report' => 'learner_summary'])[0]['streak'], 'reports keep saying Updating');
        $this->assertSame('current', (new StreakSummaryStatus(self::db($t)))->advance(100)['state'], 'a clean pass completes');
        $this->assertSame(2, (int)self::db($t)->scalar('SELECT current_streak FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $poisoned]));
    }
}
