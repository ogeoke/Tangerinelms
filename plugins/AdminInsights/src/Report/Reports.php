<?php

namespace Plugin\AdminInsights\Report;

use Plugin\AdminInsights\Scope\Scope;
use Plugin\KnowledgeAssistant\Core\Support\Text;

/**
 * The ready-made reports. Each one is a fixed, read-only query written here, never made up from a question; the question only
 * chooses the report and its options (see Catalogue). Every query carries the administrator's scope: their learners, their
 * courses and their tenant. The reply is a table with a plain-words summary and an account of how it was worked out.
 */
class Reports
{
    use ExtraReports;

    /** most enrolments looked at to find the overdue or due soon ones, and most courses in a report that adds up per course */
    public const SCAN_CAP = 20000;
    public const GROUP_CAP = 5000;

    private const ENROLMENTS = ' FROM %lms_courseuser cu JOIN %lms_course c ON c.idCourse = cu.idCourse JOIN %adm_user u ON u.idst = cu.idUser';

    private $scope;

    public function __construct(Scope $scope)
    {
        $this->scope = $scope;
    }

    /**
     * @param array  $params from Catalogue::params
     * @param string $today  Y-m-d
     *
     * @return array report, title, summary, how, columns, rows (at most $maxRows), total, truncated, notes
     */
    public function run(string $report, array $params, string $today, int $maxRows): array
    {
        $maxRows = max(1, $maxRows);
        switch ($report) {
            case 'overdue':
                return $this->due($report, $params, $today, $maxRows, true);
            case 'due_soon':
                return $this->due($report, $params, $today, $maxRows, false);
            case 'not_started':
                return $this->notStarted($params, $today, $maxRows);
            case 'expiring':
                return $this->expiring($params, $today, $maxRows);
            case 'inactive':
                return $this->inactive($params, $today, $maxRows);
            case 'never_logged_in':
                return $this->neverLoggedIn($maxRows);
            case 'completions':
                return $this->perCourse($report, 'cu.date_complete', 'cu.status = 2', 'Completed', $params, $today, $maxRows);
            case 'enrolments':
                return $this->perCourse($report, 'cu.date_inscr', '1 = 1', 'Enrolled', $params, $today, $maxRows);
            case 'completion_rate':
                return $this->completionRate($params, $maxRows);
            case 'learner_progress':
                return $this->learnerProgress($params, $maxRows);
            case 'long_in_progress':
                return $this->longInProgress($params, $today, $maxRows);
            case 'new_learners':
                return $this->newLearners($params, $today, $maxRows);
            case 'active_learners':
                return $this->activeLearners($params, $today, $maxRows);
            case 'unused_courses':
                return $this->unusedCourses($maxRows);
            case 'test_results':
                return $this->testResults($params, $maxRows);
            case 'question_difficulty':
                return $this->questionDifficulty($params, $maxRows);
            case 'certificates_issued':
                return $this->certificatesIssued($params, $today, $maxRows);
            case 'no_certificate':
                return $this->noCertificate($params, $maxRows);
            case 'group_progress':
                return $this->groupProgress($params, $maxRows);
        }
        throw new \InvalidArgumentException('That report does not exist.');
    }

    // ---------------------------------------------------------------- overdue and due soon

