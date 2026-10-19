<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * M8a invariants, checked on the source:
 *  - the read models are services over repositories; controllers only
 *    orchestrate (no SQL, no repository) and views get DTOs;
 *  - nothing on these surfaces takes the tenant, a table, a column or a
 *    sort expression from the request; sorts are a whitelist;
 *  - the learner Activity page and the Hub read the signed-in learner's
 *    own activity (never a user id from the request);
 *  - the replaced mocks are gone and no M8a surface reads mock data;
 *  - the read services never write (no insert / update / execute /
 *    transaction) and never mark a notification shown;
 *  - department and the tenant filter are gone from these pages, and
 *    Transactions never offers "Skipped" (the Event Log's).
 */
final class M8aArchitectureTest extends TestCase
{
    private const SERVICES = ['src/Services/ActivityService.php', 'src/Services/TransactionService.php', 'src/Services/LearnerDirectoryService.php', 'src/Services/XpChartService.php'];
    private const REPOSITORIES = ['src/Repositories/ActivityRepository.php', 'src/Repositories/TransactionRepository.php', 'src/Repositories/LearnerDirectoryRepository.php', 'src/Repositories/DatabaseClock.php'];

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
        $ends = array_filter([strpos($code, "\n    public function ", $start + 10), strpos($code, "\n    private function ", $start + 10), strlen($code)], static fn($p) => $p !== false);
        return substr($code, $start, min($ends) - $start);
    }

    public function testControllersOnlyOrchestrate(): void
    {
        $adm = self::code('Features/appCore/controllers/GamificationAdmController.php');
        $lms = self::code('Features/appLms/controllers/GamificationLmsController.php');
        foreach ([[$adm, 'learners'], [$adm, 'activity'], [$lms, 'activity'], [$lms, 'hub']] as [$code, $name]) { // overview(): its pre-M8a cards are out of scope; its M8a reads are checked below
            $body = self::method($code, $name);
            $this->assertDoesNotMatchRegularExpression('/Repositories\\\\|->select\(|->scalar\(|SELECT |\{xp_ledger\}|core_user/', $body, $name . ': no repository or SQL in the controller');
            $this->assertDoesNotMatchRegularExpression('/tenant/i', $body, $name . ': the tenant never comes from the request');
        }
        foreach (['learners' => 'LearnerDirectoryService', 'activity' => 'TransactionService'] as $name => $service) {
            $this->assertStringContainsString($service, self::method($adm, $name));
        }
        $this->assertStringContainsString('ActivityService', self::method($adm, 'overview'));
        $this->assertStringContainsString('XpChartService', self::method($adm, 'overview'));
        // The learner surfaces pass the signed-in user, never a request value.
        foreach (['activity', 'hub'] as $name) {
            $body = self::method($lms, $name);
            $this->assertMatchesRegularExpression('/ActivityService\([^;]*\)\)->(page|forLearner)\(\$(this->userId\(\)|userId)/', $body, $name . ' reads the signed-in learner\'s own activity');
            $this->assertDoesNotMatchRegularExpression('/Get::req\(\'(user|id|user_id)\'/', $body);
        }
    }

    public function testReadServicesAndRepositoriesNeverWriteOrTrustTheRequest(): void
    {
        foreach (array_merge(self::SERVICES, self::REPOSITORIES) as $file) {
            $code = self::code($file);
            $this->assertDoesNotMatchRegularExpression('/->(insert|update|execute|executeAcrossTenants|transaction|insertIfAbsent|selectForUpdate)\(|shown_at|markShown/', $code, $file . ' only reads');
            $this->assertDoesNotMatchRegularExpression('/\$_(GET|POST|REQUEST|COOKIE)|Get::req/', $code, $file . ' reads nothing from the request');
        }
        // Every plugin-table read is tenant-scoped ({tenant} / {tenant:alias}); the only cross-tenant read is the clock.
        foreach (self::REPOSITORIES as $file) {
            preg_match_all('/selectAcrossTenants\(/', self::code($file), $m);
            $allowed = ['src/Repositories/DatabaseClock.php' => 1, 'src/Repositories/LearnerDirectoryRepository.php' => 1, 'src/Repositories/TransactionRepository.php' => 1];
            $this->assertSame($allowed[$file] ?? 0, count($m[0]), $file);
        }
        $this->assertStringContainsString("'SELECT CURRENT_TIMESTAMP AS n'", self::code('src/Repositories/DatabaseClock.php'));
        $this->assertMatchesRegularExpression('/isEnterprise\(\)\) \{\s*return \[\];\s*\}\s*return \$this->db->selectAcrossTenants/', self::code('src/Repositories/LearnerDirectoryRepository.php'), 'core_user without a tenant column: Enterprise only');
        $this->assertMatchesRegularExpression('/elseif \(\$this->db->scope\(\)->isEnterprise\(\)\) \{\s*\$rows = \$this->db->selectAcrossTenants/', self::code('src/Repositories/TransactionRepository.php'), 'names without a tenant column: Enterprise only');
    }

    public function testSortsAndFiltersAreWhitelists(): void
    {
        $repo = self::code('src/Repositories/TransactionRepository.php');
        $this->assertMatchesRegularExpression("/self::SORTS\[\\\$sort\] \?\? self::SORTS\['newest'\]/", $repo);
        $service = self::code('src/Services/TransactionService.php');
        foreach (['TransactionRepository::STATUSES', 'TransactionRepository::TYPES', 'array_keys(TransactionRepository::SORTS)'] as $list) {
            $this->assertStringContainsString($list, self::method($service, 'normalize'));
        }
        $this->assertSame(['granted', 'reversed', 'revoked'], \Plugin\Gamification\Repositories\TransactionRepository::STATUSES, 'no Skipped: rule outcomes are the Event Log\'s');
        foreach (['src/Repositories/TransactionRepository.php', 'src/Repositories/ActivityRepository.php', 'src/Repositories/LearnerDirectoryRepository.php'] as $file) {
            $code = self::code($file);
            $this->assertStringContainsString("strtr(\$search, ['!' => '!!', '%' => '!%', '_' => '!_'])", str_replace('$q,', '$search,', $code), $file . ' escapes LIKE wildcards');
            $this->assertDoesNotMatchRegularExpression('/LIKE :[a-z0-9]++(?! ESCAPE)/', $code, $file . ': every LIKE has an ESCAPE');
        }
    }

    public function testPagesAreReadFromTheDatabaseNotSlicedInPhp(): void
    {
        $dir = self::code('src/Services/LearnerDirectoryService.php');
        $this->assertStringContainsString('$this->repo->page($q[\'q\'], $level, $base, self::PER_PAGE, $offset)', self::method($dir, 'directory'));
        $this->assertStringContainsString('$this->repo->count(', self::method($dir, 'directory'));
        $tx = self::code('src/Services/TransactionService.php');
        $this->assertStringContainsString('$this->repo->page($f, $q[\'sort\'], self::PER_PAGE, $offset)', self::method($tx, 'page'));
        $export = self::method($tx, 'export');
        $this->assertStringContainsString('$snapshot = $this->repo->snapshot($f, $q[\'sort\']);', $export, 'the export decides its membership once');
        $this->assertStringContainsString('TransactionRepository::snapshotSlice($snapshot, $offset, self::EXPORT_CHUNK)', $export, 'then reads it in bounded chunks');
        $this->assertStringContainsString('$statusAt[$t[\'key\']]', $export, 'with the status recorded at the start');
        $this->assertDoesNotMatchRegularExpression('/->keys\(|->page\(/', $export, 'never re-queries the filtered set while streaming');
        $repo = self::code('src/Repositories/TransactionRepository.php');
        $this->assertStringContainsString('$this->db->selectEach(\'SELECT t.kind AS kind, t.ref AS ref, t.status AS status\' . $sql', self::method($repo, 'snapshot'), 'one streamed statement over the tenant-scoped filtered stream');
        $act = self::code('src/Services/ActivityService.php');
        $this->assertStringContainsString('$this->repo->page($userId, $kinds, $xpOnly, $search, $limit, 0)', self::method($act, 'page'));
        foreach (self::SERVICES as $file) {
            $this->assertDoesNotMatchRegularExpression('/array_slice\(\$this->repo|array_slice\(\$rows/', self::code($file), $file . ' never pages in PHP');
        }
    }

    public function testReplacedMocksAreGoneAndNoM8aSurfaceReadsMockData(): void
    {
        $mock = self::code('src/Support/GamificationMockData.php');
        foreach (['learnerSummary', 'learnerActivity', 'activity', 'activityEvents', 'overviewXpChartData', 'overviewRecentActivity'] as $gone) {
            $this->assertStringNotContainsString('function ' . $gone . '(', $mock, $gone . ' was removed');
        }
        foreach (['LEARNER_TOTAL', 'ACTIVITY_FILTERS', 'ACTIVITY_PAGE_SIZE', 'ACTIVITY_MAX_LIMIT'] as $gone) {
            $this->assertStringNotContainsString($gone, $mock, $gone . ' was removed');
        }
        $adm = self::code('Features/appCore/controllers/GamificationAdmController.php');
        foreach (['learners', 'activity'] as $name) {
            $this->assertStringNotContainsString('GamificationMockData', self::method($adm, $name));
        }
        $overview = self::method($adm, 'overview');
        $this->assertDoesNotMatchRegularExpression('/GamificationMockData::(overviewXpChartData|overviewRecentActivity)/', $overview);
        $this->assertStringNotContainsString('GamificationMockData', self::method(self::code('Features/appLms/controllers/GamificationLmsController.php'), 'activity'));
        foreach (['Features/appCore/views/gamification/learners.php', 'Features/appCore/views/gamification/activity.php', 'Features/appLms/views/gamification/activity.php'] as $view) {
            $this->assertStringNotContainsString('GamificationMockData', self::code($view), $view);
        }
        // The Hub's activity is the real service's; since Streak Tracking S4 so is the streak (no preview data left on the Hub).
        $this->assertMatchesRegularExpression("/'activity' => \[\]/", self::method(self::code('src/Support/GamificationMockData.php'), 'learnerHub'));
        $this->assertMatchesRegularExpression("/'streak' => null/", self::method(self::code('src/Support/GamificationMockData.php'), 'learnerHub'));
        $this->assertStringNotContainsString('gmf_preview_marker()', self::code('Features/appLms/views/gamification/hub.php'));
        $this->assertStringContainsString('StreakPresenter::hub($streaks->learnerView($userId', self::method(self::code('Features/appLms/controllers/GamificationLmsController.php'), 'hub'));
    }

    public function testDepartmentTenantFilterAndClientScalingAreGone(): void
    {
        $learners = self::code('Features/appCore/views/gamification/learners.php');
        $ledger = self::code('Features/appCore/views/gamification/activity.php');
        $this->assertDoesNotMatchRegularExpression('/department/i', $learners);
        $this->assertDoesNotMatchRegularExpression('/department|ledger-tenant|>Tenant<|Skipped/i', $ledger);
        $this->assertStringNotContainsString('data-profiles', $learners, 'no client-side list of every profile');
        $js = (string)file_get_contents(self::root() . '/assets/js/gamification-admin.js');
        $this->assertStringNotContainsString('data-profiles', $js);
        $this->assertStringNotContainsString('gmf-ledger-tenant', $js);
        $this->assertStringNotContainsString('downloadCsv(\'gamification-transactions', $js, 'the export is server-side');
        // The Overview period selector no longer rescales real numbers.
        $overview = (string)file_get_contents(self::root() . '/Features/appCore/views/gamification/overview.php');
        $this->assertStringNotContainsString('data-gmf-learner-xp', $overview);
        $this->assertStringNotContainsString('data-gmf-rule-count', $overview);
    }

    /**
     * Regression (found in M8a): the Overview period menu multiplied the real
     * Top learners XP and Most triggered rules counts by fake factors. The
     * menu's JS rescales only elements carrying its scaling markers; no
     * server-derived value may carry one.
     */
    public function testThePeriodMenuNeverRescalesServerDerivedValues(): void
    {
        $charts = (string)file_get_contents(self::root() . '/assets/js/gamification-charts.js');
        preg_match_all("/querySelectorAll\\('\\[(data-gmf-[a-z-]+)\\]'\\)\\.forEach\\(function \\(el\\) \\{[^}]{0,240}?var base = parseFloat/", $charts, $m);
        $this->assertSame(['data-gmf-kpi-value', 'data-gmf-kpi-trend', 'data-gmf-rule-count', 'data-gmf-learner-xp'], $m[1], 'the markers the menu multiplies');
        $view = self::code('Features/appCore/views/gamification/overview.php');
        foreach (['data-gmf-rule-count', 'data-gmf-learner-xp'] as $marker) {
            $this->assertStringNotContainsString($marker, $view, 'real rule counts / learner XP never carry ' . $marker);
        }
        // The KPI markers only exist in the branch for a KPI that is neither real nor "not tracked" - and no KPI reaches it.
        $this->assertMatchesRegularExpression('/<\\?php else: \\?>\\s*<div class="gmf-kpi-card__value" data-gmf-kpi-value=/', $view);
        preg_match_all("/'key' => '([a-z_]+)'/", self::method(self::code('src/Support/GamificationMockData.php'), 'overviewKpis'), $cards);
        preg_match_all("/'([a-z_]+)' => \\[\\\$this->/", self::method(self::code('src/Services/OverviewMetrics.php'), 'kpis'), $real);
        $real = array_merge($real[1], ['active_challenges']);
        $untracked = ['active_learners'];
        $this->assertStringContainsString("if (\$kpi['key'] === 'active_learners') {", self::method(self::code('Features/appCore/controllers/GamificationAdmController.php'), 'overview'));
        $this->assertSame([], array_values(array_diff($cards[1], $real, $untracked)), 'every Overview KPI card is real (per-period values) or "not tracked"');
    }

    public function testInitFunctionsAreStillWired(): void
    {
        $js = (string)file_get_contents(self::root() . '/assets/js/gamification-admin.js');
        foreach (['initLearnersAdmin', 'initTransactionsLedger'] as $init) {
            $this->assertMatchesRegularExpression('/function ' . $init . '\(\) \{/', $js);
            $this->assertMatchesRegularExpression('/\n\s+' . $init . '\(\);/', $js, $init . ' runs on page load');
        }
        $this->assertStringContainsString("endpoint + '&id=' + encodeURIComponent(id)", $js, 'the profile is fetched from the server');
        $this->assertStringContainsString("endpoint + '&key=' + encodeURIComponent(", $js, 'Inspect is fetched from the server');
    }
}
