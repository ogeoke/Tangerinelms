<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Gamification\Admin\AchievementActionHandler;
use Plugin\Gamification\Admin\AchievementPresenter;
use Plugin\Gamification\Admin\BadgeActionHandler;
use Plugin\Gamification\Admin\BadgePresenter;
use Plugin\Gamification\Admin\CatalogActionHandler;
use Plugin\Gamification\Admin\ChallengeActionHandler;
use Plugin\Gamification\Admin\ChallengePresenter;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Admin\PollActionHandler;
use Plugin\Gamification\Admin\PollPresenter;
use Plugin\Gamification\Services\PollCatalogService;
use Plugin\Gamification\Admin\QuizActionHandler;
use Plugin\Gamification\Admin\QuizPresenter;
use Plugin\Gamification\Services\QuizCatalogService;
use Plugin\Gamification\Admin\RuleActionHandler;
use Plugin\Gamification\Admin\RulePresenter;
use Plugin\Gamification\Admin\LevelActionHandler;
use Plugin\Gamification\Admin\RewardActionHandler;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LmsSourceRepository;
use Plugin\Gamification\Repositories\RedemptionRepository;
use Plugin\Gamification\Repositories\RewardRepository;
use Plugin\Gamification\Services\RewardCatalogService;
use Plugin\Gamification\Services\RewardImageResponder;
use Plugin\Gamification\Services\RewardImageRoute;
use Plugin\Gamification\Services\RewardImageStorage;
use Plugin\Gamification\Services\RewardStatus;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Infrastructure\TenantScopeException;
use Plugin\Gamification\Catalog\AchievementOptions;
use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\OverviewMetrics;
use Plugin\Gamification\Services\RuleCatalogService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Settings\SettingsForm;
use Plugin\Gamification\Settings\SettingsSaveHandler;
use Plugin\Gamification\Settings\SettingsSchema;
use Plugin\Gamification\Support\GamificationMockData;
use Plugin\Gamification\Support\GamificationReportExporter;
use Plugin\Gamification\Support\GamificationReports;

class GamificationAdmController extends AdmController
{
    public $name = 'gamification';

    public function init()
    {
        $this->requirePermission('view');
        if (!\Plugin\Gamification\Install\SchemaGuard::readyForLms()) {
            http_response_code(503);
            exit(htmlspecialchars(\Plugin\Gamification\Install\SchemaNotReadyException::MESSAGE));
        }
        try {
            TenantScope::current();
        } catch (TenantScopeException $e) {
            http_response_code(403);
            exit('Access denied.');
        }
        $base = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
        $dir = _plugins_ . '/Gamification/assets/';
        Util::get_css($base . 'css/gamification.css?v=' . (int)@filemtime($dir . 'css/gamification.css'), true, true);
        Util::get_css($base . 'css/gamification-toast.css?v=' . (int)@filemtime($dir . 'css/gamification-toast.css'), true, true);
        Util::get_js($base . 'js/gamification-core.js?v=' . (int)@filemtime($dir . 'js/gamification-core.js'), true, true, 'text/javascript', 'defer');
        Util::get_js($base . 'js/gamification-admin.js?v=' . (int)@filemtime($dir . 'js/gamification-admin.js'), true, true, 'text/javascript', 'defer');
    }

    /**
     * Loads the shared Lucide icon picker (registry + component) for a page
     * that renders gmf_icon_field() fields; the view must also be rendered
     * with 'gmfIconPicker' => true so _page-close.php outputs the modal.
     * Only pages with icon fields pay for the ~150 KB icon registry.
     */
    private function useIconPicker(): void
    {
        $base = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
        $dir = _plugins_ . '/Gamification/assets/';
        foreach (['js/gamification-icon-registry.js', 'js/gamification-icon-picker.js'] as $file) {
            Util::get_js($base . $file . '?v=' . (int)@filemtime($dir . $file), true, true, 'text/javascript', 'defer');
        }
    }

    public function viewPath()
    {
        return _plugins_ . '/Gamification/Features/appCore/views';
    }

    public function overview()
    {
        $base = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
        $dir = _plugins_ . '/Gamification/assets/';
        // Chart.js is only needed on this one screen, so it's loaded here
        // rather than in init() - it never reaches the other 13 admin
        // pages or any non-Gamification LMS page.
        Util::get_js($base . 'vendor/chart.umd.min.js?v=' . (int)@filemtime($dir . 'vendor/chart.umd.min.js'), true, true, 'text/javascript', 'defer');
        Util::get_js($base . 'js/gamification-charts.js?v=' . (int)@filemtime($dir . 'js/gamification-charts.js'), true, true, 'text/javascript', 'defer');

        // Badges awarded / achievements unlocked (M5), the challenge KPIs (5A), poll (5B) and quiz (5C) participation and total XP
        // awarded (M7) are real: per-period counts and trends; Active learners (not defined yet) is still the Phase 2 preview.
        $real = (new OverviewMetrics(\Plugin\Gamification\Infrastructure\Db::current()))->kpis();
        $kpis = array_map(static function (array $kpi) use ($real): array {
            if ($kpi['key'] === 'active_learners') {
                return ['untracked' => 'Not tracked yet'] + $kpi; // "active" has no agreed definition yet
            }
            if (!isset($real[$kpi['key']])) {
                return $kpi;
            }
            return ['value' => $real[$kpi['key']]['values']['30d'], 'trend' => $real[$kpi['key']]['trends']['30d']] + $real[$kpi['key']] + $kpi;
        }, GamificationMockData::overviewKpis());
        $mostEarned = (new BadgePresenter(BadgeCatalogService::current(), BadgePresenter::filesBaseUrl()))->mostEarned();
        // Most triggered rules are real (Phase 4A): successful rule executions per rule.
        $analytics = GamificationMockData::analytics();
        $analytics['most_triggered_rules'] = (new \Plugin\Gamification\Repositories\RuleRepository(\Plugin\Gamification\Infrastructure\Db::current()))->mostTriggered(5);
        $this->render('overview', [
            'active' => 'overview',
            // Default configuration still owed, or failed (DefaultsBootstrap): shown to administrators until done.
            'defaultsStatus' => \Plugin\Gamification\Install\DefaultsBootstrap::status(\Plugin\Gamification\Infrastructure\Db::current()),
            'kpis' => $kpis,
            'periods' => GamificationMockData::overviewPeriods(),
            // The XP chart (M8a): gross awards per LMS-local bucket, the same figure as Total XP Awarded.
            'xpChartData' => (new \Plugin\Gamification\Services\XpChartService(\Plugin\Gamification\Infrastructure\Db::current(), TerminologyService::current()))->periods(),
            'analytics' => $analytics,
            'mostEarnedBadges' => $mostEarned,
            // Recent activity (M8a): the tenant's latest gamification activity (ActivityService, as on the learner pages).
            'recentActivity' => (new \Plugin\Gamification\Services\ActivityService(\Plugin\Gamification\Infrastructure\Db::current(), TerminologyService::current()))->recent(5),
            // Top learners are real (M7): the all-time board, as on the Leaderboards page.
            'leaderboard' => (new \Plugin\Gamification\Services\LeaderboardService(\Plugin\Gamification\Infrastructure\Db::current(), SettingsService::current(), TerminologyService::current()))->topLearners(5),
        ]);
    }

