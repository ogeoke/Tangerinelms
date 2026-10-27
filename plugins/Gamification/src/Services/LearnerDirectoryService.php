<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\DatabaseClock;
use Plugin\Gamification\Repositories\LearnerDirectoryRepository;
use Plugin\Gamification\Repositories\LevelRepository;
use Plugin\Gamification\Repositories\TransactionRepository;

/**
 * The admin Learners page (M8a): the directory (search, level filter,
 * pages - in the database), its summary cards and one learner's profile.
 * Everything is the Db tenant's persisted data (LearnerDirectoryRepository
 * documents eligibility and status); a learner id from the request that is
 * not an eligible learner of this tenant reads as not found.
 *
 * Streaks (Streak Tracking S5): each learner's effective current streak,
 * longest run, last qualifying day and at-risk flag, derived from the day
 * records under the current qualifying-activity mode (StreakService::
 * adminViews - one query per page, never the cached summary, so a mode
 * change is reflected at once); null for every learner while the Streaks
 * module is off. Not tracked yet: "active learners" and the engagement rate
 * (no agreed definition).
 */
final class LearnerDirectoryService
{
    public const PER_PAGE = 10;
    public const PROFILE_TRANSACTIONS = 20;
    public const PROFILE_HISTORY = 50;

    private Db $db;
    private TerminologyService $terms;
    private LearnerDirectoryRepository $repo;
    private BadgeCatalogService $badges;
    private ?array $ladder = null;
    private ?\DateTimeImmutable $now;

    public function __construct(Db $db, TerminologyService $terms, BadgeCatalogService $badges, ?LearnerDirectoryRepository $repo = null, ?\DateTimeImmutable $now = null)
    {
        $this->now = $now;
        $this->db = $db;
        $this->terms = $terms;
        $this->badges = $badges;
        $this->repo = $repo ?? new LearnerDirectoryRepository($db);
    }

    /** The tenant's active level ladder (filter options), by threshold. */
    public function levels(): array
    {
        return $this->ladder ??= (new LevelRepository($this->db))->activeLadder();
    }

    /** Level of a 0 balance (learners with no state row), or null. */
    private function baseLevelId(): ?int
    {
        $base = null;
        foreach ($this->levels() as $l) {
            if ($l['min_xp'] <= 0) {
                $base = $l['id'];
            }
        }
        return $base;
    }

    /**
     * Normalises request input: q (max 100 characters), level (an id of the
     * tenant's ladder, else none), page >= 1, id (a positive int, checked
     * later by profile()).
     */
    public function normalize(array $in): array
    {
        $level = is_numeric($in['level'] ?? null) ? (int)$in['level'] : 0;
        return [
            'q' => trim(mb_substr(is_string($in['q'] ?? null) ? $in['q'] : '', 0, 100)),
            'level' => in_array($level, array_column($this->levels(), 'id'), true) ? $level : 0,
            'page' => is_numeric($in['page'] ?? null) ? max(1, min(1000000, (int)$in['page'])) : 1,
            'id' => is_numeric($in['id'] ?? null) ? max(0, (int)$in['id']) : 0,
        ];
    }

