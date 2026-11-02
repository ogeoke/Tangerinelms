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
            \Tangerine365\lib\Audit\AuditLog::record('Course Reminder Update', [
                'summary' => 'Course reminder message and status updated',
                'event_type' => 'course_reminder.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_reminder', null, (string) $reminderType, ['label' => 'Course Reminder']),
                'context' => ['Subject' => (string) $subject, 'Active' => $isActive ? 'yes' : 'no'],
            ]);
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
            \Tangerine365\lib\Audit\AuditLog::record(empty($intervalId) ? 'Course Reminder Interval Creation' : 'Course Reminder Interval Edit', [
                'summary' => empty($intervalId) ? 'Course reminder interval added' : 'Course reminder interval updated',
                'event_type' => empty($intervalId) ? 'course_reminder.interval_created' : 'course_reminder.interval_updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_reminder', null, (string) $reminderType, ['label' => 'Course Reminder']),
                'context' => ['Days' => (string) $days, 'Hours' => (string) $hours, 'Minutes' => (string) $mins],
            ]);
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
            \Tangerine365\lib\Audit\AuditLog::record('Course Reminder Interval Deletion', [
                'summary' => 'Course reminder interval deleted',
                'event_type' => 'course_reminder.interval_deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_reminder', $intervalId, 'Reminder interval', ['label' => 'Course Reminder']),
            ]);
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
            if ($resp) {
                \Tangerine365\lib\Audit\AuditLog::record($action == 1 ? 'Course Reminders Enabled' : 'Course Reminders Disabled', [
                    'summary' => $action == 1 ? 'Reminders enabled for a course' : 'Reminders disabled for a course',
                    'event_type' => 'course.reminder_updated',
                    'category' => 'course',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::course($courseId),
                ]);
            }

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


