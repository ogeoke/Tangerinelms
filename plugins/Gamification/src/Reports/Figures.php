<?php

namespace Plugin\Gamification\Reports;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Repositories\DatabaseClock;
use Plugin\Gamification\Repositories\QuizRepository;

/**
 * Set-based per-learner figures shared by the report providers (M9B1 /
 * M9B2): each is a grouped derived table (user_id, n) of ONE domain source,
 * every table carrying its own tenant predicate - the row AND the object it
 * references (challenge, quiz, poll, badge, achievement, course) - joined to the learner rows
 * by the caller. One definition per figure, so Learner Summary and
 * Engagement count the same things the same way.
 *
 *   challengesCompleted  challenge_participants.completed_at in the range (LMS-local)
 *   quizzesPassed        distinct quizzes with a completed, passed attempt submitted in the range
 *   namedPolls           responses to NAMED polls submitted in the range - anonymous-poll
 *                        participation is never attributed to a learner
 *   badgesAwarded        badge grants awarded in the range, revoked ones included (historical)
 *   achievementsUnlocked achievement unlocks in the range, revoked ones included (historical)
 *   netXp                SUM(applied_amount) of every ledger row created in the range
 *                        (database clock): awards, manual awards, deductions, reversals
 *   coursesCompleted     Tangerine365 enrolments completed (status _CUS_END = 2) with date_complete
 *                        in the range (database clock), course of this tenant
 *
 * $only (export chunks) limits a table to those learners.
 */
final class Figures
{
    /** Tangerine365's "completed" course-user status (appLms/lib/lib.subscribe.php _CUS_END). */
    public const COURSE_COMPLETED = 2;

    /** @return array{0: string, 1: array} */
    public static function challengesCompleted(string $p, ReportRange $range, ?array $only): array
    {
        return ['(SELECT cp.user_id AS user_id, COUNT(*) AS n FROM {challenge_participants} cp JOIN {challenges} cc ON cc.id = cp.challenge_id AND {tenant:cc} WHERE {tenant:cp} AND cp.completed_at >= :' . $p . 'f AND cp.completed_at < :' . $p . 't'
            . self::only('cp', $p, $only) . ' GROUP BY cp.user_id)', self::local($p, $range) + self::onlyParams($p, $only)];
    }

    /** @return array{0: string, 1: array} */
    public static function quizzesPassed(string $p, ReportRange $range, ?array $only): array
    {
        return ['(SELECT qa.user_id AS user_id, COUNT(DISTINCT qa.quiz_id) AS n FROM {quiz_attempts} qa JOIN {quizzes} qz ON qz.id = qa.quiz_id AND {tenant:qz} WHERE {tenant:qa} AND qa.status = :' . $p . 'done AND qa.passed = :' . $p . 'yes'
            . ' AND qa.submitted_at >= :' . $p . 'f AND qa.submitted_at < :' . $p . 't' . self::only('qa', $p, $only) . ' GROUP BY qa.user_id)',
            self::local($p, $range) + [$p . 'done' => QuizRepository::COMPLETED, $p . 'yes' => 1] + self::onlyParams($p, $only)];
    }

    /** @return array{0: string, 1: array} */
    public static function namedPolls(string $p, ReportRange $range, ?array $only): array
    {
        return ['(SELECT pr.user_id AS user_id, COUNT(*) AS n FROM {poll_responses} pr JOIN {polls} pl ON pl.id = pr.poll_id AND {tenant:pl}'
            . ' WHERE {tenant:pr} AND pl.is_anonymous = :' . $p . 'named AND pr.submitted_at >= :' . $p . 'f AND pr.submitted_at < :' . $p . 't'
            . self::only('pr', $p, $only) . ' GROUP BY pr.user_id)', self::local($p, $range) + [$p . 'named' => 0] + self::onlyParams($p, $only)];
    }

    /** @return array{0: string, 1: array} */
    public static function badgesAwarded(string $p, ReportRange $range, ?array $only): array
    {
        return ['(SELECT ub.user_id AS user_id, COUNT(*) AS n FROM {user_badges} ub JOIN {badges} bb ON bb.id = ub.badge_id AND {tenant:bb} WHERE {tenant:ub} AND ub.awarded_at >= :' . $p . 'f AND ub.awarded_at < :' . $p . 't'
            . self::only('ub', $p, $only) . ' GROUP BY ub.user_id)', self::local($p, $range) + self::onlyParams($p, $only)];
    }

