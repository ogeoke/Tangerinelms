<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.compliance.php';
require_once _lms_ . '/lib/lib.analytics.php';
require_once _lms_ . '/lib/lib.reportstats.php';

/**
 * Learner engagement, course effectiveness and skills gap.
 *
 * A sub-admin only sees their own users and courses (the admin dashboard's scope). Every figure is added up by the database (GROUP BY) and finished by AnalyticsMath; dates are
 * grouped by calendar day (CAST AS DATE) and the week, weekday and day counts are made in PHP, so the same SQL runs on
 * MSSQL and MySQL. The one engine specific piece is the hour of a session.
 */
class AnalyticsAlms extends Model
{
    const LEVEL_STUDENT = 3;

    /** @var array|false user ids the admin can see, false = all */
    protected $usersFilter = false;

    /** @var array|false course ids the admin can see, false = all */
    protected $coursesFilter = false;

    // user ids per IN (...) list
    const CHUNK = 500;

    /** @var int start of today */
    protected $today;

    public function __construct()
    {
        parent::__construct();
        $this->loadAdminScope();
        $this->today = strtotime('today');
    }

    public function today()
    {
        return $this->today;
    }

    // ---- engagement ---------------------------------------------------------------------------------------

    /**
     * @param int $days  period (AnalyticsMath::PERIODS), ending today
     * @param int $idOrg department, 0 = all
     *
     * @return array summary, logins (buckets), weeks, weekdays, hours, idle (overdue learners with no recent activity)
     */
    public function getEngagement($days, $idOrg = 0)
    {
        $from = AnalyticsMath::periodStart($days, $this->today);
        $to = date('Y-m-d', $this->today);

        // last login of every learner, grouped by day
        $logins = [];
        $res = sql_query('SELECT CAST(u.lastenter AS DATE), COUNT(*) FROM %adm_user u WHERE 1 = 1' . $this->learnerCondition($idOrg)
            . ' GROUP BY CAST(u.lastenter AS DATE)');
        while ($res && (list($date, $count) = sql_fetch_row($res))) {
            $key = AnalyticsMath::cleanDate($date) ?? '';
            $logins[$key] = ($logins[$key] ?? 0) + (int) $count;
        }
        $buckets = AnalyticsMath::loginBuckets($logins, $this->today);

        // learning sessions of the period
        $sessions = ' FROM %lms_tracksession WHERE enterTime >= \'' . $from . '\' AND idUser IN (SELECT u.idst FROM %adm_user u WHERE 1 = 1'
            . $this->learnerCondition($idOrg) . ')'
            . getTenantQuery('%lms_tracksession')
            . $this->scopeCondition(null, 'idCourse');

        $days_count = [];
        $res = sql_query('SELECT CAST(enterTime AS DATE), COUNT(*)' . $sessions . ' GROUP BY CAST(enterTime AS DATE)');
        while ($res && (list($date, $count) = sql_fetch_row($res))) {
            $key = AnalyticsMath::cleanDate($date);
            if ($key !== null) {
                $days_count[$key] = ($days_count[$key] ?? 0) + (int) $count;
            }
        }

        $hourExpr = isMssql() ? 'DATEPART(hour, enterTime)' : 'HOUR(enterTime)';
        $hours = [];
        $res = sql_query('SELECT ' . $hourExpr . ', COUNT(*)' . $sessions . ' GROUP BY ' . $hourExpr);
        while ($res && (list($hour, $count) = sql_fetch_row($res))) {
            $hours[(int) $hour] = ($hours[(int) $hour] ?? 0) + (int) $count;
        }

        list($active) = sql_fetch_row(sql_query('SELECT COUNT(DISTINCT idUser)' . $sessions));
        list($seconds) = sql_fetch_row(sql_query('SELECT SUM(UNIX_TIMESTAMP(lastTime) - UNIX_TIMESTAMP(enterTime))' . $sessions . ' AND lastTime >= enterTime'));

        return [
            'from' => $from,
            'to' => $to,
            'summary' => AnalyticsMath::engagementSummary($buckets, (int) $active, (int) $seconds),
            'logins' => $buckets,
            'learners' => array_sum($buckets),
            'weeks' => AnalyticsMath::sessionsPerWeek($days_count, $from, $to),
            'weekdays' => AnalyticsMath::weekdayTotals($days_count),
            'hours' => AnalyticsMath::hourTotals($hours),
            'sessions' => array_sum($days_count),
            'idle' => $this->getOverdueIdleLearners($idOrg),
        ];
    }