    /** One directory page (the page beyond the last clamps to the last). */
    public function directory(array $q): array
    {
        $level = $q['level'] ?: null;
        $base = $this->baseLevelId();
        $total = $this->repo->count($q['q'], $level, $base);
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($pages, $q['page']);
        $offset = ($page - 1) * self::PER_PAGE;
        $rows = $this->withStreaks(array_map(fn(array $r): array => $this->row($r), $this->repo->page($q['q'], $level, $base, self::PER_PAGE, $offset)));
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'from' => $total ? $offset + 1 : 0, 'to' => $offset + count($rows), 'query' => ['page' => $page] + $q];
    }

    /** The four summary cards (the _stat-cards shape). */
    public function summary(): array
    {
        $s = $this->repo->summary($this->baseLevelId());
        $average = $s['with_level'] ? $s['level_sum'] / $s['with_level'] : null;
        return [
            ['key' => 'total_learners', 'value' => number_format($s['learners']), 'label' => 'Total learners', 'context' => 'Learners in this organisation', 'icon' => 'users', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'active_learners', 'value' => '—', 'label' => 'Active learners', 'context' => 'Not tracked yet', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'green', 'value_first' => true],
            ['key' => 'engagement_rate', 'value' => '—', 'label' => 'Engagement rate', 'context' => 'Not tracked yet', 'icon' => 'trophy', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'average_level', 'value' => $average === null ? '—' : number_format($average, 1), 'label' => 'Average level', 'context' => 'Across all learners (of ' . count($this->levels()) . ')', 'icon' => 'star', 'tone' => 'purple', 'value_first' => true],
        ];
    }

    /**
     * The manual-operation pickers (M8b): the tenant's active badges and
     * achievements (id, name). The server re-checks every choice.
     *
     * @return array{badgeOptions: list<array{id: int, name: string}>, achievementOptions: list<array{id: int, name: string}>}
     */
    public function adjustmentOptions(): array
    {
        $names = static fn(array $rows): array => array_values(array_map(static fn($r) => ['id' => $r['id'], 'name' => $r['name']], array_filter($rows, static fn($r) => $r['active'])));
        return [
            'badgeOptions' => $names((new BadgeRepository($this->db))->all()),
            'achievementOptions' => $names((new AchievementRepository($this->db))->all()),
        ];
    }

    /** One learner's profile (from persistent data), or null when $userId is not an eligible learner of this tenant. */
    public function profile(int $userId): ?array
    {
        $learner = $this->repo->find($userId);
        if ($learner === null) {
            return null;
        }
        [$row] = $this->withStreaks([$this->row($learner)]);
        $progress = (new LevelService($this->db))->progress($learner['xp']);
        $catalog = new LearnerCatalogService($this->db, $this->badges, '');
        $gallery = $catalog->badgeGallery($userId, $this->terms)['badges'];
        $earned = array_values(array_filter($gallery, static fn($b) => $b['earned']));
        usort($earned, static fn($a, $b) => strcmp((string)$b['earned_at'], (string)$a['earned_at']) ?: $b['id'] <=> $a['id']);
        $achievements = $catalog->achievements($userId);
        $progressList = array_map(static fn($a) => ['id' => $a['id'], 'name' => $a['name'], 'current' => $a['current'], 'target' => $a['target'], 'state' => $a['state']], $achievements);
        usort($progressList, static fn($a, $b) => [$a['state'] === 'earned' ? 1 : 0, -$a['current'] / max(1, $a['target'])] <=> [$b['state'] === 'earned' ? 1 : 0, -$b['current'] / max(1, $b['target'])]);
        $transactions = new TransactionService($this->db, $this->terms);
        $txRepo = new TransactionRepository($this->db);
        $recent = array_map(static fn(array $t): array => ['reward' => $t['reward'], 'source' => $t['source'], 'at' => $t['at'], 'id' => $t['id']],
            $transactions->pageFor($userId, self::PROFILE_TRANSACTIONS));
        $level = static fn(?array $l): ?array => $l === null ? null : ['number' => $l['level_number'], 'name' => $l['name'], 'min_xp' => $l['min_xp']];
        return $row + [
            'level' => $level($progress['current']), 'next_level' => $level($progress['next']), 'percent' => $progress['percent'], 'remaining' => $progress['remaining'],
            'badges_earned' => count($earned), 'badges_available' => count($gallery),
            'badges' => array_map(static fn($b) => ['id' => $b['id'], 'name' => $b['name'], 'icon' => $b['icon'], 'tone' => $b['tone'], 'earned_at' => (string)$b['earned_at']], array_slice($earned, 0, self::PROFILE_HISTORY)),
            'achievements_earned' => count(array_filter($achievements, static fn($a) => $a['state'] === 'earned')),
            'achievements_in_progress' => count(array_filter($achievements, static fn($a) => $a['state'] === 'in_progress')),
            'achievement_progress' => $progressList,
            'challenges' => array_map(static fn(array $c): array => [
                'title' => $c['title'], 'progress' => min($c['progress'], $c['target']) . ' / ' . $c['target'],
                'status' => $c['completed_at'] !== null ? 'Completed' : 'Joined', 'at' => substr($c['completed_at'] ?? $c['joined_at'], 0, 16),
            ], $this->repo->challengeHistory($userId, self::PROFILE_HISTORY)),
            'quizzes' => array_map(static fn(array $z): array => [
                'title' => $z['title'], 'attempts' => $z['attempts'], 'best' => $z['best_pct'] === null ? '—' : $z['best_pct'] . '%',
                'status' => $z['passed'] ? 'Passed' : 'Not passed', 'at' => $z['last_at'] === null ? '' : substr($z['last_at'], 0, 16),
            ], $this->repo->quizHistory($userId, self::PROFILE_HISTORY)),
            'transactions' => $recent,
            'transactions_total' => $txRepo->count(['user' => $userId]),
        ];
    }

    /** Whether learner streaks are shown (the Streaks module). */
    public function showStreaks(): bool
    {
        return (bool)(new SettingsService($this->db))->get('module_streaks');
    }

    /**
     * Sets each row's streak (null while the Streaks module is off) from one
     * day-records query for all of them; last_day as "M j, Y".
     */
    private function withStreaks(array $rows): array
    {
        if ($rows === [] || !$this->showStreaks()) {
            return $rows;
        }
        $streaks = new StreakService($this->db);
        $today = \Plugin\Gamification\Streaks\StreakCalculator::dayOf($this->now ?? new \DateTimeImmutable('now'), new \DateTimeZone(date_default_timezone_get()));
        $views = $streaks->adminViews(array_column($rows, 'id'), $today, $streaks->mask());
        foreach ($rows as &$row) {
            $v = $views[$row['id']] ?? null;
            $row['streak'] = $v === null ? null : $v + ['last_day_label' => $v['last_day'] === null ? null : (new \DateTimeImmutable($v['last_day']))->format('M j, Y')];
        }
        unset($row);
        return $rows;
    }

    /** A directory row / the profile's identity block. */
    private function row(array $r): array
    {
        $name = trim($r['firstname'] . ' ' . $r['lastname']);
        if ($name === '') {
            $name = $r['username'] !== '' ? $r['username'] : 'Unnamed learner';
        }
        $levelId = $r['level_id'] ?? (!$r['has_state'] ? $this->baseLevelId() : null);
        $level = null;
        foreach ($this->levels() as $l) {
            if ($l['id'] === $levelId) {
                $level = ['number' => $l['level_number'], 'name' => $l['name']];
            }
        }
        $parts = preg_split('/\s+/', $name) ?: [];
        $initials = mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1) . (count($parts) > 1 ? mb_substr((string)end($parts), 0, 1) : '')) ?: '?';
        return [
            'id' => $r['id'], 'name' => $name, 'initials' => $initials, 'email' => $r['email'],
            'status' => $r['active'] ? 'Active' : 'Inactive', 'active' => $r['active'],
            'xp' => $r['xp'], 'xp_label' => $this->terms->formatXp($r['xp']), 'level_summary' => $level,
            'streak' => null, // set by withStreaks() (S5); null while the Streaks module is off
            'last_active' => $r['last_enter'] === null ? 'Never' : DatabaseClock::fromLocal($r['last_enter'])->format('M j, Y'),
        ];
    }
}
