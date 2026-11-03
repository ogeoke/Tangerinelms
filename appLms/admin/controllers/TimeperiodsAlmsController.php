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

class TimeperiodsAlmsController extends AlmsController
{
    protected $model;
    protected $json;
    protected $permissions;

    /*
     * initialize the class
     */
    public function init()
    {
        parent::init();
        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->model = new TimeperiodsAlms();
        $this->permissions = [
            'view' => checkPerm('view', true, 'timeperiods', 'lms'),
            'add' => checkPerm('mod', true, 'timeperiods', 'lms'),
            'mod' => checkPerm('mod', true, 'timeperiods', 'lms'),
            'del' => checkPerm('mod', true, 'timeperiods', 'lms'),
        ];
    }

    protected function _getMessage($code)
    {
        $message = '';
        switch ($code) {
            case 'no permission': $message = ''; break;
        }

        return $message;
    }

    //--- operative methods ------------------------------------------------------

    /*
     * show the periods table
     */
    public function showTask()
    {
        if (!$this->permissions['view']) {
            return;
        }

        //we will need some date input fields in popups; since we can't declare them
        //in an ajax response (for the moment), than prepare here the necessary script
        Form::loadDatefieldScript();

        //prepare view to render
        $params = [
            'permissions' => $this->permissions,
        ];
        $this->render('show', $params);
    }

    /*
     * requests table records
     */
    public function gettimeperiodslistTask()
    {
        if (!$this->permissions['view']) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getMessage('no permission')]);

            return;
        }

        //read input data (table parameters and filter)
        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem'));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');

        $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');
        $searchFilter = [
            'text' => $filter_text,
            //... TO DO: make dates filtrable too
        ];

        //calculate total records to display
        $total = $this->model->getTimePeriodsTotal($searchFilter);
        if ($startIndex >= $total) {
            if ($total < $results) {
                $startIndex = 0;
            } else {
                $startIndex = $total - $results;
            }
        }

        //get records from DB and format data
        $list = $this->model->getTimePeriodsList($startIndex, $results, $sort, $dir, $searchFilter);
        $output_records = [];
        if (is_array($list) && count($list) > 0) {
            foreach ($list as $record) {
                $output_records[] = [
                    'id' => (int) $record->id_period,
                    'title' => Layout::highlight($record->title, $filter_text),
                    'label' => Layout::highlight($record->label, $filter_text),
                    'start_date' => Format::date($record->start_date, 'date'),
                    'end_date' => Format::date($record->end_date, 'date'),
                    'mod' => 'ajax.adm_server.php?r=alms/timeperiods/mod&id=' . (int) $record->id_period,
                    'del' => 'ajax.adm_server.php?r=alms/timeperiods/del&id=' . (int) $record->id_period,
                ];
            }
        }

        //prepare the output for the datatable
        $output = [
            'totalRecords' => $total,
            'startIndex' => $startIndex,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => $rowsPerPage,
            'results' => count($output_records),
            'records' => $output_records,
        ];

        echo $this->json->encode($output);
    }

    /*
     * create the mask to add a new time period
     */
    public function addTask()
    {
        if (!$this->permissions['add']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $this->render('add', [
            'json' => $this->json,
        ]);
    }

    /*
     * create the mask to edit a new time period
     */
    public function modTask()
    {
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id = Tangerine365\lib\Get::req('id', DOTY_INT, 0);

        //check if specified period is valid
        if ($id <= 0) {
            //if invalid, output an error message
            $output = [
                'success' => false,
                'message' => Lang::t('_INVALID_PERIOD_SPECIFIED'),
            ];
            echo $this->json->encode($output);
        } else {
            //extract DB data by id
            $record = $this->model->getTimePeriod($id);

            //render the dialog content
            $this->render('mod', [
                'id' => $id,
                'title' => $record->title,
                'start_date' => $record->start_date,
                'end_date' => $record->end_date,
                'json' => $this->json,
            ]);
        }
    }

    public function addactionTask()
    {
        if (!$this->permissions['add']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        //prepare output variable
        $output = ['success' => false];

        $title = Tangerine365\lib\Get::req('title', DOTY_STRING, '');
        $start_date = Tangerine365\lib\Get::req('start_date', DOTY_STRING, '');
        $end_date = Tangerine365\lib\Get::req('end_date', DOTY_STRING, '');

        $start_date = Format::pickerToDb($start_date, 'date');
        $end_date = Format::pickerToDb($end_date, 'date');
        if (strtotime($start_date) > strtotime($end_date)) {
            $output = ['success' => false, 'message' => 'Invalid date interval: Start date cannot be after End date.'];
            echo $this->json->encode($output);
            return;
        }
        //prepare parameters object
        $params = new stdClass();
        $params->title = $title;
        $params->start_date = $start_date;
        $params->end_date = $end_date;

        //update data in DB
        $output['success'] = $this->model->createTimePeriod($params);
        $this->auditTimePeriod('Time Period Creation', 'Time period created', 'time_period.created', null, $title, (bool) $output['success'], [], ['Start Date' => $start_date, 'End Date' => $end_date]);
        echo $this->json->encode($output);
    }

    public function modactionTask()
    {
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        //prepare output variable
        $output = ['success' => false];

        //read inputs and validate data
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        if ($id <= 0) {
            echo $this->json->encode($output);

            return;
        }

        $title = Tangerine365\lib\Get::req('title', DOTY_STRING, '');
        $start_date = Tangerine365\lib\Get::req('start_date', DOTY_STRING, '');
        $end_date = Tangerine365\lib\Get::req('end_date', DOTY_STRING, '');

        $start_date = Format::pickerToDb($start_date, 'date');
        $end_date = Format::pickerToDb($end_date, 'date');
        if (strtotime($start_date) > strtotime($end_date)) {
            $output = ['success' => false, 'message' => 'Invalid date interval: Start date cannot be after End date.'];
            echo $this->json->encode($output);
            return;
        }
        //prepare parameters object
        $params = new stdClass();
        $params->id = $id;
        $params->title = $title;
        $params->start_date = $start_date;
        $params->end_date = $end_date;

        //update data in DB
        $old_record = $this->model->getTimePeriod($id);
        $output['success'] = $this->model->updateTimePeriod($params);
        $this->auditTimePeriod('Time Period Edit', 'Time period updated', 'time_period.updated', $id, $title, (bool) $output['success'], \Tangerine365\lib\Audit\AuditLog::diff(
            ['title' => $old_record->title ?? '', 'start_date' => $old_record->start_date ?? '', 'end_date' => $old_record->end_date ?? ''],
            ['title' => $title, 'start_date' => $start_date, 'end_date' => $end_date]
        ));
        echo $this->json->encode($output);
    }

    /**
     * Audit event for a time period change.
     */
    private function auditTimePeriod($action, $summary, $eventType, $id, $title, $ok, array $changes = [], array $context = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'course',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('time_period', $id, $title),
            'changes' => $changes,
            'context' => array_filter($context),
        ]);
    }

    public function delTask()
    {
        if (!$this->permissions['del']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        //prepare output variable
        $output = ['success' => false];

        $id = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        if ($id <= 0) {
            echo $this->json->encode($output);

            return;
        }

        //delete data in DB
        $old_record = $this->model->getTimePeriod($id); // read before it is deleted
        $output['success'] = $this->model->deleteTimePeriod($id);
        $this->auditTimePeriod('Time Period Deletion', 'Time period deleted', 'time_period.deleted', $id, $old_record->title ?? '', (bool) $output['success']);
        echo $this->json->encode($output);
    }
}
