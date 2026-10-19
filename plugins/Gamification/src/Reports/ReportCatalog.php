<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Challenges\ChallengeState;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LearnerDirectoryRepository;
use Plugin\Gamification\Repositories\LevelRepository;
use Plugin\Gamification\Repositories\TransactionRepository;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Services\TransactionService;

/**
 * The reports' context (M9B1 / M9B2 - all eight reports are real): filter
 * options read from the Db's tenant, the validation of every id a request
 * names (a learner, level, badge, achievement, challenge, quiz or poll of
 * ANOTHER tenant - or an unknown one - is refused, never silently widened
 * to "all"), the bounded learner lookup of the Learner filter and the report
 * providers. Nothing here takes the tenant from the request.
 */
final class ReportCatalog
{
    public const REAL = ['learner_summary', 'xp_transactions', 'badges_achievements', 'challenge_participation', 'leaderboard', 'quiz_performance', 'poll_participation', 'engagement'];
    public const LOOKUP_LIMIT = 10;
    public const LOOKUP_MIN = 2;

    private Db $db;
    private TerminologyService $terms;
    private ?\DateTimeImmutable $now;
    private ?array $ladder = null;
    private ?array $items = null;
    private ?LearnerDirectoryRepository $directory = null;
    private ?array $streaks = null;

    public function __construct(Db $db, TerminologyService $terms, ?\DateTimeImmutable $now = null)
    {
        $this->db = $db;
        $this->terms = $terms;
        $this->now = $now;
    }

    public static function isReal(string $report): bool
    {
        return in_array($report, self::REAL, true);
    }

    public function db(): Db
    {
        return $this->db;
    }

    public function terms(): TerminologyService
    {
        return $this->terms;
    }

    public function directory(): LearnerDirectoryRepository
    {
        return $this->directory ??= new LearnerDirectoryRepository($this->db);
    }

    /** The provider of a real report. */
    public function provider(string $report): ReportProvider
    {
        switch ($report) {
            case 'learner_summary':
                return new LearnerSummaryReport($this);
            case 'xp_transactions':
                return new TransactionsReport($this);
            case 'badges_achievements':
                return new AwardsReport($this);
            case 'leaderboard':
                return new LeaderboardReport($this);
            case 'challenge_participation':
                return new ChallengeParticipationReport($this);
            case 'quiz_performance':
                return new QuizPerformanceReport($this);
            case 'poll_participation':
                return new PollParticipationReport($this);
            case 'engagement':
                return new EngagementReport($this);
        }
        throw new \InvalidArgumentException('Not a real report: ' . $report);
    }

    /** The tenant's active level ladder (id, level_number, name, min_xp), lowest first. */
    public function levels(): array
    {
        return $this->ladder ??= (new LevelRepository($this->db))->activeLadder();
    }

    /** Level of a 0 balance (learners without a state row), as on the Learners page (M8a). */
    public function baseLevelId(): ?int
    {
        $base = null;
        foreach ($this->levels() as $l) {
            if ($l['min_xp'] <= 0) {
                $base = (int)$l['id'];
            }
        }
        return $base;
    }

    /**
     * Badges and achievements of this tenant that can have history
     * (archived and disabled ones included): "badge:<id>" / "achievement:<id>"
     * => label.
     *
     * @return array<string, string>
     */
    public function items(): array
    {
        if ($this->items === null) {
            $this->items = [];
            foreach ($this->db->select('SELECT id, name FROM {badges} WHERE {tenant} ORDER BY name, id') as $b) {
                $this->items['badge:' . (int)$b['id']] = 'Badge: ' . $b['name'];
            }
            foreach ($this->db->select('SELECT id, name FROM {achievements} WHERE {tenant} ORDER BY name, id') as $a) {
                $this->items['achievement:' . (int)$a['id']] = 'Achievement: ' . $a['name'];
            }
        }
        return $this->items;
    }

    /** The tenant's challenges (disabled / ended included - challenges are never deleted): id => title. */
    public function challenges(): array
    {
        return array_column($this->db->select('SELECT id, title FROM {challenges} WHERE {tenant} ORDER BY title, id'), 'title', 'id');
    }

    /** The tenant's quizzes that can have attempts (not drafts; archived included, labelled): id => title. */
    public function quizzes(): array
    {
        $out = [];
        foreach ($this->db->select('SELECT id, title, archived_at FROM {quizzes} WHERE {tenant} AND status <> :d ORDER BY title, id', ['d' => 'draft']) as $q) {
            $out[(int)$q['id']] = $q['title'] . ($q['archived_at'] === null ? '' : ' (archived)');
        }
        return $out;
    }

    /** The tenant's polls that can have responses (not drafts; archived included, labelled): id => question. */
    public function polls(): array
    {
        $out = [];
        foreach ($this->db->select('SELECT id, question, archived_at FROM {polls} WHERE {tenant} AND status <> :d ORDER BY question, id', ['d' => 'draft']) as $q) {
            $out[(int)$q['id']] = $q['question'] . ($q['archived_at'] === null ? '' : ' (archived)');
        }
        return $out;
    }

    /**
     * Streak Tracking S5: whether the reports show streaks (the Streaks
     * module) and may read them from the cached summaries (current for the
     * qualifying-activity mode - StreakSummaryStatus), with today's LMS
     * calendar day for the effective-streak expression. Read once.
     *
     * @return array{shown: bool, current: bool, today: string, done: int, total: int}
     */
    public function streaks(): array
    {
        if ($this->streaks === null) {
            $settings = new \Plugin\Gamification\Services\SettingsService($this->db);
            $state = (new \Plugin\Gamification\Services\StreakSummaryStatus($this->db, $settings))->state();
            $this->streaks = [
                'shown' => (bool)$settings->get('module_streaks'), 'current' => $state['current'], 'done' => $state['done'], 'total' => $state['total'],
                'today' => \Plugin\Gamification\Streaks\StreakCalculator::dayOf($this->now ?? new \DateTimeImmutable('now'), new \DateTimeZone(date_default_timezone_get())),
            ];
        }
        return $this->streaks;
    }

