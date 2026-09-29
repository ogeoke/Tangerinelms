<?php

namespace Plugin\Gamification\Support;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Admin Reports: the report definitions and the one query path that both
 * the on-screen preview and every export (CSV / Excel / PDF) run through,
 * so an export always contains exactly the rows the preview matched
 * (same report, filters, search and sort - just every page).
 *
 * Each report is a definition (columns, the filters it accepts, default
 * sort, search placeholder and the fields search looks at) plus a dataset
 * builder. The builders read the same sources the individual admin pages
 * use, so a metric is never calculated two ways:
 *   - Learner Summary / Engagement: learners() (Learners page) + learner
 *     profiles + the XP ledger + reportParticipation();
 *   - XP / Transactions: transactionLedger() (Activity / Transactions page);
 *   - Leaderboard: leaderboardStandings() + leaderboardConfig()
 *     (Leaderboards page ranking, department visibility, anonymisation);
 *   - Challenges / Quizzes / Polls: the admin catalogs +
 *     reportParticipation().
 *
 * Phase 2: the sources are GamificationMockData (no database, no tenant
 * column yet). In Phase 3 the builders swap to tenant-scoped repositories
 * (tenant_id, or NULL on Enterprise) with SQL filtering / GROUP BY / paging;
 * the definitions, the parameter handling, the preview and the exporters
 * stay as they are.
 */
final class GamificationReports
{
    const PAGE_SIZE = 10;
    /** PDF is for management-friendly reading, not bulk data. */
    const PDF_ROW_LIMIT = 1000;

    const DATE_PRESETS = [
        'today' => 'Today', 'last_7' => 'Last 7 days', 'last_30' => 'Last 30 days', 'this_month' => 'This month',
        'last_month' => 'Last month', 'this_quarter' => 'This quarter', 'custom' => 'Custom range',
    ];

    /**
     * Report definitions. Column keys are row keys; `type` drives display
     * and export formatting (text, number, xp, date, datetime, learner,
     * rank, percent, status). `sort` marks the sortable columns.
     */
    public static function definitions(): array
    {
        $definitions = self::baseDefinitions();
        foreach ($definitions as &$definition) {
            foreach (['label', 'help', 'description'] as $field) {
                if (isset($definition[$field])) {
                    $definition[$field] = self::points($definition[$field]);
                }
            }
            foreach ($definition['columns'] as &$column) {
                $column[1] = self::points($column[1]);
            }
            unset($column);
            if (isset($definition['notes'])) {
                $notes = [];
                foreach ($definition['notes'] as $term => $note) {
                    $notes[self::points($term)] = self::points($note);
                }
                $definition['notes'] = $notes;
            }
        }
        return $definitions;
    }

    /**
     * Display text with "XP" replaced by the tenant's point terminology
     * (TerminologyService). Only labels and help text go through here -
     * column keys, types and filter values keep their internal names.
     */
    private static function points(string $text): string
    {
        return preg_replace('/\bXP\b/', \Plugin\Gamification\Services\TerminologyService::current()->xpPlural(), $text);
    }

