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

echo Form::openForm($form_id, $form_url, false, false, 'multipart/form-data');
echo $is_editing ? Form::getHidden('idst', 'idst', $idst) : '';

echo '<div id="create_user_main_container">';

if (!$is_editing) {
    echo '<div id="create_user_tabview" class="yui-navset">';
    echo '<ul class="yui-nav">';
    echo '<li class="js-tab-nav selected" data-tab="tab1"><a><em>' . Lang::t('_DETAILS', 'profile') . '</em></a></li>';
    echo '<li class="js-tab-nav" data-tab="tab2"><a><em>' . Lang::t('_ORG_CHART', 'organization_chart') . '</em></a></li>';
    echo '</ul>';
    echo '<div class="yui-content user-tab-container">';
    echo '<div class="user-tab user-tab--tab1 is-visible" id="create_user_tab1">';
}

    echo '<div class="alert alert-danger alert-dismissible fade show mb-1 text-center hidden" id="msgDiv"><span id="msg"></span><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    
    echo Form::getTextField(Lang::t('_USERNAME', 'standard'), 'username', 'username', 35, $info->userid, '', '', '', 'required');
    echo Form::getTextField(Lang::t('_FIRSTNAME', 'standard'), 'firstname', 'firstname', 30, $info->firstname, '', '', '', 'required');
    echo Form::getTextField(Lang::t('_LASTNAME', 'standard'), 'lastname', 'lastname', 30, $info->lastname, '', '', '', 'required');
    echo Form::getTextField(Lang::t('_EMAIL', 'standard'), 'email', 'email', 255, $info->email, '', '', '', 'required');

if (is1GovAccountLocked($is_editing ? (int)$idst : null)) {
    // passwords and sign-in are managed by Gov Workspace
    echo '<div class="alert alert-info py-2 mb-2" role="note">This user is managed in Gov Workspace. Their password and sign-in details cannot be changed here.</div>';
} elseif ($is_editing) {
    echo Form::getPassword(Lang::t('_NEW_PASSWORD', 'register'), 'new_password', 'new_password', 255, '', '', '', '', 'autocomplete="new-password"');
    echo Form::getPassword(Lang::t('_RETYPE_PASSWORD', 'register'), 'new_password_confirm', 'new_password_confirm', 255, '', '', '', '', 'autocomplete="new-password"');
    echo Form::getCheckBox(Lang::t('_FORCE_PASSWORD_CHANGE', 'admin_directory'), 'force_changepwd', 'force_changepwd', 1, $info->force_change > 0);
} else {
    echo Form::getPassword(Lang::t('_PASSWORD', 'standard'), 'password', 'password', 255, '', '', '', '', 'autocomplete="new-password"');
    echo Form::getPassword(Lang::t('_RETYPE_PASSWORD', 'register'), 'password_confirm', 'password_confirm', 255, '', '', '', '', 'autocomplete="new-password"');
    echo Form::getCheckBox(Lang::t('_FORCE_PASSWORD_CHANGE', 'admin_directory'), 'force_changepwd', 'force_changepwd', 1, false);
}


$userLevelId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
if (in_array($userLevelId, [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN], true)) {
    echo Form::getDropdown(
        Lang::t('_LEVEL', 'admin_directory'),
        'level',
        'level',
        $levels,
        $info->level
    );
}

echo $modify_mask;
echo $fields_mask;

if (!$is_editing) {
    echo '</div>';
    echo '<div class="user-tab user-tab--tab2" id="create_user_tab2">'; // class="little_table"

    echo Form::getHidden('orgchart_hidden_selection', 'orgchart_selection', '');
    echo '<div id="createuser_orgchart_tree" class="folder_tree"></div>';

    echo '</div>'; //close tab
    echo '</div>'; //close tabview
}

echo '</div>';

echo Form::closeForm();
