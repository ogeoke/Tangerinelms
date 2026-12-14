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

define('GROUP_FIELD_NO', 'No');
define('GROUP_FIELD_NORMAL', 'Normal');
define('GROUP_FIELD_DESCEND', 'Descend');
define('GROUP_FIELD_INHERIT', 'Inherit');

class UsermanagementAdmController extends AdmController
{
    protected $model;
    protected $json;
    protected $numVarFields;
    protected $sessionPrefix;
    protected $permissions;
    protected $reached_max_user_created = false;

    public $link = 'adm/usermanagement';

    public function init()
    {
        parent::init();
        require_once _base_ . '/lib/lib.json.php';
        $this->model = new UsermanagementAdm();
        $this->json = new Services_JSON(SERVICES_JSON_LOOSE_TYPE);
        $this->numVarFields = 3;
        $this->sessionPrefix = 'usermanagement';
        $this->permissions = [
            'view' => checkPerm('view', true, 'usermanagement'),                    //view the module
            'view_user' => checkPerm('view', true, 'usermanagement'),                    //view the users list
            'view_deleted_user' => !is1Gov(),                    //view the users deleted list (not on 1Gov) - default true per superadmin eventualmente viene resetato sotto
            'add_user' => checkPerm('add', true, 'usermanagement') && !is1Gov(), //create and import users (not on 1Gov: accounts come from 1Gov SSO)
            'mod_user' => checkPerm('mod', true, 'usermanagement'),                    //edit users
            'del_user' => checkPerm('del', true, 'usermanagement') && (!is1Gov() || isBaseSuperAdmin()), //remove users (on 1Gov only the base Super Administrator: accounts belong to 1Gov SSO)
            'approve_waiting_user' => checkPerm('approve_waiting_user', true, 'usermanagement'),    //approve waiting users
            'view_org' => checkPerm('view', true, 'usermanagement'),                    //view orgchart tree
            'add_org' => checkPerm('add_org', true, 'usermanagement'),                    //create orgchart branches
            'mod_org' => checkPerm('mod_org', true, 'usermanagement'),                    //edit orgchart branches
            'del_org' => checkPerm('del_org', true, 'usermanagement'),                    //remove orgchart branches
            'associate_user' => checkPerm('associate_user', true, 'usermanagement'),
        ];

        // Check if the user admin has reached the max number of users he can create
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            $this->permissions['view_deleted_user'] = false;
            $admin_pref = new AdminPreference();
            $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            if (isset($pref['admin_rules.limit_user_insert']) && $pref['admin_rules.limit_user_insert'] == 'on') {
                $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                if ($user_pref->getPreference('user_created_count') >= $pref['admin_rules.max_user_insert']) {
                    $this->permissions['add_user'] = false;
                    $this->reached_max_user_created = true;
                }
            }
        }

        // 1Gov users are imported from Gov Workspace: no local creation or file import, except for a Super Administrator
        if (is1GovAccountLocked()) {
            $this->permissions['add_user'] = false;
        }

