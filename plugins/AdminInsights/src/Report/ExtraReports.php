<?php

namespace Plugin\AdminInsights\Report;

/**
 * Ten more ready-made reports (progress per learner, stuck learners, new and active learners, courses nobody takes, test results, the questions
 * learners get wrong, certificates, and progress per group). Like the others, each is a fixed, read-only query that carries the administrator's
 * scope: the learners, the courses and the tenant they may see. Used by Reports, which supplies say(), rows(), page(), result() and the scope.
 */
trait ExtraReports
{
    private function learnerProgress(array $params, int $maxRows): array
    {
        $found = $this->rows('SELECT u.idst, u.userid, u.firstname, u.lastname, COUNT(*) AS enrolled, SUM(CASE WHEN cu.status = 2 THEN 1 ELSE 0 END) AS completed,'
            . ' SUM(CASE WHEN cu.status = 1 THEN 1 ELSE 0 END) AS in_progress, SUM(CASE WHEN cu.status = 0 THEN 1 ELSE 0 END) AS not_started' . self::ENROLMENTS
            . $this->enrolmentWhere($params) . ' GROUP BY u.idst, u.userid, u.firstname, u.lastname ORDER BY u.lastname, u.firstname, u.idst' . sql_get_limit(self::GROUP_CAP, 0, true));
        $rows = [];
        $enrolled = 0;
        $completed = 0;
        foreach ($found as $row) {
            $e = (int)$row['enrolled'];
            $c = (int)$row['completed'];
            $rows[] = [$this->learner($row), (string)$e, (string)$c, (string)(int)$row['in_progress'], (string)(int)$row['not_started'], $e > 0 ? round($c * 100 / $e) . '%' : ''];
            $enrolled += $e;
            $completed += $c;
        }
        // the learners with the least progress first
        usort($rows, static function (array $a, array $b): int {
            return [(int)$a[5], $a[0]] <=> [(int)$b[5], $b[0]];
        });

        return $this->result('learner_progress', 'Progress per learner', $rows
                ? $this->say('{learners}, {enrolled} enrolments, {completed} completed ({rate}%).', ['{learners}' => count($rows) === 1 ? $this->say('1 learner') : $this->say('{n} learners', ['{n}' => count($rows)]), '{enrolled}' => $enrolled, '{completed}' => $completed, '{rate}' => round($completed * 100 / max(1, $enrolled))])
                : $this->say('There are no enrolments to report on.'),
            $this->say('For each learner: the courses enrolled in, completed, in progress and not started, and the percentage completed. The learners with the least progress come first.') . $this->courseSentence($params),
            array_map([$this, 'say'], ['Learner', 'Enrolled', 'Completed', 'In progress', 'Not started', 'Completed %']), $rows, count($rows), $maxRows, []);
    }

    private function longInProgress(array $params, string $today, int $maxRows): array
    {
        $cutoff = (new \DateTimeImmutable($today))->modify('-' . (int)$params['days'] . ' days')->format('Y-m-d') . ' 00:00:00';
        $where = $this->enrolmentWhere($params) . " AND cu.status = 1 AND cu.date_first_access >= '1971-01-01 00:00:00' AND cu.date_first_access < '" . $cutoff . "'";
        [$total, $found] = $this->page('SELECT cu.idUser, u.userid, u.firstname, u.lastname, c.code, c.name, cu.date_first_access' . self::ENROLMENTS . $where, 'cu.date_first_access, c.name, u.lastname, u.firstname, cu.idUser', self::ENROLMENTS . $where, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $on = Compliance::date($row['date_first_access']);
            $rows[] = [$this->learner($row), $this->course($row), $on ?? '', $on === null ? '' : (string)Compliance::daysBetween($on, $today)];
        }

        return $this->result('long_in_progress', 'Started but not finished', $total === 0 ? $this->say('Nobody has been in progress for {days} days or more.', ['{days}' => (int)$params['days']])
                : ($total === 1 ? $this->say('1 enrolment has been in progress for {days} days or more.', ['{days}' => (int)$params['days']]) : $this->say('{n} enrolments have been in progress for {days} days or more.', ['{n}' => $total, '{days}' => (int)$params['days']])),
            $this->say('Enrolments that were started at least {days} days ago and are not completed. The ones started longest ago come first.', ['{days}' => (int)$params['days']]) . $this->courseSentence($params),
            array_map([$this, 'say'], ['Learner', 'Course', 'Started on', 'Days in progress']), $rows, $total, $maxRows, []);
    }