    private function due(string $report, array $params, string $today, int $maxRows, bool $overdue): array
    {
        $scan = $this->rows('SELECT cu.idUser, u.userid, u.firstname, u.lastname, c.idCourse, c.code, c.name, cu.status, cu.date_first_access, cu.date_expire_validity, c.date_end, c.valid_time'
            . self::ENROLMENTS . $this->enrolmentWhere($params)
            . ' AND cu.status IN (0, 1) AND (cu.date_expire_validity IS NOT NULL OR c.date_end IS NOT NULL OR (c.valid_time > 0 AND cu.date_first_access IS NOT NULL))'
            . $this->dueWindow($today, (int)$params['days'], $overdue)
            . ' ORDER BY c.name, u.lastname, u.firstname, cu.idUser' . sql_get_limit(self::SCAN_CAP + 1, 0, true));
        $notes = [];
        if (count($scan) > self::SCAN_CAP) {
            array_pop($scan);
            $notes[] = $this->say('Only the first {n} enrolments were checked. Choose a course to narrow it down.', ['{n}' => self::SCAN_CAP]);
        }
        $found = [];
        $learnersSeen = [];
        $coursesSeen = [];
        foreach ($scan as $row) {
            // a completed enrolment is never overdue or due soon (the query leaves them out already)
            $due = (int)$row['status'] >= 2 ? null : Compliance::dueDate($row);
            if ($due === null) {
                continue;
            }
            $left = Compliance::daysBetween($today, $due);
            if ($overdue ? ($left < 0 && -$left >= (int)$params['days']) : ($left >= 0 && $left <= (int)$params['days'])) {
                // the learner's name is worked out once, here, not each time the list is compared with itself
                $found[] = ['row' => $row, 'due' => $due, 'left' => $left, 'name' => $this->learner($row)];
                $learnersSeen[$row['idUser']] = true;
                $coursesSeen[$row['idCourse']] = true;
            }
        }
        // the most overdue first, or the soonest due first: both are the smallest number of days left first
        usort($found, static function (array $a, array $b): int {
            return [$a['left'], $a['name']] <=> [$b['left'], $b['name']];
        });
        // only the rows that are shown are written out; the summary counts all of them
        $rows = [];
        foreach (array_slice($found, 0, $maxRows) as $one) {
            $rows[] = [$one['name'], $this->course($one['row']), $one['due'], (string)($overdue ? -$one['left'] : $one['left']), (int)$one['row']['status'] === 1 ? $this->say('In progress') : $this->say('Not started')];
        }
        $learners = count($learnersSeen);
        $courses = count($coursesSeen);
        $days = (int)$params['days'];
        $summary = $found
            ? $this->say('{enrolments} {state}: {learners} in {courses}.', [
                '{enrolments}' => count($found) === 1 ? $this->say('1 enrolment is') : $this->say('{n} enrolments are', ['{n}' => count($found)]),
                '{state}' => $overdue ? $this->say('overdue') : $this->say('due within {days} days', ['{days}' => $days]),
                '{learners}' => $learners === 1 ? $this->say('1 learner') : $this->say('{n} learners', ['{n}' => $learners]),
                '{courses}' => $courses === 1 ? $this->say('1 course') : $this->say('{n} courses', ['{n}' => $courses]),
            ])
            : ($overdue ? $this->say('Nobody is overdue.') : $this->say('Nobody is due within {days} days.', ['{days}' => $days]));

        return $this->result($report, $overdue ? 'Overdue learners' : 'Due soon', $summary,
            ($overdue ? ($days > 0 ? $this->say('Enrolments that are not completed and whose due date has passed by at least {days} days.', ['{days}' => $days]) : $this->say('Enrolments that are not completed and whose due date has passed.')) : $this->say('Enrolments that are not completed and are due within {days} days.', ['{days}' => $days]))
            . ' ' . $this->say('The due date is the earliest of the enrolment expiry date, the course end date, and the first access plus the course\'s days to complete; a course with none of these has no due date.') . $this->courseSentence($params),
            array_map([$this, 'say'], $overdue ? ['Learner', 'Course', 'Due date', 'Days overdue', 'Progress'] : ['Learner', 'Course', 'Due date', 'Days left', 'Progress']),
            $rows, count($found), $maxRows, $notes);
    }

