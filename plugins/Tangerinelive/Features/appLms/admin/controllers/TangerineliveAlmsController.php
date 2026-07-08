<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

class TangerineliveAlmsController extends AlmsController
{
    public const mod_name = 'tangerinelive';
    public $name = 'tangerinelive';

    protected $model;
    protected $queryString;
    protected $requestObj;
    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        $this->model = new TangerineliveAlms();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();

        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/settings.css?v=' . time();
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/settings.js?v=' . time();
    }

    public function viewPath()
    {
        return _plugins_ . '/Tangerinelive/Features/appLms/admin/views';
    }

    public function show()
    {
        return $this->settings();
    }

    public function settings()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $res = FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '');
        if ($res === 'ok') {
            UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } elseif ($res === 'err') {
            UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
        }

        $config = $this->model->getConfig();

        $params = [
            'configs' => $config,
            'model' => $this->model
        ];

        return $this->render('settings', $params);
    }

    public function savesettings()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        $row = sql_fetch_assoc(sql_query("SELECT regroup FROM core_setting WHERE pack = 'Tangerinelive' LIMIT 1"));
        if (!$row || empty($row['regroup'])) {
            Util::jump_to('index.php?r=alms/tangerinelive/settings&result=err');
            return;
        }

        $regroup = $row['regroup'];
        $model = new SettingAdm();
        $res = $model->saveElement($regroup);

        if ($res) {
            Events::trigger('core.logger.activitylog', [
                'action' => 'User updated system settings',
                'details' => 'User updated Tangerinelive settings',
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
            ]);
            Util::jump_to('index.php?r=alms/tangerinelive/settings&result=ok');
        } else {
            Util::jump_to('index.php?r=alms/tangerinelive/settings&result=err');
        }
    }
}
