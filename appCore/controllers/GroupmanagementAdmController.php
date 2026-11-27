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

class GroupmanagementAdmController extends AdmController
{
    protected $db = null;
    protected $model = null;
    protected $json = null;
    protected $permissions;
    public $link = 'adm/groupmanagement';

    public function init()
    {
        parent::init();
        require_once _base_ . '/lib/lib.json.php';
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->model = new GroupmanagementAdm();
        $this->json = new Services_JSON();
        $this->permissions = [
            'view' => checkPerm('view', true, 'groupmanagement'),					//view module
            'add' => checkPerm('add', true, 'groupmanagement'),						//create groups
            'mod' => checkPerm('mod', true, 'groupmanagement'),						//edit groups
            'del' => checkPerm('del', true, 'groupmanagement'),						//delete groups
            'associate_user' => checkPerm('associate_user', true, 'groupmanagement'),	//add users/orgbranches/fncroles to the group
        ];
    }

    protected function _getErrorMessage($code)
    {
        $message = '';

        switch ($code) {
            case 'no permission':				$message = "You don't have permission to do this."; break;
            //...
            //case "server error":				$message = ""; break;
            case 'invalid input':				$message = ''; break;
            default:										$message = Lang::t('_OPERATION_FAILURE', 'standard'); break;
        }

        return $message;
    }

    /*
     * load the groups management page
     */
    public function show()
    {
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('adm') . '/views/groupmanagement/groupmanagement.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/widget/dialog/dialog.js', true, true);

