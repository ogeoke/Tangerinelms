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

require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.upload.php');

/**
 * Class DashboardsettingsAdmController.
 */
class DashboardsettingsAdmController extends AdmController
{
    /** @var DashboardsettingsAdm */
    protected $model;

    /** @var Services_JSON */
    protected $json;

    /** @var array */
    protected $permissions;

    /*
     * initialize the class
     */
    public function init()
    {
        parent::init();
        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->model = new DashboardsettingsAdm();

//        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/tinymce.min.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js?v=' . filemtime(_base_ . '/addons/tiny_mce/forma.js'), true, true);

        $this->permissions = [
            'view' => checkPerm('view', true, 'dashboard', 'framework'),
            'view_user' => checkPerm('view', true, 'usermanagement', 'framework'),
            'add_user' => checkPerm('add', true, 'usermanagement', 'framework') && !is1Gov(), // 1Gov: accounts come from 1Gov SSO, never created or imported here
            'mod_user' => checkPerm('mod', true, 'usermanagement', 'framework'),
            'del_user' => checkPerm('del', true, 'usermanagement', 'framework'),
            'view_course' => checkPerm('view', true, 'course', 'lms'),
            'add_course' => checkPerm('add', true, 'course', 'lms'),
            'mod_course' => checkPerm('mod', true, 'course', 'lms'),
            'del_course' => checkPerm('del', true, 'course', 'lms'),
            'view_communications' => checkPerm('view', true, 'communication', 'lms') && !is1GovDisabledModule('communication'),
            'add_communications' => checkPerm('add', true, 'communication', 'lms') && !is1GovDisabledModule('communication'),
            'view_games' => checkPerm('view', true, 'games', 'lms'),
            'add_games' => checkPerm('add', true, 'games', 'lms'),
            'subscribe' => checkPerm('subscribe', true, 'course', 'lms'),
        ];
    }

    //----------------------------------------------------------------------------

    public function show()
    {
        require_once Tangerine365\lib\Get::rel_path('lib') . '/formatable/formatable.php';
        Util::get_css(Tangerine365\lib\Get::rel_path('lib') . '/formatable/formatable.css', true, true);

        $data = [
            'ajaxUrl' => [
                'save' => 'ajax.adm_server.php?r=adm/dashboardsettings/save',
                'saveLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/saveLayout',
                'editInlineLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/editInlineLayout',
                'delLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/delLayout',
                'defaultLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/defaultLayout',
                'uploadFile' => 'ajax.adm_server.php?r=adm/dashboardsettings/uploadFile',
                'getLayouts' => 'ajax.adm_server.php?r=adm/dashboardsettings/getLayouts',
                'getBlockType' => 'ajax.adm_server.php?r=adm/dashboardsettings/getBlockTypeForm',
            ],
            'showUrl' => './index.php?r=adm/dashboardsettings/show',
            'editUrl' => './index.php?r=adm/dashboardsettings/edit',
            'permissionUrl' => './index.php?r=adm/userselector/show',
            'cloneUrl' => './index.php?r=adm/dashboardsettings/clone',
            'templatePath' => getPathTemplate(),
        ];

        // the old view of the list stays available: index.php?r=adm/dashboardsettings/show&legacy=1
        $this->render(Tangerine365\lib\Get::req('legacy', DOTY_INT, 0) ? 'show_old' : 'show', $data);
    }

