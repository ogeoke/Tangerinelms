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

class ElearningLmsController extends LmsController
{
    public $name = 'elearning';

    public $ustatus = [];
    public $cstatus = [];

    public $levels = [];

    public $path_course = '';

    protected $_default_action = 'show';

    public $info = [];

    public function init()
    {
        YuiLib::load('base,tabview');

        if (!$this->session->has('id_common_label')) {
            $this->session->set('id_common_label', -1);
            $this->session->save();
        }

        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.subscribe.php';
        require_once _lms_ . '/lib/lib.levels.php';

        $this->cstatus = [
            CST_PREPARATION => '_CST_PREPARATION',
            CST_AVAILABLE => '_CST_AVAILABLE',
            CST_EFFECTIVE => '_CST_CONFIRMED',
            CST_CONCLUDED => '_CST_CONCLUDED',
            CST_CANCELLED => '_CST_CANCELLED',
        ];

        $this->ustatus = [
            //_CUS_RESERVED 		=> '_T_USER_STATUS_RESERVED',
            _CUS_WAITING_LIST => '_WAITING_USERS',
            _CUS_CONFIRMED => '_T_USER_STATUS_CONFIRMED',

            _CUS_SUBSCRIBED => '_T_USER_STATUS_SUBS',
            _CUS_BEGIN => '_T_USER_STATUS_BEGIN',
            _CUS_END => '_T_USER_STATUS_END',
        ];
        $this->levels = CourseLevel::getTranslatedLevels();
        $this->path_course = $GLOBALS['where_files_relative'] . '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . '/';

        $upd = new UpdatesLms();
        $this->info = $upd->courseUpdates();
    }

    public function fieldsTask()
    {
        $level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if (Tangerine365\lib\Get::sett('request_mandatory_fields_compilation', 'on') === 'on' && $level !== ADMIN_GROUP_GODADMIN) {
            require_once _adm_ . '/lib/lib.field.php';
            $fl = new FieldList();
            $idst_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
            $res = $fl->storeFieldsForUser($idst_user);
            \Tangerine365\lib\Audit\AuditLog::record('User Profile Edit', [
                'summary' => $res ? 'User completed their profile data (mandatory fields)' : 'User profile data (mandatory fields) could not be saved',
                'event_type' => 'user.profile_updated',
                'category' => 'user',
                'result' => $res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::user($idst_user),
                'context' => ['Source' => 'Mandatory fields request'],
            ]);
        }
        Util::jump_to('index.php?r=elearning/show');
    }

    public function showTask()
    {
        $model = new ElearningLms();

        // update behavior for on_usercourse_empty: applies only after login
        if (Tangerine365\lib\Get::sett('on_usercourse_empty') === 'on' && !$this->session->get('logged_in')) {
            $conditions_t = [
                'cu.iduser = :id_user',
                'cu.waiting = 0',
                'cu.status <> 4',
            ];

            $params_t = [
                ':id_user' => (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId(),
            ];

            $cp_courses = $model->getUserCoursePathCourses(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());
            if (!empty($cp_courses)) {
                $conditions_t[] = 'cu.idCourse NOT IN (' . implode(',', $cp_courses) . ')';
            }

            $courselist_t = $model->findAll($conditions_t, $params_t);

            if (empty($courselist_t)) {
                Util::jump_to('index.php?r=lms/catalog/show&op=unregistercourse');
            }
        }

        $block_list = [];
        $tb_label = (Tangerine365\lib\Get::sett('use_course_label', false) == 'off' ? false : true);
        if (!$tb_label) {
            $this->session->set('id_common_label', 0);
            $this->session->save();
        } else {
            $id_common_label = Tangerine365\lib\Get::req('id_common_label', DOTY_INT, -1);
            $this->session->set('id_common_label', $id_common_label);
            $block_list['labels'] = true;
        }


        $statusFilters = $model->getFilterStatusCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());
        $_select_category = Form::getInputDropdown('', 'course_search_filter_cat', 'filter_cat', $model->getListCategory(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), false), 0, 'title="'.Lang::t('_CATEGORY_SELECTED', 'course').'"');
        $_select_category = str_replace('class="form-control "', 'class="selectpicker"  data-selected-text-format="count > 1" data-width="" multiple data-actions-box="true"', $_select_category);

