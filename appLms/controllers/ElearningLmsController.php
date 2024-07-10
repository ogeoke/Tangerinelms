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

defined('IN_FORMA') or exit('Direct access is forbidden.');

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
        $this->path_course = $GLOBALS['where_files_relative'] . '/appLms/' . FormaLms\lib\Get::sett('pathcourse') . '/';

        $upd = new UpdatesLms();
        $this->info = $upd->courseUpdates();
    }

    public function fieldsTask()
    {
        $level = \FormaLms\lib\FormaUser::getCurrentUser()->getUserLevelId();
        if (FormaLms\lib\Get::sett('request_mandatory_fields_compilation', 'on') === 'on' && $level !== ADMIN_GROUP_GODADMIN) {
            require_once _adm_ . '/lib/lib.field.php';
            $fl = new FieldList();
            $idst_user = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
            $res = $fl->storeFieldsForUser($idst_user);
        }
        Util::jump_to('index.php?r=elearning/show');
    }

    public function showTask()
    {
        $model = new ElearningLms();

        // update behavior for on_usercourse_empty: applies only after login
        if (FormaLms\lib\Get::sett('on_usercourse_empty') === 'on' && !$this->session->get('logged_in')) {
            $conditions_t = [
                'cu.iduser = :id_user',
            ];

            $params_t = [
                ':id_user' => (int) \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
            ];

            $cp_courses = $model->getUserCoursePathCourses(\FormaLms\lib\FormaUser::getCurrentUser()->getIdst());
            if (!empty($cp_courses)) {
                $conditions_t[] = 'cu.idCourse NOT IN (' . implode(',', $cp_courses) . ')';
            }

            $courselist_t = $model->findAll($conditions_t, $params_t);

            if (empty($courselist_t)) {
                Util::jump_to('index.php?r=lms/catalog/show&op=unregistercourse');
            }
        }

        $block_list = [];
        $tb_label = (FormaLms\lib\Get::sett('use_course_label', false) == 'off' ? false : true);
        if (!$tb_label) {
            $this->session->set('id_common_label', 0);
            $this->session->save();
        } else {
            $id_common_label = FormaLms\lib\Get::req('id_common_label', DOTY_INT, -1);
            $this->session->set('id_common_label', $id_common_label);
            $block_list['labels'] = true;
        }


        $statusFilters = $model->getFilterStatusCourse(\FormaLms\lib\FormaUser::getCurrentUser()->getIdst());
        $_select_category = Form::getInputDropdown('', 'course_search_filter_cat', 'filter_cat', $model->getListCategory(\FormaLms\lib\FormaUser::getCurrentUser()->getIdst(), false), 0, 'title="'.Lang::t('_CATEGORY_SELECTED', 'course').'"');
        $_select_category = str_replace('class="form-control "', 'class="selectpicker"  data-selected-text-format="count > 1" data-width="" multiple data-actions-box="true"', $_select_category);

        $_select_course_type = Form::getInputDropdown('', 'course_search_filter_type', 'filter_type', $model->getFilterCourseType(), 'all', 'title="'.Lang::t('_COURSE_TYPE_SELECTION', 'course').'"');
        $_select_course_type = str_replace('class="form-control "', 'class="selectpicker"  data-selected-text-format="count > 1" data-width="" data-actions-box="true"', $_select_course_type);

        $_select_year = Form::getInputDropdown('', 'course_search_filter_year', 'filter_year', $model->getFilterYears(\FormaLms\lib\FormaUser::getCurrentUser()->getIdst()), 0, 'title="'.Lang::t('_YEAR_SELECTION', 'simplesel').'"');
        $_select_year = str_replace('class="form-control "', 'class="selectpicker"  data-selected-text-format="count > 1" data-width=""  data-actions-box="true"', $_select_year);


        if ($tb_label) {
            require_once _lms_ . '/admin/models/LabelAlms.php';
            $label_model = new LabelAlms();
            $user_label = $label_model->getLabelForUser(\FormaLms\lib\FormaUser::getCurrentUser()->getId());
            $this->render('_tabs_block', ['block_list' => $block_list, 'use_label' => $tb_label, 'label' => $user_label, 'current_label' => $id_common_label]);
        } else {
            $this->render('_tabs_block', ['block_list' => $block_list, 'use_label' => $tb_label, 'statusFilters' => $statusFilters,
                                                    '_select_category' => $_select_category, '_select_course_type' => $_select_course_type, '_select_year' => $_select_year]);
        }

        // add feedback:
        // - feedback_type: [err|inf] display error feedback or info feedback
        // - feedback_code: translation code of message
        // - feedback_extra: extrainfo concat at end message
        $feedback_code = FormaLms\lib\Get::req('feedback_code', DOTY_STRING, '');
        $feedback_type = FormaLms\lib\Get::req('feedback_type', DOTY_STRING, '');
        $feedback_extra = FormaLms\lib\Get::req('feedback_extra', DOTY_STRING, '');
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

        $filter_text = FormaLms\lib\Get::req('filter_text', DOTY_STRING, '');
        $filter_type = '' . FormaLms\lib\Get::req('filter_type', DOTY_STRING, '');
        $filter_cat = FormaLms\lib\Get::req('filter_cat', DOTY_STRING, '');
        $filter_year = FormaLms\lib\Get::req('filter_year', DOTY_STRING, 0);
        $filter_status = FormaLms\lib\Get::req('filter_status', DOTY_STRING, '');

        $conditions = [
            'cu.iduser = :id_user',
        ];

        $params = [
            ':id_user' => (int) \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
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

    public function allLabelTask()
    {
        require_once _lms_ . '/admin/models/LabelAlms.php';
        $label_model = new LabelAlms();
        $user_label = $label_model->getLabelForUser(\FormaLms\lib\FormaUser::getCurrentUser()->getId());
        $ret = '';
        foreach ($user_label as $id_common_label => $label_info) {
            $url = 'index.php?r=elearning/show&amp;id_common_label=' . $id_common_label;
            $ret .= '<div class="label_container">'
                . '<a class="no_decoration" href="' . $url . '">'
                . '<span class="label_image_cont">'
                . '<img class="label_image" src="' . ($label_info['image'] !== '' ? $GLOBALS['where_files_relative'] . '/appLms/label/' . $label_info['image'] : FormaLms\lib\Get::tmpl_path('base') . 'images/course/label_image.png') . '" />'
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
        $competence_needed = \FormaLms\lib\FormaUser::getCurrentUser()->requiredCompetences();

        $model = new ElearningLms();
        $courselist = $model->findAll([
            'cu.iduser = :id_user',
            'comp.id_competence IN (:competence_list)',
        ], [
            ':id_user' => \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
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
        $id_user = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt(); //FormaLms\lib\Get::req('id_user', DOTY_INT, \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt());
        $id_course = FormaLms\lib\Get::req('id_course', DOTY_INT, 0);
        $id_edition = FormaLms\lib\Get::req('id_edition', DOTY_INT, 0);
        $id_date = FormaLms\lib\Get::req('id_date', DOTY_INT, 0);

        $cmodel = new CourseAlms();
        $cinfo = $cmodel->getCourseModDetails($id_course);

        //index.php?r=elearning/show
        $back = FormaLms\lib\Get::req('back', DOTY_STRING, '');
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

        Util::jump_to($jump_url);
    }

    public function getRecentlyViewedCourses(){
        $model = new ElearningLms();
        $conditions = [
            'cu.iduser = :id_user',
        ];

        $params = [
            ':id_user' => (int) \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
        ];

        $conditions[] = '(c.status <> 3 ) AND c.idCourse NOT IN (
            SELECT id_course FROM learning_course_date AS dt
            INNER JOIN learning_course_date_user du ON dt.id_date = du.id_date
            WHERE dt.id_course = c.idCourse AND status IN (1,2) AND du.id_user = ' . $params[':id_user'] . '
        ) ';
        $conditions[] = ' (cu.status <> 2) AND (cu.status = 1) ';// NO completed courses Only in-progress courses
        $orderBy = ' cu.date_first_access DESC, cu.date_inscr DESC ';
        $limit = ' TOP 3 ';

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
            $courselist[$k] = $course;
        }

        return $courselist;
    }

    public function getRecommendedCourses($basedOn = 'enrollment') {
        $model = new ElearningLms();
        $base_conditions = [
            'cu.iduser != :id_user',
        ];

        $params = [
            ':id_user' => (int) \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
        ];

        $final_conditions[] = '(c.status <> 3 ) AND c.idCourse NOT IN (
            SELECT id_course FROM learning_course_date AS dt
            INNER JOIN learning_course_date_user du ON dt.id_date = du.id_date
            WHERE dt.id_course = c.idCourse AND status IN (0,1,2) AND du.id_user = ' . $params[':id_user'] . '
        ) ';
        $orderBy = ' cu.date_inscr DESC ';
        $limit = ' TOP 5 ';

        $sessionKey = 'course_based_on_' . $basedOn;
        $sessionData = [
            'selected_course_name' => '',
            'selected_course_id' => '',
            'recommended_course_ids' => []
        ];

        //if it is based on completed course the exclude courses that are already recommended by enrollment
        if($basedOn == 'completed'){
            if ($this->session->has('course_based_on_enrollment')) {
                $sessionDatas = $this->session->get('course_based_on_enrollment');
                $enrolled_course_ids = $sessionDatas['recommended_course_ids'];
                if(!empty($enrolled_course_ids)){
                    $base_conditions[] = "c.idCourse NOT IN (" . implode(", ", $enrolled_course_ids) . ")";
                }
            }
        }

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

        // If $recommended_course_ids is not empty then use it to fetch the recommendation
        $allcourselist = [];
        if (!empty($recommended_course_ids)) {
            $cond = "c.idCourse IN (" . implode(", ", $recommended_course_ids) . ")";
            $recommended_conditions = array_merge($base_conditions, [$cond], $final_conditions);
            $allcourselist = $model->findAll($recommended_conditions, $params, $orderBy, $limit);
        } else {
            // Select a random course from the last 5 enrolled or completed courses
            $user_courses = $basedOn === 'enrollment' ? $this->getNewlyEnrolledCourses() : $this->getCompletedCourses();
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
            $keyword_patterns = array_map(fn($keyword) => "c.[name] LIKE '%$keyword%'", $keywords);

            $base_conditions[] = "c.idCourse != $selected_course_id";

            $keyword_conditions = array_merge($base_conditions, [implode(" OR ", $keyword_patterns)], $final_conditions);
            $category_condition = array_merge($base_conditions, ["c.idCategory='$selected_course_category'"], $final_conditions);
            $coursetype_condition = array_merge($base_conditions, ["c.course_type='$selected_course_type'"], $final_conditions);

            // Fetch recommendations based on keywords, category, and course type
            $allcourselist = array_merge(
                $model->findAll($keyword_conditions, $params, $orderBy, $limit),
                $model->findAll($category_condition, $params, $orderBy, $limit),
                $model->findAll($coursetype_condition, $params, $orderBy, $limit)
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

        $courselist = array_slice($courselist, 0, 4);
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
    public function getNewlyEnrolledCourses()
    {
        $model = new ElearningLms();
        $courselist = [];
        $conditions = [
            'cu.iduser = :id_user',
            'cu.status IN (0,1)',
        ];

        $params = [
            ':id_user' => (int) \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
        ];

        $orderBy = ' cu.date_inscr DESC ';
        $limit = ' TOP 5 ';

        $courselist = $model->findAll($conditions, $params, $orderBy, $limit);

        return $courselist;
    }

    public function getCompletedCourses()
    {
        $model = new ElearningLms();
        $courselist = [];
        $conditions = [
            'cu.iduser = :id_user',
            'cu.status = 2',
        ];

        $params = [
            ':id_user' => (int) \FormaLms\lib\FormaUser::getCurrentUser()->getId(),
        ];

        $orderBy = ' cu.date_inscr DESC ';
        $limit = ' TOP 5 ';

        $courselist = $model->findAll($conditions, $params, $orderBy, $limit);

        return $courselist;
    }

}
