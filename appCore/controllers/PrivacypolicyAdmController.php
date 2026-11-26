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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class PrivacypolicyAdmController extends AdmController
{
    protected $db = null;
    protected $model = null;
    protected $json = null;
    protected $permissions;
    public $link = 'adm/privacypolicy';

    public function init()
    {
        parent::init();
        $this->requireBaseSuperAdmin(); // privacy policies are platform-wide, not for tenant admins
        require_once _base_ . '/lib/lib.json.php';
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->model = new PrivacypolicyAdm();
        $this->json = new Services_JSON();
        $this->permissions = [
            'view' => checkPerm('view', true, 'privacypolicy'),					//view module
            'add' => checkPerm('mod', true, 'privacypolicy'),						//create policies
            'mod' => checkPerm('mod', true, 'privacypolicy'),						//edit policies
            'del' => checkPerm('del', true, 'privacypolicy'),						//delete policies
        ];
    }

    protected function _getErrorMessage($code)
    {
        $message = '';

        switch ($code) {
            case 'no permission': $message = "You don't have permission to do this."; break;
            case 'success': $message = Lang::t('_OPERATION_SUCCESSFUL', 'standard'); break;
            case 'failure': $message = Lang::t('_OPERATION_FAILURE', 'standard'); break;
            default: $message = Lang::t('_OPERATION_FAILURE', 'standard'); break;
        }

        return $message;
    }

    /*
     * load the groups management page
     */
    public function show()
    {
        Yuilib::load('tabview,selector');
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);

        $this->render('show', [
            'permissions' => $this->permissions,
            'result_message' => '',
            'filter_text' => '',
        ]);
    }

    /**
     * extract the data to load into policiess table.
     */
    public function gettabledataTask()
    {
        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem'));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');
        $filter = Tangerine365\lib\Get::req('filter', DOTY_STRING, '');

        //get total from database and validate the results count
        $total = $this->model->getPoliciesTotal($filter);
        if ($startIndex >= $total) {
            if ($total < $results) {
                $startIndex = 0;
            } else {
                $startIndex = $total - $results;
            }
        }

        $pagination = [
            'startIndex' => $startIndex,
            'results' => $results,
            'sort' => $sort,
            'dir' => $dir,
        ];

        $list = $this->model->getPoliciesList($pagination, $filter);

        //format models' data
        $records = [];
        if (is_array($list)) {
            foreach ($list as $record) {
                $records[] = [
                    'id' => (int) $record->id_policy,
                    'name' => highlightText($record->name, $filter),
                    'is_assigned' => $record->is_assigned,
                    //'mod' => 'ajax.adm_server.php?r=adm/privacypolicy/mod&id='.(int)$record->id_policy,
                    'mod' => '<a href="index.php?r=adm/privacypolicy/mod&id=' . (int) $record->id_policy . '">' . Tangerine365\lib\Get::sprite('subs_mod', Lang::t('_MOD', 'standard')) . '</a>',
                    'del' => 'ajax.adm_server.php?r=adm/privacypolicy/del&id=' . (int) $record->id_policy,
                ];
            }
        }

        if (is_array($records)) {
            $output = [
                'startIndex' => $startIndex,
                'recordsReturned' => count($records),
                'sort' => $sort,
                'dir' => $dir,
                'totalRecords' => $total, //$this->model->getTotalGroups($filter),
                'pageSize' => $rowsPerPage,
                'records' => $records,
            ];
        } else {
            $output['success'] = false;
        }

        echo $this->json->encode($output);
    }

    /**
     * delete a policy.
     */
    public function delTask()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['del']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id_policy = Tangerine365\lib\Get::req('id', DOTY_INT, -1);
        $auditPolicyName = $id_policy > 0 ? $this->model->getPolicyName($id_policy) : null;
        $output['success'] = ($id_policy > 0 ? $this->model->deletePolicy($id_policy) : false);
        if ($output['success']) {
            \Tangerine365\lib\Audit\AuditLog::record('Privacy Policy Deletion', [
                'summary' => 'Privacy policy deleted',
                'event_type' => 'privacy_policy.deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('privacy_policy', $id_policy, $auditPolicyName, ['label' => 'Privacy Policy']),
            ]);
        }
        echo $this->json->encode($output);
    }

    public function addTask()
    {
        //check permissions
        if (!$this->permissions['add']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $this->render('policy_editmask', []);

        /*
        $params = array(
            'success' => true,
            'header' => Lang::t('_ADD', 'standard'),
            'body' =>  ob_get_clean()
        );

        @ob_start();
        echo $this->json->encode($params);
          */
    }

    /**
     * insert in DB the data submitted from the add dialog.
     */
    public function add_actionTask()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['add']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];
        $name = Tangerine365\lib\Get::req('name', DOTY_STRING, '');
        $translations = Tangerine365\lib\Get::req('translation', DOTY_MIXED, false);

        $res = $this->model->createPolicy($name, $translations);
        $output = ['success' => $res ? true : false];
        if ($res) {
            \Tangerine365\lib\Audit\AuditLog::record('Privacy Policy Creation', [
                'summary' => 'Privacy policy created',
                'event_type' => 'privacy_policy.created',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('privacy_policy', is_numeric($res) ? $res : null, $name, ['label' => 'Privacy Policy']),
            ]);
        }

        echo $this->json->encode($output);

        //   $this->render('show', $output);

        Util::jump_to('index.php?r=adm/privacypolicy/show&res=' . $res);
    }

    /**
     * produces the form to load into modify dialog.
     */
    public function modTask()
    {
        //check permissions
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id_policy = Tangerine365\lib\Get::req('id', DOTY_INT, -1);
        if ($id_policy <= 0) {
            $output = [
                'success' => false,
                'message' => UIFeedback::perror($this->_getErrorMessage('failure')),
            ];
            echo $this->json->encode($output);

            return;
        }

        //retrieve category info (name and translations
        $info = $this->model->getPolicyInfo($id_policy);

        $this->render('policy_editmask', [
            'id_policy' => $id_policy,
            'name' => $info->name,
            'is_default' => $info->is_default,
            'translations' => $info->translations,
        ]);

        /*
        $params = array(
          'success' => true,
          'header' => Lang::t('_MOD', 'standard'),
          'body' =>  ob_get_clean()
        );
        @ob_start();
        echo $this->json->encode($params);
        */
    }

    /**
     * modify the data submitted from modify dialog.
     */
    public function mod_action()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];
        $id_policy = Tangerine365\lib\Get::req('id_policy', DOTY_INT, -1);
        $name = Tangerine365\lib\Get::req('name', DOTY_STRING, '');
        $is_default = Tangerine365\lib\Get::req('is_default', DOTY_INT, 0);
        $reset_policy = Tangerine365\lib\Get::req('reset_policy', DOTY_INT, 0);
        $translations = Tangerine365\lib\Get::req('translation', DOTY_MIXED, false);


        $auditOldName = $this->model->getPolicyName($id_policy);
        $auditOldDefault = $this->model->getPolicyIsDefault($id_policy);
        $res = $this->model->updatePolicy($id_policy, $name, $is_default, $reset_policy, $translations);
        $output = ['success' => $res ? true : false];
        if ($res) {
            \Tangerine365\lib\Audit\AuditLog::record('Privacy Policy Edit', [
                'summary' => 'Privacy policy updated',
                'event_type' => 'privacy_policy.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('privacy_policy', $id_policy, $name, ['label' => 'Privacy Policy']),
                'changes' => \Tangerine365\lib\Audit\AuditLog::diff(
                    ['name' => $auditOldName, 'is_default' => $auditOldDefault],
                    ['name' => $name, 'is_default' => $is_default],
                    ['values' => ['is_default' => ['0' => 'No', '1' => 'Yes']]]
                ),
                'context' => ['Users Must Accept Again' => $reset_policy ? 'yes' : 'no', 'Translations Saved' => is_array($translations) ? count($translations) : 0],
            ]);
        }

        echo $this->json->encode($output);

        Util::jump_to('index.php?r=adm/privacypolicy/show&res=' . $res);
    }

    public function assignTask()
    {
        $id_policy = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        if ($id_policy <= 0) {
            //...
        }

        $selection = $this->model->getSelectedOrgchart($id_policy);
        $already_assigned = $this->model->getAlreadyAssignedOrgchart();

        $this->render('assign_dialog', [
            'id_policy' => $id_policy,
            'selection' => $selection,
            'already_assigned' => array_values(array_diff($already_assigned, $selection)),
        ]);

        $body = ob_get_clean();
        @ob_start();

        $output = [
            'success' => true,
            'header' => ucfirst(Lang::t('_ASSIGN_POLICY', 'privacypolicy')),
            'body' => $body,
            'selection' => $selection,
            'disabled' => array_values(array_diff($already_assigned, $selection)),
        ];
        echo $this->json->encode($output);
    }

    public function assign_actionTask()
    {
        $id_policy = Tangerine365\lib\Get::req('id_policy', DOTY_INT, 0);
        $selection = Tangerine365\lib\Get::req('selection', DOTY_STRING, '');
        $old_selection = Tangerine365\lib\Get::req('old_selection', DOTY_STRING, '');

        $output = [];

        $selection = str_replace(',,', ',', $selection);
        if ($selection[0] == ',') {
            $selection = substr($selection, 1);
        }

        if ($selection != '') {
            $list = explode(',', $selection);
            if (!empty($list)) {
                $res = $this->model->setOrgchartAssignment($id_policy, $list);
                $output['success'] = $res ? true : false;
                if ($res) {
                    \Tangerine365\lib\Audit\AuditLog::record('Privacy Policy Assignment', [
                        'summary' => 'Privacy policy assigned to organization chart nodes',
                        'event_type' => 'privacy_policy.updated',
                        'category' => 'settings',
                        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('privacy_policy', $id_policy, $this->model->getPolicyName($id_policy), ['label' => 'Privacy Policy']),
                        'context' => ['Org Chart Nodes' => implode(', ', $list)],
                    ]);
                }
            }
        } elseif (!empty($old_selection)) {
            // if we are unselecting an item we doesn't return the
            // error in case the (new) selection is empty:
            $res = $this->model->resetOrgchartAssignment($id_policy, $list);
            $output['success'] = true;
            \Tangerine365\lib\Audit\AuditLog::record('Privacy Policy Assignment', [
                'summary' => 'Privacy policy unassigned from organization chart nodes',
                'event_type' => 'privacy_policy.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('privacy_policy', $id_policy, $this->model->getPolicyName($id_policy), ['label' => 'Privacy Policy']),
                'context' => ['Previous Org Chart Nodes' => $old_selection],
            ]);
        }
        echo $this->json->encode($output);
    }
}
