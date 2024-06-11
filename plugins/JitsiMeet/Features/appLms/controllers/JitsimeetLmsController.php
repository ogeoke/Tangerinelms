<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');


class JitsimeetLmsController extends LmsController
{
    public const mod_name = 'jitsimeet';

    protected $model;
    protected $queryString;
    protected $requestObj;
    protected $json;
    protected $cssPath;
    protected $jsPath;


    public function init()
    {
        $this->model = new JitsimeetLms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->json = new Services_JSON();
        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/JitsiMeet/jitsimeet.css';
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/JitsiMeet/jitsimeet.js';

    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/JitsiMeet/Features/appLms/views';
    }

    public function getinfo(){
        $meeting_id = $this->queryString['meetingid'];

        if (empty($meeting_id)) {
            echo $this->json->encode(['error' => 'Invalid meeting ID']);
            exit;
        }

        $meeting_info = $this->model->getMeetings($meeting_id);
        echo $this->json->encode($meeting_info);
        exit;
    }

    public function meet(){
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
        Util::get_js("https://meet.jit.si/external_api.js", true, true);
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();

        $meetingId = $this->queryString['id'];
        $meetingData = $this->model->getMeetings($meetingId);

        if(empty($meetingId) || empty($meetingData)){
            Util::jump_to("index.php?r=lms/mycourses/show");
            return;
        }
        if ($session->has('idCourse')) {
            $session->remove('idCourse');
            $session->save();
        }

        $exitUrl11 = 'http://' . $_SERVER['SERVER_NAME'] . $_SERVER['PHP_SELF'] . '?modname=jitsimeet&op=show';
        $exitUrl = \FormaLms\lib\Get::abs_path('base').'appLms/index.php?r=lms/mycourses/show';

        $params = [
            'meetingData' => $meetingData,
            'meetingId' => $meetingId,
            'model' => $this->model,
            'exitUrl' => $exitUrl,
        ];
        $this->render('meeting', $params);
    }

}


