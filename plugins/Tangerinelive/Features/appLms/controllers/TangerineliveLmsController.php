<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');


class TangerineliveLmsController extends LmsController
{
    public const mod_name = 'videoconference';
    public $name = 'videoconference';

    protected $model;
    protected $queryString;
    protected $requestObj;
    protected $json;
    protected $cssPath;
    protected $jsPath;


    public function init()
    {
        YuiLib::load('base,tabview');
        $this->model = new TangerineliveLms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->json = new Services_JSON();
        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerinelive/videoconference.css?v='.time();
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerinelive/videoconference.js?v='.time();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Tangerinelive/Features/appLms/views';
    }

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        // Read filters and pagination from query string (GET)
        $filters = [
            'q' => isset($this->queryString['q']) ? trim((string)$this->queryString['q']) : '',
            'provider' => isset($this->queryString['provider']) ? trim((string)$this->queryString['provider']) : '',
            'status' => isset($this->queryString['status']) ? trim((string)$this->queryString['status']) : '',
            'page' => isset($this->queryString['page']) ? max(1, (int)$this->queryString['page']) : 1,
            'per_page' => isset($this->queryString['per_page']) ? max(1, (int)$this->queryString['per_page']) : 10,
        ];

        $providers = $this->model->getProvidersCatalog(true);
        $statusClasses = $this->model->getStatusClasses();
        $listResult = $this->model->getMeetingsList($filters);
        $meetings = isset($listResult['items']) ? $listResult['items'] : [];
        $pagination = isset($listResult['pagination']) ? $listResult['pagination'] : [];
        $summary = $this->model->getMeetingsSummary();

        $currentUserRole = "student";
        if(isAdmin()){
            $currentUserRole = 'admin';
        }

        return $this->render('show', [
            'providers' => $providers,
            'statusClasses' => $statusClasses,
            'meetings' => $meetings,
            'pagination' => $pagination,
            'filters' => $filters,
            'currentUserRole' => $currentUserRole,
            'summary' => $summary,
        ]);

    }

    /**
     * Manage participants and attendance for a meeting
     */
    public function manage()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $meetingId = isset($this->queryString['id']) ? (int) $this->queryString['id'] : 0;

        if ($meetingId <= 0) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        // Handle simple POST actions to add/remove participants
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = isset($this->requestObj['action']) ? (string)$this->requestObj['action'] : '';
            if ($action === 'add_participant' && isset($this->requestObj['user_id'])) {
                $userId = (int)$this->requestObj['user_id'];
                if ($userId > 0) {
                    $currentUser = \FormaLms\lib\FormaUser::getCurrentUser();
                    $creatorId = $currentUser ? (int)$currentUser->getIdST() : 0;
                    $added = $this->model->addMeetingAccess($meetingId, $userId, $creatorId);
                    if ($added) {
                        Notification::success('Participant added.');
                    } else {
                        Notification::error('Unable to add participant.');
                    }
                }
            }

            if ($action === 'remove_participant' && isset($this->requestObj['user_id'])) {
                $userId = (int)$this->requestObj['user_id'];
                if ($userId > 0) {
                    $removed = $this->model->removeMeetingAccess($meetingId, $userId);
                    if ($removed) {
                        Notification::success('Participant removed.');
                    } else {
                        Notification::error('Unable to remove participant.');
                    }
                }
            }

            Util::jump_to('index.php?r=lms/tangerinelive/manage&id=' . $meetingId);
            return null;
        }

        $meeting = $this->model->getMeetingById($meetingId);
        if (empty($meeting)) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $participants = $this->model->getMeetingAccessList($meetingId);
        $attendance = $this->model->getMeetingAttendance($meetingId);

        return $this->render('manage', [
            'meeting' => $meeting,
            'participants' => $participants,
            'attendance' => $attendance,
        ]);
    }

    public function create()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $meeting = [
            'id' => 0,
            'title' => '',
            'description' => '',
            'provider' => $this->model->getDefaultProvider(),
            'course_id' => 0,
            'meeting_type' => 'general',
            'access_mode' => 'organization',
            'status' => 'scheduled',
            'timezone' => 'Africa/Lagos',
            'start_time' => '',
            'end_time' => '',
            'join_url' => '',
            'meeting_password' => '',
            'scheduled_duration_minutes' => 0,
        ];

        return $this->render('_form', [
            'providers' => $this->model->getProvidersCatalog(true),
            'meetingTypes' => $this->model->getMeetingTypesCatalog(),
            'statuses' => $this->model->getStatusCatalog(),
            'timezones' => $this->model->getTimezonesCatalog(),
            'courses' => $this->model->getManageableCoursesCatalog(),
            'meeting' => $meeting,
            'formMode' => 'create',
        ]);
    }

    public function edit()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $meetingId = isset($this->queryString['id']) ? (int) $this->queryString['id'] : 0;
        $meeting = $this->model->getMeetingById($meetingId);

        if (empty($meeting)) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        return $this->render('_form', [
            'providers' => $this->model->getProvidersCatalog(true, isset($meeting['provider']) ? (string) $meeting['provider'] : null),
            'meetingTypes' => $this->model->getMeetingTypesCatalog(),
            'statuses' => $this->model->getStatusCatalog(),
            'timezones' => $this->model->getTimezonesCatalog(),
            'courses' => $this->model->getManageableCoursesCatalog(),
            'meeting' => $meeting,
            'formMode' => 'edit',
        ]);
    }

    public function save()
    {
        $result = $this->model->saveMeeting($this->requestObj);

        if (!empty($result['success'])) {
            Notification::success(isset($result['message']) ? $result['message'] : 'Meeting saved.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        Notification::error(isset($result['message']) ? $result['message'] : 'Unable to save meeting.');
        $meetingId = isset($this->requestObj['id']) ? (int) $this->requestObj['id'] : 0;

        if ($meetingId > 0) {
            Util::jump_to('index.php?r=lms/tangerinelive/edit&id=' . $meetingId);
            return null;
        }

        Util::jump_to('index.php?r=lms/tangerinelive/create');
        return null;
    }

}