        $_select_course_type = Form::getInputDropdown('', 'course_search_filter_type', 'filter_type', $model->getFilterCourseType(), 'all', 'title="'.Lang::t('_COURSE_TYPE_SELECTION', 'course').'"');
        $_select_course_type = str_replace('class="form-control "', 'class="selectpicker"  data-selected-text-format="count > 1" data-width="" data-actions-box="true"', $_select_course_type);

        $_select_year = Form::getInputDropdown('', 'course_search_filter_year', 'filter_year', $model->getFilterYears(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst()), 0, 'title="'.Lang::t('_YEAR_SELECTION', 'simplesel').'"');
        $_select_year = str_replace('class="form-control "', 'class="selectpicker"  data-selected-text-format="count > 1" data-width=""  data-actions-box="true"', $_select_year);


        require_once _lms_ . '/lib/lib.ecms_task.php';
        $recommendations = EcmsTask::recommendationsFor((int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        if (!empty($recommendations)) {
            $this->render('_ecms_recommendations', ['recommendations' => $recommendations]);
        }

        if ($tb_label) {
            require_once _lms_ . '/admin/models/LabelAlms.php';
            $label_model = new LabelAlms();
            $user_label = $label_model->getLabelForUser(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getId());
            $this->render('_tabs_block', ['block_list' => $block_list, 'use_label' => $tb_label, 'label' => $user_label, 'current_label' => $id_common_label]);
        } else {
            $this->render('_tabs_block', ['block_list' => $block_list, 'use_label' => $tb_label, 'statusFilters' => $statusFilters,
                                                    '_select_category' => $_select_category, '_select_course_type' => $_select_course_type, '_select_year' => $_select_year]);
        }

        // add feedback:
        // - feedback_type: [err|inf] display error feedback or info feedback
        // - feedback_code: translation code of message
        // - feedback_extra: extrainfo concat at end message
        $feedback_code = Tangerine365\lib\Get::req('feedback_code', DOTY_STRING, '');
        $feedback_type = Tangerine365\lib\Get::req('feedback_type', DOTY_STRING, '');
        $feedback_extra = Tangerine365\lib\Get::req('feedback_extra', DOTY_STRING, '');
        switch ($feedback_type) {
            case 'err':
                $msg = Lang::t($feedback_code, 'login') . ' ' . $feedback_extra;
                UIFeedback::error($msg);
                break;
            case 'inf':
                $msg = Lang::t($feedback_code, 'login') . ' ' . $feedback_extra;
                UIFeedback::info($msg);
                break;
        }
    }

    public function allTask()
    {
        // ELEARNING
        $model = new ElearningLms();

        $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');
        $filter_type = Tangerine365\lib\Get::req('filter_type', DOTY_STRING, '');
        $filter_cat = Tangerine365\lib\Get::req('filter_cat', DOTY_STRING, '');
        $filter_year = Tangerine365\lib\Get::req('filter_year', DOTY_STRING, 0);
        $filter_status = Tangerine365\lib\Get::req('filter_status', DOTY_STRING, '');

        $conditions = [
            'cu.iduser = :id_user',
            'cu.waiting = 0',
            'cu.status <> 4',
        ];

        $params = [
            ':id_user' => (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId(),
        ];

        if (!empty($filter_text)) {
            $conditions[] = "(c.code LIKE '%:keyword%' OR c.name LIKE '%:keyword%' OR cat.path LIKE '%:keyword%')";
            $params[':keyword'] = $filter_text;
        }

        if (!empty($filter_year)) {
            $str_cond_year = '';
            $conditions[] = "(cu.date_inscr >= ':year-00-00 00:00:00' AND cu.date_inscr <= ':year-12-31 23:59:59')";
            $params[':year'] = $filter_year;
        }

        if (!empty($filter_cat) && $filter_cat !== '0') {
            $conditions[] = '(c.idCategory in (:filter_category) )';
            $arr_cat = explode(',', $filter_cat);
            $arr_cat = array_map(
                function ($value) {
                    return (int) $value;
                },
                $arr_cat
            );
            $arr_cat = array_unique($arr_cat);
            $params[':filter_category'] = implode(',', $arr_cat);
        }

        // course status : all status, new, completed, in progress
        if ($filter_status !== '' && $filter_status !== 'all') {
            $arr_status = explode(',', $filter_status);
            $arr_status = array_map(
                function ($value) {
                    return (int) $value;
                },
                $arr_status
            );
            $arr_status = array_unique($arr_status);
            $conditions[] = '(cu.status in (' . implode(',', $arr_status) . ') )';
        } elseif ($filter_status === 'all') {
            $conditions[] = '(c.status <> 3 ) AND c.idCourse NOT IN (
                SELECT id_course FROM learning_course_date AS dt
                INNER JOIN learning_course_date_user du ON dt.id_date = du.id_date
                WHERE dt.id_course = c.idCourse AND status IN (1,2) AND du.id_user = ' . $params[':id_user'] . '
            ) ';
            $conditions[] = '(cu.status <> 2)';// NO completed courses
        }

        // course type: elearning, all, classroom
        if ($filter_type !== 'all') {
            $conditions[] = "c.course_type = ':course_type'";
            $params[':course_type'] = $filter_type;
        }

        $courselist = $model->findAll($conditions, $params);

        foreach ($courselist as $k => $course_array) {
            $course = CourseLms::getCourseParsedData($course_array);
            $course['courseBoxEnabled'] = CourseLms::isBoxEnabledForElearningAndClassroomInElearning($course);
            $courselist[$k] = $course;
        }
        if (useNewUi() && $courselist) {
            $courselist = $this->withOneGovListData($courselist, $params[':id_user']);
        }
        switch ($filter_type) {
            case 'elearning':
                $ft = Lang::t('_ELEARNING', 'catalogue');
                break;
            case 'classroom':
                $ft = Lang::t('_CLASSROOM_COURSE', 'cart');
                break;
            case 'all':
                $ft = Lang::t('_ALL_COURSES', 'standard');
                break;
            default:
                break;
        }

        $recentlyViewedCourses = $this->getRecentlyViewedCourses();
        if (useNewUi() && $recentlyViewedCourses) {
            // 1Gov Recently Viewed cards show the course category as a chip
            require_once _lms_ . '/lib/lib.onegov_learner.php';
            $categories = OneGovLearner::categoryNames(array_column($recentlyViewedCourses, 'idCategory'));
            foreach ($recentlyViewedCourses as &$recent) {
                $recent['og_category'] = $categories[(int) ($recent['idCategory'] ?? 0)] ?? '';
            }
            unset($recent);
        }

        require_once _lms_ . '/lib/lib.middlearea.php';
        $this->render('courselist', [
            'path_course' => $this->path_course,
            'courselist' => $courselist,
            'keyword' => $filter_text,
            'ustatus' => $this->ustatus,
            'levels' => $this->levels,
            'stato_corso' => 'all_task',
            'filter_type' => $ft,
            'current_user' => $params[':id_user'],
            'recentlyViewedCourses' => $recentlyViewedCourses
        ]);
    }

    /**
     * 1Gov My Courses List view: progress, status label and last activity per course.
     * Read-only; the list itself (filters, order, access) is unchanged.
     */
    private function withOneGovListData(array $courselist, int $idUser): array
    {
        require_once _lms_ . '/lib/lib.onegov_learner.php';
        $activity = OneGovLearner::activityPerCourse($idUser, array_column($courselist, 'idCourse'));
        $courseAlms = new CourseAlms();
        $subscribe = new CourseSubscribe_Manager();
        foreach ($courselist as &$course) {
            // ponytail: progress is a few queries per course, as in Recently Viewed; batch it if lists grow past ~100 courses
            $stats = $courseAlms->getCourseCompletedPercentage($course['idCourse'], $idUser);
            $course['og_progress'] = isset($stats['complete_percentage']) ? (float) $stats['complete_percentage'] : null;
            $course['og_status'] = $subscribe->getUserStatusTr((int) ($course['user_status'] ?? 0)) ?? '';
            $course['og_last_activity'] = $activity[(int) $course['idCourse']]['last'] ?? null;
        }
        unset($course);

        return $courselist;
    }

    public function allLabelTask()
    {
        require_once _lms_ . '/admin/models/LabelAlms.php';
        $label_model = new LabelAlms();
        $user_label = $label_model->getLabelForUser(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getId());
        $ret = '';
        foreach ($user_label as $id_common_label => $label_info) {
            $url = 'index.php?r=elearning/show&amp;id_common_label=' . $id_common_label;
            $ret .= '<div class="label_container">'
                . '<a class="no_decoration" href="' . $url . '">'
                . '<span class="label_image_cont">'
                . '<img class="label_image" src="' . ($label_info['image'] !== '' ? $GLOBALS['where_files_relative'] . '/appLms/label/' . $label_info['image'] : Tangerine365\lib\Get::tmpl_path('base') . 'images/course/label_image.png') . '" />'
                . '</span>'
                . '<span class="label_info_con">'
                . '<span class="label_title">' . $label_info['title'] . '</span>'
                . ($label_info['description'] !== '' ? '<br /><span id="label_description_' . $id_common_label . '" class="label_description" title="' . html_entity_decode($label_info['description']) . '">' . $label_info['description'] . '</span>' : '')
                . '</span>'
                . '</a>'
                . '</div>';
        }
        echo $ret;
    }

    /**
     * This implies the skill gap analysis :| well, a first implementation will be done based on
     * required over acquired skill and proposing courses that will give, the required competences.
     * If this implementation will require too much time i will wait for more information and pospone the implementation.
     */
    public function suggested()
    {
        $competence_needed = \Tangerine365\lib\Tangerine365User::getCurrentUser()->requiredCompetences();

        $model = new ElearningLms();
        $courselist = $model->findAll([
            'cu.iduser = :id_user',
            'comp.id_competence IN (:competence_list)',
        ], [
            ':id_user' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId(),
            ':competence_list' => $competence_needed,
        ], ['LEFT JOIN %lms_competence AS comp ON ( .... ) ']);

        $this->render('courselist', [
            'path_course' => $this->path_course,
            'courselist' => $courselist,
        ]);
    }

    /**
     * The action of self-unsubscription from a course (if enabled for the course),
     * available in the course box of the courses list.
     */
    public function self_unsubscribe()
    {
        $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(); //Tangerine365\lib\Get::req('id_user', DOTY_INT, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
        $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);
        $id_date = Tangerine365\lib\Get::req('id_date', DOTY_INT, 0);

        $cmodel = new CourseAlms();
        $cinfo = $cmodel->getCourseModDetails($id_course);

        //index.php?r=elearning/show
        $back = Tangerine365\lib\Get::req('back', DOTY_STRING, '');
        if ($back !== '') {
            $parts = explode('/', $back);
            $length = count($parts);
            if ($length > 0) {
                $parts[$length - 1] = 'show';
                $back = implode('/', $parts);
            }
        }
        $jump_url = 'index.php?r=' . ($back ? $back : 'lms/elearning/show');

        if ($cinfo['auto_unsubscribe'] == 0) {
            //no self unsubscribe possible for this course
            Util::jump_to($jump_url . '&res=err_unsub');
        }

        $date_ok = true;
        if ($cinfo['unsubscribe_date_limit'] !== '' && $cinfo['unsubscribe_date_limit'] && $cinfo['unsubscribe_date_limit'] !== null) {
            if ($cinfo['unsubscribe_date_limit'] < date('Y-m-d H:i:s')) {
                //self unsubscribing is no more allowed, go back to courselist page
                Util::jump_to($jump_url . '&res=err_unsub');
            }
        }

        $smodel = new SubscriptionAlms();
        $param = '';

        if ($cinfo['auto_unsubscribe'] == 1) {
            //moderated self unsubscribe
            $res = $smodel->setUnsubscribeRequest($id_user, $id_course, $id_edition, $id_date);
            $param .= $res ? '&res=ok_unsub' : '&res=err_unsub';
        }

        if ($cinfo['auto_unsubscribe'] == 2) {
            //directly unsubscribe user
            $res = $smodel->unsubscribeUser($id_user, $id_course, $id_edition, $id_date);
            $param .= $res ? '&res=ok_unsub' : '&res=err_unsub';
        }

        if ((int) $cinfo['auto_unsubscribe'] === 1 || (int) $cinfo['auto_unsubscribe'] === 2) {
            $auditDirect = (int) $cinfo['auto_unsubscribe'] === 2;
            \Tangerine365\lib\Audit\AuditLog::record($auditDirect ? 'Unsubscribe User from a course' : 'Unsubscribe Request', [
                'summary' => $auditDirect
                    ? ($res ? 'User unenrolled themselves from course' : 'User could not unenrol themselves from course')
                    : ($res ? 'User requested to be unenrolled from course' : 'User unenrolment request could not be submitted'),
                'event_type' => $auditDirect ? 'enrollment.deleted' : 'enrollment.unsubscribe_requested',
                'category' => 'enrollment',
                'result' => $res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, ['name' => $cinfo['name'] ?? null, 'code' => $cinfo['code'] ?? null]),
                'related' => [\Tangerine365\lib\Audit\AuditLog::user($id_user)],
                'related_label' => 'User',
                'context' => array_filter(['Self unsubscription' => 'Yes', 'Edition ID' => $id_edition, 'Classroom Date ID' => $id_date]),
            ]);
        }

