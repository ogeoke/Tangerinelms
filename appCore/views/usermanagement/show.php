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
    <div class="quick_search_form">
      <div>
        <a id="usermanagement_filter_selector" href="javascript:;" class="advanced_search">
          <?php echo Lang::t('_ADVANCED_SEARCH', 'standard'); ?>
        </a>
        <div class="simple_search_box" id="usermanagement_simple_filter_options" style="display: block;">
          <?php
          echo Form::getInputGroup(
            Form::getInputTextfield('search_t', 'filter_text', 'filter_text', $filter_text, '', 255, 'placeholder="Search for a user"') .
              Form::getButton("filter_set", "filter_set", Lang::t("_SEARCH", "standard"), "search_b hidden"),
            Form::getButton('filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'forma-button mb-0 btn-sm')
          );
          ?>

          <!-- <div class="w-p100 d-flex align-items-center">
            <input type="text" class="form-control" placeholder="Search for a user" maxlength="255">
            <button type="button" id="filter_set" class="btn btn-primary">Search</button>
          </div> -->

        </div>
        <div class="overlay_menu advanced_search_box" id="usermanagement_advanced_filter_options">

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
      . '</span>' . $filter_dropdown;

    $rel_action_bottom = ' '
      . '<div id="moreActionsContainerBottom" class="d-inline-block"></div>'
      . '<span class="ma_selected_users">'
      . '<b id="num_users_selected_bottom">' . (int) (isset($num_users_selected) ? $num_users_selected : '0') . '</b> ' . Lang::t('_SELECTED', 'admin_directory')
      . '</span>';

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
      if (smp_menu.style.display != 'block') {
        this.innerHTML = '<?php echo Lang::t('_ADVANCED_SEARCH', 'standard'); ?>';
        smp_menu.style.display = 'block';
        adv_menu.style.display = 'none';
        UserManagement.useAdvancedFilter = false;
      } else {
        this.innerHTML = '<?php echo Lang::t('_BASIC_SEARCH', 'standard'); ?>';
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
