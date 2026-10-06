<?php

namespace Plugin\Gamification\Support;

use Plugin\Gamification\Reports\ReportCatalog;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Admin Reports: the report definitions and the one query path that both
 * the on-screen preview and every export (CSV / Excel / PDF) run through,
 * so an export always contains exactly the rows the preview matched
 * (same report, filters, search and sort - just every page).
 *
 * Each report is a definition (columns, the filters it accepts, default
 * sort, search placeholder) plus its data:
 *   - REAL (M9B1): Learner Summary, XP / Transactions, Badges &
 *     Achievements and Leaderboard read persisted data of the Db's tenant
 *     through Plugin\Gamification\Reports providers - filtering, search,
 *     sort and paging in SQL, exports streamed from a key snapshot. Their
 *     filter values are validated against the tenant (ReportCatalog): an
 *     unknown or foreign id is refused with a notice, never widened to all.
 *   - PREVIEW (until M9B2): Challenge Participation, Quiz Performance,
 *     Poll Participation and Engagement still build their rows from
 *     GamificationMockData in PHP. They are flagged 'preview' and always
 *     carry the "Preview data" marker (screen and exports).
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
                'description' => 'Learner rankings, levels and gamification activity. Challenges, quizzes and polls count the selected period.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…',
                'filters' => ['date', 'learner', 'level', 'status'],
                'sort' => ['rank', 'asc'],
                'columns' => [
                    ['rank', 'Rank', 'rank', true], ['learner', 'Learner', 'learner', true],
                    ['level', 'Level', 'number', true], ['xp', 'Current XP', 'xp', true], ['badges', 'Badges earned', 'number', true],
                    ['achievements', 'Achievements earned', 'number', true], ['challenges', 'Challenges', 'number', true],
                    ['quizzes', 'Quizzes', 'number', true], ['polls', 'Polls', 'number', true], ['streak', 'Streak', 'untracked', false],
                ],
                'notes' => [
                    'Rank' => 'Leaderboard rank by current XP (ties share a rank: 1, 2, 2, 4). Learners with no XP or a suspended account are not ranked (—).',
                    'Level / Current XP' => 'The learner\'s current level and current XP balance (awards minus deductions and reversals).',
                    'Badges / Achievements earned' => 'Every badge grant and achievement unlock ever recorded, including ones revoked later. Not limited by the date range.',
                    'Challenges / Quizzes / Polls' => 'Challenges completed, gamification quizzes passed and named polls answered in the date range. Anonymous polls are never attributed to a learner.',
                    'Streak' => 'Not tracked yet.',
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
                'noun' => ['participation', 'participations'], 'search' => 'Search challenges or learners…', 'search_fields' => ['learner', 'department', 'challenge'],
                'filters' => ['date', 'challenge', 'participation_status'], 'preview' => true,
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
                'help' => 'The current leaderboard standings, as ranked on the Leaderboards page.',
                'description' => 'Current leaderboard standings for the selected period.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…',
                'filters' => ['period'],
                'sort' => ['rank', 'asc'],
                'columns' => [
                    ['rank', 'Rank', 'rank', true], ['learner', 'Learner', 'learner', true],
                    ['level', 'Level', 'number', true], ['xp', 'XP', 'xp', true], ['badges', 'Badges held', 'number', true], ['streak', 'Streak', 'untracked', false],
                ],
                'notes' => [
                    'Ranking' => 'Same standings and ranks as the Leaderboards page: all time ranks by current XP; this month / this week by the net XP of that period. Ties share a rank (1, 2, 2, 4). Search narrows the list without renumbering.',
                    'Badges held' => 'Badges the learner currently holds (revoked badges are not counted).',
                    'History' => 'Only the current standings are available: past rankings are not recorded.',
                    'Streak' => 'Not tracked yet.',
                ],
            ],
            'quiz_performance' => [
                'label' => 'Quiz Performance', 'icon' => 'circle-help',
                'help' => 'Gamification quiz results per learner.',
                'description' => 'Gamification quiz attempts, scores and XP per learner (not LMS course tests).',
                'noun' => ['result', 'results'], 'search' => 'Search quizzes or learners…', 'search_fields' => ['learner', 'department', 'quiz'],
                'filters' => ['date', 'quiz', 'result'], 'preview' => true,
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
                'filters' => ['date', 'poll'], 'preview' => true,
                'sort' => ['submitted_at', 'desc'],
                'columns' => [
                    ['learner', 'Learner', 'learner', true], ['department', 'Department', 'text', true], ['poll', 'Poll', 'text', true],
                    ['participation', 'Participation', 'text', false], ['submitted_at', 'Submitted', 'date', true], ['xp', 'XP earned', 'xp', true],
                ],
                'notes' => ['Anonymous polls' => 'One total row per anonymous poll (respondent count and XP awarded) - respondents are never listed.'],
            ],
            'engagement' => [
                'label' => 'Gamification Engagement', 'icon' => 'activity',
                'help' => 'Cross-feature engagement per learner.',
                'description' => 'Cross-feature gamification engagement per learner for the selected period.',
                'noun' => ['learner', 'learners'], 'search' => 'Search learners…', 'search_fields' => ['learner', 'department'],
                'filters' => ['date', 'activity_type'], 'preview' => true,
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
            'result' => ['Pass / fail', 'circle-check', 'Best result so far.'],
            'poll' => ['Poll', 'vote', 'A specific poll.'],
            'activity_type' => ['Activity type', 'activity', 'Only learners with this kind of activity.'],
        ]);
    }

    /**
     * Select options for the filters (value => label; '' = all): the real
     * reports' from the tenant (ReportCatalog), the preview reports' from
     * their sample data. $keys limits the result to those filters, so a
     * real report never reads sample data; null = every filter (the form).
     */
    public static function filterOptions(ReportCatalog $catalog, ?array $keys = null): array
    {
        $preview = [
            'challenge' => static fn() => ['' => 'All challenges'] + array_column(GamificationMockData::challengeCatalog(), 'title', 'id'),
            'participation_status' => static fn() => ['' => 'All statuses', 'Joined' => 'Joined', 'In progress' => 'In progress', 'Completed' => 'Completed', 'Expired' => 'Expired'],
            'quiz' => static fn() => ['' => 'All quizzes'] + array_column(array_filter(GamificationMockData::quizCatalog(), static fn($q) => $q['status'] !== 'Draft'), 'title', 'id'),
            'result' => static fn() => ['' => 'Passed and failed', 'Passed' => 'Passed', 'Failed' => 'Failed'],
            'poll' => static fn() => ['' => 'All polls'] + array_column(GamificationMockData::pollCatalog(), 'question', 'id'),
            'activity_type' => static fn() => ['' => 'Any activity', 'xp' => self::points('Earned XP'), 'badges' => 'Earned a badge', 'challenges' => 'Completed a challenge', 'quizzes' => 'Passed a quiz', 'polls' => 'Answered a poll'],
        ];
        $out = $catalog->options();
        foreach ($preview as $key => $build) {
            if ($keys === null || in_array($key, $keys, true)) {
                $out[$key] = $build();
            }
        }
        return $keys === null ? $out : array_intersect_key($out, array_flip($keys));
    }

    /** Whether a report still shows sample data (until M9B2). */
    public static function isPreview(string $report): bool
    {
        return !empty(self::baseDefinitions()[$report]['preview']);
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
        $defs = self::definitions();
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
        $sort = in_array($in['sort'] ?? '', $sortable, true) ? $in['sort'] : $def['sort'][0];
        $dir = in_array($in['dir'] ?? '', ['asc', 'desc'], true) ? $in['dir'] : ($sort === $def['sort'][0] ? $def['sort'][1] : 'asc');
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
     * Runs a report: one page (preview) or every row ($allRows, for
     * exports - an iterable read in chunks for the real reports). Real
     * reports run in the database (ReportCatalog providers); preview
     * reports filter, search and sort their sample rows in PHP.
     */
    public static function run(array $p, ReportCatalog $catalog, bool $allRows = false): array
    {
        if (!empty($p['errors'])) {
            throw new \InvalidArgumentException('A report with invalid parameters is not run.');
        }
        $def = self::definitions()[$p['report']];
        if (ReportCatalog::isReal($p['report'])) {
            $provider = $catalog->provider($p['report']);
            $total = $provider->count($p);
            $pages = max(1, (int)ceil($total / self::PAGE_SIZE));
            $page = min($p['page'], $pages);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $rows = $allRows ? $provider->export($p) : $provider->page($p, self::PAGE_SIZE, $offset);
            return [
                'definition' => $def, 'params' => array_merge($p, ['page' => $page]), 'rows' => $rows, 'total' => $total,
                'page' => $page, 'pages' => $pages, 'preview' => false,
                'from' => $total ? $offset + 1 : 0, 'to' => $allRows ? 0 : $offset + count($rows),
                'filters_applied' => self::describe($p, $catalog),
            ];
        }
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
            'page' => $page, 'pages' => $pages, 'preview' => true,
            'from' => $total ? ($page - 1) * self::PAGE_SIZE + 1 : 0, 'to' => ($page - 1) * self::PAGE_SIZE + ($allRows ? 0 : count($slice)),
            'filters_applied' => self::describe($p, $catalog),
        ];
    }

    /** Human-readable applied filters (report headers, export metadata). */
    public static function describe(array $p, ReportCatalog $catalog): array
    {
        $def = self::definitions()[$p['report']];
        $fields = self::filterFields();
        $options = self::filterOptions($catalog, $def['filters']);
        $out = [];
        if (self::isPreview($p['report'])) {
            $out['Data'] = 'Preview data (sample records, not real results)';
        }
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

    /** One cell as plain text (preview fallbacks and every export). */
    public static function cellText(array $column, array $row): string
    {
        [$key, , $type] = $column;
        if ($type === 'untracked') {
            return '— Not tracked yet';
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

    private static function dataset(array $p): array
    {
        $learners = array_column(GamificationMockData::learners(), null, 'id');
        // Preview reports only (M9B2 moves them to real data).
        $rows = match ($p['report']) {
            'challenge_participation' => self::challengeRows($p, $learners),
            'quiz_performance' => self::quizRows($p, $learners),
            'poll_participation' => self::pollRows($p, $learners),
            'engagement' => self::engagementRows($p, $learners),
        };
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
