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

class CourseAlmsController extends AlmsController
{
    protected $json;
    protected $acl_man;
    protected $model;

    protected $data;

    protected $permissions;

    protected $base_link_course;
    protected $base_link_classroom;
    protected $base_link_edition;
    protected $base_link_subscription;
    protected $base_link_competence;

    protected $lo_types_cache;

    public function init()
    {
        parent::init();
        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->model = new CourseAlms();

        $this->base_link_course = 'alms/course';
        $this->base_link_classroom = 'alms/classroom';
        $this->base_link_edition = 'alms/edition';
        $this->base_link_subscription = 'alms/subscription';
        $this->base_link_competence = 'adm/competences';

        $this->lo_types_cache = false;
        $isAdmin = isAdmin();
        $this->permissions = [
            'view' => checkPerm('view', true, 'course', 'lms'),
            'add' => checkPerm('add', true, 'course', 'lms'),
            'mod' => checkPerm('mod', true, 'course', 'lms'),
            'del' => checkPerm('del', true, 'course', 'lms'),
            'moderate' => checkPerm('moderate', true, 'course', 'lms'),
            'subscribe' => checkPerm('subscribe', true, 'course', 'lms'),
            'add_category' =>  $isAdmin || checkPerm('add', true, 'coursecategory', 'lms'),
            'mod_category' =>  $isAdmin || checkPerm('mod', true, 'coursecategory', 'lms'),
            'del_category' => $isAdmin || checkPerm('del', true, 'coursecategory', 'lms'),
            'view_cert' => checkPerm('view', true, 'certificate', 'lms'),
            'mod_cert' => checkPerm('mod', true, 'certificate', 'lms'),
        ];
    }

    protected function _getMessage($code)
    {
        $message = '';
        switch ($code) {
            case 'no permission':
                $message = 'Permission denied';
                break;
            case '':
                $message = '';
                break;
        }

        return $message;
    }

    // funzione (ajax)
    public function getlolist($p = 0, $sk = '')
    {
        $idCourse = filter_input(INPUT_GET, 'idCourse', FILTER_VALIDATE_INT);
        $p = (int)$p;

        if ($idCourse === false || $idCourse === null) {
            echo 'Error';
            return;
        }

        // a course of another tenant is not listed
        requireTenantAccess('%lms_course', 'idCourse', $idCourse);

        // plain concatenation: sprintf() treats the table placeholder (%lms_...) as a format and PHP 8 throws on it
        $query_list = "SELECT * FROM %lms_organization WHERE idCourse = " . (int)$idCourse . " AND idParent = " . $p . " ORDER BY path ASC";

        $result_list = sql_query($query_list);

        if (sql_num_rows($result_list) > 0) {
            if ($p == 0) {
                echo "<div id='treeDiv' class='ygtv-checkbox'>";
            }
            echo '<ul>';
            while ($lo = sql_fetch_array($result_list)) {
                echo "<li class=\"expanded\"> <input onclick='cascade(\"" . $lo['idOrg'] . "\")' class='" . $sk . "' type='checkbox' id='" . $lo['idOrg'] . "' name='lo_list[]' value='" . $lo['idOrg'] . "' checked='checked' /> <label for='" . $lo['idOrg'] . "'>" . $lo['title'] . '</label>';
                $this->getlolist($lo['idOrg'], $sk . ' ' . $lo['idOrg']);
                echo '</li>';
            }
            echo '</ul>';
            if ($p == 0) {
                echo '</div>';
            }
        }
    }

    public function show()
    {
        if (isset($_GET['res']) && $_GET['res'] !== '') {
            UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        }
        if (isset($_GET['err']) && $_GET['err'] !== '') {
            UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
        }
        $params = [];
        $courseStatus  = Tangerine365\lib\Get::req('view', DOTY_STRING, '');
        if ($courseStatus !== '') {
            $descendants = true;

            $courseFilter = $this->session->get('course_filter');
            $courseFilter['descendants'] = true;
            if ($courseStatus === 'waiting') {
                $courseFilter['waiting'] = true;
            }

            $this->session->set('course_filter', $courseFilter);
            $this->session->save();
        }

        if (!$this->session->has('course_filter')) {
            $courseFilter = [];
            $courseFilter['text'] = '';
            $courseFilter['classroom'] = false;
            $courseFilter['descendants'] = true;
            $courseFilter['waiting'] = false;
            $courseFilter['tenant_id'] = null;
            $this->session->set('course_filter', $courseFilter);
            $this->session->save();
        }

        if (isset($_POST['c_filter_set'])) {
            $classroom = (bool)Tangerine365\lib\Get::req('classroom', DOTY_INT, false);
            $descendants = (bool)Tangerine365\lib\Get::req('descendants', DOTY_INT, false);
            $waiting = (bool)Tangerine365\lib\Get::req('waiting', DOTY_INT, false);
            $filter_text = Tangerine365\lib\Get::req('text', DOTY_STRING, '');
            $tenant_id = self::tenantFilter(Tangerine365\lib\Get::req('tenant_id', DOTY_MIXED, null));
        } else {
            $classroom = $this->session->get('course_filter')['classroom'];
            $descendants = $this->session->get('course_filter')['descendants'];
            $waiting = $this->session->get('course_filter')['waiting'];
            $filter_text = $this->session->get('course_filter')['text'];
            $tenant_id = self::tenantFilter($this->session->get('course_filter')['tenant_id']);
        }

        $filter_open = false;

        if ($descendants || $waiting) {
            $filter_open = true;
        }

        $filter = [
            'classroom' => $classroom,
            'descendants' => $descendants,
            'waiting' => $waiting,
            'text' => $filter_text,
            'open' => $filter_open,
            'id_category' => $this->_getSessionTreeData('id_category', 0),
            'tenant_id' => $tenant_id,
        ];

        $courseFilter = $this->session->get('course_filter');
        $courseFilter['text'] = $filter_text;
        $courseFilter['classroom'] = $classroom;
        $courseFilter['descendants'] = $descendants;
        $courseFilter['waiting'] = $waiting;
        $courseFilter['tenant_id'] = $tenant_id;
        $this->session->set('course_filter', $courseFilter);
        $this->session->save();

        $params['initial_selected_node'] = $this->_getSessionTreeData('id_category', 0);
        $params['filter'] = $filter;
        $params['root_name'] = Lang::t('_CATEGORY', 'admin_course_managment');
        $params['permissions'] = $this->permissions;
        
        $params['base_link_course'] = $this->base_link_course;
        $params['base_link_classroom'] = $this->base_link_classroom;
        $params['base_link_edition'] = $this->base_link_edition;
        $params['base_link_subscription'] = $this->base_link_subscription;
        $params['idCourse'] = Tangerine365\lib\Get::req('idCourse', DOTY_MIXED, 0);

        $smodel = new SubscriptionAlms();
        $params['unsubscribe_requests'] = $smodel->countPendingUnsubscribeRequests();

        // the tenant filter and the default courses cross tenants: the base Super Administrator only (a designated one
        // in the platform scope); a tenant's Super Administrator sees their tenant's courses
        $isSuperAdmin = isBaseSuperAdmin();
        $isCloudInstance = isCloudInstance();
        $params['isSuperAdmin'] = $isSuperAdmin;
        $params['isCloudInstance'] = $isCloudInstance;
        $params['courseStatus'] = $courseStatus;
        if ($isSuperAdmin && $isCloudInstance) {
            $multitenancy = new MultitenancyAdm();
            $allTenants = $multitenancy->getAllTenants();
            $tenantsArray = ['default'=>'Default', 'all' => 'All'] + array_column($allTenants, 'title', 'orgId');
            $params['tenants'] = $tenantsArray;
        }

        $this->render('show', $params);
    }

    protected function _getSessionTreeData($index, $default = false)
    {
        if (!$index || !is_string($index)) {
            return false;
        }
        $courseCategory = $this->session->get('course_category');
        if (!isset($courseCategory['filter_status'][$index])) {
            $courseCategory = [];
            $courseCategory['filter_status'][$index] = $default;
            $this->session->set('course_category', $courseCategory);
            $this->session->save();
        }

        return $courseCategory['filter_status'][$index];
    }

    protected function _setSessionTreeData($index, $value)
    {
        $courseCategory = $this->session->get('course_category') ?: [];
        $courseCategory['filter_status'][$index] = $value;
        $this->session->set('course_category', $courseCategory);
        $this->session->save();
    }

    public function filterevent()
    {
        $courseFilter = $this->session->get('course_filter');

        $courseFilter['classroom'] = Tangerine365\lib\Get::req('classroom', DOTY_MIXED, false);
        $courseFilter['descendants'] = Tangerine365\lib\Get::req('descendants', DOTY_MIXED, false);
        $courseFilter['waiting'] = Tangerine365\lib\Get::req('waiting', DOTY_MIXED, false);
        $courseFilter['text'] = Tangerine365\lib\Get::req('text', DOTY_STRING, '');
        $courseFilter['tenant_id'] = self::tenantFilter(Tangerine365\lib\Get::req('tenant_id', DOTY_MIXED, null));

        if ($courseFilter['classroom'] === 'false') {
            $courseFilter['classroom'] = false;
        } else {
            $courseFilter['classroom'] = true;
        }

        if ($courseFilter['descendants'] === 'false') {
            $courseFilter['descendants'] = false;
        } else {
            $courseFilter['descendants'] = true;
        }

        if ($courseFilter['waiting'] === 'false') {
            $courseFilter['waiting'] = false;
        } else {
            $courseFilter['waiting'] = true;
        }

        $this->session->set('course_filter', $courseFilter);
        $this->session->save();

        echo $this->json->encode(['success' => true]);
    }

    public function resetevent()
    {
        $this->session->remove('course_filter');
        $this->session->save();
    }

    protected function _getNodeActions($id_category, $is_leaf, $associated_courses = 0)
    {
        $node_options = [];

        //modify category action
        if ($this->permissions['mod_category']) {
            $node_options[] = [
                'id' => 'mod_' . $id_category,
                'command' => 'modify',
                'icon' => 'lucide-pencil',
                'alt' => Lang::t('_MOD'),
            ];
        }

        //delete category action
        if ($this->permissions['del_category']) {
            if ($is_leaf && $associated_courses == 0) {
                $node_options[] = [
                    'id' => 'del_' . $id_category,
                    'command' => 'delete',
                    'icon' => 'lucide-trash-2',
                    'alt' => Lang::t('_DEL'),
                ];
            } else {
                $node_options[] = [
                    'id' => 'del_' . $id_category,
                    'command' => false,
                    'icon' => '',
                ];
            }
        }

        return $node_options;
    }