    /**
     * Rules: GET renders the tenant's rules and the registry-driven Rule
     * Builder; POST (op = save / toggle / delete) goes through
     * RuleActionHandler and answers JSON with the rows re-rendered. Nothing
     * on this page can trigger a reward: RuleEngine runs rules on normalized
     * events from trusted server code only.
     */
    public function rules()
    {
        $service = RuleCatalogService::current();
        $presenter = new RulePresenter($service, BadgeCatalogService::current(), \Plugin\Gamification\Infrastructure\Db::current(), TerminologyService::current());
        if ($this->isPost()) {
            $this->catalogWrite(new RuleActionHandler(RequestGuard::current(), $service), static function () use ($presenter): array {
                $rows = $presenter->rows();
                return ['html' => self::partial('_rule-rows', ['rules' => $rows]), 'count' => count($rows)];
            });
        }
        $this->render('rules', ['gmfTitle' => 'Reward rules', 'gmfSubtitle' => 'Award points and badges when LMS events occur — no code required.', 'active' => 'rules', 'rules' => $presenter->rows(), 'frequencyPolicies' => RulePresenter::policies(), 'ruleBuilder' => $presenter->builder(), 'csrfToken' => (string)Util::getSignature()]);
    }

    /**
     * Legacy route. The standalone XP & Points page was removed: point
     * terminology now lives in Settings -> General, and manual XP
     * adjustments are made per learner from Learners. Kept only so old
     * links/bookmarks land on Settings instead of an error.
     */
    public function xppoints()
    {
        Util::jump_to('index.php?r=adm/gamification/settings');
    }

    /**
     * Levels: GET renders the tenant's ladder; POST (op = save / toggle /
     * move / delete) goes through LevelActionHandler (RequestGuard + the
     * tenant-scoped LevelCatalogService) and answers JSON with the stored
     * ladder re-rendered by the same row partial.
     */
    public function levels()
    {
        $service = LevelCatalogService::current();
        if ($this->isPost()) {
            $this->catalogWrite(new LevelActionHandler(RequestGuard::current(), $service), static fn(array $payload): array => [
                'html' => self::partial('_level-rows', ['levels' => $payload['levels']]),
                'ladder' => array_map(static fn($l) => ['id' => $l['id'], 'number' => $l['level_number'], 'min_xp' => $l['min_xp'], 'name' => $l['name']], $payload['levels']),
            ]);
        }
        $service->ensureDefaults();
        $this->useIconPicker();
        $this->render('levels', ['gmfTitle' => 'Levels', 'gmfSubtitle' => 'Define the level ladder learners climb through.', 'active' => 'levels', 'gmfIconPicker' => true, 'levels' => $service->ladder(), 'levelsPerPage' => 10, 'levelDescriptionMax' => LevelCatalogService::DESCRIPTION_MAX, 'csrfToken' => (string)Util::getSignature()]);
    }

    /**
     * Badges: GET renders the tenant's catalog; POST (op = save / toggle /
     * delete, artwork as a multipart upload) goes through BadgeActionHandler
     * and answers JSON with the catalog re-rendered by the tile partial.
     */
    public function badges()
    {
        $service = BadgeCatalogService::current();
        $presenter = new BadgePresenter($service, BadgePresenter::filesBaseUrl());
        if ($this->isPost()) {
            $upload = isset($_FILES['artwork']) && is_array($_FILES['artwork']) ? $_FILES['artwork'] : null;
            $this->catalogWrite(new BadgeActionHandler(RequestGuard::current(), $service, $upload), static function () use ($presenter): array {
                $tiles = $presenter->tiles();
                return ['html' => self::partial('_badge-tiles', ['badges' => $tiles]), 'count' => count($tiles), 'stats' => self::partial('_stat-cards', ['gmfStats' => $presenter->summary(), 'gmfStatsLabel' => 'Badge summary'])];
            });
        }
        $this->useIconPicker();
        $this->render('badges', ['gmfTitle' => 'Badges', 'gmfSubtitle' => 'Manage the badge catalog.', 'active' => 'badges', 'gmfIconPicker' => true, 'badges' => $presenter->tiles(), 'badgeSummary' => $presenter->summary(), 'badgesPerPage' => 8, 'badgeCategories' => BadgeOptions::CATEGORIES, 'badgeRarities' => BadgeOptions::RARITIES, 'badgeCriteriaOptions' => $service->criteriaOptions(), 'badgeDescriptionMax' => BadgeCatalogService::DESCRIPTION_MAX, 'pointLabel' => TerminologyService::current()->xpPlural(), 'csrfToken' => (string)Util::getSignature()]);
    }