        // Check if the client license has reached the max number of users it can create
        if (!isSpecialUser()) {
            $pg = new PluginManager('licmgr');
            if ($pg::is_plugin_active("LicenseManager")) {
                $exceedMaxUser = $pg->run('hasExceededMaxAllowedUsers')['LicenseManager'];
                if ($exceedMaxUser) {
                    $this->permissions['add_user'] = false;
                    $this->reached_max_user_created = true;
                }

            }
        }
    }

    protected function _setSessionValue($index, $value)
    {
        $this->session->set($this->sessionPrefix . '_' . $index, $value);
        $this->session->save();
    }

    protected function _getSessionValue($index, $default = false)
    {
        if (!$this->session->has($this->sessionPrefix . '_' . $index)) {
            $this->session->set($this->sessionPrefix . '_' . $index, $default);
            $this->session->save();
        }

        return $this->session->get($this->sessionPrefix . '_' . $index);
    }

    protected function _issetSessionValue($index)
    {
        return $this->session->has($this->sessionPrefix . '_' . $index);
    }

    protected function _getErrorMessage($code)
    {
        $message = '';

        switch ($code) {
            case 'no permission':
                $message = "You don't have permission to do this.";
                break;
            case 'cannot self delete':
                $message = '';
                break;
            case 'password mismatch':
                $message = Lang::t('PASSWRONG', 'register');
            //...
            // no break
            case '':
                $message = '';
                break;
            default:
                $message = Lang::t('_OPERATION_FAILURE', 'standard');
                break;
        }

        return $message;
    }

    public function show()
    {
        require_once _adm_ . '/lib/lib.field.php';

        $userStatus  = Tangerine365\lib\Get::req('view', DOTY_STRING, '');
        $fman = new FieldList();
        $fields = $fman->getFlatAllFields(['framework', 'lms']);

        $f_list = [
            'level' => Lang::t('_LEVEL', 'standard'),
            'email' => Lang::t('_EMAIL', 'standard'),
            'lastenter' => Lang::t('_DATE_LAST_ACCESS', 'profile'),
            'register_date' => Lang::t('_DIRECTORY_FILTER_register_date', 'admin_directory'),
            'language' => Lang::t('_LANGUAGE', 'standard'),
        ];
        $f_list = $f_list + $fields;
        $f_selected = $this->json->decode(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getPreference('ui.directory.custom_columns'));
        if ($f_selected == false) {
            $f_selected = ['level', 'email', 'lastenter', 'register_date'];
        }

        $js_arr = [];
        foreach ($f_list as $key => $value) {
            $js_arr[] = $key . ': ' . $this->json->encode($value);
        }
        $f_list_js = '{' . implode(',', $js_arr) . '}';

        if ($this->permissions['add_user'] == false && $this->reached_max_user_created) {
            $message = getInfoUi(Lang::t('_USER_CREATION_LIMIT_REACHED', 'admin_directory'));
        }

        $res = Tangerine365\lib\Get::req('res', DOTY_STRING, '');
        switch ($res) {
            case 'ok_assignuser':
                $message = getResultUi(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err_assignuser':
                $message = getErrorUi(Lang::t('_GROUP_USERASSIGN_ERROR', 'admin_directory'));
                break;
            case 'err_assignuser_tenant':
                $message = getErrorUi('You can only assign users to the nodes of your own organization.');
                break;
            case 'err_import_tenant':
                $message = getErrorUi('You can only import users into the nodes of your own organization.');
                break;
            case 'ok_assignuser_skipped':
                $skipped = Tangerine365\lib\Get::req('skipped', DOTY_INT, 0);
                $message = getResultUi(rtrim(Lang::t('_OPERATION_SUCCESSFUL', 'standard'), '. ') . '. '
                    . $skipped . ($skipped === 1 ? ' user belongs' : ' users belong') . ' to another organization and ' . ($skipped === 1 ? 'was' : 'were') . ' not assigned.');
                break;
            case 'no_file':
                $message = getErrorUi(Lang::t('_NO_FILE', 'user_managment'));
                break;
            case 'no_upload':
                $message = getErrorUi('There was an error while processing your import please try again');
                break;
            case 'invalid_file_type':
                $message = getErrorUi('The uploaded filetype is invalid please try again');
                break;
            case 'need_to_alert':
                $message = getErrorUi(Lang::t('_NEED_TO_ALERT', 'user_managment'));
                break;
            case 'userid_needed':
                $message = getErrorUi(Lang::t('_USERID_NEEDED', 'user_managment'));
                break;
            case 'field_repeated':
                $message = getErrorUi(Lang::t('_FIELD_REPEATED', 'user_managment'));
                break;

            case 'err_alreadyassigned':
                $countassigned = Tangerine365\lib\Get::req('count', DOTY_STRING, '');
                $id_first = Tangerine365\lib\Get::req('id_first', DOTY_STRING, '');
                $profile_user = $this->model->getProfileData($id_first);

                if ($countassigned == 1) {
                    $message = getErrorUi(Lang::t('_USER') . ' ' . $profile_user->firstname . ' ' . $profile_user->lastname . ' ' . Lang::t('_ALREADY_ASSIGNED', 'admin_directory'));
                } else {
                    $message = getErrorUi($countassigned . ' ' . Lang::t('_USERS_ALREADY_ASSIGNED', 'admin_directory') . ' (' . $profile_user->firstname . ' ' . $profile_user->lastname . '...)');
                }
                break;
            case 'no_data':
                $message = getErrorUi('File is empty. No users found');
                break;

            default:
                $message = '';
        }

        $root_node_actions = $this->_getNodeActions(0);

        require_once _adm_ . '/lib/user_selector/lib.dynamicuserfilter.php';
        $dyn_filter = new DynamicUserFilter('user_dyn_filter');
        $dyn_filter->init();

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('adm') . '/views/usermanagement/usermanagement.js', true, true);

        if (!$this->_issetSessionValue('selected_node') && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            //select the first folder of the sub admin
            $this->_setSessionValue('selected_node', $this->model->getAdminFolder(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), true));
        }
        $selected_orgchart = $this->_getSessionValue('selected_node', 0);

        $this->render('show', [
            'permissions' => $this->permissions,
            'num_var_fields' => $this->numVarFields,
            'fieldlist' => $f_list,
            'fieldlist_js' => $f_list_js,
            'selected' => $f_selected,
            'selected_orgchart' => $selected_orgchart, //$this->_getSelectedNode(),
            'root_node_actions' => $root_node_actions,
            'show_descendants' => $this->_getSessionValue('show_descendants', true), //ticked by default: a node lists the users of its sub-nodes too
            'show_suspended' => $this->_getSessionValue('show_suspended', true), //$this-> _getSuspendedFilter(),
            'filter_text' => $this->_getSessionValue('text_filter', ''), //$this->_getTextFilter(),
            'result_message' => $message,
            'dynamic_filter' => $dyn_filter,
            'num_waiting_users' => $this->model->getWaitingUsersTotal(),
            'num_deleted_users' => $this->model->getDeletedUsersTotal(),
            'num_incompleteprofile_users' => $this->model->getIncompleteProfileUsersTotal(),
            'userStatus' => $userStatus ,
        ]);
    }

    protected function _getDynamicFilter($input)
    {
        $output = false;
        if (is_string($input) && $input != '') {
            $dyn_data = $this->json->decode(urldecode(stripslashes($input))); //decode the filter json string
            if (isset($dyn_data['exclusive']) && isset($dyn_data['filters'])) { //required fields
                if (count($dyn_data['filters']) > 0) { //there must be any filter selected
                    $output = $dyn_data;
                }
            }
        }

        return $output;
    }

    public function gettabledata()
    {
        //check permissions
        if (!$this->permissions['view_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $op = Tangerine365\lib\Get::req('op', DOTY_MIXED, false);
        switch ($op) {
            case 'selectall':
                $this->selectall();

                return;

                break;
        }

        $idOrg = Tangerine365\lib\Get::req('id_org', DOTY_INT, 0);
        $descendants = (Tangerine365\lib\Get::req('descendants', DOTY_INT, 0) > 0 ? true : false);
        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem'));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');
        $includeTenantName = isCloudInstance() && isBaseSuperAdmin();

        $var_fields = Tangerine365\lib\Get::req('_dyn_field', DOTY_MIXED, []);

        if (stristr($sort, '_dyn_field_') !== false) {
            $index = str_replace('_dyn_field_', '', $sort);
            $sort = $var_fields[(int)$index];
        }

        if (Tangerine365\lib\Get::req('select_node', DOTY_INT, 0)) {
            $this->_setSessionValue('selected_node', $idOrg);
        }

        $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');
        $userStatus = Tangerine365\lib\Get::req('view', DOTY_STRING, '');
        $searchFilter = [
            'text' => $filter_text,
            'suspended' => (Tangerine365\lib\Get::req('suspended', DOTY_INT, 1) > 0 ? true : false),
        ];

        $dyn_filter = $this->_getDynamicFilter(Tangerine365\lib\Get::req('dyn_filter', DOTY_STRING, ''));
        if ($dyn_filter !== false) {
            $searchFilter['dyn_filter'] = $dyn_filter;
        }

        $total = $this->model->getTotalUsers($idOrg, $descendants, $searchFilter, true, 'none', [] , $userStatus);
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

        $list = $this->model->getUsersList($idOrg, $descendants, $pagination, $searchFilter, true, 'none', [] , $userStatus, $includeTenantName);

        //prepare the data for sending
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        require_once _adm_ . '/lib/lib.field.php';
        $fman = new FieldList();
        $date_fields = $fman->getFieldsByType('date');

        $output_results = [];
        if (is_array($list) && count($list) > 0) {
            $current_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
            $user_entry_data = $fman->getUsersFieldEntryData(array_keys($list));
            $importedUsers = is1GovImportedUsers(array_keys($list));
            [$inTenantNode] = $this->tenantNodeInfo((int)$idOrg);
            foreach ($list as $idst => $record) {
                $userId = $acl_man->relativeId($record['userid']);
                $record_row = [
                    'id' => (int)$record['idst'],
                    // suspended rows are marked by the table itself (UserManagement.decorateRows)
                    'userid' => Layout::highlight($acl_man->relativeId($record['userid']), $filter_text),
                    'firstname' => Layout::highlight($record['firstname'], $filter_text),
                    'lastname' => Layout::highlight($record['lastname'], $filter_text),
                    'email' => Layout::highlight($record['email'], $filter_text),
                    'employee_id' => Layout::highlight((string) $record['employee_id'], $filter_text),
                    'department' => Layout::highlight((string) $record['department'], $filter_text),
                    'job_role' => Layout::highlight((string) $record['job_role'], $filter_text),
                    'register_date' => Format::date($record['register_date'], 'datetime'),
                    'lastenter' => Format::date($record['lastenter'], 'datetime'),
                    'unassoc' => $idOrg > 0 && !$inTenantNode ? (!empty($record['is_descendant']) ? 0 : 1) : -1,
                    'valid' => (int)$record['valid'] > 0 ? 1 : 0,
                    'mod' => (!isSpecialUser($userId)) ? 'ajax.adm_server.php?r=' . $this->link . '/moduser&id=' . (int)$idst : (isSpecialUser($userId) && isSpecialUser() ? 'ajax.adm_server.php?r=' . $this->link . '/moduser&id=' . (int)$idst : false),
                    'suspend_locked' => isset($importedUsers[(int)$idst]) ? 1 : 0,
                    'del' => ($idst != $current_user && !isSpecialUser($userId) && !(isset($importedUsers[(int)$idst]) && !isSuperAdmin())) ? 'ajax.adm_server.php?r=' . $this->link . '/deluser&id=' . (int)$idst : false,
                    'is_ldap' => Layout::highlight($this->userTypeLabel((int)$record['is_ldap'] > 0, isset($importedUsers[(int)$idst])), $filter_text)
                ];

                if ($includeTenantName) {
                    $record_row['tenant_name'] = Layout::highlight(UsermanagementAdm::displayName($record['tenant_name'] ?: Tangerine365\lib\Get::sett('title_organigram_chart', Lang::t('_ORG_CHART', 'organization_chart'))), $filter_text);
                }
                foreach ($var_fields as $i => $value) {
                    if (is_numeric($value)) {
                        $name = '_custom_' . $value;
                    } else {
                        $name = $value;
                    }

                    //check if we must perform some post-format on retrieved field values
                    $content = (isset($record[$name]) ? $record[$name] : '');
                    if ($name == 'register_date') {
                        $content = Format::date($content, 'datetime');
                    }
                    if ($name == 'lastenter') {
                        $content = Format::date($content, 'datetime');
                    }
                    if ($name == 'level' && $content != '') {
                        $content = Lang::t('_DIRECTORY_' . $content, 'admin_directory');
                    }
                    if (!empty($date_fields) && in_array($value, $date_fields)) {
                        $content = Format::date(substr($content, 0, 10), 'date');
                    }
                    if ($name == '_custom_' . $value) {
                        $content = $user_entry_data[(int)$record['idst']][$value];
                    }
                    $record_row['_dyn_field_' . $i] = $content;
                }

                $output_results[] = $record_row;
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

        //TODO: EVT_OBJECT (§)
        //$event = new appCore\Events\Core\User\UsersManagementShowEvent();
        //$event->setUsers($output['records']);
        //TODO: EVT_LAUNCH (&)
        //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementShowEvent::EVENT_NAME, $event);
        //$output['records'] = $event->getUsers();

        echo $this->json->encode($output);
    }

    protected function _getUserEditMask($idst = false)
    {
        require_once _adm_ . '/lib/lib.field.php';
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.platform.php');

        $mask = '';
        $model = new UsermanagementAdm();
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $level = ADMIN_GROUP_USER;

        $is_editing = false;
        if (is_numeric($idst) && $idst > 0) {
            //set form for editing and not for creating
            $is_editing = true;
            $form_id = 'edit_user_form';
            $form_url = 'ajax.adm_server.php?r=' . $this->link . '/moduser_action';
            $user_info = $acl_man->getUser($idst, false);

            $info_userid = $acl_man->relativeId($user_info[ACL_INFO_USERID]);
            $info_firstname = $user_info[ACL_INFO_FIRSTNAME];
            $info_lastname = $user_info[ACL_INFO_LASTNAME];
            $info_email = $user_info[ACL_INFO_EMAIL];

            $force_change = $user_info[ACL_INFO_FORCE_CHANGE];

            $level = $acl_man->getUserLevelId($idst);
        } else {
            $form_id = 'create_user_form';
            $form_url = 'ajax.adm_server.php?r=' . $this->link . '/createuser_action';
            $info_userid = $info_firstname = $info_lastname = $info_email = '';
        }

        $arr_levels = $acl_man->getAdminLevels(); //index = idst; value = groupid;
        $levels = [];
        foreach ($arr_levels as $groupid_level => $idst_level) {
            if ($this->_canUseLevel($groupid_level)) {
                $levels[$groupid_level] = Lang::t('_DIRECTORY_' . $groupid_level, 'admin_directory');
            }
        }

        $language = Lang::getDefault();
        $languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLanguages();

        $pman = &PlatformManager::createInstance(); // = new PlatformManager();
        $platforms = $pman->getPlatformList();
        $fman = new FieldList();

        $preference = new UserPreferences($is_editing ? $idst : 0);
        $modify_mask = $preference->getModifyMask('ui.');

        $arr_idst = false;

        if ($this->_issetSessionValue('selected_node') && $this->_getSessionValue('selected_node') != 0 && !$is_editing) {
            $arr_idst = [];
            $tmp = $acl_man->getGroup(false, '/oc_' . $this->session->get('usermanagement_selected_node'));
            $arr_idst[] = $tmp[0];
            $tmp = $acl_man->getGroup(false, '/ocd_' . $this->session->get('usermanagement_selected_node'));
            $arr_idst[] = $tmp[0];
            $acl = \Tangerine365\lib\Tangerine365::getAcl();
            $arr_idst = $acl->getArrSTGroupsST($arr_idst);
        }

        $fields_mask = $fman->playFieldsForUser($is_editing ? $idst : -1, $arr_idst, false, true, false, false, !$is_editing ? \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst() : false);

        $info = new stdClass();
        $info->userid = trim($info_userid);
        $info->firstname = trim($info_firstname);
        $info->lastname = trim($info_lastname);
        $info->email = trim($info_email);
        $info->force_change = isset($force_change) ? $force_change : false;
        $info->level = $level;

        $this->render('editmask', [
            'idst' => $idst,
            'is_editing' => $is_editing,
            'form_id' => $form_id,
            'form_url' => $form_url,
            'info' => $info,
            'levels' => $levels,
            'modify_mask' => $modify_mask,
            'fields_mask' => $fields_mask,
        ]);

        $mask = ob_get_clean();
        @ob_start();

        return $mask;
    }

    public function create()
    {
        //check permissions
        if (!$this->permissions['add_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = [
            'success' => true,
            'header' => Lang::t('_NEW_USER', 'admin_directory'),
            'body' => $this->_getUserEditMask(),
        ];
        if (isset($GLOBALS['date_inputs']) && !empty($GLOBALS['date_inputs'])) {
            $output['__date_inputs'] = $GLOBALS['date_inputs'];
        }
        echo $this->json->encode($output);
    }

    protected function echoResult($output)
    {
        if (Util::getIsAjaxRequest()) {
            if ($output['success']) {
                $output['message'] = $output['message'];
            } else {
                $output['message'] = $output['message'];
            }
        } else { // We're in a POST call due to YUI upload via iframe..
            if ($output['success']) {
                $output['feedback_type'] = 'info';
            } else {
                $output['feedback_type'] = 'notice';
            }
        }

        echo $this->json->encode($output);
    }

    public function createuser_action()
    {
        require_once _base_ . '/lib/lib.eventmanager.php';
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        // Permission check
        if (!$this->permissions['add_user']) {
            echo $this->echoResult([
                'success' => false,
                'message' => $this->_getErrorMessage('no permission')
            ]);
            return;
        }

        $rawUserId = trim(Tangerine365\lib\Get::req('username', DOTY_STRING, ''));
        $password = Tangerine365\lib\Get::req('password', DOTY_STRING, '');
        $password_confirm = Tangerine365\lib\Get::req('password_confirm', DOTY_STRING, '');

        if ($rawUserId === '') {
            echo $this->echoResult([
                'success' => false,
                'message' => Lang::t('_ERR_INVALID_USER', 'register')
            ]);
            return;
        }

        if (!isSuperAdmin() && isUsernameBlacklisted($rawUserId)) {
            echo $this->echoResult([
                'success' => false,
                'message' => 'This username is not allowed. Please choose a different one.'
            ]);
            return;
        }

        if ($password !== $password_confirm) {
            echo $this->echoResult([
                'success' => false,
                'message' => Lang::t('_ERR_PASSWORD_NO_MATCH', 'register')
            ]);
            return;
        }

        $userid = $rawUserId;
        $userOrgId = null;
        if (isCloudInstance()) {
            // the new user's organization comes from the nodes picked for them: an admin's own nodes only, one organization
            $selectedNodes = array_values(array_filter(array_map('intval', (array)Tangerine365\lib\Get::req('sel', DOTY_MIXED, []))));
            foreach ($selectedNodes as $node) {
                if (!$this->model->mayUseNode($node)) {
                    echo $this->echoResult(['success' => false, 'message' => 'You can only add users to the nodes of your own organization.']);

                    return;
                }
            }
            $nodeTenants = array_values(array_unique(array_map(fn ($node) => (int)$this->model->nodeTenant($node), $selectedNodes)));
            if (count($nodeTenants) > 1) {
                echo $this->echoResult(['success' => false, 'message' => 'A user belongs to one organization: choose nodes of a single organization.']);

                return;
            }
            $selectedTenant = !empty($nodeTenants[0]) ? $nodeTenants[0] : null;

            // the tenant of the node, not the node itself: a sub-node's id is no organization
            $userid = TenantContext::formatUserId($rawUserId, $selectedTenant);

            if (isBaseSuperAdmin()) {
                $userOrgId = $selectedTenant;
            } else {
                $tenantData = $this->session->get('tenant', null);
                $userOrgId = $tenantData['orgId'] ?? null;
            }

            if (!$this->model->canCreateUser($userOrgId)) {
                echo $this->echoResult([
                    'success' => false,
                    'message' => 'Your subscription has reached its user limit. Please upgrade your subscription package to add another user.'
                ]);
                return;
            }
        }

        $userdata = new stdClass();
        $userdata->userid = trim($userid);
        $userdata->firstname = trim(Tangerine365\lib\Get::req('firstname', DOTY_STRING, ''));
        $userdata->lastname = trim(Tangerine365\lib\Get::req('lastname', DOTY_STRING, ''));
        $userdata->email = trim(Tangerine365\lib\Get::req('email', DOTY_STRING, ''));
        $userdata->password = $password;
        $userdata->force_change = (int)Tangerine365\lib\Get::req('force_changepwd', DOTY_INT, 0);
        $userdata->email_verified = 1;
        $userdata->tenant_id = $userOrgId;

        // the form only offers the levels _canUseLevel() allows, and a level it refuses fails below instead of being downgraded silently
        $userdata->level = Tangerine365\lib\Get::req('level', DOTY_STRING, ADMIN_GROUP_USER);
        $validationRules = [
            'userid' => [
                'label' => 'Username',
                'limit' => 35,
                'pattern' => '/^[a-zA-Z0-9._-]+(\/[a-zA-Z0-9._-]+)?$/'
            ],
            'firstname' => ['label' => 'First Name', 'limit' => 30, 'kind' => 'person_name'],
            'lastname' => ['label' => 'Last Name', 'limit' => 30, 'kind' => 'person_name']
        ];

        foreach ($validationRules as $field => $rule) {
            $value = trim($userdata->$field ?? '');

            if ($value === '' || (isset($rule['pattern']) ? !preg_match($rule['pattern'], $value) : !Validator::isValidField($value, $rule['kind']))) {
                echo $this->echoResult([
                    'success' => false,
                    'message' => "Invalid characters in {$rule['label']}."
                ]);
                return;
            }

            // Check length limit
            if (strlen($value) > $rule['limit']) {
                echo $this->echoResult([
                    'success' => false,
                    'message' => "{$rule['label']} must not exceed {$rule['limit']} characters."
                ]);
                return;
            }
        }


        if (!filter_var($userdata->email, FILTER_VALIDATE_EMAIL)) {
            echo $this->echoResult([
                'success' => false,
                'message' => 'Please enter a valid email address.'
            ]);
            return;
        }

        if (!$this->model->checkUserid($userdata->userid)) {
            echo $this->echoResult([
                'success' => false,
                'message' => Lang::t('_USERID_DUPLICATE', 'organization_chart')
            ]);
            return;
        }

        if ($acl_man->getUserByEmail($userdata->email)) {
            echo $this->echoResult([
                'success' => false,
                'message' => 'User email already exists.'
            ]);
            return;
        }

        if (!$this->_canUseLevel($userdata->level)) {
            echo $this->echoResult([
                'success' => false,
                'message' => Lang::t('_OPERATION_FAILURE', 'standard')
            ]);
            return;
        }

        if (Tangerine365\lib\Get::sett('pass_change_first_login', 'off') === 'on') {
            $userdata->force_change = 1;
        }

        $userdata->preferences = &$_POST;

        $folders = Tangerine365\lib\Get::req('sel', DOTY_MIXED, false);

        $idst = $this->model->createUser($userdata, $folders);

        if (!is_numeric($idst) || $idst <= 0) {
            echo $this->echoResult([
                'success' => false,
                'message' => $idst
            ]);
            return;
        }

        $array_subst = [
            '[url]' => getCurrentSiteUrl(),
            '[userid]' => $rawUserId,
            '[dynamic_link]' => getCurrentSiteUrl(),
            '[password]' => $password,
        ];

        $e_msg = new EventMessageComposer();

        $e_msg->setSubjectLangText('email', '_REGISTERED_USER_SBJ', false);
        $e_msg->setBodyLangText('email', '_REGISTERED_USER_TEXT', $array_subst);

        $e_msg->setBodyLangText('sms', '_REGISTERED_USER_TEXT_SMS', $array_subst);

        createNewAlert(
            'UserNew',
            'directory',
            'edit',
            '1',
            'New user created',
            [$idst],
            $e_msg
        );
        ob_clean();

        // Increment the counter for users created by this admin:
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() !== ADMIN_GROUP_GODADMIN) {
            $admin_pref = new AdminPreference();
            $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            if ($pref['admin_rules.limit_user_insert'] === 'on') {
                $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                $created_user_count = (int)$user_pref->getPreference('user_created_count');
                $user_pref->setPreference('user_created_count', ++$created_user_count);

                if ($created_user_count >= $pref['admin_rules.max_user_insert']) {
                    echo $this->echoResult([
                        'success' => true,
                        'force_page_refresh' => true,
                        'message' => Lang::t('_USER_CREATED_MAX_REACHED', 'admin_directory')
                    ]);
                    return;
                }
            }
        }


        echo $this->echoResult([
            'success' => true,
            'idst' => $idst,
            'total_users' => $this->model->getUsersCount(),
            'message' => Lang::t('_OPERATION_SUCCESSFUL', 'standard') . ': ' . $rawUserId
        ]);
    }

    /** User Type column: on the 1Gov instance 1Gov (imported from 1Gov) or Manual; elsewhere LDAP or Manual. */
    private function userTypeLabel(bool $isLdap, bool $isOneGovUser): string
    {
        if (is1Gov()) {
            return $isOneGovUser ? '1Gov' : 'Manual';
        }

        return $isLdap ? 'LDAP' : 'Manual';
    }

    /** the target user (or pending user) must belong to the current tenant, like the user lists */
    private function userInTenantScope($idst, string $table = '%adm_user'): bool
    {
        // the base Super Administrator manages every tenant's users (the user list shows them all); others only their tenant's
        return isBaseSuperAdmin() || isTenantAccessible($table, 'idst', $idst);
    }

    public function moduser()
    {
        //check permissions
        if (!$this->permissions['mod_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $idst = Tangerine365\lib\Get::req('id', DOTY_INT, -1);
        if (!$this->userInTenantScope($idst, '%adm_user')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        if ($idst > 0) {
            $output = [
                'success' => true,
                'header' => Lang::t('_MOD', 'admin_directory'),
                'body' => $this->_getUserEditMask($idst),
            ];
            if (isset($GLOBALS['date_inputs']) && !empty($GLOBALS['date_inputs'])) {
                $output['__date_inputs'] = $GLOBALS['date_inputs'];
            }
        } else {
            $output = ['success' => false, 'message' => 'invalid user id'];
        }
        echo $this->json->encode($output);
    }

    public function moduser_action()
    {
        //check permissions
        if (!$this->permissions['mod_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, -1);
        if (!$this->userInTenantScope($idst, '%adm_user')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        if ($idst <= 0) {
            echo $this->json->encode(['success' => false, 'message' => 'invalid user id']);

            return;
        }

        $userid = Tangerine365\lib\Get::req('username', DOTY_STRING, '');
        $new_password = Tangerine365\lib\Get::Req('new_password', DOTY_STRING, '');
        $new_password_confirm = Tangerine365\lib\Get::req('new_password_confirm', DOTY_STRING, '');
        if (is1GovAccountLocked($idst)) {
            $new_password = $new_password_confirm = '';
        }

        // the form shows the username without its organization code: put back the code of the user's own organization
        // (not the editor's, nor a posted node: the base Super Administrator has no tenant, and editing never moves a user)
        if (isCloudInstance()) {
            $userid = TenantContext::formatUserId($userid, TenantContext::getTenantIdForUser((int)$idst));
        }

        $output = [];
        $check_pwd = true;
        if ($new_password != '') {
            if ($new_password != $new_password_confirm) {
                $check_pwd = false;
            }
        } else {
            $new_password = false;
        }

        if (!$check_pwd) {
            echo $this->json->encode(['success' => false, 'message' => 'invalid password']);

            return;
        }

        $userdata = new stdClass();
        $userdata->userid = $userid;
        $userdata->firstname = Tangerine365\lib\Get::req('firstname', DOTY_STRING, '');
        $userdata->lastname = Tangerine365\lib\Get::req('lastname', DOTY_STRING, '');
        $userdata->email = Tangerine365\lib\Get::req('email', DOTY_STRING, '');
        if ($check_pwd && !Tangerine365\lib\Get::cfg('demo_mode')) {
            $userdata->password = $new_password;
        }
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN) {
            $userdata->level = Tangerine365\lib\Get::req('level', DOTY_STRING, ADMIN_GROUP_USER);
        } else {
            // the edit form offers admins the levels _canUseLevel() allows: honour it, never touch a super admin
            $requestedLevel = Tangerine365\lib\Get::req('level', DOTY_STRING, '');
            $targetLevel = \Tangerine365\lib\Tangerine365::getAclManager()->getUserLevelId($idst);
            $userdata->level = $requestedLevel !== '' && $targetLevel !== ADMIN_GROUP_GODADMIN && $this->_canUseLevel($requestedLevel)
                ? $requestedLevel
                : false;
        }
        $userdata->force_change = Tangerine365\lib\Get::req('force_changepwd', DOTY_INT, 0);

        $userdata->preferences = &$_POST; //Tangerine365\lib\Get::req('user_preferences', DOTY_MIXED, array());

        // existing accounts may carry e-mail style usernames from SSO or imports, so edit uses the broader rule
        if (!Validator::isValidField($userdata->userid, 'username')) {
            echo $this->echoResult(['success' => false, 'message' => 'Invalid characters in Username.']);
            return;
        }
        foreach (['firstname' => 'First Name', 'lastname' => 'Last Name'] as $field => $label) {
            if (!Validator::isValidField($userdata->$field, 'person_name')) {
                echo $this->echoResult(['success' => false, 'message' => "Invalid characters in $label."]);
                return;
            }
        }

        foreach (['userid' => 35, 'firstname' => 30, 'lastname' => 30] as $field => $limit) {
            if (strlen($userdata->$field) > $limit) {
                $output = [
                    'success' => false,
                    'message' => ucfirst($field === 'userid' ? 'username' : $field) . " must not exceed $limit characters."
                ];
                echo $this->echoResult($output);
                return;
            }
        }

        if (!filter_var($userdata->email, FILTER_VALIDATE_EMAIL)) {
            $output['success'] = false;
            $output['message'] = 'Please enter a valid email address.';
            echo $this->echoResult($output);
            return;
        }

        $res = $this->model->editUser($idst, $userdata);
        if ($res === true) {
            $output['success'] = true;
        } else {
            $output['success'] = false;
            $output['message'] = $res;
        }

        $model = new UsermanagementAdm();
        $oldUserdata = $model->getProfileData($idst);

        // SET EDIT USER SINGLE EVENT
        //TODO: EVT_OBJECT (§)
        //$event = new \appCore\Events\Core\User\UsersManagementEditEvent();
        //$event->setType('single');
        //$event->setUser($userdata);
        //$event->setOldUser($oldUserdata);
        //TODO: EVT_LAUNCH (&)
        //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementEditEvent::EVENT_NAME, $event);

        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.eventmanager.php');

        $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($idst, false);

        $array_subst = [
            '[url]' => getCurrentSiteUrl(),
            '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
            '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
            '[username]' => $uinfo[ACL_INFO_USERID],
        ];

        // message to user that is odified
        $msg_composer = new EventMessageComposer();

        $msg_composer->setSubjectLangText('email', '_EVENT_MOD_USER_SBJ', false);
        $msg_composer->setBodyLangText('email', '_EVENT_MOD_USER_TEXT', $array_subst);

        $msg_composer->setBodyLangText('sms', '_EVENT_MOD_USER_TEXT_SMS', $array_subst);

        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
        $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

        $recipients = $acl_manager->getGroupAllUser($permission_godadmin);
        $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));

        createNewAlert(
            'UserModSuperAdmin',
            'directory',
            'edit',
            '1',
            'User ' . $userid . ' was modified',
            $recipients,
            $msg_composer
        );

        echo $this->json->encode($output);
    }

    public function deluser()
    {
        //check permissions
        if (!$this->permissions['del_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        if (Tangerine365\lib\Get::cfg('demo_mode')) {
            exit('Cannot del user during demo mode.');
        }

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $id_user = Tangerine365\lib\Get::req('id', DOTY_INT, -1);
        if (!$this->userInTenantScope($id_user, '%adm_user')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        if ($id_user > 0) {
            if ($id_user == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) {
                $output = ['success' => false, 'message' => $this->_getErrorMessage('cannot self delete')];
                echo $this->json->encode($output);

                return;
            }

            $userToDelete = $this->retrieveUserWithRoleInfo($id_user);

            if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() === ADMIN_GROUP_ADMIN && $userToDelete->getUserLevelId() === ADMIN_GROUP_GODADMIN) {
                $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                echo $this->json->encode($output);

                return;
            }

            // 1Gov users are managed in Gov Workspace: only a Super Administrator may delete them
            if (!isSuperAdmin() && is1GovImportedUsers([$id_user])) {
                echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

                return;
            }

            if ($acl_man->deleteUser($id_user)) {
                $output = ['success' => true];
                if (Tangerine365\lib\Get::sett('register_deleted_user', 'off') == 'on') {
                    $output['total_deleted_users'] = $this->model->getDeletedUsersTotal();
                }
                // Increment the counter for users created by this admin:
                if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
                    $admin_pref = new AdminPreference();
                    $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                    if ($pref['admin_rules.limit_user_insert'] == 'on') {
                        $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                        $user_created_count = (int)$user_pref->getPreference('user_created_count');
                        $user_created_count = $user_created_count - 1;
                        $user_pref->setPreference('user_created_count', $user_created_count);
                    }
                }
                // SET DELETE USER EVENT
                //TODO: EVT_OBJECT (§)
                //$event = new \appCore\Events\Core\User\UsersManagementDeleteEvent();
                //$event->setUser($userToDelete);
                //TODO: EVT_LAUNCH (&)
                //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementDeleteEvent::EVENT_NAME, $event);
            } else {
                $output = ['success' => false, 'message' => 'Error: unable to delete user #' . $id_user . '.'];
            }
        } else {
            $output = ['success' => false, 'message' => 'invalid input'];
        }
        echo $this->json->encode($output);
    }

    public function retrieveUserWithRoleInfo($userId)
    {
        require_once _base_ . '/lib/lib.acl.php';
        $userInfo = new \Tangerine365\lib\Tangerine365User($userId);
        $acl = new Tangerine365ACL();
        $arrst = $acl->getUserAllST(false, '', $userId);

        $userInfo->initRole($arrst, $userId);

        return $userInfo;
    }

    public function delmultiuser()
    {
        //check permissions
        if (!$this->permissions['del_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $output = [];
        $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
        if ($users != '') {
            //eliminates current user idst from list
            $users = str_replace(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), '', $users);
            $users = str_replace(',,', ',', $users); //adjust commas
            $users_arr = explode(',', $users);
            $count_users = count($users_arr);

            // 1Gov users are managed in Gov Workspace: only a Super Administrator may delete them
            if (!isSuperAdmin() && is1GovImportedUsers($users_arr)) {
                echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

                return;
            }

            $users = [];
            foreach ($users_arr as $idst) {
                $userToDelete = $this->retrieveUserWithRoleInfo($idst);
                $users[] = $userToDelete;
                if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() === ADMIN_GROUP_ADMIN && $userToDelete->getUserLevelId() === ADMIN_GROUP_GODADMIN) {
                    $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }
            }
            $res = $this->model->deleteUsers($users_arr);

            // SET DELETE USER MULTIPLE EVENT
            //TODO: EVT_OBJECT (§)
            //$event = new \appCore\Events\Core\User\UsersManagementDeleteEvent();
            //$event->setUsers($users);
            //TODO: EVT_LAUNCH (&)
            //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementDeleteEvent::EVENT_NAME, $event);

            if (is_array($res)) {
                $output['success'] = true;
                $output['deleted'] = count($res);
                $output['list'] = $res;
                if (Tangerine365\lib\Get::sett('register_deleted_user', 'off') == 'on') {
                    $output['total_deleted_users'] = $this->model->getDeletedUsersTotal();
                }

                // Increment the counter for users created by this admin:
                if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
                    $admin_pref = new AdminPreference();
                    $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                    if ($pref['admin_rules.limit_user_insert'] == 'on') {
                        $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                        $user_created_count = (int)$user_pref->getPreference('user_created_count');
                        $user_created_count = $user_created_count - $count_users;
                        $user_pref->setPreference('user_created_count', $user_created_count);
                    }
                }
            } else {
                $output['success'] = false;
                $output['message'] = 'error while deleting users';
            }
        } else {
            $output['success'] = false;
            $output['message'] = 'invalid users specification';
        }
        echo $this->json->encode($output);
    }

    public function suspend()
    {
        //check permissions
        if (!$this->permissions['mod_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $idst = Tangerine365\lib\Get::req('id', DOTY_INT, -1);
        if (!$this->userInTenantScope($idst, '%adm_user')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        $output = [];
        $action = Tangerine365\lib\Get::req('action', DOTY_INT, -1);

        if ($idst > 0 && is1GovImportedUsers([$idst])) {
            // 1Gov users are suspended and reactivated in Gov Workspace
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }

        if ($idst > 0 && ($action == 0 || $action == 1)) {
            $model = new UsermanagementAdm();
            $user = $model->getProfileData($idst);

            if ($action == 0) {
                $output['success'] = $this->model->suspendUsers($idst);
                $output['message'] = UIFeedback::pinfo(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));

                require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.eventmanager.php');

                $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($idst, false);

                $userid = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($uinfo[ACL_INFO_USERID]);

                $array_subst = [
                    '[url]' => getCurrentSiteUrl(),
                    '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                    '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                    '[username]' => $userid,
                ];

                // message to user that is odified
                $msg_composer = new EventMessageComposer();

                $msg_composer->setSubjectLangText('email', '_EVENT_SUSPENDED_USER_SBJ', false);
                $msg_composer->setBodyLangText('email', '_EVENT_SUSPENDED_USER_TEXT', $array_subst);

                $msg_composer->setBodyLangText('sms', '_EVENT_SUSPENDED_USER_TEXT_SMS', $array_subst);

                $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

                $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
                $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

                $recipients = $acl_manager->getGroupAllUser($permission_godadmin);
                $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));

                createNewAlert(
                    'UserSuspendedSuperAdmin',
                    'directory',
                    'edit',
                    '1',
                    'User ' . $userid . ' was suspended',
                    $recipients,
                    $msg_composer
                );

                // User Suspension
                if ($output['success']) {
                    \Tangerine365\lib\Audit\AuditLog::record('User Suspension', [
                        'summary' => 'User account suspended',
                        'event_type' => 'user.suspended',
                        'category' => 'user',
                        'resource' => \Tangerine365\lib\Audit\AuditLog::user($idst, $uinfo ?: null),
                        'changes' => ['valid' => ['label' => 'Status', 'old' => 'Active', 'new' => 'Suspended']],
                    ]);
                }


                // SET SUSPAND USER EVENT
                //TODO: EVT_OBJECT (§)
                //$event = new \appCore\Events\Core\User\UsersManagementSuspendEvent();
                //$event->setUser($user);
                //TODO: EVT_LAUNCH (&)
                //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementSuspendEvent::EVENT_NAME, $event);
            } else {
                $output['success'] = $this->model->unsuspendUsers($idst);
                $output['message'] = UIFeedback::pinfo(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));

                // SET UNSUSPAND USER EVENT
                //TODO: EVT_OBJECT (§)
                //$event = new \appCore\Events\Core\User\UsersManagementUnsuspendEvent();
                //$event->setUser($user);
                //TODO: EVT_LAUNCH (&)
                //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementUnsuspendEvent::EVENT_NAME, $event);

                // User Reactivation
                if ($output['success']) {
                    \Tangerine365\lib\Audit\AuditLog::record('User Reactivation', [
                        'summary' => 'User account reactivated',
                        'event_type' => 'user.reactivated',
                        'category' => 'user',
                        'resource' => \Tangerine365\lib\Audit\AuditLog::user($idst),
                        'changes' => ['valid' => ['label' => 'Status', 'old' => 'Suspended', 'new' => 'Active']],
                    ]);
                }

            }
        } else {
            $output['success'] = false;
            $output['message'] = Lang::t('_INVALID_USER', 'admin_directory');
        }
        echo $this->json->encode($output);
    }

    public function multisuspend()
    {
        //check permissions
        if (!$this->permissions['mod_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
        $output = [];
        $action = Tangerine365\lib\Get::req('action', DOTY_INT, -1);
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
        if ($users != '' && is1GovImportedUsers(explode(',', $users))) {
            // 1Gov users are suspended and reactivated in Gov Workspace
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }

        if ($users != '' && ($action == 0 || $action == 1)) {
            $arr_users = explode(',', $users);

            $model = new UsermanagementAdm();
            $users = [];
            $userIdsts = $arr_users;
            $userIds = [];
            foreach ($arr_users as $idst) {
                $users[] = $model->getProfileData($idst);
                $userRec = $acl_manager->getUser($idst, false);
                $userIds[] = $acl_manager->relativeId($userRec[ACL_INFO_USERID]);
            }


            if ($action == 0) {
                $output['success'] = $this->model->suspendUsers($arr_users);

                $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
                $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

                $recipients = $acl_manager->getGroupAllUser($permission_godadmin);
                $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));

                foreach ($arr_users as $idst) {
                    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.eventmanager.php');

                    $uinfo = $acl_manager->getUser($idst, false);

                    $userid = $acl_manager->relativeId($uinfo[ACL_INFO_USERID]);

                    $array_subst = [
                        '[url]' => getCurrentSiteUrl(),
                        '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                        '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                        '[username]' => $userid,
                    ];

                    // message to user that is odified
                    $msg_composer = new EventMessageComposer();

                    $msg_composer->setSubjectLangText('email', '_EVENT_SUSPENDED_USER_SBJ', false);
                    $msg_composer->setBodyLangText('email', '_EVENT_SUSPENDED_USER_TEXT', $array_subst);

                    $msg_composer->setBodyLangText('sms', '_EVENT_SUSPENDED_USER_TEXT_SMS', $array_subst);

                    createNewAlert(
                        'UserSuspendedSuperAdmin',
                        'directory',
                        'edit',
                        '1',
                        'User ' . $userid . ' was suspended',
                        $recipients,
                        $msg_composer
                    );

                }

                // SET SUSPAND USERS MULTIPLE EVENT
                //TODO: EVT_OBJECT (§)
                //$event = new \appCore\Events\Core\User\UsersManagementSuspendEvent();
                //$event->setUsers($users);
                //TODO: EVT_LAUNCH (&)
                //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementSuspendEvent::EVENT_NAME, $event);
            } else {
                $output['success'] = $this->model->unsuspendUsers($arr_users);

                // SET UNSUSPAND USERS MULTIPLE EVENT
                //TODO: EVT_OBJECT (§)
                //$event = new \appCore\Events\Core\User\UsersManagementUnsuspendEvent();
                //$event->setUsers($users);
                //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementUnsuspendEvent::EVENT_NAME, $event);
            }

            // User Suspension/Reactivation (Multiple Users)
            if ($output['success']) {
                \Tangerine365\lib\Audit\AuditLog::record($action == 0 ? 'Users Suspension' : 'Users Reactivation', [
                    'summary' => $action == 0 ? 'User accounts suspended in bulk' : 'User accounts reactivated in bulk',
                    'event_type' => $action == 0 ? 'user.bulk_suspended' : 'user.bulk_reactivated',
                    'category' => 'user',
                    'related' => \Tangerine365\lib\Audit\AuditLog::users($userIdsts, $userIds),
                    'related_total' => count($userIdsts),
                    'related_label' => 'Users',
                    'context' => ['New Status' => $action == 0 ? 'Suspended' : 'Active'],
                ]);
            }


        } else {
            $output['success'] = false;
            $output['message'] = Lang::t('_EMPTY_SELECTION', 'admin_directory');
        }
        echo $this->json->encode($output);
    }

    public function multigenpwd()
    {
        //check permissions
        if (!$this->permissions['mod_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
        $output = [];
        if ($users != '') {
            $arr_users = explode(',', $users);
            $output['success'] = true;
            foreach ($arr_users as $user) {
                if (!$this->model->randomPassword($user)) {
                    $output['success'] = false;
                }
            }
            if (!$output['success']) {
                $output['message'] = Lang::t('_OPERATION_FAILURE', 'standard');
            }
        } else {
            $output['success'] = false;
            $output['message'] = Lang::t('_EMPTY_SELECTION', 'admin_directory');
        }
        echo $this->json->encode($output);
    }

    public function selectall()
    {
        $idOrg = Tangerine365\lib\Get::req('id_org', DOTY_INT, 0);
        $descendants = (Tangerine365\lib\Get::req('descendants', DOTY_INT, 0) > 0 ? true : false);
        $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');
        $searchFilter = [
            'text' => $filter_text,
            'suspended' => (Tangerine365\lib\Get::req('suspended', DOTY_INT, 1) > 0 ? true : false),
        ];
        $dyn_filter = $this->_getDynamicFilter(Tangerine365\lib\Get::req('dyn_filter', DOTY_STRING, ''));
        if ($dyn_filter !== false) {
            $searchFilter['dyn_filter'] = $dyn_filter;
        }
        $output = $this->model->getAllUsers($idOrg, $descendants, $searchFilter, true);
        echo $this->json->encode($output);
    }

    protected function _assignActions(&$nodes)
    {
        if (!is_array($nodes)) {
            return;
        }
        for ($i = 0; $i < count($nodes); ++$i) {
            $nodes[$i]['node']['options'] = $this->_getNodeActions($nodes[$i]['node']);
            if (isset($nodes[$i]['children']) && count($nodes[$i]['children']) > 0) {
                $this->_assignActions($nodes[$i]['children']);
            }
        }
    }

    public function gettreedata()
    {
        $command = Tangerine365\lib\Get::req('command', DOTY_ALPHANUM, '');

        switch ($command) {
            case 'expand':
                //check permissions
                if (!$this->permissions['view_org']) {
                    $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $idOrg = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);
                $initial = (Tangerine365\lib\Get::req('initial', DOTY_INT, 0) > 0 ? true : false);

                if ($initial) {
                    //get selected node from session and set the expanded tree
                    $idOrg = $this->_getSessionValue('selected_node', 0); //$this->_getSelectedNode();
                    $nodes = $this->model->getOrgChartInitialNodes($idOrg, true);
                    //create actions for every node
                    $this->_assignActions($nodes);
                    //set output
                    if (is_array($nodes)) {
                        $output = [
                            'success' => true,
                            'nodes' => $nodes,
                            'initial' => $initial,
                        ];
                    } else {
                        $output = ['success' => false];
                    }
                } else {
                    //extract node data
                    $nodes = $this->model->getOrgChartNodes($idOrg, false, false, true);
                    //create actions for every node
                    for ($i = 0; $i < count($nodes); ++$i) {
                        $nodes[$i]['options'] = $this->_getNodeActions($nodes[$i]);
                    }
                    //set output
                    $output = [
                        'success' => true,
                        'nodes' => $nodes,
                        'initial' => $initial,
                    ];
                }
                echo $this->json->encode($output);

                break;

            case 'set_selected_node':
                $idOrg = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);
                $this->_setSessionValue('selected_node', $idOrg); //_setSelectedNode($idOrg);

                break;

            case 'delete':
                //check permissions
                if (!$this->permissions['del_org']) {
                    $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $this->delfolder();

                break;

            case 'getmodform':
                //check permissions
                if (!$this->permissions['mod_org']) {
                    $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $output = [];
                $id = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);
                if ($id < 0) {
                    $output = [
                        'success' => false,
                        'message' => Lang::t('_INVALID_INPUT'),
                    ];
                } else {
                    if ($id == 0 && !$this->canRenameRoot()) {
                        echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

                        return;
                    } elseif ($id == 0) {
                        $root_name = Tangerine365\lib\Get::sett('title_organigram_chart', Lang::t('_ORG_CHART', 'organization_chart'));
                        $body = Form::openForm('modfolder_form', 'ajax.adm_server.php?r=' . $this->link . '/modrootfolder')
                            . '<p id="addfolder_error_message"></p>'
                            . Form::getTextfield(Lang::t('_ROOT_RENAME', 'organization_chart'), 'modfolder_root', 'modfolder_root', 50, $root_name)
                            . Form::closeForm();
                    } else {
                        $folder_info = $this->model->getFolderById($id);
                        $languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLanguages(true); //getAllLangCode();
                        $std_lang = Lang::get();

                        $template = (!empty($folder_info->associated_template) ? $folder_info->associated_template : 0);
                        $template_arr = getTemplateList(true, true);

                        $template_id = $template_arr[$template];

                        $form_content = Form::getHidden('modfolder_id', 'node_id', $id);
                        $form_content .= Form::getTextfield(Lang::t('_CODE', 'organization_chart'), 'org_code', 'org_code', 50, $folder_info->code);
                        //$form_content .= Form::getDropdown(Lang::t('_DEFAULTTEMPLATE', 'configuration'), 'associated_template', 'associated_template', $template_arr, $template_id);
                        $form_content .= Form::getBreakRow();

                        $translations = $this->model->getFolderTranslations($id, true);
                        foreach ($languages as $language) {
                            $lang_code = $language['code'];
                            $lang_name = $language['description'];
                            $translation = (isset($translations[$lang_code]) ? $translations[$lang_code] : '');
                            $form_content .= Form::getTextfield($lang_name, 'modfolder_' . $lang_code, 'modfolder[' . $lang_code . ']', 255, $translation);
                        }
                        // LRZ
                        // Add custom fiels for org chart tree
                        $form_content .= '<hr>';
                        $vett_custom_org = $this->model->getCustomFieldOrg($id);
                        foreach ($vett_custom_org as $key => $value) {
                            $valueField = $this->model->getValueCustom($id, $value['id_field']);
                            if ($value['type_field'] == 'dropdown') {
                                // recover field son of id_field
                                $vett_value_custom = $this->model->getLO_Custom_Value_Array($value['id_field']);
                                $form_content .= Form::getDropdown($value['translation'], 'custom_' . $value['id_field'], 'custom_' . $value['id_field'], $vett_value_custom, $valueField);
                            }
                            if ($value['type_field'] == 'textfield') {
                                $form_content .= Form::getTextfield($value['translation'], 'custom_' . $value['id_field'], 'custom_' . $value['id_field'], 50, $valueField);
                            }
                        }
                        $body = Form::openForm('modfolder_form', 'ajax.adm_server.php?r=' . $this->link . '/modfolder')
                            . '<p id="addfolder_error_message" style="color:red;"></p>'
                            . $form_content
                            . Form::closeForm();
                    }

                    $output = [
                        'success' => true,
                        'body' => $body,
                    ];
                }

                echo $this->json->encode($output);

                break;

            case 'assignfields':
                //check permissions
                if (!$this->permissions['mod_org']) {
                    $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $this->assignfields();

                break;

            case 'options':
                //check permissions
                if (!$this->permissions['view_org']) {
                    $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $id = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);
                $output = [];
                if ($id <= 0) {
                    $output['success'] = false;
                } else {
                    $output['success'] = true;
                    $output['options'] = $this->_getNodeActions($id);
                }
                echo $this->json->encode($output);

                break;

            case 'movefolder':
                //check permissions
                if (!$this->permissions['mod_org']) {
                    $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $src_folder = Tangerine365\lib\Get::req('src', DOTY_INT, -1);
                $dest_folder = Tangerine365\lib\Get::req('dest', DOTY_INT, -1);

                $output = [];
                if ($this->model->moveFolder($src_folder, $dest_folder)) {
                    $output['success'] = true;
                } else {
                    $output['success'] = false;
                }
                echo $this->json->encode($output);

                break;

            default:
                $output = [];
                $output['success'] = false;
                echo $this->json->encode($output);
        } // end switch
    }

    protected function _getNodeActions($node)
    {
        if (is_numeric($node)) { //if we have the id of the node, extract data
            require_once _base_ . '/lib/lib.json.php';
            $model = new UsermanagementAdm();
            $nodedata = $model->getFolderById($node);
            $node = [
                'id' => $nodedata->idOrg,
                'label' => $model->getFolderTranslation($nodedata->idOrg, Lang::get()),
                'is_leaf' => (($nodedata->iRight - $nodedata->iLeft) == 1),
                'count_content' => (int)(($nodedata->iRight - $nodedata->iLeft - 1) / 2),
            ];
        }
        if (!is_array($node)) {
            return false;
        } //unrecognized type for node data
        $actions = [];
        $id_action = $node['id'];
        if (!$this->model->isFolderEnabled($id_action)) {
            return false;
        }

        $is_root = ($id_action == 0);

        //assign users to folder action
        if ($this->permissions['associate_user']) {
            if (!$is_root) {
                $actions[] = [
                    'id' => 'moduser_' . $id_action,
                    'command' => 'moduser',
                    'icon' => 'lucide-user-plus',
                    'href' => 'index.php?r=adm/userselector/show&instance=orgnode&tab_filters[]=user&id=' . $id_action,
                    'alt' => Lang::t('_ASSIGN_USERS', 'organization_chart'),
                ];
            } else {
                $actions[] = [
                    'id' => 'moduser_' . $id_action,
                    'command' => false,
                    'icon' => '',
                ];
            }
        }

        //assign custom fields action
        if ($this->permissions['mod_org']) {
            $actions[] = [
                'id' => 'assignfields_' . $id_action,
                'command' => 'assignfields',
                'icon' => 'lucide-database',
                'alt' => Lang::t('_ASSIGNED_EXTRAFIELD', 'organization_chart'),
            ];
        }

        //rename action (cloud: a tenant's base node keeps the code and name the tenant was created with)
        if ($this->permissions['mod_org']) {
            if ($is_root ? $this->canRenameRoot() : !$this->tenantNodeInfo((int)$id_action)[0]) {
                $actions[] = [
                    'id' => 'mod_' . $id_action,
                    'command' => 'modify',
                    'icon' => 'lucide-pencil',
                    'alt' => Lang::t('_MOD', 'standard'),
                ];
            } else {
                $actions[] = [
                    'id' => 'mod_' . $id_action,
                    'command' => false,
                    'icon' => '',
                ];
            }
        }

        //delete action
        if ($this->permissions['del_org']) {
            if ($node['is_leaf'] && !$is_root && !$this->tenantNodeInfo((int)$id_action)[0]) {
                $actions[] = [
                    'id' => 'del_' . $id_action,
                    'command' => 'delete',
                    'icon' => 'lucide-trash-2',
                    'alt' => Lang::t('_DEL', 'standard'),
                ];
            } else {
                $actions[] = [
                    'id' => 'del_' . $id_action,
                    'command' => false,
                    'icon' => '',
                ];
            }
        }

        //add action
        if ($this->permissions['add_org']) {
            $actions[] = [
                'id' => 'add_' . $id_action,
                'command' => 'add',
                'icon' => '',
                'alt' => '',
            ];
        }

        return $actions;
    }

    public function addfolder_dialog()
    {
        //check permissions
        if (!$this->permissions['add_org']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id_parent = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        if ($id_parent < 0) {
            $id_parent = 0;
        }

        $template = getDefaultTemplate();
        $template_array = getTemplateList(true, true);
        $template_id = array_search($template, $template_array);


        $this->render('add_folder', [
            'id_parent' => $id_parent,
            'title' => Lang::t('_ORGCHART_ADDNODE', 'organization_chart'),
            'json' => $this->json,
            'template_array' => $template_array,
            'default_template' => $template_id,
        ]);
    }

    public function ifNodeExists($id_parent, $langs, $code, $node_id = null)
    {
        $if_node_exists = $this->model->ifNodeExists($id_parent, $langs, $code, $node_id);
        if ($if_node_exists) {
            $output = ['success' => false, 'message' => "A node with the same name or code ('{$code}') already exists."];
            echo $this->json->encode($output);
            return true;
        }
        return false;
    }

    public function createfolder()
    {
        //check permissions
        if (!$this->permissions['add_org']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];
        $code = Tangerine365\lib\Get::req('org_code', DOTY_STRING, '');
        $langs = Tangerine365\lib\Get::req('langs', DOTY_MIXED, false);
        $template_id = Tangerine365\lib\Get::req('associated_template', DOTY_STRING, 0);
        if ($langs == false) {
            $output['success'] = false;
            $output['message'] = Lang::t('_INVALID_INPUT');
        } else {

            foreach ($langs as $lang => $translation) {
                if (!empty($translation['name'])) {
                    $langs[$lang]['name'] = sanitizeData($translation['name']);
                }
            }
            // a node needs a name in at least one language: an empty form used to create an unnamed node
            $hasName = false;
            foreach ($langs as $translation) {
                // the form posts the name as a plain string per language (langs[english]=...)
                $name = is_array($translation) ? ($translation['name'] ?? '') : $translation;
                if (trim((string)$name) !== '') {
                    $hasName = true;
                }
            }
            if (!$hasName) {
                echo $this->json->encode(['success' => false, 'message' => 'Please enter a name for the node.']);

                return;
            }
            $id_parent = Tangerine365\lib\Get::req('id_parent', DOTY_INT, -1);
            if ($id_parent < 0) {
                $id_parent = 0;
            }
            if ($this->ifNodeExists($id_parent, $langs, $code)) {
                return;
            }
            $id = $this->model->addFolder($id_parent, $langs, $code, $template_id);

            Events::trigger('core.orgchart.creating', ['node' => ['label' => ($code != '' ? '[' . $code . '] ' : '') . $this->model->getFolderTranslation($id, Lang::get()),
                'is_leaf' => true,
                'count_content' => 0,
            ]]);

            if ($id > 0) {
                $output['success'] = true;
                $nodedata = [
                    'id' => $id,
                    'label' => ($code != '' ? '[' . $code . '] ' : '') . $this->model->getFolderTranslation($id, Lang::get()),
                    'is_leaf' => true,
                    'count_content' => 0,
                ];
                $nodedata['options'] = $this->_getNodeActions($nodedata);
                $output['node'] = $nodedata;
                $output['id_parent'] = $id_parent;

                Events::trigger('core.orgchart.created', ['node' => $nodedata]);

                // Node Creation
                $node_name = $this->model->getFolderTranslation($id, Lang::get());
                Events::trigger('core.logger.activitylog', [
                    'action' => 'Node Creation',
                    'details' => "New Node Created: <br>" .
                        "Node ID: $id <br>" .
                        "Node Code: $code <br>" .
                        "Node Name: $node_name",
                    'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                    'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                    'other_info' => ''
                ]);

                // adding custom fields (if any)
                $vett_custom_org = $this->model->getCustomOrg();
                foreach ($vett_custom_org as $key => $value) {
                    $name_custom_field = 'custom_' . $key;
                    $org_chart = Tangerine365\lib\Get::req($name_custom_field, DOTY_STRING, -1);
                    $id_field = $key;
                    $res = $this->model->addCustomFieldValue($id, $id_field, $org_chart);
                }
            } else {
                $output['success'] = false;
                $output['message'] = Lang::t('_CONNECTION_ERROR');
            }
        }

        echo $this->json->encode($output);
    }

    public function delfolder()
    {
        //check permissions
        if (!$this->permissions['del_org']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = ['success' => false];
        $id = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);

        // cloud: a tenant's base node holds the whole tenant and is never deleted from here
        if ($id > 0 && $this->tenantNodeInfo($id)[0]) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }

        if ($id > 0) {
            $node = $this->model->getFolderById($id);

            Events::trigger('core.orgchart.deleting', ['node' => $node]);

            $nodeName = $this->model->getFolderTranslation($id, Lang::get());

            $output['success'] = $this->model->deleteFolder($id, true);

            Events::trigger('core.orgchart.deleted', ['node' => $node]);
            // Node Deletion
            Events::trigger('core.logger.activitylog', [
                'action' => 'Node Deletion',
                'details' => "Node Deleted: <br>" .
                    "Node ID: $id <br>" .
                    "Node Name: $nodeName",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'other_info' => ''
            ]);
        }
        echo $this->json->encode($output);
    }

    protected function _formatFolderCode($id, $code)
    {
        if (!$code || $id <= 0) {
            return '';
        }

        return '<span id="orgchart_code_' . (int)$id . '">[' . $code . ']&nbsp;</span>';
    }

    public function modfolder()
    {
        //check permissions
        if (!$this->permissions['mod_org']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = [];
        $id = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);

        // cloud: a tenant's base node keeps the code and name the tenant was created with (users and settings rely on them)
        if ($id > 0 && $this->tenantNodeInfo($id)[0]) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }

        $code = Tangerine365\lib\Get::req('org_code', DOTY_STRING, '');
        $template_id = Tangerine365\lib\Get::req('associated_template', DOTY_STRING, '0');
        $template_arr = getTemplateList(true);
        $langs = Tangerine365\lib\Get::req('modfolder', DOTY_MIXED, false);
        $old_node = $this->model->getFolderById($id);
        $old_name = $this->model->getFolderTranslation($id, Lang::get());

        $new_node = new stdClass();
        $new_node->idOrg = $id;
        $new_node->code = $code;
        $new_node->template_id = $template_id;
        $new_node->template_arr = $template_arr;
        $new_node->langs = $langs;

        Events::trigger('core.orgchart.editing', ['node' => $new_node, 'old_node' => $old_node]);
        if ($this->ifNodeExists(null, $langs, $code, $id)) {
            return;
        }
        $res = $this->model->modFolderCodeAndTemplate($id, $code, array_key_exists($template_id, $template_arr) ? $template_arr[$template_id] : '');
        $res = $this->model->renameFolder($id, $langs);
        // update custom field for org LRZ
        // cicle for each custom for ORG_CHARRT
        $vett_custom_org = $this->model->getCustomOrg();
        foreach ($vett_custom_org as $key => $value) {
            $name_custom_field = 'custom_' . $key;
            $org_chart = Tangerine365\lib\Get::req($name_custom_field, DOTY_STRING, -1);
            $id_field = $key;
            $res = $this->model->addCustomFieldValue($id, $id_field, $org_chart);
        }
        if ($res) {
            $output['success'] = true;
            //$output['new_name'] = ($code != "" ? '['.$code.'] ' : '').$langs [Lang::get()];
            $output['new_name'] = $this->_formatFolderCode($id, $code) . $langs [Lang::get()];

            Events::trigger('core.orgchart.edited', ['node' => $this->model->getFolderById($id), 'old_node' => $old_node]);

            // Node Info Edit
            Events::trigger('core.logger.activitylog', [
                'action' => 'Node Info Edit',
                'details' => "Node Info Edited: <br>" .
                    "Node ID: $id <br>" .
                    "Old Node Name: $old_name <br>" .
                    "New Node Name: " . $langs [Lang::get()],
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'other_info' => ''
            ]);

        } else {
            $output['success'] = false;
            $output['message'] = Lang::t('_CONNECTION_ERROR');
        }
        echo $this->json->encode($output);
    }

    public function modrootfolder()
    {
        //check permissions
        if (!$this->permissions['mod_org']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        if (!$this->canRenameRoot()) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }

        $output = [];
        $root_name = Tangerine365\lib\Get::req('modfolder_root', DOTY_STRING, '');
        $res = $this->model->renameRootFolder($root_name);
        if ($res) {
            \Tangerine365\lib\Audit\AuditLog::record('Organization Chart Root Rename', [
                'summary' => 'Organization chart root name changed',
                'event_type' => 'org_node.updated',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('org_node', 0, $root_name, ['label' => 'Organization Node']),
            ]);
            $output['success'] = true;
            $output['new_name'] = $root_name;
        } else {
            $output['success'] = false;
            $output['message'] = $this->_getErrorMessage('mod folder');
        }
        echo $this->json->encode($output);
    }

    public function assignuser()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, -1);

        $base_url = 'index.php?r=' . $this->link . '/';
        $back_url = $base_url . 'show';
        $jump_url = $base_url . 'assignuser';
        $next_url = $base_url . 'show';

        //check permissions
        if (!$this->permissions['associate_user']) {
            Util::jump_to($back_url);
        }

        if ($id > 0) {
            require_once _adm_ . '/lib/lib.directory.php';
            require_once _adm_ . '/class.module/class.directory.php';

            $aclm = \Tangerine365\lib\Tangerine365::getAclManager();
            $selector = new UserSelector();
            $selector->use_suspended = true;

            $cancel = Tangerine365\lib\Get::req('cancelselector', DOTY_MIXED, false);
            $save = Tangerine365\lib\Get::req('okselector', DOTY_MIXED, false);

            if ($cancel) {
                Util::jump_to($back_url);
            } elseif ($save) {
                $selection = $selector->getSelection();

                require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.user_profile.php');
                require_once _adm_ . '/modules/org_chart/tree.org_chart.php';
                $treedborgdb = new TreeDb_OrgDb($GLOBALS['prefix_fw'] . '_org_chart_tree');

                if (Tangerine365\lib\Get::sett('orgchart_singlenode', 'off') == 'on') {
                    $alreadyassigned = [];
                    foreach ($selection as $sel_user) {
                        $user_org = $this->model->getUserFolders($sel_user);
                        $folder_id = $treedborgdb->getFoldersIdFromIdst(array_keys($user_org));
                        if (count($folder_id) && (count($folder_id) > 1 || $id != reset($folder_id))) {
                            $alreadyassigned[] = $sel_user;
                        }
                    }
                    if (count($alreadyassigned)) {
                        Util::jump_to($next_url . '&res=err_alreadyassigned&count=' . count($alreadyassigned) . '&id_first=' . $alreadyassigned[0]);
                    }
                }

                $res = $this->model->assignUsers($id, $selection);

                $model = new UsermanagementAdm();
                $users = [];
                foreach ($selection as $idst) {
                    $users[] = $model->getProfileData($idst);
                }
                //TODO: EVT_OBJECT (§)
                //$event = new \appCore\Events\Core\User\UsersManagementOrgChartAssignEditEvent();
                //$nodedata = $this->model->getFolderById($id);
                //$event->setUsers($users);
                //$event->setNode($nodedata);
                //TODO: EVT_LAUNCH (&)
                //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementOrgChartAssignEditEvent::EVENT_NAME, $event);

                $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

                $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
                $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

                $recipients = $acl_manager->getGroupAllUser($permission_godadmin);
                $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));
                $userIdsts = $userIds = [];
                foreach ($selection as $idst) {
                    $user_org = $this->model->getUserFolders($idst);
                    $folder_id = $treedborgdb->getFoldersIdFromIdst(array_keys($user_org));
                    if (!(count($folder_id) && (count($folder_id) > 1 || $id != reset($folder_id)))) {
                        require_once _base_ . '/lib/lib.eventmanager.php';

                        $uinfo = $acl_manager->getUser($idst, false);

                        $array_subst = [
                            '[url]' => getCurrentSiteUrl(),
                            '[dynamic_link]' => getCurrentSiteUrl(),
                            '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                            '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                            '[username]' => $uinfo[ACL_INFO_USERID],
                        ];
                        $userIdsts[] = $idst;
                        $userIds[] = $uinfo[ACL_INFO_USERID];

                        // message to user that is odified
                        $msg_composer = new EventMessageComposer();

                        $msg_composer->setSubjectLangText('email', '_EVENT_CHANGE_NODE_USER_SBJ', false);
                        $msg_composer->setBodyLangText('email', '_EVENT_CHANGE_NODE_USER_TEXT', $array_subst);

                        $msg_composer->setBodyLangText('sms', '_EVENT_CHANGE_NODE_USER_SBJ_SMS', $array_subst);

                        createNewAlert(
                            'UserModNodeSuperAdmin',
                            'directory',
                            'edit',
                            '1',
                            'User ' . $idst . ' was modified',
                            $recipients,
                            $msg_composer
                        );
                    }
                }

                if ($res) {
                    $enrollrules = new EnrollrulesAlms();
                    $enrollrules->applyRulesMultiLang('_LOG_USERS_TO_ORGCHART', $selection, $id);

                    // User Assignment to Node
                    Events::trigger('core.logger.activitylog', [
                        'action' => 'User Assignment to Node ',
                        'details' => "User Assigned to Node : <br>" .
                            "Node Id: $id <br>" .
                            "Users assigned to Node: <br>" .
                            implode("<br>", array_map(function ($u_idst, $u_userid) {
                                return "Userid: $u_idst, Username: $u_userid";
                            }, $userIdsts, $userIds)) . "<br>" .
                            "Assigned By: Userid:" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ", Username: " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId(),
                        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                        'other_info' => ''
                    ]);
                }

                Util::jump_to($next_url . ($res ? '&res=ok_assignuser' : '&res=err_assignuser'));
            } else {
                $selector->show_user_selector = true;
                $selector->show_group_selector = false;
                $selector->show_orgchart_selector = false;
                $selector->show_fncrole_selector = false;

                if (Tangerine365\lib\Get::req('is_updating', DOTY_INT, false)) {
                } else {
                    $members = $this->model->getFolderUsers($id);
                    $selector->requested_tab = PEOPLEVIEW_TAB;
                    $selector->resetSelection($members);
                }
                $selector->addFormInfo(
                    Form::getHidden('is_updating', 'is_updating', 1) .
                    Form::getHidden('id', 'id', $id)
                );
                $selector->loadSelector(
                    Util::str_replace_once('&', '&amp;', $jump_url),
                    [
                        'index.php?r=' . $this->link . '/show' => Lang::t('_ORG_CHART', 'organization_chart'),
                        Lang::t('_ASSIGN_USERS', 'organization_chart'),
                    ],
                    false,
                    true
                );
            }
        } else {
            Util::jump_to($back_url);
        }
    }

    public function assignfields()
    {
        //check permissions
        if (!$this->permissions['mod_org']) {
            Util::jump_to('index.php?r=' . $this->link . '/show');
        }

        require_once _base_ . '/lib/lib.table.php';
        require_once _adm_ . '/lib/lib.field.php';

        $id_org = Tangerine365\lib\Get::req('id_node', DOTY_INT, 0);
        $table = new Table();

        $type_h = ['', 'image', 'image', 'image', 'image', 'image'];
        $cont_h = [
            Lang::t('_FIELD_NAME', 'organization_chart'),
            Lang::t('_DIRECTORY_ASSIGNFIELDGROUP', 'admin_directory'),
            Lang::t('_ORG_CHART_INHERIT', 'organization_chart'),
            Lang::t('_MANDATORY', 'organization_chart'),
            Lang::t('_ORG_CHART_FIELD_WRITE', 'organization_chart'),
            Lang::t('_USER_INHERIT', 'organization_chart'),
        ];

        $table->addHead($cont_h, $type_h);

        $fl = new FieldList();
        $acl = \Tangerine365\lib\Tangerine365::getAcl();
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $body = '';
        $body .= Form::openForm('assignfieldgroup', 'ajax.adm_server.php?r=' . $this->link . '/assignfields_action');
        $body .= Form::getLineBox(Lang::t('_ORG_CHART_LIST_FIELDS', 'organization_chart') . ':&nbsp;', $this->model->getOrgPath($id_org));
        $body .= Form::getHidden('idst_group', 'idst_group', $id_org);

        $arr_all_fields = $fl->getAllFields();
        $arr_fields_normal = $fl->getFieldsFromIdst([$acl_man->getGroupST('oc_' . $id_org)]);
        $arr_fields_inherit = $fl->getFieldsFromIdst([$acl_man->getGroupST('ocd_' . $id_org)]);

        //$body .= '<pre>'.print_r($arr_fields_normal, true).print_r($arr_fields_inherit, true).'</pre>';

        foreach ($arr_all_fields as $field) {
            $id_field = $field[FIELD_INFO_ID];

            $def_value = GROUP_FIELD_NO;
            if (isset($arr_fields_normal[$id_field])) {
                $def_value = GROUP_FIELD_NORMAL;
            }
            if (isset($arr_fields_inherit[$id_field])) {
                $def_value = GROUP_FIELD_INHERIT;
            }

            switch ($def_value) {
                case GROUP_FIELD_NORMAL:
                    $is_mandatory = isset($arr_fields_normal[$id_field]) && $arr_fields_normal[$id_field][FIELD_INFO_MANDATORY] == 'true';
                    $is_invisible = isset($arr_fields_normal[$id_field]) && $arr_fields_normal[$id_field][FIELD_INFO_USERACCESS] == 'readwrite';
                    $is_userinherit = isset($arr_fields_normal[$id_field]) && $arr_fields_normal[$id_field][FIELD_INFO_USERINHERIT] == '1';

                    break;

                case GROUP_FIELD_INHERIT:
                    $is_mandatory = isset($arr_fields_inherit[$id_field]) && $arr_fields_inherit[$id_field][FIELD_INFO_MANDATORY] == 'true';
                    $is_invisible = isset($arr_fields_inherit[$id_field]) && $arr_fields_inherit[$id_field][FIELD_INFO_USERACCESS] == 'readwrite';
                    $is_userinherit = isset($arr_fields_inherit[$id_field]) && $arr_fields_inherit[$id_field][FIELD_INFO_USERINHERIT] == '1';

                    break;

                default:
                    $is_mandatory = false;
                    $is_invisible = false;
                    $is_userinherit = false;
            }

            $selected = $def_value != GROUP_FIELD_NO;
            $disabled = 'disabled="disabled"';

            $line = [];
            $line[] = $field[FIELD_INFO_TRANSLATION];
            $line[] = Form::getInputCheckbox('fields_use_' . $id_field, 'fields_use[' . $id_field . ']', 1, $selected, '');
            $line[] = Form::getInputCheckbox('fields_inherit_' . $id_field, 'fields_inherit[' . $id_field . ']', 1, $def_value == GROUP_FIELD_INHERIT, $selected ? '' : $disabled);
            $line[] = Form::getInputCheckbox('fields_mandatory_' . $id_field, 'fields_mandatory[' . $id_field . ']', 1, $is_mandatory, $selected ? '' : $disabled);
            $line[] = Form::getInputCheckbox('fields_invisible_' . $id_field, 'fields_invisible[' . $id_field . ']', 1, $is_invisible, $selected ? '' : $disabled);
            $line[] = Form::getInputCheckbox('fields_userinherit_' . $id_field, 'fields_userinherit[' . $id_field . ']', 1, $is_userinherit, $selected ? '' : $disabled);

            $table->addBody($line);
        }

        $body .= $table->getTable();
        $body .= Form::closeForm();

        $output = [
            'success' => true,
            'header' => Lang::t('_ORGCHART_FOLDER_FIELD_ALT', 'organization_chart'),
            'body' => $body,
        ];
        //$this->render('assign_fields', $params);

        echo $this->json->encode($output);
    }

    public function assignfields_action()
    {
        //check permissions
        if (!$this->permissions['mod_org']) {
            Util::jump_to('index.php?r=' . $this->link . '/show');
        }

        require_once _adm_ . '/lib/lib.field.php';

        $id_org = Tangerine365\lib\Get::req('idst_group', DOTY_INT, 0);
        $fields_use = Tangerine365\lib\Get::req('fields_use', DOTY_MIXED, []);
        $fields_inherit = Tangerine365\lib\Get::req('fields_inherit', DOTY_MIXED, []);
        $fields_mandatory = Tangerine365\lib\Get::req('fields_mandatory', DOTY_MIXED, []);
        $fields_invisible = Tangerine365\lib\Get::req('fields_invisible', DOTY_MIXED, []);
        $fields_userinherit = Tangerine365\lib\Get::req('fields_userinherit', DOTY_MIXED, []);

        $nodedata = $this->model->getFolderById($id_org);

        $fl = new FieldList();
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $count = 0;
        $all_fields = $fl->getAllFields();
        $new_fields = [];

        foreach ($all_fields as $field) {
            $id_field = $field[FIELD_INFO_ID];

            if (isset($fields_use[$id_field])) {
                $arr_idgroups = [];
                if (isset($fields_inherit[$id_field])) {
                    //$arr_idorgs = $acl_man->getGroupGDescendants($id_org);
                    //$arr_idorgs[] = $id_org;
                    //$arr_idorgs = array_unique($arr_idorgs);
                    $arr_idgroups[] = $acl_man->getGroupST('oc_' . $id_org);
                    $arr_idgroups[] = $acl_man->getGroupST('ocd_' . $id_org);
                } else {
                    $arr_idgroups[] = $acl_man->getGroupST('oc_' . $id_org);
                    $fl->removeFieldFromGroup($id_field, $acl_man->getGroupST('ocd_' . $id_org));
                }

                foreach ($arr_idgroups as $idst_group) {
                    $res = $fl->addFieldToGroup(
                        $id_field,
                        $idst_group,
                        isset($fields_mandatory[$id_field]) ? 'true' : 'false',
                        isset($fields_invisible[$id_field]) ? 'readwrite' : 'readonly',
                        isset($fields_userinherit[$id_field]) ? 1 : 0
                    );
                    if ($res) {
                        ++$count;
                    }
                }
            } else {
                $res = $fl->removeFieldFromGroup($id_field, $acl_man->getGroupST('oc_' . $id_org));
                $res = $fl->removeFieldFromGroup($id_field, $acl_man->getGroupST('ocd_' . $id_org));
                if ($res) {
                    ++$count;
                }
            }
        }
        foreach ($arr_idgroups as $idst) {
            $new_fields[] = $this->getFieldGroupById($idst);
        }

        //TODO: EVT_OBJECT (§)
        //$event = new \appCore\Events\Core\User\UsersManagementOrgChartEditNodeFieldsEvent();
        //$event->setNode($nodedata);
        //$event->setFields($new_fields);
        //TODO: EVT_LAUNCH (&)
        //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementOrgChartEditNodeFieldsEvent::EVENT_NAME, $event);

        \Tangerine365\lib\Audit\AuditLog::record('Organization Node Custom Fields Update', [
            'summary' => 'Custom fields assigned to organization chart node changed',
            'event_type' => 'org_node.fields_updated',
            'category' => 'user',
            'resource' => $this->auditNodeResource($id_org),
            'context' => [
                'Fields Used' => count($fields_use),
                'Inherited By Sub-nodes' => count($fields_inherit),
                'Mandatory' => count($fields_mandatory),
            ],
        ]);

        $output = ['success' => true, 'total' => count($fields_use), 'done' => $count];
        echo $this->json->encode($output);
    }

    /**
     * Audit resource for an org chart node (name resolved best effort).
     */
    private function auditNodeResource($idOrg)
    {
        $name = null;
        try {
            $name = $this->model->getFolderTranslation((int) $idOrg) ?: null;
        } catch (\Throwable $e) {
            $name = null;
        }

        return \Tangerine365\lib\Audit\AuditLog::resource('org_node', (int) $idOrg, $name, ['label' => 'Organization Node']);
    }

    public function assoc()
    {
        //check permissions
        if (!$this->permissions['associate_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if (!$this->userInTenantScope($id_user, '%adm_user')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        $id_org = Tangerine365\lib\Get::req('id_org', DOTY_INT, -1);
        $success = false;
        if ($id_user > 0 && $id_org > 0) { //idst of the user must be valid and the orgbranch must not be the root
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $idst_org = $acl_man->getGroupST('oc_' . $id_org);
            $idst_orgd = $acl_man->getGroupST('ocd_' . $id_org);
            //add to group
            $acl_man->addToGroup($idst_org, $id_user);
            $acl_man->addToGroup($idst_orgd, $id_user);
            $success = true;

            // apply enroll rules
            $lang_code = $acl_man->getSettingValueOfUsers('ui.language', [$id_user]);
            $lang_code = ($lang_code ?: Lang::getDefault());

            $enrollrules = new EnrollrulesAlms();
            $enrollrules->applyRules('_USER_ASSIGNED_TO_TREE', [$id_user], $lang_code, $id_org);
            $enrollrules->applyRulesMultiLang('_USER_ASSIGNED_TO_TREE', [$id_user], $id_org);

            \Tangerine365\lib\Audit\AuditLog::record('User Assignment to Node', [
                'summary' => 'User added to organization chart node',
                'event_type' => 'user.node_assigned',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::user($id_user),
                'related' => [$this->auditNodeResource($id_org)],
                'related_label' => 'Organization Node',
            ]);
        }
        $output = ['success' => $success];
        echo $this->json->encode($output);
    }

    private function getFieldGroupById($idst)
    {
        $sql = "SELECT * FROM core_group_fields WHERE idst = {$idst}";
        $query = sql_query($sql);

        return sql_fetch_object($query);
    }

    /**
     * On cloud, the top node of a tenant (a direct child of the root with a domain config) is the tenant node.
     *
     * @return array{0:bool,1:?int} [the node is a tenant node, the tenant node the given node belongs to]
     */
    /** 1Gov: the chart root carries the tenant's name, so only the base Super Admin may rename it. */
    private function canRenameRoot(): bool
    {
        return !is1Gov() || isBaseSuperAdmin();
    }

    private function tenantNodeInfo(int $idOrg): array
    {
        if (!isCloudInstance() || $idOrg <= 0) {
            return [false, null];
        }

        $tenantOrg = TenantContext::getTenantIdFromOrgTree($idOrg);
        if (empty($tenantOrg) || empty(TenantContext::getTenantByOrgId($tenantOrg))) {
            return [false, null];
        }

        return [$tenantOrg === $idOrg, $tenantOrg];
    }

    /**
     * Users left outside every node of the tenant after leaving a sub-node go back to the tenant node.
     */
    private function returnUsersToTenantNode(array $idsts, int $tenantOrg): void
    {
        $idsts = array_values(array_filter(array_map('intval', $idsts)));
        $res = sql_query('SELECT iLeft, iRight, idst_oc, idst_ocd FROM core_org_chart_tree WHERE idOrg = ' . $tenantOrg);
        $tenant = $res ? sql_fetch_assoc($res) : null;
        if (empty($idsts) || empty($tenant)) {
            return;
        }

        $stillInside = [];
        $res = sql_query('SELECT DISTINCT gm.idstMember FROM core_group_members gm'
            . ' JOIN core_org_chart_tree t ON (t.idst_oc = gm.idst OR t.idst_ocd = gm.idst)'
            . ' WHERE gm.idstMember IN (' . implode(',', $idsts) . ')'
            . ' AND t.iLeft >= ' . (int)$tenant['iLeft'] . ' AND t.iRight <= ' . (int)$tenant['iRight']);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $stillInside[(int)$row['idstMember']] = true;
        }

        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
        $back = array_values(array_filter($idsts, fn($idst) => !isset($stillInside[$idst])));
        if (!empty($back)) {
            $acl_manager->addToGroup((int)$tenant['idst_oc'], $back);
            $acl_manager->addToGroup((int)$tenant['idst_ocd'], $back);
        }
    }

    public function unassoc()
    {
        //check permissions
        if (!$this->permissions['associate_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if (!$this->userInTenantScope($id_user, '%adm_user')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        $id_org = Tangerine365\lib\Get::req('id_org', DOTY_INT, -1);
        $success = false;
        if ($id_org == 0) {
            $success = true;
        }

        // a user cannot be removed from their tenant node, only from a sub-node (and then goes back to the tenant node)
        [$isTenantNode, $tenantOrg] = $this->tenantNodeInfo($id_org);
        if ($isTenantNode) {
            echo $this->json->encode(['success' => false, 'message' => 'Users can only be removed from a sub-node. Everyone stays in their organization\'s main node.']);

            return;
        }
        // 1Gov: only a tenant's sub-node, never the root or a main node: everyone stays in their organization's main node
        if (is1Gov() && empty($tenantOrg)) {
            echo $this->json->encode(['success' => false, 'message' => 'Users can only be removed from a sub-node. Everyone stays in their organization\'s main node.']);

            return;
        }

        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
        if ($id_user > 0 && $id_org > 0) { //idst of the user must be valid and the orgbranch must not be the root
            $idst_org = $acl_manager->getGroupST('oc_' . $id_org);
            $idst_orgd = $acl_manager->getGroupST('ocd_' . $id_org);
            //cancel from group
            $acl_manager->removeFromGroup($idst_org, $id_user);
            $acl_manager->removeFromGroup($idst_orgd, $id_user);
            if ($tenantOrg) {
                $this->returnUsersToTenantNode([$id_user], $tenantOrg);
            }
            $success = true;

            \Tangerine365\lib\Audit\AuditLog::record('User Removed from Node', [
                'summary' => 'User removed from organization chart node',
                'event_type' => 'user.node_unassigned',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::user($id_user),
                'related' => [$this->auditNodeResource($id_org)],
                'related_label' => 'Organization Node',
            ]);

            //TODO: EVT_OBJECT (§)
            //$event = new \appCore\Events\Core\User\UsersManagementOrgChartRemoveEvent();
            //$model = new UsermanagementAdm();
            //$user = $model->getProfileData($id_user);
            //$event->setUser($user);
            //TODO: EVT_LAUNCH (&)
            //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementOrgChartRemoveEvent::EVENT_NAME, $event);

            require_once _base_ . '/lib/lib.eventmanager.php';

            $uinfo = $acl_manager->getUser($id_user, false);

            $array_subst = [
                '[url]' => getCurrentSiteUrl(),
                '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                '[username]' => $uinfo[ACL_INFO_USERID],
            ];

            // message to user that is odified
            $msg_composer = new EventMessageComposer();

            $msg_composer->setSubjectLangText('email', '_EVENT_CHANGE_NODE_USER_SBJ', false);
            $msg_composer->setBodyLangText('email', '_EVENT_CHANGE_NODE_USER_SBJ', $array_subst);

            $msg_composer->setBodyLangText('sms', '_EVENT_CHANGE_NODE_USER_SBJ_SMS', $array_subst);

            $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
            $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

            $recipients = $acl_manager->getGroupAllUser($permission_godadmin);
            $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));

            createNewAlert(
                'UserModNodeSuperAdmin',
                'directory',
                'edit',
                '1',
                'User ' . $id_user . ' was modified',
                $recipients,
                $msg_composer
            );
        }
        $output = ['success' => $success];
        echo $this->json->encode($output);
    }

    public function multiunassoc()
    {
        //check permissions
        if (!$this->permissions['associate_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
        $id_org = Tangerine365\lib\Get::req('id_org', DOTY_INT, -1);
        $output = ['success' => false];
        if ($id_org == 0) {
            $output['success'] = true;
            $output['count'] = 0;
            $output['list'] = [];
        }
        // a user cannot be removed from their tenant node, only from a sub-node (and then goes back to the tenant node)
        [$isTenantNode, $tenantOrg] = $this->tenantNodeInfo($id_org);
        if ($isTenantNode) {
            echo $this->json->encode(['success' => false, 'message' => 'Users can only be removed from a sub-node. Everyone stays in their organization\'s main node.']);

            return;
        }
        // 1Gov: only a tenant's sub-node, never the root or a main node: everyone stays in their organization's main node
        if (is1Gov() && empty($tenantOrg)) {
            echo $this->json->encode(['success' => false, 'message' => 'Users can only be removed from a sub-node. Everyone stays in their organization\'s main node.']);

            return;
        }

        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
        if ($users != '' && $id_org >= 0) {
            $idst_org = $acl_manager->getGroupST('oc_' . $id_org);
            $idst_orgd = $acl_manager->getGroupST('ocd_' . $id_org);
            $arr_users = explode(',', $users);

            $arr_members = $acl_manager->getGroupUMembers([$idst_org, $idst_orgd]);
            $arr_removed = array_intersect($arr_members, $arr_users);

            //cancel from group
            $acl_manager->removeFromGroup($idst_org, $arr_users);
            $acl_manager->removeFromGroup($idst_orgd, $arr_users);
            if ($tenantOrg) {
                $this->returnUsersToTenantNode($arr_users, $tenantOrg);
            }
            $output['success'] = true;
            $output['count'] = count($arr_removed);
            $output['list'] = $arr_removed;

            \Tangerine365\lib\Audit\AuditLog::record('Users Removed from Node', [
                'summary' => 'Users removed from organization chart node',
                'event_type' => 'user.node_unassigned',
                'category' => 'user',
                'resource' => $this->auditNodeResource($id_org),
                'related' => \Tangerine365\lib\Audit\AuditLog::users(array_map('intval', $arr_removed)),
                'related_total' => count($arr_removed),
                'related_label' => 'Removed Users',
            ]);

            $model = new UsermanagementAdm();
            $users = [];
            foreach ($arr_users as $idst) {
                $users[] = $model->getProfileData($idst);
            }
            //TODO: EVT_OBJECT (§)
            //$event = new \appCore\Events\Core\User\UsersManagementOrgChartRemoveEvent();
            //$event->setUsers($users);
            //TODO: EVT_LAUNCH (&)
            //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementOrgChartRemoveEvent::EVENT_NAME, $event);

            $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
            $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

            $recipients = $acl_manager->getGroupAllUser($permission_godadmin);
            $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));

            foreach ($arr_users as $idst) {
                require_once _base_ . '/lib/lib.eventmanager.php';

                $uinfo = $acl_manager->getUser($idst, false);

                $array_subst = [
                    '[url]' => getCurrentSiteUrl(),
                    '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                    '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                    '[username]' => $uinfo[ACL_INFO_USERID],
                ];

                // message to user that is odified
                $msg_composer = new EventMessageComposer();

                $msg_composer->setSubjectLangText('email', '_EVENT_CHANGE_NODE_USER_SBJ', false);
                $msg_composer->setBodyLangText('email', '_EVENT_CHANGE_NODE_USER_SBJ', $array_subst);

                $msg_composer->setBodyLangText('sms', '_EVENT_CHANGE_NODE_USER_SBJ_SMS', $array_subst);

                createNewAlert(
                    'UserModNodeSuperAdmin',
                    'directory',
                    'edit',
                    '1',
                    'User ' . $idst . ' was modified',
                    $recipients,
                    $msg_composer
                );
            }
        }
        echo $this->json->encode($output);
    }

    public function movefolder()
    {
        //check permissions
        if (!$this->permissions['mod_org']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $src = Tangerine365\lib\Get::req('src', DOTY_INT, -1);
        $dest = Tangerine365\lib\Get::req('dest', DOTY_INT, -1);
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
        //&$folder, &$parentFolder, $newfoldername = FALSE

        $success = false;
        if ($src > 0 && $dest >= 0) {
            $idst_src = $acl_manager->getGroupST('/oc_' . $src);
            $idst_src_d = $acl_manager->getGroupST('/ocd_' . $src);

            $idst_dest = $acl_manager->getGroupST('/oc_' . $dest);
            $idst_dest_d = $acl_manager->getGroupST('/ocd_' . $dest);

            //...
        }

        $output = ['success' => $success];
        echo $this->json->encode($output);
    }

    public function changepwdTask()
    {
        //check permissions
        if (!$this->permissions['mod_user'] || !canChangeUserPasswords()) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        if (Tangerine365\lib\Get::cfg('demo_mode')) {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror('Cannot mod password during demo mode.');
            echo $this->json->encode($output);

            return;
        }

        $this->render('changepwd', [
            'title' => Lang::t('_CHANGEPASSWORD', 'profile'),
            'json' => $this->json,
        ]);
    }

    public function changepwd_actionTask()
    {
        //check permissions
        if (!$this->permissions['mod_user'] || !canChangeUserPasswords()) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        if (Tangerine365\lib\Get::cfg('demo_mode')) {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror('Cannot mod password during demo mode.');
            echo $this->json->encode($output);

            return;
        }

        $userid = Tangerine365\lib\Get::req('userid', DOTY_STRING, '');
        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);
        if (!$this->userInTenantScope($idst, '%adm_user')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        if (is1GovAccountLocked($idst)) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        $new_password = Tangerine365\lib\Get::req('new_password', DOTY_STRING, '');
        $confirm_password = Tangerine365\lib\Get::req('confirm_password', DOTY_STRING, '');
        $force_changepwd = Tangerine365\lib\Get::req('force_changepwd', DOTY_INT, 0);
        $output = [];
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        if ($new_password == '' || $confirm_password == '') {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror(Lang::t('_REG_PASS_MIN_CHAR', 'register', ['[min_char]' => 1]));
            echo $this->json->encode($output);

            return;
        }

        if ($new_password != $confirm_password) {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror(Lang::t('_ERR_PASSWORD_NO_MATCH', 'register'));
            echo $this->json->encode($output);

            return;
        }

        if ($idst <= 0) {
            if ($userid == '') {
                $output['success'] = false;
                $output['message'] = UIFeedback::perror(Lang::t('_ERR_INVALID_USER', 'register'));
                echo $this->json->encode($output);

                return;
            }
            $idst = $acl_man->getUserST($userid);
            if ($idst === false) {
                $output['success'] = false;
                $output['message'] = UIFeedback::perror(Lang::t('_ERR_INVALID_USER', 'register'));
                echo $this->json->encode($output);

                return;
            }
        } else {
            $_userid = $acl_man->getUserid($idst);
            if ($_userid != $userid) {
                $idst = $acl_man->getUserST($userid);
                if (!$idst) {
                    $output['success'] = false;
                    $output['message'] = UIFeedback::perror(Lang::t('_OPERATION_FAILURE', 'standard'));
                    echo $this->json->encode($output);

                    return;
                }
            }
        }

        $res = $this->model->changePassword($idst, $new_password, $force_changepwd);
        if ($res) {
            $output['success'] = true;
            $output['message'] = UIFeedback::pinfo(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } else {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror(Lang::t('_OPERATION_FAILURE', 'standard') . ': <b>' . $userid . '</b>');
        }
        echo $this->json->encode($output);
    }

    public function users_autocompleteTask()
    {
        $query = Tangerine365\lib\Get::req('query', DOTY_STRING, '');
        $results = Tangerine365\lib\Get::Req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $output = ['users' => []];
        if ($query != '') {
            $users = $this->model->searchUsersByUserid($query, $results, true);
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            foreach ($users as $user) {
                $_userid = $acl_man->relativeId($user->userid);
                $output['users'][] = [
                    'idst' => $user->idst,
                    'userid' => $_userid,
                    'userid_highlight' => Layout::highlight($_userid, $query),
                    'name' => $user->lastname . ' ' . $user->firstname,
                ];
            }
        }
        echo $this->json->encode($output);
    }

    public function importusers()
    {
        $base_url = 'index.php?r=' . $this->link . '/show';

        //check permissions
        if (!$this->permissions['add_user']) {
            Util::jump_to($base_url);
        }

        $idOrg = Tangerine365\lib\Get::req('id', DOTY_INT, -1);
        if ($idOrg < 0) {
            return false;
        }
        // the node decides the organization the users are created and updated in: an admin's own nodes only
        if (!$this->model->mayUseNode($idOrg)) {
            Util::jump_to($base_url . '&res=err_import_tenant');
        }
        $step = Tangerine365\lib\Get::req('step', DOTY_INT, 1);
        $params = ['id_org' => $idOrg, 'step' => $step];
        $tenant_id = null;
        if(iscloudinstance()){
            $tenant_id = TenantContext::getTenantIdFromOrgTree($idOrg);
            if (empty($tenant_id) || empty(TenantContext::getTenantByOrgId($tenant_id))) {
                $tenant_id = null;
            }
        }
        
        $undo = Tangerine365\lib\Get::req('import_groupcancel', DOTY_MIXED, false);
        if ($undo) {
            Util::jump_to($base_url);
        }

        switch ($step) {
            case 1:
                break;

            case 2:
                $params['orgchart_list'] = $this->model->getOrgChartDropdownList(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

                require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.upload.php');

                // ----------- file upload -----------------------------------------
                if ($_FILES['file_import']['name'] == '' || !is_uploaded_file($_FILES['file_import']['tmp_name'])) {
                    Util::jump_to($base_url . '&res=no_file');
                } elseif (!Validator::validateCSV($_FILES['file_import']['tmp_name'])) {
                    Util::jump_to($base_url . '&res=invalid_file_type');
                } else {
                    $first_row_header = (Tangerine365\lib\Get::req('import_first_row_header', DOTY_STRING, 'false') == 'true');
                    if (($handle = fopen($_FILES['file_import']['tmp_name'], 'r')) !== false) {

                        if ($first_row_header) fgetcsv($handle); // skip header

                        $hasData = false;
                        while (($row = fgetcsv($handle)) !== false) {
                            if (trim(implode('', array_map('trim', $row))) !== '') {
                                $hasData = true;
                                break;
                            }
                        }
                        fclose($handle);

                        if (!$hasData) Util::jump_to($base_url . '&res=no_data');
                    }
                    $path = '/appCore/';
                    $savefile = mt_rand(0, 100) . '_' . time() . '_' . sanitize_filename($_FILES['file_import']['name']);
                    if (!file_exists(_files_ . $path . $savefile)) {
                        sl_open_fileoperations();
                        if (!sl_upload($_FILES['file_import']['tmp_name'], $path . $savefile)) {
                            sl_close_fileoperations();

                            Util::jump_to($base_url . '&res=no_upload');
                        }
                        sl_close_fileoperations();
                    } else {
                        $this->session->getFlashBag()->add('error', Lang::t('_ERROR_UPLOAD'));
                        Util::jump_to($base_url . '&res=no_upload');
                    }
                }

                require_once _adm_ . '/modules/org_chart/import.org_chart.php';
                $separator_info = Tangerine365\lib\Get::req('import_separator', DOTY_STRING, ',');
                $separator = false;
                switch ($separator_info) {
                    case 'comma':
                        $separator = ',';
                        break;
                    case 'dotcomma':
                        $separator = ';';
                        break;
                    case 'manual':
                        $separator = Tangerine365\lib\Get::req('import_separator_manual', DOTY_STRING, '');
                        break;
                }
                $first_row_header = (Tangerine365\lib\Get::req('import_first_row_header', DOTY_STRING, 'false') == 'true');
                $import_charset = Tangerine365\lib\Get::req('import_charset', DOTY_STRING, 'UTF-8');
                if (trim($import_charset) === '') {
                    $import_charset = 'UTF-8';
                }

                $pwd_force_change_policy = Tangerine365\lib\Get::req('pwd_force_change_policy', DOTY_STRING, 'do_nothing');
                $set_password = Tangerine365\lib\Get::req('set_password', DOTY_STRING, 'no_action');
                $use_manual_password = Tangerine365\lib\Get::req('use_manual_password', DOTY_BOOL, false);
                $manual_password = Tangerine365\lib\Get::req('manual_password', DOTY_STRING, '');

                $src = new DeceboImport_SourceCSV([
                    'filename' => _files_ . $path . $savefile,
                    'separator' => $separator,
                    'first_row_header' => $first_row_header,
                    'import_charset' => $import_charset,
                ]);
                $dst = new ImportUser([
                    'dbconn' => $GLOBALS['dbConn'],
                    'tree' => $idOrg,
                    'pwd_force_change_policy' => $pwd_force_change_policy,
                    'set_password' => $set_password,
                    'use_manual_password' => false,
                    'manual_password' => null,
                    'send_alert' => 0,
                    'action_on_users' => 'create_and_update',
                    'tenant_id' => $tenant_id,
                ]);

                $src->connect();
                $dst->connect();

                $importer = new Tangerine365Import();
                $importer->setSource($src);
                $importer->setDestination($dst);

                $params['UIMap'] = $importer->getUIMap();
                $params['tot_row'] = $importer->getTotRow();
                $params['filename'] = _files_ . $path . $savefile;
                $params['first_row_header'] = $first_row_header;
                $params['separator'] = $separator;
                $params['import_charset'] = $import_charset;

                break;

            case 3:
                //if (!Tangerine365\lib\Get::pReq('send_alert', DOTY_INT, 0) && Tangerine365\lib\Get::req('set_password', DOTY_STRING, 'from_file') != 'from_file') {
                //    Util::jump_to($base_url.'&res=need_to_alert' );
                //}

                $filename = Tangerine365\lib\Get::req('filename', DOTY_STRING, '');
                if ($filename == '' || !file_exists($filename)) {
                    Notification::error(Lang::t('_IMPORT_FILE_NOT_FOUND', 'usermanagement', [], false, 'Import file not found or already processed.'));
                    Util::jump_to($base_url);
                }
                $separator = Tangerine365\lib\Get::req('import_separator', DOTY_STRING, ',');
                $first_row_header = Tangerine365\lib\Get::req('import_first_row_header', DOTY_STRING, 'false') == 'true';
                $import_charset = Tangerine365\lib\Get::req('import_charset', DOTY_STRING, 'UTF-8');
                if (trim($import_charset) === '') {
                    $import_charset = 'UTF-8';
                }

                require_once _adm_ . '/modules/org_chart/import.org_chart.php';
                $src = new DeceboImport_SourceCSV([
                    'filename' => $filename,
                    'separator' => $separator,
                    'first_row_header' => $first_row_header,
                    'import_charset' => $import_charset,
                ]);
                $dst = new ImportUser([
                    'dbconn' => $GLOBALS['dbConn'],
                    'tree' => $idOrg,
                    'pwd_force_change_policy' => Tangerine365\lib\Get::req('pwd_force_change_policy', DOTY_STRING, 'do_nothing'),
                    'set_password' => Tangerine365\lib\Get::req('set_password', DOTY_STRING, 'from_file'),
                    'manual_password' => Tangerine365\lib\Get::req('password_to_insert', DOTY_STRING, 'automatic_password') == 'use_manual_password' ? Tangerine365\lib\Get::req('manual_password', DOTY_STRING, null) : null,
                    'send_alert' => Tangerine365\lib\Get::pReq('send_alert', DOTY_INT, 0),
                    'action_on_users' => Tangerine365\lib\Get::pReq('action_on_users', DOTY_STRING, 'create_and_update'),
                    'tenant_id' => $tenant_id,
                ]);
                $src->connect();
                $dst->connect();

                $importer = new Tangerine365Import();
                $importer->setSource($src);
                $importer->setDestination($dst);

                $importer->parseMap();
                if (
                    !in_array('userid', $importer->import_map)
                    || !in_array(array_search('userid', $importer->import_map), array_keys($importer->import_tocompare))
                ) {
                    Util::jump_to($base_url . '&res=userid_needed');
                }

                foreach ($importer->import_map as $im) {
                    if ($im != TANGERINE365IMPORT_IGNORE && count(array_keys($importer->import_map, $im)) > 1) {
                        Util::jump_to($base_url . '&res=field_repeated');
                    }
                }

                $results = $importer->doImport();

                $users = $dst->getNewImportedIdst();
                //apply enroll rules
                if (!empty($users)) {
                    $model = new UsermanagementAdm();
                    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
                    $arr_users = [];
                    $userIdsts = $userIds = [];
                    foreach ($users as $idst) {
                        $userData = $model->getProfileData($idst);
                        $arr_users[] = $userData;
                        $userIdsts[] = $userData->idst;
                        $userIds[] = $acl_man->relativeId($userData->userid);
                    }

                    //TODO: EVT_OBJECT (§)
                    //$event = new \appCore\Events\Core\User\UsersManagementCSVimportEvent();
                    //$event->setUsers($arr_users);
                    //TODO: EVT_LAUNCH (&)
                    //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementCSVimportEvent::EVENT_NAME, $event);

                    $enrollrules = new EnrollrulesAlms();
                    $enrollrules->newRules('_NEW_IMPORTED_USER', $users, 'all', $idOrg);

                    // Import Users
                    Events::trigger('core.logger.activitylog', [
                        'action' => 'User Imports',
                        'details' => 'Imported Users into the system' .
                            implode("<br>", array_map(function ($u_idst, $u_userid) {
                                return "Userid: $u_idst, Username: $u_userid";
                            }, $userIdsts, $userIds)),
                        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                        'other_info' => ''
                    ]);
                }

                $src->close();
                $dst->close();

                $buffer = '';
                if (count($results) > 1) {
                    require_once _base_ . '/lib/lib.table.php';
                    $buffer .= Lang::t('_ERRORS', 'admin_directory') . ': <b>' . (count($results) - 1) . '</b><br/>';
                    $table = new Table(
                        Tangerine365\lib\Get::sett('visuItem', 25),
                        Lang::t('_ERRORS', 'admin_directory'),
                        Lang::t('_ERRORS', 'admin_directory')
                    );
                    $table->setColsStyle(['', '']);
                    $table->addHead([
                        Lang::t('_ROW', 'admin_directory'),
                        Lang::t('_DESCRIPTION', 'admin_directory'),
                    ]);

                    foreach ($results as $key => $err_val) {
                        if ($key != 0) {
                            $table->addBody([$key, $err_val]);
                        }
                    }
                    $buffer .= $table->getTable();
                }

                if ($buffer === '') {
                    $buffer = '<br/><br/>';
                }

                $params['backUi'] = getBackUi($base_url, Lang::t('_BACK', 'standard'));
                $params['resultUi'] = Lang::t('_IMPORT', 'standard') . ': <b>' . ($first_row_header ? $results[0] - 1 : $results[0]) . '</b><br />';
                $params['results'] = $results;
                $params['table'] = $buffer;

                // remove uploaded file:
                require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.upload.php');
                sl_open_fileoperations();
                unlink($filename);
                sl_close_fileoperations();

                break;
            default:
                break;
        }

        $this->render('importusers', $params);
    }

    public function downloadsamplecsv()
    {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="users_import.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['username', 'email', 'firstname', 'lastname']);
        fputcsv($output, ['john.doe', 'sample@sample.com', 'John', 'Doe']);
        fputcsv($output, ['jane.smith', 'sample@sample.com', 'Jane', 'Smith']);
        fclose($output);
        exit;
    }

    protected function _formatCsvValue($value, $delimiter)
    {
        $formatted_value = str_replace($delimiter, '\\' . $delimiter, $value);

        return $delimiter . $formatted_value . $delimiter;
    }

    public function csvexport()
    {
        //check permissions
        if (!$this->permissions['view_user']) {
            Util::jump_to('index.php?r=' . $this->link . '/show');
        }

        require_once _base_ . '/lib/lib.download.php';
        require_once _adm_ . '/lib/lib.field.php';

        $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
        $separator = ',';
        $delimiter = '"';
        $line_end = "\r\n";

        $output = '';
        $fman = new FieldList();
        $field_list = $fman->getFlatAllFields();

        $head = [];
        $head[] = $this->_formatCsvValue(Lang::t('_USERNAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_FIRSTNAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_LASTNAME', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_EMAIL', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_SIGNATURE', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_REGISTER_DATE', 'standard'), $delimiter);
        $head[] = $this->_formatCsvValue(Lang::t('_LAST_ENTER', 'standard'), $delimiter);
        foreach ($field_list as $id_field => $field_translation) {
            $head[] = $this->_formatCsvValue($field_translation, $delimiter);
        }
        $output .= implode($separator, $head) . $line_end;

        if ($users != '') {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $arr_users = explode(',', $users);
            $arr_users = array_map(
                function ($value) {
                    return (int)$value;
                },
                $arr_users
            );
            $arr_users = array_unique($arr_users);
            $details = $this->model->getUsersDetails($arr_users, true, true);
            if (is_array($details)) {
                foreach ($details as $id_user => $detail) {
                    $row = [];
                    $row[] = $acl_man->relativeId($detail->userid);
                    $row[] = $detail->firstname;
                    $row[] = $detail->lastname;
                    $row[] = $detail->email;
                    $row[] = $detail->signature;
                    $row[] = $detail->register_date;
                    $row[] = $detail->lastenter;

                    foreach ($field_list as $id_field => $field_translation) {
                        $row[] = isset($detail->_custom_fields[$id_field]) ? $detail->_custom_fields[$id_field] : '';
                    }

                    //format row and produce a string text to add to CSV file
                    $csv_row = [];
                    foreach ($row as $row_data) {
                        $csv_row[] = $this->_formatCsvValue($row_data, $delimiter);
                    }

                    $output .= implode($separator, $csv_row) . $line_end;
                }
            }
        }

        \Tangerine365\lib\Audit\AuditLog::record('User List Export', [
            'summary' => 'Users exported to CSV',
            'event_type' => 'user.exported',
            'category' => 'user',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('user', null, 'Users export', ['label' => 'Users']),
            'context' => ['Users Exported' => isset($arr_users) ? count($arr_users) : 0, 'File' => 'users_export_' . date('Ymd') . '.csv'],
        ]);

        sendStrAsFile($output, 'users_export_' . date('Ymd') . '.csv');
    }

    public function profile_dialog()
    {
        //check permissions
        if (!$this->permissions['view_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.user_profile.php');

        $id_user = Tangerine365\lib\Get::req('id', DOTY_INT, -1);
        if (!$this->userInTenantScope($id_user)) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        if ($id_user <= 0) {
            //no luck with idst? then try with userid
            $userid = Tangerine365\lib\Get::req('userid', DOTY_STRING, '');
            $userid = TenantContext::formatUserId($userid);
            if ($userid != '') {
                $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;
                $id_user = $acl_man->getUserST($userid);
            }

            //neither userid is valid: return error
            if (!$id_user) {
                echo $this->json->encode([
                    'success' => false,
                    'message' => Lang::t('_INVALID_USER', 'admin_directory'),
                ]);

                return;
            }
        }

        $profile = new UserProfile($id_user);
        $profile->init('profile', 'framework', 'r=' . $this->link . '/editprofile&id_user=' . (int)$id_user, 'ap');
        $admin_can_mod = ($this->permissions['mod_user'] && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_ADMIN);
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN || $admin_can_mod) {
            $profile->enableGodMode();
        }
        //$profile->setEndUrl('index.php?modname=directory&op=org_chart#user_row_'.$id_user);

        //evento mostra dettaglio profilo

        //TODO: EVT_OBJECT (§)
        //$event = new \appCore\Events\Core\User\UsersManagementShowDetailsEvent();
        //$event->setProfile($profile);
        //TODO: EVT_LAUNCH (&)
        //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementShowDetailsEvent::EVENT_NAME, $event);

        $this->render('user_profile', [
            'id_user' => $id_user,
            'title' => Lang::t('_DETAILS', 'standard') . ': ' . $this->model->getUserId($id_user),
            'profile' => $profile,
            'model' => $this->model,
            'json' => $this->json,
        ]);
    }

    public function editprofile()
    {
        //check permissions
        if (!$this->permissions['mod_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.user_profile.php');

        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if (!$this->userInTenantScope($id_user, '%adm_user')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        if ($id_user > 0) {
            $profile = new UserProfile($id_user);
            $profile->init('profile', 'framework', 'r=' . $this->link . '/editprofile&id_user=' . (int)$id_user, 'ap');
            if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN) {
                $profile->enableGodMode();
            }

            echo '<br />'
                . '<div class="std_block">'
                . getBackUi('index.php?r=' . $this->link . '/show', Lang::t('_BACK', 'standard'))

                . $profile->performAction()

                . '</div>';
        }
    }

    public function show_waitingTask()
    {
        //check permissions
        if (!$this->permissions['approve_waiting_user']) {
            Util::jump_to('index.php?r=' . $this->link . '/show');
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('adm') . '/views/usermanagement/waiting_users.js', true, true);

        $userStatus  = Tangerine365\lib\Get::req('view', DOTY_STRING, '');

        $this->render('show_waiting', [
            'filter_text' => '',
            'userStatus' => $userStatus ,
        ]);
    }

    /**
     * 1Gov: accounts come from 1Gov SSO, so the deleted users list, the incomplete profiles list and the LDAP password
     * reset are not offered there. Back to User Management.
     */
    private function closedOn1Gov(): void
    {
        if (is1Gov()) {
            Util::jump_to('index.php?r=' . $this->link . '/show');
        }
    }

    public function show_deletedTask()
    {
        $this->closedOn1Gov();
        //check permissions
        if (!$this->permissions['view_deleted_user']) {
            Util::jump_to('index.php?r=' . $this->link . '/show');
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('adm') . '/views/usermanagement/deleted_users.js', true, true);
        $this->render('show_deleted', [
            'filter_text' => '',
        ]);
    }

    public function waiting_user_detailsTask()
    {
        //check permissions
        if (!$this->permissions['view_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        require_once _adm_ . '/lib/lib.field.php';
        $fman = new FieldList();

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
        if (!$this->userInTenantScope($id_user, '%adm_user_temp')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        $userid = $acl_man->relativeId($acl_man->getUserid($id_user));

        $this->render('waiting_user_details', [
            'id_user' => $id_user,
            'title' => Lang::t('_DETAILS', 'standard') . ': ' . $userid,
            'fields' => $fman,
            'json' => $this->json,
        ]);
    }

    public function getdeleteduserstabledataTask()
    {
        $this->closedOn1Gov();
        //check permissions
        if (!$this->permissions['view_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');
        $filter = Tangerine365\lib\Get::req('filter', DOTY_STRING, '');

        $total = $this->model->getDeletedUsersTotal($filter);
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

        $list = $this->model->getDeletedUsersList($pagination, $filter);

        //format models' data
        $records = [];
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        if (is_array($list)) {
            foreach ($list as $record) {
                $_userid = $acl_man->relativeId($record->userid);
                $records[] = [
                    'id' => (int)$record->idst,
                    'userid' => Layout::highlight($_userid, $filter),
                    'firstname' => Layout::highlight($record->firstname, $filter),
                    'lastname' => Layout::highlight($record->lastname, $filter),
                    'email' => Layout::highlight($record->email, $filter),
                    'deletion_date' => Format::date($record->deletion_date, 'datetime'),
                    'deleted_by' => $acl_man->relativeId($record->deleted_by),
                ];
            }
        }

        $output = [
            'startIndex' => $startIndex,
            'recordsReturned' => count($records),
            'sort' => $sort,
            'dir' => $dir,
            'totalRecords' => $total,
            'pageSize' => $rowsPerPage,
            'records' => $records,
        ];

        echo $this->json->encode($output);
    }

    public function getwaitinguserstabledataTask()
    {
        //check permissions
        if (!$this->permissions['approve_waiting_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $op = Tangerine365\lib\Get::req('op', DOTY_STRING, '');
        if ($op == 'selectall') {
            $filter = Tangerine365\lib\Get::req('filter', DOTY_STRING, '');
            $output = $this->model->getWaitingUsersIds($filter);
            echo $this->json->encode($output);

            return;
        }

        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');
        $filter = Tangerine365\lib\Get::req('filter', DOTY_STRING, '');
        $userStatus  = Tangerine365\lib\Get::req('view', DOTY_STRING, '');

        $total = $this->model->getWaitingUsersTotal($filter, $userStatus);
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

        $list = $this->model->getWaitingUsersList($pagination, $filter, $userStatus);

        //format models' data
        $records = [];
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        if (is_array($list)) {
            foreach ($list as $record) {
                $_userid = $acl_man->relativeId($record->userid);
                $_inserted_by = $record->inserted_by != '' ? $acl_man->relativeId($record->inserted_by) : '';
                $records[] = [
                    'id' => (int)$record->idst,
                    'userid' => Layout::highlight($_userid, $filter),
                    'firstname' => Layout::highlight($record->firstname, $filter),
                    'lastname' => Layout::highlight($record->lastname, $filter),
                    'email' => Layout::highlight($record->email, $filter),
                    'confirmed' => Layout::highlight($record->confirmed, $filter),
                    'insert_date' => Format::date($record->insert_date, 'datetime'),
                    'inserted_by' => $_inserted_by,
                    'del' => 'ajax.adm_server.php?r=' . $this->link . '/delete_waiting&id_user=' . (int)$record->idst,
                ];
            }
        }

        $output = [
            'startIndex' => $startIndex,
            'recordsReturned' => count($records),
            'sort' => $sort,
            'dir' => $dir,
            'totalRecords' => $total,
            'pageSize' => $rowsPerPage,
            'records' => $records,
        ];

        echo $this->json->encode($output);
    }

    public function confirm_waitingTask()
    {
        //check permissions
        if (!$this->permissions['approve_waiting_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $arr_users = [];
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if (!$this->userInTenantScope($id_user, '%adm_user_temp')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        if ($id_user > 0) {
            $arr_users = [$id_user];
        } else {
            $str_users = trim(Tangerine365\lib\Get::Req('users', DOTY_STRING, ''));
            $arr_users = $str_users != '' ? explode(',', $str_users) : [];
        }

        $output = [];
        if (!is_array($arr_users) || empty($arr_users)) {
            $output['success'] = false;
            $output['message'] = UIFeedback::pnotice(Lang::t('_NO_USERS_SPECIFIED', 'admin_directory'));
            echo $this->json->encode($output);

            return;
        }

        $res = $this->model->confirmWaitingUsers($arr_users);
        if ($res) {
            $output['success'] = true;
        } else {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror(Lang::t('_OPERATION_FAILURE', 'standard'));
        }
        echo $this->json->encode($output);
    }

    public function delete_waitingTask()
    {
        //check permissions
        if (!$this->permissions['approve_waiting_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $arr_users = [];
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if (!$this->userInTenantScope($id_user, '%adm_user_temp')) {
            echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

            return;
        }
        if ($id_user > 0) {
            $arr_users = [$id_user];
        } else {
            $str_users = trim(Tangerine365\lib\Get::Req('users', DOTY_STRING, ''));
            $arr_users = $str_users != '' ? explode(',', $str_users) : [];
        }

        $output = [];
        if (!is_array($arr_users) || empty($arr_users)) {
            $output['success'] = false;
            $output['message'] = UIFeedback::pnotice(Lang::t('_NO_USERS_SPECIFIED', 'admin_directory'));
            echo $this->json->encode($output);

            return;
        }

        $res = $this->model->deleteWaitingUsers($arr_users);
        if ($res) {
            $output['success'] = true;
        } else {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror(Lang::t('_OPERATION_FAILURE', 'standard'));
        }
        echo $this->json->encode($output);
    }

    public function multimodTask()
    {
        if (!$this->permissions['mod_user'] || (is1Gov() && Tangerine365\lib\Get::req('reset_pwd', DOTY_INT, 0))) { // 1Gov: passwords live in 1Gov SSO
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        // the reset password menu item opens this same window: title it for what it does
        $title = Tangerine365\lib\Get::req('reset_pwd', DOTY_INT, 0) ? Lang::t('_RESET_PASSWORD', 'standard') : Lang::t('_MOD', 'admin_directory');
        $users_count = Tangerine365\lib\Get::req('users_count', DOTY_INT, 0);
        if ($users_count <= 0) {
            $output = [
                'success' => true,
                'header' => $title,
                'body' => Lang::t('_EMPTY_SELECTION', 'admin_directory'),
            ];
            echo $this->json->encode($output);

            return;
        }

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $level = ADMIN_GROUP_USER;

        $arr_levels = $acl_man->getAdminLevels(); //index = idst; value = groupid;
        $levels = [];
        foreach ($arr_levels as $groupid_level => $idst_level) {
            // same levels the single create/edit forms offer to this admin
            if ($this->_canUseLevel($groupid_level)) {
                $levels[$groupid_level] = Lang::t('_DIRECTORY_' . $groupid_level, 'admin_directory');
            }
        }

        $info = [
            'firstname' => '',
            'lastname' => '',
            'email' => '',
            'level' => '',
        ];

        $language = Lang::getDefault();
        $languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLanguages();

        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.platform.php');
        $pman = &PlatformManager::createInstance(); // = new PlatformManager();
        $platforms = $pman->getPlatformList();

        require_once _adm_ . '/lib/lib.field.php';
        $fman = new \FieldList();
        $field_list = $fman->getFlatAllFields(array_keys($platforms));
        $fields_to_exclude = $fman->getFieldsByType('upload');

        $preference = new UserPreferences(0);
        $modify_mask = $preference->getModifyMask('ui.', true, true);

        $fields_mask = $fman->playFieldsForUser(-1, false, false, true, false, true);

        //build edit mask
        $this->render('multimod', [
            'users_count' => $users_count,
            'title' => $title,
            'levels' => $levels,
            'modify_mask' => $modify_mask,
            'fields_mask' => $fields_mask,
            'fields_to_exclude' => is_array($fields_to_exclude) ? $fields_to_exclude : [],
            'info' => $info,
            'json' => $this->json,
        ]);
    }

    public function multimod_actionTask()
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        if (!$this->permissions['mod_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $output = false;

        $users_str = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
        if (!$users_str) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid input')];
            echo $this->json->encode($output);

            return;
        }
        $users = explode(',', $users_str);
        if (empty($users)) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('invalid input')];
            echo $this->json->encode($output);

            return;
        }

        $info = new stdClass();
        $to_update = Tangerine365\lib\Get::req('to_change', DOTY_MIXED, []);
        $count_updated = 0;

        //read input data
        $sel_properties = Tangerine365\lib\Get::req('multimod_sel', DOTY_MIXED, []);
        if (array_intersect_key($sel_properties, array_flip(['password', 'send_alert', 'force_change', 'link_reset_password']))) {
            foreach (array_filter(array_map('intval', explode(',', Tangerine365\lib\Get::req('users', DOTY_STRING, '')))) as $selectedIdst) {
                if (is1GovAccountLocked($selectedIdst)) {
                    // passwords and sign-in of 1Gov users are managed by Gov Workspace
                    echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

                    return;
                }
            }
        }
        $pref_properties = Tangerine365\lib\Get::req('multimod_selpref', DOTY_MIXED, []);
        $field_properties = Tangerine365\lib\Get::req('multimod_selfield', DOTY_MIXED, []);

        //validate input data
        $info = new stdClass();
        if (isset($sel_properties['firstname'])) {
            $info->firstname = Tangerine365\lib\Get::req('firstname', DOTY_STRING, '');
        }
        if (isset($sel_properties['lastname'])) {
            $info->lastname = Tangerine365\lib\Get::req('lastname', DOTY_STRING, '');
        }
        if (isset($sel_properties['email'])) {
            $info->email = Tangerine365\lib\Get::req('email', DOTY_STRING, '');
        }
        if (isset($sel_properties['password'])) {
            $pwd_1 = Tangerine365\lib\Get::req('new_password', DOTY_STRING, '');
            $pwd_2 = Tangerine365\lib\Get::req('new_password_confirm', DOTY_STRING, '');
            if ($pwd_1 == $pwd_2) {
                $info->password = $pwd_1;
            } else {
                $output = ['success' => false, 'message' => $this->_getErrorMessage('password mismatch')];
                echo $this->json->encode($output);

                return;
            }
        }
        if (isset($sel_properties['force_change'])) {
            $info->force_change = $sel_properties['force_change'] > 0;
        }

        if (isset($sel_properties['link_reset_password'])) {
            $info->force_change = $sel_properties['link_reset_password'] > 0;
        }

        if (isset($sel_properties['level'])) {
            $info->level = Tangerine365\lib\Get::req('level', DOTY_STRING, '');

            // an admin may only grant the levels the form offers, and never touch a Super Administrator
            $touchesSuperAdmin = false;
            if (!isSuperAdmin()) {
                foreach (array_filter(array_map('intval', $users)) as $selectedIdst) {
                    if ($acl_man->getUserLevelId($selectedIdst) === ADMIN_GROUP_GODADMIN) {
                        $touchesSuperAdmin = true;
                        break;
                    }
                }
            }
            if (!$this->_canUseLevel($info->level) || $touchesSuperAdmin) {
                echo $this->json->encode(['success' => false, 'message' => $this->_getErrorMessage('no permission')]);

                return;
            }
        }

        if (!empty($field_properties)) {
            require_once _adm_ . '/lib/lib.field.php';
            $fields = new \FieldList();

            $selected_fields = array_keys($field_properties);
            $finfo = $fields->getFieldsFromArray($selected_fields);

            $field_info = [];
            foreach ($finfo as $id_field => $data) {
                $input_data = Tangerine365\lib\Get::req('field_' . $data[FIELD_INFO_TYPE], DOTY_MIXED, []);
                if (isset($input_data[$id_field])) {
                    $value_to_set = '';
                    switch ($data[FIELD_INFO_TYPE]) {
                        case '':
                            $value_to_set = Format::dateDb($input_data[$id_field], 'date');
                            break;
                        default:
                            $value_to_set = $input_data[$id_field];
                    }
                    $field_info[$id_field] = $value_to_set;
                }
            }

            $info->__fields = $field_info;
        }

        if (!empty($pref_properties)) {
            $info->__preferences = $pref_properties;
        }

        //TODO: EVT_OBJECT (§)
        //$event = new \appCore\Events\Core\User\UsersManagementEditEvent();
        //$event->setType('multiple');
        //$event->setUsers($users);
        //TODO: EVT_LAUNCH (&)
        //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementEditEvent::EVENT_NAME, $event);
        //$users = $event->getUsers();

        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        //send email alert
        if (isset($sel_properties['send_alert']) && isset($sel_properties['password']) && !empty($info->password)) {
            $uma = new UsermanagementAdm();

            $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
            $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

            $adminRecipients = $acl_manager->getGroupAllUser($permission_godadmin);
            $adminRecipients = array_merge($adminRecipients, $acl_manager->getGroupAllUser($permission_admin));

            foreach ($users as $user) {
                $reg_code = null;
                if ($nodes = $uma->getUserFolders($user)) {
                    $idst_oc = array_keys($nodes)[0];

                    if ($query = sql_query("SELECT idOrg FROM %adm_org_chart_tree WHERE idst_oc = $idst_oc LIMIT 1")) {
                        $reg_code = sql_fetch_object($query)->idOrg;
                    }
                }

                $array_subst = [
                    '[url]' => getCurrentSiteUrl(),
                    '[userid]' => $acl_manager->getUserid($user),
                    '[dynamic_link]' => getCurrentSiteUrl(),
                    '[password]' => $info->password,
                ];

                require_once _base_ . '/lib/lib.eventmanager.php';
                $msg_composer = new EventMessageComposer();

                $msg_composer->setSubjectLangText('email', '_MODIFIED_USER_SBJ', false);
                $msg_composer->setBodyLangText('email', '_MODIFIED_USER_TEXT', $array_subst);

                $msg_composer->setBodyLangText('sms', '_MODIFIED_USER_TEXT_SMS', $array_subst);
                if (!empty($info->password)) {
                    $msg_composer->setBodyLangText('email', '_PASSWORD_CHANGED', ['[password]' => $info->password]);
                    $msg_composer->setBodyLangText('sms', '_PASSWORD_CHANGED_SMS', ['[password]' => $info->password]);
                }

                createNewAlert('UserMod', 'directory', 'edit', '1', 'User ' . $user . ' was modified',
                    [$user], $msg_composer);

                $uinfo = $acl_manager->getUser($user, false);

                $array_subst = [
                    '[url]' => getCurrentSiteUrl(),
                    '[dynamic_link]' => getCurrentSiteUrl(),
                    '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                    '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                    '[username]' => $user,
                ];

                // message to user that is odified
                $msg_composer = new EventMessageComposer();

                $msg_composer->setSubjectLangText('email', '_EVENT_MOD_USER_SBJ', false);
                $msg_composer->setBodyLangText('email', '_EVENT_MOD_USER_TEXT', $array_subst);

                $msg_composer->setBodyLangText('sms', '_EVENT_MOD_USER_TEXT_SMS', $array_subst);

                createNewAlert('UserModSuperAdmin', 'directory', 'edit', '1', 'User ' . $user . ' was modified',
                    $adminRecipients, $msg_composer);
            }
        }

        //send email link change password
        if (isset($sel_properties['link_reset_password'])) {
            require_once _base_ . '/appCore/models/HomepageAdm.php';
            $homepageAdmModel = new HomepageAdm();
            foreach ($users as $user) {
                $res = $homepageAdmModel->sendLostPwd($acl_man->getUserid($user));
            }
        }

        $res = $this->model->updateMultipleUsers($users, $info);

        // One record for the whole bulk edit: changed fields and non-secret new values, never the password
        $auditChanges = [];
        foreach (['firstname' => 'First Name', 'lastname' => 'Last Name', 'email' => 'Email', 'force_change' => 'Force Change At Next Login', 'level' => 'Level'] as $prop => $label) {
            if (property_exists($info, $prop)) {
                $value = $info->$prop;
                if ($prop === 'force_change') {
                    $value = $value ? 'Yes' : 'No';
                } elseif ($prop === 'level') {
                    $value = UsermanagementAdm::levelLabel($value);
                }
                $auditChanges[$label] = $value;
            }
        }
        if (property_exists($info, 'password')) {
            $auditChanges['Sign-in'] = 'New password set by administrator'; // a "password" key would be redacted
        }
        if (!empty($info->__fields)) {
            $auditChanges['Custom Fields'] = count($info->__fields) . ' updated';
        }
        if (isset($sel_properties['link_reset_password'])) {
            $auditChanges['Sign-in Reset Link'] = 'Sent';
        }
        $auditIdsts = array_values(array_filter(array_map('intval', $users)));
        $auditNames = (array)$acl_man->getArrUserST(array_slice($auditIdsts, 0, \Tangerine365\lib\Audit\AuditLog::MAX_RELATED), true);
        \Tangerine365\lib\Audit\AuditLog::record('Bulk User Update', [
            'summary' => $res ? 'Users updated in bulk' : 'Bulk user update failed',
            'event_type' => 'user.bulk_updated',
            'category' => isset($auditChanges['Sign-in']) || isset($auditChanges['Level']) || isset($auditChanges['Force Change At Next Login']) ? 'security' : 'user',
            'result' => $res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'related' => \Tangerine365\lib\Audit\AuditLog::users(array_keys($auditNames), array_values($auditNames)),
            'related_total' => count($auditIdsts),
            'related_label' => 'Users',
            'context' => $auditChanges + ['Users' => count($auditIdsts)],
        ]);

        if (!$res) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('server error')];
        } else {
            $output = ['success' => true, 'update' => $count_updated];
        }
        echo $this->json->encode($output);
    }

    public function gettreedata_create()
    {
        $command = Tangerine365\lib\Get::req('command', DOTY_ALPHANUM, '');

        switch ($command) {
            case 'expand':
                //check permissions
                if (!$this->permissions['view_org']) {
                    $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
                    echo $this->json->encode($output);

                    return;
                }

                $idOrg = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);
                $initial = (Tangerine365\lib\Get::req('initial', DOTY_INT, 0) > 0 ? true : false);

                if ($initial) {
                    //get selected node from session and set the expanded tree
                    $idOrg = $this->_getSessionValue('selected_node', 0); //$this->_getSelectedNode();
                    $nodes = $this->model->getOrgChartInitialNodes($idOrg, true);

                    //set output
                    if (is_array($nodes)) {
                        $output = [
                            'success' => true,
                            'nodes' => $nodes,
                            'initial' => $initial,
                        ];
                    } else {
                        $output = ['success' => false];
                    }
                } else {
                    //extract node data
                    $nodes = $this->model->getOrgChartNodes($idOrg, false, false, true);

                    //set output
                    $output = [
                        'success' => true,
                        'nodes' => $nodes,
                        'initial' => $initial,
                    ];
                }
                echo $this->json->encode($output);

                break;

            case 'set_selected_node':
                break;

            default:
                $output = [];
                $output['success'] = false;
                echo $this->json->encode($output);
        } // end switch
    }

    /**
     * Check which levels an admin can manage in users creation.
     *
     * @param string $level_to_check
     *
     * @return bool
     */
    protected function _canUseLevel($level_to_check)
    {
        $my_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($my_level == ADMIN_GROUP_GODADMIN) {
            return true;
        }
        if ($my_level == ADMIN_GROUP_USER) {
            return false;
        }

        if ($my_level == ADMIN_GROUP_ADMIN) {
            if (isCloudInstance()) {
                return in_array(
                    $level_to_check,
                    [ADMIN_GROUP_ADMIN, ADMIN_GROUP_USER],
                    true
                );
            }

            return $level_to_check == ADMIN_GROUP_USER;
        }

        return false;
    }

    public function show_incompleteprofilesTask()
    {
        $this->closedOn1Gov();
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('adm') . '/views/usermanagement/incompleteprofiles.js', true, true);
        $list = $this->model->getIncompleteProfileUsersList();
        // echo"<pre>";var_dump($list);echo"</pre>";exit;
        $this->render('show_incompleteprofiles', [
            'filter_text' => '',
        ]);
    }

    public function getincompleteprofileuserstabledataTask()
    {
        $this->closedOn1Gov();
        $op = Tangerine365\lib\Get::req('op', DOTY_STRING, '');
        if ($op == 'selectall') {
            $filter = Tangerine365\lib\Get::req('filter', DOTY_STRING, '');
            $output = $this->model->getIncompleteProfileUsersIds($filter);
            echo $this->json->encode($output);
            return;
        }

        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
        $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_STRING, 'asc');
        $filter = Tangerine365\lib\Get::req('filter', DOTY_STRING, '');

        $total = $this->model->getIncompleteProfileUsersTotal($filter);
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

        $list = $this->model->getIncompleteProfileUsersList($pagination, $filter);

        //format models' data
        $records = [];
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        if (is_array($list)) {
            $importedUsers = is1GovImportedUsers(array_map(static fn ($record) => (int) $record->idst, $list));
            foreach ($list as $record) {
                $_userid = $acl_man->relativeId($record->userid);
                $records[] = [
                    'id' => (int)$record->idst,
                    'userid' => Layout::highlight($_userid, $filter),
                    'firstname' => Layout::highlight($record->firstname, $filter),
                    'lastname' => Layout::highlight($record->lastname, $filter),
                    'email' => Layout::highlight($record->email, $filter),
                    'profile_completion' => Layout::highlight($record->profile_completion, $filter),
                    'register_date' => Format::date($record->register_date, 'date'),
                    'is_ldap' => Layout::highlight($this->userTypeLabel((int)$record->is_ldap > 0, isset($importedUsers[(int)$record->idst])), $filter),
                ];
            }
        }

        $output = [
            'startIndex' => $startIndex,
            'recordsReturned' => count($records),
            'sort' => $sort,
            'dir' => $dir,
            'totalRecords' => $total,
            'pageSize' => $rowsPerPage,
            'records' => $records,
        ];

        echo $this->json->encode($output);
    }

    public function remind_incompleteuserTask()
    {
        $this->closedOn1Gov();
        $arr_users = [];
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if ($id_user > 0) {
            $arr_users = [$id_user];
        } else {
            $str_users = trim(Tangerine365\lib\Get::Req('users', DOTY_STRING, ''));
            $arr_users = $str_users != '' ? explode(',', $str_users) : [];
        }

        $output = [];
        if (!is_array($arr_users) || empty($arr_users)) {
            $output['success'] = false;
            $output['message'] = UIFeedback::pnotice(Lang::t('_NO_USERS_SPECIFIED', 'admin_directory'));
            echo $this->json->encode($output);

            return;
        }

        $res = $this->model->remindIncompleteProfileUsers($arr_users);
        if ($res) {
            $output['success'] = true;
            $output['message'] = UIFeedback::pinfo(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } else {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror(Lang::t('_OPERATION_FAILURE', 'standard'));
        }
        echo $this->json->encode($output);
    }

    public function restore_deletedTask()
    {
        $this->closedOn1Gov();
        //check permissions
        if (!$this->permissions['del_user']) {
            $output = ['success' => false, 'message' => $this->_getErrorMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $arr_users = [];
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        if ($id_user > 0) {
            $arr_users = [$id_user];
        } else {
            $str_users = trim(Tangerine365\lib\Get::Req('users', DOTY_STRING, ''));
            $arr_users = $str_users != '' ? explode(',', $str_users) : [];
        }

        $output = [];
        if (!is_array($arr_users) || empty($arr_users)) {
            $output['success'] = false;
            $output['message'] = UIFeedback::pnotice(Lang::t('_NO_USERS_SPECIFIED', 'admin_directory'));
            echo $this->json->encode($output);

            return;
        }

        $res = $this->model->restoreDeletedUsers($arr_users);
        if ($res) {
            $output['success'] = true;
        } else {
            $output['success'] = false;
            $output['message'] = UIFeedback::perror(Lang::t('_OPERATION_FAILURE', 'standard'));
        }
        echo $this->json->encode($output);
    }

    /** Clears the local passwords of LDAP users, so they can only sign in through the directory. */
    public function reset_ldap_passwords()
    {
        $back = 'index.php?r=' . $this->link . '/show';
        $signature = (string) $this->request->request->get('authentic_request', '');
        if (!$this->model->canClearLdapPasswords()) {
            Notification::error('Unauthorized access');
            Util::jump_to($back);
        }
        if ($this->request->getMethod() !== 'POST' || !hash_equals((string) Util::getSignature(), $signature)) {
            Notification::error('Invalid request, please try again');
            Util::jump_to($back);
        }

        $cleared = $this->model->clearLdapLocalPasswords();
        $ok = $cleared !== false;
        \Tangerine365\lib\Audit\AuditLog::record('LDAP Passwords Reset', [
            'summary' => $ok ? 'Local passwords of LDAP users cleared' : 'Clearing local passwords of LDAP users failed',
            'event_type' => 'user.ldap_passwords_reset',
            'category' => 'security',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'context' => $ok ? ['Users Affected' => $cleared] : [],
        ]);
        if ($ok) {
            Notification::success('Local passwords cleared for ' . $cleared . ' LDAP user(s)');
        } else {
            Notification::error('The local passwords could not be cleared');
        }
        Util::jump_to($back);
    }
}