    public function gettreedata()
    {
        require_once _lms_ . '/lib/category/class.categorytree.php';
        $treecat = new Categorytree();

        $command = Tangerine365\lib\Get::req('command', DOTY_ALPHANUM, '');
        switch ($command) {
            case 'expand':
                $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);
                $initial = Tangerine365\lib\Get::req('initial', DOTY_INT, 0);

                $db = \Tangerine365\db\DbConn::getInstance();
                $result = [];
                if ($initial == 1) {
                    $treestatus = $this->_getSessionTreeData('id_category', 0);
                    $tenant_id = self::tenantFilter($this->session->get('course_filter')['tenant_id']);
                    $folders = $treecat->getOpenedFolders($treestatus);
                    $result = [];

                    $ref = &$result;
                    foreach ($folders as $folder) {
                        if ($folder > 0) {
                            $count = count($ref);
                            for ($i = 0; $i < $count; ++$i) {
                                if ($ref[$i]['node']['id'] == $folder) {
                                    $ref[$i]['children'] = [];
                                    $ref = &$ref[$i]['children'];
                                    break;
                                }
                            }
                        }

                        $childrens = $treecat->getJoinedChildrensById($folder, $tenant_id);
                        while (list($id_category, $idParent, $path, $lev, $left, $right, $associated_courses, $cat_status) = $db->fetch_row($childrens)) {
                            $is_leaf = ($right - $left) == 1;
                            $node_options = $this->_getNodeActions($id_category, $is_leaf, $associated_courses);
                            $labelArray = explode('/', $path);
                            $ref[] = [
                                'node' => [
                                    'id' => $id_category,
                                    'label' => end($labelArray),
                                    'status' => $cat_status,
                                    'is_leaf' => $is_leaf,
                                    'count_content' => (int)(($right - $left - 1) / 2),
                                    'options' => $node_options,
                                ],
                            ];
                        }
                    }
                } else { //not initial selection, just an opened folder
                    $tenant_id = self::tenantFilter($this->session->get('course_filter')['tenant_id']);
                    $re = $treecat->getJoinedChildrensById($node_id, $tenant_id);
                    while (list($id_category, $idParent, $path, $lev, $left, $right, $associated_courses, $cat_status) = $db->fetch_row($re)) {
                        $is_leaf = ($right - $left) == 1;

                        $node_options = $this->_getNodeActions($id_category, $is_leaf, $associated_courses);
                        $pathArray = explode('/', $path);
                        $result[] = [
                            'id' => $id_category,
                            'label' => end($pathArray),
                            'status' => $cat_status,
                            'is_leaf' => $is_leaf,
                            'count_content' => (int)(($right - $left - 1) / 2),
                            'options' => $node_options,
                        ]; //change this
                    }
                }
                if ($node_id >= 0) {
                    $this->_setSessionTreeData('id_category', $node_id);
                }
                $output = ['success' => true, 'nodes' => $result, 'initial' => ($initial == 1)];
                echo $this->json->encode($output);
                break;

            case 'set_selected_node':
                $id_node = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);
                if ($id_node >= 0) {
                    $this->_setSessionTreeData('id_category', $id_node);
                }
                break;

            case 'modify':
                if (!$this->permissions['mod_category']) {
                    $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);
                $new_name = Tangerine365\lib\Get::req('name', DOTY_STRING, false);
                $new_status = Tangerine365\lib\Get::req('status', DOTY_STRING, '0');
                $old_name = $treecat->getCategoryName($node_id);
                $ifCategoryNameExists = $treecat->categoryNameExists($new_name, null, $node_id);
                if ($ifCategoryNameExists) {
                    $output = [
                        'success' => false,
                        'message' => 'Catgeory Name Already Exist',
                    ];
                    echo $this->json->encode($output);
                    return;
                }
                $result = ['success' => false];
                if ($new_name !== false) {
                    $ren_res = $treecat->renameFolderById($node_id, $new_name);
                    $result['success'] = $ren_res ? true : false;
                }
                if ($result['success']) {
                    $this->model->updateFolderStatus($node_id, $new_status);
                    $result['new_name'] = stripslashes($new_name);

                    // Category Info Edit
                    \Tangerine365\lib\Audit\AuditLog::record('Category Info Edit', [
                        'summary' => 'Course category updated',
                        'event_type' => 'course_category.updated',
                        'category' => 'course',
                        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_category', $node_id, stripslashes($new_name), ['label' => 'Category']),
                        'changes' => \Tangerine365\lib\Audit\AuditLog::diff(['name' => $old_name], ['name' => stripslashes($new_name)]),
                        'context' => ['Status' => $new_status],
                    ]);

                }

                echo $this->json->encode($result);
                break;

            case 'create':
                if (!$this->permissions['add_category']) {
                    $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, false);
                $node_name = Tangerine365\lib\Get::req('name', DOTY_STRING, false); //no multilang required for categories

                $result = [];
                if ($node_id === false) {
                    $result['success'] = false;
                } else {
                    $success = false;
                    if (!empty($node_name)) {
                        $node_name = sanitizeData($node_name);
                    }
                    $ifCategoryNameExists = $treecat->categoryNameExists($node_name, $node_id, null);
                    if ($ifCategoryNameExists) {
                        $output = [
                            'success' => false,
                            'message' => 'Catgeory Name Already Exist',
                        ];
                        echo $this->json->encode($output);
                        return;
                    }
                    $new_node_id = $treecat->addFolderById($node_id, $node_name);
                    if ($new_node_id != false && $new_node_id > 0) {
                        $success = true;

                        // Category Creation
                        \Tangerine365\lib\Audit\AuditLog::record('Category Creation', [
                            'summary' => 'Course category created',
                            'event_type' => 'course_category.created',
                            'category' => 'course',
                            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_category', $new_node_id, stripslashes($node_name), ['label' => 'Category']),
                            'context' => ['Parent Category ID' => $node_id],
                        ]);

                    }

                    $result['success'] = $success;
                    if ($success) {
                        $result['node'] = [
                            'id' => $new_node_id,
                            'label' => stripslashes($node_name),
                            'is_leaf' => true,
                            'count_content' => 0,
                            'options' => $this->_getNodeActions($new_node_id, true),
                        ];
                    }
                }
                echo $this->json->encode($result);
                break;

            case 'delete':
                if (!$this->permissions['del_category']) {
                    $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);
                $cat_name = $treecat->getCategoryName($node_id);
                $result = ['success' => $treecat->deleteTreeById($node_id)];

                // Category Deletion
                if ($result['success']) {
                    \Tangerine365\lib\Audit\AuditLog::record('Category Deletion', [
                        'summary' => 'Course category deleted',
                        'event_type' => 'course_category.deleted',
                        'category' => 'course',
                        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_category', $node_id, $cat_name, ['label' => 'Category']),
                    ]);
                }

                echo $this->json->encode($result);
                break;

            case 'move':
                if (!$this->permissions['mod_category']) {
                    $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $node_id = Tangerine365\lib\Get::req('src', DOTY_INT, 0);
                $node_dest = Tangerine365\lib\Get::req('dest', DOTY_INT, 0);
                $model = new CoursecategoryAlms();
                $result = ['success' => $model->moveFolder($node_id, $node_dest)];

                // Category Move
                \Tangerine365\lib\Audit\AuditLog::record('Category Move', [
                    'summary' => $result['success'] ? 'Course category moved' : 'Course category moved (operation failed)',
                    'event_type' => 'course_category.moved',
                    'category' => 'course',
                    'result' => $result['success'] ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_category', $node_id, $treecat->getCategoryName($node_id), ['label' => 'Category']),
                    'context' => ['Destination Category ID' => $node_dest],
                ]);

                echo $this->json->encode($result);
                break;

            case 'options':
                $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);

                //get properties from DB
                $count = $treecat->getChildrenCount($node_id);
                $is_leaf = true;
                if ($count > 0) {
                    $is_leaf = false;
                }
                $node_options = $this->_getNodeActions($node_id, $is_leaf);