    public function edit()
    {
        $dashboardId = Tangerine365\lib\Get::req('dashboard', DOTY_INT, false);
        $dashboard = $this->model->getLayout($dashboardId);

        $data = [
            'ajaxUrl' => [
                'save' => 'ajax.adm_server.php?r=adm/dashboardsettings/save',
                'saveLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/saveLayout',
                'cloneLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/cloneLayout',
                'editInlineLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/editInlineLayout',
                'delLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/delLayout',
                'defaultLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/defaultLayout',
                'uploadFile' => 'ajax.adm_server.php?r=adm/dashboardsettings/uploadFile',
                'getLayouts' => 'ajax.adm_server.php?r=adm/dashboardsettings/getLayouts',
                'getBlockType' => 'ajax.adm_server.php?r=adm/dashboardsettings/getBlockTypeForm',
            ],
            'showUrl' => './index.php?r=adm/dashboardsettings/show',
            'installedBlocks' => $this->model->getInstalledBlocksCommonViewData(),
            'enabledBlocks' => $this->model->getEnabledBlocksCommonViewData($dashboardId),
            'templatePath' => getPathTemplate(),
            'dashboard' => $dashboard,
            'dashboardId' => $dashboardId,
        ];

        // block textareas are rich text editors; DashboardBlockForm::validate keeps the text fields plain
        Validator::allowMarkup('settings[][settings][*]');
        // the old view of the page stays available: index.php?r=adm/dashboardsettings/edit&dashboard=ID&legacy=1
        $this->render(Tangerine365\lib\Get::req('legacy', DOTY_INT, 0) ? 'edit_old' : 'edit', $data);
    }

    // add permission to layout
    public function permission()
    {
        $dashboardId = Tangerine365\lib\Get::req('dashboard', DOTY_INT, false);

        require_once _base_ . '/lib/lib.userselector.php';
        require_once _base_ . '/lib/lib.form.php';

        $man_ma = new Man_MiddleArea();
        $acl_manager = new Tangerine365ACLManager();
        $user_select = new UserSelector();

        // tab of user selector
        $user_select->show_user_selector = true;
        $user_select->show_group_selector = true;
        $user_select->show_orgchart_selector = true;
        $user_select->show_orgchart_simple_selector = false;
        $user_select->show_fncrole_selector = true;
        $user_select->multi_choice = true;

        $selected = $this->model->getObjIdstList($dashboardId);

        if (is_array($selected)) {
            $user_select->resetSelection($selected);
        }

        // cancell
        if (isset($_POST['cancelselector'])) {
            Util::jump_to('index.php?r=adm/dashboardsettings/show');
        }

        // save
        if (isset($_POST['okselector'])) {
            $selected = $user_select->getSelection($_POST);

            $re = $this->model->setObjIdstList($dashboardId, $selected);

            Util::jump_to('index.php?r=adm/dashboardsettings/show&result=' . ($re ? 'ok' : 'err'));
        }

        // add field hidden id_dashboard
        $user_select->addFormInfo(Form::getHidden('dashboard', 'dashboard', $dashboardId));

        // view selector user
        $user_select->loadSelector(
            'index.php?r=adm/dashboardsettings/permission',
            Lang::t('_VIEW_PERMISSION', 'standard'),
            false,
            true
        );
    }

    public function clone()
    {
        $dashboardId = Tangerine365\lib\Get::req('dashboard', DOTY_INT, false);
        $dashboard = array_shift($this->model->getLayout($dashboardId));


        $data = [
            'ajaxUrl' => [
                'cloneLayout' => 'ajax.adm_server.php?r=adm/dashboardsettings/cloneLayout',
            ],
            'dashboard' => [
                'id' => $dashboard->getId(),
                'name' => $dashboard->getName(),
                'caption' => $dashboard->getCaption(),

            ],
            'dashboardId' => $dashboardId,
        ];

        $res = [
            'data' => $data,
        ];

        echo $this->json->encode($res);
        exit;
    }

    public function getLayouts()
    {
        $selectedDashboardId = $this->request->query->has('dashboard') ? (int) $this->request->query->get('dashboard') : (int) $this->model->getDefaultLayout();
        $search = $this->request->query->has('search') ? $this->request->query->get('search') : false;
        $layouts = $this->model->getLayouts();
        $res = [];


        if ($search && !empty($search['value'])) {
            $layouts = array_filter($layouts, function ($layout) use ($search) {
                return strpos($layout->getName(), $search['value']) || strpos($layout->getCaption(), $search['value']);
            });
        }

        //$layouts = array_map($layouts, function($layout) use ($selectedDashboardId) {
       //    $layout->selected = false;
       //    if((int) $item->id === $selectedDashboardId) {
       //        $layout->selected = true;
       //    }
       //    return $layout;
        //});


        $response = [
            'data' => $layouts,
            'recordsFiltered' => count($layouts),
            'recordsTotal' => count($layouts),
        ];

        echo $this->json_response(200, $response);
        exit;
    }