    private function newLearners(array $params, string $today, int $maxRows): array
    {
        [$from, $to, $period] = Catalogue::period((string)$params['period'], $today);
        $period = $this->say($period);
        $where = $this->learnerWhere() . " AND u.register_date >= '" . $from . "' AND u.register_date < '" . $to . "'";
        [$total, $found] = $this->page('SELECT u.idst, u.userid, u.firstname, u.lastname, u.register_date FROM %adm_user u' . $where, 'u.register_date DESC, u.idst', ' FROM %adm_user u' . $where, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $rows[] = [$this->learner($row), substr((string)$row['register_date'], 0, 10)];
        }

        return $this->result('new_learners', 'New learners', $total === 0 ? $this->say('Nobody registered in {period}.', ['{period}' => $period]) : ($total === 1 ? $this->say('1 learner registered in {period}.', ['{period}' => $period]) : $this->say('{n} learners registered in {period}.', ['{n}' => $total, '{period}' => $period])),
            $this->say('Active learners whose account was made in {period}. The newest come first.', ['{period}' => $period]),
            array_map([$this, 'say'], ['Learner', 'Registered on']), $rows, $total, $maxRows, []);
    }

    private function activeLearners(array $params, string $today, int $maxRows): array
    {
        [$from, $to, $period] = Catalogue::period((string)$params['period'], $today);
        $period = $this->say($period);
        $where = $this->learnerWhere() . " AND u.lastenter >= '" . $from . "' AND u.lastenter < '" . $to . "'";
        [$total, $found] = $this->page('SELECT u.idst, u.userid, u.firstname, u.lastname, u.lastenter FROM %adm_user u' . $where, 'u.lastenter DESC, u.idst', ' FROM %adm_user u' . $where, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $rows[] = [$this->learner($row), substr((string)$row['lastenter'], 0, 16)];
        }

        return $this->result('active_learners', 'Active learners', $total === 0 ? $this->say('Nobody logged in during {period}.', ['{period}' => $period]) : ($total === 1 ? $this->say('1 learner logged in during {period}.', ['{period}' => $period]) : $this->say('{n} learners logged in during {period}.', ['{n}' => $total, '{period}' => $period])),
            $this->say('Active learners whose last login was in {period}. Someone who logged in again later is counted by the last login only.', ['{period}' => $period]),
            array_map([$this, 'say'], ['Learner', 'Last login']), $rows, $total, $maxRows, []);
    }

    private function unusedCourses(int $maxRows): array
    {
        $from = " FROM %lms_course c WHERE c.course_type <> 'assessment' AND c.status NOT IN (0, 4)"
            . ' AND NOT EXISTS (SELECT 1 FROM %lms_courseuser x WHERE x.idCourse = c.idCourse AND x.waiting = 0' . $this->scope->learners('x.idUser') . ')'
            . $this->scope->courses('c.idCourse') . $this->scope->tenant('learning_course', 'c');
        [$total, $found] = $this->page('SELECT c.idCourse, c.code, c.name, c.date_begin, c.date_end' . $from, 'c.name, c.idCourse', $from, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $rows[] = [$this->course($row), (string)(Compliance::date($row['date_begin']) ?? ''), (string)(Compliance::date($row['date_end']) ?? '')];
        }

        return $this->result('unused_courses', 'Courses nobody takes', $total === 0 ? $this->say('Every course has at least one learner.') : ($total === 1 ? $this->say('1 course has no learners.') : $this->say('{n} courses have no learners.', ['{n}' => $total])),
            $this->say('Courses that are open (not in preparation or cancelled) and have no learner enrolled that you can see.'),
            array_map([$this, 'say'], ['Course', 'Starts on', 'Ends on']), $rows, $total, $maxRows, []);
    }

    private function testResults(array $params, int $maxRows): array
    {
        $found = $this->rows('SELECT t.idTest, t.title, t.point_required, c.code, c.name, COUNT(DISTINCT tt.idUser) AS learners, COUNT(tt.idTrack) AS attempts, AVG(tt.score) AS average,'
            . ' SUM(CASE WHEN t.point_required > 0 AND tt.score >= t.point_required THEN 1 ELSE 0 END) AS passed'
            . $this->testFrom() . $this->testWhere($params) . ' AND tt.score IS NOT NULL'
            . ' GROUP BY t.idTest, t.title, t.point_required, c.idCourse, c.code, c.name ORDER BY t.title, c.name' . sql_get_limit(self::GROUP_CAP, 0, true));
        $rows = [];
        $attempts = 0;
        foreach ($found as $row) {
            $required = (float)$row['point_required'];
            $rows[] = [trim((string)$row['title']), $this->course($row), (string)(int)$row['learners'], (string)(int)$row['attempts'], (string)round((float)$row['average'], 1), $required > 0 ? (string)($required + 0) : '', $required > 0 ? (string)(int)$row['passed'] : ''];
            $attempts += (int)$row['attempts'];
        }

        return $this->result('test_results', 'Test results', $rows ? $this->say('{tests} with {attempts} finished attempts.', ['{tests}' => count($rows) === 1 ? $this->say('1 test') : $this->say('{n} tests', ['{n}' => count($rows)]), '{attempts}' => $attempts]) : $this->say('No test has been taken yet.'),
            $this->say('For each test: the learners, the finished attempts, the average score, the pass mark and how many attempts reached it. Attempts that are not finished are left out.') . $this->courseSentence($params),
            array_map([$this, 'say'], ['Test', 'Course', 'Learners', 'Attempts', 'Average score', 'Pass mark', 'Reached the pass mark']), $rows, count($rows), $maxRows, []);
    }