    /**
     * The part of the due date rule the database can decide, so that only the enrolments that can be in the answer are read (a site with many
     * enrolments would otherwise hit the scan limit, and the limit is taken in course order, so overdue learners in later courses were not
     * seen). The due date is the earliest of up to three dates, so:
     *   - overdue by at least N days: at least one of the dates is on or before (today - max(N, 1)) days
     *   - due within N days: none of the dates is before today, and at least one is on or before (today + N) days
     * A date of the year 1970 or earlier, or the zero date, is not a date (Compliance::date), so it is left out of both tests (and a missing date
     * is never a "NULL" that could make a whole condition unknown: each date is first asked whether it exists). The rule is
     * still applied to every row that comes back (Compliance::dueDate), so this can only narrow the rows, never change an answer.
     */
    private function dueWindow(string $today, int $days, bool $overdue): string
    {
        $days = max(0, $days);
        $day = new \DateTimeImmutable($today);
        $real = "'1971-01-01 00:00:00'";
        // the three dates of the rule, as [column that holds it, expression for its value, condition for it to exist]
        $dates = [
            ['cu.date_expire_validity', 'cu.date_expire_validity', '(cu.date_expire_validity IS NOT NULL AND cu.date_expire_validity >= ' . $real . ')'],
            ['c.date_end', 'c.date_end', '(c.date_end IS NOT NULL AND c.date_end >= ' . $real . ')'],
            ['first access', $this->dateAdd('cu.date_first_access', 'c.valid_time'), '(COALESCE(c.valid_time, 0) > 0 AND cu.date_first_access IS NOT NULL AND cu.date_first_access >= ' . $real . ')'],
        ];
        if ($overdue) {
            $bound = "'" . $day->modify('-' . (max($days, 1) - 1) . ' days')->format('Y-m-d') . " 00:00:00'";
            $any = [];
            foreach ($dates as [$name, $value, $exists]) {
                $any[] = '(' . $exists . ' AND ' . $value . ' < ' . $bound . ')';
            }

            return ' AND (' . implode(' OR ', $any) . ')';
        }
        $from = "'" . $day->format('Y-m-d') . " 00:00:00'";
        $upTo = "'" . $day->modify('+' . ($days + 1) . ' days')->format('Y-m-d') . " 00:00:00'";
        $none = [];
        $any = [];
        foreach ($dates as [$name, $value, $exists]) {
            $none[] = '(NOT ' . $exists . ' OR ' . $value . ' >= ' . $from . ')';
            $any[] = '(' . $exists . ' AND ' . $value . ' < ' . $upTo . ')';
        }

        return ' AND ' . implode(' AND ', $none) . ' AND (' . implode(' OR ', $any) . ')';
    }

    /** a date plus a number of days, written for the database in use */
    private function dateAdd(string $date, string $days): string
    {
        return $this->mssql() ? 'DATEADD(day, ' . $days . ', ' . $date . ')' : 'DATE_ADD(' . $date . ', INTERVAL ' . $days . ' DAY)';
    }

    protected function mssql(): bool
    {
        return function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql';
    }

    // ---------------------------------------------------------------- enrolled but not started, completions about to expire

    private function notStarted(array $params, string $today, int $maxRows): array
    {
        $cutoff = (new \DateTimeImmutable($today))->modify('-' . (int)$params['days'] . ' days')->format('Y-m-d') . ' 00:00:00';
        $where = $this->enrolmentWhere($params) . " AND cu.status = 0 AND cu.date_inscr < '" . $cutoff . "'";
        [$total, $found] = $this->page('SELECT cu.idUser, u.userid, u.firstname, u.lastname, c.code, c.name, cu.date_inscr' . self::ENROLMENTS . $where, 'cu.date_inscr, c.name, u.lastname, u.firstname, cu.idUser', self::ENROLMENTS . $where, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $on = Compliance::date($row['date_inscr']);
            $rows[] = [$this->learner($row), $this->course($row), $on ?? '', $on === null ? '' : (string)Compliance::daysBetween($on, $today)];
        }

        return $this->result('not_started', 'Enrolled but not started', $total === 0 ? $this->say('Nobody is waiting to start.') : ($total === 1 ? $this->say('1 enrolment has not been started after {days} days or more.', ['{days}' => (int)$params['days']]) : $this->say('{n} enrolments have not been started after {days} days or more.', ['{n}' => $total, '{days}' => (int)$params['days']])),
            $this->say('Enrolments with no first access, enrolled at least {days} days ago.', ['{days}' => (int)$params['days']]) . $this->courseSentence($params),
            array_map([$this, 'say'], ['Learner', 'Course', 'Enrolled on', 'Days since']), $rows, $total, $maxRows, []);
    }

