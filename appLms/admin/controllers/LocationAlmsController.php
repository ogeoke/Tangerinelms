<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

/**
 * The Location controller class.
 *
 * This Controller is used to retrieve and manipulate all kind of
 * information about the classrooms and their locations (add-edit-delete).
 *
 * @since 4.0
 */
class LocationAlmsController extends AlmsController
{
    protected $json = false;
    protected $model = false;
    protected $perm = [];

    public function init()
    {
        parent::init();

        $this->json = new Services_JSON();
        $this->model = new LocationAlms();
        $this->perm = [
            'view' => checkPerm('view', true, 'location', 'lms'),
            'mod' => checkPerm('mod', true, 'location', 'lms'),
        ];
    }

    public function showTask()
    {
        $this->render('show', []);
    }

    public function addmask()
    {
        $location = new stdClass();
        $location->location = '';

        $this->render('location_form', ['location' => $location]);

        $params = [
            'success' => true,
            'header' => Lang::t('_ADD', 'standard'),
            'body' => ob_get_clean(),
        ];
        @ob_start();
        echo $this->json->encode($params);
    }

    public function getlocation()
    {
        $sortable = ['location'];

        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');

        $filter = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');

        if (!in_array($sort, $sortable)) {
            $sort = 'location';
        }
        switch ($dir) {
            case 'desc':
                    $dir = 'desc';

                break;
            default:
                    $dir = 'asc';

                break;
        }

        $location_list = $this->model->getLocationList($startIndex, $results, $sort, $dir, $filter);
        $total = $this->model->getLocationTotal($filter);

        //check if the user is a sub admin and has limited visibility on class locations
        $admin_locations = [];
        $ulevel = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($ulevel != ADMIN_GROUP_GODADMIN) {
            $amodel = false;
            switch ($ulevel) {
                case ADMIN_GROUP_ADMIN: $amodel = new AdminmanagerAdm();
                    break;
            }
            if ($amodel !== false) {
                $admin_locations = $amodel->loadClasslocationsSelection(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            }
        }

        foreach ($location_list as $i => $location) {
            if ($ulevel != ADMIN_GROUP_GODADMIN && !in_array($location->id_location, $admin_locations)) {
                $location->can_manage_classrooms = 0;
                $location->location_mod = false;
                $location->location_del = false;
            } else {
                $location->can_manage_classrooms = 1;
                $location->location_mod = ($this->perm['mod'] ? 'ajax.adm_server.php?r=alms/location/mod&amp;location=' . $location->id_location : false);
                $location->location_del = ($this->perm['mod'] ? 'ajax.adm_server.php?r=alms/location/del&amp;location=' . $location->id_location : false);
            }
        }

        $output = [
            'totalRecords' => $total,
            'startIndex' => $startIndex,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => 25,
            'results' => count($location_list),
            'records' => array_values($location_list),
        ];
        echo $this->json->encode($output);
    }

    protected function _canAdminLocation($id_user, $id_location)
    {
        //check if the user is a sub admin and has limited visibility on class locations
        $ulevel = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($ulevel == ADMIN_GROUP_GODADMIN) {
            return true;
        }

        $amodel = false;
        switch ($ulevel) {
            case ADMIN_GROUP_ADMIN: $amodel = new AdminmanagerAdm();
                break;
        }
        if ($amodel !== false) {
            $list = $amodel->loadClasslocationsSelection(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

            return in_array($id_location, $list);
        }

        return false;
    }

    public function mod()
    {
        $location = Tangerine365\lib\Get::req('location', DOTY_STRING, '');

        if ($location <= 0 || !$this->_canAdminLocation(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $location)) {
            $params = ['success' => false];
            echo $this->json->encode($params);

            return;
        }

        $location_b = $this->model->getLocation($location);

        $this->render('edit_form', ['location' => $location_b]);
        $params = [
            'success' => true,
            'header' => Lang::t('_MOD', 'standard'),
            'body' => ob_get_clean(),
        ];
        @ob_start();
        echo $this->json->encode($params);
    }

    public function updatelocation()
    {
        $location_id = Tangerine365\lib\Get::req('location_id', DOTY_STRING, '');
        $location_new = Tangerine365\lib\Get::req('location_new', DOTY_STRING, '');

        if ($location_new != '') {
            $old_location = $this->model->getLocation($location_id);
            $answ = $this->model->updateLocation($location_id, $location_new);
            $this->auditLocation('Location Edit', 'Classroom location updated', 'location.updated', 'location', $location_id, $location_new, (bool) $answ, \Tangerine365\lib\Audit\AuditLog::diff(
                ['location' => $old_location->location ?? ''],
                ['location' => $location_new],
                ['labels' => ['location' => 'Location']]
            ));

            $result = [
                'success' => $answ,
                'message' => ($answ ? '' : Lang::t('_OPERATION_FAILED', 'standard')),
            ];
            echo $this->json->encode($result);
        } else {
            Lang::t('_OPERATION_FAILED', 'standard');
        }
    }

    public function insertlocation()
    {
        $location = Tangerine365\lib\Get::req('location', DOTY_STRING, '');
        if ($location == '') {
            $result = ['success' => false, 'message' => Lang::t('_NO_TITLE', 'standard')];
            echo $this->json->encode($result);

            return;
        }
        $re = $this->model->insertLocation($location);
        $this->auditLocation('Location Creation', 'Classroom location created', 'location.created', 'location', null, $location, (bool) $re);

        $result = [
            'success' => $re,
            'message' => ($re ? '' : Lang::t('_OPERATION_FAILED', 'standard')),
        ];
        echo $this->json->encode($result);
    }

    public function delTask()
    {
        $location = Tangerine365\lib\Get::req('location', DOTY_STRING, '');

        if ($location <= 0 || !$this->_canAdminLocation(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $location)) {
            $params = ['success' => false];
            echo $this->json->encode($params);

            return;
        }

        $re = false;
        if ($location != '') {
            $old_location = $this->model->getLocation($location); // read before it is deleted
            $re = $this->model->delLocation($location);
            $this->auditLocation('Location Deletion', 'Classroom location deleted', 'location.deleted', 'location', $location, $old_location->location ?? '', (bool) $re);
        }
        $result = [
            'success' => $re,
            'message' => ($re ? '' : Lang::t('_OPERATION_FAILED', 'standard')),
        ];
        echo $this->json->encode($result);
    }

    public function listTask()
    {
        YuiLib::load('table');

        $location_id = Tangerine365\lib\Get::req('location_id', DOTY_STRING, Lang::get());

        $classroom_list = $this->model->getClassroomList();
        $module_list = $this->model->getModuleList();
        array_unshift($module_list, Lang::t('_ALL'));

        $language_list_diff = $language_list = $this->model->getLangCodeList();
        array_unshift($language_list_diff, Lang::t('_NONE'));

        $this->render('list', [
            'lang_code' => $lang_code,
            'module_list' => $module_list,
            'language_list' => $language_list,
            'language_list_diff' => $language_list_diff,
        ]);
    }

    public function show_classroom()
    {
        $id_location = Tangerine365\lib\Get::req('id_location', DOTY_INT, 0);
        $this->render('show_classroom',
                ['id_location' => $id_location]
        );
    }

    public function getclassroom()
    {
        $sortable = ['classroom'];

        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');

        $filter = Tangerine365\lib\Get::Req('filter_Text', DOTY_STRING, '');
        $id_location = Tangerine365\lib\Get::req('location_id', DOTY_INT, 0);

        $sort = 'lc.name';
        if (!in_array($sort, $sortable)) {
            switch ($dir) {
                case 'desc':
                    $dir = 'desc';
                 break;
                default:
                    $dir = 'asc';
                 break;
            }
        }
        $classroom_list = $this->model->getClassroomList($id_location, $startIndex, $results, $sort, $dir, $filter);

        $total = $this->model->getClassroomTotal($id_location, $filter);
        foreach ($classroom_list as $i => $classroom) {
            $classroom->classroom = $classroom->name;
            $classroom->classroom_mod = 'ajax.adm_server.php?r=alms/location/mod&amp;idClassroom=' . $classroom->name;
            $classroom->classroom_del = 'ajax.adm_server.php?r=alms/location/delClassroom&amp;idClassroom=' . $classroom->id_classroom;
        }

        $output = [
            'totalRecords' => $total,
            'startIndex' => $startIndex,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => 25,
            'results' => count($classroom_list),
            'records' => array_values($classroom_list),
        ];
        echo $this->json->encode($output);
    }

    /**
     * deletes an existing classroom.
     */
    public function delClassroomTask()
    {
        $classroom_id = Tangerine365\lib\Get::req('idClassroom', DOTY_INT, '');

        $re = false;
        if ($classroom_id != '') {
            $old_classroom = $this->model->getClassroomDetails($classroom_id); // read before it is deleted
            $re = $this->model->delClassroom($classroom_id);
            $this->auditLocation('Classroom Deletion', 'Classroom deleted', 'classroom.deleted', 'classroom', $classroom_id, $old_classroom->name ?? '', (bool) $re, [], ['Location ID' => $old_classroom->location_id ?? '']);
        }
        $result = [
            'success' => $re,
            'message' => ($re ? '' : Lang::t('_OPERATION_FAILED', 'standard')),
        ];
        echo $this->json->encode($result);
    }

    /**
     * Calls classroom_editmask.php to create a new classroom.
     */
    public function addclassroom()
    {
        $id_location = Tangerine365\lib\Get::req('id_location', DOTY_INT, 0);

        $this->render('classroom_editmask', [
            'id_location' => $id_location,
            '_is_editing' => false,
        ]);
    }

    /**
     * Called by classroom_editmask.php to create a new classroom.
     */
    public function insertclassroom()
    {
        $id_location = Tangerine365\lib\Get::req('id_location', DOTY_INT, 0);
        $id_classroom = Tangerine365\lib\Get::req('id_classroom', DOTY_INT, 0);
        $name = Tangerine365\lib\Get::Req('name', DOTY_STRING, '');
        $description = Tangerine365\lib\Get::Req('description', DOTY_MIXED, '');
        $room = Tangerine365\lib\Get::Req('room', DOTY_STRING, '');
        $street = Tangerine365\lib\Get::Req('street', DOTY_STRING, '');
        $city = Tangerine365\lib\Get::Req('city', DOTY_STRING, '');
        $state = Tangerine365\lib\Get::Req('state', DOTY_STRING, '');
        $zip_code = Tangerine365\lib\Get::Req('zip_code', DOTY_STRING, '');
        $phone = Tangerine365\lib\Get::Req('phone', DOTY_STRING, '');
        $fax = Tangerine365\lib\Get::Req('fax', DOTY_STRING, '');
        $capacity = Tangerine365\lib\Get::Req('capacity', DOTY_STRING, '');
        $disposition = Tangerine365\lib\Get::Req('disposition', DOTY_MIXED, '');
        $instrument = Tangerine365\lib\Get::Req('instrument', DOTY_MIXED, '');
        $available_instrument = Tangerine365\lib\Get::Req('available_instrument', DOTY_MIXED, '');
        $note = Tangerine365\lib\Get::Req('note', DOTY_MIXED, '');
        $responsable = Tangerine365\lib\Get::Req('responsable', DOTY_STRING, '');

        $re = $this->model->InsertClassroomMod($name, $description, $id_location, $room, $street, $city, $state, $zip_code, $phone, $fax, $capacity, $disposition, $instrument, $available_instrument, $note, $responsable);

        $result = [
            'success' => $re,
            'message' => ($re ? '' : Lang::t('_OPERATION_FAILED', 'standard')),
        ];
        echo $this->json->encode($result);
    }

    /**
     * Calls classroom_editmask.php to edit an existing classroom.
     */
    public function modclassroom()
    {
        $id_location = Tangerine365\lib\Get::req('id_location', DOTY_INT, 0);
        $id_classroom = Tangerine365\lib\Get::req('id_classroom', DOTY_INT, 0);

        if ($id_classroom != '') {
            $re = $this->model->getClassroomDetails($id_classroom);
        }

        $info = $re;

        $this->render('classroom_editmask', [
            'id_location' => $id_location,
            'id_classroom' => $id_classroom,
            'info' => $info,
            '_is_editing' => true,
        ]);
    }

    /**
     * Audit event for a classroom location / classroom change.
     */
    private function auditLocation($action, $summary, $eventType, $type, $id, $name, $ok, array $changes = [], array $context = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'course',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource($type, $id, $name),
            'changes' => $changes,
            'context' => array_filter($context),
        ]);
    }

