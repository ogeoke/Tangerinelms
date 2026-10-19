<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Services\LevelService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakCategory;

/**
 * READ-ONLY trusted counts behind achievement progress (M7): what the
 * learner has actually done, from persisted state only - never from a
 * request, an event payload or the browser.
 *
 *   course_completion   Forma enrolments with status 2 (completed)
 *   lo_completion       Forma LO tracking rows 'completed' / 'passed' in a
 *                       course, optionally of one object type
 *   quiz_passed         distinct gamification quizzes with a server-scored
 *                       passing attempt and / or distinct Forma course tests
 *                       passed by Forma's own rule, at least min_score %
 *   perfect_quiz        distinct gamification quizzes with a server-scored
 *                       100% attempt (quiz_attempts.is_perfect)
 *   badge_earned        badges held (not revoked): distinct badges, or the
 *                       grants of one specific badge
 *   level_reached       1 once the learner's level (LevelService on the
 *                       balance) is at least the target level, else 0
 *   xp_earned           lifetime earned (user_state.xp_earned_total)
 *   certificate_earned  Forma course + aggregated certificate assignments
 *   poll_answered       poll responses
 *   learning_streak     the learner's LONGEST run of consecutive qualifying
 *                       days (Streak Tracking S6), derived from the
 *                       authoritative day records (streak_log) under the
 *                       tenant's qualifying-activity mode as stored NOW (never
 *                       the cached user_state summary, never a request-cached
 *                       setting); days after today (clock skew) ignored.
 *                       Day records only exist for learner-caused,
 *                       allowlisted events (StreakTracker: never a Poll, an
 *                       administrator's or the system's event). null (not
 *                       evaluated) while the Streaks module is off.
 *   learning_hours      no trusted source yet: null (not evaluated)
 *
 * The LMS tables are read by learner id (the evaluator only runs for
 * learners of the Db's tenant) and, where Forma multitenancy has given the
 * course / test / certificate its tenant_id column, only this tenant's
 * courses, tests and certificates count (lmsTenant()). Plugin tables are
 * tenant-scoped by Db.
 */
final class AchievementSourceRepository
{
    /** Achievement scope object type => Forma learning_organization.objectType values. */
    public const OBJECT_TYPES = ['video' => ['video'], 'scorm' => ['scormorg'], 'document' => ['item', 'htmlpage'], 'test' => ['test'], 'poll' => ['poll']];

    /** Types with no trusted data source yet: never evaluated, never unlocked automatically. */
    public const UNTRACKED = ['learning_hours'];

    private Db $db;
    private ?LevelService $levels = null;
    private ?\DateTimeImmutable $now;
    /** @var array<string, bool> LMS table => has Forma's tenant_id column (read once per instance) */
    private array $tenantColumns = [];
    /** @var array<int, ?int> learner => longest streak, for ONE evaluation run (startRun() clears it) */
    private array $runStreaks = [];

    /** $now: the clock for "today" (streaks: days after it are ignored); default the real time. */
    public function __construct(Db $db, ?\DateTimeImmutable $now = null)
    {
        $this->db = $db;
        $this->now = $now;
    }