    /** the courses whose end date is today or comes within the number of days, with the learners enrolled and those who have not completed them */
    private function expiring(array $params, string $today, int $maxRows): array
    {
        $from = $today . ' 00:00:00';
        $to = (new \DateTimeImmutable($today))->modify('+' . ((int)$params['days'] + 1) . ' days')->format('Y-m-d') . ' 00:00:00';
        $fromWhere = ' FROM %lms_course c'
            . " WHERE c.course_type <> 'assessment' AND c.status NOT IN (0, 4) AND c.date_end >= '" . $from . "' AND c.date_end < '" . $to . "'"
            . (!empty($params['course']) ? ' AND c.idCourse = ' . (int)$params['course'] : '')
            . $this->scope->courses('c.idCourse') . $this->scope->tenant('learning_course', 'c');
        $learners = ' FROM %lms_courseuser x WHERE x.idCourse = c.idCourse AND x.waiting = 0' . $this->scope->learners('x.idUser');
        $select = 'SELECT c.idCourse, c.code, c.name, c.date_end, (SELECT COUNT(*)' . $learners . ') AS enrolled, (SELECT COUNT(*)' . $learners . ' AND x.status <> 2) AS not_completed' . $fromWhere;
        [$total, $found] = $this->page($select, 'c.date_end, c.name, c.idCourse', $fromWhere, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $on = Compliance::date($row['date_end']);
            $rows[] = [$this->course($row), $on ?? '', $on === null ? '' : (string)Compliance::daysBetween($today, $on), (string)(int)$row['enrolled'], (string)(int)$row['not_completed']];
        }

        return $this->result('expiring', 'Courses about to expire', $total === 0 ? $this->say('No course expires in the next {days} days.', ['{days}' => (int)$params['days']]) : ($total === 1 ? $this->say('1 course expires within {days} days.', ['{days}' => (int)$params['days']]) : $this->say('{n} courses expire within {days} days.', ['{n}' => $total, '{days}' => (int)$params['days']])),
            $this->say('Courses whose end date is today or within the next {days} days.', ['{days}' => (int)$params['days']]) . $this->courseSentence($params),
            array_map([$this, 'say'], ['Course', 'Ends on', 'Days left', 'Learners enrolled', 'Not completed yet']), $rows, $total, $maxRows, []);
    }

    // ---------------------------------------------------------------- logins

    private function inactive(array $params, string $today, int $maxRows): array
    {
        $cutoff = (new \DateTimeImmutable($today))->modify('-' . (int)$params['days'] . ' days')->format('Y-m-d') . ' 00:00:00';
        $where = $this->learnerWhere() . " AND u.lastenter >= '1971-01-01 00:00:00' AND u.lastenter < '" . $cutoff . "'";
        [$total, $found] = $this->page('SELECT u.idst, u.userid, u.firstname, u.lastname, u.lastenter FROM %adm_user u' . $where, 'u.lastenter, u.lastname, u.firstname, u.idst', ' FROM %adm_user u' . $where, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $last = Compliance::date($row['lastenter']);
            $rows[] = [$this->learner($row), $last ?? '', $last === null ? '' : (string)Compliance::daysBetween($last, $today)];
        }

        return $this->result('inactive', 'Learners who have not logged in', $total === 0 ? $this->say('Everyone has logged in within {days} days.', ['{days}' => (int)$params['days']]) : ($total === 1 ? $this->say('1 learner has not logged in for {days} days or more.', ['{days}' => (int)$params['days']]) : $this->say('{n} learners have not logged in for {days} days or more.', ['{n}' => $total, '{days}' => (int)$params['days']])),
            $this->say('Active learners whose last login was at least {days} days ago. Learners who never logged in are in the "Never logged in" report.', ['{days}' => (int)$params['days']]),
            array_map([$this, 'say'], ['Learner', 'Last login', 'Days ago']), $rows, $total, $maxRows, []);
    }