    /**
     * Rewards catalogue (shared by points redemption and challenge gifts): a plain
     * multipart form. A POST goes through RewardActionHandler (manage + CSRF); success
     * redirects with a flash message, a refusal re-renders the page with the
     * field errors and what was typed.
     */
    public function rewards()
    {
        $db = Db::current();
        $errors = [];
        $old = null;
        $error = null;
        if ($this->isPost()) {
            $upload = isset($_FILES['image']) && is_array($_FILES['image']) ? $_FILES['image'] : null;
            [$status, $payload] = $this->runRewardWrite($db, $upload);
            if (($_SERVER['HTTP_X_GMF_AJAX'] ?? '') === '1') {
                // The create / edit dialog posts with fetch: it keeps its state (and the chosen file) on an error and refreshes the catalogue itself.
                $this->json($status, $payload);
            }
            if ($status === 200) {
                $this->flash('success', (string)$payload['message']);
                Util::jump_to('index.php?r=adm/gamification/rewards');
            }
            $errors = (array)($payload['fields'] ?? []);
            $error = (string)($payload['error'] ?? $payload['message'] ?? 'Your change could not be saved.');
            $old = array_map(static fn($v) => is_string($v) ? $v : '', $_POST);
        }
        $repo = new RewardRepository($db);
        $editId = (int)\Tangerine365\lib\Get::req('edit', DOTY_INT, 0);
        $edit = $old !== null && isset($old['id']) && ctype_digit($old['id']) ? $repo->find((int)$old['id']) : ($editId > 0 ? $repo->find($editId) : null);
        $rows = [];
        $now = date('Y-m-d H:i:s');
        foreach ($repo->all(true) as $r) { // archived rewards stay listed for administrators (history); learners never see them
            $r['image_url'] = RewardImageRoute::reward('adm', (int)$r['id'], $r['image_hash'], $r['image_path'] !== null);
            $r['held'] = (int)$db->scalar('SELECT COUNT(*) FROM {reward_redemptions} d WHERE {tenant:d} AND d.reward_id = :r AND d.refunded_at IS NULL', ['r' => (int)$r['id']]);
            $r['waiting'] = (int)$db->scalar('SELECT COUNT(*) FROM {challenge_gift_awards} g WHERE {tenant:g} AND g.reward_id = :r AND g.status = :s', ['r' => (int)$r['id'], 's' => 'awaiting_stock']);
            $elig = $r['eligibility_json'] === null ? [] : (json_decode((string)$r['eligibility_json'], true) ?: []);
            $r['config'] = [
                'id' => (int)$r['id'], 'name' => (string)$r['name'], 'description' => (string)($r['description'] ?? ''), 'reward_type' => (string)$r['reward_type'],
                'points_cost' => $r['points_cost'] === null ? '' : (string)$r['points_cost'], 'challenge_only' => $r['points_cost'] === null, 'course_id' => $r['course_id'] === null ? '' : (string)$r['course_id'],
                'stock_remaining' => $r['stock_remaining'] === null ? '' : (string)$r['stock_remaining'], 'max_per_learner' => $r['max_per_learner'] === null ? '' : (string)$r['max_per_learner'],
                'min_level' => isset($elig['min_level']) ? (string)$elig['min_level'] : '', 'available_from' => $r['available_from'] === null ? '' : substr((string)$r['available_from'], 0, 10),
                'available_until' => $r['available_until'] === null ? '' : substr((string)$r['available_until'], 0, 10), 'instructions' => (string)($r['instructions'] ?? ''),
                'active' => (bool)(int)$r['is_active'], 'auto_approve' => (bool)(int)$r['auto_approve'], 'image_url' => $r['image_url'],
            ];
            $r['status_label'] = $r['archived_at'] !== null ? 'Archived' : ((int)$r['is_active'] ? 'Active' : 'Inactive');
            $from = $r['available_from'] === null ? null : substr((string)$r['available_from'], 0, 19);
            $until = $r['available_until'] === null ? null : substr((string)$r['available_until'], 0, 19);
            $r['availability'] = $r['archived_at'] !== null || !(int)$r['is_active'] ? 'unavailable'
                : ($from !== null && $from > $now ? 'scheduled' : ($until !== null && $until < $now ? 'ended' : ($r['stock_remaining'] !== null && (int)$r['stock_remaining'] <= 0 ? 'out_of_stock' : 'available')));
            $rows[] = $r;
        }
        $this->render('rewards', [
            'gmfTitle' => 'Rewards', 'gmfSubtitle' => 'Create and manage rewards that learners can redeem with points or earn through challenges.', 'active' => 'rewards',
            'rewards' => $rows, 'edit' => $edit, 'old' => $old, 'errors' => $errors, 'error' => $error, 'flash' => $this->takeFlash(),
            'courses' => (new LmsSourceRepository($db))->courses(), 'types' => RewardCatalogService::TYPES, 'csrfToken' => (string)Util::getSignature(),
            'imageMaxMb' => RewardImageStorage::MAX_BYTES / 1048576,
        ]);
    }

    /** Allowed list parameters of the Redemptions page: section prefix r = points redemptions, g = challenge gifts. */
    private const REDEMPTION_PARAMS = ['tab', 'rq', 'rs', 'rt', 'rf', 'rto', 'ro', 'rp', 'rn', 'gq', 'gs', 'gc', 'gf', 'gto', 'go', 'gp', 'gn'];