    private function questionDifficulty(array $params, int $maxRows): array
    {
        $found = $this->rows('SELECT q.idQuest, q.title_quest, t.title, c.code, c.name, COUNT(DISTINCT tt.idTrack) AS answered, COUNT(DISTINCT CASE WHEN ta.score_assigned > 0 THEN tt.idTrack END) AS correct'
            . ' FROM %lms_testtrack_answer ta JOIN %lms_testtrack tt ON tt.idTrack = ta.idTrack JOIN %lms_testquest q ON q.idQuest = ta.idQuest'
            . ' JOIN %lms_test t ON t.idTest = q.idTest' . $this->testJoins() . $this->testWhere($params)
            . ' GROUP BY q.idQuest, q.title_quest, t.title, c.idCourse, c.code, c.name' . sql_get_limit(self::GROUP_CAP, 0, true));
        $rows = [];
        foreach ($found as $row) {
            $answered = (int)$row['answered'];
            $correct = (int)$row['correct'];
            $question = trim(preg_replace('/\s+/', ' ', strip_tags((string)$row['title_quest'])));
            $rows[] = [mb_strlen($question) > 120 ? mb_substr($question, 0, 117) . '...' : $question, trim((string)$row['title']), $this->course($row), (string)$answered, $answered > 0 ? round($correct * 100 / $answered) . '%' : ''];
        }
        // the hardest questions first (the lowest share of right answers), then the most answered
        usort($rows, static function (array $a, array $b): int {
            return [(int)$a[4], -(int)$a[3], $a[0]] <=> [(int)$b[4], -(int)$b[3], $b[0]];
        });
        $total = count($rows);

        return $this->result('question_difficulty', 'Questions learners get wrong', $total === 0 ? $this->say('No answers to tests were found.') : ($total === 1 ? $this->say('1 question was answered.') : $this->say('{n} questions were answered. The hardest are first.', ['{n}' => $total])),
            $this->say('For each question: how many attempts answered it and the share that got points. For a question with several answers, getting points for at least one counts as right. The hardest questions come first.') . $this->courseSentence($params),
            array_map([$this, 'say'], ['Question', 'Test', 'Course', 'Answered', 'Got points']), array_slice($rows, 0, $maxRows), $total, $maxRows, []);
    }

    private function certificatesIssued(array $params, string $today, int $maxRows): array
    {
        [$from, $to, $period] = Catalogue::period((string)$params['period'], $today);
        $period = $this->say($period);
        $found = $this->rows('SELECT c.idCourse, c.code, c.name, COUNT(*) AS total FROM %lms_certificate_assign a JOIN %lms_course c ON c.idCourse = a.id_course JOIN %adm_user u ON u.idst = a.id_user'
            . " WHERE u.valid = 1 AND a.on_date >= '" . $from . "' AND a.on_date < '" . $to . "'" . (!empty($params['course']) ? ' AND c.idCourse = ' . (int)$params['course'] : '')
            . $this->scope->learners('a.id_user') . $this->scope->courses('c.idCourse') . $this->scope->tenant('learning_course', 'c') . $this->scope->tenant('core_user', 'u')
            . ' GROUP BY c.idCourse, c.code, c.name ORDER BY total DESC, c.name' . sql_get_limit(self::GROUP_CAP, 0, true));
        $rows = [];
        $all = 0;
        foreach ($found as $row) {
            $rows[] = [$this->course($row), (string)(int)$row['total']];
            $all += (int)$row['total'];
        }

        return $this->result('certificates_issued', 'Certificates issued', $all === 0 ? $this->say('No certificate was issued in {period}.', ['{period}' => $period])
                : $this->say('{what} in {period}, for {courses}.', ['{what}' => $all === 1 ? $this->say('1 certificate') : $this->say('{n} certificates', ['{n}' => $all]), '{period}' => $period, '{courses}' => count($rows) === 1 ? $this->say('1 course') : $this->say('{n} courses', ['{n}' => count($rows)])]),
            $this->say('Certificates generated in {period}, added up for each course.', ['{period}' => $period]) . $this->courseSentence($params),
            array_map([$this, 'say'], ['Course', 'Certificates']), $rows, count($rows), $maxRows, []);
    }

