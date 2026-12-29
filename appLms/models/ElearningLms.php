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

defined("IN_TANGERINE365") or exit("Direct access is forbidden.");

class ElearningLms extends Model
{
    protected $_t_order = false;

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * This function return the correct order to use when you wish to diplay the a
     * course list for the user.
     *
     * @param <array> $t_name the table name to use as a prefix for the field, if false is passed no prefix will e used
     *                            we need a prefix for the course user rows and a prefix for the course table
     *                            array('u', 'c')
     *
     * @return string the order to use in a ORDER BY clausole
     */
    protected function _resolveOrder($t_name = ["", ""])
    {
        // read order for the course from database
        if ($this->_t_order === false) {
            $t_order = Tangerine365\lib\Get::sett("tablist_mycourses", false);
            if ($t_order !== false) {
                $arr_order_course = explode(",", $t_order);
                $arr_temp = [];
                foreach ($arr_order_course as $value) {
                    switch ($value) {
                        case "status":
                            $arr_temp[] = " ?u.status ";
                            break;
                        case "code":
                            $arr_temp[] = " ?c.code ";
                            break;
                        case "name":
                            $arr_temp[] = " ?c.name ";
                            break;
                    }
                }
                $t_order = implode(", ", $arr_temp);
            } else {
                $t_order = "?u.status, ?c.name";
            }
            // save a class copy of the resolved list
            $this->_t_order = $t_order;
        }
        foreach ($t_name as $key => $value) {
            if (!empty($value)) {
                $t_name[$key] = $value . ".";
            }
        }

        return str_replace(["?u.", "?c."], $t_name, $this->_t_order);
    }

    public function compileWhere($conditions, $params)
    {
        if (!is_array($conditions)) {
            return "1";
        }

        $where = [];
        $find = array_keys($params);
        foreach ($conditions as $value) {
            $where[] = str_replace($find, $params, $value);
        }

        return implode(" AND ", $where);
    }