    private static function baseDefinitions(): array
    {
        return [
            'learner_summary' => [
                'label' => 'Learner Summary', 'icon' => 'users',
                'help' => 'Overall learner rankings and gamification activity.',
                'description' => 'Overview of learner rankings and gamification activity for the selected period.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…', 'search_fields' => ['learner', 'department'],
                'filters' => ['date', 'department', 'learner', 'level', 'status'],
                'sort' => ['rank', 'asc'],
                'columns' => [
                    ['rank', 'Rank', 'rank', true], ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true],
                    ['level', 'Level', 'number', true], ['xp', 'XP', 'xp', true], ['badges', 'Badges', 'number', true],
                    ['achievements', 'Achievements', 'number', true], ['challenges', 'Challenges', 'number', true],
                    ['quizzes', 'Quizzes', 'number', true], ['polls', 'Polls', 'number', true], ['streak', 'Streak', 'days', true],
                ],
                'notes' => [
                    'XP' => 'XP balance (all time) - the value learners are ranked by.',
                    'Badges / Achievements' => 'Earned in total.',
                    'Challenges / Quizzes / Polls' => 'Challenges completed, gamification quizzes passed and polls answered in the date range.',
                    'Streak' => 'Current streak (the history of streaks is not stored).',
                ],
            ],
            'xp_transactions' => [
                'label' => 'XP / Transactions', 'icon' => 'arrow-left-right',
                'help' => 'Every XP and reward transaction in the ledger.',
                'description' => 'XP and reward transactions from the gamification ledger for the selected period.',
                'noun' => ['transaction', 'transactions'], 'search' => 'Search transactions…', 'search_fields' => ['learner', 'department', 'source', 'rule', 'reward', 'reference'],
                'filters' => ['date', 'department', 'learner', 'event_type', 'transaction_type', 'tx_status'],
                'sort' => ['at', 'desc'],
                'columns' => [
                    ['at', 'Date / time', 'datetime', true], ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true],
                    ['source', 'Event', 'text', true], ['rule', 'Source rule', 'text', false], ['reward', 'Reward', 'text', false],
                    ['amount', 'XP', 'xp', true], ['reward_type', 'Type', 'text', true], ['tx_status', 'Status', 'status', true], ['reference', 'Reference', 'text', false],
                ],
                'notes' => ['XP' => 'Signed XP of the transaction (reversals are negative); badge and achievement rewards have none.'],
            ],
            'badges_achievements' => [
                'label' => 'Badges & Achievements', 'icon' => 'award',
                'help' => 'Badges and achievements learners have earned.',
                'description' => 'Badges and achievements earned by learners.',
                'noun' => ['award', 'awards'], 'search' => 'Search badges and achievements…', 'search_fields' => ['learner', 'department', 'item'],
                'filters' => ['date', 'department', 'learner', 'item_type', 'item'],
                'sort' => ['earned_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true], ['item_type', 'Type', 'text', true],
                    ['item', 'Badge / achievement', 'text', true], ['rarity', 'Rarity', 'text', true], ['xp', 'XP reward', 'xp', true], ['earned_at', 'Earned', 'date', true],
                ],
                'notes' => ['Earned' => 'Badge earned dates are recorded; achievement completion dates are not stored yet, so achievements are not limited by the date range.'],
            ],
            'challenge_participation' => [
                'label' => 'Challenge Participation', 'icon' => 'flag',
                'help' => 'Who joined each challenge and how far they got.',
                'description' => 'Learner participation and progress in gamification challenges.',
                'noun' => ['participation', 'participations'], 'search' => 'Search challenges or learners…', 'search_fields' => ['learner', 'department', 'challenge'],
                'filters' => ['date', 'challenge', 'department', 'learner', 'participation_status'],
                'sort' => ['joined_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true], ['challenge', 'Challenge', 'text', true],
                    ['challenge_type', 'Type', 'text', true], ['joined_at', 'Joined', 'date', true], ['progress', 'Progress', 'text', false],
                    ['status', 'Status', 'status', true], ['completed_at', 'Completed', 'date', true], ['xp', 'XP reward', 'xp', true],
                ],
                'notes' => ['Date range' => 'Matches the date the learner joined.'],
            ],
            'leaderboard' => [
                'label' => 'Leaderboard', 'icon' => 'trophy',
                'help' => 'The leaderboard standings, as ranked on the Leaderboards page.',
                'description' => 'Leaderboard standings using the leaderboard configuration.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…', 'search_fields' => ['learner', 'department'],
                'filters' => ['period', 'scope', 'department'],
                'sort' => ['rank', 'asc'],
                'columns' => [
                    ['rank', 'Rank', 'rank', true], ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true],
                    ['level', 'Level', 'number', true], ['xp', 'XP', 'xp', true], ['badges', 'Badges', 'number', true], ['streak', 'Streak', 'days', true],
                ],
                'notes' => ['Ranking' => 'Same standings and ranks as the Leaderboards page (all-time XP). Anonymised names and a hidden department follow the leaderboard settings.'],
            ],
            'quiz_performance' => [
                'label' => 'Quiz Performance', 'icon' => 'circle-help',
                'help' => 'Gamification quiz results per learner.',
                'description' => 'Gamification quiz attempts, scores and XP per learner (not LMS course tests).',
                'noun' => ['result', 'results'], 'search' => 'Search quizzes or learners…', 'search_fields' => ['learner', 'department', 'quiz'],
                'filters' => ['date', 'quiz', 'department', 'learner', 'result'],
                'sort' => ['last_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true], ['quiz', 'Quiz', 'text', true],
                    ['attempts', 'Attempts', 'number', true], ['best', 'Best score', 'percent', true], ['pass_score', 'Pass score', 'percent', false],
                    ['result', 'Status', 'status', true], ['xp', 'XP earned', 'xp', true], ['last_at', 'Last attempt', 'date', true],
                ],
                'notes' => ['Date range' => 'Matches the date of the last attempt.'],
            ],
            'poll_participation' => [
                'label' => 'Poll Participation', 'icon' => 'vote',
                'help' => 'Who took part in each poll (anonymous polls as totals only).',
                'description' => 'Poll participation. Anonymous polls are shown as totals only - respondents are never listed.',
                'noun' => ['record', 'records'], 'search' => 'Search polls or learners…', 'search_fields' => ['learner', 'department', 'poll'],
                'filters' => ['date', 'poll', 'department', 'learner'],
                'sort' => ['submitted_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true], ['poll', 'Poll', 'text', true],
                    ['participation', 'Participation', 'text', false], ['submitted_at', 'Submitted', 'date', true], ['xp', 'XP earned', 'xp', true],
                ],
                'notes' => ['Anonymous polls' => 'One total row per anonymous poll (respondent count and XP awarded); it has no learner or department, so it is left out when a learner or department filter is set.'],
            ],
            'engagement' => [
                'label' => 'Gamification Engagement', 'icon' => 'activity',
                'help' => 'Cross-feature engagement per learner.',
                'description' => 'Cross-feature gamification engagement per learner for the selected period.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…', 'search_fields' => ['learner', 'department'],
                'filters' => ['date', 'department', 'learner', 'activity_type'],
                'sort' => ['xp', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true], ['xp', 'XP earned', 'xp', true],
                    ['courses', 'Courses', 'number', true], ['badges', 'Badges', 'number', true], ['achievements', 'Achievements', 'number', true],
                    ['challenges', 'Challenges', 'number', true], ['quizzes', 'Quizzes', 'number', true], ['polls', 'Polls', 'number', true],
                    ['streak', 'Streak', 'days', true], ['last_activity', 'Last activity', 'date', true],
                ],
                'notes' => [
                    'XP earned / Courses' => 'Net XP and course completions recorded in the ledger in the date range.',
                    'Badges' => 'Badges earned in the date range.',
                    'Achievements' => 'Achievements completed in total (completion dates are not stored yet).',
                    'Challenges / Quizzes / Polls' => 'Completed, passed and answered in the date range.',
                ],
            ],
        ];
    }

    /** Filter fields: key => [label, icon, help]. */
    public static function filterFields(): array
    {
        return array_map(static fn(array $f) => [self::points($f[0]), $f[1], self::points($f[2])], [
            'department' => ['Department', 'building-2', 'Filter by department.'],
            'learner' => ['Learner', 'user', 'Filter by specific learner.'],
            'level' => ['Level', 'crown', 'Filter by learner level.'],
            'status' => ['Status', 'circle-check', 'Active, inactive or all learners.'],
            'event_type' => ['Event type', 'zap', 'The event that produced the transaction.'],
            'transaction_type' => ['Transaction type', 'arrow-left-right', 'XP, badge or achievement reward.'],
            'tx_status' => ['Status', 'circle-check', 'Granted, skipped or reversed.'],
            'item_type' => ['Type', 'shapes', 'Badges, achievements or both.'],
            'item' => ['Badge / achievement', 'award', 'A specific badge or achievement.'],
            'challenge' => ['Challenge', 'flag', 'A specific challenge.'],
            'participation_status' => ['Participation status', 'list-checks', 'Where learners are in the challenge.'],
            'period' => ['Period', 'calendar', 'Leaderboard period.'],
            'scope' => ['Scope', 'globe', 'Whole organisation or one department.'],
            'quiz' => ['Quiz', 'circle-help', 'A specific gamification quiz.'],
            'result' => ['Pass / fail', 'circle-check', 'Best result so far.'],
            'poll' => ['Poll', 'vote', 'A specific poll.'],
            'activity_type' => ['Activity type', 'activity', 'Only learners with this kind of activity.'],
        ]);
    }

    /** Select options for every filter (value => label; '' = all). */
    public static function filterOptions(): array
    {
        $learners = GamificationMockData::learners();
        usort($learners, static fn($a, $b) => strcmp($a['name'], $b['name']));
        $departments = array_values(array_unique(array_merge(array_column($learners, 'department'), GamificationMockData::leaderboardDepartments())));
        sort($departments);
        $ledger = GamificationMockData::transactionLedger();
        $sources = array_values(array_unique(array_column($ledger, 'source')));
        sort($sources);
        $items = array_merge(array_column(GamificationMockData::badgeCatalog(), 'name'), array_column(GamificationMockData::achievements(), 'name'));
        sort($items);
        $pair = static fn(array $values): array => array_combine($values, $values);
        return [
            'department' => ['' => 'All departments'] + $pair($departments),
            'learner' => ['' => 'All learners'] + array_combine(array_column($learners, 'id'), array_column($learners, 'name')),
            'level' => ['' => 'All levels'] + array_combine(array_column(GamificationMockData::levels(), 'number'), array_map(static fn($l) => $l['number'] . ' · ' . $l['name'], GamificationMockData::levels())),
            'status' => ['' => 'All learners', 'Active' => 'Active', 'Inactive' => 'Inactive'],
            'event_type' => ['' => 'All events'] + $pair($sources),
            'transaction_type' => ['' => 'All types', 'XP' => self::points('XP'), 'Badge' => 'Badge', 'Achievement' => 'Achievement'],
            'tx_status' => ['' => 'All statuses', 'Granted' => 'Granted', 'Skipped' => 'Skipped', 'Reversed' => 'Reversed'],
            'item_type' => ['' => 'Badges and achievements', 'Badge' => 'Badges', 'Achievement' => 'Achievements'],
            'item' => ['' => 'All badges and achievements'] + $pair($items),
            'challenge' => ['' => 'All challenges'] + array_column(GamificationMockData::challengeCatalog(), 'title', 'id'),
            'participation_status' => ['' => 'All statuses', 'Joined' => 'Joined', 'In progress' => 'In progress', 'Completed' => 'Completed', 'Expired' => 'Expired'],
            'period' => ['all_time' => 'All time'],
            'scope' => ['global' => 'Global', 'department' => 'Department'],
            'quiz' => ['' => 'All quizzes'] + array_column(array_filter(GamificationMockData::quizCatalog(), static fn($q) => $q['status'] !== 'Draft'), 'title', 'id'),
            'result' => ['' => 'Passed and failed', 'Passed' => 'Passed', 'Failed' => 'Failed'],
            'poll' => ['' => 'All polls'] + array_column(GamificationMockData::pollCatalog(), 'question', 'id'),
            'activity_type' => ['' => 'Any activity', 'xp' => self::points('Earned XP'), 'badges' => 'Earned a badge', 'challenges' => 'Completed a challenge', 'quizzes' => 'Passed a quiz', 'polls' => 'Answered a poll'],
        ];
    }

    /** [from, to] (inclusive Y-m-d) for a preset, relative to $today. */
    public static function presetRange(string $preset, string $today): array
    {
        $t = strtotime($today);
        switch ($preset) {
            case 'today':
                return [$today, $today];
            case 'last_7':
                return [date('Y-m-d', strtotime('-6 days', $t)), $today];
            case 'last_30':
                return [date('Y-m-d', strtotime('-29 days', $t)), $today];
            case 'last_month':
                return [date('Y-m-01', strtotime('first day of last month', $t)), date('Y-m-t', strtotime('last day of last month', $t))];
            case 'this_quarter':
                $q = intdiv((int)date('n', $t) - 1, 3) * 3 + 1;
                $start = date('Y', $t) . '-' . str_pad((string)$q, 2, '0', STR_PAD_LEFT) . '-01';
                return [$start, date('Y-m-t', strtotime($start . ' +2 months'))];
            default: // this_month
                return [date('Y-m-01', $t), date('Y-m-t', $t)];
        }
    }

    /**
     * Validated parameters from request input: the report, the date range
     * (a preset or a custom from / to - swapped when reversed), the filters
     * the report accepts (values checked against the options), search,
     * sort (a sortable column + asc / desc) and page.
     */
    public static function normalize(array $in, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $defs = self::definitions();
        $report = isset($defs[$in['report'] ?? '']) ? $in['report'] : 'learner_summary';
        $def = $defs[$report];
        $preset = isset(self::DATE_PRESETS[$in['range'] ?? '']) ? $in['range'] : 'this_month';
        $valid = static fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        if ($preset === 'custom' && $valid($in['from'] ?? null) && $valid($in['to'] ?? null)) {
            [$from, $to] = [$in['from'], $in['to']];
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
        } else {
            $preset = $preset === 'custom' ? 'this_month' : $preset;
            [$from, $to] = self::presetRange($preset, $today);
        }
        $options = self::filterOptions();
        $filters = [];
        foreach ($def['filters'] as $key) {
            if ($key === 'date') {
                continue;
            }
            $value = (string)($in[$key] ?? '');
            $filters[$key] = array_key_exists($value, $options[$key]) ? $value : (string)array_key_first($options[$key]);
        }
        $sortable = array_column(array_filter($def['columns'], static fn($c) => $c[3]), 0);
        $sort = in_array($in['sort'] ?? '', $sortable, true) ? $in['sort'] : $def['sort'][0];
        $dir = in_array($in['dir'] ?? '', ['asc', 'desc'], true) ? $in['dir'] : ($sort === $def['sort'][0] ? $def['sort'][1] : 'asc');
        return [
            'report' => $report, 'range' => $preset, 'from' => $from, 'to' => $to, 'filters' => $filters,
            'q' => trim(mb_substr((string)($in['q'] ?? ''), 0, 100)), 'sort' => $sort, 'dir' => $dir,
            'page' => max(1, (int)($in['page'] ?? 1)),
        ];
    }

    /** The parameters as a query string array (for links and export URLs). */
    public static function query(array $p, array $change = []): array
    {
        $q = ['report' => $p['report'], 'range' => $p['range']];
        if ($p['range'] === 'custom') {
            $q += ['from' => $p['from'], 'to' => $p['to']];
        }
        $q += array_filter($p['filters'], static fn($v) => $v !== '');
        $q += array_filter(['q' => $p['q'], 'sort' => $p['sort'], 'dir' => $p['dir'], 'page' => $p['page'] > 1 ? $p['page'] : null], static fn($v) => $v !== '' && $v !== null);
        $q['generate'] = 1;
        return array_filter(array_merge($q, $change), static fn($v) => $v !== null && $v !== '');
    }

    /**
     * Runs a report: dataset -> filters -> search -> sort, then either one
     * page (preview) or every row ($allRows, for exports).
     */
    public static function run(array $p, bool $allRows = false): array
    {
        $def = self::definitions()[$p['report']];
        $rows = self::dataset($p);

        if ($p['q'] !== '') {
            $needle = mb_strtolower($p['q']);
            $rows = array_values(array_filter($rows, static function ($r) use ($def, $needle) {
                foreach ($def['search_fields'] as $field) {
                    if (isset($r[$field]) && mb_stripos((string)$r[$field], $needle) !== false) {
                        return true;
                    }
                }
                return false;
            }));
        }

        $key = $p['sort'];
        $dir = $p['dir'] === 'desc' ? -1 : 1;
        usort($rows, static function ($a, $b) use ($key, $dir) {
            $x = $a[$key] ?? null;
            $y = $b[$key] ?? null;
            if ($x === null || $y === null) { // blanks always last
                return ($x === null) <=> ($y === null) ?: ($a['_order'] <=> $b['_order']);
            }
            $c = is_string($x) && is_string($y) ? strcasecmp($x, $y) : $x <=> $y;
            return ($c * $dir) ?: ($a['_order'] <=> $b['_order']);
        });

        $total = count($rows);
        $pages = max(1, (int)ceil($total / self::PAGE_SIZE));
        $page = min($p['page'], $pages);
        $slice = $allRows ? $rows : array_slice($rows, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
        return [
            'definition' => $def, 'params' => array_merge($p, ['page' => $page]), 'rows' => $slice, 'total' => $total,
            'page' => $page, 'pages' => $pages,
            'from' => $total ? ($page - 1) * self::PAGE_SIZE + 1 : 0, 'to' => ($page - 1) * self::PAGE_SIZE + ($allRows ? 0 : count($slice)),
            'filters_applied' => self::describe($p),
        ];
    }

    /** Human-readable applied filters (report headers, export metadata). */
    public static function describe(array $p): array
    {
        $def = self::definitions()[$p['report']];
        $fields = self::filterFields();
        $options = self::filterOptions();
        $out = [];
        if (in_array('date', $def['filters'], true)) {
            $out['Date range'] = self::rangeLabel($p);
        }
        foreach ($p['filters'] as $key => $value) {
            $out[$fields[$key][0]] = $options[$key][$value] ?? $value;
        }
        if ($p['q'] !== '') {
            $out['Search'] = '"' . $p['q'] . '"';
        }
        return $out;
    }

    public static function rangeLabel(array $p): string
    {
        return date('M j, Y', strtotime($p['from'])) . ' – ' . date('M j, Y', strtotime($p['to']));
    }

    /** One cell as plain text (preview fallbacks and every export). */
    public static function cellText(array $column, array $row): string
    {
        [$key, , $type] = $column;
        $v = $row[$key] ?? null;
        if ($v === null || $v === '') {
            return '—';
        }
        switch ($type) {
            case 'xp':
                return ($v < 0 ? '−' : '') . GamificationMockData::formatXp((int)abs($v));
            case 'number':
            case 'rank':
                return number_format((int)$v);
            case 'percent':
                return (int)$v . '%';
            case 'days':
                return (int)$v . ((int)$v === 1 ? ' day' : ' days');
            case 'date':
                return date('M j, Y', strtotime($v));
            case 'datetime':
                return date('M j, Y g:i A', strtotime($v));
            default:
                return (string)$v;
        }
    }

    // ------------------------------------------------------------ Datasets

    private static function inRange(?string $date, array $p): bool
    {
        if ($date === null) {
            return false;
        }
        $day = substr($date, 0, 10);
        return $day >= $p['from'] && $day <= $p['to'];
    }

    /** Common learner filters (department / learner) on a row. */
    private static function learnerMatch(array $row, array $f): bool
    {
        if (($f['department'] ?? '') !== '' && $row['department'] !== $f['department']) {
            return false;
        }
        if (($f['learner'] ?? '') !== '' && (string)($row['learner_id'] ?? '') !== $f['learner']) {
            return false;
        }
        return true;
    }

    private static function dataset(array $p): array
    {
        $f = $p['filters'];
        $learners = array_column(GamificationMockData::learners(), null, 'id');
        $rows = match ($p['report']) {
            'learner_summary' => self::learnerSummary($p, $learners),
            'xp_transactions' => self::transactions($p),
            'badges_achievements' => self::awards($p, $learners),
            'challenge_participation' => self::challengeRows($p, $learners),
            'leaderboard' => self::leaderboardRows($p),
            'quiz_performance' => self::quizRows($p, $learners),
            'poll_participation' => self::pollRows($p, $learners),
            'engagement' => self::engagementRows($p, $learners),
        };
        $rows = array_values(array_filter($rows, static fn($r) => !empty($r['_aggregate']) || self::learnerMatch($r, $f)));
        foreach ($rows as $i => &$r) {
            $r['_order'] = $i;
        }
        return $rows;
    }

    private static function learnerRow(array $l): array
    {
        return ['learner_id' => $l['id'], 'learner' => $l['name'], 'initials' => $l['initials'], 'department' => $l['department']];
    }

    /** Per-learner counts in the date range from reportParticipation(). */
    private static function participationCounts(array $p): array
    {
        $part = GamificationMockData::reportParticipation();
        $count = [];
        foreach ($part['challenges'] as $c) {
            if ($c['status'] === 'Completed' && self::inRange($c['completed_at'], $p)) {
                $count[$c['learner_id']]['challenges'] = ($count[$c['learner_id']]['challenges'] ?? 0) + 1;
            }
        }
        foreach ($part['quizzes'] as $q) {
            if ($q['passed'] && self::inRange($q['last_at'], $p)) {
                $count[$q['learner_id']]['quizzes'] = ($count[$q['learner_id']]['quizzes'] ?? 0) + 1;
            }
        }
        foreach ($part['polls'] as $v) {
            if (self::inRange($v['submitted_at'], $p)) {
                $count[$v['learner_id']]['polls'] = ($count[$v['learner_id']]['polls'] ?? 0) + 1;
            }
        }
        return $count;
    }

    private static function learnerSummary(array $p, array $learners): array
    {
        $f = $p['filters'];
        $directory = array_column(GamificationMockData::learnerDirectory(), null, 'id');
        $profiles = GamificationMockData::learnerProfiles();
        $counts = self::participationCounts($p);
        $rows = [];
        foreach ($learners as $id => $l) {
            $status = $directory[$id]['status'] ?? 'Active';
            if (($f['level'] ?? '') !== '' && (string)$l['level']['number'] !== $f['level']) {
                continue;
            }
            if (($f['status'] ?? '') !== '' && $status !== $f['status']) {
                continue;
            }
            $rows[] = self::learnerRow($l) + [
                'rank' => $l['rank'], 'level' => $l['level']['number'], 'xp' => $l['xp'],
                'badges' => $profiles[$id]['badges_earned'] ?? $l['badges'],
                'achievements' => $profiles[$id]['achievements_earned'] ?? $l['achievements'],
                'challenges' => $counts[$id]['challenges'] ?? 0, 'quizzes' => $counts[$id]['quizzes'] ?? 0, 'polls' => $counts[$id]['polls'] ?? 0,
                'streak' => $l['streak'],
            ];
        }
        return $rows;
    }

    private static function transactions(array $p): array
    {
        $f = $p['filters'];
        $rows = [];
        foreach (GamificationMockData::transactionLedger() as $t) {
            if (!self::inRange($t['at'], $p)
                || (($f['event_type'] ?? '') !== '' && $t['source'] !== $f['event_type'])
                || (($f['transaction_type'] ?? '') !== '' && $t['reward_type'] !== $f['transaction_type'])
                || (($f['tx_status'] ?? '') !== '' && $t['status'] !== $f['tx_status'])) {
                continue;
            }
            $rows[] = [
                'learner_id' => $t['learner_id'], 'learner' => $t['learner'], 'initials' => $t['initials'], 'department' => $t['department'],
                'at' => $t['at'], 'source' => $t['source'], 'rule' => $t['rule'], 'reward' => $t['reward'],
                'amount' => $t['amount'], 'reward_type' => $t['reward_type'], 'tx_status' => $t['status'],
                'reference' => 'TX-' . str_pad((string)$t['id'], 6, '0', STR_PAD_LEFT),
            ];
        }
        return $rows;
    }

    private static function awards(array $p, array $learners): array
    {
        $f = $p['filters'];
        $badges = array_column(GamificationMockData::badgeCatalog(), null, 'name');
        $achievements = array_column(GamificationMockData::achievements(), null, 'name');
        $rows = [];
        foreach (GamificationMockData::learnerProfiles() as $id => $profile) {
            if (!isset($learners[$id])) {
                continue;
            }
            $base = self::learnerRow($learners[$id]);
            if (($f['item_type'] ?? '') !== 'Achievement') {
                foreach ($profile['badges'] as $b) {
                    if (!self::inRange($b['earned_at'], $p) || (($f['item'] ?? '') !== '' && $b['name'] !== $f['item'])) {
                        continue;
                    }
                    $rows[] = $base + ['item_type' => 'Badge', 'item' => $b['name'], 'rarity' => $badges[$b['name']]['rarity'] ?? null,
                        'xp' => $badges[$b['name']]['xp_reward'] ?? null, 'earned_at' => $b['earned_at']];
                }
            }
            if (($f['item_type'] ?? '') !== 'Badge') {
                foreach ($profile['achievement_progress'] as $a) {
                    if ($a['current'] < $a['target'] || (($f['item'] ?? '') !== '' && $a['name'] !== $f['item'])) {
                        continue;
                    }
                    $rows[] = $base + ['item_type' => 'Achievement', 'item' => $a['name'], 'rarity' => null,
                        'xp' => $achievements[$a['name']]['xp_reward'] ?? null, 'earned_at' => null];
                }
            }
        }
        return $rows;
    }

    private static function challengeRows(array $p, array $learners): array
    {
        $f = $p['filters'];
        $catalog = array_column(GamificationMockData::challengeCatalog(), null, 'id');
        $rows = [];
        foreach (GamificationMockData::reportParticipation()['challenges'] as $c) {
            $challenge = $catalog[$c['challenge_id']];
            if (!self::inRange($c['joined_at'], $p)
                || (($f['challenge'] ?? '') !== '' && (string)$c['challenge_id'] !== $f['challenge'])
                || (($f['participation_status'] ?? '') !== '' && $c['status'] !== $f['participation_status'])) {
                continue;
            }
            $rows[] = self::learnerRow($learners[$c['learner_id']]) + [
                'challenge' => $challenge['title'], 'challenge_type' => $challenge['type'], 'joined_at' => $c['joined_at'],
                'progress' => $c['progress'] . ' / ' . $c['target'], 'status' => $c['status'], 'completed_at' => $c['completed_at'],
                'xp' => $c['xp'] ?: null,
            ];
        }
        return $rows;
    }

    private static function leaderboardRows(array $p): array
    {
        $f = $p['filters'];
        $config = GamificationMockData::leaderboardConfig();
        $rows = [];
        foreach (GamificationMockData::leaderboardStandings() as $s) {
            $rows[] = [
                'learner_id' => null, 'learner' => $config['anonymize'] ? $s['anonymous'] : $s['name'], 'initials' => $s['initials'],
                'department' => $config['show_department'] ? $s['department'] : null, '_department' => $s['department'],
                'rank' => $s['rank'], 'level' => $s['level'], 'xp' => $s['xp'], 'badges' => $s['badges'], 'streak' => $s['streak'],
            ];
        }
        // Scope "Department" narrows to the chosen department (the global ranks are kept).
        if (($f['department'] ?? '') !== '' || ($f['scope'] ?? '') === 'department') {
            $rows = array_values(array_filter($rows, static fn($r) => ($f['department'] ?? '') === '' || $r['_department'] === $f['department']));
        }
        foreach ($rows as &$r) {
            $r['_aggregate'] = true; // standings have no learner ids; filtered above
        }
        return $rows;
    }

    private static function quizRows(array $p, array $learners): array
    {
        $f = $p['filters'];
        $catalog = array_column(GamificationMockData::quizCatalog(), null, 'id');
        $rows = [];
        foreach (GamificationMockData::reportParticipation()['quizzes'] as $q) {
            $quiz = $catalog[$q['quiz_id']];
            $result = $q['passed'] ? 'Passed' : 'Failed';
            if (!self::inRange($q['last_at'], $p)
                || (($f['quiz'] ?? '') !== '' && (string)$q['quiz_id'] !== $f['quiz'])
                || (($f['result'] ?? '') !== '' && $result !== $f['result'])) {
                continue;
            }
            $rows[] = self::learnerRow($learners[$q['learner_id']]) + [
                'quiz' => $quiz['title'], 'attempts' => $q['attempts'], 'best' => $q['best'], 'pass_score' => $quiz['pass_score'],
                'result' => $result, 'xp' => $q['xp'] ?: null, 'last_at' => $q['last_at'],
            ];
        }
        return $rows;
    }

    /**
     * Named polls: one row per respondent. Anonymous polls: one total row
     * per poll (count and XP), never who answered.
     */
    private static function pollRows(array $p, array $learners): array
    {
        $f = $p['filters'];
        $catalog = array_column(GamificationMockData::pollCatalog(), null, 'id');
        $rows = [];
        $anonymous = [];
        foreach (GamificationMockData::reportParticipation()['polls'] as $v) {
            if (!self::inRange($v['submitted_at'], $p) || (($f['poll'] ?? '') !== '' && (string)$v['poll_id'] !== $f['poll'])) {
                continue;
            }
            if ($v['anonymous']) {
                $anonymous[$v['poll_id']][] = $v;
                continue;
            }
            $rows[] = self::learnerRow($learners[$v['learner_id']]) + [
                'poll' => $catalog[$v['poll_id']]['question'], 'participation' => 'Answered',
                'submitted_at' => $v['submitted_at'], 'xp' => $v['xp'] ?: null,
            ];
        }
        if (($f['learner'] ?? '') === '' && ($f['department'] ?? '') === '') {
            foreach ($anonymous as $pollId => $votes) {
                $rows[] = [
                    'learner_id' => null, 'learner' => 'Anonymous poll', 'initials' => '', 'department' => null, '_aggregate' => true,
                    'poll' => $catalog[$pollId]['question'], 'participation' => count($votes) . ' ' . (count($votes) === 1 ? 'respondent' : 'respondents'),
                    'submitted_at' => max(array_column($votes, 'submitted_at')), 'xp' => array_sum(array_column($votes, 'xp')) ?: null,
                ];
            }
        }
        return $rows;
    }

    private static function engagementRows(array $p, array $learners): array
    {
        $f = $p['filters'];
        $counts = self::participationCounts($p);
        $profiles = GamificationMockData::learnerProfiles();
        $xp = [];
        $courses = [];
        $last = [];
        foreach (GamificationMockData::transactionLedger() as $t) {
            if (!self::inRange($t['at'], $p) || $t['status'] === 'Skipped') {
                continue;
            }
            $id = $t['learner_id'];
            $xp[$id] = ($xp[$id] ?? 0) + (int)$t['amount'];
            if ($t['source'] === 'Course Completed' && $t['status'] === 'Granted') {
                $courses[$id] = ($courses[$id] ?? 0) + 1;
            }
            $last[$id] = max($last[$id] ?? '', substr($t['at'], 0, 10));
        }
        $part = GamificationMockData::reportParticipation();
        foreach (['challenges' => 'joined_at', 'quizzes' => 'last_at', 'polls' => 'submitted_at'] as $kind => $field) {
            foreach ($part[$kind] as $r) {
                if (self::inRange($r[$field], $p)) {
                    $last[$r['learner_id']] = max($last[$r['learner_id']] ?? '', $r[$field]);
                }
            }
        }
        $rows = [];
        foreach ($learners as $id => $l) {
            $badges = count(array_filter($profiles[$id]['badges'] ?? [], static fn($b) => self::inRange($b['earned_at'], $p)));
            foreach ($profiles[$id]['badges'] ?? [] as $b) {
                if (self::inRange($b['earned_at'], $p)) {
                    $last[$id] = max($last[$id] ?? '', $b['earned_at']);
                }
            }
            $row = self::learnerRow($l) + [
                'xp' => $xp[$id] ?? 0, 'courses' => $courses[$id] ?? 0, 'badges' => $badges,
                'achievements' => $profiles[$id]['achievements_earned'] ?? $l['achievements'],
                'challenges' => $counts[$id]['challenges'] ?? 0, 'quizzes' => $counts[$id]['quizzes'] ?? 0, 'polls' => $counts[$id]['polls'] ?? 0,
                'streak' => $l['streak'], 'last_activity' => $last[$id] ?? null,
            ];
            $type = $f['activity_type'] ?? '';
            if ($type !== '' && !(($type === 'xp' ? $row['xp'] : $row[$type]) > 0)) {
                continue;
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