                $result = ['success' => true, 'options' => $node_options, '_debug' => $count];
                echo $this->json->encode($result);
                break;
            //invalid command
            default:
        }
    }

    public function getcourselist()
    {
        //Datatable info
        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'idUser');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');
        $idCourse = Tangerine365\lib\Get::req('idCourse', DOTY_MIXED, null);

        $id_category = Tangerine365\lib\Get::req('node_id', DOTY_INT, (int)$this->_getSessionTreeData('id_category', 0));
        $filter_text = $this->session->get('course_filter')['text'];
        $classroom = $this->session->get('course_filter')['classroom'];
        // Defaults to true when no filter is stored yet (e.g. right after Reset)
        $descendants = $this->session->get('course_filter')['descendants'] ?? true;
        $waiting = $this->session->get('course_filter')['waiting'];
        $tenant_id = self::tenantFilter($this->session->get('course_filter')['tenant_id']);
        $courseStatus = Tangerine365\lib\Get::req('view', DOTY_STRING, '');

        $filter_open = false;

        if ($descendants || $waiting) {
            $filter_open = true;
        }

        $filter = [
            'id_category' => !(is_null($idCourse)) ? null : $id_category,
            'classroom' => $classroom,
            'descendants' => $descendants,
            'waiting' => $waiting,
            'text' => $filter_text,
            'open' => $filter_open,
            'idCourse' => $idCourse,
            'tenant_id' => $tenant_id,
            'courseStatus' => $courseStatus,
        ];

        // the table's "Select: All pages" link: the ids of every course the current filters list
        if (Tangerine365\lib\Get::req('op', DOTY_STRING, '') === 'selectall') {
            $ids = [];
            $res = $this->model->loadCourse(0, 0, 'name', 'asc', $filter);
            while ($res && ($row = sql_fetch_assoc($res))) {
                $ids[] = (int)$row['idCourse'];
            }
            echo $this->json->encode($ids);

            return;
        }

        $total_course = (int)$this->model->getCourseNumber($filter);
        if ($start_index >= $total_course) {
            if ($total_course < $results) {
                $start_index = 0;
            } else {
                $start_index = $total_course - $results;
            }
        }

        $course_res = $this->model->loadCourse($start_index, $results, $sort, $dir, $filter);
        $course_with_cert = $this->model->getCourseWithCertificate();
        $course_with_competence = $this->model->getCourseWithCompetence();

        // the base Super Administrator chooses what happens to the tenants' copies when a course leaves the default list or is deleted
        require_once _lms_ . '/lib/lib.tenantcourseremoval.php';
        $tenantCopies = TenantCourseRemoval::allowed() ? TenantCourseRemoval::copyCounts() : [];

        $list = [];
        // var_dump($course_res);exit;
        while ($row = sql_fetch_assoc($course_res)) {
            $course_type = 'elearning';
            switch ($row['course_type']) {
                case 'classroom':
                    $course_type = 'classroom';
                    break;
                case 'elearning':
                    if ($row['course_edition'] > 0) {
                        $course_type = 'edition';
                    }
            }

            $num_overbooking = (int)$this->model->getUserInOverbooking($row['idCourse']);

            $num_subscribed = (int)$row['subscriptions'] - ((int)$row['pending'] + $num_overbooking);

            $isDefault = !empty($row['is_default_course']) ? (int)$row['is_default_course'] : 0;
            $copies = $tenantCopies[(int) $row['idCourse']] ?? 0;

            $list[$row['idCourse']] = [
                'id' => $row['idCourse'],
                'code' => $row['code'],
                'name' => stripslashes($row['name']),
                'type' => Lang::t('_' . strtoupper($row['course_type'])),
                'type_id' => $course_type,
                'autoregcode' => $row['autoregistration_code'],
                'wait' => (/*$row['course_type'] !== 'classroom' && */
                ($row['course_edition'] != 1 && $row['pending'] != 0) || $num_overbooking > 0
                    ? '<a href="index.php?r=' . $this->base_link_subscription . '/waitinguser&id_course=' . $row['idCourse'] . '" title="' . Lang::t('_WAITING', 'course') . '">' . ($row['pending'] + $num_overbooking) . '</a>'
                    : ''),
                'user' => ($row['course_type'] !== 'classroom' && $row['course_edition'] != 1
                    ? '<a class="nounder" href="index.php?r=' . $this->base_link_subscription . '/show&amp;id_course=' . $row['idCourse'] . '" title="' . Lang::t('_SUBSCRIPTION', 'course') . '">' . $num_subscribed . '</a>'
                    : ''),
                'edition' => ($row['course_type'] === 'classroom'
                    ? '<a href="index.php?r=' . $this->base_link_classroom . '/classroom&amp;id_course=' . $row['idCourse'] . '" title="' . Lang::t('_CLASSROOM_EDITION', 'course') . '">' . $this->model->classroom_man->getDateNumber($row['idCourse'], true) . '</a>' : ($row['course_edition'] == 1 ? '<a href="index.php?r=' . $this->base_link_edition . '/show&amp;id_course=' . $row['idCourse'] . '" title="' . Lang::t('_EDITIONS', 'course') . '">' . $this->model->edition_man->getEditionNumber($row['idCourse']) . '</a>'
                        : '')),
                'is_default_course' => $row['is_default_course'] ?: 0,
                'tenant_copies' => $copies,
                'is_default_course_btn' => (
                    "<button
                    type='button'
                    id='default_course_{$row['idCourse']}'
                    class='default-course-switch " . ($isDefault == 1 ? "active" : "") . "'
                    data-bs-toggle='button'
                    aria-pressed='" . ($isDefault == 1 ? "true" : "false") . "'
                    autocomplete='off'>
                    <div class='handle'></div>
                </button>"
                ),

            ];

            $perm_assign = checkPerm('assign', true, 'certificate', 'lms');
            $perm_release = checkPerm('release', true, 'certificate', 'lms');
            $hasCert = isset($course_with_cert[$row['idCourse']]);
            if ($perm_assign) {
                $list[$row['idCourse']]['certificate'] = '<a href="index.php?r=' . $this->base_link_course . '/certificate&amp;id_course=' . $row['idCourse'] . '">' .
                    '<i data-lucide="file-text" class="' . ($hasCert ? '' : 'text-muted opacity-50') . '" title="' . Lang::t('_CERTIFICATE_ASSIGN_STATUS', 'course') . '"></i></a>';
            }

            if ($perm_release) {
                
                $list[$row['idCourse']]['certreleased'] = '<a href="index.php?r=alms/course/list_certificate&amp;id_course=' . $row['idCourse'] . '&amp;from=courselist">
              <i data-lucide="printer" class="' . ($hasCert ? '' : 'text-muted opacity-50') . '"
                title="' . Lang::t('_CERTIFICATE_RELEASE', 'course') . '"></i>
          </a>';
            }

            $list[$row['idCourse']] = array_merge($list[$row['idCourse']], [
                'competences' => '<a href="index.php?r=' . $this->base_link_competence . '/man_course&amp;id_course=' . $row['idCourse'] . '">
            <i data-lucide="star" class="' . (!isset($course_with_competence[$row['idCourse']]) ? 'text-muted opacity-50' : '') . '"
              title="' . Lang::t('_COMPETENCES', 'course') . '"></i>
        </a>',
                'menu' => '<a href="index.php?r=' . $this->base_link_course . '/menu&amp;id_course=' . $row['idCourse'] . '">' . '<i data-lucide="menu" title="' . Lang::t('_ASSIGN_MENU', 'course') . '"></i></a>',
                'dup' => 'ajax.adm_server.php?r=' . $this->base_link_course . '/dupcourse&id_course=' . $row['idCourse'],
                'mod' => '<a href="index.php?r=' . $this->base_link_course . '/modcourse&amp;id_course=' . $row['idCourse'] . '">' . '<i data-lucide="pencil" title="' . Lang::t('_MOD', 'standard') . '"></i></a>',
                'del' => 'ajax.adm_server.php?r=' . $this->base_link_course . '/delcourse&id_course=' . $row['idCourse'] . '&confirm=1',
            ]);

            $pg = new \PluginManager('coursereminder');
            $reminderColumnExists = sql_column_exists('learning_course', 'reminders_enabled');
            if ($pg::is_plugin_active("Coursereminder") && $reminderColumnExists) {
                $reminderActive = ($row['reminders_enabled'] == '1');

                // the bell opens the reminders page of the course (on or off, default or own intervals); the icon shows whether reminders are on
                $list[$row['idCourse']]['coursereminder'] = '<a href="#" data-bs-toggle="modal" data-bs-target="#crCourseModal" data-cr-course="' . $row['idCourse'] . '" id="coursereminder_' . $row['idCourse'] . '">' . ($reminderActive ? '<i data-lucide="bell" class="cr-bell-on" title="Course reminders: on. Open the reminders of this course"></i>' : '<i data-lucide="bell" class="cr-bell-off" title="Course reminders: off. Open the reminders of this course"></i>') . '</a>';
            }

        }
        if (!empty($list)) {
            $id_list = array_keys($list);
            $count_students = $this->model->getCoursesStudentsNumber($id_list);
            foreach ($list as $id_course => $cinfo) {
                $list[$id_course]['students'] = isset($count_students[$id_course]) ? $count_students[$id_course] : '0';
            }
        }

        $eventData = Events::trigger(
            'core.course.data.listing',
            [
                'coursesList' => $list,
                'coursesResult' => $course_res,
                'coursesWithCertificates' => $course_with_cert,
                'coursesWithCompetences' => $course_with_competence,
            ]
        );

        $list = $eventData['coursesList'];

        $result = [
            'totalRecords' => $total_course,
            'startIndex' => $start_index,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => $results,
            'results' => count($list),
            'records' => array_values($list),
        ];
        echo $this->json->encode($result);
    }

    protected function _createLO($objectType, $idResource = null)
    {
        if ($this->lo_types_cache === false) {
            $this->lo_types_cache = [];
            $query = 'SELECT objectType, className, fileName FROM %lms_lo_types';
            $rs = sql_query($query);
            while (list($type, $className, $fileName) = sql_fetch_row($rs)) {
                $this->lo_types_cache[$type] = [$className, $fileName];
            }
        }
        /*
            $query = "SELECT className, fileName FROM %lms_lo_types WHERE objectType='".$objectType."'";
            $rs = sql_query( $query );
            list( $className, $fileName ) = sql_fetch_row( $rs );
            */
        if (!isset($this->lo_types_cache[$objectType])) {
            return null;
        }
        list($className, $fileName) = $this->lo_types_cache[$objectType];
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/' . $fileName);
        $lo = new $className($idResource);

        return $lo;
    }

    public function dupcourse()
    {
        if (!$this->permissions['add']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        //TO DO: make it a sqltransaction if possible

        if (isset($_POST['confirm'])) {
            $idCourseToDulicate = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
            $learningObjectsIdOrgs = [];
            $array_new_testobject = [];

            // read the old course info
            $query = "SELECT * FROM %lms_course WHERE idCourse = '" . $idCourseToDulicate . "' ";
            $result = sql_query($query);
            $courseData = sql_fetch_assoc($result);
            $sourceCourseInfo = $courseData ?: [];

            foreach ($courseData as $k => $v) {
                $courseData[$k] = sql_escape_string($v);
            }

            $newCourseFileData = [];

            if (!empty($courseData['imgSponsor'])) {
                $newFileNameArray = explode('_', str_replace('course_sponsor_logo_', '', $courseData['imgSponsor']));
                if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                    $filename = 'course_sponsor_logo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_sponsor_logo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['imgSponsor']);

                    $newCourseFileData[0]['old'] = $courseData['imgSponsor'];
                    $newCourseFileData[0]['new'] = $filename;
                    $courseData['imgSponsor'] = $filename;
                }
            }

            if (!empty($courseData['img_course'])) {
                $newFileNameArray = explode('_', str_replace('course_logo_', '', $courseData['img_course']));

                if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                    $filename = 'course_logo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_logo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_course']);

                    $newCourseFileData[1]['old'] = $courseData['img_course'];
                    $newCourseFileData[1]['new'] = $filename;
                    $courseData['img_course'] = $filename;
                }
            }

            if (!empty($courseData['img_material'])) {
                $newFileNameArray = explode('_', str_replace('course_user_material_', '', $courseData['img_material']));
                if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                    $filename = 'course_user_material_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_user_material_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_material']);

                    $newCourseFileData[2]['old'] = $courseData['img_material'];
                    $newCourseFileData[2]['new'] = $filename;
                    $courseData['img_material'] = $filename;
                }
            }

            if (!empty($courseData['img_othermaterial'])) {
                $newFileNameArray = explode('_', str_replace('course_otheruser_material_', '', $courseData['img_othermaterial']));
                if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                    $filename = 'course_otheruser_material_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_otheruser_material_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_othermaterial']);

                    $newCourseFileData[3]['old'] = $courseData['img_othermaterial'];
                    $newCourseFileData[3]['new'] = $filename;
                    $courseData['img_othermaterial'] = $filename;
                }
            }

            if (!empty($courseData['course_demo'])) {
                $newFileNameArray = explode('_', str_replace('course_demo_', '', $courseData['course_demo']));
                if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                    $filename = 'course_demo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_demo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['course_demo']);

                    $newCourseFileData[4]['old'] = $courseData['course_demo'];
                    $newCourseFileData[4]['new'] = $filename;
                    $courseData['course_demo'] = $filename;
                }
            }

            $courseData['is_default_course'] = 0;

            // the copy must not keep the code of the original: add -COPY (then -COPY2, -COPY3...) until the code is free in the category
            $originalCode = trim((string) ($sourceCourseInfo['code'] ?? ''));
            if ($originalCode !== '') {
                $copyNumber = 1;
                do {
                    $suffix = '-COPY' . ($copyNumber > 1 ? $copyNumber : '');
                    // the code column holds 50 characters
                    $newCode = substr($originalCode, 0, 50 - strlen($suffix)) . $suffix;
                    ++$copyNumber;
                } while ($this->model->courseCodeExists($newCode, (int) $sourceCourseInfo['idCategory']));
                $courseData['code'] = sql_escape_string($newCode);
            }

            // duplicate the entry of learning_course
            $insertQuery = getQuery('CourseAlms', 'dupcourse', ['courseData' => $courseData]);

            $insertResult = sql_query($insertQuery);

            if (!$insertResult) {
                ob_clean();
                ob_start();
                echo $this->json->encode(['success' => false]);
                exit();
            }

            // the id of the new course created
            $newCourseId = sql_insert_id();

            // make the copy visible the way a course created by hand is (see CourseAlms::insCourse):
            // in the tenant catalogue and in the pool of courses of the administrator who made the copy.
            // Without this the copy exists but the administrator's course list never shows it.
            addCourseToTenantCatalogue((int) $newCourseId);
            if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
                require_once _base_ . '/lib/lib.preference.php';
                $adminManager = new AdminPreference();
                $adminManager->addAdminCourse($newCourseId, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            }

            $duplicateImages = $this->request->get('image', null);
            //Create the new course file
            if (!empty($duplicateImages)) {
                $path = Tangerine365\lib\Get::sett('pathcourse');
                $path = '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

                require_once _base_ . '/lib/lib.upload.php';

                sl_open_fileoperations();

                foreach ($newCourseFileData as $fileInfo) {
                    sl_copy($path . $fileInfo['old'], $path . $fileInfo['new']);
                }

                sl_close_fileoperations();
            }

            //--- copy menu data -----------------------------------------------------

            // copy the old course menu into the new one
            $menuSequence = [];
            $query = "SELECT * FROM %lms_menucourse_main WHERE idCourse = '" . $idCourseToDulicate . "' ";
            $menuResult = sql_query($query);
            foreach ($menuResult as $courseDatamen) {
                $query = 'INSERT INTO %lms_menucourse_main ' .
                    ' (idCourse, sequence, name, image) ' .
                    ' VALUES ' .
                    " ( '" . $newCourseId . "', '" . $courseDatamen['sequence'] . "', '" . $courseDatamen['name'] . "', '" . $courseDatamen['image'] . "' )";
                $result = sql_query($query);
                $menuSequence[$courseDatamen['idMain']] = sql_insert_id();
            }

            $insertQueryList = [];
            $query = "SELECT * FROM %lms_menucourse_under WHERE idCourse = '" . $idCourseToDulicate . "' ";
            $menuUnderResult = sql_query($query);
            foreach ($menuUnderResult as $menuUnderRow) {
                $idMain = $menuSequence[$menuUnderRow['idMain']];
                $insertQueryList[] = "('" . $idMain . "', '" . $newCourseId . "', '" . $menuUnderRow['sequence'] . "', '" . $menuUnderRow['idModule'] . "', '" . $menuUnderRow['my_name'] . "')";
            }
            $menuDuplicated = true;
            if (!empty($insertQueryList)) {
                $query = 'INSERT INTO %lms_menucourse_under
					(idMain, idCourse, sequence, idModule, my_name)
					VALUES ' . implode(',', $insertQueryList);
                $menuDuplicated = sql_query($query);
            }

            //--- end menu -----------------------------------------------------------

            require_once _lms_ . '/lib/lib.course.php';
            require_once _lms_ . '/lib/lib.manmenu.php';
            require_once _lms_ . '/lib/lib.subscribe.php';

            $formaCourse = new Tangerine365Course($idCourseToDulicate);
            $subscribeManager = new CourseSubscribe_Manager();

            $newCourseGroupLevels = Tangerine365Course::createCourseLevel($newCourseId);
            $oldCourseGroupLevels = $formaCourse->getCourseLevel($idCourseToDulicate);
            $newCoursePermissions = createPermForDuplicatedCourse($oldCourseGroupLevels, $newCourseId, $idCourseToDulicate);
            $levels = $subscribeManager->getUserLevel();

            foreach ($levels as $level => $levelName) {
                foreach ($newCoursePermissions[$level] as $idrole => $value) {
                    if ($newCourseGroupLevels[$level] !== 0 && $idrole !== 0) {
                        \Tangerine365\lib\Tangerine365::getAclManager()->addToRole($idrole, $newCourseGroupLevels[$level]);
                    }
                }
            }

            $duplicateCertificates = $this->request->get('certificate', null);
            //Create the new course file
            if (!empty($duplicateCertificates)) {
                // duplicate the certificate assigned
                $insertQueryList = [];
                $query = "SELECT * FROM %lms_certificate_course WHERE id_course = '" . $idCourseToDulicate . "' ";
                $certificatesResult = sql_query($query);

                foreach ($certificatesResult as $certificateData) {
                    $insertQueryList[] = "('" . $certificateData['id_certificate'] . "', '" . $newCourseId . "',
						'" . $certificateData['available_for_status'] . "', '" . $certificateData['point_required'] . "' )";
                }
                $menuDuplicated = true;

                if (!empty($insertQueryList)) {
                    $query = 'INSERT INTO %lms_certificate_course
						(id_certificate, id_course, available_for_status, point_required)
						VALUES ' . implode(',', $insertQueryList);
                    $menuDuplicated = sql_query($query);
                }
            }

            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orglib.php');
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.param.php');
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.object.php');

            $duplicateLearningObjects = $this->request->get('lo', null);
            if (!empty($duplicateLearningObjects)) {
                $learningObjectList = $this->request->get('lo_list', []);

                $learningObjects = [];
                $learningObjectsIdOrgs = [];
                $learningObjectPrerequisites = [];

                // retrive all the folders and object, the order by grant that folder are created before the elements contained in them
                $query = 'SELECT * FROM %lms_organization WHERE idCourse = ' . (int)$idCourseToDulicate . ' ORDER BY path ASC';
                $learningObjectResult = sql_query($query);

                // Go trough all the entry of learning_organization
                foreach ($learningObjectResult as $source) {
                    $source = (object)$source;
                    // check if LO id is checked
                    if (in_array($source->idOrg, $learningObjectList, true)) {
                        // if it's an object we must make a copy, if it's a folder we can create a row
                        // inside learning_orgation and save the id for later use
                        if (empty($source->objectType)) {
                            // is a folder
                            // create a new row in learning_organization
                            $query = "INSERT INTO %lms_organization (
								idParent,
								path, lev, title,
								objectType, idResource, idCategory, idUser,
								idAuthor, version, difficult, description,
								language, resource, objective, dateInsert,
								idCourse, prerequisites, isTerminator, idParam,
								visible, milestone)
								VALUES
								('" . ($learningObjectsIdOrgs[$source->idParent] ?? 0) . "',
								'" . $source->path . "', '" . $source->lev . "', '" . sql_escape_string($source->title) . "',
								'" . $source->objectType . "', '" . $source->idResource . "', '" . $source->idCategory . "', '" . $source->idUser . "',
								'" . $source->idAuthor . "', '" . $source->version . "', '" . $source->difficult . "', '" . sql_escape_string($source->description) . "',
								'" . $source->language . "', '" . $source->resource . "', '" . $source->objective . "', '" . $source->dateInsert . "',
								'" . $newCourseId . "', '" . $source->prerequisites . "', '" . $source->isTerminator . "', '" . $source->idParam . "',
								'" . $source->visible . "', '" . $source->milestone . "')";
                            $result = sql_query($query);
                            if ($result) {
                                $newIdReference = sql_insert_id();

                                // map for later use
                                $learningObjects['folder'][$source->idOrg] = $newIdReference;
                            }
                        } else {
                            // is an object
                            // make a copy
                            $newlearningObject = $this->_createLO($source->objectType);
                            $newIdResource = $newlearningObject->copy($source->idResource);

                            // an object that cannot be copied (for example a SCORM package whose record is missing) is skipped,
                            // instead of stopping the whole copy half way
                            if (!$newIdResource) {
                                continue;
                            }

                            // create a new row in learning_organization
                            $query = "INSERT INTO %lms_organization (
								idParent, path, lev, title,
								objectType, idResource, idCategory, idUser,
								idAuthor, version, difficult, description,
								language, resource, objective, dateInsert,
								idCourse, prerequisites, isTerminator, idParam,
								visible, milestone)
								VALUES
								('" . ($learningObjectsIdOrgs[$source->idParent] ?? 0) . "',
								'" . $source->path . "', '" . $source->lev . "', '" . sql_escape_string($source->title) . "',
								'" . $source->objectType . "', '" . $newIdResource . "', '" . $source->idCategory . "', '" . $source->idUser . "',
								'" . $source->idAuthor . "', '" . $source->version . "', '" . $source->difficult . "', '" . sql_escape_string($source->description) . "',
								'" . $source->language . "', '" . $source->resource . "', '" . $source->objective . "', '" . $source->dateInsert . "',
								'" . $newCourseId . "', '" . $source->prerequisites . "', '" . $source->isTerminator . "', '0',
								'" . $source->visible . "', '" . $source->milestone . "')";
                            $result = sql_query($query);
                            if ($result) {
                                $newIdReference = sql_insert_id();

                                // for a learning_object we have to create a row in lo_param as well
                                // with 4.1 or 4.2 we plan to remove this table, but until then we need this
                                $query = "INSERT INTO %lms_lo_param (param_name, param_value) VALUES ('idReference', '" . $newIdReference . "') ";
                                $result = sql_query($query);
                                if ($result) {
                                    $idLoParam = sql_insert_id();

                                    $query = "UPDATE %lms_lo_param SET idParam = '" . $idLoParam . "' WHERE id = '" . $idLoParam . "' ";
                                    $result = sql_query($query);

                                    $query = "UPDATE %lms_organization SET idParam = '" . $idLoParam . "' WHERE idOrg = '" . $newIdReference . "' ";
                                    $result = sql_query($query);

                                    // map for later use
                                    $learningObjects[$source->objectType][$source->idResource] = $newIdResource;
                                }
                            }
                        }
                        // create a map for the olds and new idReferences
                        $learningObjectsIdOrgs[$source->idOrg] = $newIdReference;
                        if ($source->prerequisites != '') {
                            $learningObjectPrerequisites[$newIdReference] = $source->prerequisites;
                        }
                    }
                }

                // updates prerequisites
                foreach ($learningObjectPrerequisites as $newIdReference => $oldPrerequisites) {
                    $newPrerequisites = [];
                    $oldPrerequisites = explode(',', $oldPrerequisites);
                    foreach ($oldPrerequisites as $oldPrerequisite) {
                        //a prerequisite can be a pure number or something like 7=NULL, or 7=incomplete

                        if (array_key_exists((int)$oldPrerequisite, $learningObjectsIdOrgs)) {
                            $newLearningObjectId = $learningObjectsIdOrgs[(int)$oldPrerequisite];

                            if ($newLearningObjectId !== $newIdReference) {
                                $newPrerequisites[] = $newLearningObjectId;
                            }
                        }
                    }
                    if (!empty($newPrerequisites)) {
                        $query = "UPDATE %lms_organization "
                            . 'SET prerequisites = "' . implode(",", $newPrerequisites) . '" '
                            . "WHERE idOrg = " . $newIdReference . " ";
                        $result = sql_query($query);
                    }
                }

                //--- copy forum data --------------------------------------------------

                $insertQueryList = [];
                $query = "SELECT * FROM %lms_forum WHERE idCourse = '" . $idCourseToDulicate . "' ";
                $result = sql_query($query);

                foreach ($result as $forum) {
                    $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($forum['title']) . "', '" . sql_escape_string($forum['description']) . "',
						'" . $forum['locked'] . "', '" . $forum['sequence'] . "', '" . $forum['emoticons'] . "')";
                }
                $menuDuplicated = true;
                if (!empty($insertQueryList)) {
                    $query = 'INSERT INTO %lms_forum
						(idCourse, title, description, locked, sequence, emoticons)
						VALUES ' . implode(',', $insertQueryList);
                    $menuDuplicated = sql_query($query);
                }

                //--- end forum --------------------------------------------------------

                //--- copy coursereports data ------------------------------------------

                //create a conversion table for tests and scoitems coursereports
                $organizationArray = [
                    'test' => [],
                    'scoitem' => [],
                ];
                $itemsArray = [
                    'test' => [],
                    'scoitem' => [],
                ];

                $query = "SELECT source_of, id_source
					FROM %lms_coursereport WHERE id_course = '" . $idCourseToDulicate . "'
					AND source_of IN ('test', 'scoitem')";
                $result = sql_query($query);

                foreach ($result as $row) {
                    switch ($row['source_of']) {
                        case 'scoitem':
                            $itemsArray['scoitem'][] = $row['id_source'];
                            break;
                        default:
                    }
                }

                if (!empty($itemsArray['scoitem'])) {
                    //retrieve idOrgs of scoitems' scormorgs
                    $oldIdOrganizationsArray = [];
                    $oldIdentifiersArray = [];
                    $query = "SELECT o.idOrg, o.idResource, s.idscorm_item, s.item_identifier
						FROM %lms_organization AS o
						JOIN %lms_scorm_items AS s
						ON (o.idResource = s.idscorm_organization)
						WHERE s.idscorm_item IN (" . implode(",", $itemsArray["scoitem"]) . ')
						AND o.objectType = "scormorg"';
                    $res = sql_query($query);

                    foreach ($res as $row) {
                        list($idOrg, $idResource, $idscorm_item, $item_identifier) = $row;

                        $oldIdOrganizationsArray[] = $idOrg;
                        $oldIdentifiersArray[$idOrg . '/' . $item_identifier] = $idscorm_item;
                    }
                    if (!empty($oldIdOrganizationsArray)) {
                        $newIdOrganizationsArray = [];
                        foreach ($oldIdOrganizationsArray as $idOrg) {
                            $newIdOrganizationsArray[] = $learningObjectsIdOrgs[$idOrg];
                        }
                        $query = "SELECT o.idOrg, o.idResource, s.idscorm_item, s.item_identifier
							FROM %lms_organization AS o
							JOIN %lms_scorm_items AS s
							ON (o.idResource = s.idscorm_organization)
							WHERE o.idOrg IN (" . implode(",", $newIdOrganizationsArray) . ')
							AND o.objectType = "scormorg"';
                        $res = sql_query($query);
                        $newToOld = array_flip($learningObjectsIdOrgs);
                        foreach ($res as $row) {
                            list($idOrg, $idResource, $idscorm_item, $item_identifier) = $row;

                            $_key = $newToOld[$idOrg] . '/' . $item_identifier;
                            if (array_key_exists($_key, $oldIdentifiersArray)) {
                                $_index = $oldIdentifiersArray[$_key];
                                $organizationArray['scoitem'][$_index] = $idscorm_item;
                            }
                        }
                    }
                }

                $insertQueryList = [];
                $query = "SELECT * FROM %lms_coursereport WHERE id_course = '" . $idCourseToDulicate . "' ";
                $result = sql_query($query);
                foreach ($result as $newOrg) {
                    $idSourceValue = 0;
                    switch ($newOrg['source_of']) {
                        case 'test':
                            $idSourceValue = !isset($learningObjects['test'][$newOrg['id_source']])
                                ? 0
                                : $learningObjects['test'][$newOrg['id_source']];

                            break;
                        case 'scoitem':
                            $idSourceValue = !isset($organizationArray['scoitem'][$newOrg['id_source']]) || $organizationArray['scoitem'][$newOrg['id_source']] == ''
                                ? 0
                                : $organizationArray['scoitem'][$newOrg['id_source']];

                            break;
                        default:
                    }

                    $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($newOrg['title']) . "', '" . $newOrg['max_score'] . "',
						'" . $newOrg['required_score'] . "', '" . $newOrg['weight'] . "', '" . $newOrg['show_to_user'] . "',
						'" . $newOrg['use_for_final'] . "', '" . $newOrg['sequence'] . "', '" . $newOrg['source_of'] . "',
						'" . $idSourceValue . "')";
                }

                $result_dupman = true;
                if (!empty($insertQueryList)) {
                    $query = 'INSERT INTO %lms_coursereport
						(id_course,title,max_score,required_score,weight,show_to_user,use_for_final,sequence,source_of,id_source)
						VALUES ' . implode(',', $insertQueryList);
                    $menuDuplicated = sql_query($query);
                }
                //--- end coursereports ------------------------------------------------

                //--- copy htmlfront data ----------------------------------------------

                $insertQueryList = [];
                $query = "SELECT * FROM %lms_htmlfront WHERE id_course = '" . $idCourseToDulicate . "' ";
                $result = sql_query($query);
                foreach ($result as $newOrg) {
                    $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($newOrg['textof']) . "')";
                }

                $menuDuplicated = true;
                if (!empty($insertQueryList)) {
                    $query = 'INSERT INTO %lms_htmlfront
						(id_course, textof)
						VALUES ' . implode(',', $insertQueryList);
                    $menuDuplicated = sql_query($query);
                }

                //--- end htmlfront ----------------------------------------------------
            }

            $duplicateAdvice = $this->request->get('advice', null);
            //Create the new course file
            if (!empty($duplicateAdvice)) {
                $query = 'SELECT * FROM %lms_advice WHERE idCourse = ' . (int)$idCourseToDulicate;
                $result = sql_query($query);

                if (sql_num_rows($result) > 0) {
                    $insertQueryList = [];

                    $arraySub = [];
                    $arrayReplace = [];

                    foreach ($learningObjectsIdOrgs as $oldObjId => $newObjId) {
                        $arraySub[] = 'id_org=' . $oldObjId;
                        $arrayReplace[] = 'id_org=' . $newObjId;
                        //convert direct links to LOs. TO DO: make sure you are changing only the correct link urls
                        $arraySub[] = 'id_item=' . $oldObjId;
                        $arrayReplace[] = 'id_item=' . $newObjId;
                    }

                    foreach ($result as $row) {
                        $newDescription = (!empty($learningObjectsIdOrgs)) ? str_replace($arraySub, $arrayReplace, $row['description']) : $row['description'];
                        $insertQueryList[] = '(' . (int)$newCourseId . ", '" . $row['posted'] . "', " . (int)$row['author'] . ", '" . $row['title'] . "', '" . $newDescription . "', " . (int)$row['important'] . ')';
                    }

                    if (!empty($insertQueryList)) {
                        $query = 'INSERT INTO %lms_advice
							(idCourse, posted, author, title, description, important)
							VALUES ' . implode(',', $insertQueryList);
                        sql_query($query);
                    }
                }
            }

            Events::trigger('lms.course.duplicated', ['id_source' => $idCourseToDulicate, 'id_course' => (int) $newCourseId, 'objects' => $learningObjectsIdOrgs]);

            require_once _lms_ . '/lib/lib.course.php';
            $newCourse = new Tangerine365Course($newCourseId);
            $copied = array_keys(array_filter([
                'Images' => !empty($duplicateImages),
                'Learning Objects' => !empty($learningObjectsIdOrgs),
                'Announcements' => !empty($duplicateAdvice),
            ]));
            \Tangerine365\lib\Audit\AuditLog::record('Course Duplication', [
                'summary' => 'Course duplicated',
                'event_type' => 'course.duplicated',
                'category' => 'course',
                'resource' => \Tangerine365\lib\Audit\AuditLog::course($newCourseId, $newCourse->getAllInfo() ?: []),
                'related' => [\Tangerine365\lib\Audit\AuditLog::resource('course', $idCourseToDulicate, $sourceCourseInfo['name'] ?? null, ['label' => 'Source Course', 'code' => $sourceCourseInfo['code'] ?? ''])],
                'related_label' => 'Duplicated From',
                'context' => ['Copied Content' => $copied ? implode(', ', $copied) : 'Course settings only'],
            ]);

            ob_clean();
            echo $this->json->encode(['success' => true]);
        }
    }

    public function certificate()
    {
        $perm_assign = checkPerm('assign', true, 'certificate', 'lms');

        if (!$perm_assign && !$this->permissions['mod']) {
            $this->render('invalid', [
                'message' => $this->_getErrorMessage('no permission'),
                'back_url' => 'index.php?r=' . $this->base_link_course . '/show',
            ]);

            return;
        }

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=' . $this->base_link_course . '/show');
        }

        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
        $cert = new Certificate();

        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);

        if (isset($_POST['assign'])) {
            $point_required = Tangerine365\lib\Get::req('point_required', DOTY_INT, 0);

            // , $list_of_assign_obj, $list_of_who

            $old_assign = [];
            foreach ((array) $cert->getCourseCertificate($id_course) as $id_cert => $assign_info) {
                $old_assign['certificate_' . $id_cert] = (int) ($assign_info['available_for_status'] ?? 0);
            }
            $new_assign = [];
            $assign_labels = [];
            foreach ((array) $cert->getCertificateList() as $id_cert => $cert_row) {
                $assign_labels['certificate_' . $id_cert] = 'Certificate: ' . $cert_row[CERT_NAME];
                $old_assign += ['certificate_' . $id_cert => 0];
                $new_assign['certificate_' . $id_cert] = (int) ($_POST['certificate_assign'][$id_cert] ?? 0);
            }
            $assign_ok = $cert->updateCertificateCourseAssign($id_course, $_POST['certificate_assign'], $_POST['certificate_ex_assign'], $point_required, $_POST['certificate_assign_minutes']);
            $assign_status_values = [0 => 'Not assigned', AVS_ASSIGN_FOR_ALL_STATUS => 'Assigned for all statuses', AVS_ASSIGN_FOR_STATUS_INCOURSE => 'Assigned when in course', AVS_ASSIGN_FOR_STATUS_COMPLETED => 'Assigned when completed'];
            \Tangerine365\lib\Audit\AuditLog::record('Course Certificate Assignment Edit', [
                'summary' => $assign_ok ? 'Certificates assigned to the course updated' : 'Certificates assigned to the course updated (operation failed)',
                'event_type' => 'course.certificate_updated',
                'category' => 'certificate',
                'result' => $assign_ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, $this->model->getInfo($id_course) ?: []),
                'changes' => \Tangerine365\lib\Audit\AuditLog::diff($old_assign, $new_assign, [
                    'labels' => $assign_labels,
                    'values' => array_fill_keys(array_keys($new_assign), $assign_status_values),
                ]),
            ]);
            if (!$assign_ok) {
                Util::jump_to('index.php?r=' . $this->base_link_course . '/show&err=_up_cert_err');
            } else {
                Util::jump_to('index.php?r=' . $this->base_link_course . '/show&res=_up_cert_ok');
            }
        } else {
            require_once _base_ . '/lib/lib.table.php';

            $all_languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLanguages(true);
            $languages = [];
            foreach ($all_languages as $k => $v) {
                $languages[$v['code']] = $v['description'];
            }

            $query = "SELECT code, name, course_type"
                . " FROM %lms_course WHERE idCourse = '" . $id_course . "'";
            $course = sql_fetch_array(sql_query($query));

            $tb = new Table(false, Lang::t('_TITLE_CERTIFICATE_TO_COURSE', 'course'), Lang::t('_TITLE_CERTIFICATE_TO_COURSE', 'course'));

            $certificate_list = $cert->getCertificateList();
            $course_cert = $cert->getCourseCertificate($id_course);
            $course_ex_cert = $cert->getCourseExCertificate($id_course);
            $released = $cert->numOfcertificateReleasedForCourse($id_course);
            $point_required = $cert->getPointRequiredForCourse($id_course);

            $possible_status = [
                AVS_NOT_ASSIGNED => Lang::t('_NOT_ASSIGNED', 'course'),
                AVS_ASSIGN_FOR_ALL_STATUS => Lang::t('_ASSIGN_FOR_ALL_STATUS', 'course'),
                AVS_ASSIGN_FOR_STATUS_INCOURSE => Lang::t('_ASSIGN_FOR_STATUS_INCOURSE', 'course'),
                AVS_ASSIGN_FOR_STATUS_COMPLETED => Lang::t('_ASSIGN_FOR_STATUS_COMPLETED', 'course'),
            ];

            $type_h = ['nowrap', 'nowrap', '', '', 'image'];
            $cont_h = [
                Lang::t('_TITLE', 'course'),
                Lang::t('_CERTIFICATE_LANGUAGE', 'course'),
                Lang::t('_CERTIFICATE_ASSIGN_STATUS', 'course'),
                //Lang::t('_CERTIFICATE_EX_ASSIGN_STATUS', 'course'),
                Lang::t('_CERTIFICATE_RELEASED', 'course'),
            ];
            $tb->setColsStyle($type_h);
            $tb->addHead($cont_h);

            $view_cert = false;
            if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
                if (checkPerm('view', true, 'certificate', 'lms')) {
                    $view_cert = true;
                }
            } else {
                $view_cert = true;
            }

            foreach ($certificate_list as $id_cert => $cert) {
                $cont = [];
                $cont[] = '<label for="certificate_assign_' . $id_cert . '">' . $cert[CERT_NAME] . '</label>';
                $cont[] = (isset($languages[$cert[CERT_LANG]]) ? $languages[$cert[CERT_LANG]] : $cert[CERT_LANG]); //lang description?
                $cont[] = Form::getInputDropdown(
                        'dropdown_nowh',
                        'certificate_assign_' . $id_cert,
                        'certificate_assign[' . $id_cert . ']',
                        $possible_status,
                        (isset($course_cert[$id_cert]['available_for_status']) ? $course_cert[$id_cert]['available_for_status'] : 0),
                        ''
                    )
                    . '<br/>'
                    . Lang::t('_ASSIGN_FOR_AT_LEAST_MINUTES', 'course') . ' '
                    . Form::getInputTextfield(
                        'dropdown_nowh number',
                        'certificate_assign_minutes_' . $id_cert,
                        'certificate_assign_minutes[' . $id_cert . ']',
                        array_key_exists($id_cert, $course_cert) ? $course_cert[$id_cert]['minutes_required'] : 0,
                        '',
                        6,
                        'style="width: 40px; text-align: right;"'
                    );
                /*$cont[] = Form::getInputDropdown('dropdown_nowh',
                            'certificate_ex_assign_' . $id_cert,
                            'certificate_ex_assign[' . $id_cert . ']',
                            $possible_status,
                            (isset($course_ex_cert[$id_cert]) ? $course_ex_cert[$id_cert] : 0),
                            '');*/
                $cont[] = (isset($course_cert[$id_cert]) && $course_cert[$id_cert] != 0 && $view_cert ? '<a href="index.php?r=alms/course/list_certificate&amp;id_certificate=' . $id_cert . '&amp;id_course=' . $id_course . '&amp;from=course&amp;of_platform=lms"><b><u>' : '') . (isset($released[$id_cert]) ? $released[$id_cert] : '0') . (isset($course_cert[$id_cert]) && $course_cert[$id_cert] != 0 ? '</b></u></a>' : '');

                $tb->addBody($cont);
            }

            $course_info = $this->model->getInfo($id_course);
            $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

            $this->render(
                'certificate',
                [
                    'id_course' => $id_course,
                    'tb' => $tb,
                    'point_required' => $point_required,
                    'base_link_course' => $this->base_link_course,
                    'course_name' => $course_name,
                ]
            );
        }
    }

    /**
     * Replace the course's menu with a copy of the custom menu $id_custom: the old menu and its roles are removed
     * first, so the course never ends up with two menus. Used by Assign menu and by Edit course.
     */
    private function replaceCourseMenu(int $id_course, int $id_custom, string $source): bool
    {
        require_once _lms_ . '/lib/lib.manmenu.php';
        require_once _lms_ . '/lib/lib.course.php';

        $menus = getAllCustom();
        $old_custom = (int) getAssociatedCustom($id_course);
        $menuLabel = static fn (int $id) => $id > 0 ? ($menus[$id] ?? 'Menu') . ' (#' . $id . ')' : 'No menu recorded';

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $course_man = new Man_Course();

        $levels = &$course_man->getCourseIdstGroupLevel($id_course);
        if (empty($levels) || implode('', $levels) == '') {
            $levels = Tangerine365Course::createCourseLevel($id_course);
        }

        $course_man->removeCourseRole($id_course);
        $course_man->removeCourseMenu($id_course);
        $course_idst = &$course_man->getCourseIdstGroupLevel($id_course);

        $result = createCourseMenuFromCustom($id_custom, $id_course, $course_idst);
        \Tangerine365\lib\Audit\AuditLog::record('Course Menu Edit', [
            'summary' => 'Course menu changed from ' . $menuLabel($old_custom) . ' to ' . $menuLabel($id_custom) . ($result ? '' : ' (operation failed)'),
            'event_type' => 'course.menu_updated',
            'category' => 'course',
            'result' => $result ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, $this->model->getInfo($id_course) ?: []),
            'changes' => ['id_menucustom' => ['label' => 'Course menu', 'old' => $menuLabel($old_custom), 'new' => $menuLabel($id_custom)]],
            'context' => ['Changed from' => $source],
        ]);

        if ($this->session->get('idCourse') == $id_course) {
            $query = "SELECT module.idModule, main.idMain
							FROM %lms_menucourse_main AS main
          JOIN %lms_menucourse_under AS un ON main.idMain = un.idMain
          JOIN " . $GLOBALS["prefix_lms"] . "_module AS module ON un.idModule = module.idModule
							WHERE main.idCourse = '" . (int)$id_course . "'
							AND un.idCourse = '" . (int)$id_course . "'
							ORDER BY main.sequence, un.sequence
							LIMIT 1";

            list($id_module, $id_main) = sql_fetch_row(sql_query($query));

            $this->session->set('current_main_menu', $id_main);
            $this->session->set('sel_module_id', $id_module);
            $this->session->save();

            //loading related ST
            \Tangerine365\lib\Tangerine365User::getCurrentUser()->loadUserSectionST('/lms/course/public/');
            \Tangerine365\lib\Tangerine365User::getCurrentUser()->saveInSession();
        }

        return (bool) $result;
    }

    public function menu()
    {
        if (!$this->permissions['mod']) {
            $this->render('invalid', [
                'message' => $this->_getErrorMessage('no permission'),
                'back_url' => 'index.php?r=' . $this->base_link_course . '/show',
            ]);

            return;
        }

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=' . $this->base_link_course . '/show');
        }
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);

        if (isset($_POST['assign'])) {
            $id_custom = Tangerine365\lib\Get::req('selected_menu', DOTY_INT, 0);
            $result = $this->replaceCourseMenu($id_course, $id_custom, 'Assign menu');

            if ($result) {
                Util::jump_to('index.php?r=' . $this->base_link_course . '/show&res=_up_menu_ok');
            }

            Util::jump_to('index.php?r=' . $this->base_link_course . '/show&res=_up_menu_err');
        } else {
            require_once _lms_ . '/lib/lib.manmenu.php';
            $menu_custom = getAllCustom();
            $sel_custom = getAssociatedCustom($id_course);

            $course_info = $this->model->getInfo($id_course);
            $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

            $this->render('menu', [
                'menu_custom' => $menu_custom,
                'sel_custom' => $sel_custom,
                'id_course' => $id_course,
                'base_link_course' => $this->base_link_course,
                'course_name' => $course_name,
            ]);
        }
    }

    public function newcourse()
    {
        if (!$this->permissions['add']) {
            $this->render('invalid', [
                'message' => $this->_getMessage('no permission'),
                'back_url' => 'index.php?r=' . $this->base_link_course . '/show',
            ]);

            return;
        }
        if (isset($_GET['err'])) {
            UIFeedback::error('Course code already exists');
        }
        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=' . $this->base_link_course . '/show');
        }

        if (isset($_POST['save'])) {
            $url = 'index.php?r=' . $this->base_link_course . '/show';

            if (($inputError = $this->courseInputError($_POST)) !== null) {
                Notification::error($inputError, 'Validation Error');
                Util::jump_to('index.php?r=' . $this->base_link_course . '/newcourse');
            }

            if (!empty($_POST['course_code'])) {
                $_POST['course_code'] = sanitizeData($_POST['course_code']);
            }

            if (!empty($_POST['course_name'])) {
                $_POST['course_name'] = sanitizeData($_POST['course_name']);
            }
            $course_code = $_POST['course_code'] ?? '';
            $idCategory = sanitizeData($_POST['idCategory']);
            if (!empty($course_code) && $idCategory >= 0) {
                $exists = $this->model->courseCodeExists($course_code, $idCategory);
                if ($exists) {
                    Util::jump_to('index.php?r=' . $this->base_link_course . '/newcourse&err=code_exist');
                }
            }

            //resolve course type
            if ($_POST['course_type'] == 'edition') {
                $_POST['course_type'] = 'elearning';
                $_POST['course_edition'] = 1;
            } else {
                $_POST['course_edition'] = 0;
            }

            $result = $this->model->insCourse($_POST);
            foreach ($result as $key => $value) {
                $url .= '&' . $key . '=' . $value;
            }
            Util::jump_to($url);
        } else {
            $this->coursemask();
        }
    }

    /** First disallowed-character error in the plain course fields; the rich text description is not checked. */
    protected function courseInputError(array $data): ?string
    {
        $fields = [
            'course_code' => [Lang::t('_CODE', 'course'), 'code'],
            'course_name' => [Lang::t('_COURSE_NAME', 'course'), 'label'],
            'course_box_descr' => [Lang::t('_COURSE_BOX_DESCRIPTION', 'course'), 'plain_text'],
        ];
        foreach ($fields as $field => [$label, $kind]) {
            if (!Validator::isValidField($data[$field] ?? '', $kind)) {
                return Validator::fieldError(strip_tags($label), $kind, $data[$field] ?? '');
            }
        }

        // a tenant site only files courses under its own categories (the picker lists only those)
        if (isCloudInstance() && isTenantInstance() && !isTenantAccessible('%lms_category', 'idCategory', $data['idCategory'] ?? 0)) {
            return Lang::t('_CATEGORY_SELECTED', 'course') . ': this category is not available.';
        }

        // the files are optional, but one that was picked must be acceptable
        $files = ['course_logo' => Lang::t('_COURSE_LOGO', 'course'), 'course_demo' => Lang::t('_COURSE_DEMO', 'course')];
        foreach ($files as $field => $label) {
            $file = $_FILES[$field] ?? null;
            if ($file === null || $file['error'] == UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $label = strip_tags($label);
            if ($file['error'] != UPLOAD_ERR_OK) {
                return "$label: the file could not be uploaded.";
            }
            $rejection = Validator::strictUploadRejection($file['tmp_name'], $file['name']);
            $allowed = CourseAlms::UPLOAD_EXTENSIONS[$field];
            if ($rejection === null && !Validator::validateFileExtension(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), $allowed)) {
                $rejection = 'Accepted formats: ' . strtoupper(implode(', ', $allowed));
            }
            if ($rejection !== null) {
                return "$label: $rejection.";
            }
        }

        return null;
    }

    public function modcourse()
    {
        if (!$this->permissions['mod']) {
            $this->render('invalid', [
                'message' => $this->_getErrorMessage('no permission'),
                'back_url' => 'index.php?r=' . $this->base_link_course . '/show',
            ]);

            return;
        }

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=' . $this->base_link_course . '/show');
        }

        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);

        if (isset($_POST['save'])) {
            if (($inputError = $this->courseInputError($_POST)) !== null) {
                Notification::error($inputError, 'Validation Error');
                Util::jump_to('index.php?r=' . $this->base_link_course . '/modcourse&id_course=' . $id_course);
            }

            //resolve course type
            if ($_POST['course_type'] == 'edition') {
                $_POST['course_type'] = 'elearning';
                $_POST['course_edition'] = 1;
            } else {
                $_POST['course_edition'] = 0;
            }

            if (!empty($_POST['course_code'])) {
                $_POST['course_code'] = sanitizeData($_POST['course_code']);
            }

            if (!empty($_POST['course_name'])) {
                $_POST['course_name'] = sanitizeData($_POST['course_name']);
            }

            $result = $this->model->upCourse($id_course, $_POST);

            // the menu is replaced only when another one was chosen (0 = keep the current menu), so saving
            // the course again never adds a second menu or resets one edited for this course
            require_once _lms_ . '/lib/lib.manmenu.php';
            $id_custom = (int) ($_POST['selected_menu'] ?? 0);
            if ($id_custom > 0 && isset(getAllCustom()[$id_custom]) && $id_custom !== (int) getAssociatedCustom($id_course)) {
                $this->replaceCourseMenu($id_course, $id_custom, 'Edit course');
            }

            $url = 'index.php?r=' . $this->base_link_course . '/show';
            foreach ($result as $key => $value) {
                $url .= '&' . $key . '=' . $value;
            }
            Util::jump_to($url);
        } else {
            $this->coursemask($id_course);
        }
    }

    public function delcourse()
    {
        if (!$this->permissions['del']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        if (Tangerine365\lib\Get::cfg('demo_mode')) {
            exit('Cannot del course during demo mode.');
        }

        if (isset($_GET['confirm'])) {
            $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);

            $op_res = $this->model->delCourse($id_course);
            // a default course's tenant copies (linked by source_course_id): kept, removed after a notice, or removed now
            if ($op_res) {
                $this->applyTenantCopyChoice($id_course, 'deleted');
            }
            if ($op_res && $this->session->has('idCourse') && $this->session->get('idCourse') == $id_course) {
                $this->session->remove('idCourse');
                $this->session->save();
            }
            $res = ['success' => $op_res];

            echo $this->json->encode($res);
        }
    }

    /**
     * One action (delete, copy, default_set, default_remove) on the courses ticked in the course list.
     * Each course is first checked against what the list shows this administrator (their tenant, their assigned
     * courses), then goes through the single-course handler, so permissions, the choice for the tenants' copies and
     * the audit log are the same as for one course.
     */
    public function bulkcourse()
    {
        $handlers = ['delete' => 'delcourse', 'copy' => 'dupcourse', 'default_set' => 'updateDefaultCourse', 'default_remove' => 'updateDefaultCourse'];
        $done = ['delete' => 'deleted', 'copy' => 'copied', 'default_set' => 'set as default', 'default_remove' => 'removed from the default courses'];
        $action = Tangerine365\lib\Get::req('bulk_action', DOTY_STRING, '');
        $ids = array_unique(array_filter(array_map('intval', explode(',', Tangerine365\lib\Get::req('ids', DOTY_STRING, '')))));

        if (!isset($handlers[$action]) || !$ids || ($action === 'delete' && Tangerine365\lib\Get::cfg('demo_mode'))) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getMessage('no permission')]);

            return;
        }

        // what the single-course handlers read from the request
        $_GET['confirm'] = $_POST['confirm'] = 1;
        $_POST['action'] = $action === 'default_set' ? 'set' : 'remove';
        unset($_POST['id_course']);
        $tenant_id = self::tenantFilter($this->session->get('course_filter')['tenant_id'] ?? null);
        set_time_limit(0);

        $ok = 0;
        foreach ($ids as $id) {
            // ponytail: one count query per course; a single IN (...) query if selections grow into the thousands
            if (!$this->model->getCourseNumber(['idCourse' => $id, 'tenant_id' => $tenant_id])) {
                continue;
            }
            $_GET['id_course'] = $_POST['courseId'] = $id;
            if ($action === 'copy' && $this->request->get('lo')) {
                // every learning object of the course: what the single-course dialog ticks by default
                $lo_list = [];
                foreach (sql_query('SELECT idOrg FROM %lms_organization WHERE idCourse = ' . $id) as $lo) {
                    $lo_list[] = $lo['idOrg'];
                }
                $this->request->request->set('lo_list', $lo_list);
            }
            ob_start();
            $this->{$handlers[$action]}();
            $res = json_decode((string) ob_get_clean(), true);
            $ok += !empty($res['success']) ? 1 : 0;
        }

        $failed = count($ids) - $ok;
        echo $this->json->encode([
            'success' => $ok > 0,
            'message' => $ok . ' course(s) ' . $done[$action] . ($failed ? ', ' . $failed . ' could not be ' . $done[$action] : '') . '.',
        ]);
    }

    public function coursemask($id_course = false)
    {
        $perm_requested = $id_course ? 'mod' : 'add';
        if (!$this->permissions[$perm_requested]) {
            $this->render('invalid', [
                'message' => $this->_getErrorMessage('no permission'),
                'back_url' => 'index.php?r=' . $this->base_link_course . '/show',
            ]);

            return;
        }

        YuiLib::load();

        require_once _lms_ . '/lib/lib.levels.php';
        require_once _lms_ . '/admin/models/LabelAlms.php';
        $levels = CourseLevel::getTranslatedLevels();
        $label_model = new LabelAlms();

        $array_lang = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        $array_lang[] = 'none';

        //status of course -----------------------------------------------------
        $status = [
            CST_PREPARATION => Lang::t('_CST_PREPARATION', 'course'),
            CST_AVAILABLE => Lang::t('_CST_AVAILABLE', 'course'),
            CST_EFFECTIVE => Lang::t('_CST_CONFIRMED', 'course'),
            CST_CONCLUDED => Lang::t('_CST_CONCLUDED', 'course'),
            CST_CANCELLED => Lang::t('_CST_CANCELLED', 'course'),
        ];
        //difficult ------------------------------------------------------------
        $difficult_lang = [
            'veryeasy' => Lang::t('_DIFFICULT_VERYEASY', 'course'),
            'easy' => Lang::t('_DIFFICULT_EASY', 'course'),
            'medium' => Lang::t('_DIFFICULT_MEDIUM', 'course'),
            'difficult' => Lang::t('_DIFFICULT_DIFFICULT', 'course'),
            'verydifficult' => Lang::t('_DIFFICULT_VERYDIFFICULT', 'course'),
        ];
        //type of course -------------------------------------------------------
        $course_type = [
            'classroom' => Lang::t('_CLASSROOM', 'course'),
            'elearning' => Lang::t('_COURSE_TYPE_ELEARNING', 'course'),
            'edition' => Lang::t('_COURSE_TYPE_EDITION', 'course'),
        ];

        $show_who_online = [
            0 => Lang::t('_DONT_SHOW', 'course'),
            _SHOW_COUNT => Lang::t('_SHOW_COUNT', 'course'),
            _SHOW_INSTMSG => Lang::t('_SHOW_INSTMSG', 'course'),
        ];

        $hours = [
            '-1' => '- -', '0' => '00', '01', '02', '03', '04', '05', '06', '07', '08', '09',
            '10', '11', '12', '13', '14', '15', '16', '17', '18', '19',
            '20', '21', '22', '23',
        ];
        $quarter = ['-1' => '- -', '00' => '00', '15' => '15', '30' => '30', '45' => '45'];

        $params = [
            'id_course' => $id_course,
            'levels' => $levels,
            'array_lang' => $array_lang,
            'label_model' => $label_model,
            'status' => $status,
            'difficult_lang' => $difficult_lang,
            'course_type' => $course_type,
            'show_who_online' => $show_who_online,
            'hours' => $hours,
            'quarter' => $quarter,
            'model' => $this->model,
        ];

        require_once _lms_ . '/lib/lib.manmenu.php';
        $menu_custom = getAllCustom();
        if ($id_course === false) {
            list($sel_custom) = current($menu_custom);
            reset($menu_custom);
        } else {
            $sel_custom = (int) getAssociatedCustom($id_course);
            if (!isset($menu_custom[$sel_custom])) {
                // the course's menu isn't one of the custom menus (older course): saving keeps it unless another is chosen
                $menu_custom = [0 => 'Keep the current menu'] + $menu_custom;
                $sel_custom = 0;
            }
        }
        $params['menu_custom'] = $menu_custom;
        $params['sel_custom'] = $sel_custom;

        if ($id_course === false) {
            $params['name_category'] = $this->model->getCategoryName($this->_getSessionTreeData('id_category', 0));
        }

        $params['course'] = $this->model->getCourseModDetails($id_course);

        //resolve edition flag into type
        if ($params['course']['course_edition'] == 1) {
            $params['course']['course_type'] = 'edition';
        }

        if ($id_course == false) {
            $params['has_editions_or_classrooms'] = false;
        } else {
            $params['has_editions_or_classrooms'] = $this->model->hasEditionsOrClassrooms($id_course);
        }

        if ($params['course']['hour_begin'] != '-1') {
            $hb_sel = (int)substr($params['course']['hour_begin'], 0, 2);
            $qb_sel = substr($params['course']['hour_begin'], 3, 2);
        } else {
            $hb_sel = $qb_sel = '-1';
        }
        if ($params['course']['hour_end'] != '-1') {
            $he_sel = (int)substr($params['course']['hour_end'], 0, 2);
            $qe_sel = substr($params['course']['hour_end'], 3, 2);
        } else {
            $he_sel = $qe_sel = '-1';
        }
        $params['hb_sel'] = $hb_sel;
        $params['qb_sel'] = $qb_sel;
        $params['he_sel'] = $he_sel;
        $params['qe_sel'] = $qe_sel;
        $params['base_link_course'] = $this->base_link_course;

        $params['use_unsubscribe_date_limit'] = (bool)($params['course']['unsubscribe_date_limit'] != '');
        $params['unsubscribe_date_limit'] = $params['course']['unsubscribe_date_limit'] != '' && !$params['course']['unsubscribe_date_limit']
            ? Format::dbToPicker($params['course']['unsubscribe_date_limit'], 'date')
            : '';

        $subsModel = new SubscriptionAlms($id_course, ($params['course']['course_edition'] > 0 ?? false), $params['has_editions_or_classrooms'] ?? false);

        $params['subscribed'] = false;
        //check if user is already subscribed
        if ($subsModel->isUserSubscribed(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
            $params['subscribed'] = true;
        }

        $this->render('maskcourse', $params);
    }

    public function list_certificate()
    {
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
        $id_certificate = Tangerine365\lib\Get::req('id_certificate', DOTY_INT, 0);
        $from = Tangerine365\lib\Get::req('from');
        $op = Tangerine365\lib\Get::req('op');

        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/fabric.min.js', true, true, 'text/javascript', 'defer');
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/jspdf.umd.min.js', true, true, 'text/javascript', 'defer');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate_storage.php');
        CertificateStorage::addScript();
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/jszip.min.js', true, true, 'text/javascript', 'defer');
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/FileSaver.min.js', true, true, 'text/javascript', 'defer');

        require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.field.php');
        $fman = new FieldList();
        $custom_field_array = $fman->getFlatAllFields();

        $data_certificate = $this->model->getListTototalUserCertificate($id_course, $id_certificate, $custom_field_array);
        // pushing empty element at the top of array
        foreach ($data_certificate as $key => $value) {
            array_unshift($data_certificate[$key], '');
        }

        $course_info = $this->model->getCourseModDetails($id_course);
        $this->render(
            'list_certificate',
            [
                'id_course' => $id_course,
                'id_certificate' => $id_certificate,
                'course_type' => $course_info['course_type'],
                'course_name' => $course_info['name'],
                'from' => $from,
                'data_certificate' => $data_certificate,
                'custom_fields' => $custom_field_array,
                'op' => $op,
            ]
        );
    }

    /** The choice posted with tenant_action (keep, notice, now) and notice_days for the tenants' copies of a base course. */
    private function applyTenantCopyChoice(int $idCourse, string $why): void
    {
        require_once _lms_ . '/lib/lib.tenantcourseremoval.php';
        TenantCourseRemoval::apply(
            $idCourse,
            Tangerine365\lib\Get::req('tenant_action', DOTY_STRING, 'keep'),
            Tangerine365\lib\Get::req('notice_days', DOTY_INT, TenantCourseRemoval::DEFAULT_NOTICE_DAYS),
            $why
        );
    }

    /** The course list's tenant filter: only the base Super Administrator picks a tenant; everyone else stays in their own. */
    private static function tenantFilter($tenantId)
    {
        return isBaseSuperAdmin() ? $tenantId : null;
    }

    public function updateDefaultCourse()
    {
        // default courses are copied to every new tenant: the base Super Administrator only
        if (!$this->permissions['mod'] || !$this->permissions['add'] || !isBaseSuperAdmin()) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);
            return;
        }

        $courseId = Tangerine365\lib\Get::req('courseId', DOTY_INT);
        $action = Tangerine365\lib\Get::req('action', DOTY_STRING);
        $applyToExistingTenants = Tangerine365\lib\Get::req('applyToExistingTenants', DOTY_INT, 0);

        $op_res = $this->model->updateDefaultCourse($courseId, $action, $applyToExistingTenants);
        if ($op_res && $action !== 'set') {
            $this->applyTenantCopyChoice($courseId, 'undefault');
        }
        \Tangerine365\lib\Audit\AuditLog::record('Default Course Update', [
            'summary' => $action === 'set' ? 'Course set as default course' : 'Course removed from default courses',
            'event_type' => 'course.default_updated',
            'category' => 'course',
            'result' => $op_res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::course($courseId, $this->model->getInfo($courseId) ?: []),
            'context' => ['Applied to existing tenants' => $applyToExistingTenants ? 'Yes' : ''],
        ]);
        $res = ['success' => $op_res, 'course_id' => $courseId, 'action' => $action];

        echo $this->json->encode($res);
    }
}
