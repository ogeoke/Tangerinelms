<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LeaderboardRepository;
use Plugin\Gamification\Streaks\StreakCalculator;

/**
 * Leaderboards (M7): the learner Leaderboard page, the Hub's rank and mini
 * leaderboard and the admin standings, all from LeaderboardRepository
 * (ranked and paged in the database, for the Db's tenant only).
 *
 * Tenant settings that apply (Settings page):
 *   module_leaderboards = off       learners get no standings
 *   leaderboard_visibility admins   learners get no standings
 *                          own_row  learners see only their own row
 *   leaderboard_anonymize           other learners show as initials ("J. D.");
 *                                   a name search then only finds the viewer
 *   leaderboard_default_period      the period a learner sees first
 *   leaderboard_show_department     no department source exists in Forma for
 *                                   the plugin yet (see docs): no column, no
 *                                   department scope
 *
 * The current learner is matched by id server-side and flagged (is_you);
 * no row carries a user id, username or e-mail.
 *
 * Streaks (Streak Tracking S4): each row's streak is the learner's
 * EFFECTIVE current streak today (grace rule, LMS time zone) under the
 * tenant's current qualifying-activity mode, from the day records of the
 * page's learners in one query (StreakService::currentStreaks) - never the
 * cached summary, which can be expired or (after a mode change) stale. It is
 * display only: ranking stays XP-based. With module_streaks off rows carry
 * streak null and showStreaks is false.
 */
final class LeaderboardService
{
    public const PER_PAGE = 10;
    /** Learner page periods: key => [label, setting value]. */
    public const PERIODS = ['all' => ['All time', 'all-time'], 'month' => ['This month', 'month'], 'week' => ['This week', 'week']];
    public const MINI = 5;

    private LeaderboardRepository $board;
    private StreakService $streaks;
    private SettingsService $settings;
    private TerminologyService $terms;
    private \DateTimeImmutable $now;

