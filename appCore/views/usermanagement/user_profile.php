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

if (function_exists('useNewUi') && useNewUi()) {
    // 1Gov quick profile (dashboard "User profile" and User Management "Details"): identity header and
    // compact tabs from lib/lib.onegov_profile.php; edit links still go to r=adm/usermanagement/editprofile
    require_once _base_ . '/lib/lib.onegov_profile.php';
    $profile->setViewer(false);
    $og = new OneGovProfile($profile->_up_viewer);
    $tabs = $og->dialog('index.php?r=adm/usermanagement/editprofile&id_user=' . (int) $id_user);
    if (isset($json)) {
        echo $this->json->encode(['success' => true, 'header' => $title, 'body' => $tabs]);
    } else {
        echo getContentHeader($title, [['label' => 'Users'], ['label' => 'User Management', 'url' => 'index.php?r=adm/usermanagement/show'], ['label' => $title]]) . '<div class="std_block">' . $tabs . '</div>';
    }

    return;
}

$body = '';

$body .= $profile->getHead();
$body .= $profile->performAction();
//$body .= $this->_profileBackUrl();
$body .= $profile->getFooter();

$active_tab = Tangerine365\lib\Get::req(
    'active_tab',
    DOTY_STRING,
    'profile'
);

$tabs_config = [
    'profile' => [
        'label' => Lang::t('_PROFILE', 'profile'),
        'content' => $body,
    ],
    'course_stats' => [
        'label' => Lang::t('_USERCOURSE_STATS_TITLE', 'profile'),
        'content' => $profile->getUserLmsStat($id_user),
    ],
    'competences' => [
        'label' => Lang::t('_USERCOMPETENCES_CAPTION', 'profile'),
        'content' => $profile->getUserCompetencesList($id_user),
    ],
    'roles' => [
        'label' => Lang::t('_FUNCTIONAL_ROLE', 'menu'),
        'content' => $profile->getUserFunctionalRolesList($id_user),
    ],
    'groups' => [
        'label' => Lang::t('_GROUPS', 'admin_directory'),
        'content' => $profile->getUserGroupsList($id_user),
    ],
];

if (!isset($tabs_config[$active_tab])) {
    $active_tab = 'profile';
}

$tabs = '<div id="user_profile_tabs" class="tabs-wrapper">'
    . '<ul class="nav nav-pills">';

foreach ($tabs_config as $tab_id => $tab_data) {
    $is_active = $active_tab === $tab_id;

    $tabs .= '<li class="' . ($is_active ? 'active' : '') . '">'
        . '<a data-toggle="pill" href="#' . $tab_id . '" class="nav-link">'
        . '<em>' . $tab_data['label'] . '</em>'
        . '</a>'
        . '</li>';
}

$tabs .= '</ul>';

$tabs .= '<div class="tab-content app-card_shadow">';

foreach ($tabs_config as $tab_id => $tab_data) {
    $is_active = $active_tab === $tab_id;

    $tabs .= '<div class="tab-pane' . ($is_active ? ' active' : '') . '" id="' . $tab_id . '">'
        . $tab_data['content']
        . '</div>';
}

$tabs .= '</div>'
    . '</div>';

if (isset($json)) {
    $output = [
        'success' => true,
        'header' => $title,
        'body' => $tabs,
    ];
    echo $this->json->encode($output);
} else {
    echo getContentHeader($title, [['label' => 'Users'], ['label' => 'User Management', 'url' => 'index.php?r=adm/usermanagement/show'], ['label' => $title]]);
    echo '<div class="std_block">';
    echo $tabs;
    echo '</div>';
}
