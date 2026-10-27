<?php

namespace Plugin\Gamification\Streaks;

use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Streak Tracking S5: the effective current streak as an SQL expression on
 * the cached summary (a tenant-scoped user_state alias), so sortable,
 * exportable lists (reports) can filter, sort and page in the database:
 *
 *   the stored run while its last qualifying day is today or yesterday
 *   (the grace rule, LMS-timezone calendar days), else 0
 *
 * - exactly StreakSummary::current($today). A learner without a state row
 * (the LEFT JOIN gives NULLs) is 0. Only valid while the tenant's cached
 * summaries are current (StreakSummaryStatus::isCurrent): callers check
 * that first. Pure string building, no I/O.
 */
final class StreakSql
{
    /**
     * @return array{0: string, 1: array<string, SqlValue>} expression and its parameters (named $prefix . y / t)
     */
    public static function effective(string $alias, string $prefix, string $today): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,20}$/', $alias) || !preg_match('/^[a-z][a-z0-9]{0,10}$/', $prefix)) {
            throw new \InvalidArgumentException('Invalid streak SQL alias or prefix.');
        }
        $today = StreakCalculator::date($today);
        return [
            'CASE WHEN ' . $alias . '.last_activity_date >= :' . $prefix . 'y AND ' . $alias . '.last_activity_date <= :' . $prefix . 't THEN ' . $alias . '.current_streak ELSE 0 END',
            [$prefix . 'y' => SqlValue::date(StreakCalculator::previousDay($today)), $prefix . 't' => SqlValue::date($today)],
        ];
    }

    /** The longest streak (0 without a state row). */
    public static function longest(string $alias): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,20}$/', $alias)) {
            throw new \InvalidArgumentException('Invalid streak SQL alias.');
        }
        return 'COALESCE(' . $alias . '.longest_streak, 0)';
    }
}
