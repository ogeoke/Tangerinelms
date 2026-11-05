<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class ProctoringAlmsController extends AlmsController
{
    public const mod_name = 'proctoring';

    protected $model;
    protected $queryString;
    protected $requestObj;
    protected $json;

    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->model = new ProctoringAlms();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Proctoring/Features/appLms/admin/views';
    }

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $configs = $this->model->getConfig();

        $params=[
            'configs' => $configs['configs'],
            'regroup' => $configs['regroup'],
            'model' => $this->model
        ];

        $this->render('show', $params);
    }

    public function saveconfig(){
        $model = new SettingAdm();

        $active_tab = importVar('active_tab', false, 1);

        $res = $model->saveElement($active_tab);
        if ($res) {
            // User updated system settings
            Events::trigger('core.logger.activitylog', [
                'action' => 'User updated system settings',
                'details' => "User updated system settings: <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
            ]);
            Util::jump_to('index.php?r=alms/proctoring/show&result=ok');
        } else {
            Util::jump_to('index.php?r=alms/proctoring/show&result=err');
        }


    }




}


