<?php
$titles = [
    'all' => 'All '.Lang::t('_USERS', 'standard'),
    'online' => Lang::t('_ONLINE_USER', 'dashboard'),
    'inactive' => "Inactive Users",
    'suspended' => Lang::t('_SUSPENDED_USER', 'dashboard'),
    'waiting' => Lang::t('_WAITING_USERS', 'admin_directory'),
    'new' => Lang::t('_NEW_USER', 'dashboard') . 's',
];
  if (!empty($userStatus)) {
      echo getContentHeader($titles[$userStatus], [
        ['label' => 'User Management']
      ]);
  } else {
      echo getContentHeader('User Management', [
        ['label' => 'User Management']
      ]);
  }

?>
<div class="std_block">
  <?php if (isset($result_message)) {
    echo $result_message;
  } ?>
  <div id="ui_feedback_box"></div>
  <?php
  $_other_links = '';
  if ($permissions['approve_waiting_user'] && $num_waiting_users > 0) {
    $_other_links .= '<a class="  me-20" href="index.php?r=' . $this->link . '/show_waiting" '
      . ' title="' . Lang::t('_WAITING_USERS', 'admin_directory') . '">'
      . '<i data-lucide="user-round"></i>'
      . '<span style="padding-left:5px;">' . Lang::t('_WAITING_USERS', 'admin_directory') . ' (' . $num_waiting_users . ')</span>'
      . '</a>';
  }

  if ($permissions['view_deleted_user'] && Tangerine365\lib\Get::sett('register_deleted_user', 'off') == 'on') {
    $_other_links .= '<a class=" me-20" href="index.php?r=' . $this->link . '/show_deleted" '
      . ' title="' . Lang::t('_DELETED_USER_LIST', 'profile') . '" id="show_deleted_users">'
      . '<i data-lucide="user-x"></i>'
      . '<span style="padding-left:5px;">' . Lang::t('_DELETED_USER_LIST', 'profile') . ' (' . $num_deleted_users . ')</span>'
      . '</a>';
  }
  if (!isCloudInstance()) {
    $_other_links .= '<a class=" me-20" href="index.php?r=' . $this->link . '/show_incompleteprofiles" '
      . ' title="View Incompelete profile Users" id="incomplete_users_action">'
      . '<i data-lucide="user-round-pen"></i>'
      . '<span style="padding-left:5px;">Incomplete Profile Users (' . $num_incompleteprofile_users . ')</span>'
      . '</a>';
  }

  if (isSuperAdmin() && !is1Gov()) { // 1Gov: no LDAP accounts, sign-in is 1Gov SSO
      $_other_links .= '<a class="me-20" '
          . 'href="index.php?r=' . $this->link . '/reset_ldap_passwords" '
          . 'title="Reset all LDAP user passwords to \'ldap\'" '
          . 'id="reset_ldap_passwords_action" '
          . 'onclick="return confirm(\'Are you sure you want to reset all LDAP user passwords?\');">'
          . '<i data-lucide="key"></i>'
          . '<span style="padding-left:5px;">Reset LDAP Passwords</span>'
          . '</a>';
  }




  $special_users_array = getSpecialUsersArray();
  $cur_userid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId();
  /*
 * Tree
 */
  if ($permissions['view_org']) {
    $languages = [
      '_ROOT' => UsermanagementAdm::displayName(Tangerine365\lib\Get::sett('title_organigram_chart', Lang::t('_ORG_CHART', 'organization_chart'))),
      '_YES' => Lang::t('_CONFIRM', 'organization_chart'),
      '_NO' => Lang::t('_UNDO', 'organization_chart'),
      '_LOADING' => Lang::t('_LOADING', 'standard'),
      '_NEW_FOLDER_NAME' => Lang::t('_ORGCHART_ADDNODE', 'organization_chart'),
      '_AREYOUSURE' => Lang::t('_AREYOUSURE', 'organization_chart'),
      '_NAME' => Lang::t('_NAME', 'standard'),
      '_MOD' => Lang::t('_MOD', 'standard'),
      '_DEL' => Lang::t('_DEL', 'standard'),
      '_RESET_PASSWORD' => Lang::t('_RESET_PASSWORD', 'standard'),
    ];

    // $tree_rel_action = ($permissions['add_org'] && isSpecialUser() ?
    $tree_rel_action = ($permissions['add_org'] ?
      '<a class="  me-20" id="add_org_folder" href="' . ($this->model->isFolderEnabled($selected_orgchart, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) ? 'ajax.adm_server.php?r=' . $this->link . '/addfolder_dialog&id=' . (int) $selected_orgchart . '" ' : '" style="visibility:hidden"')
      . ' title="' . Lang::t('_ORGCHART_ADDNODE', 'organization_chart') . '">'
      . '<i data-lucide="folder-plus"></i>'
      . '<span style="padding-left:5px;">' . Lang::t('_ORGCHART_ADDNODE', 'organization_chart') . '</span>'
      . '</a>' : '')
      . ($permissions['add_user'] ?
        '<a class="  me-20" id="import_users_action" href="' . ($this->model->isFolderEnabled($selected_orgchart, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) ? 'index.php?r=' . $this->link . '/importusers&id=' . (int) $selected_orgchart . '" ' : '" style="visibility:hidden"')
        . ' title="' . Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart') . '">'
        . '<i data-lucide="file-input"></i>'
        . '<span style="padding-left:5px;">' . Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart') . '</span>'
        . '</a>' : '');

    ?>
      <!-- TREE SKELETON CONTAINER -->
      <div style="position: relative;">
        <div id="tree-skeleton"></div>

        <?php

        $this->widget('tree', [
          'id' => 'usertree',
          'ajaxUrl' => 'ajax.adm_server.php?r=' . $this->link . '/gettreedata&select_node=1',
          'treeClass' => 'OrgFolderTree',
          'treeFile' => Tangerine365\lib\Get::rel_path('adm') . '/views/usermanagement/orgchartfoldertree.js',
          'languages' => $languages,
          'initialSelectedNode' => (int) $selected_orgchart,
          'rootActions' => $root_node_actions,
          'show' => 'tree',
          'dragDrop' => true,
          'rel_action' => $tree_rel_action . $_other_links,
        ]);
        ?>
      </div>
    <?php
    /*
     * Add folder dialog
     */
    if ($permissions['add_org']) {
      $this->widget('dialog', [
        'id' => 'add_folder_dialog',
        'dynamicContent' => true,
        'ajaxUrl' => 'this.href',
        'dynamicAjaxUrl' => true,
        'callback' => 'UserManagement.addFolderCallback',
        'callEvents' => [
          ['caller' => 'add_org_folder', 'event' => 'click'],
        ],
      ]);
    }
  } else {
    echo $_other_links;
  }

  if ($permissions['view_user']) {
    // Search form
  ?>
    <style>
    /* User Management search: basic box + advanced conditions builder; colours follow the 1Gov tokens or the brand colour */
    .um-search { --um-primary: var(--og-primary, var(--color-primary, #177248)); --um-fg: var(--og-foreground, #18181b); --um-muted: var(--og-muted, #f4f4f5); --um-muted-fg: var(--og-muted-foreground, #71717a); --um-border: var(--og-border, #e4e4e7); --um-card: var(--og-card, #fff); --um-danger: var(--og-destructive, #dc2626); --um-radius: var(--og-radius, 10px); }
    html[data-theme="dark"] .um-search, body.dark-skin .um-search { --um-fg: var(--og-foreground, #f4f4f5); --um-muted: var(--og-muted, #27272a); --um-muted-fg: var(--og-muted-foreground, #a1a1aa); --um-border: var(--og-border, #3f3f46); --um-card: var(--og-card, #18181b); }
    .um-search #usermanagement_filter_selector { display: inline-flex; gap: .375rem; align-items: center; min-height: 2.25rem; margin: 1rem 0 .75rem; padding: 0 .875rem; border: 1px solid var(--um-border); border-radius: 999px; background: var(--um-card); color: var(--um-fg) !important; font-size: .875rem; font-weight: 500; text-decoration: none !important; }
    .um-search #usermanagement_filter_selector:hover, .um-search #usermanagement_filter_selector:focus-visible, .um-search #usermanagement_filter_selector[aria-expanded="true"] { border-color: var(--um-primary); color: var(--um-fg) !important; background: color-mix(in srgb, var(--um-primary) 10%, var(--um-card)) !important; }
    .um-search #usermanagement_filter_selector:hover svg, .um-search #usermanagement_filter_selector[aria-expanded="true"] svg { color: var(--um-primary); }
    .um-search #usermanagement_filter_selector:focus-visible { outline: 2px solid var(--um-primary); outline-offset: 2px; }
    .um-search #usermanagement_filter_selector svg { width: 1rem; height: 1rem; }
    .um-search .simple_search_box .input-group { display: flex; flex-wrap: nowrap; gap: .5rem; align-items: center; margin: 0 0 .75rem !important; }
    .um-search #filter_text { flex: 1 1 auto; min-width: 0; height: 2.5rem; padding: .5rem .875rem .5rem 2.5rem !important; border: 1px solid var(--um-border) !important; border-radius: var(--um-radius) !important; background: var(--um-card) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2371717a' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='11' cy='11' r='8'/%3E%3Cpath d='m21 21-4.3-4.3'/%3E%3C/svg%3E") no-repeat .875rem center !important; color: var(--um-fg); font-size: .875rem; box-shadow: none; }
    .um-search #filter_text:focus { border-color: var(--um-primary) !important; outline: none; box-shadow: 0 0 0 3px color-mix(in srgb, var(--um-primary) 20%, transparent); }
    .um-search .um-btn { flex: none; height: 2.5rem; margin: 0 !important; padding: 0 1.125rem !important; border: 1px solid var(--um-border) !important; border-radius: var(--um-radius) !important; background: var(--um-card) !important; color: var(--um-fg) !important; font-size: .875rem !important; font-weight: 500; line-height: 1; cursor: pointer; }
    .um-search .um-btn:hover { background: color-mix(in srgb, var(--um-fg) 5%, var(--um-card)) !important; }
    .um-search .um-btn--primary { border-color: var(--um-primary) !important; background: var(--um-primary) !important; color: #fff !important; }
    .um-search .um-btn--primary:hover { background: color-mix(in srgb, var(--um-primary) 88%, #000) !important; }
    .um-search .um-btn:focus-visible { outline: 2px solid var(--um-primary); outline-offset: 2px; }
    @media (max-width: 480px) { .um-search .simple_search_box .input-group { flex-wrap: wrap; } .um-search #filter_text { flex-basis: 100%; } }
    .um-search .advanced_search_box { margin: 0 0 1rem; padding: 1.25rem 1.5rem; border: 1px solid var(--um-border) !important; border-radius: 14px; background: var(--um-card) !important; box-shadow: 0 1px 2px rgb(0 0 0 / .04); color: var(--um-fg); }
    .um-search__head h2 { display: flex; gap: .5rem; align-items: center; margin: 0; font-size: 1rem; font-weight: 600; color: var(--um-fg); }
    .um-search__head h2 svg { width: 1.125rem; height: 1.125rem; color: var(--um-muted-fg); }
    .um-search__head p { margin: .25rem 0 1rem; color: var(--um-muted-fg); font-size: .8125rem; }
    .um-search .dyn_filter { display: grid; gap: 1rem; margin: 0; padding: 0; border: 0; background: none; }
    .um-search .action_frame { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin: 0; padding: .75rem; border: 1px dashed var(--um-border); border-radius: var(--um-radius); background: var(--um-muted) !important; }
    .um-search .action_frame label.add_filter { margin: 0; color: var(--um-muted-fg); font-size: .8125rem; font-weight: 500; }
    .um-search select, .um-search .filter_value, .um-search .dyn_filter input[type="text"] { min-height: 2.25rem; padding: .375rem .625rem; border: 1px solid var(--um-border) !important; border-radius: 8px !important; background-color: var(--um-card) !important; color: var(--um-fg); font-size: .875rem; box-shadow: none; }
    .um-search select:focus, .um-search .dyn_filter input[type="text"]:focus { border-color: var(--um-primary) !important; outline: none; box-shadow: 0 0 0 3px color-mix(in srgb, var(--um-primary) 20%, transparent); }
    .um-search #add_filter_selection { min-width: 12rem; }
    .um-search .yui-button#add_filter_button, .um-search .yui-button#add_filter_button .first-child { margin: 0; border: 0; background: none; }
    .um-search #add_filter_button-button { min-height: 2.25rem; padding: 0 1rem; border: 1px solid var(--um-primary) !important; border-radius: 8px; background: var(--um-primary) !important; color: #fff !important; font-size: .875rem !important; font-weight: 500; line-height: 1; cursor: pointer; }
    .um-search #add_filter_button-button:hover { background: color-mix(in srgb, var(--um-primary) 88%, #000) !important; }
    .um-search .filters_list:empty, .um-search .filters_list:not(:has(tr)) { display: none; }
    .um-search table#filters_list { width: 100%; margin: 0; border-collapse: separate; border-spacing: 0 .5rem; }
    .um-search table#filters_list td { padding: .5rem .75rem; border-top: 1px solid var(--um-border); border-bottom: 1px solid var(--um-border); background: var(--um-card); vertical-align: middle; }
    .um-search table#filters_list td:first-child { width: 1%; border-left: 1px solid var(--um-border); border-radius: var(--um-radius) 0 0 var(--um-radius); white-space: nowrap; font-size: .8125rem; font-weight: 600; color: var(--um-fg); }
    .um-search table#filters_list td:last-child { width: 1%; border-right: 1px solid var(--um-border); border-radius: 0 var(--um-radius) var(--um-radius) 0; text-align: right; }
    .um-search table#filters_list td > *, .um-search .date_container { display: inline-flex; flex-wrap: wrap; gap: .5rem; align-items: center; vertical-align: middle; }
    .um-search .remlink { display: inline-flex; align-items: center; min-height: 2rem; padding: 0 .75rem; border: 1px solid transparent; border-radius: 8px; color: var(--um-danger) !important; font-size: .8125rem; font-weight: 500; text-decoration: none !important; }
    .um-search .remlink:hover { border-color: color-mix(in srgb, var(--um-danger) 35%, transparent); background: color-mix(in srgb, var(--um-danger) 8%, transparent); }
    .um-search .filter_options { display: inline-flex; flex-wrap: wrap; gap: .25rem; width: fit-content; max-width: 100%; margin: 0; padding: .25rem; border: 1px solid var(--um-border); border-radius: 999px; background: var(--um-muted); }
    .um-search .filter_options input[type="radio"] { position: absolute !important; opacity: 0 !important; pointer-events: none; }
    .um-search .filter_options label { display: inline-flex; align-items: center; min-height: 2rem; margin: 0 !important; padding: 0 .875rem !important; border-radius: 999px; color: var(--um-muted-fg); font-size: .8125rem; font-weight: 500; cursor: pointer; }
    .um-search .filter_options label::before, .um-search .filter_options label::after { display: none !important; }
    .um-search .filter_options label { border: 1px solid transparent !important; }
    .um-search .filter_options input[type="radio"]:checked + label { border-color: var(--um-border) !important; background: var(--um-card); color: var(--um-fg); box-shadow: 0 1px 2px rgb(0 0 0 / .08); }
    .um-search .filter_options input[type="radio"]:focus-visible + label { outline: 2px solid var(--um-primary); outline-offset: 1px; }
    .um-search .advanced_search_box .form_elem_button { display: flex; gap: .5rem; justify-content: flex-end; margin: 1rem 0 0; padding: 1rem 0 0; border-top: 1px solid var(--um-border); }
    .um-search #apply_dyn_filter, .um-search #reset_dyn_filter { min-height: 2.25rem; margin: 0; padding: 0 1.125rem; border-radius: 8px; font-size: .875rem; font-weight: 500; }
    .um-search #reset_dyn_filter { order: -1; border: 1px solid var(--um-border) !important; background: var(--um-card) !important; color: var(--um-fg) !important; }
    /* date conditions: the YUI calendar button and pop-up, restyled (its script and the dd-mm-yyyy value are unchanged) */
    .um-search .date_container { position: relative; }
    .um-search .yui-button.yui-menu-button, .um-search .yui-menu-button .first-child { display: inline-block !important; width: auto !important; height: auto !important; margin: 0 !important; padding: 0 !important; border: 0 !important; background: none !important; overflow: visible !important; }
    .um-search .docebo_calendar button { display: grid; place-items: center; width: 2.25rem !important; height: 2.25rem !important; min-height: 0 !important; padding: 0 !important; border: 1px solid var(--um-border) !important; border-radius: 8px !important; background: var(--um-card) !important; color: var(--um-muted-fg); font-size: 0 !important; cursor: pointer; }
    .um-search .docebo_calendar button::before { content: ""; width: 1rem; height: 1rem; background: currentColor; -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect width='18' height='18' x='3' y='4' rx='2'/%3E%3Cpath d='M16 2v4M8 2v4M3 10h18'/%3E%3C/svg%3E") center / contain no-repeat; mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect width='18' height='18' x='3' y='4' rx='2'/%3E%3Cpath d='M16 2v4M8 2v4M3 10h18'/%3E%3C/svg%3E") center / contain no-repeat; }
    .um-search .docebo_calendar button:hover, .um-search .yui-menu-button-activeoption button { border-color: var(--um-primary) !important; color: var(--um-primary); }
    .um-search .docebo_calendar button:focus-visible { outline: 2px solid var(--um-primary); outline-offset: 2px; }
    .um-search .yui-button-menu { z-index: 1050 !important; margin-top: .25rem; border: 0 !important; background: none !important; box-shadow: none !important; }
    .um-search .yui-calcontainer { float: none !important; padding: .75rem !important; border: 1px solid var(--um-border) !important; border-radius: 12px !important; background: var(--um-card) !important; box-shadow: 0 10px 30px rgb(0 0 0 / .12), 0 2px 6px rgb(0 0 0 / .06) !important; }
    .um-search table.yui-calendar { margin: 0 !important; border: 0 !important; border-collapse: separate !important; border-spacing: 2px !important; background: none !important; table-layout: fixed; }
    .um-search .yui-calendar th, .um-search .yui-calendar td { border: 0 !important; background: none !important; box-shadow: none !important; }
    .um-search .yui-calendar .calhead { padding: 0 0 .5rem !important; }
    .um-search .yui-calendar .calheader { position: relative; display: flex; align-items: center; justify-content: center; min-height: 2rem; padding: 0 2.5rem !important; color: var(--um-fg); font-size: .875rem; font-weight: 600; }
    .um-search .yui-calendar .calnavleft, .um-search .yui-calendar .calnavright { position: absolute !important; top: 50% !important; display: block; width: 2rem !important; height: 2rem !important; margin: 0 !important; border: 1px solid var(--um-border); border-radius: 8px; background: var(--um-card) !important; color: var(--um-fg); overflow: hidden; text-indent: -999px; transform: translateY(-50%); }
    .um-search .yui-calendar .calnavleft { left: 0 !important; } .um-search .yui-calendar .calnavright { right: 0 !important; left: auto !important; }
    .um-search .yui-calendar .calnavleft::after, .um-search .yui-calendar .calnavright::after { content: ""; position: absolute; inset: 0; margin: auto; width: 1rem; height: 1rem; background: currentColor; -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m15 18-6-6 6-6'/%3E%3C/svg%3E") center / contain no-repeat; mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m15 18-6-6 6-6'/%3E%3C/svg%3E") center / contain no-repeat; }
    .um-search .yui-calendar .calnavright::after { transform: scaleX(-1); }
    .um-search .yui-calendar .calnavleft:hover, .um-search .yui-calendar .calnavright:hover { border-color: var(--um-primary); color: var(--um-primary); }
    .um-search .yui-calendar .calweekdaycell { width: 2.25rem; padding: 0 0 .25rem !important; color: var(--um-muted-fg) !important; font-size: .6875rem !important; font-weight: 500 !important; text-align: center; text-transform: uppercase; }
    .um-search .yui-calendar td.calcell { width: 2.25rem !important; height: 2.25rem; padding: 0 !important; text-align: center !important; vertical-align: middle; }
    .um-search .yui-calendar td.calcell, .um-search .yui-calendar td.calcell a { font-weight: 400 !important; }
    .um-search .yui-calendar td.calcell a.selector { display: grid !important; place-items: center; width: 2.25rem; height: 2.25rem; margin: 0 auto; padding: 0 !important; border: 1px solid transparent; border-radius: 8px; background: none !important; color: var(--um-fg) !important; font-size: .8125rem; text-decoration: none !important; }
    .um-search .yui-calendar td.calcell a.selector:hover { background: color-mix(in srgb, var(--um-primary) 10%, transparent) !important; color: var(--um-fg) !important; }
    .um-search .yui-calendar td.calcell.oom { color: color-mix(in srgb, var(--um-muted-fg) 55%, transparent) !important; font-size: .8125rem; }
    .um-search .yui-calendar td.today a.selector { border-color: var(--um-primary); color: var(--um-primary) !important; font-weight: 600 !important; }
    .um-search .yui-calendar td.selected a.selector { border-color: var(--um-primary); background: var(--um-primary) !important; color: #fff !important; font-weight: 600 !important; }
    /* dark skin: the theme paints every calendar cell; keep the clean look inside the search box */
    body.dark-skin .um-search .yui-calcontainer, body.dark-skin .um-search .yui-calendar .calhead, body.dark-skin .um-search .yui-calendar .calbody, body.dark-skin .um-search .yui-calendar th, body.dark-skin .um-search .yui-calendar td, body.dark-skin .um-search .yui-calendar td.calcell, body.dark-skin .um-search .yui-calendar td.calcell.oom, body.dark-skin .um-search .yui-calendar td.calcell.today, body.dark-skin .um-search .yui-calendar td.calcell.selected, body.dark-skin .um-search .yui-calendar td.calcell:hover { background-color: transparent !important; }
    body.dark-skin .um-search .yui-calcontainer, body.dark-skin .um-search .yui-calendar { background-color: var(--um-card) !important; }
    body.dark-skin .um-search .yui-calendar td.calcell.oom { color: color-mix(in srgb, var(--um-muted-fg) 55%, transparent) !important; }
    body.dark-skin .um-search .yui-calendar td.calcell a.selector { color: var(--um-fg) !important; }
    body.dark-skin .um-search .yui-calendar td.calcell a.selector:hover { background-color: color-mix(in srgb, var(--um-primary) 18%, transparent) !important; }
    body.dark-skin .um-search .yui-calendar td.calcell.today a.selector { color: color-mix(in srgb, var(--um-primary) 55%, #fff) !important; border-color: color-mix(in srgb, var(--um-primary) 70%, #fff); }
    body.dark-skin .um-search .yui-calendar td.calcell.selected a.selector { background-color: var(--um-primary) !important; color: #fff !important; }
    body.dark-skin .um-search .yui-calendar .calnavleft, body.dark-skin .um-search .yui-calendar .calnavright { background-color: var(--um-card) !important; color: var(--um-fg) !important; }
    /* the actions and paginator sit under the table now: keep the table off the search options */
    #usertable_table_container { margin-top: 1rem; }
    @media (max-width: 720px) { .um-search .advanced_search_box { padding: 1rem; } .um-search table#filters_list td { display: block; width: auto !important; border: 1px solid var(--um-border); border-radius: 0 !important; } .um-search table#filters_list td:first-child { border-radius: var(--um-radius) var(--um-radius) 0 0 !important; border-bottom: 0; } .um-search table#filters_list td:last-child { border-radius: 0 0 var(--um-radius) var(--um-radius) !important; border-top: 0; text-align: left; } }
    </style>
    <div class="quick_search_form um-search">
      <div>
        <a id="usermanagement_filter_selector" href="javascript:;" class="advanced_search" role="button" aria-expanded="false" aria-controls="usermanagement_advanced_filter_options">
          <i data-lucide="sliders-horizontal" aria-hidden="true"></i><span><?php echo Lang::t('_ADVANCED_SEARCH', 'standard'); ?></span>
        </a>
        <div class="simple_search_box" id="usermanagement_simple_filter_options" style="display: block;">
          <?php
          echo Form::getInputGroup(
            Form::getInputTextfield('search_t', 'filter_text', 'filter_text', $filter_text, '', 255, 'placeholder="Search by name, username or email" aria-label="Search users"') .
              Form::getButton("filter_set", "filter_set", Lang::t("_SEARCH", "standard"), "um-btn um-btn--primary"),
            Form::getButton('filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'um-btn')
          );
          ?>

          <!-- <div class="w-p100 d-flex align-items-center">
            <input type="text" class="form-control" placeholder="Search for a user" maxlength="255">
            <button type="button" id="filter_set" class="btn btn-primary">Search</button>
          </div> -->

        </div>
        <div class="overlay_menu advanced_search_box" id="usermanagement_advanced_filter_options">
          <div class="um-search__head">
            <h2><i data-lucide="list-filter" aria-hidden="true"></i><?php echo Lang::t('_ADVANCED_SEARCH', 'standard'); ?></h2>
            <p>Add one or more conditions, then choose whether users must match all of them or any of them.</p>
          </div>
          <?php
          $dyn_data = $dynamic_filter->get(true, true);
          echo $dyn_data['html'];
          echo $dyn_data['js'];
          echo Form::openButtonSpace();
          echo Form::getButton('apply_dyn_filter', 'apply_dyn_filter', Lang::t('_SEARCH', 'admin_directory'));
          echo '&nbsp;';
          echo Form::getButton('reset_dyn_filter', 'reset_dyn_filter', Lang::t('_RESET', 'admin_directory'));
          echo Form::closeButtonSpace(); ?>
        </div>
      </div>

      <div class="common_options">
        <?php
        // each checkbox stays on the same line as its label when the options wrap
        echo '<span class="common_options__item">'
          . Form::getInputCheckbox('flatview', 'flatview', '1', ($show_descendants ? true : false), '')
          . ' <label class=" label_normal" for="flatview">' . Lang::t('_DIRECTORY_FILTER_FLATMODE', 'admin_directory') . '</label>'
          . '</span><span class="common_options__item">'
          . Form::getInputCheckbox('show_suspended', 'show_suspended', '1', ($show_suspended ? true : false), '')
          . ' <label class=" label_normal" for="show_suspended">' . Lang::t('_SHOW_SUSPENDED', 'organization_chart') . '</label>'
          . '</span>'; ?>
      </div>
    </div>
  <?php
    /*
 * Table
 */
    $dyn_labels = [];
    $dyn_filter = [];
    for ($i = 0; $i < $num_var_fields; ++$i) {
      $label = '<select id="_dyn_field_selector_' . $i . '" name="_dyn_field_selector[' . $i . ']">';
      foreach ($fieldlist as $key => $value) {
        $label .= '<option value="' . $key . '"'
          . ($selected[$i] == $key ? ' selected="selected"' : '')
          . '>' . $value . '</option>';
      }
      $label .= '</select>';
      $label .= '<a id="_dyn_field_sort_' . $i . '" href="javascript:;">';
      $label .= '<img src="' . Tangerine365\lib\Get::tmpl_path() . 'images/standard/sort.png" title="' . Lang::t('_SORT', 'standard') . '" alt="' . Lang::t('_SORT', 'standard') . '" />';
      $label .= '</a>';
      $dyn_filter[$i] = $selected[$i];
      $dyn_labels[$i] = $label;
    }

    //set columns
    $icon_profile = '<span title="' . Lang::t('_DETAILS', 'admin_directory') . '">' . '<i data-lucide="search"></i></span>';
    $icon_orgbranch = '<span title="' . Lang::t('_REMOVE_FROM_NODE', 'organization_chart') . '">' . '<i data-lucide="user-x"></i></span>';
    $icon_suspend = '<span title="' . Lang::t('_SUSPEND', 'standard') . '">' . '<i data-lucide="user-lock"></i></span>';
    $icon_mod = '<span title="' . Lang::t('_MOD', 'standard') . '">' . '<i data-lucide="pencil"></i></span>';
    $icon_del = '<span title="' . Lang::t('_DEL', 'standard') . '">' . '<i data-lucide="trash-2"></i></span>';

    $columns_arr = [];
    $columns_arr[] = ['key' => 'userid', 'label' => Lang::t('_USERNAME'), 'sortable' => true, 'formatter' => 'UserManagement.labelFormatter'];
    $columns_arr[] = ['key' => 'lastname', 'label' => Lang::t('_LASTNAME'), 'sortable' => true, 'formatter' => 'UserManagement.labelFormatter'];
    $columns_arr[] = ['key' => 'firstname', 'label' => Lang::t('_FIRSTNAME'), 'sortable' => true, 'formatter' => 'UserManagement.labelFormatter'];
    $columns_arr[] = ['key' => 'is_ldap', 'label' => 'User Type', 'sortable' => true, 'formatter' => 'UserManagement.labelFormatter'];
    if (isCloudInstance() && isBaseSuperAdmin()) { // the data is filled for the base Super Administrator only
        $columns_arr[] = ['key' => 'tenant_name', 'label' => 'Organization', 'sortable' => true, 'formatter' => 'UserManagement.labelFormatter'];
    }
    for ($i = 0; $i < $num_var_fields; ++$i) {
      $columns_arr[] = ['key' => '_dyn_field_' . $i, 'label' => $dyn_labels[$i]];
    }
    $columns_arr[] = ['key' => 'profile', 'label' => $icon_profile, 'formatter' => 'UserManagement.profileFormatter', 'className' => 'img-cell'];
    if ($permissions['associate_user']) {
      $columns_arr[] = ['key' => 'unassoc', 'label' => $icon_orgbranch, 'formatter' => 'UserManagement.orgbranchFormatter', 'className' => 'img-cell'];
    }
    if ($permissions['mod_user']) {
      $columns_arr[] = ['key' => 'valid', 'label' => $icon_suspend, 'formatter' => 'UserManagement.suspendFormatter', 'className' => 'img-cell'];
    }
    if ($permissions['mod_user']) {
      $columns_arr[] = ['key' => 'mod', 'label' => $icon_mod, 'formatter' => 'UserManagement.usermodFormatter', 'className' => 'img-cell'];
      // $columns_arr[] = ['key' => 'mod', 'label' => $icon_mod, 'formatter' => 'doceboModify', 'className' => 'img-cell'];
    }
    if ($permissions['del_user'] && !Tangerine365\lib\Get::cfg('demo_mode')) {
      $columns_arr[] = ['key' => 'del', 'label' => $icon_del, 'formatter' => 'doceboDelete', 'className' => 'img-cell'];
    }

    // Releated actions

    if ($permissions['add_user']) {
      $languages = [
        '_ROOT' => UsermanagementAdm::displayName(Tangerine365\lib\Get::sett('title_organigram_chart', Lang::t('_ORG_CHART', 'organization_chart'))),
        '_LOADING' => Lang::t('_LOADING', 'standard'),
      ];

      $this->widget('tree', [
        'id' => 'createuser_orgchart_tree',
        'ajaxUrl' => 'ajax.adm_server.php?r=' . $this->link . '/gettreedata_create',
        'treeClass' => 'DialogOrgFolderTree',
        'treeFile' => Tangerine365\lib\Get::rel_path('adm') . '/views/usermanagement/orgchartfoldertree.js',
        'languages' => $languages,
        'initialSelectedNode' => 0,
        'show' => 'tree',
        'useCheckboxes' => 'true',
        'initialSelectorData' => [0],
        'setSelectedNodeOnServer' => false,
        'hiddenSelection' => 'orgchart_hidden_selection',
        'runtime' => true,
      ]);
    }

    $rel_action = ($permissions['add_user'] ? '<a class="" href="ajax.adm_server.php?r=' . $this->link . '/create" >'
      . '<i data-lucide="user-plus" class="me-5"></i>'
      . '<span>' . Lang::t('_NEW_USER', 'admin_directory') . '</span>'
      . '</a>' : '');

    $_show_more = ($permissions['mod_user'] || ($permissions['del_user'] && !Tangerine365\lib\Get::cfg('demo_mode')) || $permissions['associate_user']);
    
    $filter_dropdown = '
        <div class="d-inline-flex align-items-center flex-wrap ms-3 form_line_l">
            <p class="me-2 mb-0"><b>Filter By:</b></p>
            ' . Form::getInputDropdown('user_filter', 'user_filter', 'user_filter', $titles, $userStatus, 'style="min-width: 150px; max-width: 180px;"') . '
        </div>';

    $rel_action_over = ' '
      . '<div id="moreActionsContainerTop" class="d-inline-block"></div>'
      . '<span class=" ma_selected_users">'
      . '<b class="" id="num_users_selected_top">' . (int) (isset($num_users_selected) ? $num_users_selected : '0') . '</b> ' . Lang::t('_SELECTED', 'admin_directory')
      . '</span>';

    $rel_action_bottom = ' '
      . '<div id="moreActionsContainerBottom" class="d-inline-block"></div>'
      . '<span class="ma_selected_users">'
      . '<b id="num_users_selected_bottom">' . (int) (isset($num_users_selected) ? $num_users_selected : '0') . '</b> ' . Lang::t('_SELECTED', 'admin_directory')
      . '</span>' . $filter_dropdown; // the actions show under the table only (the top copy is hidden)

    $arr_fields = ['id', 'userid', 'firstname', 'lastname','is_ldap', 'profile', 'unassoc', 'valid', 'suspend_locked', 'mod', 'del'];
    if (isCloudInstance() && isBaseSuperAdmin()) {
        $arr_fields[] = 'tenant_name';
    }
    for ($i = 0; $i < $num_var_fields; ++$i) {
      $arr_fields[] = '_dyn_field_' . $i;
    }

    ?>
      <!-- TABLE SKELETON CONTAINER -->
      <div style="position: relative;">
        <div id="table-skeleton"></div>
      
        <?php
        
        //render table
        $this->widget('table', [
          'id' => 'usertable',
          'ajaxUrl' => 'ajax.adm_server.php?r=' . $this->link . '/gettabledata'  . (!empty($userStatus) ? '&view=' . $userStatus : ''),
          'sort' => 'userid',
          'columns' => $columns_arr,
          'fields' => $arr_fields,
          'stdSelection' => true,
          'stdSelectionField' => '_checked',
          'selectAllAdditionalFilter' => 'UserManagement.selectAllAdditionalFilter()',
          'rel_actions' => [$rel_action . $rel_action_over, $rel_action . $rel_action_bottom],
          'delDisplayField' => 'userid',
          'stdDeleteCallbackEvent' => 'UserManagement.updateDeletedUsersTotal',
          'generateRequest' => 'UserManagement.requestBuilder',
          'events' => [
            'initEvent' => 'UserManagement.initEvent',
            'beforeRenderEvent' => 'UserManagement.beforeRenderEvent',
            'postRenderEvent' => 'UserManagement.postRenderEvent',
          ],
        ]);
        ?>
      </div>
  <?php
    //invisible form for export action
    echo Form::openForm('csv_form', 'index.php?r=' . $this->link . '/csvexport');
    echo Form::getHidden('csv_input', 'users', '');
    echo Form::closeForm();
  } //end if check view permission for users
  ?>
</div>
<script type="text/javascript">
  //wrap an existing UserManagement event without breaking Tangerine365 behaviour
  function wrapUMHandler(name, extraFn) {
    var original = UserManagement && UserManagement[name];
    UserManagement[name] = function () {
      if (typeof original === "function") {
        original.apply(this, arguments);
      }
      if (typeof extraFn === "function") {
        extraFn.apply(this, arguments);
      }
    };
  }

  // show skeletons as early as possible
  document.addEventListener("DOMContentLoaded", function () {
    showSkeleton("tree-skeleton", "tree");
    showSkeleton("table-skeleton", "table");
  });

  // wrap BEFORE init so we don't lose Tangerine365's own logic
  wrapUMHandler("initEvent", function () {
    hideSkeleton("tree-skeleton");
  });

  wrapUMHandler("postRenderEvent", function () {
    hideSkeleton("table-skeleton");
  });
  
  YAHOO.util.Event.onDOMReady(function() {
    YAHOO.util.Event.addListener("usermanagement_filter_selector", "click", function(e) {
      var smp_menu = YAHOO.util.Dom.get("usermanagement_simple_filter_options");
      var adv_menu = YAHOO.util.Dom.get('usermanagement_advanced_filter_options');
      var label = this.querySelector('span');
      if (smp_menu.style.display != 'block') {
        label.textContent = <?php echo json_encode(Lang::t('_ADVANCED_SEARCH', 'standard'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        this.setAttribute('aria-expanded', 'false');
        smp_menu.style.display = 'block';
        adv_menu.style.display = 'none';
        UserManagement.useAdvancedFilter = false;
      } else {
        label.textContent = <?php echo json_encode(Lang::t('_BASIC_SEARCH', 'standard'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        this.setAttribute('aria-expanded', 'true');
        smp_menu.style.display = 'none';
        adv_menu.style.display = 'block';
        UserManagement.useAdvancedFilter = true;
      }
    });
  });


  UserManagement.init({
    baseUrl: "<?php echo $this->link; ?>",
    templatePath: "<?php echo Tangerine365\lib\Get::tmpl_path(); ?>",
    selectedOrgBranch: <?php echo (int) $selected_orgchart; ?>,
    showDescendants: <?php echo $show_descendants ? 'true' : 'false'; ?>,
    showSuspended: <?php echo $show_suspended ? 'true' : 'false'; ?>,
    filterText: "<?php echo $filter_text; ?>",
    useAdvancedFilter: false,
    dynSelection: {},
    fieldList: <?php echo $fieldlist_js; ?>,
    numVarFields: <?php echo $num_var_fields; ?>,
    perms: {
      mod_user: <?php echo $permissions['mod_user'] ? 'true' : 'false'; ?>,
      reset_pwd: <?php echo $permissions['mod_user'] && !is1Gov() ? 'true' : 'false'; ?>,
      del_user: <?php echo $permissions['del_user'] && !Tangerine365\lib\Get::cfg('demo_mode') ? 'true' : 'false'; ?>,
      associate_user: <?php echo $permissions['associate_user'] ? 'true' : 'false'; ?>
    },
    langs: {
      _AREYOUSURE: "<?php echo Lang::t('_AREYOUSURE', 'standard'); ?>",
      _EXPORT_CSV: "<?php echo Lang::t('_EXPORT_CSV', 'admin_directory'); ?>",
      _MOD: "<?php echo Lang::t('_MOD', 'standard'); ?>",
      _DEL: "<?php echo Lang::t('_DEL', 'standard'); ?>",
      _GENERATE_PASSWORD: "<?php echo Lang::t('_GENERATE_PASSWORD', 'user_managment'); ?>",
      _MORE_ACTIONS: "<?php echo Lang::t('_MORE_ACTIONS', 'admin_directory'); ?>",
      _EMPTY_SELECTION: "<?php echo Lang::t('_EMPTY_SELECTION', 'admin_directory'); ?>",
      _DIRECTORY_MEMBERTYPETREE: "<?php echo Lang::t('_DIRECTORY_MEMBERTYPETREE', 'admin_directory'); ?>",
      _DETAILS: "<?php echo Lang::t('_DETAILS', 'standard'); ?>",
      _SORT: "<?php echo Lang::t('_SORT', 'standard'); ?>",
      _SUSPEND: "<?php echo Lang::t('_SUSPEND', 'admin_directory'); ?>",
      _REMOVE_FROM_NODE: "<?php echo Lang::t('_REMOVE_FROM_NODE', 'admin_directory'); ?>",
      _REACTIVATE: "<?php echo Lang::t('_REACTIVATE', 'admin_directory'); ?>",
      _USERS: "<?php echo Lang::t('_USERS', 'standard'); ?>",
      _RESET_PASSWORD: "<?php echo Lang::t('_RESET_PASSWORD', 'standard'); ?>"
    },
    specialUsersList: <?php echo json_encode($special_users_array); ?>,
    userFilter: "<?php echo $userStatus; ?>",
  });

  YAHOO.util.Event.onDOMReady(function () {
      YAHOO.util.Event.addListener("user_filter", "change", function () {
          switch (this.value) {
              case "waiting":
                  window.location.href = "index.php?r=adm/usermanagement/show_waiting&view=waiting";
                  break;

              default:
                  UserManagement.userFilter = this.value;
                  DataTable_usertable.refresh();
                  break;
          }
      });
  });

</script>