    /**
     * The effective current streak and longest streak of user_state alias
     * $alias as SQL for a report (StreakSql), or null when streaks are not
     * shown or the cached summaries are not current.
     *
     * @return array{0: string, 1: string, 2: array}|null current expression, longest expression, parameters
     */
    public function streakSql(string $alias, string $prefix): ?array
    {
        $state = $this->streaks();
        if (!$state['shown'] || !$state['current']) {
            return null;
        }
        [$current, $params] = \Plugin\Gamification\Streaks\StreakSql::effective($alias, $prefix, $state['today']);
        return [$current, \Plugin\Gamification\Streaks\StreakSql::longest($alias), $params];
    }

    /** "Now" as an LMS-local wall time (challenge state), from the trusted clock. */
    public function localNow(): string
    {
        return ChallengeState::local($this->now ?? new \DateTimeImmutable('now'), new \DateTimeZone(date_default_timezone_get()));
    }

    /** Leaderboard periods (M7): all / month / week. */
    public static function periods(): array
    {
        return array_map(static fn(array $p): string => $p[0], LeaderboardService::PERIODS);
    }

    /** The window of a leaderboard period (null = all time), from M7's own definition. */
    public function window(string $period): ?array
    {
        $settings = new SettingsService($this->db);
        return (new LeaderboardService($this->db, $settings, $this->terms, $this->now))->window($period);
    }

    /**
     * Select options of the real filters (value => label; '' = all). The
     * Learner filter has no list - it is a lookup (learnerLookup()).
     */
    public function options(): array
    {
        $levels = ['' => 'All levels'];
        foreach ($this->levels() as $l) {
            $levels[(string)$l['id']] = $l['level_number'] . ' · ' . $l['name'];
        }
        return [
            'learner' => ['' => 'All learners'],
            'level' => $levels,
            'status' => ['' => 'All learners', 'Active' => 'Active', 'Inactive' => 'Inactive'],
            'event_type' => ['' => 'All sources'] + TransactionService::sourceOptions(),
            'transaction_type' => ['' => 'All types', 'xp' => $this->terms->xpPlural(), 'badge' => 'Badge', 'achievement' => 'Achievement'],
            'tx_status' => ['' => 'All statuses', 'granted' => 'Granted', 'reversed' => 'Reversed', 'revoked' => 'Revoked'],
            'item_type' => ['' => 'Badges and achievements', 'badge' => 'Badges', 'achievement' => 'Achievements'],
            'item' => ['' => 'All badges and achievements'] + $this->items(),
            'period' => self::periods(),
            'challenge' => ['' => 'All challenges'] + $this->challenges(),
            'participation_status' => ['' => 'All statuses'] + ChallengeParticipationReport::STATUSES,
            'quiz' => ['' => 'All quizzes'] + $this->quizzes(),
            'result' => ['' => 'Passed and failed', 'Passed' => 'Passed', 'Failed' => 'Failed'],
            'poll' => ['' => 'All polls'] + $this->polls(),
            'activity_type' => ['' => 'Any activity', 'xp' => 'Gained ' . $this->terms->xpPlural() . ' (net)', 'badges' => 'Earned a badge',
                'challenges' => 'Completed a challenge', 'quizzes' => 'Passed a quiz', 'polls' => 'Answered a named poll'],
        ];
    }

    /** The display name of an eligible learner of this tenant, or null. */
    public function learnerName(int $id): ?string
    {
        $row = $this->directory()->find($id);
        return $row === null ? null : self::displayName($row['firstname'], $row['lastname'], true);
    }

    /**
     * The Learner filter's lookup: at most LOOKUP_LIMIT eligible learners of
     * this tenant (never /Anonymous) matching $q (escaped LIKE, as the
     * Learners directory searches), as id + display name only - no e-mail,
     * no username. Shorter input than LOOKUP_MIN returns nothing.
     *
     * @return list<array{id: int, name: string}>
     */
    public function learnerLookup(string $q): array
    {
        $q = trim(mb_substr($q, 0, 100));
        if (mb_strlen($q) < self::LOOKUP_MIN) {
            return [];
        }
        return array_map(static fn(array $r): array => ['id' => $r['id'], 'name' => self::displayName($r['firstname'], $r['lastname'], true)],
            $this->directory()->page($q, null, null, self::LOOKUP_LIMIT, 0));
    }

    /** "First Last", or a placeholder for a learner without a name (or one not of this tenant). */
    public static function displayName(string $first, string $last, bool $known): string
    {
        $name = trim(trim($first) . ' ' . trim($last));
        return $name !== '' ? $name : ($known ? 'Unnamed learner' : 'Unknown learner');
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr((string)end($parts), 0, 1) : '';
        return mb_strtoupper($first . $last) ?: '?';
    }

    /** The report's date range as instants (LMS-local days). */
    public static function range(array $p): ReportRange
    {
        return ReportRange::of($p['from'], $p['to']);
    }

    /** Source filter of the Transactions report: [code, event] for TransactionRepository. */
    public static function source(string $value): array
    {
        if (str_starts_with($value, 'event:')) {
            return ['event', substr($value, 6)];
        }
        return in_array($value, TransactionRepository::SOURCES, true) ? [$value, null] : [null, null];
    }
}