    /** The learner's trusted progress for an achievement definition, or null when the type has no source. */
    public function count(int $userId, array $a): ?int
    {
        switch ($a['type']) {
            case 'course_completion':
                return $this->lms('SELECT COUNT(*) AS n FROM {lms_courseuser} cu JOIN {lms_course} c ON c.idCourse = cu.idCourse' . $this->lmsTenant('lms_course', 'c') . ' WHERE cu.idUser = :u AND cu.status = 2', ['u' => $userId]);
            case 'lo_completion':
                return $this->learningObjects($userId, $a['scope_ref']);
            case 'quiz_passed':
                $min = isset($a['config']['min_score']) ? (int)$a['config']['min_score'] : null;
                $scope = $a['scope_ref'] ?? 'any';
                return ($scope === 'course_tests' ? 0 : $this->quizzesPassed($userId, $min)) + ($scope === 'gamification' ? 0 : $this->courseTestsPassed($userId, $min));
            case 'perfect_quiz':
                return (int)$this->db->scalar('SELECT COUNT(DISTINCT a.quiz_id) AS n FROM {quiz_attempts} a JOIN {quizzes} z ON z.id = a.quiz_id AND {tenant:z} WHERE {tenant:a} AND a.user_id = :u AND a.status = :s AND a.is_perfect = 1', ['u' => $userId, 's' => QuizRepository::COMPLETED]);
            case 'badge_earned':
                return $this->badges($userId, $a['scope_ref']);
            case 'level_reached':
                return $this->levelReached($userId, $a['scope_ref']);
            case 'xp_earned':
                return (int)($this->db->scalar('SELECT xp_earned_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $userId]) ?? 0);
            case 'certificate_earned':
                return $this->lms('SELECT COUNT(*) AS n FROM {lms_certificate_assign} ca'
                        . ($this->hasTenantColumn('lms_course') ? ' JOIN {lms_course} c ON c.idCourse = ca.id_course' . $this->lmsTenant('lms_course', 'c') : '')
                        . ' WHERE ca.id_user = :u', ['u' => $userId])
                    + $this->lms('SELECT COUNT(*) AS n FROM {lms_aggregated_cert_assign} a'
                        . ($this->hasTenantColumn('lms_certificate') ? ' JOIN {lms_certificate} lc ON lc.id_certificate = a.idCertificate' . $this->lmsTenant('lms_certificate', 'lc') : '')
                        . ' WHERE a.idUser = :u', ['u' => $userId]);
            case 'poll_answered':
                return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {poll_responses} r JOIN {polls} p ON p.id = r.poll_id AND {tenant:p} WHERE {tenant:r} AND r.user_id = :u', ['u' => $userId]);
            case 'learning_streak':
                return $this->longestStreak($userId);
            default:
                return null; // learning_hours: no trusted source
        }
    }

    /**
     * Starts one evaluation run (AchievementEvaluator::evaluate): the streak
     * figure read for a learner is reused by that run's later passes (an
     * unlock never changes recorded days), never by another run.
     */
    public function startRun(): void
    {
        $this->runStreaks = [];
    }

    /**
     * The longest qualifying run (S6), or null while the Streaks module is
     * off. The mode and the module switch are read from storage, not the
     * request cache: a worker run that outlives a settings change decides
     * on the setting as it is now. Read once per evaluation run (startRun).
     */
    private function longestStreak(int $userId): ?int
    {
        if (array_key_exists($userId, $this->runStreaks)) {
            return $this->runStreaks[$userId];
        }
        return $this->runStreaks[$userId] = $this->readLongestStreak($userId);
    }

    private function readLongestStreak(int $userId): ?int
    {
        $settings = new SettingsService($this->db);
        if (!$settings->fresh('module_streaks')) {
            return null;
        }
        $mode = (string)$settings->fresh('streak_qualifying_activity');
        $mask = StreakCategory::maskFor(isset(StreakCategory::MODES[$mode]) ? $mode : 'course_progress');
        $today = StreakCalculator::dayOf($this->now ?? new \DateTimeImmutable('now'), new \DateTimeZone(date_default_timezone_get()));
        $summary = (new StreakRepository($this->db))->summaries([$userId], $mask, $today)[$userId] ?? null;
        return $summary === null ? 0 : $summary->longest;
    }

    private function learningObjects(int $userId, ?string $scopeRef): int
    {
        $sql = 'SELECT COUNT(*) AS n FROM {lms_commontrack} t JOIN {lms_organization} o ON o.idOrg = t.idReference'
            . ($this->hasTenantColumn('lms_course') ? ' JOIN {lms_course} c ON c.idCourse = o.idCourse' . $this->lmsTenant('lms_course', 'c') : '')
            . ' WHERE t.idUser = :u AND t.status IN (:done) AND o.idCourse > 0';
        $params = ['u' => $userId, 'done' => \Plugin\Gamification\Infrastructure\SqlValue::stringList(['completed', 'passed'])];
        if ($scopeRef !== null && preg_match('/^type:([a-z]+)$/', $scopeRef, $m)) {
            $types = self::OBJECT_TYPES[$m[1]] ?? null;
            if ($types === null) {
                return 0;
            }
            $sql .= ' AND o.objectType IN (:types)';
            $params['types'] = \Plugin\Gamification\Infrastructure\SqlValue::stringList($types);
        }
        return $this->lms($sql, $params);
    }

    /** Distinct gamification quizzes with a completed, server-scored passing attempt (>= min %). */
    private function quizzesPassed(int $userId, ?int $min): int
    {
        $sql = 'SELECT COUNT(DISTINCT a.quiz_id) AS n FROM {quiz_attempts} a JOIN {quizzes} z ON z.id = a.quiz_id AND {tenant:z} WHERE {tenant:a} AND a.user_id = :u AND a.status = :s AND a.passed = 1';
        $params = ['u' => $userId, 's' => QuizRepository::COMPLETED];
        if ($min !== null) {
            $sql .= ' AND a.score_pct >= :min';
            $params['min'] = $min;
        }
        return (int)$this->db->scalar($sql, $params);
    }

    /**
     * Distinct Forma course tests passed by Forma's own rule (as the
     * test.passed adapter decides): score_status 'passed', or 'valid' with
     * score + bonus >= the test's point_required. With a minimum score, only
     * percentage tests (point_type 1) can show it: a points-based test's
     * percentage is not stored, so it does not count.
     */
    private function courseTestsPassed(int $userId, ?int $min): int
    {
        $sql = 'SELECT COUNT(DISTINCT tt.idTest) AS n FROM {lms_testtrack} tt JOIN {lms_test} t ON t.idTest = tt.idTest' . $this->lmsTenant('lms_test', 't')
            . ' WHERE tt.idUser = :u AND (tt.score_status = :passed OR (tt.score_status = :valid AND tt.score IS NOT NULL AND t.point_required IS NOT NULL AND tt.score + tt.bonus_score >= t.point_required))';
        $params = ['u' => $userId, 'passed' => 'passed', 'valid' => 'valid'];
        if ($min !== null) {
            $sql .= ' AND t.point_type = 1 AND tt.score IS NOT NULL AND tt.score + tt.bonus_score >= :min';
            $params['min'] = $min;
        }
        return $this->lms($sql, $params);
    }

    private function badges(int $userId, ?string $scopeRef): int
    {
        if ($scopeRef !== null && preg_match('/^badge:(\d{1,10})$/', $scopeRef, $m)) {
            // One badge: how many times the learner holds it (repeatable badges count each grant).
            return (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {user_badges} WHERE {tenant} AND user_id = :u AND badge_id = :b AND revoked_at IS NULL', ['u' => $userId, 'b' => (int)$m[1]]);
        }
        $sql = 'SELECT COUNT(DISTINCT ub.badge_id) AS n FROM {user_badges} ub JOIN {badges} b ON b.id = ub.badge_id AND {tenant:b} WHERE {tenant:ub} AND ub.user_id = :u AND ub.revoked_at IS NULL';
        $params = ['u' => $userId];
        if ($scopeRef !== null && str_starts_with($scopeRef, 'category:')) {
            $sql .= ' AND b.category = :c';
            $params['c'] = substr($scopeRef, 9);
        }
        return (int)$this->db->scalar($sql, $params);
    }

    /** 1 when the learner's current level (LevelService) is at or above the target level, else 0. */
    private function levelReached(int $userId, ?string $scopeRef): int
    {
        if ($scopeRef === null || !preg_match('/^level:(\d{1,10})$/', $scopeRef, $m)) {
            return 0;
        }
        $target = $this->db->selectOne('SELECT level_number FROM {levels} WHERE {tenant} AND id = :id', ['id' => (int)$m[1]]);
        if ($target === null) {
            return 0;
        }
        $balance = (int)($this->db->scalar('SELECT xp_total FROM {user_state} WHERE {tenant} AND user_id = :u', ['u' => $userId]) ?? 0);
        $current = ($this->levels ??= new LevelService($this->db))->levelFor($balance);
        return $current !== null && $current['level_number'] >= (int)$target['level_number'] ? 1 : 0;
    }

    /**
     * Course-Achievement Tenancy: where Forma's multitenancy has added its
     * tenant_id column to an LMS table, only this tenant's rows count - the
     * same predicate as core getTenantQuery() (= tenant on a Cloud tenant,
     * IS NULL on the main instance), as the Engagement report and the
     * course picker already apply. Without the column (an install without
     * Forma multitenancy) nothing is filtered. " AND <predicate>" or "".
     */
    private function lmsTenant(string $table, string $alias): string
    {
        return $this->hasTenantColumn($table) ? ' AND ' . $this->db->scope()->predicate($alias) : '';
    }

    private function hasTenantColumn(string $table): bool
    {
        return $this->tenantColumns[$table] ??= $this->db->columnExists($table, 'tenant_id');
    }

    private function lms(string $sql, array $params): int
    {
        return (int)($this->db->selectAcrossTenants($sql, $params)[0]['n'] ?? 0);
    }
}
