<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Read-only learner figures for the 1Gov learner screens (dashboard overview, course cards).
 * Only called on 1Gov; every query reads existing tables and is bounded by the learner.
 */
class OneGovLearner
{
    /** courseuser.status: 0 subscribed, 1 in progress, 2 completed, 4 suspended (excluded, as in My Courses). */
    public static function overview(int $idUser): array
    {
        $byStatus = [0 => 0, 1 => 0, 2 => 0];
        $re = sql_query('SELECT status, COUNT(*) FROM %lms_courseuser WHERE idUser = ' . $idUser . ' AND waiting = 0 AND status <> 4 GROUP BY status');
        while ($re && ([$status, $count] = sql_fetch_row($re))) {
            $byStatus[(int) $status] = ($byStatus[(int) $status] ?? 0) + (int) $count;
        }

        [$certificates] = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_certificate_assign WHERE id_user = ' . $idUser)) ?: [0];

        return [
            'totalCourses' => array_sum($byStatus),
            'inProgress' => $byStatus[1],
            'completed' => $byStatus[2],
            'certificates' => (int) $certificates,
            // the same source as the dashboard's Hours Spent chart, so the two agree
            'secondsThisWeek' => (int) (getWeeklyTimeChartData($idUser)['total_seconds'] ?? 0),
        ];
    }

    /** Time spent and last visit per course (tracksession), for the given courses only: [idCourse => ['seconds' => int, 'last' => ?string]]. */
    public static function activityPerCourse(int $idUser, array $courseIds): array
    {
        $ids = array_filter(array_map('intval', $courseIds));
        if ($ids === []) {
            return [];
        }
        $out = [];
        $re = sql_query('SELECT idCourse, SUM(' . sql_gettime_difference('enterTime', 'lastTime') . '), MAX(lastTime) FROM %lms_tracksession'
            . ' WHERE idUser = ' . $idUser . ' AND idCourse IN (' . implode(',', $ids) . ') GROUP BY idCourse');
        while ($re && ([$idCourse, $seconds, $last] = sql_fetch_row($re))) {
            $out[(int) $idCourse] = ['seconds' => max(0, (int) $seconds), 'last' => $last ?: null];
        }

        return $out;
    }

    /** "0h 19m", as on the 1Gov designs. */
    public static function duration(int $seconds): string
    {
        return intdiv($seconds, 3600) . 'h ' . intdiv($seconds % 3600, 60) . 'm';
    }

    /** Category name (last segment of the category path) per id, for course chips: [idCategory => name]. */
    public static function categoryNames(array $categoryIds): array
    {
        $ids = array_filter(array_map('intval', $categoryIds));
        if (!$ids) {
            return [];
        }
        $names = [];
        $re = sql_query('SELECT idCategory, path FROM %lms_category WHERE idCategory IN (' . implode(',', array_unique($ids)) . ')');
        while ($re && ([$id, $path] = sql_fetch_row($re))) {
            $name = trim(strrchr('/' . $path, '/'), "/ \t");
            if ($name !== '' && $name !== 'root') { // the tree root has no meaningful name
                $names[(int) $id] = $name;
            }
        }

        return $names;
    }
}