    public function updateClassroom(){
        $this->modclassroom();
    }

    /**
     * Called by classroom_editmask.php to save modifies to a classroom.
     */
    public function saveclassroom()
    {
        $id_location = Tangerine365\lib\Get::req('id_location', DOTY_INT, 0);
        $idc = Tangerine365\lib\Get::req('id_classroom', DOTY_INT, 0);
        $name = Tangerine365\lib\Get::Req('name', DOTY_STRING, '');
        $description = Tangerine365\lib\Get::Req('description', DOTY_MIXED, '');
        $room = Tangerine365\lib\Get::Req('room', DOTY_STRING, '');
        $street = Tangerine365\lib\Get::Req('street', DOTY_STRING, '');
        $city = Tangerine365\lib\Get::Req('city', DOTY_STRING, '');
        $state = Tangerine365\lib\Get::Req('state', DOTY_STRING, '');
        $zip_code = Tangerine365\lib\Get::Req('zip_code', DOTY_STRING, '');
        $phone = Tangerine365\lib\Get::Req('phone', DOTY_STRING, '');
        $fax = Tangerine365\lib\Get::Req('fax', DOTY_STRING, '');
        $capacity = Tangerine365\lib\Get::Req('capacity', DOTY_STRING, '');
        $disposition = Tangerine365\lib\Get::Req('disposition', DOTY_MIXED, '');
        $instrument = Tangerine365\lib\Get::Req('instrument', DOTY_MIXED, '');
        $available_instrument = Tangerine365\lib\Get::Req('available_instrument', DOTY_MIXED, '');
        $note = Tangerine365\lib\Get::Req('note', DOTY_MIXED, '');
        $responsable = Tangerine365\lib\Get::Req('responsable', DOTY_STRING, '');

        $re = $this->model->UpdateClassroomMod($name, $description, $id_location, $room, $street, $city, $state, $zip_code, $phone, $fax, $capacity, $disposition, $instrument, $available_instrument, $note, $responsable, $idc);

        $result = [
            'success' => $re,
            'message' => ($re ? '' : Lang::t('_OPERATION_FAILED', 'standard')),
        ];
        echo $this->json->encode($result);
    }

