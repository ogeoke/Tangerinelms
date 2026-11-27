<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/lib.compliance.php';

/**
 * The arithmetic of Report > Learner engagement, Course effectiveness and Skills gap, kept apart from the model so it can
 * be tested without a database. The model runs the SQL (grouped, never row by row) and hands the counts to this class.
 * All dates are calendar days ('Y-m-d'): a day is never 86400 seconds long when the clocks change.
 */
class AnalyticsMath
{
    const PERIODS = [30, 60, 90, 180, 365];
    const DEFAULT_PERIOD = 90;

    /** a learner is "inactive" after this many days without a login */
    const INACTIVE_DAYS = 30;

    /** below this many enrolments a completion rate says too little to rank a course */
    const MIN_ENROLLED = 5;

    // ---- filters ------------------------------------------------------------------------------------------

    /**
     * @return int one of PERIODS
     */
    public static function period($value)
    {
        $value = (int) $value;

        return in_array($value, self::PERIODS, true) ? $value : self::DEFAULT_PERIOD;
    }

    /**
     * @param int $today start of today (timestamp)
     *
     * @return string Y-m-d, the first day of a period of $days days that ends today (today included)
     */
    public static function periodStart($days, $today)
    {
        return (new \DateTimeImmutable('@' . (int) $today))->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->modify('-' . max(0, (int) $days - 1) . ' days')->format('Y-m-d');
    }

    /**
     * A date from the database as Y-m-d, null for empty and zero dates.
     *
     * @param mixed $value 'Y-m-d', 'Y-m-d H:i:s', a DateTime or null
     */
    public static function cleanDate($value)
    {
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d');
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim((string) $value), $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $date = $m[1] . '-' . $m[2] . '-' . $m[3];

        return $date === '1900-01-01' ? null : $date;
    }

