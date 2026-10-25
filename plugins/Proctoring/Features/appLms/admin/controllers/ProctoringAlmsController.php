<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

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

        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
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

    /** the proctored attempts, with risk level and review status, and the filters */
    public function attempts()
    {
        $filter = [
            'q' => (string) FormaLms\lib\Get::req('q', DOTY_STRING, ''),
            'risk' => (string) FormaLms\lib\Get::req('risk', DOTY_ALPHANUM, ''),
            'status' => (string) FormaLms\lib\Get::req('status', DOTY_ALPHANUM, ''),
            'course' => (string) FormaLms\lib\Get::req('course', DOTY_ALPHANUM, ''),
        ];
        $data = $this->model->getAttempts($filter, (int) FormaLms\lib\Get::req('page', DOTY_INT, 1));
        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info('The flag was cleared.'); break;
            case 'err': UIFeedback::error('The flag could not be cleared.'); break;
        }
        $this->render('attempts', $data + ['filter' => $filter, 'courses' => $this->model->getCourses()]);
    }

    /** a reviewer found nothing wrong in a flagged attempt: the flag is cleared (a failure is never cleared here) */
    public function clearflag()
    {
        require_once __DIR__ . '/../../../lib/ProctoringGuard.php';
        require_once __DIR__ . '/../../../lib/ProctoringReview.php';
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        $idTrack = ProctoringGuard::trackId((string) FormaLms\lib\Get::req('idTrack', DOTY_ALPHANUM, ''));
        $ok = $_SERVER['REQUEST_METHOD'] === 'POST'
            && ProctoringGuard::canReview($idTrack, (int) $user->getIdSt(), (string) $user->getUserLevelId())
            && ProctoringReview::clear($idTrack, (int) $user->getIdSt());
        Util::jump_to('index.php?r=alms/proctoring/attempts&result=' . ($ok ? 'ok' : 'err'));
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