    public function __construct(Db $db, SettingsService $settings, TerminologyService $terms, ?\DateTimeImmutable $now = null)
    {
        $this->board = new LeaderboardRepository($db);
        $this->streaks = new StreakService($db);
        $this->settings = $settings;
        $this->terms = $terms;
        // Ledger created_at is server local time, like every plugin timestamp.
        $this->now = ($now ?? new \DateTimeImmutable('now'))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    /**
     * null = all time, else [from, to) of the current calendar month / ISO
     * week in the LMS time zone (PHP's, DST-aware). The repository converts
     * the boundaries to the database clock the ledger uses.
     */
    public function window(string $period): ?array
    {
        if ($period === 'month') {
            $from = $this->now->modify('first day of this month')->setTime(0, 0);
            return [$from, $from->modify('+1 month')];
        }
        if ($period === 'week') {
            $from = $this->now->modify('-' . ((int)$this->now->format('N') - 1) . ' days')->setTime(0, 0);
            return [$from, $from->modify('+7 days')];
        }
        return null;
    }

    /** What learners may see: 'none', 'own' or 'all'. */
    public function learnerVisibility(): string
    {
        if (!$this->settings->get('module_leaderboards') || $this->settings->get('leaderboard_visibility') === 'admins') {
            return 'none';
        }
        return $this->settings->get('leaderboard_visibility') === 'own_row' ? 'own' : 'all';
    }

    public function defaultPeriod(): string
    {
        foreach (self::PERIODS as $key => [, $setting]) {
            if ($setting === $this->settings->get('leaderboard_default_period')) {
                return $key;
            }
        }
        return 'all';
    }

    /**
     * The learner Leaderboard page: $query period / q / page (invalid values
     * fall back to the defaults). Same shape the view has always rendered.
     */
    public function standings(int $viewerId, array $query): array
    {
        $visibility = $this->learnerVisibility();
        $period = isset(self::PERIODS[$query['period'] ?? '']) ? (string)$query['period'] : $this->defaultPeriod();
        $window = $this->window($period);
        $search = trim(mb_substr((string)($query['q'] ?? ''), 0, 100));
        $anonymize = (bool)$this->settings->get('leaderboard_anonymize');
        $base = [
            'period' => $period, 'defaultPeriod' => $this->defaultPeriod(), 'periods' => array_map(static fn($p) => $p[0], self::PERIODS),
            'scope' => 'global', 'scopes' => ['global' => 'Global'], 'search' => $search,
            'showDepartment' => false, 'departmentName' => null, 'visibility' => $visibility, 'showStreaks' => $this->showStreaks(),
        ];
        if ($visibility === 'none') {
            return $base + ['rows' => [], 'pinned' => null, 'total' => 0, 'page' => 1, 'pages' => 1, 'from' => 0, 'to' => 0];
        }
        // Only the viewer's own row: "own row" visibility, or a name search on an anonymized board.
        $only = $visibility === 'own' || ($anonymize && $search !== '') ? $viewerId : null;
        $total = $only !== null ? count($this->board->page($window, $search, 1, 0, $only)) : $this->board->count($window, $search);
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int)($query['page'] ?? 1)));
        $offset = ($page - 1) * self::PER_PAGE;
        $raw = $this->board->page($window, $search, self::PER_PAGE, $offset, $only);
        $mine = [];
        if ($search === '' && $only === null && !in_array($viewerId, array_column($raw, 'user_id'), true)) {
            $mine = $this->board->page($window, null, 1, 0, $viewerId);
        }
        [$raw, $mine] = $this->withStreaks($this->showStreaks(), $raw, $mine);
        $rows = $this->rank($window, $raw, $offset, $search === '' && $only === null);
        $rows = array_map(fn(array $r): array => $this->row($r, $viewerId, $anonymize), $rows);

        $pinned = null;
        if ($mine !== []) {
            $pinned = $this->row($this->rank($window, $mine, 0, false)[0], $viewerId, $anonymize);
        }
        return $base + [
            'rows' => $rows, 'pinned' => $pinned, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'from' => $total ? $offset + 1 : 0, 'to' => $offset + count($rows),
        ];
    }

    /**
     * The Hub: the learner's all-time rank (the balance the Hub shows), the
     * board size and the mini leaderboard - exactly MINI rows including the
     * learner when they are ranked: the top MINI, or the top MINI - 1 plus the
     * learner's own row (pinned) when they are not among them. rank is false
     * when learners may not see standings, null when the learner is not ranked.
     *
     * @return array{rank: int|false|null, rankedTotal: int, leaders: list<array>, you: ?array}
     */
    public function hub(int $viewerId): array
    {
        $visibility = $this->learnerVisibility();
        if ($visibility === 'none') {
            return ['rank' => false, 'rankedTotal' => 0, 'leaders' => [], 'you' => null];
        }
        $anonymize = (bool)$this->settings->get('leaderboard_anonymize');
        $mine = $this->board->page(null, null, 1, 0, $viewerId);
        $topRaw = $visibility === 'own' ? [] : $this->board->page(null, null, self::MINI, 0);
        [$mine, $topRaw] = $this->withStreaks($this->showStreaks(), $mine, $topRaw);
        $you = $mine === [] ? null : $this->row($this->rank(null, $mine, 0, false)[0], $viewerId, $anonymize);
        if ($visibility === 'own') {
            return ['rank' => $you['rank'] ?? null, 'rankedTotal' => $this->board->count(null), 'leaders' => $you ? [$you] : [], 'you' => $you];
        }
        $top = array_map(fn(array $r): array => $this->row($r, $viewerId, $anonymize), $this->rank(null, $topRaw, 0, true));
        if ($you !== null && !in_array(true, array_column($top, 'is_you'), true)) {
            $top = array_slice($top, 0, self::MINI - 1);
            $you['pinned'] = true;
        }
        return ['rank' => $you['rank'] ?? null, 'rankedTotal' => $this->board->count(null), 'leaders' => $top, 'you' => $you];
    }

    /**
     * Admin standings (real names: the page is admin-only), for the tenant's
     * default period, searched and paged in the database.
     */
    public function adminStandings(array $query, int $perPage): array
    {
        $period = $this->defaultPeriod();
        $window = $this->window($period);
        $search = trim(mb_substr((string)($query['q'] ?? ''), 0, 100));
        $total = $this->board->count($window, $search);
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min($pages, max(1, (int)($query['page'] ?? 1)));
        $offset = ($page - 1) * $perPage;
        // The effective streak; none while the Streaks module is off (the admin view hides the column, S5).
        [$paged] = $this->withStreaks($this->showStreaks(), $this->board->page($window, $search, $perPage, $offset));
        $rows = $this->rank($window, $paged, $offset, $search === '');
        return [
            'standings' => array_map(function (array $r): array {
                [$name, $initials, $anonymous] = self::names($r['firstname'], $r['lastname']);
                return ['rank' => $r['rank'], 'name' => $name, 'initials' => $initials, 'anonymous' => $anonymous, 'department' => '', 'level' => $r['level_number'] ?? 0, 'xp' => $r['xp'], 'badges' => $r['badges'], 'streak' => $r['streak']];
            }, $rows),
            'total' => $total, 'page' => $page, 'pages' => $pages, 'search' => $search, 'period' => $period,
            'from' => $total ? $offset + 1 : 0, 'to' => $offset + count($rows),
        ];
    }

    /** Admin Overview "Top learners": the all-time top $n (real names, admin-only page). */
    public function topLearners(int $n): array
    {
        return array_map(static function (array $r): array {
            [$name, $initials] = self::names($r['firstname'], $r['lastname']);
            return ['rank' => $r['rank'], 'name' => $name, 'initials' => $initials, 'level' => ['number' => $r['level_number'] ?? 0, 'name' => $r['level_name']], 'xp' => $r['xp']];
        }, $this->rank(null, $this->board->page(null, null, $n, 0), 0, true));
    }

    /** Streaks are shown to learners only while the Streaks module is on. */
    public function showStreaks(): bool
    {
        return (bool)$this->settings->get('module_streaks');
    }

    /**
     * Replaces the cached streak of every row of the given lists with the
     * learner's effective current streak today (one query for all of them),
     * or null when $show is false (learners, Streaks module off). Order and every other field,
     * the XP and therefore the ranking, are untouched.
     *
     * @param list<array> ...$lists
     * @return list<list<array>>
     */
    private function withStreaks(bool $show, array ...$lists): array
    {
        $current = [];
        if ($show) {
            $ids = [];
            foreach ($lists as $list) {
                $ids = array_merge($ids, array_column($list, 'user_id'));
            }
            $current = $ids === [] ? [] : $this->streaks->currentStreaks($ids, StreakCalculator::dayOf($this->now, $this->now->getTimezone()), $this->streaks->mask($this->settings));
        }
        foreach ($lists as &$list) {
            foreach ($list as &$r) {
                $r['streak'] = $show ? ($current[$r['user_id']] ?? 0) : null;
            }
            unset($r);
        }
        unset($list);
        return $lists;
    }

    /**
     * Adds the competition rank to rows of one page (ordered by metric desc).
     * The first row's rank - and, on a filtered page ($positional false),
     * every new metric value's rank - is counted on the whole board; on an
     * unfiltered page a new value's rank is its position (offset + index + 1),
     * since exactly the rows before it have a higher metric.
     */
    private function rank(?array $window, array $rows, int $offset, bool $positional): array
    {
        $known = [];
        foreach ($rows as $i => &$r) {
            if ($i > 0 && $r['xp'] === $rows[$i - 1]['xp']) {
                $r['rank'] = $rows[$i - 1]['rank'];
            } elseif ($i > 0 && $positional) {
                $r['rank'] = $offset + $i + 1;
            } else {
                $r['rank'] = $known[$r['xp']] ??= $this->board->rankOf($window, $r['xp']);
            }
        }
        unset($r);
        return $rows;
    }

    private function row(array $r, int $viewerId, bool $anonymize): array
    {
        $isYou = $r['user_id'] === $viewerId;
        [$name, $initials, $anonymous] = self::names($r['firstname'], $r['lastname']);
        return [
            'rank' => $r['rank'], 'name' => $anonymize && !$isYou ? $anonymous : $name, 'initials' => $initials, 'avatar' => null,
            'department' => '', 'level' => $r['level_number'] ?? 0, 'xp' => $r['xp'], 'xp_label' => $this->terms->formatXp($r['xp']),
            'badges' => $r['badges'], 'streak' => $r['streak'],
            'streak_label' => $r['streak'] === null ? null : $r['streak'] . ($r['streak'] === 1 ? ' day' : ' days'),
            'is_you' => $isYou, 'pinned' => false,
        ];
    }

    /** @return array{0: string, 1: string, 2: string} display name, avatar initials, anonymized label */
    public static function names(string $first, string $last): array
    {
        $first = trim($first);
        $last = trim($last);
        if ($first === '' && $last === '') {
            return ['Learner', 'L', 'Learner'];
        }
        $a = $first !== '' ? mb_substr($first, 0, 1) : '';
        $b = $last !== '' ? mb_substr($last, 0, 1) : '';
        return [trim($first . ' ' . $last), mb_strtoupper($a . $b), trim(($a !== '' ? $a . '.' : '') . ' ' . ($b !== '' ? $b . '.' : ''))];
    }
}
