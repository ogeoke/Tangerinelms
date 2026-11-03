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

class EditionAlmsController extends AlmsController
{
    public $name = 'classroom';

    protected $json;
    protected $acl_man;

    protected $data;

    protected $permissions;

    protected $base_link_course;
    protected $base_link_edition;
    protected $base_link_subscription;

    public function init()
    {
        checkPerm('view', false, 'course', 'lms');
        require_once _base_ . '/lib/lib.json.php';

        $this->json = new Services_JSON();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $this->base_link_course = 'alms/course';
        $this->base_link_edition = 'alms/edition';
        $this->base_link_subscription = 'alms/subscription';

        $this->permissions = [
            'view' => checkPerm('view', true, 'course', 'lms'),
            'add' => checkPerm('add', true, 'course', 'lms'),
            'mod' => checkPerm('mod', true, 'course', 'lms'),
            'del' => checkPerm('del', true, 'course', 'lms'),
            'moderate' => checkPerm('moderate', true, 'course', 'lms'),
            'subscribe' => checkPerm('subscribe', true, 'course', 'lms'),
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

    protected function _getBackLink()
    {
        if ($this->id_edition != 0) {
            return getBackUi('index.php?r=' . $this->base_link_edition . '/show&id_course=' . $this->id_course, Lang::t('_BACK', 'standard'));
        } elseif ($this->id_date != 0) {
            return getBackUi('index.php?r=' . $this->base_link_classroom . '/classroom&id_course=' . $this->id_course, Lang::t('_BACK', 'standard'));
        } else {
            return getBackUi('index.php?r=' . $this->base_link_course . '/show', Lang::t('_BACK', 'standard'));
        }
    }

    protected function show()
    {
        //Course info
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);

        $model = new EditionAlms($id_course);
        $this->render('show', [
            'back_link' => $this->_getBackLink(),
            'model' => $model,
            'permissions' => $this->permissions,
            'base_link_course' => $this->base_link_course,
            'base_link_edition' => $this->base_link_edition,
        ]);
    }

    protected function geteditionlist()
    {
        //Course info
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);

        //Datatable info
        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'userid');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

        $model = new EditionAlms($id_course);

        $total_edition = $model->getEditionNumber();
        $array_edition = $model->loadEdition($start_index, $results, $sort, $dir);

        $result = ['totalRecords' => $total_edition,
                            'startIndex' => $start_index,
                            'sort' => $sort,
                            'dir' => $dir,
                            'rowsPerPage' => $results,
                            'results' => count($array_edition),
                            'records' => $array_edition, ];

        $this->data = $this->json->encode($result);

        echo $this->data;
    }

    public function add()
    {
        if (!$this->permissions['add']) {
            $this->render('invalid', [
                'message' => $this->_getMessage('no permission'),
                'back_url' => 'index.php?r=alms/communication/show',
            ]);

            return;
        }

        require_once _lms_ . '/lib/lib.course.php';

        //Course info
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);

        $course_info = Man_Course::getCourseInfo($id_course);

        $model = new EditionAlms($id_course);

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=' . $this->base_link_edition . '/show&id_course=' . $model->getIdCourse());
        } elseif (isset($_POST['ins'])) {
            $ok = (bool)$model->addEdition(); // returns the insert result, not the new id
            $this->auditEdition('Edition Creation', 'Course edition created', 'edition.created', $id_course, $course_info, 0, Tangerine365\lib\Get::req('code', DOTY_MIXED, ''), Tangerine365\lib\Get::req('name', DOTY_MIXED, ''), $ok);
            if ($ok) {
                Util::jump_to('index.php?r=' . $this->base_link_edition . '/show&id_course=' . $model->getIdCourse() . '&result=ok');
            }
            Util::jump_to('index.php?r=' . $this->base_link_edition . '/show&id_course=' . $model->getIdCourse() . '&result=err_ins');
        } else {
            $this->render('add', [
                    'model' => $model,
                    'course_info' => $course_info,
                    'base_link_course' => $this->base_link_course,
                    'base_link_edition' => $this->base_link_edition,
            ]);
        }
    }

    public function edit()
    {
        if (!$this->permissions['mod']) {
            $this->render('invalid', [
                'message' => $this->_getMessage('no permission'),
                'back_url' => 'index.php?r=alms/communication/show',
            ]);

            return;
        }

        //Course info
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
        $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);

        $model = new EditionAlms($id_course, $id_edition);

        $edition_info = $model->getEditionInfo($id_edition);

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=' . $this->base_link_edition . '/show&id_course=' . $model->getIdCourse());
        } elseif (isset($_POST['mod'])) {
            $ok = (bool)$model->modEdition();
            $this->auditEdition('Edition Edit', 'Course edition updated', 'edition.updated', $id_course, null, $id_edition, Tangerine365\lib\Get::req('code', DOTY_MIXED, ''), Tangerine365\lib\Get::req('name', DOTY_MIXED, ''), $ok, \Tangerine365\lib\Audit\AuditLog::diff((array)$edition_info, ['code' => Tangerine365\lib\Get::req('code', DOTY_MIXED, ''), 'name' => Tangerine365\lib\Get::req('name', DOTY_MIXED, ''), 'date_begin' => Tangerine365\lib\Get::req('date_begin', DOTY_MIXED, ''), 'date_end' => Tangerine365\lib\Get::req('date_end', DOTY_MIXED, ''), 'max_par' => Tangerine365\lib\Get::req('max_par', DOTY_INT, 0), 'status' => Tangerine365\lib\Get::req('status', DOTY_INT, 0)]));
            if ($ok) {
                Util::jump_to('index.php?r=' . $this->base_link_edition . '/show&id_course=' . $model->getIdCourse() . '&result=ok');
            }
            Util::jump_to('index.php?r=' . $this->base_link_edition . '/show&id_course=' . $model->getIdCourse() . '&result=err_mod');
        } else {
            $this->render('edit', [
                    'model' => $model,
                    'edition_info' => $edition_info,
                    'base_link_course' => $this->base_link_course,
                    'base_link_edition' => $this->base_link_edition,
            ]);
        }
    }

    public function del()
    {
        if (!$this->permissions['del']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        if (Tangerine365\lib\Get::cfg('demo_mode')) {
            exit('Cannot del course during demo mode.');
        }

        //Course info
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
        $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);

        $model = new EditionAlms($id_course, $id_edition);

        $edition_info = $model->getEditionInfo($id_edition); // read before it is deleted
        $res = ['success' => $model->delEdition()];
        $this->auditEdition('Edition Deletion', 'Course edition deleted', 'edition.deleted', $id_course, null, $id_edition, $edition_info['code'] ?? '', $edition_info['name'] ?? '', (bool)$res['success']);

        $this->data = $this->json->encode($res);

        echo $this->data;
    }

    /**
     * Audit event for an edition change, with the course as resource.
     */
    private function auditEdition($action, $summary, $eventType, $id_course, $course_info, $id_edition, $code, $name, $ok, array $changes = [])
    {
        require_once _lms_ . '/lib/lib.course.php';
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'course',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course, $course_info ?: (Man_Course::getCourseInfo($id_course) ?: [])),
            'context' => array_filter(['Edition ID' => (int)$id_edition ?: '', 'Edition Code' => $code, 'Edition Name' => $name]),
            'changes' => $changes,
        ]);
    }
}