    /** @return array{0: string, 1: array} */
    public static function achievementsUnlocked(string $p, ReportRange $range, ?array $only): array
    {
        return ['(SELECT ua.user_id AS user_id, COUNT(*) AS n FROM {user_achievements} ua JOIN {achievements} aa ON aa.id = ua.achievement_id AND {tenant:aa} WHERE {tenant:ua} AND ua.unlocked_at IS NOT NULL AND ua.unlocked_at >= :' . $p . 'f AND ua.unlocked_at < :' . $p . 't'
            . self::only('ua', $p, $only) . ' GROUP BY ua.user_id)', self::local($p, $range) + self::onlyParams($p, $only)];
    }

    /** @return array{0: string, 1: array} */
    public static function netXp(Db $db, string $p, ReportRange $range, ?array $only): array
    {
        return ['(SELECT xl.user_id AS user_id, SUM(xl.applied_amount) AS n FROM {xp_ledger} xl WHERE {tenant:xl} AND xl.created_at >= :' . $p . 'f AND xl.created_at < :' . $p . 't'
            . self::only('xl', $p, $only) . ' GROUP BY xl.user_id)', self::database($db, $p, $range) + self::onlyParams($p, $only)];
    }

    /**
     * Tangerine365 course completions. The enrolment has no tenant column: the
     * learner's tenant is the caller's (core_user, as the directory), and
     * the course must be this tenant's where Tangerine365 has a course tenant
     * column (core getTenantQuery('learning_course'): tenant_id = tenant,
     * the main instance tenant_id IS NULL). One enrolment row per (learner,
     * course), so a course counts once.
     *
     * @return array{0: string, 1: array}
     */
    public static function coursesCompleted(Db $db, string $p, ReportRange $range, ?array $only, bool $courseTenantColumn): array
    {
        return ['(SELECT cu.idUser AS user_id, COUNT(*) AS n FROM {lms_courseuser} cu JOIN {lms_course} lc ON lc.idCourse = cu.idCourse'
            . ($courseTenantColumn ? ' AND ' . $db->scope()->predicate('lc') : '')
            . ' WHERE cu.status = :' . $p . 'done AND cu.date_complete >= :' . $p . 'f AND cu.date_complete < :' . $p . 't'
            . ($only === null ? '' : ' AND cu.idUser IN (:' . $p . 'ids)') . ' GROUP BY cu.idUser)',
            self::database($db, $p, $range) + [$p . 'done' => self::COURSE_COMPLETED] + self::onlyParams($p, $only)];
    }

    /**
     * The XP actually paid for a domain item, net of reversals: the ledger
     * rows RewardEngine wrote for it - source_type $source, source_ref
     * "<source>:<id>" (the item's deterministic reward identity; a reversal
     * copies both) - per learner and item. Not the item's configured reward.
     * $window limits the rows to those created in the range (database clock).
     *
     * @return array{0: string, 1: array} '(SELECT user_id, ref, xp ...)'
     */
    public static function paidReward(Db $db, string $p, string $source, ?ReportRange $window): array
    {
        return ['(SELECT rx.user_id AS user_id, rx.source_ref AS ref, SUM(rx.applied_amount) AS xp FROM {xp_ledger} rx WHERE {tenant:rx} AND rx.source_type = :' . $p . 'src'
            . ' AND rx.entry_type IN (:' . $p . 'types)' . ($window === null ? '' : ' AND rx.created_at >= :' . $p . 'f AND rx.created_at < :' . $p . 't')
            . ' GROUP BY rx.user_id, rx.source_ref)',
            [$p . 'src' => $source, $p . 'types' => SqlValue::stringList(['award', 'reversal'])] + ($window === null ? [] : self::database($db, $p, $window))];
    }

    private static function only(string $alias, string $p, ?array $only): string
    {
        return $only === null ? '' : ' AND ' . $alias . '.user_id IN (:' . $p . 'ids)';
    }

    private static function onlyParams(string $p, ?array $only): array
    {
        return $only === null ? [] : [$p . 'ids' => SqlValue::intList($only === [] ? [0] : $only)];
    }

    /** LMS-local bounds (PHP-written columns). */
    private static function local(string $p, ReportRange $range): array
    {
        return [$p . 'f' => SqlValue::dateTime($range->from), $p . 't' => SqlValue::dateTime($range->to)];
    }

    /** Database-clock bounds (ledger created_at, Tangerine365 NOW() columns). */
    private static function database(Db $db, string $p, ReportRange $range): array
    {
        $clock = new DatabaseClock($db);
        return [$p . 'f' => SqlValue::dateTime($clock->toDatabase($range->from)), $p . 't' => SqlValue::dateTime($clock->toDatabase($range->to))];
    }
}