    /**
     * Redemption requests and challenge gift awards: two filtered, sorted, server-paged lists, their
     * fulfilment actions (POST through RewardActionHandler: manage + CSRF + server-side transitions) and a
     * details view with the audit history (?view=redemption|gift&id=).
     */
    public function redemptions()
    {
        $db = Db::current();
        if ($this->isPost()) {
            [$status, $payload] = $this->runRewardWrite($db, null);
            $this->flash($status === 200 ? 'success' : 'error', (string)($status === 200 ? $payload['message'] : ($payload['error'] ?? $payload['message'] ?? 'That could not be done.')));
            Util::jump_to('index.php?r=adm/gamification/redemptions' . self::listQuery((string)($_POST['back'] ?? '')) . (isset($_POST['view']) && in_array($_POST['view'], ['redemption', 'gift'], true) ? '&view=' . $_POST['view'] . '&id=' . (int)($_POST['view_id'] ?? 0) : ''));
        }
        $repo = new RedemptionRepository($db);
        $view = (string)\Tangerine365\lib\Get::req('view', DOTY_ALPHANUM, '');
        if ($view === 'redemption' || $view === 'gift') {
            $this->redemptionDetail($db, $repo, $view, (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
            return;
        }
        $g = static fn(string $k, string $d = ''): string => (string)\Tangerine365\lib\Get::req($k, DOTY_STRING, $d);
        $date = static fn(string $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : '';
        $in = static fn(string $v, array $allowed): string => in_array($v, $allowed, true) ? $v : '';
        $perPage = static fn(string $v): int => in_array((int)$v, [10, 25, 50], true) ? (int)$v : 10;
        $redemptionStatuses = [RewardStatus::PENDING, RewardStatus::APPROVED, RewardStatus::READY, RewardStatus::FULFILLED, RewardStatus::REJECTED, RewardStatus::CANCELLED];
        $giftStatuses = [RewardStatus::QUALIFIED, RewardStatus::AWAITING_STOCK, RewardStatus::READY, RewardStatus::FULFILLED, RewardStatus::CANCELLED];
        $types = array_keys(RewardCatalogService::TYPES);
        $rf = ['q' => mb_substr(trim($g('rq')), 0, 100), 'status' => $in($g('rs'), $redemptionStatuses), 'type' => $in($g('rt'), $types), 'from' => $date($g('rf')), 'to' => $date($g('rto'))];
        $gf = ['q' => mb_substr(trim($g('gq')), 0, 100), 'status' => $in($g('gs'), $giftStatuses), 'challenge' => ctype_digit($g('gc')) ? $g('gc') : '', 'from' => $date($g('gf')), 'to' => $date($g('gto'))];
        $rNew = $g('ro') !== 'asc';
        $gNew = $g('go') !== 'asc';
        $rn = $perPage($g('rn'));
        $gn = $perPage($g('gn'));
        $tab = $g('tab') === 'gifts' ? 'gifts' : 'redemptions';
        $rTotal = $repo->countRedemptions($rf);
        $gTotal = $repo->countGifts($gf);
        // Small badges on the tabs: requests waiting for a decision, and gifts not yet handed over (real counts, whatever the filters).
        $pendingRedemptions = $repo->countRedemptions(['status' => RewardStatus::PENDING]);
        $outstandingGifts = $repo->countGifts(['status' => RewardStatus::QUALIFIED]) + $repo->countGifts(['status' => RewardStatus::AWAITING_STOCK]) + $repo->countGifts(['status' => RewardStatus::READY]);
        $rPage = max(1, min((int)$g('rp', '1'), max(1, (int)ceil($rTotal / $rn))));
        $gPage = max(1, min((int)$g('gp', '1'), max(1, (int)ceil($gTotal / $gn))));
        $this->render('redemptions', [
            'gmfTitle' => 'Redemptions', 'gmfSubtitle' => 'Approve and fulfil points redemptions, and manage gifts awarded through challenges.', 'active' => 'redemptions',
            'tab' => $tab, 'pendingRedemptions' => $pendingRedemptions, 'outstandingGifts' => $outstandingGifts,
            'redemptions' => $tab === 'redemptions' ? $repo->adminRedemptions($rf, $rNew, $rn, ($rPage - 1) * $rn) : [], 'gifts' => $tab === 'gifts' ? $repo->adminGifts($gf, $gNew, $gn, ($gPage - 1) * $gn) : [],
            'rf' => $rf, 'gf' => $gf, 'rNew' => $rNew, 'gNew' => $gNew, 'rn' => $rn, 'gn' => $gn, 'rPage' => $rPage, 'gPage' => $gPage, 'rTotal' => $rTotal, 'gTotal' => $gTotal,
            'rAny' => $repo->countRedemptions([]) > 0, 'gAny' => $repo->countGifts([]) > 0,
            'giftChallenges' => $repo->giftChallenges(), 'types' => RewardCatalogService::TYPES,
            'redemptionStatuses' => $redemptionStatuses, 'giftStatuses' => $giftStatuses,
            'failedOperations' => $repo->failedOperations(), 'flash' => $this->takeFlash(), 'csrfToken' => (string)Util::getSignature(),
            'listQuery' => self::listQuery((string)($_SERVER['QUERY_STRING'] ?? '')),
        ]);
    }

    /** Only the page's own list parameters are carried through a redirect or a link, never anything else. */
    private static function listQuery(string $query): string
    {
        parse_str($query, $params);
        $keep = array_filter(array_intersect_key($params, array_flip(self::REDEMPTION_PARAMS)), static fn($v) => is_string($v) && $v !== '');
        return $keep ? '&' . http_build_query($keep, '', '&') /* Tangerine365's arg_separator.output is &amp; */ : '';
    }

    private function redemptionDetail(Db $db, RedemptionRepository $repo, string $kind, int $id): void
    {
        $row = $kind === 'redemption' ? $repo->adminRedemption($id) : $repo->adminGift($id);
        if ($row === null) {
            $this->flash('error', 'That record no longer exists in this tenant.');
            Util::jump_to('index.php?r=adm/gamification/redemptions');
        }
        $events = (new RewardRepository($db))->events($kind === 'redemption' ? 'redemption' : 'gift_award', $id);
        $ids = array_values(array_unique(array_filter(array_map(static fn($e) => $e['actor_id'] === null ? null : (int)$e['actor_id'], $events))));
        $names = $repo->userNames($ids);
        $operation = $kind === 'redemption' ? $repo->operationFor($id) : null;
        $this->render('redemption-detail', [
            'gmfTitle' => $kind === 'redemption' ? 'Redemption details' : 'Challenge gift details', 'gmfSubtitle' => 'Review the request, its status history and what can be done next.', 'active' => 'redemptions',
            'kind' => $kind, 'row' => $row, 'events' => $events, 'actorNames' => $names, 'operation' => $operation, 'types' => RewardCatalogService::TYPES,
            'flash' => $this->takeFlash(), 'csrfToken' => (string)Util::getSignature(), 'listQuery' => self::listQuery((string)($_SERVER['QUERY_STRING'] ?? '')),
        ]);
    }

    /** The protected reward image route (admin side): see RewardImageResponder. */
    public function rewardimage()
    {
        $db = Db::current();
        $answer = (new RewardImageResponder($db, RewardImageStorage::forTenant($db->scope()->tenantId())))->resolve('adm', null, $_GET, $_SERVER['HTTP_IF_NONE_MATCH'] ?? null);
        http_response_code($answer['status']);
        foreach ($answer['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($answer['file'] !== null) {
            readfile($answer['file']);
        }
        exit;
    }

    /** @return array{0: int, 1: array} */
    private function runRewardWrite(Db $db, ?array $upload): array
    {
        try {
            return (new RewardActionHandler(RequestGuard::current(), $db, $upload))->handle();
        } catch (\Throwable $e) {
            error_log('[Gamification] Reward change failed: ' . $e->getMessage());
            return [500, ['ok' => false, 'error' => 'Your change could not be saved. Please try again, or contact your administrator if it keeps happening.']];
        }
    }

    private function flash(string $type, string $message): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('gmf_flash', ['type' => $type, 'message' => $message]);
        $session->save();
    }

    /** @return array{type: string, message: string}|null */
    private function takeFlash(): ?array
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $flash = $session->get('gmf_flash');
        if ($flash !== null) {
            $session->remove('gmf_flash');
            $session->save();
        }
        return is_array($flash) ? $flash : null;
    }

    /**
     * Achievements: GET renders the tenant's catalog; POST (op = save /
     * toggle / delete) goes through AchievementActionHandler and answers JSON
     * with the rows re-rendered by the row partial.
     */
    public function achievements()
    {
        $service = AchievementCatalogService::current();
        $badgeService = BadgeCatalogService::current();
        $levels = LevelCatalogService::current();
        $presenter = new AchievementPresenter($service, $badgeService, $levels, BadgePresenter::filesBaseUrl());
        if ($this->isPost()) {
            $this->catalogWrite(new AchievementActionHandler(RequestGuard::current(), $service), static function () use ($presenter): array {
                $rows = $presenter->rows();
                return ['html' => self::partial('_achievement-rows', ['achievements' => $rows]), 'count' => count($rows), 'stats' => self::partial('_stat-cards', ['gmfStats' => $presenter->summary(), 'gmfStatsLabel' => 'Achievement summary'])];
            });
        }
        $levels->ensureDefaults();
        $this->useIconPicker();
        $this->render('achievements', [
            'gmfTitle' => 'Achievements', 'gmfSubtitle' => 'Manage progress-based achievements.', 'active' => 'achievements', 'gmfIconPicker' => true,
            'achievements' => $presenter->rows(), 'achievementSummary' => $presenter->summary(), 'achievementsPerPage' => 6,
            'badges' => (new BadgePresenter($badgeService, BadgePresenter::filesBaseUrl()))->tiles(),
            'progressTypes' => AchievementOptions::types(TerminologyService::current()->xpPlural()),
            'scopeOptions' => AchievementOptions::scopeSelects(), 'objectTypes' => AchievementOptions::OBJECT_TYPES,
            'badgeCategories' => BadgeOptions::CATEGORIES, 'levels' => $levels->ladder(),
            'pointLabel' => TerminologyService::current()->xpPlural(), 'achievementDescriptionMax' => AchievementCatalogService::DESCRIPTION_MAX,
            'csrfToken' => (string)Util::getSignature(),
        ]);
    }

    /**
     * Challenges (Phase 5A): GET renders the tenant's real challenges and the
     * registry-driven Challenge Builder; GET ?participants=<id> answers the
     * participants dialog (JSON); POST (op = save / enable / disable / end)
     * goes through ChallengeActionHandler and answers JSON with the rows
     * re-rendered. Nothing on this page counts progress or pays a reward.
     */
    public function challenges()
    {
        $this->useIconPicker();
        $db = \Plugin\Gamification\Infrastructure\Db::current();
        $service = new ChallengeCatalogService($db);
        $presenter = new ChallengePresenter($service, $db, TerminologyService::current());
        if ($this->isPost()) {
            $this->catalogWrite(new ChallengeActionHandler(RequestGuard::current(), $service), static function () use ($presenter): array {
                $rows = $presenter->rows();
                return ['html' => self::partial('_challenge-rows', ['challenges' => $rows]), 'count' => count($rows), 'summary' => $presenter->summary($rows)];
            });
        }
        $participants = \Tangerine365\lib\Get::req('participants', DOTY_INT, 0);
        if ($participants > 0) {
            try {
                RequestGuard::current()->adminRead();
                $list = $presenter->participants($participants);
                $this->json($list === null ? 404 : 200, $list === null ? ['ok' => false, 'error' => 'That challenge was not found.'] : ['ok' => true] + $list);
            } catch (\Plugin\Gamification\Infrastructure\GuardException $e) {
                $this->json($e->status(), $e->toArray());
            }
        }
        $rows = $presenter->rows();
        $this->render('challenges', ['gmfTitle' => 'Challenges', 'gmfSubtitle' => 'Individual, time-boxed challenges.', 'active' => 'challenges', 'gmfIconPicker' => true, 'challenges' => $rows, 'challengeSummary' => $presenter->summary($rows), 'challengeTypes' => ChallengePresenter::typeLabels(), 'challengeStatuses' => ChallengePresenter::statusLabels(), 'challengesPerPage' => 6, 'challengeBuilder' => $presenter->builder(), 'csrfToken' => (string)Util::getSignature()]);
    }

    /**
     * Leaderboards (M7): the configuration panel shows and saves the tenant's
     * real leaderboard settings (POST op=config, LeaderboardConfigHandler);
     * the standings are the real board for the default period, searched and
     * paged in the database (GET q / page).
     */
    public function leaderboards()
    {
        if ($this->isPost()) {
            try {
                [$status, $payload] = (new \Plugin\Gamification\Admin\LeaderboardConfigHandler(RequestGuard::current(), SettingsService::current()))->handle();
            } catch (\Throwable $e) {
                error_log('[Gamification] Saving the leaderboard configuration failed: ' . $e->getMessage());
                [$status, $payload] = [500, ['ok' => false, 'error' => 'Your change could not be saved. Please try again, or contact your administrator if it keeps happening.']];
            }
            $this->json($status, $payload);
        }
        $settings = SettingsService::current();
        $service = new \Plugin\Gamification\Services\LeaderboardService(\Plugin\Gamification\Infrastructure\Db::current(), $settings, TerminologyService::current());
        $query = ['q' => \Tangerine365\lib\Get::req('q', DOTY_STRING, ''), 'page' => \Tangerine365\lib\Get::req('page', DOTY_INT, 1)];
        $this->render('leaderboards', ['gmfTitle' => 'Leaderboards', 'gmfSubtitle' => 'Configure ranking behaviour and preview current standings.', 'active' => 'leaderboards',
            'board' => $service->adminStandings($query, 10), 'showStreaks' => $service->showStreaks(), 'periodLabel' => \Plugin\Gamification\Services\LeaderboardService::PERIODS[$service->defaultPeriod()][0],
            'config' => \Plugin\Gamification\Admin\LeaderboardConfigHandler::config($settings->all()), 'csrfToken' => (string)Util::getSignature(),
            // Export: the Leaderboard report (M9B1) for the standings shown - the default period and the search.
            'exportUrl' => gmf_query_url('adm/gamification/reportexport', array_filter(['report' => 'leaderboard', 'period' => $service->defaultPeriod(), 'q' => $query['q']], static fn($v) => $v !== ''))]);
    }

    /**
     * Polls (Phase 5B): GET renders the tenant's real polls with their
     * results; POST (op = save / close / delete) goes through
     * PollActionHandler and answers JSON with the rows re-rendered. Nothing on
     * this page records a response or pays a reward.
     */
    public function polls()
    {
        $db = \Plugin\Gamification\Infrastructure\Db::current();
        $service = new PollCatalogService($db);
        $presenter = new PollPresenter($service, $db);
        if ($this->isPost()) {
            $this->catalogWrite(new PollActionHandler(RequestGuard::current(), $service), static function () use ($presenter): array {
                $rows = $presenter->rows();
                return ['html' => self::partial('_poll-rows', ['polls' => $rows]), 'count' => count($rows)];
            });
        }
        $this->render('polls', ['gmfTitle' => 'Polls', 'gmfSubtitle' => 'Create and monitor gamification polls. Lightweight questions that reward participation.', 'active' => 'polls', 'polls' => $presenter->rows(), 'pollStatuses' => PollPresenter::statuses(), 'pollFilters' => PollPresenter::filters(), 'today' => substr($service->now(), 0, 10), 'csrfToken' => (string)Util::getSignature()]);
    }

    /**
     * Quizzes (Phase 5C): GET renders the tenant's quizzes and the Quiz
     * Builder; POST (op = save / close / activate / delete) goes through
     * QuizActionHandler and answers JSON with the rows re-rendered. The rows
     * carry the answer key for Edit / Duplicate: this page is admin-only and
     * the learner page never receives it.
     */
    public function quizzes()
    {
        $db = \Plugin\Gamification\Infrastructure\Db::current();
        $service = new QuizCatalogService($db);
        $presenter = new QuizPresenter($service, $db);
        if ($this->isPost()) {
            $this->catalogWrite(new QuizActionHandler(RequestGuard::current(), $service), static function () use ($presenter): array {
                $rows = $presenter->rows();
                return ['html' => self::partial('_quiz-rows', ['quizzes' => $rows, 'perPage' => 6]), 'summary' => self::partial('_stat-cards', ['gmfStats' => $presenter->summary($rows), 'gmfStatsLabel' => 'Quiz summary']), 'count' => count($rows)];
            });
        }
        $rows = $presenter->rows();
        $this->render('quizzes', ['gmfTitle' => 'Gamification Quizzes', 'gmfSubtitle' => 'Lightweight gamification quizzes — separate from the LMS\'s formal Test/Assessment module.', 'active' => 'quizzes', 'quizzes' => $rows, 'quizSummary' => $presenter->summary($rows), 'quizStatuses' => \Plugin\Gamification\Quizzes\QuizState::adminLabels(), 'quizFilters' => QuizPresenter::filters(), 'quizBadges' => $presenter->badges(), 'quizzesPerPage' => 6, 'today' => substr($service->now(), 0, 10), 'csrfToken' => (string)Util::getSignature()]);
    }

    /**
     * Learners (M8a): the tenant's learner directory - searched, filtered by
     * level and paged in the database (GET q, level, page) - and the
     * selected learner's profile (GET id; default: the first learner of the
     * page). GET op=profile&id= answers that profile as JSON for the in-page
     * switch; an id that is not a learner of this tenant is "not found".
     * The six manual adjustments stay the Phase 2 preview (M8b).
     */
    public function learners()
    {
        $db = \Plugin\Gamification\Infrastructure\Db::current();
        $service = new \Plugin\Gamification\Services\LearnerDirectoryService($db, TerminologyService::current(), BadgeCatalogService::current());
        $query = $service->normalize([
            'q' => \Tangerine365\lib\Get::req('q', DOTY_STRING, ''), 'level' => \Tangerine365\lib\Get::req('level', DOTY_INT, 0),
            'page' => \Tangerine365\lib\Get::req('page', DOTY_INT, 1), 'id' => \Tangerine365\lib\Get::req('id', DOTY_INT, 0),
        ]);
        if ($this->isPost()) {
            // The six manual operations (M8b): POST + manage + CSRF, through LearnerActionHandler.
            try {
                $admin = new \Plugin\Gamification\Services\LearnerAdministrationService($db, TerminologyService::current());
                [$status, $payload] = (new \Plugin\Gamification\Admin\LearnerActionHandler(RequestGuard::current(), $admin, $service))->handle();
            } catch (\Throwable $e) {
                error_log('[Gamification] Learner operation failed: ' . $e->getMessage());
                [$status, $payload] = [500, ['ok' => false, 'error' => 'The change could not be saved. Please try again, or contact your administrator if it keeps happening.']];
            }
            $this->json($status, $payload);
        }
        if (\Tangerine365\lib\Get::req('op', DOTY_ALPHANUM, '') === 'profile') {
            $profile = $query['id'] ? $service->profile($query['id']) : null;
            $this->json($profile ? 200 : 404, $profile ? ['ok' => true, 'profile' => $profile] : ['ok' => false, 'error' => 'This learner could not be found.']);
        }
        $directory = $service->directory($query);
        $profile = ($query['id'] ? $service->profile($query['id']) : null) ?? ($directory['rows'] ? $service->profile($directory['rows'][0]['id']) : null);
        $this->render('learners', [
            'gmfTitle' => 'Learners', 'gmfSubtitle' => 'Inspect and manually adjust an individual learner\'s gamification profile.', 'active' => 'learners',
            'directory' => $directory, 'profile' => $profile, 'learnerNotFound' => $query['id'] && ($profile === null || $profile['id'] !== $query['id']),
            'learnerSummary' => $service->summary(),
            'levels' => $service->levels(), 'showStreaks' => $service->showStreaks(),
            'csrfToken' => (string)Util::getSignature(),
        ] + $service->adjustmentOptions());
    }

    /**
     * Activity / Transactions (M8a): the tenant's persisted reward records
     * (XP ledger, badge grants, achievement unlocks) - searched, filtered,
     * sorted and paged in the database (GET q, status, type, from, to,
     * sort, page). GET op=inspect&key= answers one transaction's details as
     * JSON; GET op=export streams the CSV of the whole filtered set. Read
     * only: nothing here reverses or changes a transaction.
     */
    public function activity()
    {
        $service = new \Plugin\Gamification\Services\TransactionService(\Plugin\Gamification\Infrastructure\Db::current(), TerminologyService::current());
        $in = [];
        foreach (['q', 'status', 'type', 'from', 'to', 'sort'] as $key) {
            $in[$key] = \Tangerine365\lib\Get::req($key, DOTY_STRING, '');
        }
        $in['page'] = \Tangerine365\lib\Get::req('page', DOTY_INT, 1);
        $query = \Plugin\Gamification\Services\TransactionService::normalize($in);
        $op = \Tangerine365\lib\Get::req('op', DOTY_ALPHANUM, '');
        if ($op === 'inspect') {
            $details = $service->inspect((string)\Tangerine365\lib\Get::req('key', DOTY_STRING, ''));
            $this->json($details ? 200 : 404, $details ? ['ok' => true] + $details : ['ok' => false, 'error' => 'This transaction could not be found.']);
        }
        if ($op === 'export') {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="gamification-transactions-' . date('Y-m-d') . '.csv"');
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            $out = fopen('php://output', 'wb');
            try {
                $service->export($query, $out);
            } catch (\Throwable $e) {
                error_log('[Gamification] Transactions export failed: ' . $e->getMessage());
            }
            fclose($out);
            exit;
        }
        $this->render('activity', ['gmfTitle' => 'Activity / Transactions', 'gmfSubtitle' => 'Full auditable ' . TerminologyService::current()->xpPlural() . ' and reward ledger.', 'active' => 'activity',
            'ledger' => $service->page($query), 'ledgerOptions' => $service->options()]);
    }

    /**
     * Reports: the Generate Report form and, once generated (?generate=1),
     * one page of the report. The report, filters, search, sort and page
     * all travel in the URL; GamificationReports validates them (ids against
     * this tenant, strict dates) and runs the same query for the screen and
     * the exports. ?op=learners is the Learner filter's lookup (JSON, a few
     * learners of this tenant by name). init() requires "view" and the
     * trusted tenant scope for every action.
     */
    public function reports()
    {
        $catalog = new \Plugin\Gamification\Reports\ReportCatalog(\Plugin\Gamification\Infrastructure\Db::current(), TerminologyService::current());
        if (\Tangerine365\lib\Get::req('op', DOTY_ALPHANUM, '') === 'learners') {
            $this->json(200, ['ok' => true, 'learners' => $catalog->learnerLookup((string)\Tangerine365\lib\Get::req('q', DOTY_STRING, ''))]);
        }
        $params = GamificationReports::normalize($this->reportInput(), $catalog);
        $result = null;
        $error = null;
        if (\Tangerine365\lib\Get::req('generate', DOTY_INT, 0) && $params['errors'] === []) {
            try {
                $result = GamificationReports::run($params, $catalog);
            } catch (\Throwable $e) {
                error_log('[Gamification] Report "' . $params['report'] . '" failed: ' . $e->getMessage());
                $error = 'The report could not be generated. Please try again, or contact your administrator if it keeps happening.';
            }
        }
        if (\Tangerine365\lib\Get::req('export_error', DOTY_INT, 0)) {
            $error = 'The export could not be created. Please try again, or contact your administrator if it keeps happening.';
        }
        $learner = $params['filters']['learner'] ?? '';
        $this->render('reports', [
            'gmfTitle' => 'Reports', 'gmfSubtitle' => 'Generate and export gamification reports.', 'active' => 'reports',
            'definitions' => GamificationReports::definitions($catalog->streaks()), 'fields' => GamificationReports::filterFields(),
            'options' => GamificationReports::filterOptions($catalog), 'params' => $params, 'result' => $result, 'error' => $error,
            'learnerName' => $learner === '' ? '' : (string)$catalog->learnerName((int)$learner),
            'today' => date('Y-m-d'),
        ]);
    }

    /**
     * Export of a generated report (?format=csv|xlsx|pdf plus the report
     * parameters): every row the screen matched - same report, filters,
     * search and sort. Protected by init()'s "view" permission and tenant
     * scope like every action. Invalid parameters or a failure send the
     * admin back to the report (the notice says why).
     */
    public function reportexport()
    {
        $format = \Tangerine365\lib\Get::req('format', DOTY_ALPHANUM, 'csv');
        $catalog = new \Plugin\Gamification\Reports\ReportCatalog(\Plugin\Gamification\Infrastructure\Db::current(), TerminologyService::current());
        $input = $this->reportInput();
        $params = GamificationReports::normalize($input, $catalog);
        if ($params['errors'] !== [] || !isset(GamificationReportExporter::FORMATS[$format])) {
            // No file. Back to the page with the input AS SENT, so it shows the same notice (never a corrected range).
            $back = array_filter($input, static fn($v) => $v !== '' && $v !== 1) + ['generate' => 1];
            header('Location: ' . gmf_query_url('adm/gamification/reports', $params['errors'] === [] ? $back + ['export_error' => 1] : $back));
            exit;
        }
        try {
            $result = GamificationReports::run($params, $catalog, true);
            $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $by = trim((string)$user->getFullName()) ?: (string)$user->getUserName();
            $meta = GamificationReportExporter::metadata($result, (string)\Tangerine365\lib\Get::sett('page_title', 'Tangerine365'), $by);
            GamificationReportExporter::send($format, $result, $meta);
        } catch (\Throwable $e) {
            error_log('[Gamification] Report export (' . $format . ') failed: ' . $e->getMessage());
            if (!headers_sent()) {
                header('Location: ' . gmf_query_url('adm/gamification/reports', GamificationReports::query($params, ['export_error' => 1])));
            }
        }
        exit;
    }

    /** Report parameters from the request (validated by GamificationReports::normalize). */
    private function reportInput(): array
    {
        $in = [];
        foreach (['report', 'range', 'sort', 'dir'] as $key) {
            $in[$key] = \Tangerine365\lib\Get::req($key, DOTY_ALPHANUM, '');
        }
        foreach (['from', 'to', 'q'] as $key) {
            $in[$key] = \Tangerine365\lib\Get::req($key, DOTY_STRING, '');
        }
        $in['page'] = \Tangerine365\lib\Get::req('page', DOTY_INT, 1);
        foreach (array_keys(GamificationReports::filterFields()) as $key) {
            $in[$key] = \Tangerine365\lib\Get::req($key, DOTY_STRING, '');
        }
        return $in;
    }

    public function eventlog()
    {
        // Real event log of this tenant (Phase 4A): the most recent entries, filtered client-side.
        $db = \Plugin\Gamification\Infrastructure\Db::current();
        $events = (new \Plugin\Gamification\Admin\EventLogPresenter($db))->rows();
        // Delivery health of this tenant's event outbox (Phase 4C): what still waits for the event worker.
        $queue = (new \Plugin\Gamification\Repositories\OutboxRepository($db))->health(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), $db->scope());
        $this->render('eventlog', ['gmfTitle' => 'Event Log', 'gmfSubtitle' => 'Raw LMS events captured by the Gamification plugin for diagnostics and rule evaluation.', 'active' => 'eventlog', 'events' => $events, 'eventsLimit' => \Plugin\Gamification\Admin\EventLogPresenter::LIMIT, 'eventsPerPage' => 8, 'queue' => $queue]);
    }

    /**
     * Settings for the current tenant. GET renders the page; POST (the
     * page's Save) validates and stores the whole form and answers JSON.
     * Writes go through RequestGuard: POST + signed in + manage + CSRF.
     */
    public function settings()
    {
        if ($this->isPost()) {
            $this->saveSettings();
        }
        $values = SettingsService::current()->all();
        $this->render('settings', [
            'gmfTitle' => 'Settings', 'gmfSubtitle' => 'Configure terminology, modules, notifications and privacy.', 'active' => 'settings',
            'settings' => SettingsForm::viewModel($values),
            'settingsDefaultsState' => SettingsForm::state(SettingsSchema::defaults()),
            'settingsLimits' => ['xp_singular' => SettingsSchema::maxLength('xp_singular'), 'xp_plural' => SettingsSchema::maxLength('xp_plural'), 'xp_symbol' => SettingsSchema::maxLength('xp_symbol')],
            'streakSummaries' => (new \Plugin\Gamification\Services\StreakSummaryStatus(\Plugin\Gamification\Infrastructure\Db::current(), SettingsService::current()))->state(),
            'csrfToken' => (string)Util::getSignature(),
            'defaultsStatus' => \Plugin\Gamification\Install\DefaultsBootstrap::status(\Plugin\Gamification\Infrastructure\Db::current()),
            'historicalProtection' => [
                'legacy' => (new \Plugin\Gamification\Services\HistoricalProtectionService(\Plugin\Gamification\Infrastructure\Db::current()))->legacy(),
                'outcome' => \Tangerine365\lib\Get::req('hp', DOTY_ALPHANUM, ''),
                'rules' => (int)\Tangerine365\lib\Get::req('hp_rules', DOTY_INT, 0),
                'achievements' => (int)\Tangerine365\lib\Get::req('hp_achievements', DOTY_INT, 0),
            ],
        ]);
    }

    /**
     * Settings page: turns historical completion protection on for the
     * scope's active rules and achievements that predate it
     * (HistoricalProtectionHandler: POST + manage + CSRF + explicit
     * confirmation; audited per item), then returns to Settings with the
     * outcome. The scope is the request's own, never a submitted one.
     */
    public function historicalprotection()
    {
        $query = ['hp' => 'error'];
        if ($this->isPost()) {
            try {
                [$status, $payload] = (new \Plugin\Gamification\Admin\HistoricalProtectionHandler(RequestGuard::current(),
                    new \Plugin\Gamification\Services\HistoricalProtectionService(\Plugin\Gamification\Infrastructure\Db::current())))->handle();
                $query = $status === 200
                    ? ['hp' => 'done', 'hp_rules' => $payload['result']['rules'], 'hp_achievements' => $payload['result']['achievements']]
                    : ['hp' => $status === 422 ? 'confirm' : 'denied'];
            } catch (\Throwable $e) {
                error_log('[Gamification] Historical completion protection could not be enabled: ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300));
            }
        }
        header('Location: ' . gmf_query_url('adm/gamification/settings', $query) . '#gmf-set-historical');
        exit;
    }

    private function saveSettings(): void
    {
        try {
            [$status, $payload] = (new SettingsSaveHandler(RequestGuard::current(), SettingsService::current()))->handle();
            TerminologyService::reset();
        } catch (\Throwable $e) {
            error_log('[Gamification] Saving settings failed: ' . $e->getMessage());
            [$status, $payload] = [500, ['ok' => false, 'error' => 'Your settings could not be saved. Please try again, or contact your administrator if it keeps happening.']];
        }
        $this->json($status, $payload);
    }

    private function isPost(): bool
    {
        return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
    }

    /**
     * Runs a catalog page's write handler and answers JSON. On success
     * $present turns the payload's domain data into what the page needs
     * (re-rendered rows); raw catalog data never goes back as-is. Any
     * unexpected failure is logged and reported generically.
     */
    private function catalogWrite(CatalogActionHandler $handler, callable $present): void
    {
        try {
            [$status, $payload] = $handler->handle();
            if ($status === 200) {
                $payload = ['ok' => true, 'message' => $payload['message'], 'id' => $payload['id'] ?? null] + $present($payload);
            }
        } catch (\Throwable $e) {
            error_log('[Gamification] Catalog change failed: ' . $e->getMessage());
            [$status, $payload] = [500, ['ok' => false, 'error' => 'Your change could not be saved. Please try again, or contact your administrator if it keeps happening.']];
        }
        $this->json($status, $payload);
    }

    /** Renders a view partial (views/gamification/partials/_name.php) to a string. */
    private static function partial(string $name, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            include _plugins_ . '/Gamification/Features/appCore/views/gamification/partials/' . $name . '.php';
        } finally {
            $html = (string)ob_get_clean();
        }
        return $html;
    }

    private function json(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function requirePermission(string $token): void
    {
        if (!checkPerm($token, true, 'gamification', 'framework')) {
            http_response_code(403);
            exit('Access denied.');
        }
    }
}