        $this->render('show', [
            'permissions' => $this->permissions,
            'result_message' => '',
            'filter_text' => '',
        ]);
    }

    /*
     * Format group description in order to strip html tags and to fit it in the table's limited size
     */
    protected function _formatDescription($description, $length = 200)
    {
        $description = Util::purge($description); //strip html tags
        $description = stripslashes($description);
        $description = html_entity_decode($description, ENT_QUOTES);
        if (strlen($description) > $length) {
            $description = substr($description, 0, $length);
        }
        $description = htmlentities($description, ENT_QUOTES);

        return $description;
    }

    /*
     * extract the data to load into groups table
     */
    public function getdata()
    {
        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem'));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');
        $filter = Tangerine365\lib\Get::req('filter', DOTY_STRING, '');

        //get total from database and validate the results count
        $total = $this->model->getTotalGroups($filter);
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

        $list = $this->model->getGroupsList($pagination, $filter);

        //format models' data
        $records = [];
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        if (is_array($list)) {
            foreach ($list as $record) {
                $_groupid = $acl_man->relativeId($record->groupid);
                $_description = $this->_formatDescription($record->description);
                $records[] = [
                    'id' => (int) $record->idst,
                    'groupid' => highlightText($_groupid, $filter),
                    'description' => highlightText($_description, $filter),
                    'usercount' => $record->usercount,
                    'membercount' => $record->membercount,
                    'mod' => 'ajax.adm_server.php?r=adm/groupmanagement/mod&id=' . (int) $record->idst,
                    'del' => 'ajax.adm_server.php?r=adm/groupmanagement/del&id=' . (int) $record->idst,
                ];
            }
        }

        $output = [
            'startIndex' => $startIndex,
            'recordsReturned' => count($records),
            'sort' => $sort,
            'dir' => $dir,
            'totalRecords' => $total, //$this->model->getTotalGroups($filter),
            'pageSize' => $rowsPerPage,
            'records' => $records,
        ];

        echo $this->json->encode($output);
    }

    /*
     * produces the message to load into delete dialog
     */
    public function del()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['del']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id = Tangerine365\lib\Get::req('id', DOTY_INT, -1);
        $output['success'] = ($id > 0 ? $this->model->deleteGroup($id) : false);
        echo $this->json->encode($output);
    }

    /*
     * produces the form to load into modify dialog
     */
    public function mod()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, -1);

        if ($id > 0) {
            $action = 'ajax.adm_server.php?r=adm/groupmanagement/moddata&id=' . $id;
            $output['success'] = true;
            $output['action'] = $action;
            $output['header'] = Lang::t('_MOD');
            $output['body'] = $this->_getEditMask($id);
        } else {
            $output['success'] = false;
        }

        echo $this->json->encode($output);
    }

    /*
     * modify the data submitted from modify dialog
     */
    public function moddata()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id = Tangerine365\lib\Get::req('id', DOTY_INT, -1);

        $output = [];
        if ($id > 0) {
            $types = $this->model->getGroupTypes(true);

            $groupid = Tangerine365\lib\Get::req('groupid', DOTY_STRING, '');
            $description = Tangerine365\lib\Get::req('description', DOTY_STRING, '');
            $type = Tangerine365\lib\Get::req('type', DOTY_ALPHANUM, '');
            if (!in_array($type, $types)) {
                $type = $types['free'];
            }
            $show_on_platform = false;

            $info = [
                'groupid' => $groupid,
                'description' => $description,
                'type' => $type,
            ];
            if ($show_on_platform != false) {
                $info['show_on_platform'] = 'framework,lms,';
            }

            if (strlen($groupid) > 30) {
                $output = [
                    'success' => false,
                    'message' => 'Group name cannot exceed 30 characters.'
                ];
                echo $this->json->encode($output);
                return;
            }
            if (empty(trim($groupid)) || !preg_match('/^[a-zA-Z0-9_\-\s]+$/', $groupid)) {
                $output = [
                    'success' => false,
                    'message' => 'Invalid Characters Not Allowed In Group Name'
                ];
                echo $this->json->encode($output);
                return;
            }

            $res = $this->model->saveGroupInfo($id, $info);

            if ($res) {
                $output['success'] = true;
                $output['data'] = $info;
            } else {
                $output['success'] = false;
            }
        } else {
            $output['success'] = false;
        }

        echo $this->json->encode($output);
    }

    /*
     * breadcrumb links to a group's "Assign users" page: Groups > Assign users: <group name>
     * the sub-pages (selector, import) append their own last step
     */
    protected function _assignUsersCrumbs($id_group)
    {
        $group = $this->model->getGroupInfo($id_group, true);

        return [
            ['label' => Lang::t('_GROUPS', 'admin_directory'), 'url' => 'index.php?r=adm/groupmanagement/show'],
            ['label' => Lang::t('_ASSIGN_USERS', 'admin_directory') . ': ' . \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($group->groupid), 'url' => 'index.php?r=adm/groupmanagement/show_users&amp;id=' . $id_group],
        ];
    }

    /*
     * modify users assigned to the group
     */
    public function assignmembers()
    {
        $id = Tangerine365\lib\Get::req('id_group', DOTY_INT, -1);

        $base_url = 'index.php?r=adm/groupmanagement/';
        $back_url = $base_url . 'show_users&id=' . (int) $id;
        $jump_url = $base_url . 'assignmembers';
        $next_url = $base_url . 'show_users&id=' . (int) $id;

        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['associate_user']) {
            Util::jump_to($back_url);
        }

        if ($id > 0) {
            $acl = \Tangerine365\lib\Tangerine365::getAcl();
            $selector = new UserSelector();

            $cancel = Tangerine365\lib\Get::req('cancelselector', DOTY_MIXED, false);
            $save = Tangerine365\lib\Get::req('okselector', DOTY_MIXED, false);

            if ($cancel) {
                Util::jump_to($back_url);
            } elseif ($save) {
                $selection = $selector->getSelection();
                $res = $this->model->saveGroupMembers($id, $selection);
                // apply rules
                $enrollrules = new EnrollrulesAlms();
                $enrollrules->applyRulesMultiLang('_LOG_USERS_TO_GROUP', $selection, false, $id);

                Util::jump_to($next_url . ($res ? '&res=ok_assignuser' : '&res=err_assignuser'));
            } else {
                $selector->show_user_selector = true;
                $selector->show_group_selector = true;
                $selector->show_orgchart_selector = true;
                $selector->show_fncrole_selector = false;

                if (Tangerine365\lib\Get::req('is_updating', DOTY_INT, false)) {
                } else {
                    $members = $this->model->getGroupMembers($id);
                    $selector->requested_tab = PEOPLEVIEW_TAB;
                    $selector->resetSelection($members);
                }
                $selector->addFormInfo(
                    Form::getHidden('is_updating', 'is_updating', 1) .
                    Form::getHidden('id_group', 'id_group', $id)
                );
                // the user selector still takes a getTitleArea-style title (url => label, then the title)
                $sel_title = array_merge(array_column($this->_assignUsersCrumbs($id), 'label', 'url'), [
                    trim(Lang::t('_MULTIUSERSELECTOR_TITLE', 'standard'), ': '),
                ]);
                $selector->loadSelector(Util::str_replace_once('&', '&amp;', $jump_url),
                    $sel_title,
                    '',
                    true);
            }
        } else {
        }
    }

    protected function _getEditMask($idst = false)
    {
        require_once _base_ . '/lib/lib.form.php';
        $group_types = $this->model->getGroupTypes(true);
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        if ($idst > 0) {
            $group_info = $this->model->getGroupInfo($idst);
            $action = 'ajax.adm_server.php?r=adm/groupmanagement/moddata&id=' . $idst;
        } else {
            $action = 'ajax.adm_server.php?r=adm/groupmanagement/creategroup';
            $group_info = [
                'groupid' => '',
                'description' => '',
                'type' => 'free',
            ];
        }
        $body = '';
        $body .= Form::openForm($idst > 0 ? 'modify_group_' . $idst : 'create_group', $action);
        if ($idst > 0) {
            $body .= Form::getHidden('id', 'id', $idst);
        }
        $body .= Form::getTextfield(Lang::t('_NAME', 'standard'), 'groupid', 'groupid', 30, ($group_info['groupid'] != '' ? $acl->relativeId($group_info['groupid']) : ''));
        $body .= Form::getSimpleTextarea(Lang::t('_DESCRIPTION', 'standard'), 'description', 'description', $group_info['description']);
        //$body .= Form::getDropdown(Lang::t('_DIRECTORY_GROUPTYPE', 'admin_directory'), 'type', 'type', $group_types, $group_info['type']);
        $body .= Form::closeForm();

        return $body;
    }

    public function create()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['add']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];

        //$action = "ajax.adm_server.php?r=adm/groupmanagement/creategroup";
        $action = "ajax.adm_server.phpr='.$this->link.'/creategroup";
        $output['success'] = true;
        $output['action'] = $action;
        $output['header'] = Lang::t('_ADD', 'standard');
        $output['body'] = $this->_getEditMask();

        echo $this->json->encode($output);
    }

    public function creategroup()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['mod']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];
        $types = $this->model->getGroupTypes(true);

        $groupid = Tangerine365\lib\Get::req('groupid', DOTY_STRING, '');
        if (strlen($groupid) > 30) {
            $output = ['success' => false, 'message' => Lang::t('_ERROR', 'standard') . ': ' . Lang::t('_NAME', 'standard') . ' ' . Lang::t('_MAX_LENGTH_30', 'standard')];
            echo $this->json->encode($output);
            return;
        }
        $description = Tangerine365\lib\Get::req('description', DOTY_STRING, '');
        $type = Tangerine365\lib\Get::req('type', DOTY_ALPHANUM, '');
        if (!in_array($type, $types)) {
            $type = $types['free'];
        }
        $show_on_platform = true; //false;

        $info = [
            'groupid' => $groupid,
            'description' => $description,
            'type' => $type,
        ];
        if ($show_on_platform != false) {
            $info['show_on_platform'] = 'framework,lms,';
        }

        if (strlen($groupid) > 30) {
            $output = [
                'success' => false,
                'message' => 'Group name cannot exceed 30 characters.'
            ];
            echo $this->json->encode($output);
            return;
        }
        if (empty(trim($groupid)) || !preg_match('/^[a-zA-Z0-9_\-\s]+$/', $groupid)) {
            $output = [
                'success' => false,
                'message' => 'Invalid Characters Not Allowed In Group Name'
            ];
            echo $this->json->encode($output);
            return;
        }

        if(!empty($groupid)){
            $groupid = sanitizeData($groupid);
        }
        $idst = $this->model->createGroup($info);

        if ($idst) {
            $output['success'] = true;
            $output['data'] = $info;
        } else {
            $output['success'] = false;
            $output['message'] ='Group creation failed';
        }

        echo $this->json->encode($output);
    }

    public function groups_autocompleteTask()
    {
        $query = Tangerine365\lib\Get::req('query', DOTY_STRING, '');
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $output = ['groups' => []];
        if ($query != '') {
            $groups = $this->model->searchGroupsByGroupid($query, $results, true);
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            foreach ($groups as $group) {
                $_groupid = $acl_man->relativeId($group->groupid);
                $output['groups'][] = [
                    'idst' => $group->idst,
                    'groupid' => $_groupid,
                    'groupid_highlight' => Layout::highlight($_groupid, $query),
                ];
            }
        }
        echo $this->json->encode($output);
    }

    public function importusers_step1Task()
    {
        $id_group = Tangerine365\lib\Get::req('id_group', DOTY_INT, 0);

        $back_url = 'index.php?r=adm/groupmanagement/show';

        if (!$this->permissions['add']) {
            $this->render('invalid', [
                'message' => $this->_getErrorMessage('no permission'),
                'back_url' => $back_url,
            ]);

            return;
        }

        $this->render('importusers_step1', ['id_group' => $id_group, 'crumbs' => $this->_assignUsersCrumbs($id_group)]);
    }

    public function importusers_step2Task()
    {
        $id_group = Tangerine365\lib\Get::req('id_group', DOTY_INT, 0);

        if (isset($_POST['import_groupcancel'])) {
            Util::jump_to('index.php?r=adm/groupmanagement/show_users&id=' . $id_group);
        }

        $separator = Tangerine365\lib\Get::req('import_separator', DOTY_STRING, ',');
        $first_row_header = Tangerine365\lib\Get::req('import_first_row_header', DOTY_STRING, 'false') == 'true';
        $import_charset = Tangerine365\lib\Get::req('import_charset', DOTY_STRING, 'UTF-8');
        if (trim($import_charset) === '') {
            $import_charset = 'UTF-8';
        }

        $csv_data = [];
        $tmp = $_FILES['file_import']['tmp_name'] ?? '';
        if ($tmp === '' || !is_uploaded_file($tmp) || !Validator::validateCSV($tmp) || ($file = fopen($tmp, 'r')) === false) {
            Util::jump_to('index.php?r=adm/groupmanagement/show_users&id=' . $id_group);
        }

        $first = true;
        while (($result = fgetcsv($file)) !== false) {
            if ($first_row_header != 'true' || !$first) {
                if (!empty($result)) {
                    $csv_data[] = $result[0];
                }
            }
            $first = false;
        }
        fclose($file);

        $result = $this->model->importGroupMembers($csv_data, $id_group);

        $this->render('importusers_step2', [
                    'info' => $result,
                    'id_group' => $id_group,
                    'crumbs' => $this->_assignUsersCrumbs($id_group),
        ]);
    }

    public function show_usersTask()
    {
        $id_group = Tangerine365\lib\Get::req('id', DOTY_INT, 0);

        if ($id_group <= 0) {
            return;
        }

        $res = Tangerine365\lib\Get::req('res', DOTY_STRING, '');
        switch ($res) {
            case 'ok_assignuser': $message = getResultUi(Lang::t('_OPERATION_SUCCESSFUL', 'admin_directory')); break;
            case 'err_assignuser': $message = getErrorUi(Lang::t('_GROUP_USERASSIGN_ERROR', 'admin_directory')); break;
            default: $message = '';
        }

        $group = $this->model->getGroupInfo($id_group, true);
        $this->render('show_users', [
            'id_group' => $id_group,
            'groupid' => \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($group->groupid),
            'filter_text' => '',
            'result_message' => $message,
            'permissions' => $this->permissions,
        ]);
    }

    public function getusertabledataTask()
    {
        //read from input and prepare filter and pagination variables
        $id_group = Tangerine365\lib\Get::req('id_group', DOTY_INT, 0);
        //TO DO: if $id_group <= 0 ...

        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');
        $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');

        $searchFilter = [
            'text' => $filter_text,
        ];

        //get total from database and validate the results count
        $total = $this->model->getGroupUsersTotal($id_group, $searchFilter);
        if ($startIndex >= $total) {
            if ($total < $results) {
                $startIndex = 0;
            } else {
                $startIndex = $total - $results;
            }
        }

        //set pagination argument
        $pagination = [
            'startIndex' => $startIndex,
            'results' => $results,
            'sort' => $sort,
            'dir' => $dir,
        ];

        //read records from database
        $list = $this->model->getGroupUsersList($id_group, $pagination, $searchFilter);

        //prepare the data for sending
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $output_results = [];
        if (is_array($list) && count($list) > 0) {
            foreach ($list as $idst => $record) {
                //prepare output record
                $output_results[] = [
                    'id' => $record->idst,
                    'userid' => Layout::highlight($acl_man->relativeId($record->userid), $filter_text),
                    'lastname' => Layout::highlight($record->lastname, $filter_text),
                    'firstname' => Layout::highlight($record->firstname, $filter_text),
                    'del' => 'ajax.adm_server.php?r=' . $this->link . '/del_user&id_user=' . (int) $record->idst . '&id_group=' . (int) $id_group,
                    'is_group' => $record->is_group,
                ];
            }
        }

        $output = [
            'totalRecords' => $total,
            'startIndex' => $startIndex,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => $rowsPerPage,
            'results' => count($list),
            'records' => $output_results,
        ];

        echo $this->json->encode($output);
    }

    public function del_userTask()
    {
        //check permissions: we should have add privileges to create groups
        if (!$this->permissions['associate_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        //read input and validate it
        $id_group = Tangerine365\lib\Get::req('id_group', DOTY_INT, 0);
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
        if (!$id_group || !$id_user) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid input')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];
        $res = $this->model->removeUsersFromGroup($id_group, $id_user);

        $output['success'] = $res ? true : false;
        if (!$res) {
            $output['message'] = $this->_getErrorMessage('server error');
        }
        echo $this->json->encode($output);
    }
}