        Util::jump_to($jump_url);
    }

    public function getRecentlyViewedCourses($userId = null){
        $model = new ElearningLms();
        $courselimit = 4;
        $conditions = [
            'cu.iduser = :id_user',
            'cu.waiting = 0',
            'cu.status <> 4',
        ];

        $params = [
            ':id_user' => $userId ?? (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId(),
        ];

        $conditions[] = '(c.status <> 3 ) AND c.idCourse NOT IN (
            SELECT id_course FROM learning_course_date AS dt
            INNER JOIN learning_course_date_user du ON dt.id_date = du.id_date
            WHERE dt.id_course = c.idCourse AND status IN (1,2) AND du.id_user = ' . $params[':id_user'] . '
        ) ';
        $conditions[] = ' (cu.status <> 2) AND (cu.status = 1) ';// NO completed courses Only in-progress courses
        $orderBy = ' cu.date_first_access DESC, cu.date_inscr DESC ';
        $limit = sql_get_limit($courselimit);

        $courselist = $model->findAll($conditions, $params, $orderBy, $limit);
        foreach ($courselist as $k => $course_array) {
            $course = CourseLms::getCourseParsedData($course_array);
            $course['courseBoxEnabled'] = CourseLms::isBoxEnabledForElearningAndClassroomInElearning($course);
            $courseAlms = new CourseAlms();
            $courseStats = $courseAlms->getCourseCompletedPercentage($course['idCourse'], $params[':id_user']);
            $total = getNumCourseItems($course['idCourse'], false, $params[':id_user'], false);
            $tot_complete = getStatStatusCount($params[':id_user'], $course['idCourse'], ['completed', 'passed']);
            $tot_incomplete = $total - $tot_complete;
            $tot_failed = getStatStatusCount($params[':id_user'], $course['idCourse'], ['failed']);

            if ($course['show_progress'] == 1) {
                $show_progress = true;
                require_once _lms_ . '/lib/lib.stats.php';
                $tot_passed = getStatStatusCount($params[':id_user'], $course['idCourse'],['passed']);
            } else {
                $show_progress = false;
            }
            $course['show_progress'] = $show_progress;
            $course['stats'] = [
                'total' => $total,
                'total_complete' => $tot_complete,
                'total_failed' => $tot_failed,
                'perc_completed' => $courseStats['complete_percentage'],
                'perc_failed' => $courseStats['failed_percentage'],
            ];
            $last_access = !empty($course_array['date_first_access']) && $course_array['date_first_access'] !== '0000-00-00 00:00:00'
                ? $course_array['date_first_access']
                : (!empty($course_array['date_inscr']) && $course_array['date_inscr'] !== '0000-00-00 00:00:00' ? $course_array['date_inscr'] : null);
            if (!empty($last_access) && strtotime($last_access) > 0) {
                $course['last_viewed'] = Format::dateDistance($last_access, true);
            } else {
                $course['last_viewed'] = '';
            }
            $courselist[$k] = $course;
        }

        return $courselist;
    }

    public function getRecommendedCourses($basedOn = 'enrollment') {
        $model = new ElearningLms();
        $courselimit = 4;
        $conditions = [];

        $sessionKey = 'course_based_on_' . $basedOn;
        $sessionData = [
            'selected_course_name' => '',
            'selected_course_id' => '',
            'recommended_course_ids' => []
        ];

        // Check if there are recommended courses in the session
        $recommended_course_ids = [];
        $selected_course_name = '';
        $selected_course_id = '';
        if ($this->session->has($sessionKey)) {
            $sessionData = $this->session->get($sessionKey);
            $recommended_course_ids = $sessionData['recommended_course_ids'];
            $selected_course_name = $sessionData['selected_course_name'];
            $selected_course_id = $sessionData['selected_course_id'];
        }

        //if it is based on completed course the exclude courses that are already recommended by enrollment
        if($basedOn == 'completed'){
            if ($this->session->has('course_based_on_enrollment')) {
                $sessionDatas = $this->session->get('course_based_on_enrollment');
                $enrolled_course_ids = $sessionDatas['recommended_course_ids'];
                if(!empty($enrolled_course_ids)){
                    $conditions[] = "idCourse NOT IN (" . implode(", ", $enrolled_course_ids) . ")";
                }
            }
        }

        //if it is based on total subscribed users then only courses based on the number of subscribed users
        if($basedOn == 'subscribed_users'){
            $courselimit = 8;
            $recommended_course_ids = $model->getMostSubscribedCourses($courselimit);
        }

        // If $recommended_course_ids is not empty then use it to fetch the recommendation
        $allcourselist = [];
        if (!empty($recommended_course_ids)) {
            $conditions[] = "idCourse IN (" . implode(", ", $recommended_course_ids) . ")";
            $allcourselist = $model->getCourseList($conditions, $courselimit);
        } else {
            //exclude courses that recommendation are disabled for elearning and classroom courses in elearning
            if(sql_column_exists('%lms_course','enable_recommendation')){
                $conditions[] = "enable_recommendation = 1";
            }

            // Select a random course from the last 5 enrolled or completed courses
            switch( $basedOn ) {
                case 'enrollment':
                    $user_courses = $model->getNewlyEnrolledCourses();
                    break;
                case 'completed':
                    $user_courses = $model->getCompletedCourses();
                    break;
                default:
                    $user_courses = [];
            }
            if (empty($user_courses)) {
                return [];
            }

            $selected_course = $user_courses[array_rand($user_courses)];
            $selected_course_name = $selected_course['name'];
            $selected_course_id = $selected_course['idCourse'];
            $selected_course_description = $selected_course['description'];
            $selected_course_category = $selected_course['idCategory'];
            $selected_course_type = $selected_course['course_type'];

            // Split the course name and description to use for recommendation
            $keywords = array_unique(array_merge(
                tokenizeWords($selected_course_name, 4),
                tokenizeWords($selected_course_description, 4)
            ));

            // Construct conditions for recommendations
            $keyword_patterns = array_map(fn($keyword) => "name LIKE '%".sanitizeData($keyword)."%'", $keywords);

            $conditions[] = "idCourse != $selected_course_id";

            $keyword_conditions = array_merge($conditions, ["(".implode(" OR ", $keyword_patterns).")"]);
            $category_condition = array_merge($conditions, ["idCategory='$selected_course_category'"]);
            $coursetype_condition = array_merge($conditions, ["course_type='$selected_course_type'"]);

            // Fetch recommendations based on keywords, category, and course type
            $allcourselist = array_merge(
                $model->getCourseList($keyword_conditions, $courselimit),
                $model->getCourseList($category_condition, $courselimit),
                $model->getCourseList($coursetype_condition, $courselimit)
            );
        }

        $courselist = [];
        $course_ids = [];
        if (!empty($allcourselist)) {
            foreach ($allcourselist as $k => $course_array) {
                if (!in_array($course_array['idCourse'], $course_ids)) {
                    $course = CourseLms::getCourseParsedData($course_array);
                    $course['courseBoxEnabled'] = CourseLms::isBoxEnabledForElearningAndClassroomInElearning($course);
                    $courselist[$k] = $course;
                    $course_ids[] = $course['idCourse'];
                }
            }
        }

        $courselist = array_slice($courselist, 0, $courselimit);
        if (!empty($courselist)) {
            $sessionData = [
                'selected_course_name' => $selected_course_name,
                'selected_course_id' => $selected_course_id,
                'recommended_course_ids' => $course_ids
            ];
            $this->session->set($sessionKey, $sessionData);
            $this->session->save();
        }

        return [
            'recommend_by_course_name' => $selected_course_name,
            'recommend_by_course_id' => $selected_course_id,
            'courselist'=> $courselist
        ];
    }

    /**
     * Courses matched to the user's profile: skills they want to develop, learning interests,
     * career goals, department and discipline. Each course carries a "recommend_reason".
     */
    public function getProfileRecommendedCourses($limit = 4)
    {
        // recommendations are a bonus: if anything fails (e.g. the CV tables are not migrated yet)
        // the home page must still load
        try {
            $rows = \Tangerine365\lib\CvImport\ProfileRecommender::recommend((int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), (int) $limit);
        } catch (\Throwable $e) {
            \Log::add('Profile recommendations failed: ' . $e->getMessage());

            return ['courselist' => []];
        }

        $courselist = [];
        foreach ($rows as $row) {
            $course = CourseLms::getCourseParsedData($row);
            $course['courseBoxEnabled'] = CourseLms::isBoxEnabledForElearningAndClassroomInElearning($course);
            $course['recommend_reason'] = $row['recommend_reason'];
            $courselist[] = $course;
        }

        return ['courselist' => $courselist];
    }

}
