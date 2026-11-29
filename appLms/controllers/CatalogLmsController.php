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

class CatalogLmsController extends LmsController
{
    public $name = 'catalog';

    private $path_course = '';

    protected $_default_action = 'show';

    protected $showAllCategory = false;

    /** Courses per catalogue page on 1Gov (four rows of four on wide screens). */
    private const ONEGOV_PAGE_SIZE = 16;

    /** @var CatalogLms */
    public $model;
    public $json;
    /** @var Tangerine365ACLManager */
    public $acl_man;

    public function __construct($mvc_name = '')
    {
        $this->_mvc_name = 'catalog';
        parent::__construct($this->_mvc_name);
        $this->showAllCategory = Tangerine365\lib\Get::sett('hide_empty_category') === 'off';
    }

    public function isTabActive($tab_name)
    {
        return true;
    }

    public function init()
    {
        YuiLib::load('base,tabview');
        Lang::init('course');
        $this->path_course = $GLOBALS['where_files_relative'] . '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . '/';
        $this->model = new CatalogLms();

        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->_mvc_name = 'catalog';
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    }

    protected function getBaseData()
    {
        return [
            'catalogueType' => 'catalog',
            'endpoint' => 'lms/catalog',
            'logged_in' => $this->session->get('logged_in'),
            'showAllCategory' => $this->showAllCategory,
        ];
    }

    // displays header and catalogue tree
    public function show()
    {
        $id_catalogue = Tangerine365\lib\Get::req('id_catalogue', DOTY_INT, 0);
        $user_catalogue = $this->model->getUserCatalogue(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $onCatalogueEmptySetting = Tangerine365\lib\Get::sett('on_catalogue_empty') == 'on';

        $show_general_catalogue_tab = ($onCatalogueEmptySetting && count($user_catalogue) === 0);
        $show_empty_catalogue_tab = (!$onCatalogueEmptySetting && count($user_catalogue) === 0);
        $show_user_catalogue_tab = count($user_catalogue) > 0;

        $catalogue = '';
        $total_category = 0;
        $starting_catalogue = 0;

        if (!$show_empty_catalogue_tab) {
            if ($show_general_catalogue_tab) {
                $starting_catalogue = 0;
            }

            if (count($user_catalogue) > 0) {
                if ($id_catalogue === 0) {
                    reset($user_catalogue);
                    $key = key($user_catalogue);
                    $starting_catalogue = $user_catalogue[$key]['idCatalogue'];
                } else {
                    $starting_catalogue = $id_catalogue;
                }
            }
            $catalogue = $this->model->GetGlobalJsonTree($starting_catalogue);
            $total_category = count($catalogue);
        }

        $data = $this->getBaseData();

        $data = array_merge($data, [
            'id_catalogue' => $id_catalogue,
            'user_catalogue' => $user_catalogue,
            'show_general_catalogue_tab' => $show_general_catalogue_tab,
            'show_empty_catalogue_tab' => $show_empty_catalogue_tab,
            'show_user_catalogue_tab' => $show_user_catalogue_tab,
            'tab_actived' => false,
            'total_category' => $total_category,
            'starting_catalogue' => $starting_catalogue,
            'catalogue' => $catalogue,
        ]);

        // 1Gov catalogue tabs: course count on the active tab (same query as the paged list, unfiltered)
        if (count($user_catalogue) > 1 && useNewUi()) {
            $data['og_catalogue_total'] = $this->model->getCatalogCoursePage('', $starting_catalogue, 0, '', 1, 1)['total'];
        }

        $this->render('catalog', [
            'data' => $data,
        ]);
    }

    // AJAX: display courses from selected catalogue, category, courses
    public function allCourseForma()
    {
        $id_category = Tangerine365\lib\Get::req('id_category', DOTY_INT, 0);
        $typeCourse = Tangerine365\lib\Get::req('type_course', DOTY_STRING, '');
        $id_catalogue = Tangerine365\lib\Get::req('id_catalogue', DOTY_INT, 0);
        $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');

        // 1Gov: the catalogue asks for one page at a time (custom/1gov/js/1gov-catalog.js
        // sends `page`); everyone else, and any request without `page`, keeps the full list.
        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 0);
        if ($page > 0 && useNewUi()) {
            $result = $this->model->getCatalogCoursePage($typeCourse, $id_catalogue, $id_category, $filter_text, $page, self::ONEGOV_PAGE_SIZE);

            $data = array_merge($this->getBaseData(), [
                'courses' => $result['courses'],
                'id_catalogue' => $id_catalogue,
                'pagination' => $this->buildPagination($result),
                // an empty result with no filter means the catalogue itself is empty
                'filtered' => trim($filter_text) !== '' || $typeCourse !== '' || $id_category > 0,
            ]);

            $this->render('courselist', ['data' => $data]);

            return;
        }

        $courses = $this->model->getCatalogCourseList($typeCourse, 1, $id_catalogue, $id_category,$filter_text);

        if(!empty($courses)){
            foreach ($courses as $index => $course) {
                if ((int) $course['show_rules'] === 3) {
                    unset($courses[$index]);
                }
            }
        }

        $data = $this->getBaseData();

        $data = array_merge($data, compact('courses', 'id_catalogue'), [
            // an empty result with no filter means the catalogue itself is empty
            'filtered' => trim($filter_text) !== '' || $typeCourse !== '' || $id_category > 0,
        ]);

        $this->render('courselist', ['data' => $data]);
    }