    private function neverLoggedIn(int $maxRows): array
    {
        $where = $this->learnerWhere() . " AND (u.lastenter IS NULL OR u.lastenter < '1971-01-01 00:00:00')";
        [$total, $found] = $this->page('SELECT u.idst, u.userid, u.firstname, u.lastname FROM %adm_user u' . $where, 'u.lastname, u.firstname, u.idst', ' FROM %adm_user u' . $where, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $rows[] = [$this->learner($row)];
        }

        return $this->result('never_logged_in', 'Never logged in', $total === 0 ? $this->say('Everyone has logged in at least once.') : ($total === 1 ? $this->say('1 learner has never logged in.') : $this->say('{n} learners have never logged in.', ['{n}' => $total])),
            $this->say('Active learners with no login on record.'), [$this->say('Learner')], $rows, $total, $maxRows, []);
    }

    // ---------------------------------------------------------------- per course

    private function perCourse(string $report, string $dateColumn, string $condition, string $label, array $params, string $today, int $maxRows): array
    {
        [$from, $to, $period] = Catalogue::period((string)$params['period'], $today);
        $found = $this->rows('SELECT c.idCourse, c.code, c.name, COUNT(*) AS total' . self::ENROLMENTS
            . $this->enrolmentWhere($params) . ' AND ' . $condition . ' AND ' . $dateColumn . " >= '" . $from . "' AND " . $dateColumn . " < '" . $to . "'"
            . ' GROUP BY c.idCourse, c.code, c.name ORDER BY total DESC, c.name' . sql_get_limit(self::GROUP_CAP, 0, true));
        $rows = [];
        $all = 0;
        foreach ($found as $row) {
            $rows[] = [$this->course($row), (string)(int)$row['total']];
            $all += (int)$row['total'];
        }
        $title = $report === 'completions' ? 'Completions' : 'New enrolments';
        $completed = $label === 'Completed';
        $courseCount = count($rows);
        $period = $this->say($period);

        return $this->result($report, $title, $all === 0
                ? ($completed ? $this->say('No completions in {period}.', ['{period}' => $period]) : $this->say('No enrolments in {period}.', ['{period}' => $period]))
                : $this->say('{what} in {period}, in {courses}.', [
                    '{what}' => $completed ? ($all === 1 ? $this->say('1 completion') : $this->say('{n} completions', ['{n}' => $all])) : ($all === 1 ? $this->say('1 enrolment') : $this->say('{n} enrolments', ['{n}' => $all])),
                    '{period}' => $period,
                    '{courses}' => $courseCount === 1 ? $this->say('1 course') : $this->say('{n} courses', ['{n}' => $courseCount]),
                ]),
            ($completed ? $this->say('Enrolments completed in {period}, added up for each course.', ['{period}' => $period]) : $this->say('Learners enrolled in {period}, added up for each course.', ['{period}' => $period])) . $this->courseSentence($params),
            [$this->say('Course'), $this->say($label)], $rows, count($rows), $maxRows, []);
    }

    private function completionRate(array $params, int $maxRows): array
    {
        $found = $this->rows('SELECT c.idCourse, c.code, c.name, COUNT(*) AS enrolled, SUM(CASE WHEN cu.status = 2 THEN 1 ELSE 0 END) AS completed' . self::ENROLMENTS
            . $this->enrolmentWhere($params) . ' GROUP BY c.idCourse, c.code, c.name ORDER BY enrolled DESC, c.name' . sql_get_limit(self::GROUP_CAP, 0, true));
        $rows = [];
        $enrolled = 0;
        $completed = 0;
        foreach ($found as $row) {
            $e = (int)$row['enrolled'];
            $c = (int)$row['completed'];
            $rows[] = [$this->course($row), (string)$e, (string)$c, $e > 0 ? round($c * 100 / $e) . '%' : ''];
            $enrolled += $e;
            $completed += $c;
        }
        // the lowest rate first reads best for the question this report usually answers
        usort($rows, static function (array $a, array $b): int {
            return [(int)$a[3], -(int)$a[1], $a[0]] <=> [(int)$b[3], -(int)$b[1], $b[0]];
        });

        return $this->result('completion_rate', 'Completion rate', $rows ? $this->say('Across {courses}, {completed} of {enrolled} enrolments are completed ({rate}%).', ['{courses}' => count($rows) === 1 ? $this->say('1 course') : $this->say('{n} courses', ['{n}' => count($rows)]), '{completed}' => $completed, '{enrolled}' => $enrolled, '{rate}' => round($completed * 100 / max(1, $enrolled))]) : $this->say('There are no enrolments to report on.'),
            $this->say('For each course: the learners enrolled, how many completed it, and the percentage. The courses with the lowest rate come first.') . $this->courseSentence($params),
            array_map([$this, 'say'], ['Course', 'Enrolled', 'Completed', 'Rate']), $rows, count($rows), $maxRows, []);
    }