    public function saveLayout()
    {
        $name = Tangerine365\lib\Get::pReq('name', DOTY_MIXED);
        $caption = Tangerine365\lib\Get::pReq('caption', DOTY_MIXED);
        $status = Tangerine365\lib\Get::pReq('status', DOTY_MIXED);
        $default = Tangerine365\lib\Get::pReq('default', DOTY_BOOL);

        $data = [
            'name' => $name,
            'caption' => $caption,
            'status' => $status,
            'default' => $default,
        ];

        $response = [];

        // Validation
        $errors = [];
        if (!isset($data['name']) || !$data['name']) {
            $errors['name'] = Lang::t('_VALUE_IS_NOT_VALID', 'dashboardsetting');
        }
        if (!isset($data['status']) || !$data['status']) {
            $errors['status'] = Lang::t('_VALUE_IS_NOT_VALID', 'dashboardsetting');
        }
        if (!isset($data['default']) || !is_bool($data['default'])) {
            $errors['default'] = Lang::t('_VALUE_IS_NOT_VALID', 'dashboardsetting');
        }


        if ($errors) {
            $status = 400;
            $response['errors'] = $errors;
        } elseif (!$this->model->saveLayout($data)) {
            $response['errors'] = [];
        } else {
            $status = 200;
            \Tangerine365\lib\Audit\AuditLog::record('Dashboard Creation', [
                'summary' => 'Dashboard layout created',
                'event_type' => 'dashboard.created',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('dashboard', null, $name, ['label' => 'Dashboard']),
                'context' => ['Status' => (string) ($data['status'] ?? ''), 'Default' => $data['default'] ? 'yes' : 'no'],
            ]);
        }

        echo $this->json_response($status, $response);
        exit;
    }

    public function cloneLayout()
    {
        $id = Tangerine365\lib\Get::pReq('id', DOTY_INT);
        $name = Tangerine365\lib\Get::pReq('name', DOTY_MIXED);
        $caption = Tangerine365\lib\Get::pReq('caption', DOTY_MIXED);
        $status = Tangerine365\lib\Get::pReq('status', DOTY_MIXED);

        $dashboard = $this->model->getLayout($id);

        $data = [
            'name' => $name,
            'caption' => $caption,
            'status' => $status,
        ];

        $response = [];

        // Validation
        $errors = [];
        if (!isset($data['name']) || !$data['name']) {
            $errors['name'] = Lang::t('_VALUE_IS_NOT_VALID', 'dashboardsetting');
        }
        if (!isset($data['status']) || !$data['status']) {
            $errors['status'] = Lang::t('_VALUE_IS_NOT_VALID', 'dashboardsetting');
        }

        if ($errors) {
            $status = 400;
            $response['errors'] = $errors;
        } elseif (!$res = $this->model->saveLayout($data)) {
            $status = 400;
            $response['name'] = Lang::t('_VALUE_IS_NOT_VALID', 'dashboardsetting');
        } else {
            $status = 200;
            $res = sql_query('SELECT id FROM dashboard_layouts ORDER BY id DESC LIMIT 1');
            $row = sql_fetch_object($res);
            $dashboard_new_id = $row->id;

            $sql = "INSERT INTO dashboard_block_config (block_class, block_config, position, dashboard_id)
            SELECT block_class, block_config, position, '$dashboard_new_id'
            FROM dashboard_block_config
            WHERE dashboard_id = $id";

            $response = sql_query($sql);
            \Tangerine365\lib\Audit\AuditLog::record('Dashboard Clone', [
                'summary' => 'Dashboard layout cloned',
                'event_type' => 'dashboard.created',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('dashboard', $dashboard_new_id, $name, ['label' => 'Dashboard']),
                'context' => ['Cloned From' => $this->auditLayoutName($id) ?: $id],
            ]);
        }

        echo $this->json_response($status, $response);
        exit;
    }

