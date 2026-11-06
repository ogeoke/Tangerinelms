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
        require_once __DIR__ . '/../../../lib/ProctoringGuard.php';
        require_once __DIR__ . '/../../../lib/ProctoringReview.php';
        require_once __DIR__ . '/../../../lib/ProctoringRetention.php';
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

    /** the proctored attempts, with risk level and review status, and the filters */
    public function attempts()
    {
        $filter = [
            'q' => (string) Tangerine365\lib\Get::req('q', DOTY_STRING, ''),
            'risk' => (string) Tangerine365\lib\Get::req('risk', DOTY_ALPHANUM, ''),
            'status' => (string) Tangerine365\lib\Get::req('status', DOTY_ALPHANUM, ''),
            'course' => (string) Tangerine365\lib\Get::req('course', DOTY_ALPHANUM, ''),
        ];
        $data = $this->model->getAttempts($filter, (int) Tangerine365\lib\Get::req('page', DOTY_INT, 1));
        $this->feedback();
        $this->render('attempts', $data + ['filter' => $filter, 'courses' => $this->model->getCourses()]);
    }

    /** a reviewer found nothing wrong in a flagged attempt: the flag is cleared (a failure is never cleared here) */
    public function clearflag()
    {
        require_once __DIR__ . '/../../../lib/ProctoringGuard.php';
        require_once __DIR__ . '/../../../lib/ProctoringReview.php';
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $idTrack = ProctoringGuard::trackId((string) Tangerine365\lib\Get::req('idTrack', DOTY_ALPHANUM, ''));
        $ok = $_SERVER['REQUEST_METHOD'] === 'POST'
            && ProctoringGuard::canReview($idTrack, (int) $user->getIdSt(), (string) $user->getUserLevelId())
            && ProctoringReview::clear($idTrack, (int) $user->getIdSt());
        Util::jump_to('index.php?r=alms/proctoring/attempts&result=' . ($ok ? 'ok' : 'err'));
    }

    /** the result messages of the actions on the Attempts and Storage pages */
    private function feedback(): void
    {
        $messages = ['ok' => 'The flag was cleared.', 'held' => 'The recording is kept: it will not be deleted by the daily job.', 'released' => 'The hold was released: the recording follows the normal number of days.',
            'deleted' => 'The recording was deleted. The violations of the attempt are kept.', 'saved' => 'The space was saved.', 'nospace' => 'Recordings are kept for 90 days. To keep a recording longer, your account needs more space: ask for more space.'];
        $result = (string) Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '');
        if (isset($messages[$result])) {
            UIFeedback::info($messages[$result]);
        } elseif ($result === 'err') {
            UIFeedback::error('This could not be done.');
        }
    }

    /** the administrators and the teachers of the course may act on the recording of an attempt */
    private function mayReview(int $idTrack): bool
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        return $idTrack > 0 && ProctoringGuard::canReview($idTrack, (int) $user->getIdSt(), (string) $user->getUserLevelId());
    }

    /** a reviewer keeps a recording or lets it go back to the normal period (POST) */
    public function hold()
    {
        require_once __DIR__ . '/../../../lib/ProctoringRetention.php';
        $idTrack = ProctoringGuard::trackId((string) Tangerine365\lib\Get::req('idTrack', DOTY_ALPHANUM, ''));
        $on = Tangerine365\lib\Get::req('on', DOTY_ALPHANUM, '') === '1';
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if ($on && !ProctoringRetention::canKeep(ProctoringRetention::currentTenant())) {
            Util::jump_to('index.php?r=alms/proctoring/attempts&result=nospace');

            return;
        }
        $ok = $_SERVER['REQUEST_METHOD'] === 'POST' && $this->mayReview($idTrack) && ProctoringRetention::hold($idTrack, $on, (int) $user->getIdSt());
        Util::jump_to('index.php?r=alms/proctoring/attempts&result=' . ($ok ? ($on ? 'held' : 'released') : 'err'));
    }

    /** a reviewer deletes the recording of an attempt before its time; the violations stay (POST) */
    public function deletevideo()
    {
        require_once __DIR__ . '/../../../lib/ProctoringRetention.php';
        $idTrack = ProctoringGuard::trackId((string) Tangerine365\lib\Get::req('idTrack', DOTY_ALPHANUM, ''));
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $ok = $_SERVER['REQUEST_METHOD'] === 'POST' && $this->mayReview($idTrack) && ProctoringRetention::delete($idTrack, ProctoringRetention::REASON_MANUAL, (int) $user->getIdSt());
        Util::jump_to('index.php?r=alms/proctoring/attempts&result=' . ($ok ? 'deleted' : 'err'));
    }

    /** the space for recordings: how much the client uses and may use; on the platform site of a multi-tenant installation, the space of each client */
    public function storage()
    {
        require_once __DIR__ . '/../../../lib/ProctoringRetention.php';
        $this->feedback();
        $tenant = ProctoringRetention::currentTenant();
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $cloud = function_exists('isCloudInstance') && isCloudInstance();
        $platform = $cloud && $tenant === null && $user->getUserLevelId() === ADMIN_GROUP_GODADMIN;
        $this->render('storage', [
            'used' => ProctoringRetention::usedBytes($tenant),
            'limit' => ProctoringRetention::limitBytes($tenant),
            'source' => ProctoringRetention::limitSource($tenant),
            'cloud' => $cloud,
            'platform' => $platform,
            'overview' => $platform ? ProctoringRetention::overview() : [],
            'retention' => ProctoringRetention::settings($tenant),
            'can_keep' => ProctoringRetention::canKeep($tenant),
        ]);
    }

    /** only the platform's super administrator sets the space of a client, or the default of every client (POST) */
    public function setlimit()
    {
        require_once __DIR__ . '/../../../lib/ProctoringRetention.php';
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $allowed = $_SERVER['REQUEST_METHOD'] === 'POST' && function_exists('isCloudInstance') && isCloudInstance() && ProctoringRetention::currentTenant() === null && $user->getUserLevelId() === ADMIN_GROUP_GODADMIN;
        $ok = false;
        if ($allowed) {
            $tenant = (string) Tangerine365\lib\Get::req('tenant', DOTY_ALPHANUM, '');
            $mb = trim((string) Tangerine365\lib\Get::req('mb', DOTY_ALPHANUM, ''));
            if (ctype_digit($tenant) && ($mb === '' || ctype_digit($mb))) {
                $ok = ProctoringRetention::setLimit((int) $tenant, $mb === '' ? null : (int) $mb, (int) $user->getIdSt());
            }
        }
        Util::jump_to('index.php?r=alms/proctoring/storage&result=' . ($ok ? 'saved' : 'err'));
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