    /**
     *  Calls classroom_editmask.php to edit an existing classroom.
     */
    public function show_calendar()
    {
        $id_classroom = Tangerine365\lib\Get::req('id_classroom', DOTY_INT, 0);

        $date_list = $this->model->getClassroomDates($id_classroom);

        $this->render('show_calendar', [
            'id_classroom' => $id_classroom,
            'date_list' => $date_list,
            'info' => $this->model->getClassroomDetails($id_classroom),
        ]);
    }

    public function getclassroomdates()
    {
        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');

        $date = Tangerine365\lib\Get::req('date_range', DOTY_STRING, '');
        $filter = Tangerine365\lib\Get::Req('filter_Text', DOTY_STRING, '');

        $id_classroom = Tangerine365\lib\Get::req('id_classroom', DOTY_INT, 0);

        if ($date == 'false') {
            $date = date('n-Y');
        }

        $date_list = $this->model->getClassroomDates2date($id_classroom, $date, $startIndex, $results, $sort, $dir, $filter);
        $date_list_total = $this->model->getClassroomDateTotalDate($id_classroom, $date);

        $output = [
            'totalRecords' => $date_list_total,
            'startIndex' => $startIndex,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => 25,
            'results' => count($date_list),
            'records' => (!empty($date_list) ? array_values($date_list) : []),
        ];
        echo $this->json->encode($output);
    }
}