    public function editInlineLayout()
    {
        $id = Tangerine365\lib\Get::pReq('id', DOTY_INT);
        $col = Tangerine365\lib\Get::pReq('col', DOTY_STRING);
        $new_value = Tangerine365\lib\Get::pReq('new_value', DOTY_STRING);

        $response = [];

        // Validation
        $errors = [];
        if (!isset($new_value) || !$new_value) {
            $errors[$col] = Lang::t('_VALUE_IS_REQUIRED', 'dashboardsetting');
        }

        if ($errors) {
            $status = 400;
            $response['errors'] = $errors;
        } else {
            $status = 200;
            $auditOldName = $this->auditLayoutName($id);
            $response = $this->model->editInlineLayout([
                'id' => $id,
                'col' => $col,
                'new_value' => $new_value,
            ]);
            if ($response) {
                \Tangerine365\lib\Audit\AuditLog::record('Dashboard Edit', [
                    'summary' => 'Dashboard layout updated',
                    'event_type' => 'dashboard.updated',
                    'category' => 'settings',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('dashboard', $id, $auditOldName, ['label' => 'Dashboard']),
                    'context' => [(string) $col => (string) $new_value],
                ]);
            }
        }

        echo $this->json_response($status, $response);
        exit;
    }

    public function delLayout()
    {
        $status = 400;
        $auditLayoutId = Tangerine365\lib\Get::pReq('id_layout');
        $auditLayoutName = $this->auditLayoutName($auditLayoutId);
        if ($response = $this->model->delLayout($auditLayoutId)) {
            $status = 200;
            \Tangerine365\lib\Audit\AuditLog::record('Dashboard Deletion', [
                'summary' => 'Dashboard layout deleted',
                'event_type' => 'dashboard.deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('dashboard', $auditLayoutId, $auditLayoutName, ['label' => 'Dashboard']),
            ]);
        }

        echo $this->json_response($status, $response);
        exit;
    }

    public function defaultLayout()
    {
        $status = 400;
        $auditLayoutId = Tangerine365\lib\Get::pReq('id_layout');
        if ($response = $this->model->defaultLayout($auditLayoutId)) {
            $status = 200;
            \Tangerine365\lib\Audit\AuditLog::record('Default Dashboard Change', [
                'summary' => 'Default dashboard layout changed',
                'event_type' => 'dashboard.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('dashboard', $auditLayoutId, $this->auditLayoutName($auditLayoutId), ['label' => 'Dashboard']),
            ]);
        }

        echo $this->json_response($status, $response);
        exit;
    }