    /**
     * Pager data for the 1Gov catalogue: counts for the result summary and the
     * page numbers to show, with null standing for an ellipsis
     * (1 … 4 5 6 … 12).
     */
    private function buildPagination(array $result)
    {
        $page = $result['page'];
        $pages = $result['pages'];
        $total = $result['total'];
        $size = $result['page_size'];

        $numbers = [];
        foreach (range(1, $pages) as $n) {
            if ($n === 1 || $n === $pages || abs($n - $page) <= 1) {
                $numbers[] = $n;
            } elseif (end($numbers) !== null) {
                $numbers[] = null;
            }
        }

        return [
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'from' => $total === 0 ? 0 : ($page - 1) * $size + 1,
            'to' => min($page * $size, $total),
            'numbers' => $numbers,
        ];
    }

    public function newCourse()
    {
        require_once _base_ . '/lib/lib.navbar.php';
        $active_tab = 'new';

        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);
        $id_cat = Tangerine365\lib\Get::req('id_cat', DOTY_INT, 0);

        $nav_bar = new NavBar('page', Tangerine365\lib\Get::sett('visuItem'), $this->model->getTotalCourseNumber($active_tab), 'link');

        $nav_bar->setLink('index.php?r=catalog/newCourse' . ($id_cat > 1 ? '&amp;id_cat=' . $id_cat : ''));

