<?php

namespace Plugin\Gamification\Support;

use Plugin\Gamification\Reports\ReportCatalog;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Admin Reports: the report definitions and the one query path that both
 * the on-screen results and every export (CSV / Excel / PDF) run through,
 * so an export always contains exactly the rows the screen matched
 * (same report, filters, search and sort - just every page).
 *
 * Each report is a definition (columns, the filters it accepts, default
 * sort, search placeholder) plus a provider: all eight reports read
 * persisted data of the Db's tenant through Plugin\Gamification\Reports
 * providers (M9B1: Learner Summary, XP / Transactions, Badges &
 * Achievements, Leaderboard; M9B2: Challenge Participation, Quiz
 * Performance, Poll Participation, Engagement) - filtering, search, sort
 * and paging in SQL, exports streamed from a key snapshot. Filter values
 * are validated against the tenant (ReportCatalog): an unknown or foreign
 * id is refused with a notice, never widened to all. No report reads
 * sample data.
 *
 * Dates: strict Y-m-d; a custom range needs both days (a reversed range is
 * swapped); the range is [from 00:00, the day after "to" 00:00) in the LMS
 * timezone (ReportRange).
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
    public static function definitions(?array $streaks = null): array
    {
        $definitions = self::streakColumns(self::baseDefinitions(), $streaks);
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

    public const STREAK_NOTES = [
        'Current streak' => 'Consecutive LMS calendar days with qualifying activity (the current Streak qualifying activity setting), as of today - not limited by the date range. A streak not continued today or yesterday counts as 0.',
        'Longest streak' => 'The longest such run the learner ever had (all time, not limited by the date range).',
    ];

    /**
     * Streak Tracking S5: the streak columns for the tenant's state ($streaks
     * from ReportCatalog::streaks(); null = shown and current). Module off:
     * no streak columns. Cached summaries being rebuilt after a
     * qualifying-activity change: the columns show "Updating" and cannot be
     * sorted - a stale value is never shown or used to order.
     */
    private static function streakColumns(array $definitions, ?array $streaks): array
    {
        $shown = $streaks['shown'] ?? true;
        $current = $streaks['current'] ?? true;
        foreach ($definitions as &$definition) {
            $columns = [];
            foreach ($definition['columns'] as $column) {
                if ($column[2] !== 'streak') {
                    $columns[] = $column;
                } elseif ($shown) {
                    $columns[] = $current ? $column : [$column[0], $column[1], 'streak_pending', false];
                }
            }
            $definition['columns'] = $columns;
            foreach (self::STREAK_NOTES as $term => $note) {
                if (!isset($definition['notes'][$term])) {
                    continue;
                }
                if (!$shown) {
                    unset($definition['notes'][$term]);
                } elseif (!$current) {
                    $definition['notes'][$term] = 'Updating: the Streak qualifying activity changed and the streak summaries are being rebuilt'
                        . (($streaks['total'] ?? 0) > 0 ? ' (' . number_format((int)$streaks['done']) . ' of ' . number_format((int)$streaks['total']) . ' learners)' : '')
                        . '. Values and sorting return when the update finishes. ' . $note;
                }
            }
        }
        unset($definition);
        return $definitions;
    }

    private static function baseDefinitions(): array
    {
        return [
            'learner_summary' => [
                'label' => 'Learner Summary', 'icon' => 'users',
                'help' => 'Overall learner rankings and gamification activity.',
                'description' => 'Learner rankings, levels and gamification activity. Challenges, quizzes and polls count the selected period.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…',
                'filters' => ['date', 'learner', 'level', 'status'],
                'sort' => ['rank', 'asc'],
                'columns' => [
                    ['rank', 'Rank', 'rank', true], ['learner', 'Learner', 'learner', true],
                    ['level', 'Level', 'number', true], ['xp', 'Current XP', 'xp', true], ['badges', 'Badges earned', 'number', true],
                    ['achievements', 'Achievements earned', 'number', true], ['challenges', 'Challenges', 'number', true],
                    ['quizzes', 'Quizzes', 'number', true], ['polls', 'Polls', 'number', true],
                    ['streak', 'Current streak (days)', 'streak', true], ['longest_streak', 'Longest streak (days)', 'streak', true],
                ],
                'notes' => [
                    'Rank' => 'Leaderboard rank by current XP (ties share a rank: 1, 2, 2, 4). Learners with no XP or a suspended account are not ranked (—).',
                    'Level / Current XP' => 'The learner\'s current level and current XP balance (awards minus deductions and reversals).',
                    'Badges / Achievements earned' => 'Every badge grant and achievement unlock ever recorded, including ones revoked later. Not limited by the date range.',
                    'Challenges / Quizzes / Polls' => 'Challenges completed, gamification quizzes passed and named polls answered in the date range. Anonymous polls are never attributed to a learner.',
                    'Current streak' => self::STREAK_NOTES['Current streak'],
                    'Longest streak' => self::STREAK_NOTES['Longest streak'],
                ],
            ],
            'xp_transactions' => [
                'label' => 'XP / Transactions', 'icon' => 'arrow-left-right',
                'help' => 'Every XP and reward transaction in the ledger.',
                'description' => 'XP and reward transactions for the selected period - the records of the Activity / Transactions page.',
                'noun' => ['transaction', 'transactions'], 'search' => 'Search transactions…',
                'filters' => ['date', 'learner', 'event_type', 'transaction_type', 'tx_status'],
                'sort' => ['at', 'desc'],
                'columns' => [
                    ['at', 'Date / time', 'datetime', true], ['learner', 'Learner', 'learner', false],
                    ['source', 'Source', 'text', false], ['rule', 'Source rule', 'text', false], ['reward', 'Reward', 'text', false],
                    ['amount', 'XP', 'xp', true], ['reward_type', 'Type', 'text', false], ['tx_status', 'Status', 'status', false], ['reference', 'Reference', 'text', false],
                ],
                'notes' => [
                    'XP' => 'The signed XP applied by that transaction (deductions and reversals are negative). Badge and achievement records carry no XP themselves; their rewards are separate XP transactions.',
                    'Status' => 'Granted, Reversed (another transaction reversed it) or Revoked (a revoked badge or achievement). Rule outcomes that paid nothing are in the Event Log, not here.',
                ],
            ],
            'badges_achievements' => [
                'label' => 'Badges & Achievements', 'icon' => 'award',
                'help' => 'Badges and achievements learners have earned, including revoked ones.',
                'description' => 'The history of badge awards and achievement unlocks, including ones revoked later.',
                'noun' => ['award', 'awards'], 'search' => 'Search badges and achievements…',
                'filters' => ['date', 'learner', 'item_type', 'item'],
                'sort' => ['earned_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['item_type', 'Type', 'text', true],
                    ['item', 'Badge / achievement', 'text', true], ['rarity', 'Rarity', 'text', true], ['xp', 'XP reward', 'xp', true],
                    ['earned_at', 'Earned', 'date', true], ['status', 'Status', 'status', true],
                ],
                'notes' => [
                    'Earned' => 'When the badge was awarded or the achievement unlocked. The date range matches this date.',
                    'XP reward' => 'The XP actually paid for that award or unlock (not the current setting of the badge or achievement).',
                    'Status' => 'Revoked awards stay listed: a revoke ends the holding, it does not erase that the award happened.',
                ],
            ],
            'challenge_participation' => [
                'label' => 'Challenge Participation', 'icon' => 'flag',
                'help' => 'Who joined each challenge and how far they got.',
                'description' => 'Learner participation and progress in gamification challenges.',
                'noun' => ['participation', 'participations'], 'search' => 'Search challenges or learners…',
                'filters' => ['date', 'challenge', 'learner', 'participation_status'],
                'sort' => ['joined_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['challenge', 'Challenge', 'text', true],
                    ['challenge_type', 'Type', 'text', true], ['joined_at', 'Joined', 'date', true], ['progress', 'Progress', 'text', false],
                    ['status', 'Status', 'status', true], ['completed_at', 'Completed', 'date', true], ['xp', 'XP reward', 'xp', true],
                ],
                'notes' => [
                    'Date range' => 'Matches the date the learner joined the challenge.',
                    'Status' => 'As on the Challenges page: Winner #n or Completed, In progress, or Did not finish once the challenge has ended.',
                    'XP reward' => 'The challenge reward actually paid to the learner (after any reversal), not the challenge\'s current setting.',
                ],
            ],
            'leaderboard' => [
                'label' => 'Leaderboard', 'icon' => 'trophy',
                'help' => 'The current leaderboard standings, as ranked on the Leaderboards page.',
                'description' => 'Current leaderboard standings for the selected period.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…',
                'filters' => ['period'],
                'sort' => ['rank', 'asc'],
                'columns' => [
                    ['rank', 'Rank', 'rank', true], ['learner', 'Learner', 'learner', true],
                    ['level', 'Level', 'number', true], ['xp', 'XP', 'xp', true], ['badges', 'Badges held', 'number', true], ['streak', 'Current streak (days)', 'streak', true],
                ],
                'notes' => [
                    'Ranking' => 'Same standings and ranks as the Leaderboards page: all time ranks by current XP; this month / this week by the net XP of that period. Ties share a rank (1, 2, 2, 4). Search narrows the list without renumbering.',
                    'Badges held' => 'Badges the learner currently holds (revoked badges are not counted).',
                    'History' => 'Only the current standings are available: past rankings are not recorded.',
                    'Current streak' => self::STREAK_NOTES['Current streak'] . ' Sorting by it reorders the list; the rank stays the XP rank.',
                ],
            ],
            'quiz_performance' => [
                'label' => 'Quiz Performance', 'icon' => 'circle-help',
                'help' => 'Gamification quiz results per learner.',
                'description' => 'Gamification quiz attempts, scores and XP per learner (not LMS course tests).',
                'noun' => ['result', 'results'], 'search' => 'Search quizzes or learners…',
                'filters' => ['date', 'quiz', 'learner', 'result'],
                'sort' => ['last_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['quiz', 'Quiz', 'text', true],
                    ['attempts', 'Attempts', 'number', true], ['best', 'Best score', 'percent', true], ['pass_score', 'Pass score', 'percent', false],
                    ['result', 'Status', 'status', true], ['xp', 'XP earned', 'xp', true], ['last_at', 'Last attempt', 'date', true],
                ],
                'notes' => [
                    'Date range' => 'Only attempts submitted in the date range are counted: attempts, best score, status and last attempt describe those attempts.',
                    'Status' => 'Passed if any of those attempts passed, otherwise Failed (scores as stored by the server).',
                    'XP earned' => 'The quiz\'s own reward (pass reward and perfect bonus) paid in the date range, after any reversal. A quiz pays a learner once.',
                ],
            ],
            'poll_participation' => [
                'label' => 'Poll Participation', 'icon' => 'vote',
                'help' => 'Who took part in each poll (anonymous polls as totals only).',
                'description' => 'Poll participation. Anonymous polls are shown as totals only - respondents are never listed.',
                'noun' => ['record', 'records'], 'search' => 'Search polls or learners…',
                'filters' => ['date', 'poll', 'learner'],
                'sort' => ['submitted_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['poll', 'Poll', 'text', true],
                    ['participation', 'Participation', 'text', false], ['submitted_at', 'Submitted', 'date', true], ['xp', 'XP earned', 'xp', true],
                ],
                'notes' => [
                    'Anonymous polls' => 'One total row per anonymous poll - respondents are never listed. Totals of fewer than 5 respondents show "Suppressed for privacy". Filtering by learner shows named polls only.',
                    'XP earned' => 'The poll reward actually paid (after any reversal). Rewards stay auditable on the Transactions report.',
                ],
            ],
            'engagement' => [
                'label' => 'Gamification Engagement', 'icon' => 'activity',
                'help' => 'Cross-feature engagement per learner.',
                'description' => 'Cross-feature gamification engagement per learner for the selected period.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…',
                'filters' => ['date', 'learner', 'activity_type'],
                'sort' => ['xp', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['xp', 'Net XP', 'xp', true],
                    ['courses', 'Courses', 'number', true], ['badges', 'Badges', 'number', true], ['achievements', 'Achievements', 'number', true],
                    ['challenges', 'Challenges', 'number', true], ['quizzes', 'Quizzes', 'number', true], ['polls', 'Polls', 'number', true],
                    ['streak', 'Current streak (days)', 'streak', true], ['last_activity', 'Last activity', 'date', true],
                ],
                'notes' => [
                    'Net XP' => 'XP gained minus XP deducted or reversed in the date range (can be negative).',
                    'Courses' => 'Courses completed in the date range, as recorded by the LMS (whether or not they earned XP).',
                    'Badges / Achievements' => 'Badges awarded and achievements unlocked in the date range, including any later revoked.',
                    'Challenges / Quizzes / Polls' => 'Challenges completed, quizzes passed and named polls answered in the date range (anonymous poll answers are never counted per learner).',
                    'Last activity' => 'The learner\'s latest gamification activity in the date range.',
                    'Current streak' => self::STREAK_NOTES['Current streak'],
                ],
            ],
        ];
    }

    /** Filter fields: key => [label, icon, help]. */
    public static function filterFields(): array
    {
        return array_map(static fn(array $f) => [self::points($f[0]), $f[1], self::points($f[2])], [
            'learner' => ['Learner', 'user', 'Type at least 2 letters of a learner\'s name.'],
            'level' => ['Level', 'crown', 'Filter by current learner level.'],
            'status' => ['Status', 'circle-check', 'Active, suspended or all learners.'],
            'event_type' => ['Source', 'zap', 'What produced the transaction.'],
            'transaction_type' => ['Transaction type', 'arrow-left-right', 'XP, badge or achievement.'],
            'tx_status' => ['Status', 'circle-check', 'Granted, reversed or revoked.'],
            'item_type' => ['Type', 'shapes', 'Badges, achievements or both.'],
            'item' => ['Badge / achievement', 'award', 'A specific badge or achievement.'],
            'challenge' => ['Challenge', 'flag', 'A specific challenge.'],
            'participation_status' => ['Participation status', 'list-checks', 'Where learners are in the challenge.'],
            'period' => ['Period', 'calendar', 'Leaderboard period.'],
            'quiz' => ['Quiz', 'circle-help', 'A specific gamification quiz.'],
            'result' => ['Pass / fail', 'circle-check', 'Passed if any attempt in the date range passed.'],
            'poll' => ['Poll', 'vote', 'A specific poll.'],
            'activity_type' => ['Activity type', 'activity', 'Only learners with this kind of activity in the date range.'],
        ]);
    }

    /**
     * Select options for the filters (value => label; '' = all), from the
     * tenant (ReportCatalog). $keys limits the result to those filters;
     * null = every filter (the form).
     */
    public static function filterOptions(ReportCatalog $catalog, ?array $keys = null): array
    {
        $out = $catalog->options();
        return $keys === null ? $out : array_intersect_key($out, array_flip($keys));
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

    /** A strict calendar day (Y-m-d) or null: "2026-02-30" is not a day. */
    public static function day($value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * Validated parameters from request input: the report, the date range
     * (a preset, or a custom range with BOTH days - a reversed range is
     * swapped), the filters the report accepts, search, sort (a sortable
     * column + asc / desc) and page. A value that is not available - an
     * impossible date, a missing custom day, an unknown preset or option, a
     * learner, level, badge or achievement that is not this tenant's - is
     * reported in 'errors' (the report is then not run): it is never
     * silently replaced by "all".
     */
    public static function normalize(array $in, ReportCatalog $catalog, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $errors = [];
        $defs = self::definitions($catalog->streaks());
        $report = (string)($in['report'] ?? '');
        if (!isset($defs[$report])) {
            if ($report !== '') {
                $errors[] = 'Choose one of the listed report types.';
            }
            $report = 'learner_summary';
        }
        $def = $defs[$report];
        $preset = (string)($in['range'] ?? '');
        if (!isset(self::DATE_PRESETS[$preset])) {
            if ($preset !== '') {
                $errors[] = 'Choose one of the listed date ranges.';
            }
            $preset = 'this_month';
        }
        if ($preset === 'custom') {
            $from = self::day($in['from'] ?? null);
            $to = self::day($in['to'] ?? null);
            if ($from === null || $to === null) {
                $errors[] = 'Enter both a valid start date and a valid end date for a custom range.';
                [$from, $to] = [$from ?? $today, $to ?? $today];
            }
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
        } else {
            [$from, $to] = self::presetRange($preset, $today);
        }
        $options = self::filterOptions($catalog, $def['filters']);
        $fields = self::filterFields();
        $filters = [];
        foreach ($def['filters'] as $key) {
            if ($key === 'date') {
                continue;
            }
            $value = is_scalar($in[$key] ?? null) ? trim((string)$in[$key]) : '';
            if ($key === 'learner') {
                if ($value !== '' && (!preg_match('/^[1-9][0-9]{0,9}$/', $value) || $catalog->learnerName((int)$value) === null)) {
                    $errors[] = 'Learner: the selected learner is not available. Choose a learner from the list.';
                    $value = '';
                }
            } elseif (!array_key_exists($value, $options[$key])) {
                if ($value !== '') {
                    $errors[] = $fields[$key][0] . ': the selected value is not available.';
                }
                $value = (string)array_key_first($options[$key]);
            }
            $filters[$key] = $value;
        }
        $sortable = array_column(array_filter($def['columns'], static fn($c) => $c[3]), 0);
        $accepted = in_array($in['sort'] ?? '', $sortable, true);
        $sort = $accepted ? $in['sort'] : $def['sort'][0];
        // A sort that is not (or no longer) available - e.g. streaks while their summaries update - falls back to the
        // report's default order, direction included: never the default column reversed.
        $dir = $accepted && in_array($in['dir'] ?? '', ['asc', 'desc'], true) ? $in['dir'] : ($sort === $def['sort'][0] ? $def['sort'][1] : 'asc');
        return [
            'report' => $report, 'range' => $preset, 'from' => $from, 'to' => $to, 'filters' => $filters,
            'q' => trim(mb_substr(is_string($in['q'] ?? null) ? $in['q'] : '', 0, 100)), 'sort' => $sort, 'dir' => $dir,
            'page' => is_numeric($in['page'] ?? null) ? max(1, min(1000000, (int)$in['page'])) : 1,
            'errors' => array_values(array_unique($errors)),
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
     * Runs a report: one page or every row ($allRows, for exports - an
     * iterable read in chunks). Every report runs in the database through
     * its ReportCatalog provider.
     */
    public static function run(array $p, ReportCatalog $catalog, bool $allRows = false): array
    {
        if (!empty($p['errors'])) {
            throw new \InvalidArgumentException('A report with invalid parameters is not run.');
        }
        $def = self::definitions($catalog->streaks())[$p['report']];
        $provider = $catalog->provider($p['report']);
        $total = $provider->count($p);
        $pages = max(1, (int)ceil($total / self::PAGE_SIZE));
        $page = min($p['page'], $pages);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $rows = $allRows ? $provider->export($p) : $provider->page($p, self::PAGE_SIZE, $offset);
        return [
            'definition' => $def, 'params' => array_merge($p, ['page' => $page]), 'rows' => $rows, 'total' => $total,
            'page' => $page, 'pages' => $pages,
            'from' => $total ? $offset + 1 : 0, 'to' => $allRows ? 0 : $offset + count($rows),
            'filters_applied' => self::describe($p, $catalog),
        ];
    }

    /** Human-readable applied filters (report headers, export metadata). */
    public static function describe(array $p, ReportCatalog $catalog): array
    {
        $def = self::definitions($catalog->streaks())[$p['report']];
        $fields = self::filterFields();
        $options = self::filterOptions($catalog, $def['filters']);
        $out = [];
        if (in_array('date', $def['filters'], true)) {
            $out['Date range'] = self::rangeLabel($p);
        }
        foreach ($p['filters'] as $key => $value) {
            $out[$fields[$key][0]] = $key === 'learner'
                ? ($value === '' ? 'All learners' : ($catalog->learnerName((int)$value) ?? 'Unknown learner'))
                : ($options[$key][$value] ?? $value);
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

    /** One cell as plain text (fallback rendering and every export). */
    public static function cellText(array $column, array $row): string
    {
        [$key, , $type] = $column;
        if ($type === 'untracked') {
            return '— Not tracked yet';
        }
        if ($type === 'streak_pending') {
            return 'Updating';
        }
        $v = $row[$key] ?? null;
        if ($v === null || $v === '') {
            return '—';
        }
        switch ($type) {
            case 'xp':
                return ($v < 0 ? '−' : '') . \Plugin\Gamification\Services\TerminologyService::current()->formatXp((int)abs($v));
            case 'number':
            case 'rank':
            case 'streak':
                return number_format((int)$v);
            case 'percent':
                return (int)$v . '%';
            case 'date':
                return date('M j, Y', strtotime($v));
            case 'datetime':
                return date('M j, Y g:i A', strtotime($v));
            default:
                return (string)$v;
        }
    }
}