    private function noCertificate(array $params, int $maxRows): array
    {
        $where = $this->enrolmentWhere($params) . ' AND cu.status = 2'
            . ' AND EXISTS (SELECT 1 FROM %lms_certificate_course cc WHERE cc.id_course = c.idCourse)'
            . ' AND NOT EXISTS (SELECT 1 FROM %lms_certificate_assign a WHERE a.id_user = cu.idUser AND a.id_course = cu.idCourse AND a.on_date IS NOT NULL)';
        [$total, $found] = $this->page('SELECT cu.idUser, u.userid, u.firstname, u.lastname, c.code, c.name, cu.date_complete' . self::ENROLMENTS . $where, 'cu.date_complete, c.name, u.lastname, u.firstname, cu.idUser', self::ENROLMENTS . $where, $maxRows);
        $rows = [];
        foreach ($found as $row) {
            $rows[] = [$this->learner($row), $this->course($row), (string)(Compliance::date($row['date_complete']) ?? '')];
        }

        return $this->result('no_certificate', 'Completed without a certificate', $total === 0 ? $this->say('Everyone who completed a course with a certificate has generated it.') : ($total === 1 ? $this->say('1 learner completed a course and has not generated the certificate.') : $this->say('{n} completions have no certificate yet.', ['{n}' => $total])),
            $this->say('Completed enrolments of courses that have a certificate, where the learner has not generated it yet.') . $this->courseSentence($params),
            array_map([$this, 'say'], ['Learner', 'Course', 'Completed on']), $rows, $total, $maxRows, []);
    }

    private function groupProgress(array $params, int $maxRows): array
    {
        $found = $this->rows('SELECT g.idst, g.groupid, COUNT(DISTINCT cu.idUser) AS learners, COUNT(*) AS enrolled, SUM(CASE WHEN cu.status = 2 THEN 1 ELSE 0 END) AS completed'
            . ' FROM %adm_group_members gm JOIN %adm_group g ON g.idst = gm.idst JOIN %lms_courseuser cu ON cu.idUser = gm.idstMember JOIN %lms_course c ON c.idCourse = cu.idCourse JOIN %adm_user u ON u.idst = cu.idUser'
            . $this->enrolmentWhere($params) . " AND g.hidden = 'false' GROUP BY g.idst, g.groupid ORDER BY g.groupid" . sql_get_limit(self::GROUP_CAP, 0, true));
        $rows = [];
        foreach ($found as $row) {
            $e = (int)$row['enrolled'];
            $c = (int)$row['completed'];
            $rows[] = [ltrim((string)$row['groupid'], '/'), (string)(int)$row['learners'], (string)$e, (string)$c, $e > 0 ? round($c * 100 / $e) . '%' : ''];
        }
        usort($rows, static function (array $a, array $b): int {
            return [(int)$a[4], $a[0]] <=> [(int)$b[4], $b[0]];
        });

        return $this->result('group_progress', 'Progress per group', $rows ? $this->say('{n} groups. The groups with the lowest completion are first.', ['{n}' => count($rows)]) : $this->say('There are no groups with enrolments.'),
            $this->say('For each group of learners: how many learners have enrolments, the enrolments and the completed ones, and the percentage. The groups with the lowest completion come first.') . $this->courseSentence($params),
            array_map([$this, 'say'], ['Group', 'Learners', 'Enrolled', 'Completed', 'Completed %']), $rows, count($rows), $maxRows, []);
    }

    // ---------------------------------------------------------------- the tests: a test belongs to a course through the learning objects

    private function testFrom(): string
    {
        return ' FROM %lms_testtrack tt JOIN %lms_test t ON t.idTest = tt.idTest' . $this->testJoins();
    }

    /** the learning object that holds the test, its course and the learner */
    private function testJoins(): string
    {
        return " JOIN %lms_organization o ON o.objectType = 'test' AND o.idResource = t.idTest JOIN %lms_course c ON c.idCourse = o.idCourse JOIN %adm_user u ON u.idst = tt.idUser";
    }

    private function testWhere(array $params): string
    {
        return " WHERE u.valid = 1 AND c.course_type <> 'assessment' AND c.status NOT IN (0, 4)" . (!empty($params['course']) ? ' AND c.idCourse = ' . (int)$params['course'] : '')
            . $this->scope->learners('tt.idUser') . $this->scope->courses('c.idCourse')
            . $this->scope->tenant('learning_course', 'c') . $this->scope->tenant('learning_test', 't') . $this->scope->tenant('core_user', 'u');
    }
}