    private function auditLayoutName($id)
    {
        try {
            $layouts = $this->model->getLayout($id);
            $layout = array_shift($layouts);

            return $layout ? $layout->getName() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function json_response($code = 200, $message = null)
    {
        header_remove();
        http_response_code((int) $code);
        header('Cache-Control: no-transform,public,max-age=300,s-maxage=900');
        header('Content-Type: application/json');

        $status = [
            200 => '200 OK',
            400 => '400 Bad Request',
            422 => 'Unprocessable Entity',
            500 => '500 Internal Server Error',
        ];
        // ok, validation error, or failure
        header('Status: ' . $status[$code]);

        return Tangerine365\lib\Serializer\Tangerine365Serializer::getInstance()->serialize($message, 'json');
    }

    public function save()
    {
        $dashboard = $this->request->query->get('dashboard');
        $requestSettings = $this->request->request->get('settings') ?? [];

        $response = ['status' => 200];
        foreach ($requestSettings as $data) {
            $block = $data['block'];
            $settings = $data['settings'];

            $valid = DashboardBlockForm::validate($block, $settings);

            if (!empty($valid)) {
                $response['status'] = 400;
                $response['errors'][] = ['block' => $block, 'settings' => $valid];
            }
        }

        if ($response['status'] === 200) {
            $this->model->resetOldSettings($dashboard);

            foreach ($requestSettings as $data) {
                $block = $data['block'];
                $setting = $data['settings'];

                $this->model->saveBlockSetting($block, $setting, $dashboard);
            }

            \Tangerine365\lib\Audit\AuditLog::record('Dashboard Blocks Update', [
                'summary' => 'Dashboard blocks configuration updated',
                'event_type' => 'dashboard.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('dashboard', $dashboard, $this->auditLayoutName($dashboard), ['label' => 'Dashboard']),
                'context' => ['Blocks' => implode(', ', array_map(function ($data) {
                    return (string) ($data['block'] ?? '');
                }, $requestSettings))],
            ]);
        }

        echo $this->json->encode($response);
    }

    public function uploadFile()
    {
        $response = ['status' => 200];
        $block = Tangerine365\lib\Get::gReq('block', DOTY_MIXED);
        $field = Tangerine365\lib\Get::gReq('field', DOTY_MIXED);

        //print_r($_FILES);
        //die();

        $exist = DashboardBlockForm::fieldExist($block, $field);

        if (!$exist) {
            $response['status'] = 400;
            $response['error'] = Lang::t('_FIELD_NOT_EXIST', 'dashboardsetting');
        } else {
            $fieldName = 'file';  //DashboardBlockForm::getFieldName($block, $field);
            $path = '/appLms/dashboard';

            if (!is_dir(_base_ . '/files' . $path . '/')) {
                $sts = mkdir(_base_ . '/files' . $path);
            }

            if ($_FILES[$fieldName]['size'] == 0 && $_FILES[$fieldName]['error'] == 0) {
                $response['status'] = 400;
                $response['error'] = Lang::t('_FILE_NOT_VALID', 'dashboardsetting');
            } else {
                $savefile = mt_rand(0, 100) . '_' . time() . '_' . sanitize_filename($_FILES[$fieldName]['name']);
                $strategy = UploadStrategyFactory::getStrategy();
                $options = UploadStrategyFactory::getDefaultOptions($strategy);
                $dstFile = $path . '/' . $savefile;
                $srcFile  = $_FILES[$fieldName]['tmp_name'];
                $file_ext = $_FILES[$fieldName]['type'];
                if ($strategy instanceof LocalUploadStrategy && file_exists($GLOBALS['where_files_relative'] . $dstFile)) {
                    $response['status'] = 400;
                    $response['error']  = Lang::t('_FILE_ALREADY_EXIST', 'dashboardsetting');
                    return;
                }
                $uploadResult = $strategy->upload($srcFile, $dstFile, $file_ext, $options);
                if (!$uploadResult['success']) {
                    $response['status'] = 400;
                    $response['error']  = $uploadResult['message'] ?? 'Failed to upload file.';
                } else {
                    $fileData = $uploadResult['data']['file'] ?? null;

                    if (empty($fileData['url'])) {
                        $response['status'] = 400;
                        $response['error']  = 'Upload succeeded but no file URL returned.';
                    } else {
                        $response['file'] = $fileData['url'];
                        \Tangerine365\lib\Audit\AuditLog::record('Dashboard Block File Upload', [
                            'summary' => 'File uploaded for a dashboard block',
                            'event_type' => 'dashboard.updated',
                            'category' => 'settings',
                            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('dashboard_block', null, (string) $block, ['label' => 'Dashboard Block']),
                            'context' => ['Field' => (string) $field, 'File' => (string) $_FILES[$fieldName]['name']],
                        ]);
                    }
                }
            }
        }
        echo $this->json->encode($response);
        exit();
    }

    public function getBlockTypeForm()
    {
        $block = Tangerine365\lib\Get::req('block', DOTY_STRING, false);
        $index = Tangerine365\lib\Get::req('index', DOTY_INT, 99);
        $type = Tangerine365\lib\Get::req('type', DOTY_STRING, 'col-1');

        /** @var DashboardBlockLms $blockObj */
        $blockObj = new $block('');

        return $this->render(Tangerine365\lib\Get::req('legacy', DOTY_INT, 0) ? 'new-block-form_old' : 'new-block-form', ['block' => $blockObj->getSettingsCommonViewData(), 'index' => $index, 'type' => $type]);
    }
}
