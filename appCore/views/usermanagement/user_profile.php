<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

$body = '';

$body .= $profile->getHead();
$body .= $profile->performAction();
//$body .= $this->_profileBackUrl();
$body .= $profile->getFooter();
/*
$tabs = '<div id="profile_dialog_tabview" class="yui-navset">'
    .'<ul class="yui-nav">'
    .'<li class="selected"><a href="#profile_tab1"><p>'.Lang::t('_PROFILE', 'profile').'</p></a></li>'
    .'<li><a href="#profile_tab2"><p>'.Lang::t('_USERCOURSE_STATS_TITLE', 'profile').'</p></a></li>'
    .'<li><a href="#profile_tab3"><p>'.Lang::t('_USERCOMPETENCES_CAPTION', 'profile').'</p></a></li>'
    .'<li><a href="#profile_tab4"><p>'.Lang::t('_FUNCTIONAL_ROLE', 'menu').'</p></a></li>'
    .'<li><a href="#profile_tab4"><p>'.Lang::t('_GROUPS', 'admin_directory').'</p></a></li>'
    .'</ul>'
    .'<div class="yui-content">'
    .'<div id="profile_tab1">'.$body.'</div>'
    .'<div id="profile_tab2" class="little_table">'.$profile->getUserLmsStat($id_user).'</div>'
    .'<div id="profile_tab3" class="little_table">'.$profile->getUserCompetencesList($id_user).'</div>'
    .'<div id="profile_tab4" class="little_table">'.$profile->getUserFunctionalRolesList($id_user).'</div>'
    .'<div id="profile_tab4" class="little_table">'.$profile->getUserGroupsList($id_user).'</div>'
    .'</div></div>';
*/
$active_tab = FormaLms\lib\Get::req('active_tab', DOTY_STRING, 'profile_tab1');

$tabs_config = [
  'profile_tab1' => [
    'label' => Lang::t('_PROFILE', 'profile'),
    'content' => $body
  ],
  'profile_tab2' => [
    'label' => Lang::t('_USERCOURSE_STATS_TITLE', 'profile'),
    'content' => $profile->getUserLmsStat($id_user)
  ],
  'profile_tab3' => [
    'label' => Lang::t('_USERCOMPETENCES_CAPTION', 'profile'),
    'content' => $profile->getUserCompetencesList($id_user)
  ],
  'profile_tab4' => [
    'label' => Lang::t('_FUNCTIONAL_ROLE', 'menu'),
    'content' => $profile->getUserFunctionalRolesList($id_user)
  ],
  'profile_tab5' => [
    'label' => Lang::t('_GROUPS', 'admin_directory'),
    'content' => $profile->getUserGroupsList($id_user)
  ],
];

if (!isset($tabs_config[$active_tab])) {
  $active_tab = 'profile_tab1';
}

$tabs = '<div id="tab_message" class="tabs-wrapper">'
  . '<ul class="nav nav-pills">';

foreach ($tabs_config as $tab_id => $tab_data) {
  $tabs .= '<li class="' . ($active_tab == $tab_id ? ' active' : '') . '">'
    . '<a data-toggle="pill" href="#' . $tab_id . '" class="nav-link">'
    . '<em>' . $tab_data['label'] . '</em>'
    . '</a></li>';
}

$tabs .= '</ul>'
  . '<div class="tab-content app-card_shadow">';

foreach ($tabs_config as $tab_id => $tab_data) {
  $tabs .= '<div class="tab-pane' . ($active_tab == $tab_id ? ' active' : '') . '" id="' . $tab_id . '">'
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
  echo getTitleArea($title);
  echo '<div class="std_block">';
  echo $body;
  echo '</div>';
}