    /**
     * Learners with overdue courses who have not logged in or learned for more than 30 days (or never).
     */
    public function getOverdueIdleLearners($idOrg = 0)
    {
        $overdue = $this->getOverdueEnrolments($idOrg);
        $ids = array_values(array_unique(array_column($overdue, 'idUser')));

        $logins = [];
        $sessions = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $list = implode(',', array_map('intval', $chunk));
            $res = sql_query('SELECT idst, lastenter FROM %adm_user WHERE idst IN (' . $list . ')');
            while ($res && (list($id, $date) = sql_fetch_row($res))) {
                $logins[(int) $id] = $date;
            }
            $res = sql_query('SELECT idUser, MAX(enterTime) FROM %lms_tracksession WHERE idUser IN (' . $list . ')'
                . getTenantQuery('%lms_tracksession') . ' GROUP BY idUser');
            while ($res && (list($id, $date) = sql_fetch_row($res))) {
                $sessions[(int) $id] = $date;
            }
        }

        $last = [];
        foreach ($ids as $id) {
            $last[$id] = AnalyticsMath::lastActivity($logins[$id] ?? null, $sessions[$id] ?? null);
        }

        return AnalyticsMath::overdueIdleLearners($overdue, $last, $this->today);
    }

    // ---- course effectiveness -----------------------------------------------------------------------------

    /**
     * Courses with the enrolments made in the period, courses that need attention first.
     *
     * @param int $days     period, ending today
     * @param int $idOrg    department, 0 = all
     * @param int $idCourse one course, 0 = all
     *
     * @return array from, to, courses (rows, see below), funnel
     *               course rows: idCourse, name, enrolled, started, completed, start_rate, completion_rate, avg_days, avg_score,
     *               test_pass_rate, attempts, attempts_per_learner, certificates
     */
    public function getCourseEffectiveness($days, $idOrg = 0, $idCourse = 0)
    {
        $from = AnalyticsMath::periodStart($days, $this->today);
        $learnerStates = _CUS_SUBSCRIBED . ', ' . _CUS_BEGIN . ', ' . _CUS_END;
        $begin = _CUS_BEGIN;
        $end = _CUS_END;

        // enrolments made in the period, learners only
        $cohortFrom = ' FROM %lms_courseuser cu JOIN %lms_course c ON c.idCourse = cu.idCourse JOIN %adm_user u ON u.idst = cu.idUser';
        $cohortWhere = ' WHERE cu.level = ' . self::LEVEL_STUDENT . ' AND cu.status IN (' . $learnerStates . ') AND u.valid = 1'
            . ' AND cu.date_inscr >= \'' . $from . '\''
            . getTenantQuery('%lms_courseuser', 'cu')
            . getTenantQuery('%adm_user', 'u')
            . ($idOrg > 0 ? ' AND cu.idUser IN (' . $this->departmentUsersSubquery((int) $idOrg) . ')' : '')
            . ($idCourse > 0 ? ' AND cu.idCourse = ' . (int) $idCourse : '')
            . $this->scopeCondition('cu.idUser', 'cu.idCourse');

        $courses = [];
        $res = sql_query('SELECT cu.idCourse, COUNT(*),'
            . " SUM(CASE WHEN cu.status IN ($begin, $end) THEN 1 ELSE 0 END),"
            . " SUM(CASE WHEN cu.status = $end THEN 1 ELSE 0 END),"
            . " SUM(CASE WHEN cu.status = $end AND cu.score_given IS NOT NULL THEN cu.score_given ELSE 0 END),"
            . " SUM(CASE WHEN cu.status = $end AND cu.score_given IS NOT NULL THEN 1 ELSE 0 END)"
            . $cohortFrom . $cohortWhere . ' GROUP BY cu.idCourse');
        while ($res && (list($id, $enrolled, $started, $completed, $scoreSum, $scoreN) = sql_fetch_row($res))) {
            $courses[(int) $id] = [
                'idCourse' => (int) $id, 'name' => '',
                'enrolled' => (int) $enrolled, 'started' => (int) $started, 'completed' => (int) $completed,
                'score_sum' => (float) $scoreSum, 'score_n' => (int) $scoreN,
                'days_sum' => 0, 'days_n' => 0, 'certificates' => 0,
            ];
        }

        if (!empty($courses)) {
            // names apart: a text column cannot be grouped on MSSQL
            $res = sql_query('SELECT idCourse, code, name FROM %lms_course WHERE idCourse IN (' . implode(',', array_keys($courses)) . ')');
            while ($res && (list($id, $code, $name) = sql_fetch_row($res))) {
                $courses[(int) $id]['name'] = ($code !== '' && $code !== null ? '[' . $code . '] ' : '') . $name;
            }
        }

        if (!empty($courses)) {
            // days from enrolment to completion, by distinct pair of dates (the days are counted in PHP)
            $pairs = [];
            $res = sql_query('SELECT cu.idCourse, CAST(cu.date_inscr AS DATE), CAST(cu.date_complete AS DATE), COUNT(*)'
                . $cohortFrom . $cohortWhere . " AND cu.status = $end AND cu.date_complete IS NOT NULL"
                . ' GROUP BY cu.idCourse, CAST(cu.date_inscr AS DATE), CAST(cu.date_complete AS DATE)');
            while ($res && (list($id, $enrolled, $completed, $count) = sql_fetch_row($res))) {
                $pairs[(int) $id][] = [$enrolled, $completed, (int) $count];
            }
            foreach ($pairs as $id => $list) {
                list($courses[$id]['days_sum'], $courses[$id]['days_n']) = AnalyticsMath::daysToComplete($list);
            }

            // learners of these enrolments who were issued a certificate for the course
            $res = sql_query('SELECT cu.idCourse, COUNT(DISTINCT cu.idUser)' . $cohortFrom
                . ' JOIN %lms_certificate_assign ca ON ca.id_user = cu.idUser AND ca.id_course = cu.idCourse'
                . $cohortWhere . ' GROUP BY cu.idCourse');
            while ($res && (list($id, $count) = sql_fetch_row($res))) {
                $courses[(int) $id]['certificates'] = (int) $count;
            }

            // tests: all results of the learners in scope for these courses, whenever they were enrolled
            $users = null;
            if ($idOrg > 0 || $this->usersFilter !== false) {
                $users = [];
                $res = sql_query('SELECT DISTINCT cu.idUser' . $cohortFrom . $cohortWhere);
                while ($res && (list($id) = sql_fetch_row($res))) {
                    $users[] = (int) $id;
                }
            }
            $tests = AnalyticsMath::testsByCourse(ReportStats::tests($users, array_keys($courses)));
        } else {
            $tests = [];
        }

        $rows = [];
        foreach ($courses as $id => $c) {
            $c['tests'] = $tests[$id] ?? null;
            $rows[] = ['idCourse' => $id, 'name' => $c['name']] + AnalyticsMath::courseMetrics($c);
        }
        $rows = AnalyticsMath::sortNeedsAttention($rows);

        return [
            'from' => $from,
            'to' => date('Y-m-d', $this->today),
            'courses' => $rows,
            'funnel' => AnalyticsMath::funnel($rows),
        ];
    }

    // ---- skills gap ---------------------------------------------------------------------------------------

    /**
     * Whether the learner skills table (made by the CV import) exists in this database.
     */
    public function skillsAvailable()
    {
        return sql_column_exists('core_user_skill', 'skill_name');
    }

    /**
     * @param int $idOrg department, 0 = all
     *
     * @return array learners (with at least one skill), skills (AnalyticsMath::skillsGap rows), catalogue (number of courses)
     */
    public function getSkillsGap($idOrg = 0)
    {
        $from = ' FROM %adm_user_skill s JOIN %adm_user u ON u.idst = s.user_idst WHERE 1 = 1' . $this->learnerCondition($idOrg);

        $rows = [];
        $res = sql_query('SELECT s.skill_name, s.skill_level, s.want_to_develop, COUNT(*)' . $from
            . ' GROUP BY s.skill_name, s.skill_level, s.want_to_develop');
        while ($res && (list($name, $level, $want, $count) = sql_fetch_row($res))) {
            $rows[] = ['skill_name' => $name, 'skill_level' => $level, 'want' => (int) (bool) $want, 'n' => (int) $count];
        }
        list($learners) = sql_fetch_row(sql_query('SELECT COUNT(DISTINCT s.user_idst)' . $from));

        // the catalogue: courses that are open for learners
        $courses = [];
        $res = sql_query('SELECT c.idCourse, c.name, c.description FROM %lms_course c WHERE c.status IN (' . CST_AVAILABLE . ', ' . CST_EFFECTIVE . ')'
            . getTenantQuery('%lms_course', 'c')
            . $this->scopeCondition(null, 'c.idCourse'));
        while ($res && (list($id, $name, $description) = sql_fetch_row($res))) {
            $courses[(int) $id] = $name . ' ' . $description;
        }

        return [
            'learners' => (int) $learners,
            'skills' => AnalyticsMath::skillsGap($rows, $courses),
            'catalogue' => count($courses),
        ];
    }

    // ---- shared -------------------------------------------------------------------------------------------

    /**
     * Sub-admins only see their own users and courses: same rules as the admin dashboard.
     */
    protected function loadAdminScope()
    {
        require_once _adm_ . '/models/DashboardAdm.php';
        $dashboard = new DashboardAdm();

        $users = $dashboard->getUsersFilter();
        $courses = $dashboard->getCoursesFilter();
        $this->usersFilter = $users === false ? false : array_map('intval', (array) $users);
        $this->coursesFilter = $courses === false ? false : array_map('intval', (array) $courses);
    }

    /**
     * Learner enrolments that are overdue (see ComplianceRules for when an enrolment is due).
     *
     * @return array rows: idUser, userid, name, idCourse, course, due, state, days_overdue
     */
    protected function getOverdueEnrolments($idOrg = 0)
    {
        $query = 'SELECT cu.idUser, u.userid, u.firstname, u.lastname, cu.idCourse, c.code, c.name,'
            . ' cu.status, cu.date_first_access, cu.date_expire_validity, c.date_end, c.valid_time'
            . ' FROM %lms_courseuser cu'
            . ' JOIN %lms_course c ON c.idCourse = cu.idCourse'
            . ' JOIN %adm_user u ON u.idst = cu.idUser'
            . ' WHERE cu.level = ' . self::LEVEL_STUDENT
            . ' AND cu.status IN (' . _CUS_SUBSCRIBED . ', ' . _CUS_BEGIN . ')' // a completed course is never overdue
            . ' AND u.valid = 1'
            . getTenantQuery('%lms_courseuser', 'cu')
            . getTenantQuery('%adm_user', 'u')
            . ((int) $idOrg > 0 ? ' AND cu.idUser IN (' . $this->departmentUsersSubquery((int) $idOrg) . ')' : '')
            . $this->scopeCondition('cu.idUser', 'cu.idCourse');

        $rows = [];
        $res = sql_query($query);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $due = ComplianceRules::dueDate($row);
            if (ComplianceRules::state((int) $row['status'], $due, $this->today) !== ComplianceRules::STATE_OVERDUE) {
                continue;
            }
            $rows[] = [
                'idUser' => (int) $row['idUser'],
                'userid' => ltrim((string) $row['userid'], '/'),
                'name' => trim($row['firstname'] . ' ' . $row['lastname']),
                'idCourse' => (int) $row['idCourse'],
                'course' => ($row['code'] !== '' && $row['code'] !== null ? '[' . $row['code'] . '] ' : '') . $row['name'],
                'due' => date('Y-m-d', $due),
                'state' => ComplianceRules::STATE_OVERDUE,
                'days_overdue' => max(0, ComplianceRules::daysBetween($due, $this->today)),
            ];
        }

        return $rows;
    }

    /**
     * @return array idOrg => name in the user language (any language as fallback)
     */
    public function getDepartmentNames(array $ids)
    {
        $ids = array_filter(array_map('intval', $ids));
        if (empty($ids)) {
            return [];
        }
        $lang = Lang::get();
        $names = [];
        $res = sql_query('SELECT id_dir, lang_code, translation FROM %adm_org_chart WHERE id_dir IN (' . implode(',', $ids) . ')');
        while ($res && (list($id, $code, $translation) = sql_fetch_row($res))) {
            if ($translation !== '' && (!isset($names[$id]) || $code === $lang)) {
                $names[(int) $id] = $translation;
            }
        }

        return $names;
    }

    /**
     * Every department in tree order, for a select: idOrg => name indented by level.
     */
    public function getDepartmentOptions()
    {
        $nodes = [];
        // a tenant's departments are the branch under the tenant's own node: never another tenant's
        $tenant = function_exists('isCloudInstance') && isCloudInstance() && isTenantInstance() ? (int) getCurrentTenantId() : 0;
        $res = sql_query($tenant > 0
            ? 'SELECT n.idOrg, n.lev, n.code FROM %adm_org_chart_tree n JOIN %adm_org_chart_tree t ON t.idOrg = ' . $tenant
                . ' WHERE n.iLeft >= t.iLeft AND n.iRight <= t.iRight ORDER BY n.iLeft'
            : 'SELECT idOrg, lev, code FROM %adm_org_chart_tree ORDER BY iLeft');
        while ($res && (list($idOrg, $lev, $code) = sql_fetch_row($res))) {
            $nodes[(int) $idOrg] = [(int) $lev, (string) $code];
        }
        $names = $this->getDepartmentNames(array_keys($nodes));
        $minLevel = empty($nodes) ? 0 : min(array_column($nodes, 0));

        $options = [];
        foreach ($nodes as $idOrg => [$lev, $code]) {
            $options[$idOrg] = str_repeat("\u{00A0}\u{00A0}\u{00A0}", max(0, $lev - $minLevel)) . ($names[$idOrg] ?? $code);
        }

        return $options;
    }

    /**
     * @return array idCourse => name of the courses the admin can see
     */
    public function getCourses()
    {
        $query = 'SELECT c.idCourse, c.code, c.name FROM %lms_course c WHERE 1 = 1'
            . getTenantQuery('%lms_course', 'c')
            . $this->scopeCondition(null, 'c.idCourse')
            . ' ORDER BY c.name';
        $courses = [];
        $res = sql_query($query);
        while ($res && (list($id, $code, $name) = sql_fetch_row($res))) {
            $courses[(int) $id] = ($code !== '' ? '[' . $code . '] ' : '') . $name;
        }

        return $courses;
    }

    protected function departmentUsersSubquery($idOrg)
    {
        return 'SELECT gm.idstMember FROM %adm_group_members gm'
            . ' JOIN %adm_org_chart_tree n ON n.idst_oc = gm.idst'
            . ' JOIN %adm_org_chart_tree d ON n.iLeft >= d.iLeft AND n.iRight <= d.iRight'
            . ' WHERE d.idOrg = ' . (int) $idOrg;
    }

    protected function scopeCondition($userField, $courseField)
    {
        $sql = '';
        if ($userField !== null && $this->usersFilter !== false) {
            $sql .= empty($this->usersFilter) ? ' AND 1 = 0' : ' AND ' . $userField . ' IN (' . implode(',', $this->usersFilter) . ')';
        }
        if ($courseField !== null && $this->coursesFilter !== false) {
            $sql .= empty($this->coursesFilter) ? ' AND 1 = 0' : ' AND ' . $courseField . ' IN (' . implode(',', $this->coursesFilter) . ')';
        }

        return $sql;
    }


    /**
     * Condition on %adm_user u: active learners the admin can see, in the department (sub-departments included).
     */
    protected function learnerCondition($idOrg)
    {
        return " AND u.valid = 1 AND u.userid <> '/Anonymous'"
            . getTenantQuery('%adm_user', 'u')
            . ((int) $idOrg > 0 ? ' AND u.idst IN (' . $this->departmentUsersSubquery((int) $idOrg) . ')' : '')
            . $this->scopeCondition('u.idst', null);
    }
}
