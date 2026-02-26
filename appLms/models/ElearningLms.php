<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined("IN_FORMA") or exit("Direct access is forbidden.");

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
            $t_order = FormaLms\lib\Get::sett("tablist_mycourses", false);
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
     * @throws Exception
     */
    public function findAll($conditions, $params, $orderBy='', $limit='')
    {
        $db = \FormaLms\db\DbConn::getInstance();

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
            FormaLms\lib\Get::sett("on_path_in_mycourses") == "off"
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
        $db = \FormaLms\db\DbConn::getInstance();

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

        $db = \FormaLms\db\DbConn::getInstance();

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
        $db = \FormaLms\db\DbConn::getInstance();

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
        $db = \FormaLms\db\DbConn::getInstance();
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

    public function getCourseList($conditions=[], $limit= '', $enable_recommendation=false): array
    {
        $db = \FormaLms\db\DbConn::getInstance();
        $top = !empty($limit) ? " TOP $limit " : "";

        require_once _lms_ . '/lib/lib.catalogue.php';
        $cat_man = new Catalogue_Manager();

        //filter by user catalogue if user is assigned to a catalogue
        $user_catalog_query = "";
        $user_catalogue = $cat_man->getUserAllCatalogueId(\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt());
        if(!empty($user_catalogue)){
            $usr_catCourse= [];
            foreach($user_catalogue as $catalog_id){
                $catalogueCourse = $cat_man->getCatalogueCourse($catalog_id);
                $usr_catCourse = &$catalogueCourse;
            }
            if(!empty($usr_catCourse)){
                $user_catalog_query = " AND idCourse IN (" . implode(", ", $usr_catCourse) . ") ";
            }
        }

        $whereClause = '';
        if (!empty($conditions)) {
            $whereParts = array_filter($conditions);
            if (!empty($whereParts)) {
                $whereClause = " AND " . implode(" AND ", $whereParts);
            }
        }

        $enable_recommendation_clause = "";
        if($enable_recommendation){
            if(sql_column_exists('%lms_course','enable_recommendation')){
                $enable_recommendation_clause = " AND enable_recommendation = 1 ";
            }
        }

        $query = "SELECT $top *"
            . " FROM %lms_course"
            . " WHERE status NOT IN (" . CST_PREPARATION . ", " . CST_CONCLUDED . ", " . CST_CANCELLED . ")"
            . " AND course_type <> 'assessment'"
            . " AND (
						(can_subscribe=2 AND (sub_end_date IS NULL OR sub_end_date >= '" . date('Y-m-d') . "') AND
                         (sub_start_date IS NULL OR '" . date('Y-m-d') . "' >= sub_start_date)) OR
                        (can_subscribe=1) AND subscribe_method=2
					) "
            . $user_catalog_query . $enable_recommendation_clause . $whereClause;
        $query = preg_replace('/\s+AND\s*\(\s*\)\s*$/i', '', trim($query));
        $query .= " ORDER BY name";
        $res = $db->query($query);

        $courses = [];

        if ($res && $db->num_rows($res) > 0) {
            while($row = $db->fetch_assoc($res)){
                $courses[$row['idCourse']] = $row;
            }
        }

        return $courses;
    }

    public function getNewlyEnrolledCourses($userId = null)
    {
        $courselist = [];
        $conditions = [
            'cu.iduser = :id_user',
            'cu.status IN (0,1)',
        ];

        $params = [
            ':id_user' => $userId ?? (int) \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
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
            ':id_user' => $userId ?? (int) \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
        ];

        $orderBy = ' cu.date_inscr DESC ';
        $limit = ' TOP 20 ';

        $courselist = $this->findAll($conditions, $params, $orderBy, $limit);

        return $courselist;
    }

    public function getMostSubscribedCourses($count = 8){
        //filter by user catalogue if user is assigned to a catalogue
        require_once _lms_ . '/lib/lib.catalogue.php';
        $cat_man = new Catalogue_Manager();

        $user_catalog_query = "";
        $user_catalogue = $cat_man->getUserAllCatalogueId(\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt());
        if(!empty($user_catalogue)){
            $usr_catCourse= [];
            foreach($user_catalogue as $catalog_id){
                $catalogueCourse = $cat_man->getCatalogueCourse($catalog_id);
                $usr_catCourse = &$catalogueCourse;
            }
            if(!empty($usr_catCourse)){
                $user_catalog_query = " WHERE lc.idCourse IN (" . implode(", ", $usr_catCourse) . ") ";
            }
        }

        //recommend based on most subscribed courses
        $query = "SELECT TOP $count lc.idCourse, COUNT(lcu.idUser) AS total_subscribed FROM learning_courseuser lcu JOIN learning_course lc ON lcu.idCourse = lc.idCourse $user_catalog_query GROUP BY lc.idCourse ORDER BY total_subscribed DESC";

        $db = \FormaLms\db\DbConn::getInstance();
        $res = $db->query($query);
        $courseids = [];

        if ($res) {
            while($row = $db->fetch_assoc($res)) {
                $courseids[] = $row['idCourse'];
            }
        }

        //recommend by random picks
        $randomQuery = "SELECT TOP 10 idCourse FROM learning_course ORDER BY NEWID()";
        if (empty($courseids)) {
            $res = $db->query($randomQuery);
            if ($res) {
                while($row = $db->fetch_assoc($res)) {
                    $courseids[] = $row['idCourse'];
                }
            }
        }

        return $courseids;
    }

}


