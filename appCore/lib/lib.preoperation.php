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

$session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

$eventData = Events::trigger('core.index.preoperation');

// access granted only if user is logged in
if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    // save requested page in session to call it after login
    $loginRedirect = $_SERVER['REQUEST_URI'];

    // redirect to index
    Util::jump_to(Tangerine365\lib\Get::rel_path('base') . '/index.php?login_redirect=' . urlencode($loginRedirect));
}

// get maintenence setting

$maintenance = \Tangerine365\lib\Get::sett('maintenance');

// handling maintenece
if ($maintenance == 'on' && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
    // only god admins can access maintenence - logout the user
    Util::jump_to(Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _logout_);
}

// setting of platform
if (!empty(Tangerine365\lib\Get::req('of_platform', DOTY_ALPHANUM, ''))) {
    $session->set('current_action_platform', Tangerine365\lib\Get::req('of_platform', DOTY_ALPHANUM, ''));
    $session->save();
}

// handling required password renewal
if (!$session->has('must_renew_pwd') && $session->get('must_renew_pwd') == 1
        && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
    // redirect to lms where password renewal is performed
    Util::jump_to(Tangerine365\lib\Get::rel_path('lms'));
}

elseif ($session->has('first_time_ldap_user') && $session->get('first_time_ldap_user') == 1 && $GLOBALS['req'] != 'ldapuser/register') {
    // handling first time ldap user registration
    $GLOBALS['modname'] = '';
    $GLOBALS['op'] = '';
    $GLOBALS['req'] = 'lms/ldapuser/setup';
}
elseif ($session->has('validateoperator')) {
    Util::jump_to(Tangerine365\lib\Get::rel_path('base') . '/index.php?r=adm/homepage/operatorcode');
}
elseif ($session->has('validateotp')) {
    Util::jump_to(Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _otp_url_);
}

// close over
if (!empty(Tangerine365\lib\Get::req('close_over', DOTY_MIXED, ''))) {
    $session->set('menu_over', ['p_sel' => '', 'main_sel' => 0]);
    $session->save();
}

$eventData = Events::trigger('core.index.beforenavigation');