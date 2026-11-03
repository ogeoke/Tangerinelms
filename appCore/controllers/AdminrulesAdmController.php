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

class AdminrulesAdmController extends AdmController
{
    public $model;
    public $json;
    public $acl_man;

    public function init()
    {
        parent::init();
        require_once _base_ . '/lib/lib.json.php';

        $this->model = new AdminrulesAdm();
        $this->json = new Services_JSON();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    }

    public function show()
    {
        $res = Tangerine365\lib\Get::req('res', DOTY_STRING, '');
        $result_message = '';

        switch ($res) {
            case 'ok': $result_message = UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': $result_message = UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $this->render('show', [
            'result_message' => $result_message,
        ]);
    }

    public function getGroups()
    {
        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'userid');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

        $total_group = $this->model->totalGroup();
        $array_group = $this->model->loadGroup($start_index, $results, $sort, $dir);

        $res = [
            'totalRecords' => (int) $total_group,
            'startIndex' => $start_index,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => $results,
            'results' => count($array_group),
            'records' => $array_group,
        ];

        echo $this->json->encode($res);
    }

    public function addGroup()
    {
        if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
            $name = Tangerine365\lib\Get::req('name', DOTY_MIXED, '');
            $output = [];

            if ($name == '') {
                $name = Lang::t('_UNDEFINED', 'adminrules');
            }

            if(!empty($name)){
                $name = sanitizeData($name);
            }
            $result = $this->model->addGroup($name);

            if($result){
                // Administrator Profile Creation
                \Tangerine365\lib\Audit\AuditLog::record('Administrator Profile Creation', [
                    'summary' => 'Administrator profile created',
                    'event_type' => 'admin_profile.created',
                    'category' => 'administration',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('admin_profile', is_numeric($result) ? $result : null, stripslashes($name), ['label' => 'Admin Profile']),
                ]);
            }

            $output['success'] = $result;

            echo $this->json->encode($output);

        } else {
            $output = [];

            $body = Form::openForm('add_rules_form', 'ajax.adm_server.php?r=adm/adminrules/addGroup&confirm=1')
                    . Form::openElementSpace()
                    . Form::getTextfield(Lang::t('_NAME', 'adminrules'), 'name', 'name', '255', '')
                    . Form::closeElementSpace()
                    . Form::closeForm();

            $output['success'] = true;
            $output['header'] = Lang::t('_ADD', 'adminrules') . '&nbsp;';
            $output['body'] = $body;

            echo $this->json->encode($output);
        }
    }

    public function delGroup()
    {
        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);
        $output = [];
        $name = $this->model->getGroupName($idst);

        if ($this->model->isProtectedProfile($idst)) {
            echo $this->json->encode([
                'success' => false,
                'message' => 'The Administrator profile is the base profile for tenant administrators and cannot be deleted.',
            ]);

            return;
        }

        $result = $this->model->delGroup($idst);

        if($result){
            // Administrator Profile deletion
            \Tangerine365\lib\Audit\AuditLog::record('Administrator Profile deletion', [
                'summary' => 'Administrator profile deleted',
                'event_type' => 'admin_profile.deleted',
                'category' => 'administration',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('admin_profile', $idst, $name, ['label' => 'Admin Profile']),
            ]);
        }

        $output['success'] = $result;

        echo $this->json->encode($output);
    }

    public function special()
    {
        require_once _base_ . '/lib/lib.preference.php';
        $preference = new AdminPreference();

        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);
        $name = $this->model->getGroupName($idst);
        $output = [];

        if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
            $rules = $preference->getRules();
            $new_rules = [];

            foreach ($rules as $path => $info) {
                switch ($info['type']) {
                    case 'enum':
                        $new_rules[$path] = Tangerine365\lib\Get::req(str_replace('.', '_', $path), DOTY_MIXED, 'off');
                    break;

                    case 'integer':
                        $new_rules[$path] = Tangerine365\lib\Get::req(str_replace('.', '_', $path), DOTY_INT, 0);
                    break;
                }
            }

            $old_rules = $preference->getProfileRules($idst);
            $output['success'] = $preference->saveSpecialAdminRules($idst, $new_rules);

            if($output['success']){
                // Updated Admin Rules Special
                \Tangerine365\lib\Audit\AuditLog::record('Updated Admin Rules Special', [
                    'summary' => 'Administrator profile rules updated',
                    'event_type' => 'admin_profile.rules_updated',
                    'category' => 'administration',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('admin_profile', $idst, $name, ['label' => 'Admin Profile']),
                    'changes' => \Tangerine365\lib\Audit\AuditLog::diff(array_intersect_key($old_rules, $new_rules), $new_rules),
                ]);
            }

            echo $this->json->encode($output);
        } else {
            $body = Form::openForm('add_rules_form', 'ajax.adm_server.php?r=adm/adminrules/special&confirm=1')
                    . Form::openElementSpace()
                    . $preference->getSpecialModifyMask($idst, 'adminrules')
                    . Form::closeElementSpace()
                    . Form::closeForm();

            $output['success'] = true;
            $output['header'] = Lang::t('_MOD', 'adminrules') . '&nbsp;';
            $output['body'] = $body;

            echo $this->json->encode($output);
        }
    }

    public function lang()
    {
        require_once _base_ . '/lib/lib.preference.php';
        $preference = new AdminPreference();

        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);
        $output = [];

        if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
            $new_lang = [];

            if (isset($_POST['admin_lang'])) {
                // $new_lang = array_keys($_POST['admin_lang']);
                $new_lang = array_map(
                    'htmlspecialchars',
                    array_keys($_POST['admin_lang'])
                );
            }

            $new_lang = $this->json->encode($new_lang);

            $output['success'] = $preference->saveLangAdminRules($idst, $new_lang);

            if ($output['success']) {
                \Tangerine365\lib\Audit\AuditLog::record('Administrator Profile Languages Update', [
                    'summary' => 'Languages available to an administrator profile changed',
                    'event_type' => 'admin_profile.updated',
                    'category' => 'administration',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('admin_profile', $idst, $this->model->getGroupName($idst), ['label' => 'Admin Profile']),
                    'context' => ['Languages' => implode(', ', array_keys($_POST['admin_lang'] ?? []))],
                ]);
            }

            echo $this->json->encode($output);
        } else {
            $body = Form::openForm('add_rules_form', 'ajax.adm_server.php?r=adm/adminrules/lang&confirm=1')
                    . Form::openElementSpace()
                    . Form::getHidden('idst', 'idst', $idst)
                    . $preference->getLangModifyMask($idst)
                    . Form::closeElementSpace()
                    . Form::closeForm();

            $output['success'] = true;
            $output['header'] = Lang::t('_MOD', 'adminrules') . '&nbsp;';
            $output['body'] = $body;

            echo $this->json->encode($output);
        }
    }

    public function menu()
    {
        if (isset($_POST['back'])) {
            Util::jump_to('index.php?r=adm/adminrules/show');
        }

        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);
        $name = $this->model->getGroupName($idst);
        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_INT, 0);

        $menu = CoreMenu::getList(['framework', 'alms']);

        $result_message = '';
        if (isset($_POST['save'])) {
            $adm_perm = [];
            if (isset($_POST['adm_perm'])) {
                $adm_perm = array_keys($_POST['adm_perm']);
            }

            require_once _base_ . '/lib/lib.preference.php';
            $old_perm = array_values((new AdminPreference())->getAdminPerm($idst));
            $res = $this->model->saveAdminPerm($idst, $adm_perm);

            if($res){
                // Updated Admin Menu Permission
                $granted = array_diff($adm_perm, $old_perm);
                $revoked = array_diff($old_perm, $adm_perm);
                $roleNames = [];
                if ($granted || $revoked) {
                    $roleIds = implode(',', array_map('intval', array_merge($granted, $revoked)));
                    $roleRs = sql_query('SELECT idst, roleid FROM %adm_role WHERE idst IN (' . $roleIds . ')');
                    while ($roleRs && (list($roleIdst, $roleId) = sql_fetch_row($roleRs))) {
                        $roleNames[$roleIdst] = $roleId;
                    }
                }
                $describe = static function (array $ids) use ($roleNames) {
                    return implode(', ', array_map(static function ($id) use ($roleNames) {
                        return $roleNames[$id] ?? ('#' . $id);
                    }, $ids));
                };
                \Tangerine365\lib\Audit\AuditLog::record('Updated Admin Menu Permission', [
                    'summary' => ($granted || $revoked) ? 'Administrator profile permissions changed' : 'Administrator profile permissions saved (no changes)',
                    'event_type' => 'admin_profile.permissions_updated',
                    'category' => 'administration',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('admin_profile', $idst, $name, ['label' => 'Admin Profile']),
                    'context' => [
                        'Permissions Granted' => $granted ? count($granted) . ': ' . $describe($granted) : '',
                        'Permissions Revoked' => $revoked ? count($revoked) . ': ' . $describe($revoked) : '',
                        'Total Permissions' => count($adm_perm),
                    ],
                ]);
            }
            $result_message = $res
                ? UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'))
                : UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));

            Util::jump_to('index.php?r=adm/adminrules/show&res=' . ($res ? 'ok' : 'err'));
        }

        $this->render('menu', [
                'idst' => $idst,
                'menu' => $menu,
                'active_tab' => $active_tab,
                'model' => $this->model,
                'save_res' => $result_message,
        ]);
    }

    public function admin_manage()
    {
        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);

        $this->render('admin_manage',
                        [
                            'idst' => $idst,
                            'back_link' => getBackUi('index.php?r=adm/adminrules/show', Lang::t('_BACK', 'standard')),
                            'model' => $this->model, ]);
    }

    public function getAdmins()
    {
        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);

        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'userid');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

        $total_group = $this->model->totalAdmin($idst);
        $array_group = $this->model->loadAdmin($idst, $start_index, $results, $sort, $dir);

        $res = ['totalRecords' => $total_group,
                        'startIndex' => $start_index,
                        'sort' => $sort,
                        'dir' => $dir,
                        'rowsPerPage' => $results,
                        'results' => count($array_group),
                        'records' => $array_group, ];

        echo $this->json->encode($res);
    }

    public function add_admin()
    {
        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);

        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.userselector.php';

        $user_selector = new UserSelector();

        if (isset($_POST['cancelselector'])) {
            Util::jump_to('index.php?r=adm/adminrules/admin_manage&idst=' . $idst);
        }

        if (isset($_POST['okselector'])) {
            $user_selected = $user_selector->getSelection();

            $user_alredy_subscribed = $this->model->loadUserSelectorSelection($idst);
            $user_selected = array_diff($user_selected, $user_alredy_subscribed);

            if (count($user_selected) == 0) {
                Util::jump_to('index.php?r=adm/adminrules/add_admin&load=1&idst=' . $idst);
            }

            if ($this->model->saveNewAdmin($idst, $user_selected)) {
                $profileName = $this->model->getGroupName($idst);
                $userIdsts = $userIds = [];
                foreach ($user_selected as $uidst) {
                    $userRec = $this->acl_man->getUser($uidst, false);
                    $userIds[] = $this->acl_man->relativeId($userRec[ACL_INFO_USERID]);
                }
                // Added Users to admin profile
                \Tangerine365\lib\Audit\AuditLog::record('Added Users to admin profile', [
                    'summary' => 'Users assigned to administrator profile',
                    'event_type' => 'admin_profile.members_added',
                    'category' => 'administration',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('admin_profile', $idst, $profileName, ['label' => 'Admin Profile']),
                    'related' => \Tangerine365\lib\Audit\AuditLog::users(array_values($user_selected), $userIds),
                    'related_total' => count($user_selected),
                    'related_label' => 'Users',
                ]);
                Util::jump_to('index.php?r=adm/adminrules/admin_manage&idst=' . $idst . '&amp;res=ok_ins');
            }
            Util::jump_to('index.php?r=adm/adminrules/admin_manage&idst=' . $idst . '&amp;res=err_ins');
        } else {
            $user_selector->show_user_selector = true;
            $user_selector->show_group_selector = false;
            $user_selector->show_orgchart_selector = false;

            if (isset($_GET['load'])) {
                $user_selector->requested_tab = PEOPLEVIEW_TAB;

                $user_alredy_subscribed = $this->model->loadUserSelectorSelection($idst);

                $user_selector->resetSelection($user_alredy_subscribed);
            }

            $user_selector->setUserFilter('exclude', [$this->acl_man->getAnonymousId()]);
            $arr_idst = $this->acl_man->getGroupsIdstFromBasePath('/framework/level/admin');
            $user_selector->setUserFilter('group', $arr_idst);

            $this->render('add_admin', ['idst' => $idst,
                'user_selector' => $user_selector,
                'model' => $this->model,]);
        }
    }

    public function saveDataTask()
    {
        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);
        $old_value = Tangerine365\lib\Get::req('old_value', DOTY_STRING, '');
        $new_value = Tangerine365\lib\Get::req('new_value', DOTY_STRING, '');

        if ($this->model->isProtectedProfile($idst)) {
            echo $this->json->encode([
                'success' => false,
                'message' => 'The Administrator profile is the base profile for tenant administrators and cannot be renamed.',
                'new_value' => $old_value,
                'old_value' => $old_value,
            ]);

            return;
        }

        $result = $this->model->renameProfile($idst, $new_value);

        if ($result) {
            \Tangerine365\lib\Audit\AuditLog::record('Administrator Profile Rename', [
                'summary' => 'Administrator profile renamed',
                'event_type' => 'admin_profile.updated',
                'category' => 'administration',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('admin_profile', $idst, $new_value, ['label' => 'Admin Profile']),
                'changes' => ['name' => ['label' => 'Name', 'old' => \Tangerine365\lib\Audit\AuditLog::scalarToString($old_value), 'new' => \Tangerine365\lib\Audit\AuditLog::scalarToString($new_value)]],
            ]);
        }

        $output = [
            'success' => $result,
            'new_value' => $new_value,
            'old_value' => $old_value,
        ];

        echo $this->json->encode($output);
    }

    public function delAdmin()
    {
        $idst = Tangerine365\lib\Get::req('idst', DOTY_INT, 0);
        $idst_member = Tangerine365\lib\Get::req('idstMember', DOTY_INT, 0);

        $res = false;
        if ($idst > 0 && $idst_member > 0) {
            $res = $this->acl_man->removeFromGroup($idst, $idst_member);
        }

        if($res){
            $profileName = $this->model->getGroupName($idst);
            $userRec = $this->acl_man->getUser($idst_member, false);
            $u_userid = $this->acl_man->relativeId($userRec[ACL_INFO_USERID]);
            // Remove Users from admin profile
            \Tangerine365\lib\Audit\AuditLog::record('Remove Users from admin profile', [
                'summary' => 'User removed from administrator profile',
                'event_type' => 'admin_profile.member_removed',
                'category' => 'administration',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('admin_profile', $idst, $profileName, ['label' => 'Admin Profile']),
                'related' => [\Tangerine365\lib\Audit\AuditLog::user($idst_member, $userRec ?: null)],
                'related_label' => 'User',
            ]);
        }

        $output = ['success' => $res];
        echo $this->json->encode($output);
    }
}