    /**
     * @return float percentage with one decimal, 0 when there is nothing to divide by
     */
    public static function rate($part, $whole)
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0;
    }

    // ---- engagement ---------------------------------------------------------------------------------------

    /**
     * Learners by how long ago they last logged in.
     *
     * @param array $dateCounts last login date ('Y-m-d', null/'' = never) => number of learners
     * @param int   $today      start of today (timestamp)
     *
     * @return array d7 (up to 7 days), d30 (8-30), d90 (31-90), older (more than 90), never
     */
    public static function loginBuckets(array $dateCounts, $today)
    {
        $buckets = ['d7' => 0, 'd30' => 0, 'd90' => 0, 'older' => 0, 'never' => 0];
        foreach ($dateCounts as $date => $count) {
            $date = self::cleanDate($date);
            if ($date === null) {
                $buckets['never'] += (int) $count;
                continue;
            }
            $days = ComplianceRules::daysBetween(strtotime($date), $today);
            if ($days <= 7) {
                $key = 'd7';
            } elseif ($days <= self::INACTIVE_DAYS) {
                $key = 'd30';
            } elseif ($days <= 90) {
                $key = 'd90';
            } else {
                $key = 'older';
            }
            $buckets[$key] += (int) $count;
        }

        return $buckets;
    }

    /**
     * @param array $buckets        loginBuckets()
     * @param int   $activeLearners learners with at least one learning session in the period
     * @param int   $seconds        total learning time of the period
     *
     * @return array active, inactive (no login for more than 30 days), never, avg_hours per active learner
     */
    public static function engagementSummary(array $buckets, $activeLearners, $seconds)
    {
        return [
            'active' => (int) $activeLearners,
            'inactive' => $buckets['d90'] + $buckets['older'],
            'never' => $buckets['never'],
            'avg_hours' => $activeLearners > 0 ? round(max(0, $seconds) / 3600 / $activeLearners, 1) : 0,
        ];
    }

    /**
     * Sessions per calendar week (weeks start on Monday), empty weeks included.
     *
     * @param array  $dayCounts 'Y-m-d' => sessions
     * @param string $from      first day of the period
     * @param string $to        last day of the period
     *
     * @return array Monday 'Y-m-d' => sessions
     */
    public static function sessionsPerWeek(array $dayCounts, $from, $to)
    {
        $weeks = [];
        $last = self::monday($to);
        for ($week = self::monday($from); $week <= $last; $week = (new \DateTimeImmutable($week))->modify('+7 days')->format('Y-m-d')) {
            $weeks[$week] = 0;
        }
        foreach ($dayCounts as $date => $count) {
            $date = self::cleanDate($date);
            if ($date !== null && $date >= $from && $date <= $to) {
                $weeks[self::monday($date)] += (int) $count;
            }
        }

        return $weeks;
    }

    /**
     * @return string the Monday of the week the date is in
     */
    public static function monday($date)
    {
        $d = new \DateTimeImmutable($date);

        return $d->modify('-' . ((int) $d->format('N') - 1) . ' days')->format('Y-m-d');
    }

    /**
     * @param array $dayCounts 'Y-m-d' => sessions
     *
     * @return array 7 numbers, Monday first
     */
    public static function weekdayTotals(array $dayCounts)
    {
        $totals = array_fill(0, 7, 0);
        foreach ($dayCounts as $date => $count) {
            if (($date = self::cleanDate($date)) !== null) {
                $totals[(int) (new \DateTimeImmutable($date))->format('N') - 1] += (int) $count;
            }
        }

        return $totals;
    }

    /**
     * @param array $hourCounts hour (0-23) => sessions
     *
     * @return array 24 numbers
     */
    public static function hourTotals(array $hourCounts)
    {
        $totals = array_fill(0, 24, 0);
        foreach ($hourCounts as $hour => $count) {
            if ($hour !== null && $hour !== '' && (int) $hour >= 0 && (int) $hour <= 23) {
                $totals[(int) $hour] += (int) $count;
            }
        }

        return $totals;
    }

    /**
     * The later of two dates (last login, last learning session), null when both are missing.
     */
    public static function lastActivity($lastLogin, $lastSession)
    {
        $dates = array_filter([self::cleanDate($lastLogin), self::cleanDate($lastSession)]);

        return empty($dates) ? null : max($dates);
    }

    /**
     * Learners with overdue courses who have not been active for a while, longest overdue first.
     *
     * @param array $overdue      overdue enrolment rows (AnalyticsAlms) (idUser, userid, name, course, days_overdue, state)
     * @param array $lastActivity idUser => 'Y-m-d' or null (never)
     * @param int   $today        start of today (timestamp)
     *
     * @return array rows: idUser, userid, name, courses (number overdue), max_days_overdue, last_activity, idle_days (null = never active)
     */
    public static function overdueIdleLearners(array $overdue, array $lastActivity, $today, $idleDays = self::INACTIVE_DAYS)
    {
        $learners = [];
        foreach ($overdue as $row) {
            if ($row['state'] !== ComplianceRules::STATE_OVERDUE) {
                continue;
            }
            $id = $row['idUser'];
            if (!isset($learners[$id])) {
                $last = self::cleanDate($lastActivity[$id] ?? null);
                $idle = $last === null ? null : ComplianceRules::daysBetween(strtotime($last), $today);
                $learners[$id] = ['idUser' => $id, 'userid' => $row['userid'], 'name' => $row['name'], 'courses' => 0,
                    'max_days_overdue' => 0, 'last_activity' => $last, 'idle_days' => $idle];
            }
            ++$learners[$id]['courses'];
            $learners[$id]['max_days_overdue'] = max($learners[$id]['max_days_overdue'], (int) $row['days_overdue']);
        }

        $learners = array_filter($learners, function ($l) use ($idleDays) {
            return $l['idle_days'] === null || $l['idle_days'] > $idleDays;
        });
        usort($learners, function ($a, $b) {
            return [$b['max_days_overdue'], $a['name']] <=> [$a['max_days_overdue'], $b['name']];
        });

        return $learners;
    }

    // ---- course effectiveness -----------------------------------------------------------------------------

    /**
     * Total and number of enrolments for the days between enrolment and completion.
     *
     * @param array $pairs [enrolled 'Y-m-d', completed 'Y-m-d', number of enrolments] per distinct pair of dates
     *
     * @return array sum of days, number of enrolments counted (a completion before the enrolment is bad data and is left out)
     */
    public static function daysToComplete(array $pairs)
    {
        $sum = 0;
        $n = 0;
        foreach ($pairs as $pair) {
            $from = self::cleanDate($pair[0]);
            $to = self::cleanDate($pair[1]);
            if ($from === null || $to === null) {
                continue;
            }
            $days = ComplianceRules::daysBetween(strtotime($from), strtotime($to));
            if ($days < 0) {
                continue;
            }
            $sum += $days * (int) $pair[2];
            $n += (int) $pair[2];
        }

        return [$sum, $n];
    }

    /**
     * Test results per course from ReportStats::tests().
     *
     * @param array $tests "user_course" => scores, attempts, passed, failed
     *
     * @return array idCourse => passed, failed, attempts, learners (who sat a test)
     */
    public static function testsByCourse(array $tests)
    {
        $courses = [];
        foreach ($tests as $key => $t) {
            $idCourse = (int) substr($key, strrpos($key, '_') + 1);
            if (!isset($courses[$idCourse])) {
                $courses[$idCourse] = ['passed' => 0, 'failed' => 0, 'attempts' => 0, 'learners' => 0];
            }
            $courses[$idCourse]['passed'] += $t['passed'];
            $courses[$idCourse]['failed'] += $t['failed'];
            $courses[$idCourse]['attempts'] += $t['attempts'];
            if ($t['attempts'] > 0 || $t['passed'] + $t['failed'] > 0) {
                ++$courses[$idCourse]['learners'];
            }
        }

        return $courses;
    }

    /**
     * The figures of one course.
     *
     * @param array $c enrolled, started, completed, score_sum, score_n, days_sum, days_n, certificates and optionally
     *                 tests (passed, failed, attempts, learners)
     *
     * @return array the same counts plus start_rate, completion_rate, avg_days, avg_score, test_pass_rate, attempts, attempts_per_learner
     *               (null where there is nothing to average)
     */
    public static function courseMetrics(array $c)
    {
        $tests = $c['tests'] ?? ['passed' => 0, 'failed' => 0, 'attempts' => 0, 'learners' => 0];
        $graded = $tests['passed'] + $tests['failed'];

        return [
            'enrolled' => (int) $c['enrolled'],
            'started' => (int) $c['started'],
            'completed' => (int) $c['completed'],
            'start_rate' => self::rate($c['started'], $c['enrolled']),
            'completion_rate' => self::rate($c['completed'], $c['enrolled']),
            'avg_days' => $c['days_n'] > 0 ? round($c['days_sum'] / $c['days_n'], 1) : null,
            'avg_score' => $c['score_n'] > 0 ? round($c['score_sum'] / $c['score_n'], 1) : null,
            'test_pass_rate' => $graded > 0 ? self::rate($tests['passed'], $graded) : null,
            'attempts' => (int) $tests['attempts'],
            'attempts_per_learner' => $tests['learners'] > 0 ? round($tests['attempts'] / $tests['learners'], 1) : null,
            'certificates' => (int) $c['certificates'],
        ];
    }

    /**
     * Courses that need attention first: lowest completion rate on top. A course with fewer than MIN_ENROLLED
     * enrolments goes after the others, since its rate says little.
     *
     * @param array $rows rows with enrolled, completion_rate and name
     */
    public static function sortNeedsAttention(array $rows)
    {
        usort($rows, function ($a, $b) {
            $aSmall = $a['enrolled'] < self::MIN_ENROLLED;
            $bSmall = $b['enrolled'] < self::MIN_ENROLLED;
            if ($aSmall !== $bSmall) {
                return $aSmall <=> $bSmall;
            }
            if ($aSmall) {
                return [$b['enrolled'], $a['name']] <=> [$a['enrolled'], $b['name']];
            }

            return [$a['completion_rate'], $b['enrolled'], $a['name']] <=> [$b['completion_rate'], $a['enrolled'], $b['name']];
        });

        return $rows;
    }

    /**
     * The courses with the lowest completion rate, for the bar chart; courses with too few enrolments only when there is
     * no other.
     *
     * @param array $sorted rows already ordered by sortNeedsAttention()
     */
    public static function lowestCompletion(array $sorted, $limit = 10)
    {
        $reliable = array_values(array_filter($sorted, function ($r) {
            return $r['enrolled'] >= self::MIN_ENROLLED;
        }));
        $rows = !empty($reliable) ? $reliable : array_values(array_filter($sorted, function ($r) {
            return $r['enrolled'] > 0;
        }));

        return array_slice($rows, 0, $limit);
    }

    /**
     * @param array $rows rows with enrolled, started, completed
     *
     * @return array enrolled, started, completed, start_rate, completion_rate over all the rows
     */
    public static function funnel(array $rows)
    {
        $f = ['enrolled' => 0, 'started' => 0, 'completed' => 0];
        foreach ($rows as $r) {
            $f['enrolled'] += $r['enrolled'];
            $f['started'] += $r['started'];
            $f['completed'] += $r['completed'];
        }
        $f['start_rate'] = self::rate($f['started'], $f['enrolled']);
        $f['completion_rate'] = self::rate($f['completed'], $f['enrolled']);

        return $f;
    }

    // ---- skills gap ---------------------------------------------------------------------------------------

    private static $stopWords = ['a', 'an', 'and', 'the', 'of', 'for', 'in', 'to', 'with', 'on', 'at', 'by', 'or', 'is', 'are', 'your', 'our', 'you'];

    /**
     * The words of a skill name or course text: lower case, letters, digits, + and # kept (C++, C#), no filler words,
     * a plural "s" removed ("projects" = "project"). One-letter words are dropped unless the skill is that one letter ("R").
     *
     * @return array unique words
     */
    public static function tokens($text)
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8');
        $words = preg_split('/[^\p{L}\p{N}+#]+/u', mb_strtolower($text, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_unique(array_map(function ($w) {
            return mb_strlen($w, 'UTF-8') > 3 && substr($w, -1) === 's' && substr($w, -2) !== 'ss' ? mb_substr($w, 0, -1, 'UTF-8') : $w;
        }, $words));

        $kept = array_values(array_diff($words, self::$stopWords));
        if (count($kept) > 1) {
            $kept = array_values(array_filter($kept, function ($w) {
                return mb_strlen($w, 'UTF-8') > 1;
            }));
        }

        return $kept;
    }

    /**
     * Course text -> course ids, for matching skills.
     *
     * @param array $courses idCourse => text (name and description)
     *
     * @return array word => [idCourse => true]
     */
    public static function courseIndex(array $courses)
    {
        $index = [];
        foreach ($courses as $id => $text) {
            foreach (self::tokens($text) as $word) {
                $index[$word][(int) $id] = true;
            }
        }

        return $index;
    }

    /**
     * Courses whose text has every word of the skill (any order).
     *
     * @return array course ids
     */
    public static function matchingCourses(array $skillTokens, array $index)
    {
        if (empty($skillTokens)) {
            return [];
        }
        $ids = null;
        foreach ($skillTokens as $word) {
            if (!isset($index[$word])) {
                return [];
            }
            $ids = $ids === null ? $index[$word] : array_intersect_key($ids, $index[$word]);
            if (empty($ids)) {
                return [];
            }
        }

        return array_keys($ids);
    }

    /**
     * Skills of the learners against the catalogue.
     *
     * @param array $rows    one per skill spelling, level and wish: skill_name, skill_level, want (0/1), n (learners)
     * @param array $courses idCourse => text (name and description) of the catalogue
     *
     * @return array rows: skill, wanted (learners who want to develop it), have (learners who have it), levels (level => learners),
     *               courses (number of matching courses), no_course; most wanted first, skills without a course before the others.
     *               Learners are counted per spelling: a learner who wrote the same skill two ways counts twice.
     */
    public static function skillsGap(array $rows, array $courses)
    {
        $index = self::courseIndex($courses);
        $skills = [];
        foreach ($rows as $r) {
            $name = trim((string) $r['skill_name']);
            $tokens = self::tokens($name);
            sort($tokens);
            $key = empty($tokens) ? mb_strtolower($name, 'UTF-8') : implode(' ', $tokens);
            if ($key === '') {
                continue;
            }
            if (!isset($skills[$key])) {
                $skills[$key] = ['tokens' => $tokens, 'spellings' => [], 'wanted' => 0, 'have' => 0, 'levels' => []];
            }
            $s = &$skills[$key];
            $n = (int) $r['n'];
            $level = mb_strtolower(trim((string) $r['skill_level']), 'UTF-8');
            $s['spellings'][$name] = ($s['spellings'][$name] ?? 0) + $n;
            $s['have'] += $n;
            $s['levels'][$level] = ($s['levels'][$level] ?? 0) + $n;
            if ((int) $r['want'] === 1) {
                $s['wanted'] += $n;
            }
            unset($s);
        }

        $out = [];
        foreach ($skills as $s) {
            // shown as the spelling most learners used
            uksort($s['spellings'], function ($a, $b) use ($s) {
                return [$s['spellings'][$b], $a] <=> [$s['spellings'][$a], $b];
            });
            $matches = count(self::matchingCourses($s['tokens'], $index));
            $out[] = ['skill' => (string) key($s['spellings']), 'wanted' => $s['wanted'], 'have' => $s['have'],
                'levels' => $s['levels'], 'courses' => $matches, 'no_course' => $matches === 0];
        }

        usort($out, function ($a, $b) {
            return [$b['wanted'], $a['courses'], $b['have'], $a['skill']] <=> [$a['wanted'], $b['courses'], $a['have'], $b['skill']];
        });

        return $out;
    }

    /**
     * @param array $levels level => learners
     *
     * @return string "Beginner: 3, Expert: 1"
     */
    public static function levelsText(array $levels)
    {
        $parts = [];
        foreach ($levels as $level => $count) {
            $parts[] = mb_strtoupper(mb_substr($level, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($level, 1, null, 'UTF-8') . ': ' . $count;
        }

        return implode(', ', $parts);
    }

    // ---- export -------------------------------------------------------------------------------------------

    /**
     * Stops a spreadsheet from running a text cell as a formula (skill names come from learners' CVs).
     */
    public static function safeCell($value)
    {
        if (is_string($value) && $value !== '' && !is_numeric($value) && strpos("=+-@\t\r", $value[0]) !== false) {
            return "'" . $value;
        }

        return $value;
    }

    public static function toCsv(array $head, array $lines)
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_map([self::class, 'safeCell'], $head), ',', '"', '');
        foreach ($lines as $line) {
            fputcsv($out, array_map([self::class, 'safeCell'], $line), ',', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    public static function toHtmlTable($title, array $head, array $lines)
    {
        $e = function ($v) {
            return htmlspecialchars((string) self::safeCell($v), ENT_QUOTES, 'UTF-8');
        };
        $html = '<table><tr><td>' . $e($title) . ' - ' . date('Y-m-d H:i') . '</td></tr></table>'
            . '<table><thead><tr>';
        foreach ($head as $h) {
            $html .= '<th>' . $e($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($lines as $line) {
            $html .= '<tr>';
            foreach ($line as $v) {
                $html .= '<td>' . $e($v) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table>';
    }
}
