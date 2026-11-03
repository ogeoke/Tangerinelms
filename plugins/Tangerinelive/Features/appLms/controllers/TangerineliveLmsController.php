<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');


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
    public $acl_man;


    public function init()
    {
        YuiLib::load('base,tabview');
        $this->model = new TangerineliveLms();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->json = new Services_JSON();
        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tangerinelive/videoconference.css?v='.time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tangerinelive/videoconference.js?v='.time();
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

    private function logAuthorizationDenial(string $action, int $meetingId, ?int $userId = null): void
    {
        if ($userId === null) {
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $userId = $currentUser ? (int)$currentUser->getIdST() : 0;
        }

        \ApplicationLogger::logError('Tangerinelive: authorization denied.', [
            'component' => 'tangerinelive',
            'action' => $action,
            'meeting_id' => $meetingId,
            'user_id' => $userId,
        ]);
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

        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $currentUserId = $currentUser ? (int) $currentUser->getIdST() : 0;
        $isSuperAdmin = isSuperAdmin();

        $baseQueryParams = [];
        if ($filters['q'] !== '') $baseQueryParams['q'] = $filters['q'];
        if ($filters['provider'] !== '') $baseQueryParams['provider'] = $filters['provider'];
        if ($filters['status'] !== '') $baseQueryParams['status'] = $filters['status'];
        $baseQueryParams['per_page'] = $filters['per_page'];

        $paginationLinks = $this->buildPaginationLinks(
            isset($pagination['current_page']) ? (int)$pagination['current_page'] : 1,
            isset($pagination['total_pages']) ? (int)$pagination['total_pages'] : 1,
            $baseQueryParams
        );

        return $this->render('show', [
            'providers' => $providers,
            'statusClasses' => $statusClasses,
            'meetings' => $meetings,
            'pagination' => $pagination,
            'paginationLinks' => $paginationLinks,
            'filters' => $filters,
            'currentUserRole' => $currentUserRole,
            'currentUserId' => $currentUserId,
            'isSuperAdmin' => $isSuperAdmin,
            'summary' => $summary,
            'model' => $this->model,
        ]);

    }

    /**
     * Build a windowed page-number list (1, current-1..current+1, totalPages, with ellipsis
     * gaps) plus previous/next URLs — same approach as KnowledgeRepository's
     * KnowledgerepoAdmController::buildPagination(), computed server-side so the view only
     * has to iterate a ready-made list instead of doing page-window arithmetic inline.
     */
    private function buildPaginationLinks(int $page, int $totalPages, array $queryParams): array
    {
        $totalPages = max(1, $totalPages);
        $page = min(max(1, $page), $totalPages);

        $numbers = [1, $totalPages];
        for ($number = max(1, $page - 1); $number <= min($totalPages, $page + 1); ++$number) {
            $numbers[] = $number;
        }
        $numbers = array_values(array_unique($numbers));
        sort($numbers);

        $buildUrl = function (int $pageNumber) use ($queryParams) {
            $params = array_merge($queryParams, ['r' => 'lms/tangerinelive/show', 'page' => $pageNumber]);
            return 'index.php?' . http_build_query($params);
        };

        $items = [];
        $previous = 0;
        foreach ($numbers as $number) {
            if ($previous && $number > $previous + 1) {
                $items[] = ['ellipsis' => true];
            }
            $items[] = ['page' => $number, 'url' => $buildUrl($number), 'active' => $number === $page];
            $previous = $number;
        }

        return [
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'previousUrl' => $page > 1 ? $buildUrl($page - 1) : '',
            'nextUrl' => $page < $totalPages ? $buildUrl($page + 1) : '',
            'items' => $items,
        ];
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

        $meeting = $this->model->getMeetingById($meetingId);
        if (empty($meeting)) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        if (!$this->model->canManageMeeting($meetingId)) {
            $this->logAuthorizationDenial('manage', $meetingId);
            Notification::error('You do not have permission to manage this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $participants = $this->model->getMeetingAccessList($meetingId);
        //logDebugData($participants,'Participants for meeting ' . $meetingId);
        $attendance = $this->model->getMeetingAttendance($meetingId);
        $attendanceSummary = $this->model->summarizeAttendance($attendance);
        $formattedProvider = $this->model->getFormattedProviderName($meeting['provider'] ?? '');
        $providerIconUrl = $this->model->getProviderIconUrl($meeting['provider'] ?? '');

        // Format meeting times and duration
        $meetingTimezone = $meeting['timezone'] ?? 'UTC';
        $formattedStartTime = $this->model->formatMeetingDateTime($meeting['start_time'] ?? '', $meetingTimezone);
        $formattedEndTime = $this->model->formatMeetingDateTime($meeting['end_time'] ?? '', $meetingTimezone);
        $formattedDuration = $this->model->formatDurationAsHumanReadable((int)($meeting['scheduled_duration_minutes'] ?? 0));

        if ($attendanceSummary['first_joined_at'] !== null) {
            $attendanceSummary['first_joined_display'] = $this->model->formatMeetingDateTime($attendanceSummary['first_joined_at'], $meetingTimezone);
        }
        if ($attendanceSummary['last_left_at'] !== null) {
            $attendanceSummary['last_left_display'] = $this->model->formatMeetingDateTime($attendanceSummary['last_left_at'], $meetingTimezone);
        }

        $statusClasses = $this->model->getStatusClasses();

        return $this->render('manage', [
            'meeting' => $meeting,
            'participants' => $participants,
            'attendance' => $attendance,
            'attendanceSummary' => $attendanceSummary,
            'formattedProvider' => $formattedProvider,
            'providerIconUrl' => $providerIconUrl,
            'formattedStartTime' => $formattedStartTime,
            'formattedEndTime' => $formattedEndTime,
            'formattedDuration' => $formattedDuration,
            'statusClasses' => $statusClasses,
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
            'start_time_input' => '',
            'end_time_input' => '',
            'join_url' => '',
            'meeting_password' => '',
            'scheduled_duration_minutes' => 0,
        ];

        $isDuplicate = false;
        $duplicateFromId = isset($this->queryString['duplicate_from']) ? (int) $this->queryString['duplicate_from'] : 0;

        if ($duplicateFromId > 0) {
            $sourceMeeting = $this->model->getMeetingById($duplicateFromId);

            if (empty($sourceMeeting)) {
                Notification::error('Meeting to duplicate was not found.');
                Util::jump_to('index.php?r=lms/tangerinelive/show');
                return null;
            }

            if (!$this->model->canManageMeeting($duplicateFromId)) {
                $this->logAuthorizationDenial('duplicate', $duplicateFromId);
                Notification::error('You do not have permission to duplicate this meeting.');
                Util::jump_to('index.php?r=lms/tangerinelive/show');
                return null;
            }

            // Only carry over reusable configuration. Deliberately NOT copied: id, status,
            // provider_meeting_id/url, meeting_password, start/end time — the duplicate must
            // get its own provider meeting and its own schedule, never the source's.
            $meeting['title'] = trim((string) ($sourceMeeting['title'] ?? '')) !== ''
                ? $sourceMeeting['title'] . ' (Copy)'
                : '';
            $meeting['description'] = $sourceMeeting['description'] ?? '';
            $meeting['provider'] = $sourceMeeting['provider'] ?? $meeting['provider'];
            $meeting['course_id'] = (int) ($sourceMeeting['course_id'] ?? 0);
            $meeting['meeting_type'] = $sourceMeeting['meeting_type'] ?? $meeting['meeting_type'];
            $meeting['access_mode'] = $sourceMeeting['access_mode'] ?? $meeting['access_mode'];
            $meeting['timezone'] = $sourceMeeting['timezone'] ?? $meeting['timezone'];
            $isDuplicate = true;
        }

        return $this->render('_form', [
            'providers' => $this->model->getProvidersCatalog(true, $meeting['provider']),
            'meetingTypes' => $this->model->getMeetingTypesCatalog(),
            'statuses' => $this->model->getStatusCatalog(),
            'timezones' => $this->model->getTimezonesCatalog(),
            'courses' => $this->model->getManageableCoursesCatalog(),
            'meeting' => $meeting,
            'formMode' => 'create',
            'isDuplicate' => $isDuplicate,
            'model' => $this->model,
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

        if (!$this->model->canManageMeeting($meetingId)) {
            $this->logAuthorizationDenial('edit', $meetingId);
            Notification::error('You do not have permission to edit this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $meetingTimezone = isset($meeting['timezone']) && $meeting['timezone'] !== '' ? (string) $meeting['timezone'] : 'UTC';
        $meeting['start_time_input'] = $this->model->formatMeetingDateTimeForInput((string) ($meeting['start_time'] ?? ''), $meetingTimezone);
        $meeting['end_time_input'] = $this->model->formatMeetingDateTimeForInput((string) ($meeting['end_time'] ?? ''), $meetingTimezone);

        return $this->render('_form', [
            'providers' => $this->model->getProvidersCatalog(true, isset($meeting['provider']) ? (string) $meeting['provider'] : null),
            'meetingTypes' => $this->model->getMeetingTypesCatalog(),
            'statuses' => $this->model->getStatusCatalog(),
            'timezones' => $this->model->getTimezonesCatalog(),
            'courses' => $this->model->getManageableCoursesCatalog(),
            'meeting' => $meeting,
            'formMode' => 'edit',
            'model' => $this->model,
        ]);
    }

    public function save()
    {
        $meetingId = isset($this->requestObj['id']) ? (int) $this->requestObj['id'] : 0;

        if ($meetingId > 0 && !$this->model->canManageMeeting($meetingId)) {
            $this->logAuthorizationDenial('save', $meetingId);
            Notification::error('You do not have permission to edit this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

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

    public function delete()
    {
        $meetingId = isset($this->queryString['id']) ? (int) $this->queryString['id'] : 0;

        if ($meetingId <= 0) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $meeting = $this->model->getMeetingById($meetingId);
        if (empty($meeting)) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        // Check permissions: only super admin or meeting creator can delete
        if (!$this->model->canManageMeeting($meetingId)) {
            $this->logAuthorizationDenial('delete', $meetingId);
            Notification::error('You do not have permission to delete this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        // Check status: only allow deletion if scheduled or cancelled
        $status = strtolower(trim((string) $meeting['status']));
        if (!in_array($status, ['scheduled', 'cancelled'], true)) {
            Notification::error('You can only delete meetings with status "Scheduled" or "Cancelled".');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $result = $this->model->deleteMeeting($meetingId);
        if (!empty($result['success'])) {
            Notification::success(isset($result['message']) ? $result['message'] : 'Meeting deleted.');
        } else {
            Notification::error(isset($result['message']) ? $result['message'] : 'Unable to delete meeting.');
        }

        Util::jump_to('index.php?r=lms/tangerinelive/show');
        return null;
    }

    public function cancel()
    {
        $meetingId = isset($this->queryString['id']) ? (int) $this->queryString['id'] : 0;

        if ($meetingId <= 0) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $meeting = $this->model->getMeetingById($meetingId);
        if (empty($meeting)) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        if (!$this->model->canManageMeeting($meetingId)) {
            $this->logAuthorizationDenial('cancel', $meetingId);
            Notification::error('You do not have permission to cancel this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $result = $this->model->cancelMeeting($meetingId);
        if (!empty($result['success'])) {
            Notification::success(isset($result['message']) ? $result['message'] : 'Meeting cancelled.');
        } else {
            Notification::error(isset($result['message']) ? $result['message'] : 'Unable to cancel meeting.');
        }

        Util::jump_to('index.php?r=lms/tangerinelive/show');
        return null;
    }


    public function addparticipants()
    {
        $meetingId = Tangerine365\lib\Get::req('id', DOTY_INT, 0);

        if ($meetingId <= 0 || !$this->model->canManageMeeting($meetingId)) {
            $this->logAuthorizationDenial('addparticipants', $meetingId);
            Notification::error('You do not have permission to manage this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.userselector.php';

        $user_selector = new UserSelector();

        if (isset($_POST['cancelselector'])) {
            Util::jump_to('index.php?r=lms/tangerinelive/manage&id=' . $meetingId);
        }

        if (isset($_POST['okselector'])) {
            $user_selected = $user_selector->getSelection();

//            $user_already_selected = $this->model->getAccessList($meetingId);
//            $user_selected = array_diff($user_selected, $user_already_selected);

            $us_util = new UserSelectorUtil();
            $grouped_selection = $us_util->getInitialSelFromIdst($user_selected);


            if (count($user_selected) == 0) {
                Util::jump_to('index.php?r=lms/tangerinelive/manage&id=' . $meetingId);
            }

            if ($this->model->setAccessList($meetingId, $grouped_selection)) {
                Notification::success('Participants added.');
                Util::jump_to('index.php?r=lms/tangerinelive/manage&id=' . $meetingId);
            }

            Notification::error('Unable to save participant selection.');
            Util::jump_to('index.php?r=lms/tangerinelive/manage&id=' . $meetingId);
        }
        else {
            $user_selector->show_user_selector = true;
            $user_selector->show_group_selector = true;
            $user_selector->show_orgchart_selector = true;

            $user_selector->requested_tab = PEOPLEVIEW_TAB;
            $current_selections = $this->model->getAccessList($meetingId);
            $user_selector->resetSelection($current_selections);

            $user_selector->setUserFilter('exclude', [$this->acl_man->getAnonymousId()]);
            $arr_idst = $this->acl_man->getGroupsIdstFromBasePath('/framework/level/admin');
            $user_selector->setUserFilter('group', $arr_idst);

            $this->render('add_participants', ['meetingId' => $meetingId,
                'user_selector' => $user_selector,
                'model' => $this->model,
            ]);
        }
    }

    /**
     * Remove participant(s) from a meeting
     * Supports both single and bulk deletion
     */
    public function removeparticipant()
    {
        $meetingId = isset($this->requestObj['meeting_id']) ? (int)$this->requestObj['meeting_id'] : 0;
        $action = isset($this->requestObj['action']) ? trim((string)$this->requestObj['action']) : 'single';

        if ($meetingId <= 0) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $meeting = $this->model->getMeetingById($meetingId);
        if (empty($meeting)) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        if (!$this->model->canManageMeeting($meetingId)) {
            $this->logAuthorizationDenial('removeparticipant', $meetingId);
            Notification::error('You do not have permission to manage this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        if ($action === 'bulk') {
            // Bulk delete
            $participantIds = isset($this->requestObj['participants']) && is_array($this->requestObj['participants'])
                ? $this->requestObj['participants']
                : [];

            if (empty($participantIds)) {
                Notification::warning('No participants selected.');
                Util::jump_to('index.php?r=lms/tangerinelive/manage&id=' . $meetingId);
                return null;
            }

            $result = $this->model->removeBulkParticipants($meetingId, $participantIds);

            if (!empty($result['success'])) {
                $count = isset($result['removed_count']) ? (int)$result['removed_count'] : count($participantIds);
                Notification::success('Removed ' . $count . ' participant(s) from the meeting.');
            } else {
                Notification::error(isset($result['message']) ? $result['message'] : 'Unable to remove participants.');
            }
        } else {
            // Single delete
            $userId = isset($this->requestObj['user_id']) ? (int)$this->requestObj['user_id'] : 0;
            $accessType = isset($this->requestObj['access_type']) ? trim((string)$this->requestObj['access_type']) : 'user';

            if ($userId <= 0) {
                Notification::error('Invalid participant.');
                Util::jump_to('index.php?r=lms/tangerinelive/manage&id=' . $meetingId);
                return null;
            }

            $result = $this->model->removeMeetingAccess($meetingId, $userId, $accessType);

            if ($result) {
                Notification::success('Participant removed from the meeting.');
            } else {
                Notification::error('Unable to remove participant.');
            }
        }

        Util::jump_to('index.php?r=lms/tangerinelive/manage&id=' . $meetingId);
        return null;
    }

    /**
     * Join a meeting - provides the interface for users to join a conference
     */
    public function join()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $providerMeetingId = isset($this->queryString['m']) ? trim((string)$this->queryString['m']) : '';

        if ($providerMeetingId === '') {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $meeting = $this->model->getMeetingByProviderMeetingId($providerMeetingId);
        if (empty($meeting)) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $currentUserId = $currentUser ? (int) $currentUser->getIdST() : 0;

        if (!$this->model->canAccessMeeting((int) $meeting['id'], $currentUserId)) {
            $this->logAuthorizationDenial('join', (int) $meeting['id'], $currentUserId);
            Notification::error('You do not have permission to join this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $status = strtolower(trim((string) ($meeting['status'] ?? 'scheduled')));
        if ($status === 'cancelled') {
            Notification::error('This meeting has been cancelled.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $meetingTimezone = $meeting['timezone'] ?? 'UTC';
        $formattedStartTime = $this->model->formatMeetingDateTime($meeting['start_time'] ?? '', $meetingTimezone);
        $formattedEndTime = $this->model->formatMeetingDateTime($meeting['end_time'] ?? '', $meetingTimezone);
        $formattedDuration = $this->model->formatDurationAsHumanReadable((int) ($meeting['scheduled_duration_minutes'] ?? 0));
        $formattedProvider = $this->model->getFormattedProviderName($meeting['provider'] ?? '');
        $providerIconUrl = $this->model->getProviderIconUrl($meeting['provider'] ?? '');

        $currentUserName = '';
        $currentUserEmail = '';
        if ($currentUser) {
            $currentUserName = (string) ($currentUser->getFullName() ?? '');
            $currentUserName = trim($currentUserName);
            if ($currentUserName === '') {
                $currentUserName = (string) $currentUser->getUserName();
            }
            $currentUserEmail = (string) ($currentUser->getEmail() ?? '');
        }

        return $this->render('join', [
            'meeting' => $meeting,
            'providerMeetingId' => $providerMeetingId,
            'formattedProvider' => $formattedProvider,
            'providerIconUrl' => $providerIconUrl,
            'formattedStartTime' => $formattedStartTime,
            'formattedEndTime' => $formattedEndTime,
            'formattedDuration' => $formattedDuration,
            'currentUserId' => $currentUserId,
            'currentUserName' => $currentUserName,
            'currentUserEmail' => $currentUserEmail,
        ]);
    }

    public function updateattendance()
    {
        try {
            // Parse JSON body when Content-Type: application/json
            $req = $this->requestObj;
            if (empty($req)) {
                $raw = file_get_contents('php://input');
                $json = json_decode($raw, true);
                if (is_array($json)) {
                    $req = $json;
                }
            }

            // Get the action and validate it
            $action = isset($req['action']) ? trim((string)$req['action']) : '';
            if ($action !== 'updateAttendance') {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid action.']);
                exit;
            }

            // Extract request parameters
            $userId = isset($req['userId']) ? (int)$req['userId'] : 0;
            $participantId = isset($req['participantId']) ? trim((string)$req['participantId']) : '';
            $meetingId = isset($req['meetingId']) ? (int)$req['meetingId'] : 0;
            $status = isset($req['status']) ? trim((string)$req['status']) : '';
            $timestamp = isset($req['timestamp']) ? trim((string)$req['timestamp']) : '';

            // Validate required fields
            if ($userId <= 0 || $meetingId <= 0 || empty($status)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Missing required parameters.']);
                exit;
            }

            // Verify the current user matches the user being updated (security check)
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $currentUserId = $currentUser ? (int)$currentUser->getIdST() : 0;

            if ($currentUserId !== $userId) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
                exit;
            }

            // Verify user has access to the meeting
            if (!$this->model->canAccessMeeting($meetingId, $userId)) {
                $this->logAuthorizationDenial('updateattendance', $meetingId, $userId);
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'You do not have access to this meeting.']);
                exit;
            }

            // Handle attendance update based on status
            if ($status === 'joined') {
                $result = $this->model->recordUserJoined($meetingId, $userId, $timestamp, $participantId);
            } elseif ($status === 'left') {
                $result = $this->model->recordUserLeft($meetingId, $userId, $timestamp, $participantId);
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid status value.']);
                exit;
            }

            if ($result) {
                http_response_code(200);
                echo json_encode(['success' => true, 'message' => 'Attendance updated successfully.']);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Failed to update attendance.']);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
        }

        exit;
    }

    public function meetingRoom(){
         Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $providerMeetingId = isset($this->queryString['id']) ? trim((string)$this->queryString['id']) : '';

        if ($providerMeetingId === '') {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $meeting = $this->model->getMeetingByProviderMeetingId($providerMeetingId);
        if (empty($meeting)) {
            Notification::error('Meeting not found.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $currentUserId = $currentUser ? (int) $currentUser->getIdST() : 0;

        if (!$this->model->canAccessMeeting((int) $meeting['id'], $currentUserId)) {
            $this->logAuthorizationDenial('meetingRoom', (int) $meeting['id'], $currentUserId);
            Notification::error('You do not have permission to join this meeting.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $status = strtolower(trim((string) ($meeting['status'] ?? 'scheduled')));
        if ($status === 'cancelled') {
            Notification::error('This meeting has been cancelled.');
            Util::jump_to('index.php?r=lms/tangerinelive/show');
            return null;
        }

        $meetingTimezone = $meeting['timezone'] ?? 'UTC';
        $formattedStartTime = $this->model->formatMeetingTime($meeting['start_time'] ?? '', $meetingTimezone);
        $formattedEndTime = $this->model->formatMeetingTime($meeting['end_time'] ?? '', $meetingTimezone);
        $formattedDuration = $this->model->formatDurationAsHumanReadable((int) ($meeting['scheduled_duration_minutes'] ?? 0));
        $formattedProvider = $this->model->getFormattedProviderName($meeting['provider'] ?? '');
        $isSuperAdmin = isSuperAdmin();

        $currentUserName = '';
        $currentUserEmail = '';
        if ($currentUser) {
            $currentUserName = (string) ($currentUser->getFullName() ?? '');
            $currentUserName = trim($currentUserName);
            if ($currentUserName === '') {
                $currentUserName = (string) $currentUser->getUserName();
            }
            $currentUserEmail = (string) ($currentUser->getEmail() ?? '');
        }

        $provider = strtolower($meeting['provider'] ?? '');

        $viewMap = [
            'jitsimeet' => 'meeting_room_jitsi',
            'zoom' => 'meeting_room_zoom',
            'msteams' => 'meeting_room_teams',
        ];

        $viewName = isset($viewMap[$provider]) ? $viewMap[$provider] : 'meeting_room_default';

        return $this->render($viewName, [
            'meeting' => $meeting,
            'providerMeetingId' => $providerMeetingId,
            'formattedProvider' => $formattedProvider,
            'formattedStartTime' => $formattedStartTime,
            'formattedEndTime' => $formattedEndTime,
            'formattedDuration' => $formattedDuration,
            'currentUserId' => $currentUserId,
            'currentUserName' => $currentUserName,
            'currentUserEmail' => $currentUserEmail,
            'isSuperAdmin' => $isSuperAdmin,
            'model' => $this->model,
        ]);
    }
}