        $html = $this->model->getCourseList($active_tab, $page);
        $user_catalogue = $this->model->getUserCatalogue(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $user_coursepath = $this->model->getUserCoursepath(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        echo '<div class="middlearea_container">';

        $lmstab = $this->widget('lms_tab', [
            'active' => 'catalog',
            'close' => false,
        ]);

        $this->render('tab_start', [
            'user_catalogue' => $user_catalogue,
            'active_tab' => $active_tab,
            'user_coursepath' => $user_coursepath,
            'std_link' => 'index.php?r=catalog/newCourse' . ($page > 1 ? '&amp;page=' . $page : ''),
            'model' => $this->model,
        ]);
        $this->render('courselist', [
            'html' => $html,
            'nav_bar' => $nav_bar,
        ]);
        $this->render('tab_end', [
            'std_link' => 'index.php?r=catalog/newCourse' . ($page > 1 ? '&amp;page=' . $page : ''),
            'model' => $this->model,
        ]);
        $lmstab->endWidget();

        echo '</div>';
    }

    public function elearningCourse()
    {
        require_once _base_ . '/lib/lib.navbar.php';
        $active_tab = 'elearning';

        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);
        $id_cat = Tangerine365\lib\Get::req('id_cat', DOTY_INT, 0);

        $nav_bar = new NavBar('page', Tangerine365\lib\Get::sett('visuItem'), $this->model->getTotalCourseNumber($active_tab), 'link');

        $nav_bar->setLink('index.php?r=catalog/elearningCourse' . ($id_cat > 1 ? '&amp;id_cat=' . $id_cat : ''));

        $html = $this->model->getCourseList($active_tab, $page);
        $user_catalogue = $this->model->getUserCatalogue(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $user_coursepath = $this->model->getUserCoursepath(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        echo '<div class="middlearea_container">';

        $lmstab = $this->widget('lms_tab', [
            'active' => 'catalog',
            'close' => false,
        ]);

        $this->render('tab_start', [
            'user_catalogue' => $user_catalogue,
            'active_tab' => $active_tab,
            'user_coursepath' => $user_coursepath,
            'std_link' => 'index.php?r=catalog/elearningCourse' . ($page > 1 ? '&amp;page=' . $page : ''),
            'model' => $this->model,
        ]);
        $this->render('courselist', [
            'html' => $html,
            'nav_bar' => $nav_bar,
        ]);
        $this->render('tab_end', [
            'std_link' => 'index.php?r=catalog/elearningCourse' . ($page > 1 ? '&amp;page=' . $page : ''),
            'model' => $this->model,
        ]);
        $lmstab->endWidget();

        echo '</div>';
    }

    public function classroomCourse()
    {
        require_once _base_ . '/lib/lib.navbar.php';
        $active_tab = 'classroom';

        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);
        $id_cat = Tangerine365\lib\Get::req('id_cat', DOTY_INT, 0);

        $nav_bar = new NavBar('page', Tangerine365\lib\Get::sett('visuItem'), $this->model->getTotalCourseNumber($active_tab), 'link');

        $nav_bar->setLink('index.php?r=catalog/classroomCourse' . ($id_cat > 1 ? '&amp;id_cat=' . $id_cat : ''));

        $html = $this->model->getCourseList($active_tab, $page);
        $user_catalogue = $this->model->getUserCatalogue(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $user_coursepath = $this->model->getUserCoursepath(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        echo '<div class="middlearea_container">';

        $lmstab = $this->widget('lms_tab', [
            'active' => 'catalog',
            'close' => false,
        ]);

        $this->render('tab_start', [
            'user_catalogue' => $user_catalogue,
            'active_tab' => $active_tab,
            'user_coursepath' => $user_coursepath,
            'std_link' => 'index.php?r=catalog/classroomCourse' . ($page > 1 ? '&amp;page=' . $page : ''),
            'model' => $this->model,
        ]);
        $this->render('courselist', [
            'html' => $html,
            'nav_bar' => $nav_bar,
        ]);
        $this->render('tab_end', [
            'std_link' => 'index.php?r=catalog/classroomCourse' . ($page > 1 ? '&amp;page=' . $page : ''),
            'model' => $this->model,
        ]);
        $lmstab->endWidget();

        echo '</div>';
    }

    public function catalogueCourse()
    {
        require_once _base_ . '/lib/lib.navbar.php';
        $id_catalogue = Tangerine365\lib\Get::req('id_catalogue', DOTY_INT, 0);
        $active_tab = 'catalogue';

        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);
        $id_cat = Tangerine365\lib\Get::req('id_cat', DOTY_INT, 0);

        $nav_bar = new NavBar('page', Tangerine365\lib\Get::sett('visuItem'), $this->model->getTotalCourseNumber($active_tab), 'link');

        $nav_bar->setLink('index.php?r=catalog/catalogueCourse&amp;id_catalogue=' . $id_catalogue . ($id_cat > 1 ? '&amp;id_cat=' . $id_cat : ''));

        $html = $this->model->getCourseList($active_tab, $page);
        $user_catalogue = $this->model->getUserCatalogue(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $user_coursepath = $this->model->getUserCoursepath(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        echo '<div class="middlearea_container">';

        $lmstab = $this->widget('lms_tab', [
            'active' => 'catalog',
            'close' => false,
        ]);

        $this->render('tab_start', [
            'user_catalogue' => $user_catalogue,
            'active_tab' => $active_tab . '_' . $id_cat,
            'user_coursepath' => $user_coursepath,
            'std_link' => 'index.php?r=catalog/catalogueCourse&amp;id_catalogue=' . $id_catalogue . ($page > 1 ? '&amp;page=' . $page : ''),
            'model' => $this->model,
        ]);
        $this->render('courselist', [
            'html' => $html,
            'nav_bar' => $nav_bar,
        ]);
        $this->render('tab_end', [
            'std_link' => 'index.php?r=catalog/catalogueCourse&amp;id_catalogue=' . $id_catalogue . ($page > 1 ? '&amp;page=' . $page : ''),
            'model' => $this->model,
        ]);
        $lmstab->endWidget();

        echo '</div>';
    }

    public function coursepathCourse()
    {
        require_once _base_ . '/lib/lib.navbar.php';
        $active_tab = 'coursepath';

        $nav_bar = new NavBar('page', Tangerine365\lib\Get::sett('visuItem'), count($this->model->getUserCoursepath(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())), 'link');

        $nav_bar->setLink('index.php?r=catalog/coursepathCourse');

        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);

        $html = $this->model->getCoursepathList(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $page);
        $user_catalogue = $this->model->getUserCatalogue(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $user_coursepath = $this->model->getUserCoursepath(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        echo '<div class="layout_colum_container">';

        $lmstab = $this->widget('lms_tab', [
            'active' => 'catalog',
            'close' => false,
        ]);

        $this->render('tab_start', [
            'user_catalogue' => $user_catalogue,
            'active_tab' => $active_tab,
            'user_coursepath' => $user_coursepath,
        ]);
        $this->render('courselist', [
            'html' => $html,
            'nav_bar' => $nav_bar,
        ]);
        $this->render('tab_end', []);
        $lmstab->endWidget();

        echo '</div>';
    }

    public function calendarCourse()
    {
        $active_tab = 'calendar';
        $user_catalogue = $this->model->getUserCatalogue(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $user_coursepath = $this->model->getUserCoursepath(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        echo '<div class="layout_colum_container">';

        $lmstab = $this->widget('lms_tab', [
            'active' => 'catalog',
            'close' => false,
        ]);

        $this->render('tab_start', [
            'user_catalogue' => $user_catalogue,
            'active_tab' => $active_tab,
            'user_coursepath' => $user_coursepath,
        ]);
        $this->render('calendar', []);
        $this->render('tab_end', []);
        $lmstab->endWidget();

        echo '</div>';
    }

    public function subscribeCoursePathInfo()
    {
        $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);

        $res = $this->model->subscribeCoursePathInfo($id_path);

        echo $this->json->encode($res);
    }

    public function chooseEdition()
    {
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
        $type_course = Tangerine365\lib\Get::req('type_course', DOTY_STRING, 'elearning');
        $id_catalogue = Tangerine365\lib\Get::req('id_catalogue', DOTY_INT, 0);
        $id_category = Tangerine365\lib\Get::req('id_category', DOTY_INT, 0);
        $res = $this->model->courseSelectionInfo($id_course);
        $this->render('edition-modal', ['id_course' => $id_course, 'available_classrooms' => $res['available_classrooms'], 'teachers' => $res['teachers'],
            'course_name' => $res['course_name'], 'type_course' => $type_course, 'id_catalogue' => $id_catalogue, 'id_category' => $id_category, ]);
    }

    //UG  select a user subscription level
    public function get_userlevel_subscription($idu)
    {
        $level = 3;        // default subscription level = Student
        $reg_code = '';
        $reg_code = Tangerine365\lib\Get::cfg('registration_code_gu', '');
        if (Tangerine365\lib\Get::cfg('register_type_guestuser') && $reg_code != '') {
            $uma = new UsermanagementAdm();
            $array_folder = $uma->getFoldersFromCode($reg_code);
            $userfolders = $uma->getUserFoldersCode($idu);
            if (in_array($reg_code, $userfolders)) {
                // it's a guest user , register to guest level
                $level = 1;            // Guest user level subscription = Guest
            }
        }

        return $level;
    }

    /**
     * Whether a learner may enrol themselves in this course: it belongs to their tenant (or the main site) and the
     * catalogue offers it for self-enrolment, the same rules the catalogue list and its buttons use. Courses for sale
     * go through the cart, and courses only an admin can subscribe to are refused.
     */
    private function canSelfSubscribeToCourse(int $id_course): bool
    {
        if ($id_course <= 0 || !isTenantAccessible('%lms_course', 'idCourse', $id_course)) {
            return false;
        }

        require_once _lms_ . '/lib/lib.course.php';
        $today = date('Y-m-d');
        $res = sql_query('SELECT 1 FROM %lms_course WHERE idCourse = ' . $id_course
            . ' AND status NOT IN (' . CST_PREPARATION . ', ' . CST_CONCLUDED . ', ' . CST_CANCELLED . ')'
            . ' AND selling = 0 AND subscribe_method IN (1, 2)'
            . " AND (can_subscribe = 1 OR (can_subscribe = 2 AND (sub_end_date IS NULL OR sub_end_date >= '$today')"
            . " AND (sub_start_date IS NULL OR sub_start_date <= '$today')))");

        return $res && sql_num_rows($res) > 0;
    }

    private function refuseSubscription(): void
    {
        // plain text: UIFeedback::error() only queues a notification and returns '', and the catalogue shows this message
        echo $this->json->encode([
            'success' => false,
            'message' => 'You cannot enrol yourself in this course. Enrolment may be closed, or only an administrator can enrol you.',
        ]);
        exit;
    }

    public function subscribeToCourse()
    {
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
        $id_date = Tangerine365\lib\Get::req('id_date', DOTY_INT, 0);
        $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);
        $overbooking = (Tangerine365\lib\Get::req('overbooking', DOTY_INT, 0) == 1);

        if (!$this->canSelfSubscribeToCourse((int) $id_course)) {
            $this->refuseSubscription();
        }

        $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $formaCourse = new Tangerine365Course($id_course);

        require_once _lms_ . '/admin/models/SubscriptionAlms.php';
        $model = new SubscriptionAlms($id_course, $id_edition, $id_date);

        $course_info = $model->getCourseInfoForSubscription();
        $userinfo = $this->acl_man->getUser($id_user, false);

        $level_idst = $formaCourse->getCourseLevel($id_course);

        if (count($level_idst) == 0 || $level_idst[1] == '') {
            $level_idst = Tangerine365Course::createCourseLevel($id_course);
        }

        $waiting = $course_info['subscribe_method'] == 1; // need approval

        $userlevel_subscrip = $this->get_userlevel_subscription($id_user);    //UG

        $this->acl_man->addToGroup($level_idst[$userlevel_subscrip], $id_user);    //UG

        $auditContext = array_filter(['Self enrolment' => 'Yes', 'Edition ID' => $id_edition, 'Classroom Date ID' => $id_date, 'Waiting approval' => $waiting ? 'Yes' : 'No', 'Overbooking' => $overbooking ? 'Yes' : 'No']);
        if ($model->subscribeUser($id_user, $userlevel_subscrip, $waiting, false, false, $overbooking)) {        //UG
            \Tangerine365\lib\Audit\AuditLog::record('Subscribe User to a course', [
                'summary' => $waiting ? 'User requested enrollment in course (waiting approval)' : 'User enrolled themselves in course',
                'event_type' => 'enrollment.created',
                'category' => 'enrollment',
                'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, is_array($course_info) ? $course_info : []),
                'related' => [\Tangerine365\lib\Audit\AuditLog::user(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())],
                'related_label' => 'User',
                'context' => $auditContext,
            ]);
            $res['success'] = true;
            $res['new_status_code'] = '';

            if ($id_edition != 0 || $id_date != 0) {
                $must_change_status = $this->model->controlSubscriptionRemaining($id_course);
                $res['new_status'] = '';

                if (!$must_change_status) {
                    $res['new_status'] = '<p class="cannot_subscribe">' . Lang::t('_NO_EDITIONS', 'catalogue') . '</p>';
                }
            } else {
                if ($waiting == 1) {
                    $res['new_status'] = '<p class="cannot_subscribe">' . Lang::t('_WAITING', 'catalogue') . '</p>';
                    $res['new_status_code'] = 'waiting';
                } else {
                    $res['new_status'] = '<p class="subscribed"><i data-lucide="arrow-right"></i>' . Lang::t('_USER_STATUS_ENTER', 'catalogue') . '</p>';
                    $res['new_status_code'] = 'subscribed';
                }
            }

            // message to user that is waiting
            require_once _base_ . '/lib/lib.eventmanager.php';

            $acl = \Tangerine365\lib\Tangerine365::getAcl();
            $acl_man = &$this->acl_man;

            $recipients = [];

            // get all superadmins
            // no mail to superadmin
            /*
                $idst_group_god_admin = $acl->getGroupST(ADMIN_GROUP_GODADMIN);
               $recipients = $acl_man->getGroupMembers($idst_group_god_admin);
            */

            // get all admins
            $idst_group_admin = $acl->getGroupST(ADMIN_GROUP_ADMIN);
            $idst_admin = $acl_man->getGroupMembers($idst_group_admin);

            require_once _adm_ . '/lib/lib.adminmanager.php';

            foreach ($idst_admin as $id_admin) {
                $adminManager = new AdminManager();
                $acl_manager = &$acl_man;

                // st = organization, get all orgs related to the user
                $idst_associated = $adminManager->getAdminTree($id_admin);

                $array_user = $acl_manager->getAllUsersFromIdst($idst_associated);

                $array_user = array_unique($array_user);

                $control_user = array_search(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $array_user);
                if ($control_user === 0) {
                    $control_user = true;
                }

                $query = 'SELECT COUNT(*)'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_fw') . '_admin_course'
                    . " WHERE idst_user = '" . $id_admin . "'"
                    . " AND type_of_entry = 'course'"
                    . ' AND id_entry in (-1,0,' . $id_course . ')';


                list($control_course) = sql_fetch_row(sql_query($query));

                $query = 'SELECT COUNT(*)'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_fw') . '_admin_course'
                    . " WHERE idst_user = '" . $id_admin . "'"
                    . " AND type_of_entry = 'coursepath'"
                    . ' AND id_entry IN'
                    . ' ('
                    . ' SELECT id_path'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_lms') . '_coursepath_courses'
                    . " WHERE id_item = '" . $id_course . "'"
                    . ' )';

                list($control_coursepath) = sql_fetch_row(sql_query($query));

                $query = 'SELECT COUNT(*)'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_fw') . '_admin_course'
                    . " WHERE idst_user = '" . $id_admin . "'"
                    . " AND type_of_entry = 'catalogue'"
                    . ' AND id_entry IN'
                    . ' ('
                    . ' SELECT idCatalogue'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_lms') . '_catalogue_entry'
                    . " WHERE idEntry = '" . $id_course . "'"
                    . ' )';

                list($control_catalogue) = sql_fetch_row(sql_query($query));

                if ($control_user && ($control_course || $control_coursepath || $control_catalogue)) {
                    $recipients[] = $id_admin;
                }
            }

            //also include course admins, teachers and moderators
            $sql = "SELECT idUser FROM learning_courseuser WHERE idCourse = $id_course AND (level = 6 OR level = 7)";
            $query = sql_query($sql);
            while ($row = sql_fetch_object($query)) {
                $recipients[] = $row->idUser;
            }

            //filter duplicate addresses
            $recipients = array_unique($recipients);

            $array_subst = [
                '[url]' => Tangerine365\lib\Get::site_url(),
                '[course]' => $course_info['name'],
                '[firstname]' => $userinfo[ACL_INFO_FIRSTNAME],
                '[lastname]' => $userinfo[ACL_INFO_LASTNAME],
                '[course_start_date]' => $course_info['date_begin'],
                '[course_end_date]' => $course_info['date_end'],
                '[userid]' => $acl_man->relativeId($userinfo[ACL_INFO_USERID]),
            ];

            $msg_composer = new EventMessageComposer('subscribe', 'lms');
            if ($overbooking) {
                $subject_key = '_NEW_USER_OVERBOOKING_SUBSCRIBED_SUBJECT';
                $body_key = '_NEW_USER_OVERBOOKING_SUBSCRIBED_TEXT';

                $msg_composer->setSubjectLangText('email', $subject_key, false);
                $msg_composer->setBodyLangText('email', $body_key, $array_subst);

                $msg_composer->setSubjectLangText('sms', $subject_key . '_SMS', false);
                $msg_composer->setBodyLangText('sms', $body_key . '_SMS', $array_subst);
                createNewAlert('UserCourseInsertOverbooking', 'subscribe', 'insert', '1', 'User overbooked subscribed with moderation', $recipients, $msg_composer);
            } else {
                $description = 'User subscribed';
                if ($waiting) {
                    $description .= ' with moderation';
                    $subject_key = '_NEW_USER_SUBS_WAITING_SUBJECT';
                    $body_key = '_NEW_USER_SUBS_WAITING_TEXT';
                    $myevent = 'UserCourseInsertModerate';
                } else {
                    $subject_key = '_NEW_USER_SUBSCRIBED_SUBJECT_MODERATORS';
                    $body_key = '_NEW_USER_SUBSCRIBED_TEXT_MODERATORS';
                    $myevent = 'UserCourseInserted';
                    $res['subscribed'] = true;
                    $res['course_id'] = $id_course;

                    $this->model->sendAlert([$id_user], $course_info, 1);
                }

                $msg_composer->setSubjectLangText('email', $subject_key, false);
                $msg_composer->setBodyLangText('email', $body_key, $array_subst);

                $msg_composer->setSubjectLangText('sms', '_TO_NEW_USER_TEXT_SMS', false);
                $msg_composer->setBodyLangText('sms', '_TO_NEW_USER_TEXT_SMS', $array_subst);

                createNewAlert($myevent, 'subscribe', 'insert', '1', $description, $recipients, $msg_composer);
            }

            $res['message'] = UIFeedback::info(Lang::t('_SUBSCRIPTION_CORRECT', 'catalogue'), true);
        } else {
            $this->acl_man->removeFromGroup($level_idst[3], $id_user);
            \Tangerine365\lib\Audit\AuditLog::record('Subscribe User to a course', [
                'summary' => 'User could not enrol themselves in course',
                'event_type' => 'enrollment.created',
                'category' => 'enrollment',
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, is_array($course_info) ? $course_info : []),
                'related' => [\Tangerine365\lib\Audit\AuditLog::user(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())],
                'related_label' => 'User',
                'context' => $auditContext,
            ]);
            $res['success'] = false;

            $res['message'] = UIFeedback::error(Lang::t('_SUBSCRIPTION_ERROR', 'catalogue'), true);
        }

        if(isset($res['subscribed']) && $res['subscribed'] === true){
            echo $this->json->encode($res);
            exit;
        }

        $this->allCourseForma();
    }

    public function subscribeToCoursePath()
    {
        $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);

        $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $query_pathlist = '
        SELECT path_name, subscribe_method
        FROM ' . $GLOBALS['prefix_lms'] . "_coursepath
        WHERE id_path = '" . $id_path . "'
        ORDER BY path_name ";
        list($path_name, $subscribe_method) = sql_fetch_row(sql_query($query_pathlist));

        // only a curriculum of this tenant that the catalogue lets learners join (0 = admin only)
        if ($path_name === null || (int) $subscribe_method === 0 || !isTenantAccessible('%lms_coursepath', 'id_path', $id_path)) {
            $this->refuseSubscription();
        }

        if ($subscribe_method == 1) {
            $waiting = 1;
        } else {
            $waiting = 0;
        }
        $text_query = '
            INSERT INTO ' . $GLOBALS['prefix_lms'] . "_coursepath_user
            ( id_path, idUser, waiting, subscribed_by ) VALUES
            ( '" . $id_path . "', '" . $id_user . "', '" . $waiting . "', '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' )";
        $re_s = sql_query($text_query);

        /////////////////////////

        if ($waiting == 0) {
            require_once _lms_ . '/lib/lib.subscribe.php';
            require_once _lms_ . '/lib/lib.coursepath.php';

            $cpath_man = new CoursePath_Manager();
            $subs_man = new CourseSubscribe_Management();

            $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
            $user_selected = Util::unserialize(urldecode(Tangerine365\lib\Get::req('users', DOTY_MIXED, [])));

            $courses = $cpath_man->getAllCourses([$id_path]);

            $users_subsc = [$id_user];

            $re = $subs_man->multipleSubscribe($users_subsc, $courses, 3);
        }

        \Tangerine365\lib\Audit\AuditLog::record('Subscribe User to a learning plan', [
            'summary' => $re_s ? ($waiting == 1 ? 'User requested enrollment in learning plan (waiting approval)' : 'User enrolled themselves in learning plan') : 'User could not enrol themselves in learning plan',
            'event_type' => 'enrollment.coursepath_created',
            'category' => 'enrollment',
            'result' => $re_s ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('coursepath', $id_path, $path_name, ['label' => 'Learning Plan']),
            'related' => [\Tangerine365\lib\Audit\AuditLog::user($id_user)],
            'related_label' => 'User',
            'context' => ['Self enrolment' => 'Yes', 'Waiting approval' => $waiting == 1 ? 'Yes' : 'No'],
        ]);

        $res['success'] = true;
        if ($waiting == 1) {
            $res['new_status'] = '<p class="cannot_subscribe">' . Lang::t('_WAITING', 'catalogue') . '</p>';
        } else {
            $res['new_status'] = '<p class="cannot_subscribe">' . Lang::t('_USER_STATUS_SUBS', 'catalogue') . '</p>';
        }

       $res['message'] = UIFeedback::info(Lang::t('_SUBSCRIPTION_CORRECT', 'catalogue'), true);

        echo $this->json->encode($res);
    }

    public function addToCart()
    {
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
        $id_date = Tangerine365\lib\Get::req('id_date', DOTY_INT, 0);
        $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);

        if ($id_course <= 0 || !isTenantAccessible('%lms_course', 'idCourse', $id_course)) {
            $this->refuseSubscription();
        }

        $currentCart = $this->session->get('lms_cart');
        if ($id_edition != 0) {
            $currentCart[$id_course]['edition'][$id_edition] = $id_edition;
        } elseif ($id_date != 0) {
            $currentCart[$id_course]['classroom'][$id_date] = $id_date;
        } else {
            $currentCart[$id_course] = $id_course;
        }
        $this->session->set('lms_cart', $currentCart);
        $this->session->save();

        $res['success'] = true;
        $res['message'] = UIFeedback::info(Lang::t('_COURSE_ADDED_IN_CART', 'catalogue'), true);

        if ($id_edition !== 0 || $id_date !== 0) {
            $must_change_status = $this->model->controlSubscriptionRemaining($id_course);
            $res['new_status'] = '';

            if (!$must_change_status) {
                $res['new_status'] = '<p class="cannot_subscribe">' . Lang::t('_ALL_EDITION_BUYED', 'catalogue') . '</p>';
            }
        } else {
            $res['new_status'] = '<p class="cannot_subscribe">' . Lang::t('_COURSE_IN_CART', 'catalogue') . '</p>';
        }

        require_once _lms_ . '/lib/lib.cart.php';

        $res['cart_element'] = '' . Learning_Cart::cartItemCount() . '';
        $res['num_element'] = Learning_Cart::cartItemCount();
        $res['cart_message'] = Lang::t('_COURSE_ADDED_IN_CART', 'catalogue');
        $this->allCourseForma();
    }

    public function downloadDemoMaterialTask()
    {
        require_once _base_ . '/lib/lib.download.php';

        $id = Tangerine365\lib\Get::gReq('course_id', DOTY_INT);
        requireTenantAccess('%lms_course', 'idCourse', $id);
        $db = \Tangerine365\db\DbConn::getInstance();

        $qtxt = 'SELECT course_demo FROM %lms_course WHERE idCourse=' . $id;

        $q = $db->query($qtxt);
        list($fname) = $db->fetch_row($q);

        if (!empty($fname)) {
            sendFile('/appLms/course/', $fname);
        } else {
            echo 'nothing found';
        }
        exit();
    }

    public function self_unsubscribe()
    {
        $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);

        $cmodel = new CourseAlms();
        $cinfo = $cmodel->getCourseModDetails($id_course);

        $smodel = new SubscriptionAlms();
        $param = '';
        if ($cinfo['course_type'] == 'classroom') {
            $csmodel = new ClassroomLms();
            $enroll_array = $csmodel->getUserEditionsInfo($id_user, $id_course);
            foreach ($enroll_array[$id_course] as $k => $obj) {
                //moderated self unsubscribe
                if ($cinfo['auto_unsubscribe'] == 1) {
                    $res = $smodel->setUnsubscribeRequest($id_user, $id_course, $id_edition, $obj->id_date);
                }
                //directly unsubscribe user
                if ($cinfo['auto_unsubscribe'] == 2) {
                    $res = $smodel->unsubscribeUser($id_user, $id_course, $id_edition, $obj->id_date);
                }
            }
        }

        if ($cinfo['course_type'] == 'elearning') {
            if ($cinfo['auto_unsubscribe'] == 1) {
                //moderated self unsubscribe
                $res = $smodel->setUnsubscribeRequest($id_user, $id_course, $id_edition, $id_date);
            }

            if ($cinfo['auto_unsubscribe'] == 2) {
                //directly unsubscribe user
                $res = $smodel->unsubscribeUser($id_user, $id_course, $id_edition, $id_date);
            }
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
                'context' => ['Self unsubscription' => 'Yes'],
            ]);
        }

        if ($res) {
            $this->allCourseForma();
        } else {
            return 'error';
        }
    }
}
