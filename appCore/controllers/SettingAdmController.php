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

class SettingAdmController extends AdmController
{
    protected $model;
    protected $queryString;
    protected $requestObj;

    public function init()
    {
        parent::init();

        $this->model = new SettingAdm();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

    }
    public function showTask()
    {
        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $model = new SettingAdm();
        $regroup = $model->getRegroupUnit();

        $active_tab = FormaLms\lib\Get::req('active_tab', DOTY_MIXED, 1);
        $this->render('show', [
            'model' => $model,
            'regroup' => $regroup,
            'active_tab' => $active_tab, ]
        );
    }
    public function sysvariablesTask()
    {
        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $model = new SettingAdm();
        $regroup = $model->getSystemVariablesGroup();

        $active_tab = FormaLms\lib\Get::req('active_tab', DOTY_MIXED, 1);
        $this->render('systemvariables', [
            'model' => $model,
            'regroup' => $regroup,
            'active_tab' => $active_tab, ]
        );
    }
    public function savesysvariables(){
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];
        $id = isset($this->queryString['id']) ? $this->queryString['id'] : '';
        $parent_id = isset($this->queryString['parent_id']) ? $this->queryString['parent_id'] : '0';
        $code = isset($this->queryString['code']) ? $this->queryString['code'] : '';
        $description = isset($this->queryString['description']) ? $this->queryString['description'] : '';

        $requestData= [
            'id' => $id,
            'parent_id' => $parent_id,
            'code' => $code,
            'description' => $description,
        ];
        $response = $this->model->saveSysVariables($requestData);
        echo json_encode($response);
    }
    public function deletesysvariable(){
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];
        $id = isset($this->queryString['id']) ? $this->queryString['id'] : '';
        $res = $this->model->deleteSysVariables($id);
        if($res){
            $response = [
                'success' => true,
                'message' => 'Record deleted successfully',
            ];
        }
        else{
            $response = ['message' => 'Unable to delete the selected record Try again!'];
        }

        echo json_encode($response);
    }
    public function saveTask()
    {
        $model = new SettingAdm();

        $active_tab = importVar('active_tab', false, 1);
        $plugin = FormaLms\lib\Get::req('plugin');

        if (isset($_POST['undo'])) {
            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin);
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab);
            }
        } elseif ($model->saveElement($active_tab)) {
                // User updated system settings
                Events::trigger('core.logger.activitylog', [
                    'action' => 'User updated system settings',
                    'details' => "User updated system settings: <br>",
                    'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                    'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
                ]);

            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin . '&result=ok');
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab . '&result=ok');
            }
        } else {
            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin . '&result=err');
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab . '&result=err');
            }
        }
    }

    public function clearTwigCache()
    {
        $twigCacheDir = FormaLms\appCore\Template\TwigManager::getCacheDir();

        $this->rrmdir($twigCacheDir);

        Util::jump_to('index.php?r=adm/setting/show&result=ok');
    }

    public function rrmdir($dir)
    {
        return recursiveRmdir($dir);
    }

    public function bulkimport(){
        $templateArr = [
            ['name' => 'User Import (csv)','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/users_import.csv"],
            ['name' => 'Course Import (csv)','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/CourseImport.csv"],
            ['name' => 'User to Course Import (csv)','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/CourseUserImport.csv"],
            ['name' => 'Test Question Maker For Bulk Upload (xls)','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/bulk_question_maker.xls"],
        ];

        $this->render('bulkimport', [
            'import_templates' => $templateArr,
            ]
        );
    }
}
