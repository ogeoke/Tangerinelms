<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class CourseReportManager
{
    /** @var int */
    protected $idCourse;

    public function __construct($idCourse = null)
    {
        if ($idCourse === null) {
            $this->idCourse = (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        } else {
            $this->idCourse = (int) $idCourse;
        }
    }

    /**
     * @return int
     */
    public function getIdCourse()
    {
        return $this->idCourse;
    }

    public function getNextSequence()
    {
        $query_seq = "
		SELECT sequence
		FROM %lms_coursereport
		WHERE id_course = '" . $this->idCourse . "' AND source_of = 'final_vote'";
        list($seq) = sql_fetch_row(sql_query($query_seq));

        $query_seq = "
		UPDATE %lms_coursereport
		SET sequence = sequence + 1
		WHERE id_course = '" . $this->idCourse . "' AND source_of = 'final_vote'";
        sql_query($query_seq);

        return $seq;
    }

    public function &getStudentId()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

        $course_man = new Man_Course();
        $course_user = $course_man->getIdUserOfLevel($this->idCourse, 3);

        return $course_user;
    }

    public function &getTest()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.orgchart.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.test.php');

        $org_man = new OrganizationManagement($this->idCourse);
        $tests = &$org_man->getAllLoAbsoluteIdWhereType(Learning_Test::getTestTypes());

        return $tests;
    }

    public function initializeCourseReport($id_tests)
    {
        $this->addFinalVoteToReport();
        $this->addTestToReport($id_tests, 1);
    }

    public function addFinalVoteToReport()
    {
        $query_test = "INSERT INTO %lms_coursereport
		( id_course, max_score, required_score, weight, show_to_user, use_for_final, source_of, id_source, sequence ) VALUES (
			'" . $this->idCourse . "',
			'100',
			'60',
			'0',
			'false',
			'false',
			'final_vote',
			'0',
			'1'
		)";
        sql_query($query_test);
    }

    public function addTestToReport($id_tests, $from_sequence)
    {
        $test_man = new GroupTestManagement();

        $plus = count($id_tests);
        $query_seq = '
		UPDATE %lms_coursereport
		SET sequence = sequence + ' . $plus . "
		WHERE id_course = '" . $this->idCourse . "'";
        sql_query($query_seq);

        $test_info = $test_man->getTestInfo($id_tests);
        foreach ($id_tests as $id_test => $title) {
            $required_score = $test_man->getRequiredScore($id_test);
            $required_score = is_numeric($required_score) ? $required_score : 'NULL';

            $query_test = "
			INSERT INTO %lms_coursereport
			( id_course, max_score, required_score, weight, show_to_user, use_for_final, source_of, id_source, sequence ) VALUES (
				'" . $this->idCourse . "',
				'" . $test_man->getMaxScore($id_test) . "',
				$required_score,
				'100',
				'" . ($test_info[$id_test]['show_score'] == 1 || $test_info[$id_test]['show_score_cat'] == 1 ? 'true' : 'false') . "',
				'true',
				'test',
				'" . $id_test . "',
				'" . $from_sequence++ . "'
			)";
            sql_query($query_test);
        }
    }

    public function removeDuplicatedReports($idCourse)
    {
        $report_man = new CourseReportManager($idCourse);
        $org_tests = &$report_man->getTest();
        foreach ($org_tests as $org_test) {
        }
    }

    public function testReportExists($idCourse, $idTest)
    {
        return count($this->getTestReports($idCourse, $idTest)) > 0;
    }

    public function getTestReports($idCourse, $idTest)
    {
        $query = "SELECT * from %lms_coursereport WHERE id_course=${idCourse} AND id_source=${$idTest} AND source_of='test'";

        $result = \Tangerine365\db\DbConn::getInstance()->query($query);

        $reports = [];
        foreach ($result as $item) {
            $reports[] = $item;
        }

        return $reports;
    }

    public function updateTestReport($id_tests)
    {
        $test_man = new GroupTestManagement();
        $tests_list = $test_man->getTestInfo($id_tests);

        foreach ($tests_list as $id_test => $test_info) {
            $query_test = "
			UPDATE %lms_coursereport
			SET required_score = '" . $test_info['point_required'] . "' "
                . ($test_info['order_type'] != 2 ? ', '
                    . " max_score = '" . $test_man->getMaxScore($id_test) . "' " : '') //. ', '
                // . ' required_score = ' . $test_man->getRequiredScore($id_test) . ' '
                . " WHERE id_course = '" . $this->idCourse . "' AND
				source_of = 'test' AND
				id_source = '" . $id_test . "'";
            sql_query($query_test);
        }
    }

    public function delTestToReport($id_tests)
    {
        if (empty($id_tests)) {
            return;
        }

        $query_test = "DELETE FROM %lms_coursereport
		WHERE id_course = '" . $this->idCourse . "' AND
			source_of = 'test' AND
			id_report IN ( " . implode(',', $id_tests) . ' )';
        sql_query($query_test);

        $this->repairSequence();
    }

    public function repairSequence()
    {
        $query_select = "
		SELECT id_report
		FROM %lms_coursereport
		WHERE id_course = '" . $this->idCourse . "' AND source_of <> 'final_vote'
		ORDER BY sequence";
        $re_select = sql_query($query_select);
        $i = 1;
        while (list($id_report) = sql_fetch_row($re_select)) {
            $query_seq = "
			UPDATE %lms_coursereport
			SET sequence = '" . $i++ . "'
			WHERE id_course = '" . $this->idCourse . "' AND id_report = '$id_report'";
            sql_query($query_seq);
        }
        $query_seq = "
		UPDATE %lms_coursereport
		SET sequence = '" . $i . "'
		WHERE id_course = '" . $this->idCourse . "' AND source_of = 'final_vote'";
        sql_query($query_seq);
    }

    /**
     * @param int   $reports_id the id of the reports for which you need to recover the users scores
     * @param array $id_user    if != false filter result to this users
     *
     * @return array an array with this structure ( id_report => ( id_user => (id_report, id_user, date_attempt, score, score_status, comment)), ...)
     */
    public function &getReportsScores($reports_id, $id_user = false)
    {
        $data = [];
        if (empty($reports_id) || !is_array($reports_id)) {
            return $data;
        }
        if ($id_user !== false && !is_array($id_user)) {
            $id_user = [$id_user];
        }
        if (!is_array($reports_id)) {
            return $data;
        }
        $query_scores = '
			SELECT id_report, id_user, date_attempt, score, score_status, comment
			FROM %lms_coursereport_score
			WHERE id_report IN ( ' . implode(',', $reports_id) . ' )';
        if ($id_user !== false && !empty($id_user)) {
            $query_scores .= ' AND id_user IN ( ' . implode(',', $id_user) . ' )';
        }
        $re_scores = sql_query($query_scores);
        while ($test_data = sql_fetch_assoc($re_scores)) {
            if (!$test_data['date_attempt']) {
                $test_data['date_attempt'] = '';
            }
            $data[$test_data['id_report']][$test_data['id_user']] = $test_data;
        }

        return $data;
    }

    public function saveReportScore($id_report, $users_scores, $date_attempts, $comments)
    {
        $old_scores = &$this->getReportsScores([$id_report]);
        $re = true;
        foreach ($users_scores as $idst_user => $score) {
            if (!isset($old_scores[$id_report][$idst_user])) {
                $query_scores = "
				INSERT INTO %lms_coursereport_score
				( id_report, id_user, date_attempt, score, score_status, comment ) VALUES (
					'" . $id_report . "',
					'" . $idst_user . "',
					'" . Format::dateDb($date_attempts[$idst_user], 'date') . "',
					'" . $score . "',
					'valid',
					'" . $comments[$idst_user] . "' )";
            } else {
                $query_scores = "
				UPDATE %lms_coursereport_score
				SET date_attempt = '" . Format::dateDb($date_attempts[$idst_user], 'date') . "',
					score = '" . $score . "',
					score_status = 'valid',
					comment = '" . $comments[$idst_user] . "'
					" . ($old_scores[$id_report][$idst_user] != $score
                        ? ", score_status = 'valid'"
                        : '') . "
				WHERE id_report = '" . $id_report . "' AND id_user = '" . $idst_user . "'";
            }
            $re = $re && sql_query($query_scores);
        }

        return $re;
    }

    /**
     * @param int   $id_report the id of the report to manage
     * @param array $id_user   filter for user
     *
     * @return bool true if success false otherwise
     */
    public function roundReportScore($id_report, $id_users = false)
    {
        $re = true;
        $query_scores = '
		SELECT id_user, score, score_status
		FROM %lms_coursereport_score
		WHERE id_report = ' . $id_report . ' ';
        if ($id_users !== false) {
            $query_scores .= ' AND idUser IN ( ' . implode(',', $id_users) . ' ) ';
        }
        $re_scores = sql_query($query_scores);
        while (list($user, $score, $score_status) = sql_fetch_row($re_scores)) {
            if ($score_status == 'valid') {
                $query_scores = "
				UPDATE %lms_coursereport_score
				SET score = '" . round($score) . "'
				WHERE id_report = '" . $id_report . "' AND id_user = '" . $user . "'";
                $re = $re && sql_query($query_scores);
            }
        }

        return $re;
    }

    public function deleteReportScore($id_report)
    {
        $query_scores = "
		DELETE FROM %lms_coursereport_score
		WHERE id_report = '" . $id_report . "'";

        return sql_query($query_scores);
    }

    public function deleteReport($id_report)
    {
        $query_scores = "
		DELETE FROM %lms_coursereport
		WHERE id_report = '" . $id_report . "'";
        $re = sql_query($query_scores);

        $this->repairSequence();

        return $re;
    }

    public function checkActivityData(&$source)
    {
        if ($source['required_score'] > $source['max_score']) {
            return ['error' => true,
                'message' => Lang::t('_REQUIRED_MUST_BE_LESS_THEN_MAX', 'coursereport', 'lms'), ];
        }

        return ['error' => false, 'message' => ''];
    }

    public function addActivity($id_course, &$source)
    {
        $query_ins_report = "
		INSERT INTO %lms_coursereport
		( id_course, title, max_score, required_score, weight, show_to_user, use_for_final, source_of, id_source, sequence ) VALUES (
			'" . $id_course . "',
			'" . $source['title'] . "',
			'" . $source['max_score'] . "',
			'" . $source['required_score'] . "',
			'" . $source['weight'] . "',
			'" . $source['show_to_user'] . "',
			'" . $source['use_for_final'] . "',
			'activity',
			'0',
			'" . $this->getNextSequence() . "'
		)";

        return sql_query($query_ins_report);
    }

    public function updateActivity($id_report, $id_course, &$source)
    {
        if ($source instanceof ReportLms) {
            if ($source->getSourceOf()) {
                $source_of = $source->getSourceOf();
            } else {
                $source_of = CoursereportLms::SOURCE_OF_ACTIVITY;
            }

            if ($source->getIdSource()) {
                $id_source = $source->getIdSource();
            } else {
                $id_source = '0';
            }

            $query_upd_report = "
		UPDATE %lms_coursereport
		SET title = '" . $source->getTitle() . "',
			weight = '" . $source->getWeight() . "',
			max_score = '" . $source->getMaxScore() . "',
			required_score = '" . $source->getRequiredScore() . "',
			use_for_final = '" . $source->isUseForFinalToString() . "',
			show_to_user = '" . $source->isShowToUserToString() . "'
		WHERE id_course = '" . $id_course . "' AND id_report = '" . $id_report . "'
			AND source_of = '" . $source_of . "' AND id_source = '" . $id_source . "'";
        } else {
            $source_of = isset($source['source_of']) ? $source['source_of'] : 'activity';
            $id_source = isset($source['id_source']) ? $source['id_source'] : '0';

            $query_upd_report = "
		UPDATE %lms_coursereport
		SET title = '" . $source['title'] . "',
			weight = '" . $source['weight'] . "',
			max_score = '" . $source['max_score'] . "',
			required_score = '" . $source['required_score'] . "',
			use_for_final = '" . $source['use_for_final'] . "',
			show_to_user = '" . $source['show_to_user'] . "'
		WHERE id_course = '" . $id_course . "' AND id_report = '" . $id_report . "'
			AND source_of = '" . $source_of . "' AND id_source = '" . $id_source . "'";
        }
        // Save report modification

        return sql_query($query_upd_report);
    }

    public function deleteActivity($id_report, $id_course)
    {
        // Delete score
        if (!$this->deleteReportScore($id_report)) {
            return false;
        }

        // Delete report
        $query_del_report = "
		DELETE FROM %lms_coursereport
		WHERE id_course = '" . $id_course . "' AND id_report = '" . $id_report . "'
			AND source_of = 'activity' AND id_source = '0'";

        return sql_query($query_del_report);
    }

    public function getAllUserFinalScore($id_user, $arr_courses = false)
    {
        $re = [];
        $query_scores = "
		SELECT s.id_user, r.id_course, s.score, s.score_status
		FROM %lms_coursereport AS r
			JOIN %lms_coursereport_score AS s
		WHERE r.source_of = 'final_vote'
			AND s.id_report = r.id_report ";
        $query_scores .= " AND s.id_user = '" . $id_user . "'";
        if ($arr_courses !== false) {
            $query_scores .= ' AND r.id_course IN ( ' . implode(',', $arr_courses) . ' ) ';
        }

        if (is_array($arr_courses) && empty($arr_courses)) {
            return $re;
        }
        $re_scores = sql_query($query_scores);
        while (list($user, $id_course, $score, $score_status) = sql_fetch_row($re_scores)) {
            if ($score_status == 'valid') {
                $re[$id_course] = $score;
            }
        }

        return $re;
    }

    public function getUserFinalScore($arr_users, $arr_courses = false)
    {
        $re = [];
        $query_scores = "
		SELECT s.id_user, r.id_course, s.score, s.score_status, r.max_score
		FROM %lms_coursereport AS r
			JOIN %lms_coursereport_score AS s
            ON s.id_report = r.id_report
		WHERE r.source_of = 'final_vote'
			";
        $query_scores .= ' AND s.id_user IN ( ' . implode(',', $arr_users) . ' )';
        if ($arr_courses !== false) {
            $query_scores .= ' AND r.id_course IN ( ' . implode(',', $arr_courses) . ' ) ';
        }

        if (is_array($arr_courses) && empty($arr_courses)) {
            return $re;
        }
        $re_scores = sql_query($query_scores);
        while (list($user, $id_course, $score, $score_status, $max_score) = sql_fetch_row($re_scores)) {
            if ($score_status == 'valid') {
                $re[$user][$id_course]['score'] = $score;
                $re[$user][$id_course]['max_score'] = $max_score;
            }
        }

        return $re;
    }

    public function getUserFinalScore2($arr_users, $arr_courses = false)
    {
        $re = [];
        
        if ((!is_array($arr_courses) || empty($arr_courses)) || (is_array($arr_courses) && empty($arr_courses))) {
            return $re;
        }
        require_once _lms_ . '/models/CoursestatsLms.php';
        $courseStats = new CoursestatsLms();

        foreach ($arr_courses as $id_course) {
            $lo_list = $courseStats->getCourseLOs($id_course);
            $max_score = count($lo_list) ?? 0;
            $score = 0;

            if(!empty($lo_list) && !empty($arr_users)){
                $query = "SELECT * FROM %lms_commontrack as c WHERE idReference IN (" . implode(',', array_keys($lo_list)) . ") AND idUser IN (" . implode(',', $arr_users) . ")";
                $res = sql_query($query);
                if ($res) {
                    while ($row = sql_fetch_assoc($res)) {
                        $userId = $row['idUser'];

                        if (!isset($re[$userId][$id_course]['score'])) {
                            $re[$userId][$id_course]['score'] = 0;
                        }

                        if ($row['status'] == 'completed' || $row['status'] == 'passed') {
                            ++$re[$userId][$id_course]['score'];
                        }

                        $re[$userId][$id_course]['max_score'] = $max_score;

                        $re[$userId][$id_course]['score_percent'] = $max_score > 0
                            ? round(($re[$userId][$id_course]['score'] / $max_score) * 100, 2)
                            : 0;
                    }
                }
            }
            
        }

        return $re;
    }

    /**
     * @param int $id_course the id of the course to be deleted
     *
     * @return bool true if success false otherwise
     */
    public function deleteAllReports($id_course)
    {
        //validate input
        if ((int) $id_course <= 0) {
            return false;
        }

        $db = \Tangerine365\db\DbConn::getInstance();

        $db->start_transaction();

        //get all existing report for the course
        $arr_id_report = [];
        $query = 'SELECT id_report FROM %lms_coursereport WHERE id_course = ' . (int) $id_course;
        $res = $db->query($query);
        while (list($id_report) = $db->fetch_row($res)) {
            $arr_id_report[] = $id_report;
        }

        //delete all reports scores
        if (!empty($arr_id_report)) {
            $query = 'DELETE FROM %lms_coursereport_score WHERE id_report IN (' . implode(',', $arr_id_report) . ')';
            $res = $db->query($query);
            if (!$res) {
                $db->rollback();

                return false;
            }
        }

        //delete course reports
        $query = "DELETE FROM %lms_coursereport WHERE id_course = '" . (int) $id_course . "'";
        $res = $db->query($query);
        if (!$res) {
            $db->rollback();

            return false;
        }

        $db->commit();

        return true;
    }

    /** how a SCORM item is put in the grade book when nobody chose otherwise: out of 100, every item counts the same, the learners see it */
    public const SCORM_DEFAULT_MAX_SCORE = 100;
    public const SCORM_DEFAULT_WEIGHT = 1;

    /**
     * The SCORM items of the course that can be put in the grade book: the ones with something to launch (a folder of a package has nothing to track),
     * with the title of their learning object, the pass mark written in the package (adlcp:masteryscore, 0 when there is none) and whether the grade
     * book of the course has them already.
     *
     * @return array[] each: id_item, id_org, lo_title, item_title, mastery, in_book
     */
    public function getScormItems(): array
    {
        $idCourse = (int) $this->idCourse;

        $inBook = [];
        $re = sql_query('SELECT id_source FROM %lms_coursereport WHERE id_course = ' . $idCourse . " AND source_of = 'scoitem'");
        while ($re && ([$idSource] = sql_fetch_row($re))) {
            $inBook[(int) $idSource] = true;
        }

        $items = [];
        $re = sql_query(
            'SELECT s.idscorm_item, s.title, s.adlcp_masteryscore, o.idOrg, o.title AS lo_title'
            . ' FROM %lms_scorm_items s'
            . " JOIN %lms_organization o ON o.objectType = 'scormorg' AND o.idResource = s.idscorm_organization"
            . ' WHERE o.idCourse = ' . $idCourse
            . " AND s.identifierref IS NOT NULL AND s.identifierref <> ''"
            . ' ORDER BY o.idOrg, s.idscorm_item'
        );
        while ($re && ($row = sql_fetch_assoc($re))) {
            $items[] = [
                'id_item' => (int) $row['idscorm_item'],
                'id_org' => (int) $row['idOrg'],
                'lo_title' => (string) $row['lo_title'],
                'item_title' => (string) $row['title'],
                'mastery' => is_numeric($row['adlcp_masteryscore']) ? (float) $row['adlcp_masteryscore'] : 0.0,
                'in_book' => isset($inBook[(int) $row['idscorm_item']]),
            ];
        }

        return $items;
    }

    /**
     * Put SCORM items in the grade book of the course, as the "Add SCORM results" page does for one item. An item that is in the grade book already
     * is left as it is. Nothing of the tracking of the learners is read or written here: the result of a SCORM item is read from its tracking record
     * every time the grade book is shown.
     *
     * @param array[]    $items         rows of getScormItems() to add
     * @param float      $maxScore      the highest score of each item
     * @param float|null $requiredScore the score needed, for every item; null: the pass mark written in the package, or 0 when it has none
     *
     * @return array ['added' => int, 'skipped' => int, 'failed' => int, 'titles' => string[]]
     */
    public function addScormItems(array $items, float $maxScore, ?float $requiredScore, int $weight, bool $showToUser, bool $useForFinal): array
    {
        $idCourse = (int) $this->idCourse;
        $result = ['added' => 0, 'skipped' => 0, 'failed' => 0, 'titles' => []];

        // the new rows are numbered from the row of the final score, so that row has to be there
        [$hasFinal] = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_coursereport WHERE id_course = ' . $idCourse . " AND source_of = 'final_vote'"));
        if ((int) $hasFinal === 0) {
            $this->addFinalVoteToReport();
        }

        $present = [];
        foreach ($this->getScormItems() as $item) {
            if ($item['in_book']) {
                $present[$item['id_item']] = true;
            }
        }

        foreach ($items as $item) {
            if (isset($present[$item['id_item']])) {
                ++$result['skipped'];
                continue;
            }
            $title = $item['lo_title'];
            if ($item['item_title'] !== '' && $item['item_title'] !== $item['lo_title']) {
                $title .= ' - ' . $item['item_title'];
            }
            $required = $requiredScore ?? $item['mastery'];

            $ok = sql_query(
                'INSERT INTO %lms_coursereport ( id_course, title, max_score, required_score, weight, show_to_user, use_for_final, source_of, id_source, sequence ) VALUES ('
                . $idCourse . ", '" . sql_escape_string(strip_tags($title)) . "', '" . $maxScore . "', '" . $required . "', '" . $weight . "', '"
                . ($showToUser ? 'true' : 'false') . "', '" . ($useForFinal ? 'true' : 'false') . "', 'scoitem', '"
                . (int) $item['id_item'] . "', '" . (int) $this->getNextSequence() . "')"
            );
            if ($ok) {
                ++$result['added'];
                $result['titles'][] = strip_tags($title);
                $present[$item['id_item']] = true;
            } else {
                ++$result['failed'];
            }
        }

        return $result;
    }

    /**
     * Every SCORM item of the course is in the grade book, and the grade book has no row for an item that is not in the course any more. Called when the
     * grade book is shown (the same way the tests of the course are kept in it) and when a SCORM object is added to a course, so nobody has to add them
     * by hand. A row that is there is never changed: its weight, whether the learners see it and whether it counts in the final score stay as the
     * teacher left them.
     *
     * @return array ['added' => int, 'removed' => int]
     */
    public function syncScormItems(): array
    {
        $idCourse = (int) $this->idCourse;
        $changes = ['added' => 0, 'removed' => 0];
        if ($idCourse <= 0) {
            return $changes;
        }

        $missing = array_values(array_filter($this->getScormItems(), static function ($item) {
            return !$item['in_book'];
        }));
        if ($missing) {
            $changes['added'] = $this->addScormItems($missing, (float) self::SCORM_DEFAULT_MAX_SCORE, null, self::SCORM_DEFAULT_WEIGHT, true, true)['added'];
        }

        // rows of items that are not in the course any more (the object was deleted): any item of a SCORM object of the course keeps its row
        $ids = [];
        $re = sql_query(
            'SELECT s.idscorm_item FROM %lms_scorm_items s'
            . " JOIN %lms_organization o ON o.objectType = 'scormorg' AND o.idResource = s.idscorm_organization"
            . ' WHERE o.idCourse = ' . $idCourse
        );
        while ($re && ([$idItem] = sql_fetch_row($re))) {
            $ids[] = (int) $idItem;
        }
        $stale = [];
        $re = sql_query('SELECT id_report, id_source FROM %lms_coursereport WHERE id_course = ' . $idCourse . " AND source_of = 'scoitem'");
        while ($re && ($row = sql_fetch_assoc($re))) {
            if (!in_array((int) $row['id_source'], $ids, true)) {
                $stale[] = (int) $row['id_report'];
            }
        }
        if ($stale) {
            sql_query('DELETE FROM %lms_coursereport WHERE id_course = ' . $idCourse . ' AND id_report IN (' . implode(',', $stale) . ')');
            $changes['removed'] = count($stale);
            $this->repairSequence();
        }

        return $changes;
    }
}
