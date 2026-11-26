<script type="text/javascript">
ProfileManagement.init({
	filterText: "<?php echo $filter_text; ?>",
	langs: {
		_AREYOUSURE: "<?php echo Lang::t('_AREYOUSURE', 'standard'); ?>",
		_CONFIRM: "<?php echo Lang::t('_CONFIRM', 'admin_directory'); ?>",
        _LINK_NOT_CONFIRMED: "<?php echo Lang::t('_LINK_NOT_CONFIRMED', 'admin_directory'); ?>",
        _LINK_CONFIRMED: "<?php echo Lang::t('_LINK_CONFIRMED', 'admin_directory'); ?>",
		_DEL: "><?php echo Lang::t('_DEL', 'standard'); ?>",
		_DETAILS: "<?php echo Lang::t('_DETAILS', 'standard'); ?>",
		_EMPTY_SELECTION: "<?php echo Lang::t('_EMPTY_SELECTION', 'admin_directory'); ?>",
		_USERS: "<?php echo Lang::t('_USERS', 'standard'); ?>"
	},
	link: '<?php echo $this->link; ?>'
});
</script>
<?php
$title = 'Incomplete Profile Users';
echo getContentHeader($title, [
    ['label' => 'User Management', 'url' => 'index.php?r=' . $this->link . '/show'],    
    ['label' => $title]
]);
?>
<div class="std_block">
<div id="ui_feedback_box"></div>
<?php echo getBackUi('index.php?r=' . $this->link . '/show', Lang::t('_BACK', 'standard')); ?>
<div class="quick_search_form">
	<div>
		<div class="simple_search_box" id="incompleteprofileusers_simple_filter_options">
			<?php
                echo Form::getInputGroup(
                    Form::getInputTextfield('search_t', 'filter_text', 'filter_text', $filter_text, '', 255, "placeholder='Search'").
                    Form::getButton( "filter_set", "filter_set", Lang::t("_SEARCH", "standard"), "search_b hidden"),
                    Form::getButton('filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'forma-button mb-0')
                );
            ?>
		</div>
	</div>
</div>
<?php

/*$this->widget('dialog', array(

));*/

$icon_details = '<span class="ico-only subs_view" title="' . Lang::t('_DETAILS', 'standard') . '"><i data-lucide="eye" aria-hidden="true"></i></span>';
$icon_edit = '<span class="ico-only subs_mod" title="' . Lang::t('_MOD', 'standard') . '"><i data-lucide="pencil" aria-hidden="true"></i></span>';
$icon_remind = '<span data-lucide="mail" title="Remind"></span>';

$rel_action_over = '<a style="color:black;" id="remind_multi_over" href="ajax.adm_server.php?r=' . $this->link . '/remind_incompleteuser">'
    . '<i data-lucide="mail"></i> <span>Send reminder to selected users</span>'
    . '</a>'
    . '<span class="ma_selected_users">'
    . '<b id="num_users_selected_top">' . (int) (isset($num_users_selected) ? $num_users_selected : '0') . '</b> Selected Users</span>';

$rel_action_bottom = '<a style="color:black;" id="remind_multi_bottom" href="ajax.adm_server.php?r=' . $this->link . '/remind_incompleteuser">'
    . '<i data-lucide="mail"></i> <span>Send reminder to selected users</span>'
    . '</a>'
    . '<span class="ma_selected_users">'
    . '<b id="num_users_selected_bottom">' . (int) (isset($num_users_selected) ? $num_users_selected : '0') . '</b> Selected Users</span>';

$params = [
    'id' => 'incompleteprofileusers',
    'ajaxUrl' => 'ajax.adm_server.php?r=' . $this->link . '/getincompleteprofileuserstabledata',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'userid',
    'dir' => 'desc',
    'columns' => [
        ['key' => 'userid', 'label' => Lang::t('_USERNAME', 'standard'), 'sortable' => true, 'formatter' => 'ProfileManagement.labelFormatter'],
        ['key' => 'firstname', 'label' => Lang::t('_FIRSTNAME', 'standard'), 'sortable' => true, 'formatter' => 'ProfileManagement.labelFormatter'],
        ['key' => 'lastname', 'label' => Lang::t('_LASTNAME', 'standard'), 'sortable' => true, 'formatter' => 'ProfileManagement.labelFormatter'],
        ['key' => 'email', 'label' => Lang::t('_EMAIL', 'standard'), 'sortable' => true, 'formatter' => 'ProfileManagement.labelFormatter'],
        ['key' => 'is_ldap', 'label' => 'User Type', 'sortable' => true, 'formatter' => 'ProfileManagement.labelFormatter'],
        ['key' => 'profile_completion', 'label' => 'Profile Completion(%)', 'sortable' => true],
        ['key' => 'register_date', 'label' => 'Registeration Date', 'sortable' => true],
        ['key' => 'remind', 'label' => $icon_remind, 'formatter' => 'ProfileManagement.remindFormatter', 'className' => 'img-cell'],
    ],
    'fields' => ['id', 'userid', 'firstname', 'lastname', 'email', 'is_ldap', 'profile_completion', 'register_date'],
    'generateRequest' => 'ProfileManagement.requestBuilder',
    'rel_actions' => [$rel_action_over, $rel_action_bottom],
    'stdSelection' => true,
    'delDisplayField' => 'userid',
    'selectAllAdditionalFilter' => 'ProfileManagement.selectAllAdditionalFilter()',
    'events' => [
            'initEvent' => 'ProfileManagement.initEvent',
            'beforeRenderEvent' => 'ProfileManagement.beforeRenderEvent',
            'postRenderEvent' => 'ProfileManagement.postRenderEvent',
    ],
];

$this->widget('table', $params);

?>
<?php echo getBackUi('index.php?r=' . $this->link . '/show', Lang::t('_BACK', 'standard')); ?>
</div>