    /**
     * @param bool $details false returns the course rows only, without the category, custom field, enrolment count and
     *                      first learning object lookups (for callers that only need to know which courses match)
     *
     * @throws Exception
     */
    public function findAll($conditions, $params, $orderBy='', $limit='', $details = true)
    {
        $db = \Tangerine365\db\DbConn::getInstance();

        if(!empty($orderBy)){
            if(is_array($orderBy)){
                $orderBy = implode(',', $orderBy);
            }
        }
        // exclude course belonging to pathcourse in which the user is enrolled as a student
        $learning_path_enroll = $this->getUserCoursePathCourses(
            $params[":id_user"]
        );
        $exclude_pathcourse = "";
        if (
            count($learning_path_enroll) > 1 &&
            Tangerine365\lib\Get::sett("on_path_in_mycourses") == "off"
        ) {
            $exclude_path_course =
                "select idCourse from learning_courseuser where idUser=" .
                $params[":id_user"] .
                " and level <= 3 and idCourse in (" .
                implode(",", $learning_path_enroll) .
                ")";
            $rs = $db->query($exclude_path_course);
            $excl = [];
            foreach ($rs as $d) {
                $excl[] = $d["idCourse"];
            }
            if (count($excl) > 0) {
                $exclude_pathcourse =
                    " and c.idCourse not in (" . implode(",", $excl) . " )";
            }
        }

        $commonLabel = $this->session->get("id_common_label");

        $whereClause = " WHERE " .
            $this->compileWhere($conditions, $params) .
            ($commonLabel > 0
                ? " AND c.idCourse IN (SELECT id_course FROM %lms_label_course WHERE id_common_label = '" .
                    $commonLabel .
                    "')"
                : "") .
            $exclude_pathcourse .
            " ORDER BY " . (!empty($orderBy) ? $orderBy.", " : '') .
            $this->_resolveOrder(["cu", "c"]);

        if(str_contains($limit, 'LIMIT')){
            $whereClause .= $limit;
        }

        $query = getQuery('ElearningLms','findAll', ['limit'=>$limit]) . $whereClause;

        $rs = $db->query($query);
        if (!$details) {
            $result = [];
            foreach ($rs as $data) {
                if ((int) $data["show_rules"] !== 3) {
                    $result[$data["idCourse"]] = $data;
                }
            }

            return $result;
        }

        require_once _adm_ . "/lib/lib.customfield.php";
        $cf = new CustomFieldList();
        $cf->setFieldArea("COURSE");
        $has_custom = $cf->getNumberFieldbyArea() > 0;

        $result = [];
        $courses = [];
        foreach ($rs as $data) {
            $data["enrolled"] = 0;
            $data["numof_waiting"] = 0;
            $data["first_lo_type"] = false;
            $data["nameCategory"] = $this->getCategory($data["idCategory"]);
            if ($has_custom) {
                $data["custom_fields"] = $cf->playFieldsFlat($data["idCourse"]);
            }

            if((int)$data["show_rules"] !== 3){
                $courses[] = $data["idCourse"];
                $result[$data["idCourse"]] = $data;
            }
        }

        if (!empty($courses)) {
            // find subscriptions
            $re_enrolled = $db->query(
                "SELECT c.idCourse, COUNT(*) as numof_associated, SUM(waiting) as numof_waiting" .
                    " FROM %lms_course AS c " .
                    " JOIN %lms_courseuser AS cu ON (c.idCourse = cu.idCourse) " .
                    " WHERE c.idCourse IN (" .
                    implode(",", $courses) .
                    ") " .
                    " GROUP BY c.idCourse"
            );
            foreach ($re_enrolled as $data) {
                $result[$data["idCourse"]]["enrolled"] =
                    $data["numof_associated"] - $data["numof_waiting"];
                $result[$data["idCourse"]]["numof_waiting"] =
                    $data["numof_waiting"];
            }

            //3562 Grifo multimedia - LR
            // $query_lo =
            //     "select org.idOrg, org.idCourse, org.objectType from (SELECT o.idOrg, o.idCourse, o.objectType
            //               FROM %lms_organization AS o WHERE o.objectType != '' AND o.idCourse IN (" .
            //     implode(",", $courses) .
            //     ') ORDER BY o.path) as org
            //               GROUP BY org.idCourse ';

            $query_lo ="WITH OrderedOrg AS (
                SELECT o.idOrg, o.idCourse, o.objectType,
                        ROW_NUMBER() OVER (ORDER BY o.path) AS rn
                FROM learning_organization AS o
                WHERE o.objectType != '' AND o.idCourse IN (" .implode(",", $courses) .")
            )
            SELECT org.idOrg, org.idCourse, org.objectType
            FROM OrderedOrg AS org
            WHERE org.rn = 1";

            // find first LO type
            $re_firstlo = $db->query($query_lo);
            foreach ($re_firstlo as $data) {
                $result[$data["idCourse"]]["first_lo_type"] =
                    $data["objectType"];
            }
        }

