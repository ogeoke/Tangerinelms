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

defined('IN_TANGERINE365') or exit('Direct access is forbidden');


class CourseAlms extends Model
{
    /** Extensions accepted by the course mask's document fields (course_logo, course_demo). */
    public const UPLOAD_EXTENSIONS = [
        'course_logo' => ['jpg', 'jpeg', 'png'],
        'course_demo' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'jpg', 'jpeg', 'png', 'mp4', 'mp3'],
    ];

    protected $acl_man;
    public $course_man;
    public $classroom_man;
    public $edition_man;

    protected $id_course;
    protected $id_date;
    protected $id_edition;

    public const boxDescrMaxLimit = 140;

    public function __construct($id_course = 0, $id_date = 0, $id_edition = 0)
    {
        require_once _lms_ . '/lib/lib.date.php';
        require_once _lms_ . '/lib/lib.edition.php';
        require_once _lms_ . '/lib/lib.course.php';

        $this->id_course = $id_course;
        $this->id_date = $id_date;
        $this->id_edition = $id_edition;

        $this->course_man = new Man_Course();
        $this->classroom_man = new DateManager();
        $this->edition_man = new EditionManager();

        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        parent::__construct();
    }

    public function getPerm()
    {
        return [
            'view' => 'standard/view.png',
            'add' => 'standard/add.png',
            'mod' => 'standard/edit.png',
            'del' => 'standard/rem.png',
            'moderate' => '',
            'subscribe' => '',
        ];
    }

    public function getUserInOverbooking($idCourse)
    {
        $userlevelid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($userlevelid != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());

            $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $admin_users = $acl_man->getAllUsersFromIdst($admin_tree);
        }

        // skipping those that are both in ovebooking and waiting (admin approval course + overbooking) otherwise they are couted twice

        $query = 'SELECT COUNT(cu.idUser) as num_overbooking'
            . ' FROM %lms_course AS c'
            . ' LEFT JOIN %lms_courseuser AS cu ON c.idCourse = cu.idCourse and cu.idCourse=' . $idCourse
            . ($userlevelid != ADMIN_GROUP_GODADMIN
                ? (!empty($admin_users) ? ' AND cu.idUser IN (' . implode(',', $admin_users) . ')' : ' AND cu.idUser IN (0)')
                : '')
            . " WHERE c.course_type <> 'assessment' and cu.status=4 and cu.waiting = 0";

        $res = sql_query($query);
        list($num_overbooking) = sql_fetch_row($res);

        return $num_overbooking;
    }

    public function getFirstOverbooked()
    {
        $params = ['id_course' => $this->id_course];
        $query = getQuery('CourseAlms', 'getFirstOverbooked', $params);

        $res = sql_query($query);
        list($overbooked_user) = sql_fetch_row($res);

        return $overbooked_user;
    }

    public function getUserInWaiting($idCourse)
    {
        $userlevelid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($userlevelid != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());

            $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $admin_users = $acl_man->getAllUsersFromIdst($admin_tree);
        }

        $query = 'SELECT COUNT(cu.idUser) as num_waiting'
            . ' FROM %lms_course AS c'
            . ' LEFT JOIN %lms_courseuser AS cu ON c.idCourse = cu.idCourse and cu.idCourse=' . $idCourse
            . ($userlevelid != ADMIN_GROUP_GODADMIN
                ? (!empty($admin_users) ? ' AND cu.idUser IN (' . implode(',', $admin_users) . ')' : ' AND cu.idUser IN (0)')
                : '')
            . " WHERE c.course_type <> 'assessment' and cu.status=-2 ";

        $res = sql_query($query);
        list($num_waiting) = sql_fetch_row($res);

        return $num_waiting;
    }

    public function getUserInCourse($idCourse)
    {
        $userlevelid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($userlevelid != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());

            $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $admin_users = $acl_man->getAllUsersFromIdst($admin_tree);
        }

        $query = 'SELECT COUNT(cu.idUser) as num_users'
            . ' FROM %lms_course AS c'
            . ' LEFT JOIN %lms_courseuser AS cu ON c.idCourse = cu.idCourse and cu.idCourse=' . $idCourse
            . ($userlevelid != ADMIN_GROUP_GODADMIN
                ? (!empty($admin_users) ? ' AND cu.idUser IN (' . implode(',', $admin_users) . ')' : ' AND cu.idUser IN (0)')
                : '')
            . " WHERE c.course_type <> 'assessment' ";

        $res = sql_query($query);
        list($num_overbooking) = sql_fetch_row($res);

        return $num_overbooking;
    }

    public function getCourseNumber($filter = false)
    {
        $query = 'SELECT COUNT(*)'
            . ' FROM %lms_course'
            . " WHERE course_type <> 'assessment'";

        if ($filter) {
            if (isset($filter['id_category'])) {
                if (isset($filter['descendants']) && $filter['descendants']) {
                    $query .= ' AND idCategory IN (' . implode(',', $this->getCategoryDescendants($filter['id_category'])) . ')';
                } else {
                    $query .= ' AND idCategory = ' . (int)$filter['id_category'];
                }
            }
            if (isset($filter['text']) && $filter['text'] !== '') {
                $query .= " AND( name LIKE '%" . $filter['text'] . "%'"
                    . " OR code LIKE '%" . $filter['text'] . "%')";
            }

            if (isset($filter['waiting']) && $filter['waiting']) {
                $query_course = 'SELECT idCourse'
                    . ' FROM %lms_courseuser'
                    . ' WHERE waiting = 1';

                $result = sql_query($query);
                $id_course_filter = [0 => 0];

                while (list($id_course_tmp) = sql_fetch_row($result)) {
                    $id_course_filter[$id_course_tmp] = $id_course_tmp;
                }

                $query .= ' AND idCourse IN (' . implode(',', $id_course_filter) . ')';
            }

            if (isset($filter['classroom']) && $filter['classroom']) {
                $query .= " AND course_type = 'classroom'";
            }

            if (isset($filter['idCourse']) && $filter['idCourse']) {
                $query .= ' AND idCourse = ' . $filter['idCourse'];
            }
            if (!empty($filter['courseStatus'])) {
                $query .= $this->getCourseStatusFilter($filter['courseStatus'], true);
            }
        }

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();

            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $all_courses = false;
            if (isset($admin_courses['course'][0])) {
                $all_courses = true;
            } elseif (isset($admin_courses['course'][-1])) {
                require_once _lms_ . '/lib/lib.catalogue.php';
                $cat_man = new Catalogue_Manager();

                $user_catalogue = $cat_man->getUserAllCatalogueId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                if (count($user_catalogue) > 0) {
                    $courses = [0];

                    foreach ($user_catalogue as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);

                        $courses = array_merge($courses, $catalogue_course);
                    }

                    foreach ($courses as $id_course) {
                        if ($id_course != 0) {
                            $admin_courses['course'][$id_course] = $id_course;
                        }
                    }
                } elseif (Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') == 'on') {
                    $all_courses = true;
                }
            } else {
                $array_courses = [];
                $array_courses = array_merge($array_courses, $admin_courses['course']);

                if (!empty($admin_courses['coursepath'])) {
                    require_once _lms_ . '/lib/lib.coursepath.php';
                    $path_man = new CoursePath_Manager();
                    $coursepath_course = &$path_man->getAllCourses($admin_courses['coursepath']);
                    $array_courses = array_merge($array_courses, $coursepath_course);
                }
                if (!empty($admin_courses['catalogue'])) {
                    require_once _lms_ . '/lib/lib.catalogue.php';
                    $cat_man = new Catalogue_Manager();
                    foreach ($admin_courses['catalogue'] as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
                        $array_courses = array_merge($array_courses, $catalogue_course);
                    }
                }
                $admin_courses['course'] = array_merge($admin_courses['course'], $array_courses);
            }

            if (!$all_courses) {
                if (empty($admin_courses['course'])) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND idCourse IN (' . implode(',', $admin_courses['course']) . ') ';
                }
            }
        }

        $tenantIdOverride = isset($filter['tenant_id']) ? $filter['tenant_id'] : null;
        $query .= getTenantQuery('learning_course', '', 'tenant_id', true, $tenantIdOverride);
        list($res) = sql_fetch_row(sql_query($query));

        return $res;
    }

    public function getCategoryDescendants($id_category)
    {
        $output = [];

        if ($id_category != 0) {
            $query = 'SELECT iLeft, iRight FROM %lms_category WHERE idCategory=' . (int)$id_category;
            $res = sql_query($query);
            list($left, $right) = sql_fetch_row($res);

            $query = 'SELECT idCategory FROM %lms_category WHERE iLeft>=' . $left . ' AND iRight<=' . $right;
            $res = sql_query($query);
            while (list($id_cat) = sql_fetch_row($res)) {
                $output[] = $id_cat;
            }
        } else {
            $output[] = 0;

            $query = 'SELECT idCategory FROM %lms_category';
            $res = sql_query($query);
            while (list($id_cat) = sql_fetch_row($res)) {
                $output[] = $id_cat;
            }
        }

        return $output;
    }

    public function loadCourse($start_index, $results, $sort, $dir, $filter = false)
    {
        $userlevelid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($userlevelid != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $admin_users = $acl_man->getAllUsersFromIdst($admin_tree);
        }

        $query = "SELECT c.*,
                     COALESCE(cu.subscriptions, 0) AS subscriptions,
                     COALESCE(cu.pending, 0) AS pending
                    FROM %lms_course AS c
                    LEFT JOIN (
                  SELECT
                      idCourse,
                      COUNT(DISTINCT idUser) AS subscriptions,
                      SUM(CASE WHEN waiting = 1 THEN 1 ELSE 0 END) AS pending
                  FROM %lms_courseuser "
            . ($userlevelid != ADMIN_GROUP_GODADMIN
                ? (!empty($admin_users)
                    ? ' WHERE idUser IN (' . implode(',', $admin_users) . ')'
                    : ' WHERE idUser IN (0)')
                : '')
            . " GROUP BY idCourse
              ) AS cu ON c.idCourse = cu.idCourse
              WHERE c.course_type <> 'assessment' ";

        if ($filter) {
            if (isset($filter['id_category'])) {
                if (isset($filter['descendants']) && $filter['descendants']) {
                    $query .= ' AND c.idCategory IN (' . implode(',', $this->getCategoryDescendants($filter['id_category'])) . ')';
                } else {
                    $query .= ' AND c.idCategory = ' . (int)$filter['id_category'];
                }
            }

            if (isset($filter['text']) && $filter['text'] !== '') {
                $query .= " AND (c.name LIKE '%" . $filter['text'] . "%' OR c.code LIKE '%" . $filter['text'] . "%')";
            }

            if (isset($filter['waiting']) && $filter['waiting']) {
                $query_course = 'SELECT idCourse FROM %lms_courseuser WHERE waiting = 1';
                $result = sql_query($query_course);
                $id_course_filter = [0 => 0];

                while (list($id_course_tmp) = sql_fetch_row($result)) {
                    $id_course_filter[$id_course_tmp] = $id_course_tmp;
                }

                $query .= ' AND c.idCourse IN (' . implode(',', $id_course_filter) . ')';
            }

            if (isset($filter['classroom']) && $filter['classroom']) {
                $query .= " AND c.course_type = 'classroom'";
            }

            if (isset($filter['idCourse']) && $filter['idCourse']) {
                $query .= ' AND c.idCourse = ' . (int)$filter['idCourse'];
            }
            if (!empty($filter['courseStatus'])) {
                $query .= $this->getCourseStatusFilter($filter['courseStatus']);
            }
        }

        if ($userlevelid != ADMIN_GROUP_GODADMIN) {
            $all_courses = false;

            if (isset($admin_courses['course'][0])) {
                $all_courses = true;
            } elseif (isset($admin_courses['course'][-1])) {
                require_once _lms_ . '/lib/lib.catalogue.php';
                $cat_man = new Catalogue_Manager();
                $user_catalogue = $cat_man->getUserAllCatalogueId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

                if (count($user_catalogue) > 0) {
                    $courses = [0];
                    foreach ($user_catalogue as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
                        $courses = array_merge($courses, $catalogue_course);
                    }

                    foreach ($courses as $id_course) {
                        if ($id_course != 0) {
                            $admin_courses['course'][$id_course] = $id_course;
                        }
                    }
                } elseif (Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') == 'on') {
                    $all_courses = true;
                }
            } else {
                $array_courses = [];
                $array_courses = array_merge($array_courses, $admin_courses['course']);

                if (!empty($admin_courses['coursepath'])) {
                    require_once _lms_ . '/lib/lib.coursepath.php';
                    $path_man = new CoursePath_Manager();
                    $coursepath_course = &$path_man->getAllCourses($admin_courses['coursepath']);
                    $array_courses = array_merge($array_courses, $coursepath_course);
                }

                if (!empty($admin_courses['catalogue'])) {
                    require_once _lms_ . '/lib/lib.catalogue.php';
                    $cat_man = new Catalogue_Manager();
                    foreach ($admin_courses['catalogue'] as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
                        $array_courses = array_merge($array_courses, $catalogue_course);
                    }
                }

                $admin_courses['course'] = array_merge($admin_courses['course'], $array_courses);
            }

            if (!$all_courses) {
                if (empty($admin_courses['course'])) {
                    $query .= ' AND 1 = 0 ';
                } else {
                    $query .= ' AND c.idCourse IN (' . implode(',', $admin_courses['course']) . ') ';
                }
            }
        }

        $tenantIdOverride = isset($filter['tenant_id']) ? $filter['tenant_id'] : null;
        $query .= getTenantQuery('learning_course', 'c', 'tenant_id', true, $tenantIdOverride);
        $query .= " ORDER BY " . $sort . " " . $dir;

        if ((int)$results > 0) {
            if (isMssql()) {
                $query .= " OFFSET " . (int)$start_index . " ROWS FETCH NEXT " . (int)$results . " ROWS ONLY;";
            } else {
                $query .= " LIMIT " . (int)$results . " OFFSET " . (int)$start_index;
            }
        }

        return sql_query($query);
    }

    public function getCourseModDetails($id_course = false)
    {
        if ($id_course === false) {
            return [
                'autoregistration_code' => '',
                'code' => '',
                'name' => '',
                'lang_code' => Lang::get(),
                'difficult' => 'medium',
                'course_type' => 'classroom', //'elearning',
                'status' => CST_EFFECTIVE,
                'course_edition' => 0,
                'description' => '',
                'box_description' => '',
                'can_subscribe' => 1,
                'sub_start_date' => '',
                'sub_end_date' => '',
                'show_rules' => 0,
                'credits' => 0,
                'show_progress' => 1,
                'show_time' => 1,
                'show_who_online' => 1,
                'show_extra_info' => 0,
                'level_show_user' => 0,
                'subscribe_method' => 2,
                'selling' => 0,
                'prize' => '',
                'advance' => '',
                'permCloseLO' => 0,
                'userStatusOp' => (1 << _CUS_SUSPEND),
                'direct_play' => 0,
                'date_begin' => '',
                'date_end' => '',
                'hour_begin' => '-1',
                'hour_end' => '-1',
                'valid_time' => '0',
                'mediumTime' => '0',
                'sendCalendar' => '0',
                'calendarId' => '',
                'min_num_subscribe' => '0',
                'max_num_subscribe' => '0',
                'allow_overbooking' => '',
                'course_quota' => '',
                'show_result' => '0',
                'linkSponsor' => 'http://',
                'use_logo_in_courselist' => '1',
                'img_material' => '',
                'img_course' => '',
                'img_othermaterial' => '',
                'imgSponsor' => '',
                'course_demo' => '',
                'auto_unsubscribe' => '0',
                'unsubscribe_date_limit' => '',
                'is_default_course' => 0
            ];
        } else {
            $query_course = " SELECT * FROM %lms_course WHERE idCourse = '" . (int)$id_course . "'";

            $course = sql_fetch_assoc(sql_query($query_course));
            if ($course) {
                $course['date_begin'] = Format::date($course['date_begin'], 'date');
                $course['date_end'] = Format::date($course['date_end'], 'date');
                $course['sub_start_date'] = Format::date($course['sub_start_date'], 'date');
                $course['sub_end_date'] = Format::date($course['sub_end_date'], 'date');
            }

            return $course;
        }
    }

    public function courseCodeExists($course_code, $id_category)
    {
        $where_clause = " code = '" . sanitizeData($course_code) . "' AND idCategory = " . sanitizeData($id_category);
        return sql_value_exists('%lms_course', $where_clause);
    }


    public function insCourse($data_params = null)
    {
        if (is_null($data_params)) {
            // Backward compatibility.
            $data_params = $_POST;
        }

        require_once _base_ . '/lib/lib.upload.php';
        require_once _base_ . '/lib/lib.multimedia.php';
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.manmenu.php';

        $array_lang = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        $array_lang[] = 'none';

        $id_custom = $data_params['selected_menu'];

        // calc quota limit
        $quota = (float)$data_params['course_quota'];
        if (isset($data_params['inherit_quota'])) {
            $quota = Tangerine365\lib\Get::sett('course_quota');
            $data_params['course_quota'] = COURSE_QUOTA_INHERIT;
        }

        $quota = (float)$quota * 1024 * 1024;

        $path = Tangerine365\lib\Get::sett('pathcourse');
        $path = '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

        if ($data_params['course_name'] == '') {
            $data_params['course_name'] = Lang::t('_NO_NAME', 'course');
        }

        // restriction on course status ------------------------------------------
        $user_status = 0;
        if (isset($data_params['user_status'])) {
            foreach ($data_params['user_status'] as $status => $v) {
                $user_status |= (1 << $status);
            }
        }

        // level that will be showed in the course --------------------------------
        $show_level = 0;
        if (isset($data_params['course_show_level'])) {
            foreach ($data_params['course_show_level'] as $lv => $v) {
                $show_level |= (1 << $lv);
            }
        }

        // save the file uploaded -------------------------------------------------
        $file_sponsor = '';
        $file_logo = '';
        $file_material = '';
        $file_othermaterial = '';
        $file_demo = '';

        $error = false;
        $quota_exceeded = false;
        $total_file_size = 0;

        $boxDescription = $data_params['course_box_descr'];

        if (strlen($boxDescription) > self::boxDescrMaxLimit) {
            $res['err'] = '_err_course_box_descr_max_limit';

            return $res;
        }

        if (is_array($_FILES) && !empty($_FILES)) {
            sl_open_fileoperations();
        }
        // load user material ---------------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_user_material',
            '',
            $path,
            ($quota != 0 ? $quota - $total_file_size : false),
            false
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_material = $arr_file['filename'];
        $total_file_size = $total_file_size + $arr_file['new_size'];

        // course otheruser material -------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_otheruser_material',
            '',
            $path,
            ($quota != 0 ? $quota - $total_file_size : false),
            false
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_othermaterial = $arr_file['filename'];
        $total_file_size = $total_file_size + $arr_file['new_size'];

        // course demo-----------------------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_demo',
            '',
            $path,
            ($quota != 0 ? $quota - $total_file_size : false),
            false
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_demo = $arr_file['filename'];
        $total_file_size = $total_file_size + $arr_file['new_size'];

        // course sponsor---------------------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_sponsor_logo',
            '',
            $path,
            ($quota != 0 ? $quota - $total_file_size : false),
            false,
            true
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_sponsor = $arr_file['filename'];
        $total_file_size = $total_file_size + $arr_file['new_size'];

        // course logo-----------------------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_logo',
            '',
            $path,
            ($quota != 0 ? $quota - $total_file_size : false),
            false,
            true
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_logo = $arr_file['filename'];
        $total_file_size = $total_file_size + $arr_file['new_size'];

        // ----------------------------------------------------------------------------------------------
        sl_close_fileoperations();

        if ($data_params['can_subscribe'] == '2') {
            $sub_start_date = Format::pickerToDb($data_params['sub_start_date'], 'date');
            $sub_end_date = Format::pickerToDb($data_params['sub_end_date'], 'date');
        }

        $date_begin = !empty($data_params['course_date_begin']) ? "'" . Format::pickerToDb($data_params['course_date_begin'], 'date') . "'" : "null";
        $date_end = !empty($data_params['course_date_end']) ? "'" . Format::pickerToDb($data_params['course_date_end'], 'date') . "'" : "null";

        // insert the course in database -----------------------------------------------------------
        $hour_begin = '-1';
        $hour_end = '-1';
        if ($data_params['hour_begin']['hour'] != '-1') {
            $hour_begin = (strlen($data_params['hour_begin']['hour']) == 1 ? '0' . $data_params['hour_begin']['hour'] : $data_params['hour_begin']['hour']);
            if ($data_params['hour_begin']['quarter'] == '-1') {
                $hour_begin .= ':00';
            } else {
                $hour_begin .= ':' . $data_params['hour_begin']['quarter'];
            }
        }

        if ($data_params['hour_end']['hour'] != '-1') {
            $hour_end = (strlen($data_params['hour_end']['hour']) == 1 ? '0' . $data_params['hour_end']['hour'] : $data_params['hour_end']['hour']);
            if ($data_params['hour_end']['quarter'] == '-1') {
                $hour_end .= ':00';
            } else {
                $hour_end .= ':' . $data_params['hour_end']['quarter'];
            }
        }

        $data = Events::trigger('lms.course.creating', ['parameters' => $data_params]);
        $data_params = $data['parameters'];
        $autoregistration_code_qry = "";
        if (isset($data_params['random_course_autoregistration_code'])) {
            $control = 1;
            $str = '';

            while ($control) {
                for ($i = 0; $i < 10; ++$i) {
                    $seed = mt_rand(0, 10);
                    if ($seed > 5) {
                        $str .= mt_rand(0, 9);
                    } else {
                        $str .= chr(mt_rand(65, 90));
                    }
                }

                $control_query = 'SELECT COUNT(*) FROM' .
                    ' %lms_course' .
                    " WHERE autoregistration_code = '" . $str . "'";

                $control_result = sql_query($control_query);
                list($result) = sql_fetch_row($control_result);
                $control = $result;
            }

            // $query_course .= ", autoregistration_code = '" . $str . "'";
            $autoregistration_code_qry = $str;
        } else {
            // $query_course .= ", autoregistration_code = '" . $data_params['course_autoregistration_code'] . "'";
            $autoregistration_code_qry = $data_params['course_autoregistration_code'];
        }

        $is_default_course_qry = '';
        $is_default_course_val = '';
        $enable_recommendation_qry = '';
        $enable_recommendation_val = '';
        if (sql_column_exists('%lms_course', 'is_default_course')) {
            $is_default_course_qry = ', is_default_course';
            // only the base Super Administrator makes default courses (copied to every new tenant)
            $is_default_course_val = ',' . (isBaseSuperAdmin() ? (int)($data_params['is_default_course'] ?? 0) : 0);
        }

        if (sql_column_exists('%lms_course', 'enable_recommendation')) {
            $enable_recommendation_qry = ', enable_recommendation';
            $enable_recommendation_val = ',' . (int)$data_params['enable_recommendation'] ?: 0;
        }

        $description = sql_encodeStringForDB($data_params['course_descr']);
        $box_description = sql_encodeStringForDB($data_params['course_box_descr']);

        $query_course = "
        INSERT INTO %lms_course
        (idCategory,code,name,description,box_description,lang_code,STATUS,level_show_user,subscribe_method,credits,create_date,linkSponsor,imgSponsor ,img_course ,img_material ,img_othermaterial ,course_demo,mediumTime ,sendCalendar ,calendarId ,permCloseLO,userStatusOp ,difficult,show_progress,show_time,show_who_online,show_extra_info,show_rules ,direct_play,date_begin ,date_end ,hour_begin ,hour_end ,valid_time ,min_num_subscribe ,max_num_subscribe ,selling,prize ,course_type,course_edition ,course_quota ,used_space ,allow_overbooking ,can_subscribe,sub_start_date ,sub_end_date ,advance,show_result,use_logo_in_courselist,auto_unsubscribe,unsubscribe_date_limit,autoregistration_code $is_default_course_qry $enable_recommendation_qry)
        VALUES(
            '" . (isset($data_params['idCategory']) ? $data_params['idCategory'] : 0) . "',
            '" . $data_params['course_code'] . "',
            '" . $data_params['course_name'] . "',
            " . $description . ",
            " . $box_description . ",
            '" . $array_lang[$data_params['course_lang']] . "',
            '" . (int)$data_params['course_status'] . "',
            '" . $show_level . "',
            '" . (int)$data_params['course_subs'] . "',
            '" . $data_params['credits'] . "',
            '" . date('Y-m-d H:i:s') . "',
            '" . $data_params['course_sponsor_link'] . "',
            '" . $file_sponsor . "',
            '" . $file_logo . "',
            '" . $file_material . "',
            '" . $file_othermaterial . "',
            '" . $file_demo . "',
            '" . $data_params['course_medium_time'] . "',
            '" . (isset($data_params['send_calendar']) ? 1 : 0) . "',
            '" . CalendarManager::generateUniqueCalendarId() . "',
            '" . $data_params['course_em'] . "',
            '" . $user_status . "',
            '" . $data_params['course_difficult'] . "',
            '" . (isset($data_params['course_progress']) ? 1 : 0) . "',
            '" . (isset($data_params['course_time']) ? 1 : 0) . "',
            '" . $data_params['show_who_online'] . "',
            '" . (isset($data_params['course_advanced']) ? 1 : 0) . "',
            '" . (int)$data_params['course_show_rules'] . "',
            '" . (isset($data_params['direct_play']) ? 1 : 0) . "',
            " . $date_begin . ",
            " . $date_end . ",
            '" . $hour_begin . "',
            '" . $hour_end . "',
            '" . (int)$data_params['course_day_of'] . "',
            '" . (int)$data_params['min_num_subscribe'] . "',
            '" . (int)$data_params['max_num_subscribe'] . "',
            '" . (isset($data_params['course_sell']) ? '1' : '0') . "',
            '" . $data_params['course_prize'] . "',
            '" . $data_params['course_type'] . "',
            '" . (isset($data_params['course_edition']) && $data_params['course_edition'] == 1 ? 1 : 0) . "',
            '" . $data_params['course_quota'] . "',
            '" . $total_file_size . "',
            '" . (isset($data_params['allow_overbooking']) ? 1 : 0) . "',
            '" . (int)$data_params['can_subscribe'] . "',
            " . ($data_params['can_subscribe'] == '2' ? "'" . $sub_start_date . "'" : 'NULL') . ',
            ' . ($data_params['can_subscribe'] == '2' ? "'" . $sub_end_date . "'" : 'NULL') . ",
            '" . $data_params['advance'] . "',
            '" . (isset($data_params['show_result']) ? 1 : 0) . "',
            '" . (isset($data_params['use_logo_in_courselist']) ? '1' : '0') . "',
            '" . (int)$data_params['auto_unsubscribe'] . "',
            " . (isset($data_params['use_unsubscribe_date_limit']) && $data_params['use_unsubscribe_date_limit'] > 0 ? "'" . Format::pickerToDb($data_params['unsubscribe_date_limit'], 'date') . "'" : 'NULL') . ",
            '" . $autoregistration_code_qry . "' $is_default_course_val $enable_recommendation_val
        )";

        if (!sql_query($query_course)) {
            // course save failed, delete uploaded file
            if ($file_sponsor != '') {
                sl_unlink($path . $file_sponsor);
            }
            if ($file_logo != '') {
                sl_unlink($path . $file_logo);
            }
            if ($file_material != '') {
                sl_unlink($path . $file_material);
            }
            if ($file_othermaterial != '') {
                sl_unlink($path . $file_othermaterial);
            }
            if ($file_demo != '') {
                sl_unlink($path . $file_demo);
            }

            return ['err' => '_err_course'];
        }

        // recover the id of the course inserted --------------------------------------------
        list($id_course) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

        //update tenant id
        updateTenantIdAfterInsert('%lms_course', $id_course, 'idCourse');

        //add course to tenant catalogue
        addCourseToTenantCatalogue($id_course);

        require_once _lms_ . '/admin/models/LabelAlms.php';
        $label_model = new LabelAlms();

        $label = $data_params['label'];

        $label_model->associateLabelToCourse($label, $id_course);

        //check if cloud version and course is mark default
        $this->setDefaultCourseForTenants($data_params, $id_course);

        // add this corse to the pool of course visible by the user that have create it -----
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $adminManager->addAdminCourse($id_course, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        }

        //if the scs exist create a room ----------------------------------------------------
        if ($GLOBALS['where_scs'] !== false) {
            require_once $GLOBALS['where_scs'] . '/lib/lib.room.php';

            $rules = [
                'room_name' => $data_params['course_name'],
                'room_type' => 'course',
                'id_source' => $id_course,
            ];
            $re = insertRoom($rules);
        }
        $course_idst = Tangerine365Course::createCourseLevel($id_course);

        // create the course menu -----------------------------------------------------------
        if (!createCourseMenuFromCustom($id_custom, $id_course, $course_idst)) {
            return ['err' => '_err_coursemenu'];
        }

        $res = [];

        if ($quota_exceeded) {
            $res['limit_reach'] = 1;
        }

        if ($error) {
            $res['err'] = '_err_course';
        } else {
            // Salvataggio CustomField
            require_once _adm_ . '/lib/lib.customfield.php';
            $extra_field = new CustomFieldList();
            $extra_field->setFieldArea('COURSE');
            $extra_field->storeFieldsForObj($id_course);

            //AUTO SUBSCRIPTION
            if (isset($data_params['auto_subscription']) && $data_params['auto_subscription'] == 1) {
                $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

                if (!$this->autoUserRegister($userId, $id_course)) {
                    exit('Error during autosubscription');
                }
            }
            $res['res'] = '_ok_course';
        }

        $course = new Tangerine365Course($id_course);
        Events::trigger('lms.course.created', ['id_course' => $id_course, 'course' => $course, 'parameters' => $data_params]);
        // Course Creation
        $courseInfo = $course->getAllInfo() ?: ['code' => $data_params['course_code'] ?? '', 'name' => $data_params['course_name'] ?? ''];
        \Tangerine365\lib\Audit\AuditLog::record('Course Creation', [
            'summary' => 'New course created',
            'event_type' => 'course.created',
            'category' => 'course',
            'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, $courseInfo),
            'context' => ['Course Type' => $courseInfo['course_type'] ?? ($data_params['course_type'] ?? '')],
        ]);

        return $res;
    }

    /**
     * Options used to describe learning_course changes in the audit log.
     */
    public static function auditCourseDiffOptions()
    {
        return [
            'ignore' => ['idCourse', 'create_date', 'created_at', 'tenant_id', 'course_vote', 'imported_from_connection', 'calendarId'],
            'html' => ['description', 'box_description'],
            'values' => [
                'subscribe_method' => ['0' => 'Administrators only', '1' => 'Moderated (admin approval)', '2' => 'Free'],
                'can_subscribe' => ['0' => 'Closed', '1' => 'Open', '2' => 'Open in period'],
                'status' => ['0' => 'Preparation', '1' => 'Available', '2' => 'Confirmed', '3' => 'Concluded', '4' => 'Cancelled'],
                'selling' => ['0' => 'No', '1' => 'Yes'],
                'is_default_course' => ['0' => 'No', '1' => 'Yes'],
                'enable_recommendation' => ['0' => 'No', '1' => 'Yes'],
                'point_to_all' => ['0' => 'No', '1' => 'Yes'],
                'allow_overbooking' => ['0' => 'No', '1' => 'Yes'],
                'direct_play' => ['0' => 'No', '1' => 'Yes'],
                'auto_unsubscribe' => ['0' => 'Not allowed', '1' => 'Needs approval', '2' => 'Allowed'],
            ],
        ];
    }

    public function upCourse($id_course = null, $data_params = null)
    {

        if (is_null($data_params)) {
            // Backward compatibility.
            $data_params = sanitizeData($_POST);
        }

        if (is_null($id_course)) {
            // Backward compatibility.
            $id_course = sanitizeInt(Tangerine365\lib\Get::req('id_course', DOTY_INT, 0));
        }

        require_once _base_ . '/lib/lib.upload.php';
        require_once _base_ . '/lib/lib.multimedia.php';
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.manmenu.php';

        // taken off the default list on this save: the tenants' copies follow the choice posted with it
        $wasDefaultRow = sql_fetch_row(sql_query('SELECT is_default_course FROM %lms_course WHERE idCourse = ' . (int) $id_course));
        $wasDefault = $wasDefaultRow && (int) $wasDefaultRow[0] === 1;

        $array_lang = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        $array_lang[] = 'none';

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        require_once _lms_ . '/admin/models/LabelAlms.php';
        $label_model = new LabelAlms();

        $label = $data_params['label'];

        $label_model->associateLabelToCourse($label, $id_course);

        // calc quota limit
        $quota = $data_params['course_quota'];
        if (isset($data_params['inherit_quota'])) {
            $quota = Tangerine365\lib\Get::sett('course_quota');
            $data_params['course_quota'] = COURSE_QUOTA_INHERIT;
        }
        $quota = (int)$quota * 1024 * 1024;

        $course_man = new Tangerine365Course($id_course);
        $used = $course_man->getUsedSpace();

        if ($data_params['course_name'] == '') {
            $data_params['course_name'] = Lang::t('_NO_NAME', 'course', 'lms');
        }

        $boxDescription = $data_params['course_box_descr'];

        if (strlen($boxDescription) > self::boxDescrMaxLimit) {
            $res['err'] = '_err_course_box_descr_max_limit';

            return $res;
        }

        // restriction on course status ------------------------------------------
        $user_status = 0;
        if (isset($data_params['user_status'])) {
            foreach ($data_params['user_status'] as $status => $val) {
                $user_status |= (1 << $status);
            }
        }

        // level that will be showed in the course --------------------------------
        $show_level = 0;
        if (isset($data_params['course_show_level'])) {
            foreach ($data_params['course_show_level'] as $lv => $val) {
                $show_level |= (1 << $lv);
            }
        }

        // save the file uploaded -------------------------------------------------

        $error = false;
        $quota_exceeded = false;

        $path = Tangerine365\lib\Get::sett('pathcourse');
        $path = '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

        $old_file_size = 0;
        if ((is_array($_FILES) && !empty($_FILES)) || (is_array($data_params['file_to_del']))) {
            sl_open_fileoperations();
        }

        // load user material ---------------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_user_material',
            $data_params['old_course_user_material'] ?? null,
            $path,
            ($quota != 0 ? $quota - $used : false),
            isset($data_params['file_to_del']['course_user_material'])
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_material = $arr_file['filename'];
        $used = $used + ($arr_file['new_size'] - $arr_file['old_size']);
        $old_file_size += $arr_file['old_size'];

        // course otheruser material -------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_otheruser_material',
            $data_params['old_course_otheruser_material'] ?? null,
            $path,
            ($quota != 0 ? $quota - $used : false),
            isset($data_params['file_to_del']['course_otheruser_material'])
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_othermaterial = $arr_file['filename'];
        $used = $used + ($arr_file['new_size'] - $arr_file['old_size']);
        $old_file_size += $arr_file['old_size'];

        // course demo-----------------------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_demo',
            $data_params['old_course_demo'],
            $path,
            ($quota != 0 ? $quota - $used : false),
            isset($data_params['file_to_del']['course_demo'])
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_demo = $arr_file['filename'];
        $used = $used + ($arr_file['new_size'] - $arr_file['old_size']);
        $old_file_size += $arr_file['old_size'];

        // course sponsor---------------------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_sponsor_logo',
            $data_params['old_course_sponsor_logo'],
            $path,
            ($quota != 0 ? $quota - $used : false),
            isset($data_params['file_to_del']['course_sponsor_logo']),
            true
        );
        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_sponsor = $arr_file['filename'];
        $used = $used + ($arr_file['new_size'] - $arr_file['old_size']);
        $old_file_size += $arr_file['old_size'];

        // course logo-----------------------------------------------------------------------------------
        $arr_file = $this->manageCourseFile(
            'course_logo',
            $data_params['old_course_logo'],
            $path,
            ($quota != 0 ? $quota - $used : false),
            isset($data_params['file_to_del']['course_logo']),
            true,
            640,
            170
        );

        $error |= $arr_file['error'];
        $quota_exceeded |= $arr_file['quota_exceeded'];
        $file_logo = $arr_file['filename'];
        $used = $used + ($arr_file['new_size'] - $arr_file['old_size']);
        $old_file_size += $arr_file['old_size'];
        // ----------------------------------------------------------------------------------------------
        sl_close_fileoperations();

        $date_begin = !empty($data_params['course_date_begin']) ? "'" . Format::pickerToDb($data_params['course_date_begin'], 'date') . "'" : "null";
        $date_end = !empty($data_params['course_date_end']) ? "'" . Format::pickerToDb($data_params['course_date_end'], 'date') . "'" : "null";
        $date_query = 'SELECT date_begin , date_end FROM %lms_course WHERE idCourse=' . (int)$id_course;
        $date_res = sql_query($date_query);
        list($old_date_begin , $old_date_end ) = sql_fetch_row($date_res);

        $new_date_begin = ($date_begin !== "null") ? str_replace("'", "", $date_begin) : null;
        $new_date_end   = ($date_end !== "null")   ? str_replace("'", "", $date_end)   : null;
        $date_changed =  (($old_date_begin ?: null) !== $new_date_begin || ($old_date_end ?: null) !== $new_date_end);
        // $date_end = Format::self::pickerToDb($data_params['course_date_end'], 'date');
        if ($data_params['can_subscribe'] == '2') {
            $sub_start_date = Format::pickerToDb($data_params['sub_start_date'], 'date');
            $sub_end_date = Format::pickerToDb($data_params['sub_end_date'], 'date');
        }

        $hour_begin = '-1';
        $hour_end = '-1';
        if ($data_params['hour_begin']['hour'] != '-1') {
            $hour_begin = (strlen($data_params['hour_begin']['hour']) == 1 ? '0' . $data_params['hour_begin']['hour'] : $data_params['hour_begin']['hour']);
            if ($data_params['hour_begin']['quarter'] == '-1') {
                $hour_begin .= ':00';
            } else {
                $hour_begin .= ':' . $data_params['hour_begin']['quarter'];
            }
        }

        if ($data_params['hour_end']['hour'] != '-1') {
            $hour_end = (strlen($data_params['hour_end']['hour']) == 1 ? '0' . $data_params['hour_end']['hour'] : $data_params['hour_end']['hour']);
            if ($data_params['hour_end']['quarter'] == '-1') {
                $hour_end .= ':00';
            } else {
                $hour_end .= ':' . $data_params['hour_end']['quarter'];
            }
        }

        $data = Events::trigger('lms.course.updating', ['id_course' => $id_course, 'old_course' => $course_man, 'parameters' => $data_params]);
        $data_params = $data['parameters'];
        $policy_point = isset($data_params['policy_point']) ? $data_params['policy_point'] : "";
        // update database ----------------------------------------------------

        $params = [
            'data_params' => $data_params,
            'id_course' => $id_course,
            'show_level' => $show_level,
            'array_lang' => $array_lang,
            'file_sponsor' => $file_sponsor,
            'file_logo' => $file_logo,
            'file_material' => $file_material,
            'file_othermaterial' => $file_othermaterial,
            'file_demo' => $file_demo,
            'date_begin' => $date_begin,
            'date_end' => $date_end,
            'hour_begin' => $hour_begin,
            'hour_end' => $hour_end,
            'user_status' => $user_status,
            'policy_point' => $policy_point,
            'sub_start_date' => $sub_start_date,
            'sub_end_date' => $sub_end_date
        ];
        $query_course = getQuery('CourseAlms', 'upCourse', $params);

        if (!sql_query($query_course)) {
            if ($file_sponsor != '') {
                sl_unlink($path . $file_sponsor);
            }
            if ($file_logo != '') {
                sl_unlink($path . $file_logo);
            }
            if ($file_material != '') {
                sl_unlink($path . $file_material);
            }
            if ($file_othermaterial != '') {
                sl_unlink($path . $file_othermaterial);
            }
            if ($file_demo != '') {
                sl_unlink($path . $file_demo);
            }

            $course_man->subFileToUsedSpace(false, $old_file_size);

            return ['err' => '_err_course'];
        }

        $this->setDefaultCourseForTenants($data_params, $id_course);
        if ($wasDefault && isBaseSuperAdmin() && empty($data_params['is_default_course'])) {
            require_once _lms_ . '/lib/lib.tenantcourseremoval.php';
            TenantCourseRemoval::apply((int) $id_course, (string) ($data_params['tenant_action'] ?? 'keep'),
                (int) ($data_params['notice_days'] ?? TenantCourseRemoval::DEFAULT_NOTICE_DAYS), 'undefault');
        }

        // cascade modify on all the edition of the course
        if (isset($data_params['cascade_on_ed']) && $id_course > 0) {
            $cinfo = $this->getInfo($id_course);
            $has_editions = $cinfo['course_edition'] > 0;
            $has_classrooms = $cinfo['course_type'] == 'classroom';

            $code = sanitizeData($data_params['course_code']);
            $name = sanitizeData($data_params['course_name']);
            $description = sanitizeData($data_params['course_descr']);
            if ($has_editions) {
                
                $query_editon = 'UPDATE %lms_course_editions '
                    . " SET code = '" . $code . "', "
                    . " name = '" . $name . "', "
                    . " description  = '" . $description . "' "
                    . " WHERE id_course = '" . $id_course . "' ";
                sql_query($query_editon);
            }

            if ($has_classrooms) {
                $query_editon = 'UPDATE %lms_course_date '
                    . " SET code = '" . $code . "', "
                    . " name = '" . $name . "', "
                    . " description  = '" . $description . "' "
                    . " WHERE id_course = '" . $id_course . "' ";
                sql_query($query_editon);
            }
        }

        $res = [];

        if ($quota_exceeded) {
            $res['limit_reach'] = 1;
        }

        // Salvataggio CustomField
        require_once _adm_ . '/lib/lib.customfield.php';
        $extra_field = new CustomFieldList();
        $extra_field->setFieldArea('COURSE');
        $extra_field->storeFieldsForObj($id_course);

        //AUTO SUBSCRIPTION
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $userSubscribed = $this->isUserSubscribedInCourse($userId, $id_course);
        if (intval($userSubscribed[0]) <= 0) {
            if (isset($data_params['auto_subscription']) && $data_params['auto_subscription'] == 1) {
                if (!$this->autoUserRegister($userId, $id_course)) {
                    exit('Error during autosubscription');
                }
            }
        }

        $res['res'] = '_ok_course';

        $new_course = new Tangerine365Course($id_course);
        Events::trigger('lms.course.updated', ['id_course' => $id_course, 'old_course' => $course_man, 'new_course' => $new_course]);

        // Course Info Edit: $course_man was loaded before the UPDATE, $new_course after it.
        $oldCourseInfo = $course_man->getAllInfo() ?: [];
        $newCourseInfo = $new_course->getAllInfo() ?: [];
        $changes = \Tangerine365\lib\Audit\AuditLog::diff($oldCourseInfo, $newCourseInfo, self::auditCourseDiffOptions());
        \Tangerine365\lib\Audit\AuditLog::record('Course Info Edit', [
            'summary' => $changes ? 'Course information updated' : 'Course information saved (no field changes detected)',
            'event_type' => 'course.updated',
            'category' => 'course',
            'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, $newCourseInfo ?: $oldCourseInfo),
            'changes' => $changes,
        ]);

    if($date_changed){
        $this->sendmail($id_course, $data_params['course_name'], $old_date_begin, $old_date_end, $new_date_begin, $new_date_end);
    }
        return $res;
    }

    public function sendmail($id_course, $course_name, $old_date_begin, $old_date_end, $new_date_begin, $new_date_end){
        require_once _base_ . '/lib/lib.eventmanager.php';
        $array_subst = [
            '[course]' => $course_name,
            '[old_date_begin]' => $old_date_begin,
            '[old_date_end]' => $old_date_end,
            '[new_date_begin]' => $new_date_begin,
            '[new_date_end]' => $new_date_end
        ];

        $msg_composer = new EventMessageComposer();
        $msg_composer->setSubjectLangText('email', '_COURSE_SCHEDULE_UPDATE_SUBJECT', $array_subst);
        $msg_composer->setBodyLangText('email', '_COURSE_SCHEDULE_UPDATE_TEXT', $array_subst);
        
        $sql = "SELECT idUser FROM %lms_courseuser WHERE idCourse = $id_course";
        $result = sql_query($sql);
        while ($row = sql_fetch_object($result)) {
            $recipients[] = $row->idUser;
        }
        createNewAlert('CourseScheduleUpdate', 'schedule', 'edit', '1', 'Course ' . $$course_name . ' schedule was modified', $recipients, $msg_composer);
    }

    public function manageCourseFile($new_file_id, $old_file, $path, $quota_available, $delete_old, $is_image = false, $width = 300, $height = 300)
    {
        $arr_new_file = (isset($_FILES[$new_file_id]) && $_FILES[$new_file_id]['tmp_name'] != '' ? $_FILES[$new_file_id] : false);
        $return = [
            'filename' => $old_file,
            'new_size' => 0,
            'old_size' => 0,
            'error' => false,
            'quota_exceeded' => false,
        ];

        if (($delete_old || $arr_new_file !== false) && $old_file != '') {
            // the flag for file delete is checked or a new file was uploaded ---------------------
            $return['old_size'] = Tangerine365\lib\Get::file_size(_files_ . $path . $old_file);
            if ($quota_available !== false) {
                $quota_available -= $return['old_size'];
            }
            sl_unlink($path . $old_file);
            $return['filename'] = '';
        }

        if (!empty($arr_new_file)) {
            // if present load the new file --------------------------------------------------------
            $filename = $new_file_id . '_' . mt_rand(0, 100) . '_' . time() . '_' . str_replace(' ', '_', $arr_new_file['name']);
            if ($is_image) {
                $re = createImageFromTmp(
                    $arr_new_file['tmp_name'],
                    $path . $filename,
                    $arr_new_file['name'],
                    $width,
                    $height,
                    true
                );

                if ($re < 0) {
                    $return['error'] = true;
                } else {
                    // after resize check size ------------------------------------------------------------
                    $size = Tangerine365\lib\Get::file_size(_files_ . $path . $filename);
                    if ($quota_available != 0 && $size > $quota_available) {
                        $return['quota_exceeded'] = true;
                        sl_unlink($path . $filename);
                    } else {
                        $return['new_size'] = $size;
                        $return['filename'] = $filename;
                    }
                }
            } else {
                // check if the filesize don't exceed the quota ----------------------------------------
                $size = Tangerine365\lib\Get::file_size($arr_new_file['tmp_name']);

                if ($quota_available != 0 && $size > $quota_available) {
                    $return['quota_exceeded'] = true;
                } else {
                    // save file ---------------------------------------------------------------------------
                    if (!sl_upload($arr_new_file['tmp_name'], $path . $filename)) {
                        $return['error'] = true;
                    } else {
                        $return['new_size'] = $size;
                        $return['filename'] = $filename;
                    }
                }
            }
        }

        return $return;
    }

    public function delCourse($id_course)
    {
        if ((int)$id_course <= 0) {
            return false;
        }

        require_once _lms_ . '/lib/lib.course.php';
        require_once _base_ . '/lib/lib.upload.php';

        $course_man = new Man_Course();

        $course = new Tangerine365Course($id_course);
        if (!$course->getAllInfo()) {
            return false;
        }

        Events::trigger('lms.course.deleting', ['id_course' => $id_course, 'course' => $course]);

        //remove course subscribed------------------------------------------

        $levels = &$course_man->getCourseIdstGroupLevel($id_course);
        foreach ($levels as $lv => $idst) {
            \Tangerine365\lib\Tangerine365::getAclManager()->deleteGroup($idst);
        }

        $alluser = getIDGroupAlluser($id_course);
        \Tangerine365\lib\Tangerine365::getAclManager()->deleteGroup($alluser);
        $course_man->removeCourseRole($id_course);
        $course_man->removeCourseMenu($id_course);

        $query = "DELETE FROM %lms_courseuser WHERE idCourse = '" . (int)$id_course . "'";
        $qres = sql_query($query);
        if (!$qres) {
            return false;
        }

        //--- remove course data ---------------------------------------------------

        $query_course = "SELECT imgSponsor, img_course, img_material, img_othermaterial, course_demo, course_type,course_edition
            FROM %lms_course
            WHERE idCourse = '" . (int)$id_course . "'";
        $qres = sql_query($query_course);
        list($file_sponsor, $file_logo, $file_material, $file_othermaterial, $file_demo, $course_type, $course_edition) = sql_fetch_row($qres);

        require_once _base_ . '/lib/lib.upload.php';

        $path = '/appLms/' . Tangerine365\lib\Get::sett('pathcourse');
        if (substr($path, -1) != '/' && substr($path, -1) != '\\') {
            $path .= '/';
        }
        sl_open_fileoperations();
        if ($file_sponsor != '') {
            sl_unlink($path . $file_sponsor);
        }
        if ($file_logo != '') {
            sl_unlink($path . $file_logo);
        }
        if ($file_material != '') {
            sl_unlink($path . $file_material);
        }
        if ($file_othermaterial != '') {
            sl_unlink($path . $file_othermaterial);
        }
        if ($file_demo != '') {
            sl_unlink($path . $file_demo);
        }
        sl_close_fileoperations();

        //if the scs exist delete course rooms
        if ($GLOBALS['where_scs'] !== false) {
            require_once _scs_ . '/lib/lib.room.php';
            $re = deleteRoom(false, 'course', $id_course);
        }

        //--- delete classroom or editions -----------------------------------------
        if ($course_type == 'classroom') {
            require_once _lms_ . '/admin/models/ClassroomAlms.php';

            $classroom_model = new ClassroomAlms($id_course);

            $classroom = $classroom_model->classroom_man->getDateIdForCourse($id_course);

            foreach ($classroom as $id_date) {
                if (!$classroom_model->classroom_man->delDate($id_date)) {
                    return false;
                }
            }
        } elseif ($course_edition == 1) {
            require_once _lms_ . '/admin/models/EditionAlms.php';
            $edition_model = new EditionAlms($id_course);

            $editions = $edition_model->getEditionIdFromCourse($id_course);

            foreach ($editions as $id_edition) {
                if (!$edition_model->edition_man->delEdition($id_edition)) {
                    return false;
                }
            }
        }
        //--- end classrooms or editions -------------------------------------------

        //--- clear LOs ------------------------------------------------------------

        require_once _lms_ . '/lib/lib.module.php';
        require_once _lms_ . '/lib/lib.param.php';
        require_once _lms_ . '/class.module/track.object.php';

        $arr_lo_param = [];
        $arr_lo_track = [];
        $arr_org_access = [];

        $query = 'SELECT * FROM %lms_organization WHERE idCourse = ' . (int)$id_course;
        $ores = sql_query($query);
        while ($obj = sql_fetch_object($ores)) {
            $deleted = true;
            if ($obj->idResource != 0 && $obj->objectType != '') {
                $lo = createLO($obj->objectType);
                $deleted = $lo->del($obj->idResource); //delete learning object
            }
            if ($deleted) {
                $arr_lo_track[] = $obj->idOrg;
                $arr_org_access[] = $obj->idOrg; //collect org access ids
                $arr_lo_param[] = $obj->idParam; //collect idParams ids
            }
        }

        //delete all organizations references for the course
        $query = 'DELETE FROM %lms_organization WHERE idCourse = ' . (int)$id_course;
        $res = sql_query($query);

        //delete LOs trackings
        if (!empty($arr_lo_track)) {
            $track_object = new Track_Object(false, 'course_lo');
            $track_object->delIdTrackFromCommon($arr_lo_track);
        }

        //delete org accesses
        if (!empty($arr_org_access)) {
            $query = 'DELETE FROM %lms_organization_access
                WHERE idOrgAccess IN (' . implode(',', $arr_org_access) . ')';
            $res = sql_query($query);
        }

        //delete lo params
        if (!empty($arr_lo_param)) {
            $query = 'DELETE FROM %lms_lo_param
                WHERE idParam IN (' . implode(',', $arr_lo_param) . ')';
        }

        //--- end LOs --------------------------------------------------------------

        //--- clear coursepath references ------------------------------------------
        require_once _lms_ . '/lib/lib.coursepath.php';
        $cman = new CoursePath_Manager();
        $cman->deleteCourseFromCoursePaths($id_course);
        //--- end coursepath references --------------------------------------------

        //--- clear certificates assignments ---------------------------------------
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
        $cman = new Certificate();
        $cman->deleteCourseCertificateAssignments($id_course);
        //--- end certificates assignments -----------------------------------------

        //--- clear labels ---------------------------------------------------------
        $lmodel = new LabelAlms();
        $lmodel->clearCourseLabel($id_course);
        //--- end labels -----------------------------------------------------------

        //--- clear advices --------------------------------------------------------
        require_once _lms_ . '/lib/lib.advice.php';
        $aman = new Man_Advice();
        $aman->deleteAllCourseAdvices($id_course);
        //--- end advices ----------------------------------------------------------

        //--- clear coursereports --------------------------------------------------
        require_once _lms_ . '/lib/lib.coursereport.php';
        $cman = new CourseReportManager();
        $cman->deleteAllReports($id_course);
        //--- end coursereports ----------------------------------------------------

        //--- clear competences ----------------------------------------------------
        $cmodel = new CompetencesAdm();
        $cmodel->deleteAllCourseCompetences($id_course);
        //--- end competences ------------------------------------------------------

        //remove customfield
        if (!sql_query('DELETE FROM ' . $GLOBALS['prefix_fw'] . "_customfield_entry WHERE id_field IN (SELECT id_field FROM core_customfield WHERE area_code = 'COURSE') AND id_obj = '" . $id_course . "'")) {
            return false;
        }

        //--- finally delete course from courses table -----------------------------
        if (!sql_query("DELETE FROM %lms_course WHERE idCourse = '" . $id_course . "'")) {
            return false;
        }

        Events::trigger('lms.course.deleted', ['id_course' => $id_course, 'course' => $course]);

        // Course Deletion ($course was loaded before the delete, so the snapshot survives it)
        $courseData = $course->getAllInfo() ?: [];
        \Tangerine365\lib\Audit\AuditLog::record('Course Deletion', [
            'summary' => 'Course deleted',
            'event_type' => 'course.deleted',
            'category' => 'course',
            'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, $courseData),
            'context' => ['Course Type' => $courseData['course_type'] ?? ''],
        ]);

        return true;
    }

    public function hasEditionsOrClassrooms($id_course)
    {
        if ($this->edition_man->getEditionNumber($id_course) > 0) {
            return true;
        }
        if ($this->classroom_man->getDateNumber($id_course, true) > 0) {
            return true;
        }

        return false;
    }

    public function getInfo($id_course = false, $id_edition = false, $id_date = false)
    {
        $_id_course = ($id_course ? $id_course : $this->id_course);
        $_id_edition = ($id_edition ? $id_edition : $this->id_edition);
        $_id_date = ($id_date ? $id_date : $this->id_date);

        if (!$_id_course) {
            return false;
        }
        if (!$_id_edition && !$_id_date) {
            return $this->course_man->getCourseInfo($_id_course);
        }
        if ($_id_edition > 0) {
            return $this->edition_man->getEditionInfo($_id_edition);
        }
        if ($_id_date > 0) {
            return $this->classroom_man->getDateInfo($_id_date);
        }

        return false;
    }

    /**
     * Categories for the course form picker, scoped like the course list tree: the main site lists base categories
     * only (not the copies carried over to tenants), a tenant site only its own. $tenantId lets the base Super
     * Administrator open a tenant's course with that tenant's categories; a tenant site ignores it (getTenantQuery).
     */
    public function getCategoryForDropdown($tenantId = null)
    {
        $query = 'SELECT idCategory, path, lev'
            . ' FROM %lms_category'
            . ' WHERE 1 = 1' . getTenantQuery('%lms_category', '', 'tenant_id', true, $tenantId)
            . ' ORDER BY iLeft';

        $result = sql_query($query);
        $res = ['0' => 'root'];

        while (list($id_cat, $path, $level) = sql_fetch_row($result)) {
            $arrayName = explode('/', $path);
            $name = end($arrayName);

            for ($i = 0; $i < $level; ++$i) {
                $name = '&nbsp;&nbsp;' . $name;
            }

            $res[$id_cat] = $name;
        }

        return $res;
    }

    public function getCategoryName($id_category)
    {
        if ($id_category == 0) {
            return 'root';
        }

        $query = 'SELECT path'
            . ' FROM %lms_category'
            . ' WHERE idCategory = ' . (int)$id_category;

        list($path) = sql_fetch_row(sql_query($query));

        return end(explode('/', $path));
    }

    public function getCourseWithCertificate()
    {
        $query = 'SELECT DISTINCT id_course'
            . ' FROM %lms_certificate_course';

        $result = sql_query($query);
        $res = [];

        while (list($id_course) = sql_fetch_row($result)) {
            $res[$id_course] = $id_course;
        }

        return $res;
    }

    public function getCourseWithCompetence()
    {
        $query = 'SELECT DISTINCT id_course'
            . ' FROM %lms_competence_course';

        $result = sql_query($query);
        $res = [];

        while (list($id_course) = sql_fetch_row($result)) {
            $res[$id_course] = $id_course;
        }

        return $res;
    }

    public function getCoursesStudentsNumber($courses)
    {
        if (is_numeric($courses)) {
            $courses = [(int)$courses];
        }
        if (!is_array($courses) || empty($courses)) {
            return false;
        }

        $usersFilterIds = $this->getAdminRelatedUserIds();
        $output = [];
        foreach ($courses as $idCourse) {
            $output[$idCourse] = 0;
        }

        $query = 'SELECT idCourse, COUNT(*) as count FROM %lms_courseuser '
            . ' WHERE idCourse IN (' . implode(',', $courses) . ') '
            . ' AND LEVEL = 3 AND waiting <= 0 and COALESCE(status,0) >= 0 ';

        if (count($usersFilterIds)) {
            $query .= 'AND idUser in (' . implode(',', $usersFilterIds) . ')';
        }

        $query .= ' GROUP BY idCourse';

        $res = sql_query($query);

        foreach ($res as $row) {
            $output[$row['idCourse']] = (int)$row['count'];
        }

        $params = [
            'courses' => $courses,
            'usersFilterIds' => $usersFilterIds
        ];
        $class_real_count = getQuery('CourseAlms', 'getCoursesStudentsNumber', $params);

        $resClass = sql_query($class_real_count);
        foreach ($resClass as $row) {
            $output[$row['idCourse']] = (int)$row['count'];
        }

        return $output;
    }

    private function autoUserRegister($idMember, $idCourse)
    {
        // Start a transaction
        // sql_query('BEGIN TRANSACTION');

        // Retrieve the idst for the specified course
        $idCourse = sanitizeInt($idCourse);
        $groupid = "/lms/course/{$idCourse}/subscribed/7";
        $query = "SELECT idst FROM %adm_group WHERE groupid = '$groupid'";
        $res = sql_query($query);
        $idst = sql_fetch_row($res);

        if ($idst) {
            // Insert the user into %adm_group_members
            $params = [
                'idst' => $idst[0],
                'idMember' => $idMember
            ];
            $query = getQuery('CourseAlms', 'autoUserRegister', $params);
            if (sql_query($query)) {
                // Check if the user is already subscribed to the course
                $row = $this->isUserSubscribedInCourse($idMember, $idCourse);
                if ($row && $row[0] == 0) {
                    // Insert the user into %lms_courseuser
                    $query = "INSERT INTO %lms_courseuser (idUser, idCourse, LEVEL, waiting, subscribed_by, date_inscr)
                          VALUES ('{$idMember}', '{$idCourse}', '7', '0', '{$idMember}', NOW())";
                    if (sql_query($query)) {
                        require_once _lms_ . '/lib/lib.subscribe.php';
                        CourseSubscribe_Manager::triggerCourseUserCreated($idMember, $idCourse, 7, 0);
                        // Commit the transaction if all queries succeed
                        // sql_query('COMMIT');
                        return true;
                    }
                }
            }
        }

        // Roll back the transaction if any query fails
        // sql_query('ROLLBACK');
        return false;
    }

    // private function autoUserRegister_dep($idMember, $idCourse)
    // {
    //     $query = "SELECT idst FROM %adm_group WHERE groupid = ('/lms/course/" . $idCourse . "/subscribed/7')";
    //     $res = sql_query($query);

    //     $idst = sql_fetch_row($res);

    //     sql_query('BEGIN TRANSACTION');

    //     $query = "INSERT INTO %adm_group_members (idst, idstMember, [filter]) VALUES ('" . $idst[0] . "','" . $idMember . "','')";

    //     if (sql_query($query)) {
    //         $row = $this->isUserSubscribedInCourse($idMember, $idCourse);

    //         if ($row[0] == 0) {
    //             $query = "INSERT INTO %lms_courseuser (idUser, idCourse, LEVEL, waiting, subscribed_by, date_inscr) VALUES ('" . $idMember . "', '" . $idCourse . "', '7', '0', '" . $idMember . "', 'now()')";

    //             if (sql_query($query)) {
    //                 sql_query('COMMIT');

    //                 return true;
    //             }
    //         } else {
    //             sql_query('ROLLBACK');

    //             return false;
    //         }
    //     }

    //     return false;
    // }

    public function isUserSubscribedInCourse($idMember, $idCourse)
    {
        $query = 'SELECT COUNT(*) FROM %lms_courseuser WHERE idUser = ' . $idMember . ' AND idCourse = ' . $idCourse;

        $res = sql_query($query);

        $row = sql_fetch_row($res);

        return $row;
    }

    public function getAdminRelatedUserIds()
    {
        $usermanagementAdm = new UsermanagementAdm();
        $usersFilterIds = [];
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (ADMIN_GROUP_ADMIN == $currentUser->getUserLevelId()) {

            $nodes = $usermanagementAdm->getAdminFolders($currentUser->getIdSt(), true);

            foreach ($nodes as $node) {
                $pagination['results'] = $usermanagementAdm->getTotalUsers($node, false);

                $usersFilterIds = array_merge($usersFilterIds, array_keys($usermanagementAdm->getUsersList($node, true, $pagination)));
            }
        }

        return $usersFilterIds;
    }

    public function getListTototalUserCertificate($id_course, $id_certificate, $cf)
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
        $regset = Format::instance();
        $usermanagementAdm = new UsermanagementAdm();
        $date_format = $regset->date_token;

        $users = [];
        $usersFilterIds = $this->getAdminRelatedUserIds();
        if(isMssql()){
            $mssqlDateFormat = str_replace(
                ['%d', '%m', '%Y'],
                ['dd', 'MM', 'yyyy'],
                $date_format
            );

            $dateCompleteExpr = "FORMAT(cu.date_complete, '{$mssqlDateFormat}')";
            $onDateExpr       = "FORMAT(ca.on_date, '{$mssqlDateFormat}')";
            $elapsedExpr      = "SUM(DATEDIFF(SECOND, enterTime, lastTime))";
        }else{
            $dateCompleteExpr = "DATE_FORMAT(cu.date_complete, '{$date_format}')";
            $onDateExpr       = "DATE_FORMAT(ca.on_date, '{$date_format}')";
            $elapsedExpr      = "SUM(TIMESTAMPDIFF(SECOND, enterTime, lastTime))";
        }

        $query = "SELECT u.idst, u.userid, u.firstname, u.lastname, {$dateCompleteExpr} AS dateComplete, {$onDateExpr} AS onDate, cu.idUser as id_user,
                cu.status , cu.idCourse, cc.id_certificate, c.name as name_certificate, t_elapsed.elapsed
                FROM %adm_user as u
                JOIN %lms_courseuser as cu ON u.idst = cu.idUser
                JOIN %lms_certificate_course as cc ON cc.id_course = cu.idCourse
                JOIN %lms_certificate as c ON c.id_certificate = cc.id_certificate
                LEFT JOIN %lms_certificate_assign as ca ON ca.id_course = cu.idCourse AND ca.id_user = cu.idUser AND ca.id_certificate = cc.id_certificate
                LEFT JOIN
                    (SELECT iduser, idcourse, {$elapsedExpr} AS elapsed
                    FROM learning_tracksession GROUP BY iduser, idcourse
                    ) t_elapsed ON t_elapsed.idcourse = cu.idCourse AND cu.idUser = t_elapsed.idUser
                WHERE 1=1 " . ($id_certificate != 0 ? "AND cc.id_certificate = " . $id_certificate : "") . " AND COALESCE(t_elapsed.elapsed,0) >= COALESCE(cc.minutes_required,0)*60 AND cu.idCourse='" . (int)$id_course . "'";

        if (count($usersFilterIds)) {
            $query .= ' AND u.idst IN (' . implode(',', $usersFilterIds) . ')';
        }

        $res = sql_query($query);

        foreach ($res as $row) {
            $idst = $row['idst'];
            $userid = $row['userid'];
            $firstname = $row['firstname'];
            $lastname = $row['lastname'];
            $date_complete = $row['dateComplete'];
            $on_date = $row['onDate'];
            $id_user = $row['id_user'];
            $status = $row['status'];
            $id_course = $row['idCourse'];
            $id_certificate = $row['id_certificate'];
            $name_certificate = $row['name_certificate'];

            foreach ($cf as $i => $value) {
                $cf[$i] = '';
            }
            $url = 'index.php?modname=certificate&amp;certificate_id=' . $id_certificate . '&amp;course_id=' . $id_course . '&amp;user_id=' . $id_user . '&amp;of_platform=lms';
            if ($on_date != null) {
                $operation_url = $url . '&amp;op=send_certificate';
                //$cell_down_gen = "<a href='" . $operation_url . "' class='ico-wt-sprite subs_pdf'>" . Lang::t('_DOWNLOAD', 'certificate') . '</a>';
                $cell_down_gen = '<div class="btn-group mb-5">
                                      <button type="button" class="waves-effect waves-light btn forma-button" onclick="download_certificate(' . $id_user . ',' . $id_course . ',' . $id_certificate . ',\'pdf\');">
                                        <i data-lucide="file-text"></i> PDF
                                      </button>
                                      <button type="button" class="waves-effect waves-light btn forma-button" onclick="download_certificate(' . $id_user . ',' . $id_course . ',' . $id_certificate . ',\'png\');">
                                        <i data-lucide="file-image"></i> PNG
                                      </button>
                                    </div>';


                $cell_del_cert = Tangerine365\lib\Get::sprite_link('subs_del', $url . '&op=del_report_certificate&from=' . Tangerine365\lib\Get::req('from'), Lang::t('_DEL', 'certificate'));
            } else {
                $operation_url = $url . '&amp;op=print_certificate';
                $generate = 'javascript:print_certificate(' . $id_user . ',' . $id_course . ',' . $id_certificate . ')';
                $cell_down_gen = "<a href='" . $generate . "' class='forma-button'><i data-lucide=\"file-text\"></i>" . Lang::t('_GENERATE', 'certificate') . '</a>';
                $cell_del_cert = '';
            }

            $user1 = [
                'id_user' => $id_user, 'id_certificate' => $id_certificate, 'edition' => $this->getInfoClassroom($id_user, $id_course), 'username' => substr($userid, 1),
                'lastname' => $lastname, 'firstname' => $firstname,
            ];
            // getting custom fields values
            $cf_values = $usermanagementAdm->getCustomFieldUserValues((int)$id_user);
            $cf = array_replace($cf, $cf_values);
            $user2 = [];
            foreach ($cf as $key => $value) {
                $user2["cf_$key"] = $value;
            }
            $user3 = ['status' => $status, 'name_certificate' => $name_certificate, 'date_complete' => $date_complete, 'on_date' => $on_date, 'cell_down_gen' => $cell_down_gen, 'cell_del_cert' => $cell_del_cert];

            $users[] = array_merge($user1, $user2, $user3);
        }

        return $users;
    }

    protected function getInfoClassroom($id_user, $id_course)
    {
        $query = "SELECT cd.code, cd.name
                 FROM %lms_course_date AS cd
                 INNER JOIN %lms_course_date_user cdu ON cd.id_date = cdu.id_date
                 WHERE id_course = $id_course
                 AND cdu.id_user = $id_user
                 ORDER BY cd.id_date DESC LIMIT 1";


        return sql_fetch_row(sql_query($query)) ?: '';
    }


    public function getCourseCompletedPercentage($idCourse, $idUser): array
    {

        require_once _lms_ . '/lib/lib.stats.php';

        $totalArray = getCountableCourseItems(
            $idCourse,
            false,
            $idUser,
            false
        );

        $total = count($totalArray);
        $tot_complete = getStatStatusCount(
            $idUser,
            $idCourse,
            ['completed', 'passed'],
            $totalArray
        );

        $tot_failed = getStatStatusCount(
            $idUser,
            $idCourse,
            ['failed'],
            $totalArray
        );

        $result['complete_percentage'] = 0;
        $result['failed_percentage'] = 0;
        if ($total > 0) {
            $result['complete_percentage'] = round(($tot_complete / $total) * 100, 2);
            $result['failed_percentage'] = round(($tot_failed / $total) * 100, 2);
        }

        return $result;
    }

    public function updateFolderStatus($id, $status)
    {
        $params = [
            'id' => $id,
            'status' => $status
        ];
        $query = getQuery('CourseAlms', 'updateFolderStatus', $params);
        sql_query($query);
    }

    public function updateDefaultCourse($id_course, $action, $applyToExistingTenants = 0)
    {
        $id_course = (int)$id_course;
        if ($id_course <= 0) {
            return false;
        }

        $is_default_course = $action === 'set' ? 1 : 0;

        $res = sql_query("UPDATE %lms_course SET is_default_course = $is_default_course WHERE idCourse = $id_course");

        if ($res && $applyToExistingTenants) {
            $param = [
                'id_course' => $id_course,
                'is_default_course' => $is_default_course,
                'applyToExistingTenants' => $applyToExistingTenants
            ];
            $this->setDefaultCourseForTenants($param, $id_course);
        }

        return true;
    }

    public function setDefaultCourseForTenants(array $data_params, int $courseId = 0): void
    {
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.courseduplicator.php';
        if (!isCloudInstance() || !isBaseSuperAdmin()) {
            return;
        }

        if (empty($data_params['applyToExistingTenants']) || (int)$data_params['applyToExistingTenants'] !== 1) {
            return;
        }

        if ($courseId <= 0 && isset($data_params['id_course'])) {
            $courseId = sanitizeInt($data_params['id_course']);
        }

        if ($courseId <= 0) {
            return;
        }

        $make_default_course = !empty($data_params['is_default_course']) && (int)$data_params['is_default_course'] === 1;

        if (!$make_default_course) {
            return;
        }

        $courseMan = new Tangerine365Course($courseId);
        $courseInfo = $courseMan->getAllInfo();
        $course_code = $courseInfo['code'];

        $tenants = $this->getTenantsWithoutCourse($course_code);
        if (empty($tenants)) {
            return;
        }

        foreach ($tenants as $tenantId => $tenant) {
            $catalogId = (int)$tenant['catalogueId'];

            $duplicator = new CourseDuplicator();
            $result = $duplicator->duplicateCourses([$courseId], $tenantId);
            if ($result['success'] && !empty($result['new_course_ids'])) {
                $newCourseId = (int)$result['new_course_ids'][0];

                //add the course to the tenant catalogue
                sql_query("INSERT INTO {$GLOBALS['prefix_lms']}_catalogue_entry
                   (idCatalogue, idEntry, type_of_entry)
                       VALUES ('{$catalogId}', '{$newCourseId}', 'course')");
            }
        }
    }

    private function getTenantsWithoutCourse(string $courseCode): array
    {
        $courseCode = sql_escape_string($courseCode);
        $tableCourse = $GLOBALS['prefix_lms'] . "_course";
        $query = "
        SELECT cdc.*
        FROM core_domain_configs cdc
        LEFT JOIN {$tableCourse} lc
               ON cdc.orgId = lc.tenant_id
              AND lc.code = '{$courseCode}'
              WHERE lc.idCourse IS NULL AND cdc.orgId > 0";

        $result = sql_query($query);
        $tenants = [];
        while ($result && ($row = sql_fetch_assoc($result))) {
            $tenants[$row['orgId']] = $row;
        }

        return $tenants;
    }

    private function getCourseStatusFilter($courseStatus, $isCountQuery = false)
    {
        switch ($courseStatus) {
            case 'active':
                return " AND status IN ('1', '2') ";

            case 'subscribed':
                return $isCountQuery
                    ? " AND idCourse IN (
                            SELECT DISTINCT idCourse
                            FROM %lms_courseuser
                            WHERE waiting = 0
                        ) "
                    : " AND COALESCE(cu.subscriptions, 0) > 0 ";

            case 'awaiting_subs':
                return $isCountQuery
                    ? " AND idCourse IN (
                            SELECT DISTINCT idCourse
                            FROM %lms_courseuser
                            WHERE waiting = 1
                        ) "
                    : " AND COALESCE(cu.pending, 0) > 0 ";

            case 'monthly_subs':
                $startDate = date('Y-m-01');
                $endDate = date('Y-m-t') . ' 23:59:59';

                return $isCountQuery
                    ? " AND idCourse IN (
                            SELECT DISTINCT idCourse
                            FROM %lms_courseuser
                            WHERE date_inscr >= '{$startDate}'
                            AND date_inscr <= '{$endDate}'
                    ) "
                    : " AND c.idCourse IN (
                            SELECT DISTINCT idCourse
                            FROM %lms_courseuser
                            WHERE date_inscr >= '{$startDate}'
                            AND date_inscr <= '{$endDate}'
                    ) ";

            case 'all':
            default:
                return '';
        }
    }
}
