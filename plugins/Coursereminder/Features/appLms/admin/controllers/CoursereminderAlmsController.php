<?php

/*
 * Coursereminder
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class CoursereminderAlmsController extends AlmsController
{
    public const mod_name = 'coursereminder';

    protected $model;
    protected $queryString;
    protected $requestObj;
    protected $json;

    protected $cssPath;
    protected $jsPath;

    const REMINDERS_TAB = [
        'course_login' => "login_reminder",
        'course_start' => "start_reminder",
        'course_end' => "end_reminder"
    ];

    public function init()
    {
        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->model = new CoursereminderAlms();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();

        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Coursereminder/Features/appLms/admin/views/coursereminder/coursereminder.css?v='.time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Coursereminder/Features/appLms/admin/views/coursereminder/coursereminder.js?v='.time();

    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Coursereminder/Features/appLms/admin/views';
    }

    public function show()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        switch (Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $params=[
            'courseLogin' => $this->model->getReminders('course_login'),
            'courseStart' => $this->model->getReminders('course_start'),
            'courseEnd' => $this->model->getReminders('course_end'),
            'activeTab' => $this->queryString['activeTab'] ?? 'login_reminder'
        ];

        $this->render('show', $params);
    }

    public function saveconfig(){
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        $reminderType = $this->requestObj['reminder_type'];
        $message = $this->requestObj['message'];
        $subject = $this->requestObj['subject'];
        $isActive = $this->requestObj['is_active'];

        $res = false;

        if ($this->model->saveReminder($reminderType, $message, $subject, $isActive)) {
            Util::jump_to('index.php?r=alms/coursereminder/show&activeTab=' . self::REMINDERS_TAB[$reminderType] . '&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/coursereminder/show&activeTab=' . self::REMINDERS_TAB[$reminderType] . '&res=err');
        }
    }

    public function saveinterval(){
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $reminderType = $this->requestObj['ireminder_type'];
        $intervalId = $this->requestObj['interval_id'];
        $days = $this->requestObj['days'];
        $hours = $this->requestObj['hours'];
        $mins = $this->requestObj['minutes'];

        $res = false;

        if ($this->model->saveReminderInterval($reminderType, $intervalId, $days, $hours, $mins)) {
            Util::jump_to('index.php?r=alms/coursereminder/show&activeTab=' . self::REMINDERS_TAB[$reminderType] . '&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/coursereminder/show&activeTab=' . self::REMINDERS_TAB[$reminderType] . '&res=err');
        }
    }

    public function deleteInterval(){
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $intervalId = $this->queryString['id'];
        $activeTab = $this->queryString['activeTab'];

        $res = false;

        if ($this->model->deleteReminderInterval($intervalId)) {
            Util::jump_to('index.php?r=alms/coursereminder/show&activeTab=' . $activeTab . '&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/coursereminder/show&activeTab=' . $activeTab . '&res=err');
        }
    }

    public function setCourseReminder()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $courseId = Tangerine365\lib\Get::req('courseid', DOTY_INT, -1);
        $action = Tangerine365\lib\Get::req('action', DOTY_INT, -1);
        $output = [];

        if ($courseId > 0 && in_array($action, [0, 1])) {
            $resp = $this->model->setCourseReminder($courseId, $action);

            $output = [
                'success' => $resp,
                'message' => $resp
                    ? UIFeedback::pinfo(Lang::t('_OPERATION_SUCCESSFUL', 'standard'))
                    : UIFeedback::perror(Lang::t('_OPERATION_FAILURE', 'standard'))
            ];
        } else {
            $output = [
                'success' => false,
                'message' => UIFeedback::perror(Lang::t('_OPERATION_FAILURE', 'standard'))
            ];
        }

        echo $this->json->encode($output);
    }


}