    // ---------------------------------------------------------------- shared

    /** the conditions every enrolment report starts from: real enrolments (not waiting lists) of active learners in real courses, and the scope */
    private function enrolmentWhere(array $params): string
    {
        return " WHERE cu.waiting = 0 AND c.course_type <> 'assessment' AND c.status NOT IN (0, 4) AND u.valid = 1"
            . (!empty($params['course']) ? ' AND c.idCourse = ' . (int)$params['course'] : '')
            . $this->scope->learners('cu.idUser') . $this->scope->courses('c.idCourse')
            . $this->scope->tenant('learning_courseuser', 'cu') . $this->scope->tenant('learning_course', 'c') . $this->scope->tenant('core_user', 'u');
    }

    /** the conditions the login reports start from: active learners the administrator can see */
    private function learnerWhere(): string
    {
        return " WHERE u.valid = 1 AND u.userid <> '/Anonymous'" . $this->scope->learners('u.idst') . $this->scope->tenant('core_user', 'u');
    }

    /** @return array [the number of rows, one page of them] */
    private function page(string $select, string $order, string $fromWhere, int $maxRows): array
    {
        $count = $this->rows('SELECT COUNT(*) AS total' . $fromWhere);
        $total = (int)($count[0]['total'] ?? 0);

        return [$total, $total > 0 ? $this->rows($select . ' ORDER BY ' . $order . sql_get_limit($maxRows, 0, true)) : []];
    }

    private function result(string $report, string $title, string $summary, string $how, array $columns, array $rows, int $total, int $maxRows, array $notes): array
    {
        return [
            'report' => $report, 'title' => $title, 'summary' => $summary, 'how' => $how . ' ' . $this->say('Only the learners, courses and tenant you are allowed to see are included.'),
            'columns' => $columns, 'rows' => array_slice($rows, 0, $maxRows), 'total' => $total, 'truncated' => $total > $maxRows, 'notes' => $notes,
        ];
    }

    /** a text of a report, in the language of the person (the English text is the key of the translation) */
    private function say(string $english, array $subs = []): string
    {
        return Text::t($english, $subs, 'admininsights');
    }

    private function courseSentence(array $params): string
    {
        if (empty($params['course'])) {
            return '';
        }
        foreach ($this->scope->courseList() as $course) {
            if ((int)$course['id'] === (int)$params['course']) {
                return ' ' . $this->say('Limited to the course "{name}".', ['{name}' => $course['name']]);
            }
        }

        return '';
    }

    /** "First Last (userid)", the way the LMS shows a learner */
    private function learner(array $row): string
    {
        $name = trim(trim((string)($row['firstname'] ?? '')) . ' ' . trim((string)($row['lastname'] ?? '')));
        $userid = ltrim((string)($row['userid'] ?? ''), '/');

        return $name === '' ? $userid : ($userid === '' ? $name : $name . ' (' . $userid . ')');
    }

    private function course(array $row): string
    {
        $code = trim((string)($row['code'] ?? ''));

        return trim((string)$row['name']) . ($code !== '' ? ' (' . $code . ')' : '');
    }

    protected function rows(string $sql): array
    {
        $rows = [];
        $result = sql_query($sql);
        while ($result && ($row = sql_fetch_assoc($result))) {
            $rows[] = $row;
        }

        return $rows;
    }
}
