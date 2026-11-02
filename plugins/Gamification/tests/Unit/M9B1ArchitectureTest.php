<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * M9B1 invariants, checked on the source:
 *  - the four real reports read persisted data only (no GamificationMockData
 *    on their providers, no mock builder left for them in GamificationReports);
 *  - their definitions carry no Department / Scope, Streak is "not tracked"
 *    (never a number), the Transactions statuses have no "Skipped";
 *  - both Reports actions sit behind the controller's view permission and
 *    trusted tenant scope; links and redirects use gmf_query_url();
 *  - the CSV formula guard is M8a's, and Excel cells are not prefixed;
 *  - the Learner filter is a lookup (no learner list in the page).
 */
final class M9B1ArchitectureTest extends TestCase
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

    public function testTheRealReportsReadNoSampleData(): void
    {
        // M9B2: all eight reports are real - no sample data anywhere on the Reports path.
        foreach (array_merge(array_map(static fn($f) => 'src/Reports/' . basename($f), glob(self::root() . '/src/Reports/*.php')),
                     ['src/Support/GamificationReports.php', 'src/Support/GamificationReportExporter.php', 'Features/appCore/views/gamification/reports.php']) as $file) {
            $this->assertStringNotContainsString('GamificationMockData', self::code($file), $file);
        }
        $controller = self::code('Features/appCore/controllers/GamificationAdmController.php');
        foreach (['reports', 'reportexport', 'reportInput'] as $action) {
            $this->assertStringNotContainsString('GamificationMockData', self::method($controller, $action), $action);
        }
        $reports = self::code('src/Support/GamificationReports.php');
        foreach (['dataset', 'learnerSummary', 'transactions', 'awards', 'leaderboardRows', 'challengeRows', 'quizRows', 'pollRows', 'engagementRows', 'participationCounts', 'isPreview'] as $builder) {
            $this->assertStringNotContainsString('function ' . $builder . '(', $reports, 'no sample-data builder or preview switch');
        }
        $run = self::method($reports, 'run');
        $this->assertMatchesRegularExpression('/\$provider = \$catalog->provider\(\$p\[.report.\]\);/', $run, 'every report runs through its provider');
        $this->assertStringNotContainsString('isReal', $run, 'no fallback path');
        $this->assertStringContainsString("if (!empty(\$p['errors'])) {", $run, 'invalid parameters are never run');
        $this->assertSame(['learner_summary', 'xp_transactions', 'badges_achievements', 'challenge_participation', 'leaderboard', 'quiz_performance', 'poll_participation', 'engagement'],
            \Plugin\Gamification\Reports\ReportCatalog::REAL);
        $this->assertStringContainsString('self::filterOptions($catalog, $def[\'filters\'])', self::method($reports, 'normalize'));
        $this->assertStringContainsString('self::filterOptions($catalog, $def[\'filters\'])', self::method($reports, 'describe'));
        $this->assertStringNotContainsString('preview', self::method(self::code('src/Support/GamificationReportExporter.php'), 'filename'), 'no -preview-data file name');
    }

    public function testRealDefinitionsHaveTheApprovedColumns(): void
    {
        defined('IN_TANGERINE365') || define('IN_TANGERINE365', true);
        (new \ReflectionProperty(\Plugin\Gamification\Services\TerminologyService::class, 'current'))->setValue(null, new \Plugin\Gamification\Services\TerminologyService('XP', 'XP'));
        $defs = \Plugin\Gamification\Support\GamificationReports::definitions();
        $columns = static fn(string $r): array => array_column($defs[$r]['columns'], 0);
        $this->assertSame(['rank', 'learner', 'level', 'xp', 'badges', 'achievements', 'challenges', 'quizzes', 'polls', 'streak', 'longest_streak'], $columns('learner_summary'));
        $this->assertSame(['at', 'learner', 'source', 'rule', 'reward', 'amount', 'reward_type', 'tx_status', 'reference'], $columns('xp_transactions'));
        $this->assertSame(['learner', 'item_type', 'item', 'rarity', 'xp', 'earned_at', 'status'], $columns('badges_achievements'));
        $this->assertSame(['rank', 'learner', 'level', 'xp', 'badges', 'streak'], $columns('leaderboard'));
        foreach (\Plugin\Gamification\Reports\ReportCatalog::REAL as $r) {
            $this->assertNotContains('department', $columns($r), $r);
            $this->assertNotContains('department', $defs[$r]['filters'], $r);
            $this->assertNotContains('scope', $defs[$r]['filters'], $r);
            $this->assertArrayNotHasKey('preview', $defs[$r], $r . ' is real');
            foreach ($defs[$r]['columns'] as $c) {
                if ($c[0] === 'streak') {
                    // Streak Tracking S5: real and sortable (while the cached summaries are current).
                    $this->assertSame(['streak', true], [$c[2], $c[3]], $r . ': current streak');
                }
            }
        }
        $this->assertSame('Badges earned', $defs['learner_summary']['columns'][4][1]);
        $this->assertSame('Badges held', $defs['leaderboard']['columns'][4][1]);
        $this->assertArrayNotHasKey('department', \Plugin\Gamification\Support\GamificationReports::filterFields());
        $this->assertArrayNotHasKey('scope', \Plugin\Gamification\Support\GamificationReports::filterFields());
        $this->assertSame('— Not tracked yet', \Plugin\Gamification\Support\GamificationReports::cellText(['streak', 'Streak', 'untracked', false], ['streak' => 0]));
        $catalog = self::code('src/Reports/ReportCatalog.php');
        $this->assertStringContainsString("'tx_status' => ['' => 'All statuses', 'granted' => 'Granted', 'reversed' => 'Reversed', 'revoked' => 'Revoked'],", $catalog, 'no Skipped status');
        foreach (['Department', 'department'] as $word) {
            $this->assertStringNotContainsString($word, self::code('src/Reports/LearnerSummaryReport.php') . self::code('src/Reports/LeaderboardReport.php') . self::code('src/Reports/AwardsReport.php') . self::code('src/Reports/TransactionsReport.php'));
        }
    }

    public function testBothActionsAreGuardedAndLinksUseTheHelper(): void
    {
        $controller = self::code('Features/appCore/controllers/GamificationAdmController.php');
        $init = self::method($controller, 'init');
        $this->assertStringContainsString("\$this->requirePermission('view');", $init, 'every action, reports and reportexport included, needs view');
        $this->assertStringContainsString('TenantScope::current();', $init, 'and a trusted tenant scope');
        foreach (['reports', 'reportexport'] as $action) {
            $body = self::method($controller, $action);
            $this->assertStringNotContainsString('http_build_query(', $body, $action);
            $this->assertMatchesRegularExpression('/GamificationReports::normalize\((\$this->reportInput\(\)|\$input), \$catalog\)/', $body, $action . ' validates against the tenant');
            $this->assertStringNotContainsString("Get::req('tenant", $body, $action);
        }
        $export = self::method($controller, 'reportexport');
        $this->assertStringContainsString("if (\$params['errors'] !== [] || !isset(GamificationReportExporter::FORMATS[\$format])) {", $export, 'an export with invalid parameters or an unknown format is refused');
        $this->assertStringContainsString('$back = array_filter($input,', $export, 'and sent back with the input as sent, so the page shows the same notice');
        $this->assertStringNotContainsString('GamificationReports::query($params)', $export, 'never with corrected (normalized) parameters');
        $this->assertStringContainsString("\$catalog->learnerLookup(", self::method($controller, 'reports'));
        $view = self::code('Features/appCore/views/gamification/reports.php');
        $this->assertStringNotContainsString('http_build_query(', $view);
        $this->assertStringContainsString("<?php if (\$key === 'learner'):", $view, 'the Learner filter is a lookup');
        $this->assertStringNotContainsString('gmf_preview_marker()', $view, 'no report is sample data any more');
        $this->assertStringNotContainsString('preview', $view);
    }

    public function testCsvAndExcelSafety(): void
    {
        $exporter = self::code('src/Support/GamificationReportExporter.php');
        $this->assertStringContainsString('return \Plugin\Gamification\Services\TransactionService::safe($value);', self::method($exporter, 'safe'), 'the M8a formula guard');
        $this->assertStringContainsString('return self::safe(GamificationReports::cellText($column, $row));', self::method($exporter, 'raw'), 'CSV text cells are guarded');
        $this->assertStringNotContainsString('safe(', self::method($exporter, 'xlsx'), 'Excel inline strings are stored as shown');
        $this->assertStringNotContainsString('GamificationMockData', $exporter);
        $this->assertStringContainsString("['=', '+', '-', '@', \"\\t\", \"\\r\"]", self::method(self::code('src/Services/TransactionService.php'), 'safe'));
    }

    public function testTheReportsScriptOnlyDisplays(): void
    {
        $js = (string)file_get_contents(self::root() . '/assets/js/gamification-admin.js');
        $start = strpos($js, 'function initReports()');
        $section = substr($js, $start, strpos($js, '// ------------------------------------------------------------ Poll editor', $start) - $start);
        $this->assertStringContainsString('initLearnerLookup(form);', $section);
        $this->assertStringContainsString("if (query.length < 2) { close(); return; }", $section, 'no lookup below two characters');
        $this->assertStringContainsString("hidden.value = '';", $section, 'editing the text clears the chosen learner');
        $this->assertDoesNotMatchRegularExpression('/reduce\(|\.sort\(|Math\.(max|min)\([^)]*xp/i', $section, 'no report figure is computed in the browser');
    }
}
