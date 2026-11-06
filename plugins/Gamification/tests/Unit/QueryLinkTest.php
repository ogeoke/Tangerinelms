<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Tangerine365 sets arg_separator.output to "&amp;". A view that builds a link
 * with a bare http_build_query() and then escapes it for the href produces
 * "&amp;amp;", and the browser sends "amp;q" / "amp;page" (search, filters
 * and pages silently lost). The admin Learners, Transactions,
 * Leaderboards and Reports pages and the learner Activity and Leaderboard pages build their links with
 * gmf_query_url(): this runs each view's own URL builder under Tangerine365's
 * separator and checks the search, filter and pagination links.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class QueryLinkTest extends TestCase
{
    private const VIEWS = [
        'Features/appCore/views/gamification/leaderboards.php' => '$pageUrl',
        'Features/appCore/views/gamification/learners.php' => '$pageUrl',
        'Features/appCore/views/gamification/activity.php' => '$ledgerUrl',
        'Features/appLms/views/gamification/activity.php' => '$url',
        'Features/appLms/views/gamification/leaderboard.php' => '$url',
        'Features/appCore/views/gamification/reports.php' => '$reportUrl',
    ];

    protected function setUp(): void
    {
        defined('IN_TANGERINE365') || define('IN_TANGERINE365', true);
        require_once dirname(__DIR__, 2) . '/src/Support/gamification-view-helpers.php';
        ini_set('arg_separator.output', '&amp;');
    }

    /** The URL builder closure as the view defines it, evaluated with the view's variables. */
    private static function builder(string $view, array $vars, ?string $name = null): \Closure
    {
        $src = (string)file_get_contents(dirname(__DIR__, 2) . '/' . $view);
        $name ??= self::VIEWS[$view];
        $start = strpos($src, $name . ' = static ');
        self::assertNotFalse($start, $view . ' defines ' . $name);
        $end = str_starts_with(substr($src, $start + strlen($name) + 10, 2), 'fn') ? strpos($src, ";\n", $start) : strpos($src, "\n};", $start) + 2;
        extract($vars);
        return eval('return ' . substr($src, $start + strlen($name) + 3, $end - $start - strlen($name) - 3) . ';');
    }

    /** Asserts an escaped href decodes to exactly these query parameters. */
    private function assertLink(string $url, string $route, array $expected): void
    {
        $href = gmf_e($url);
        $this->assertStringNotContainsString('&amp;amp;', $href);
        $decoded = html_entity_decode($href, ENT_QUOTES | ENT_HTML5);
        $this->assertSame($url, $decoded);
        $this->assertStringNotContainsString('amp;', $decoded, 'no malformed parameter names');
        parse_str((string)parse_url($decoded, PHP_URL_QUERY), $params);
        $this->assertSame(['r' => $route] + $expected, $params);
    }

    public function testTheHelperIgnoresTangerine365sSeparator(): void
    {
        $this->assertSame('&amp;', ini_get('arg_separator.output'));
        $this->assertLink(gmf_query_url('adm/x', ['q' => 'a b&c', 'status' => 'granted', 'page' => 3]), 'adm/x', ['q' => 'a b&c', 'status' => 'granted', 'page' => '3']);
        $this->assertSame('index.php?r=adm/x', gmf_query_url('adm/x'));
    }

    public function testLeaderboardSearchAndPaginationLinks(): void
    {
        $pageUrl = self::builder('Features/appCore/views/gamification/leaderboards.php', ['board' => ['search' => 'bulk user', 'page' => 2]]);
        $this->assertLink($pageUrl(['page' => 3]), 'adm/gamification/leaderboards', ['q' => 'bulk user', 'page' => '3']);
        $this->assertLink($pageUrl(['page' => 1]), 'adm/gamification/leaderboards', ['q' => 'bulk user']);
        $this->assertLink($pageUrl(['q' => '', 'page' => 5]), 'adm/gamification/leaderboards', ['page' => '5']);
    }

    public function testLearnersSearchFilterPaginationAndProfileLinks(): void
    {
        $pageUrl = self::builder('Features/appCore/views/gamification/learners.php', ['dq' => ['q' => 'ann', 'level' => 7, 'page' => 2, 'id' => 0]]);
        $this->assertLink($pageUrl(['page' => 3]), 'adm/gamification/learners', ['q' => 'ann', 'level' => '7', 'page' => '3']);
        $this->assertLink($pageUrl(['id' => 42]), 'adm/gamification/learners', ['q' => 'ann', 'level' => '7', 'page' => '2', 'id' => '42']);
    }

    public function testTransactionsFilterPaginationAndExportLinks(): void
    {
        $ledgerUrl = self::builder('Features/appCore/views/gamification/activity.php', ['lq' => ['q' => 'x', 'status' => 'reversed', 'type' => 'xp', 'from' => '2026-01-01', 'to' => '2026-01-31', 'sort' => 'oldest', 'page' => 4]]);
        $this->assertLink($ledgerUrl(['page' => 5]), 'adm/gamification/activity', ['q' => 'x', 'status' => 'reversed', 'type' => 'xp', 'from' => '2026-01-01', 'to' => '2026-01-31', 'sort' => 'oldest', 'page' => '5']);
        $this->assertLink($ledgerUrl(['page' => 1, 'op' => 'export']), 'adm/gamification/activity', ['q' => 'x', 'status' => 'reversed', 'type' => 'xp', 'from' => '2026-01-01', 'to' => '2026-01-31', 'sort' => 'oldest', 'op' => 'export']);
    }

    public function testLearnerActivityFilterSearchAndLoadMoreLinks(): void
    {
        $url = self::builder('Features/appLms/views/gamification/activity.php', ['filter' => 'badges', 'search' => 'quiz']);
        $this->assertLink($url(['limit' => 20]), 'lms/gamification/activity', ['filter' => 'badges', 'q' => 'quiz', 'limit' => '20']);
        $this->assertLink($url(['filter' => 'all']), 'lms/gamification/activity', ['q' => 'quiz']);
    }

    public function testLearnerLeaderboardPeriodScopeSearchAndPaginationLinks(): void
    {
        $vars = ['params' => ['period' => 'month', 'scope' => 'global', 'q' => 'ann lee'], 'defaults' => ['period' => 'all', 'scope' => 'global', 'q' => '', 'page' => 1]];
        $url = self::builder('Features/appLms/views/gamification/leaderboard.php', $vars);
        $this->assertLink($url(['page' => 3]), 'lms/gamification/leaderboard', ['period' => 'month', 'q' => 'ann lee', 'page' => '3']);
        $this->assertLink($url(['period' => 'week']), 'lms/gamification/leaderboard', ['period' => 'week', 'q' => 'ann lee']);
        $this->assertLink($url(['period' => 'all', 'q' => '']), 'lms/gamification/leaderboard', []);
    }

    public function testNoViewBuildsAQueryWithTheBareFunction(): void
    {
        foreach (array_keys(self::VIEWS) as $view) {
            $this->assertStringNotContainsString('http_build_query(', (string)file_get_contents(dirname(__DIR__, 2) . '/' . $view), $view . ' uses gmf_query_url()');
        }
    }

    public function testReportSortPageAndExportLinks(): void
    {
        $p = ['report' => 'xp_transactions', 'range' => 'custom', 'from' => '2026-09-01', 'to' => '2026-09-30',
            'filters' => ['learner' => '12', 'event_type' => 'event:course.completed', 'transaction_type' => '', 'tx_status' => 'revoked'],
            'q' => 'ann & lee', 'sort' => 'at', 'dir' => 'desc', 'page' => 2, 'errors' => []];
        $common = ['report' => 'xp_transactions', 'range' => 'custom', 'from' => '2026-09-01', 'to' => '2026-09-30', 'learner' => '12',
            'event_type' => 'event:course.completed', 'tx_status' => 'revoked', 'q' => 'ann & lee'];
        $view = 'Features/appCore/views/gamification/reports.php';
        class_exists('GamificationReports', false) || class_alias(\Plugin\Gamification\Support\GamificationReports::class, 'GamificationReports'); // the view imports it with "use"
        $report = self::builder($view, ['p' => $p]);
        $this->assertLink($report(['sort' => 'amount', 'dir' => 'asc', 'page' => null]), 'adm/gamification/reports', $common + ['sort' => 'amount', 'dir' => 'asc', 'generate' => '1']);
        $this->assertLink($report(['page' => 3]), 'adm/gamification/reports', $common + ['sort' => 'at', 'dir' => 'desc', 'page' => '3', 'generate' => '1']);
        $export = self::builder($view, ['p' => $p], '$exportUrl');
        $this->assertLink($export('xlsx'), 'adm/gamification/reportexport', ['format' => 'xlsx'] + $common + ['sort' => 'at', 'dir' => 'desc']);
    }

    public function testTheReportsControllerBuildsNoBareQuery(): void
    {
        $src = (string)file_get_contents(dirname(__DIR__, 2) . '/Features/appCore/controllers/GamificationAdmController.php');
        $start = strpos($src, 'public function reports()');
        $section = substr($src, $start, strpos($src, 'private function reportInput()', $start) - $start);
        $this->assertStringNotContainsString('http_build_query(', $section, 'the export-error redirect uses gmf_query_url()');
        $this->assertSame(2, substr_count($section, "header('Location: ' . gmf_query_url('adm/gamification/reports'"));
    }
}