        return $result;
    }

    public function getFilterYears($id_user): array
    {
        $output = [0 => Lang::t("_ALL_YEARS", "course")];
        $db = \Tangerine365\db\DbConn::getInstance();

        $query =
            "SELECT DISTINCT YEAR(cu.date_inscr) AS inscr_year " .
            " FROM %lms_courseuser AS cu " .
            " WHERE cu.idUser = " .
            (int) $id_user .
            " ORDER BY inscr_year ASC";

        $res = $db->query($query);
        if ($res && $db->num_rows($res) > 0) {
            foreach ($res as $row) {
                $inscr_year = $row["inscr_year"];

                if (empty($inscr_year) || $inscr_year == 0) {
                    //$output["no-data"] = Lang::t("_NO_COURSE_DATA", "course");
                } else {
                    $output[$inscr_year] = $inscr_year;
                }
            }
        }

        return $output;
    }

    //** Calculates the course states **
    public function getFilterStatusCourse($id_user): array
    {
        $output["all"] = Lang::t("_ALL_OPEN", "course");

        $db = \Tangerine365\db\DbConn::getInstance();

        $query = getQuery('ElearningLms','getFilterStatusCourse', ['id_user' => $id_user]);

        $res = $db->query($query);
        if ($res && $db->num_rows($res) > 0) {
            foreach ($res as $row) {
                $status_course = $row["status_course"];
                switch ($status_course) {
                    case 0:
                        $output[$status_course] = Lang::t("_NEW", "standard");
                        break;
                    case 1:
                        $output[$status_course] = Lang::t(
                            "_USER_STATUS_BEGIN",
                            "standard"
                        );
                        break;
                    case 2:
                        $output[$status_course] = Lang::t(
                            "_COMPLETED",
                            "standard"
                        );
                        break;
                }
            }
        }

        return $output;
    }

    // LR: list category of subscription
    public function getListCategory($idUser, $completePath = true): array
    {
        $db = \Tangerine365\db\DbConn::getInstance();

        $query =
            'SELECT idCategory,path from %lms_category where idCategory in (
      						SELECT distinct idCategory from %lms_course as c,%lms_courseuser as cu where cu.idUser=' .
            $idUser .
            ' and cu.idCourse=c.idCourse)
       						ORDER BY path ASC';

        $res = $db->query($query);
        $output=[];
        if ($res && $db->num_rows($res) > 0) {
            define('test_lms',true);
            while($row = sql_fetch_array($res)) {
                $idCategory = $row["idCategory"];
                $path = $row["path"];
                if ($completePath) {
                    $category = str_replace("/root/", "", $path);
                } else {
                    $category = explode("/", $path);
                }
                $output[$idCategory] = $category[count($category) - 1];
            }
            natcasesort($output);
            $output = [0 => Lang::t("_ALL_CATEGORIES", "standard")] + $output;
        } else {
            $output[0] = Lang::t("_NO_CATEGORY", "standard");
        }

        return $output;
    }

    public function getUserCoursePathCourses($id_user): array
    {
        require_once _lms_ . "/lib/lib.coursepath.php";
        $cp_man = new Coursepath_Manager();
        $output = [];
        $cp_list = $cp_man->getUserSubscriptionsInfo($id_user);
        if (!empty($cp_list)) {
            $cp_list = array_keys($cp_list);
            $output = $cp_man->getAllCourses($cp_list);
        }

        return $output;
    }

    private function getCategory($idCat)
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        $query = "select path from %lms_category where idCategory=" . $idCat;
        $res = $db->query($query);
        $path = "";
        if ($res && $db->num_rows($res) > 0) {
            list($path) = $db->fetch_row($res);
        }

        return $path;
    }
    public static function getFilterCourseType(): array
    {
        return [
            "all" => Lang::t("_ALL_COURSE_TYPE", "course"),
            "elearning" => Lang::t("_COURSE_TYPE_ELEARNING", "course"),
            "classroom" => Lang::t("_CLASSROOM_COURSE", "cart"),
        ];
    }

    /**
     * Courses the learner can see in the catalogue and enrol on themselves, now: the catalogue's rules
     * (CatalogLms::getCatalogCourseConditions and getCatalogCoursePage) plus the ones its enrol button checks
     * (catalog/partials/elearning-button, classroom-button):
     * - available (not in preparation, concluded or cancelled), not an assessment, not hidden from everyone
     *   (show_rules 3), not in a hidden category, of this tenant, in the learner's catalogues when they have any
     * - open for self-enrolment: always, or within the enrolment window
     * - free enrolment or enrolment with approval (subscribe_method 1 / 2): not admin-only (0)
     * - free: not sold through the cart
     * - not over: no end date, or one that has not passed
     * - a seat left, or overbooking (waiting list) allowed
     * - classroom courses: an edition (date) open for enrolment
     */
    public function getCourseList($conditions=[], $limit= '', $idUser = null): array
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        $today = date('Y-m-d');

        $whereParts = array_filter($conditions);
        $catalogueCourses = $this->userCatalogueCourseIds($idUser);
        if ($catalogueCourses !== null) {
            $whereParts[] = $catalogueCourses ? "idCourse IN (" . implode(", ", $catalogueCourses) . ")" : "1 = 0";
        } elseif (isCloudInstance() && isTenantInstance()) {
            // as in the catalogue: a tenant learner without a catalogue sees no course
            return [];
        }
        require_once _lms_ . '/models/CatalogLms.php';
        $hiddenCategories = (new CatalogLms())->getHiddenCategoryIds();
        if ($hiddenCategories) {
            $whereParts[] = "idCategory NOT IN (" . implode(", ", array_map('intval', $hiddenCategories)) . ")";
        }

        $query = "SELECT *"
            . " FROM %lms_course"
            . " WHERE status NOT IN (" . CST_PREPARATION . ", " . CST_CONCLUDED . ", " . CST_CANCELLED . ")"
            . " AND course_type <> 'assessment'"
            . " AND (show_rules IS NULL OR show_rules <> 3)"
            . " AND (can_subscribe = 1 OR (can_subscribe = 2"
            . " AND (sub_end_date IS NULL OR sub_end_date >= '$today') AND (sub_start_date IS NULL OR sub_start_date <= '$today')))"
            . " AND subscribe_method IN (1, 2)"
            . " AND (selling IS NULL OR selling = 0)"
            . " AND (date_end IS NULL OR date_end >= '$today')"
            . " AND (max_num_subscribe IS NULL OR max_num_subscribe = 0 OR allow_overbooking = 1"
            . " OR (SELECT COUNT(*) FROM %lms_courseuser AS seats WHERE seats.idCourse = %lms_course.idCourse) < max_num_subscribe)"
            . ($whereParts ? " AND " . implode(" AND ", $whereParts) : "")
            . getTenantQuery('learning_course')
            . " ORDER BY name";
        $res = $db->query($query);

        // read every row first: on SQL Server a half-read result set breaks the next query (DateManager's)
        $rows = [];
        while ($res && ($row = $db->fetch_assoc($res))) {
            $rows[] = $row;
        }
        $courses = [];
        $dates = null;
        foreach ($rows as $row) {
            if ($row['course_type'] === 'classroom') {
                require_once _lms_ . '/lib/lib.date.php';
                $dates = $dates ?? new DateManager();
                if (!$dates->getAvailableDate((int) $row['idCourse'])) {
                    continue;
                }
            }
            $courses[$row['idCourse']] = $row;
            if (!empty($limit) && count($courses) >= (int) $limit) {
                break;
            }
        }

        return $courses;
    }

    /**
     * The courses of every catalogue assigned to the learner, or null when none is assigned (no restriction).
     */
    private function userCatalogueCourseIds($idUser = null): ?array
    {
        require_once _lms_ . '/lib/lib.catalogue.php';
        $cat_man = new Catalogue_Manager();
        $idUser = (int) ($idUser ?? \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $catalogues = $cat_man->getUserAllCatalogueId($idUser);
        if (empty($catalogues)) {
            return null;
        }
        $ids = [];
        foreach ($catalogues as $catalogueId) {
            foreach ((array) $cat_man->getCatalogueCourse($catalogueId) as $idCourse) {
                $ids[(int) $idCourse] = true;
            }
        }

        return array_keys($ids);
    }

    public function getNewlyEnrolledCourses($userId = null)
    {
        $courselist = [];
        $conditions = [
            'cu.iduser = :id_user',
            'cu.status IN (0,1)',
        ];

        $params = [
            ':id_user' => $userId ?? (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId(),
        ];

        $orderBy = ' cu.date_inscr DESC ';
        $limit = ' TOP 20 ';

        $courselist = $this->findAll($conditions, $params, $orderBy, $limit);

        return $courselist;
    }

    public function getCompletedCourses($userId = null)
    {
        $courselist = [];
        $conditions = [
            'cu.iduser = :id_user',
            'cu.status = 2',
        ];

        $params = [
            ':id_user' => $userId ?? (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId(),
        ];

        $orderBy = ' cu.date_complete DESC ';
        $limit = ' TOP 20 ';

        $courselist = $this->findAll($conditions, $params, $orderBy, $limit);

        return $courselist;
    }

    /**
     * Course ids by number of enrolments, most enrolled first (all courses at random when nobody is enrolled yet).
     */
    public function getMostSubscribedCourses($count = 8, $idUser = null)
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        $count = max(1, (int) $count);
        $catalogueCourses = $this->userCatalogueCourseIds($idUser);
        $catalogue = $catalogueCourses === null ? '' : ' WHERE lc.idCourse IN (' . ($catalogueCourses ? implode(', ', $catalogueCourses) : '0') . ')';

        $courseids = [];
        $res = $db->query("SELECT TOP $count lc.idCourse, COUNT(lcu.idUser) AS total_subscribed"
            . " FROM %lms_courseuser lcu JOIN %lms_course lc ON lcu.idCourse = lc.idCourse$catalogue"
            . " GROUP BY lc.idCourse ORDER BY total_subscribed DESC, lc.idCourse");
        while ($res && ($row = $db->fetch_assoc($res))) {
            $courseids[] = (int) $row['idCourse'];
        }
        if (empty($courseids)) {
            $res = $db->query("SELECT TOP $count idCourse FROM %lms_course lc$catalogue ORDER BY NEWID()");
            while ($res && ($row = $db->fetch_assoc($res))) {
                $courseids[] = (int) $row['idCourse'];
            }
        }

        return $courseids;
    }

    /**
     * Course recommendations for a learner: courses they could enrol on and are not enrolled on.
     *
     * - enrollment / completed: from the learner's latest in-progress / completed courses (up to 5 tried, newest
     *   first, until one gives results): courses whose name shares a keyword with that course's name or description,
     *   then courses in its category. Nothing else: "same course type" matched nearly every course, so these
     *   sections only show related courses, and "most enrolled" fills the page.
     * - subscribed_users: the courses with the most enrolments.
     *
     * @param int[] $excludeIds courses already suggested elsewhere on the page
     * @return array{seed: ?array, courses: array} seed: the course the suggestions are based on
     */
    public function recommendCourses(int $idUser, string $basedOn, int $limit = 4, array $excludeIds = []): array
    {
        $base = ['idCourse NOT IN (SELECT idCourse FROM %lms_courseuser WHERE idUser = ' . $idUser . ')'];
        $excludeIds = array_filter(array_map('intval', $excludeIds));
        if ($excludeIds) {
            $base[] = 'idCourse NOT IN (' . implode(', ', $excludeIds) . ')';
        }
        if (sql_column_exists('%lms_course', 'enable_recommendation')) {
            $base[] = 'enable_recommendation = 1';
        }

        if ($basedOn === 'subscribed_users') {
            // rank over more courses than asked for: the learner's own and excluded ones drop out
            $ranked = array_flip($this->getMostSubscribedCourses(50, $idUser));
            if (!$ranked) {
                return ['seed' => null, 'courses' => []];
            }
            $courses = $this->getCourseList(array_merge($base, ['idCourse IN (' . implode(', ', array_keys($ranked)) . ')']), '', $idUser);
            uksort($courses, static fn ($a, $b) => $ranked[$a] <=> $ranked[$b]);

            return ['seed' => null, 'courses' => array_slice($courses, 0, $limit, true)];
        }

        $seeds = $basedOn === 'completed' ? $this->getCompletedCourses($idUser) : $this->getNewlyEnrolledCourses($idUser);
        foreach (array_slice(array_values($seeds), 0, 5) as $seed) {
            $conditions = array_merge($base, ['idCourse <> ' . (int) $seed['idCourse']]);
            $keywords = self::recommendationKeywords($seed['name'] . ' ' . ($seed['description'] ?? ''));
            $groups = [];
            if ($keywords) {
                $groups[] = '(' . implode(' OR ', array_map(static fn ($word) => "name LIKE '%" . sanitizeData($word) . "%'", $keywords)) . ')';
            }
            if ((int) $seed['idCategory'] > 0) {
                $groups[] = 'idCategory = ' . (int) $seed['idCategory'];
            }

            $courses = [];
            foreach ($groups as $group) {
                $courses += $this->getCourseList(array_merge($conditions, [$group]), $limit, $idUser);
                if (count($courses) >= $limit) {
                    break;
                }
            }
            if ($courses) {
                return ['seed' => $seed, 'courses' => array_slice($courses, 0, $limit, true)];
            }
        }

        return ['seed' => null, 'courses' => []];
    }

    /**
     * Recommendations from the learner's profile, each course with the reason it is suggested ('reco_reason'):
     * 1. skills to build: competences their job roles require (FunctionalrolesAdm::getUserRequiredCompetences) or
     *    that are required of them, their groups or org branches (learning_competence_required), which they have not
     *    reached yet: the courses that teach them (learning_competence_course)
     * 2. their department: the courses most taken by colleagues in their org chart branches
     * 3. their profile fields (e.g. job title, department): courses whose name shares a word with a value
     * Only courses they can enrol on (getCourseList) and are not enrolled on.
     *
     * @param int[] $excludeIds courses already suggested elsewhere on the page
     */
    public function recommendByProfile(int $idUser, int $limit = 4, array $excludeIds = []): array
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        $base = ['idCourse NOT IN (SELECT idCourse FROM %lms_courseuser WHERE idUser = ' . $idUser . ')'];
        $excludeIds = array_filter(array_map('intval', $excludeIds));
        if ($excludeIds) {
            $base[] = 'idCourse NOT IN (' . implode(', ', $excludeIds) . ')';
        }
        $lang = sanitizeData(Lang::get());
        $courses = [];
        $add = function (array $reasons) use (&$courses, $base, $idUser, $limit) {
            // $reasons: idCourse => reason, best first
            $reasons = array_diff_key($reasons, $courses);
            if (!$reasons || count($courses) >= $limit) {
                return;
            }
            $found = $this->getCourseList(array_merge($base, ['idCourse IN (' . implode(', ', array_keys($reasons)) . ')']), '', $idUser);
            foreach ($reasons as $idCourse => $reason) {
                if (isset($found[$idCourse]) && count($courses) < $limit) {
                    $courses[$idCourse] = $found[$idCourse] + ['reco_reason' => $reason];
                }
            }
        };
        $userGroups = array_map('intval', array_merge([$idUser], (array) \Tangerine365\lib\Tangerine365::getAcl()->getUserGroupsST($idUser)));

        // 1. skills to build
        require_once _adm_ . '/models/FunctionalrolesAdm.php';
        $required = [];
        foreach ((array) (new FunctionalrolesAdm())->getUserRequiredCompetences($idUser) as $idCompetence => $byRole) {
            $required[(int) $idCompetence] = max(array_map(static fn ($r) => (float) $r->score, $byRole));
        }
        $res = $db->query('SELECT DISTINCT id_competence FROM %lms_competence_required WHERE idst IN (' . implode(', ', $userGroups) . ')');
        while ($res && ($row = $db->fetch_assoc($res))) {
            $required[(int) $row['id_competence']] = $required[(int) $row['id_competence']] ?? 0;
        }
        if ($required) {
            $got = [];
            $res = $db->query('SELECT id_competence, MAX(score_got) AS score FROM %lms_competence_user WHERE id_user = ' . $idUser
                . ' AND id_competence IN (' . implode(', ', array_keys($required)) . ') GROUP BY id_competence');
            while ($res && ($row = $db->fetch_assoc($res))) {
                $got[(int) $row['id_competence']] = (float) $row['score'];
            }
            // a flag competence (or one required without a score) is reached once it has any score
            $gaps = array_keys(array_filter($required, static fn ($score, $id) => !isset($got[$id]) || $got[$id] < max($score, 0.01), ARRAY_FILTER_USE_BOTH));
            if ($gaps) {
                $names = [];
                $res = $db->query('SELECT id_competence, name FROM %lms_competence_lang WHERE id_competence IN (' . implode(', ', $gaps) . ')'
                    . " ORDER BY CASE WHEN lang_code = '$lang' THEN 0 ELSE 1 END");
                while ($res && ($row = $db->fetch_assoc($res))) {
                    $names[(int) $row['id_competence']] = $names[(int) $row['id_competence']] ?? $row['name'];
                }
                $reasons = [];
                $res = $db->query('SELECT id_course, id_competence FROM %lms_competence_course WHERE id_competence IN (' . implode(', ', $gaps) . ')'
                    . ' ORDER BY score DESC, id_course');
                while ($res && ($row = $db->fetch_assoc($res))) {
                    $reasons[(int) $row['id_course']] = $reasons[(int) $row['id_course']]
                        ?? 'Builds ' . ($names[(int) $row['id_competence']] ?? 'a skill') . ', a skill your role needs';
                }
                $add($reasons);
            }
        }

        // 2. the learner's department(s)
        $res = $db->query('SELECT t.idst_oc, o.translation FROM %adm_org_chart_tree AS t'
            . " LEFT JOIN %adm_org_chart AS o ON o.id_dir = t.idOrg AND o.lang_code = '$lang'"
            . ' WHERE t.idst_oc IN (' . implode(', ', $userGroups) . ')');
        $branches = [];
        while ($res && ($row = $db->fetch_assoc($res))) {
            $branches[(int) $row['idst_oc']] = trim((string) $row['translation']);
        }
        if ($branches) {
            $reasons = [];
            $res = $db->query('SELECT TOP 50 cu.idCourse, MIN(g.idst) AS branch, COUNT(DISTINCT cu.idUser) AS colleagues'
                . ' FROM %adm_group_members AS g JOIN %lms_courseuser AS cu ON cu.idUser = g.idstMember'
                . ' WHERE g.idst IN (' . implode(', ', array_keys($branches)) . ') AND g.idstMember <> ' . $idUser
                . ' GROUP BY cu.idCourse ORDER BY colleagues DESC, cu.idCourse');
            while ($res && ($row = $db->fetch_assoc($res))) {
                $branch = $branches[(int) $row['branch']] ?? '';
                $reasons[(int) $row['idCourse']] = $branch !== '' ? 'Popular in ' . $branch : 'Popular in your department';
            }
            $add($reasons);
        }

        // 3. profile field values: free text, or the chosen option of a list
        $res = $db->query('SELECT f.translation AS field, COALESCE(s.translation, e.user_entry) AS value'
            . ' FROM %adm_field_userentry AS e'
            . " JOIN %adm_field AS f ON f.id_common = e.id_common AND f.lang_code = '$lang'"
            . " LEFT JOIN %adm_field_son AS s ON s.id_common_son = e.id_common_son AND e.id_common_son > 0 AND s.lang_code = '$lang'"
            . ' WHERE e.id_user = ' . $idUser);
        $values = [];
        while ($res && ($row = $db->fetch_assoc($res))) {
            $values[] = $row;
        }
        foreach ($values as $row) {
            $keywords = self::recommendationKeywords((string) $row['value']);
            if (!$keywords) {
                continue;
            }
            $match = '(' . implode(' OR ', array_map(static fn ($word) => "name LIKE '%" . sanitizeData($word) . "%'", $keywords)) . ')';
            $reason = 'Matches your profile: ' . trim((string) $row['field']);
            $add(array_fill_keys(array_keys($this->getCourseList(array_merge($base, [$match]), $limit, $idUser)), $reason));
        }

        return ['courses' => $courses];
    }

    /**
     * Distinctive words of a course's name and description (tags stripped, lower case, 4+ letters, no stop words),
     * name words first, at most 8.
     */
    public static function recommendationKeywords(string $text): array
    {
        static $stop = ['about', 'after', 'also', 'and', 'basic', 'basics', 'been', 'before', 'best', 'beginner', 'beginners',
            'build', 'course', 'courses', 'each', 'essential', 'essentials', 'every', 'from', 'fundamentals', 'have', 'help',
            'into', 'introduction', 'learn', 'learning', 'level', 'like', 'make', 'master', 'more', 'most', 'must', 'need',
            'other', 'over', 'part', 'skills', 'some', 'such', 'than', 'that', 'their', 'them', 'then', 'there', 'these',
            'they', 'this', 'through', 'training', 'understand', 'using', 'very', 'what', 'when', 'where', 'which', 'while',
            'will', 'with', 'work', 'would', 'your', 'yours'];
        $text = mb_strtolower(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $words = array_filter($words, static fn ($word) => mb_strlen($word) >= 4 && !ctype_digit($word) && !in_array($word, $stop, true));

        return array_slice(array_values(array_unique($words)), 0, 8);
    }
}


