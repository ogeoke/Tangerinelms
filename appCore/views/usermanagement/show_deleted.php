<script type="text/javascript">
DeletedManagement.init({
	filterText: "<?php echo $filter_text; ?>",
    langs: {
		_AREYOUSURE: "<?php echo Lang::t('_AREYOUSURE', 'standard'); ?>",
		_CONFIRM: "<?php echo Lang::t('_CONFIRM', 'admin_directory'); ?>",
		_DETAILS: "<?php echo Lang::t('_DETAILS', 'standard'); ?>",
		_EMPTY_SELECTION: "<?php echo Lang::t('_EMPTY_SELECTION', 'admin_directory'); ?>",
		_USERS: "<?php echo Lang::t('_USERS', 'standard'); ?>"
	},
	link: '<?php echo $this->link; ?>'
});
</script>
<?php
echo getTitleArea([
    'index.php?r=' . $this->link . '/show' => Lang::t('_ORGCHART', 'directory'),
    Lang::t('_DELETED_USER_LIST', 'profile'),
]);
?>
<div class="std_block">
<?php echo getBackUi('index.php?r=' . $this->link . '/show', Lang::t('_BACK', 'standard')); ?>
<div class="quick_search_form">
	<div>
		<div class="simple_search_box" id="deletedusers_simple_filter_options">
			<?php
                echo Form::getInputGroup(
                    Form::getInputTextfield('search_t', 'filter_text', 'filter_text', $filter_text, '', 255, "placeholder='Search'").
                    Form::getButton( "filter_set", "filter_set", Lang::t("_SEARCH", "standard"), "search_b hidden"),
                    Form::getButton('filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'reset_b mb-0')
                );
            ?>
		</div>
	</div>
</div>
<?php

/*$this->widget('dialog', array(

));*/

$icon_details = '<span class="ico-only subs_view"><i data-lucide="eye" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_DETAILS', 'standard') . '</span></span>';
$icon_restore = '<i data-lucide="refresh-cw" class="me-2"></i><span>';

$rel_action_over =
    '<a id="restore_multi_over" href="ajax.adm_server.php?r=' . $this->link . '/restore_deleted">'
    . '<i data-lucide="refresh-cw" class="me-2"></i><span> Restore Selected</span>'
    . '</a>'
    . '<span class="ma_selected_users">'
    . '<b id="num_users_selected_top">' . (int) (isset($num_users_selected) ? $num_users_selected : '0') . '</b> ' . Lang::t('_SELECTED', 'admin_directory')
    . '</span>';

$rel_action_bottom = '<a id="restore_multi_bottom" href="ajax.adm_server.php?r=' . $this->link . '/restore_deleted">'
    . '<i data-lucide="refresh-cw" class="me-2"></i><span> Restore Selected</span>'
    . '</a>'
    . '<span class="ma_selected_users">'
    . '<b id="num_users_selected_bottom">' . (int) (isset($num_users_selected) ? $num_users_selected : '0') . '</b> ' . Lang::t('_SELECTED', 'admin_directory')
    . '</span>';

$params = [
    'id' => 'deletedtable',
    'ajaxUrl' => 'ajax.adm_server.php?r=' . $this->link . '/getdeleteduserstabledata',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'userid',
    'dir' => 'desc',
    'columns' => [
        ['key' => 'userid', 'label' => Lang::t('_USERNAME', 'standard'), 'sortable' => true],
        ['key' => 'firstname', 'label' => Lang::t('_FIRSTNAME', 'standard'), 'sortable' => true],
        ['key' => 'lastname', 'label' => Lang::t('_LASTNAME', 'standard'), 'sortable' => true],
        ['key' => 'email', 'label' => Lang::t('_EMAIL', 'standard'), 'sortable' => true],
        ['key' => 'deletion_date', 'label' => Lang::t('_DELETION_DATE', 'profile'), 'sortable' => true],
        ['key' => 'deleted_by', 'label' => Lang::t('_DELETED_BY', 'profile'), 'sortable' => true],
        ['key' => 'restore', 'label' => '<i data-lucide="refresh-cw" class="me-2"></i>Restore', 'formatter' => 'DeletedManagement.restoreFormatter', 'className' => 'img-cell'],
    ],
    'fields' => ['id', 'userid', 'firstname', 'lastname', 'email', 'deletion_date', 'deleted_by'],
    'generateRequest' => 'DeletedManagement.requestBuilder',
    'rel_actions' => [$rel_action_over, $rel_action_bottom],
    'stdSelection' => true,
    'delDisplayField' => 'userid',
    'selectAllAdditionalFilter' => 'DeletedManagement.selectAllAdditionalFilter()',
    'events' => [
            'initEvent' => 'DeletedManagement.initEvent',
            'beforeRenderEvent' => 'DeletedManagement.beforeRenderEvent',
            'postRenderEvent' => 'DeletedManagement.postRenderEvent',
    ],
];

$this->widget('table', $params);

?>
<?php echo getBackUi('index.php?r=' . $this->link . '/show', Lang::t('_BACK', 'standard')); ?>
</div>