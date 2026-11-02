<script type="text/javascript">
YAHOO.util.Event.onDOMReady(function(e) {
    var langs = {
        _ASSIGN_USERS: "<?php echo Lang::t('_ASSIGN_USERS', 'admin_directory'); ?>"
    };
    GroupManagement.init(langs);
});

// Hide table skeleton once table renders
GroupManagement.postRenderEvent = function () {
    hideSkeleton('table-skeleton');
};
</script>
<?php
    echo getContentHeader(Lang::t('_GROUPS', 'admin_directory'), [
        ['label' => Lang::t('_GROUPS', 'admin_directory'), 'url' => 'index.php?r=adm/groupmanagement/show']
    ]);
?>
<div class="box p-10 std_block">
    <?php if (isset($result_message)) {
    echo $result_message;
} ?>
    <div class="quick_search_form search_form-flex">
        <div>
            <div class="simple_search_box" id="usermanagement_simple_filter_options"
                style="display: block; margin: 5px 0">
                <?php
                echo Form::getInputGroup(
                    Form::getInputTextfield('search_t', 'filter_text', 'filter_text', $filter_text, '', 255, 'placeholder="Search for group"').
                    Form::getButton( "filter_set", "filter_set", Lang::t("_SEARCH", "standard"), "search_b hidden"),
                    Form::getButton('filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'reset_b mb-0')
                );
            ?>
            </div>
        </div>
    </div>
    <?php

$assign_label_title = Lang::t('_ASSIGN_USERS', 'admin_directory');
$mod_label_title = Lang::t('_MOD', 'standard');
$del_label_title = Lang::t('_DEL', 'standard');

$assign_label = '<a href="javascript:return false;" class="" title="' . $assign_label_title . '">' 
. '<i data-lucide="users"></i></a>';
$mod_label = '<a href="javascript:return false;" class="" title="' . $mod_label_title . '">' 
. '<i data-lucide="pencil"></i></a>';
$del_label = '<a href="javascript:return false;" class="" title="' . $del_label_title . '">' 
. '<i data-lucide="trash-2"></i></a>';

$columns = [
    ['key' => 'groupid', 'label' => Lang::t('_NAME', 'standard'), 'sortable' => true],
    ['key' => 'description', 'label' => Lang::t('_DESCRIPTION', 'standard'), 'sortable' => true],
    //array('key' => 'usercount', 'label' => Lang::t('_USERS', 'standard'), 'sortable' => true, 'className' => 'img-cell'),
];
if ($permissions['associate_user']) {
    $columns[] = ['key' => 'assign', 'label' => $assign_label, 'formatter' => 'GroupManagement.assignFormatter', 'className' => 'img-cell'];
}
if ($permissions['mod']) {
    $columns[] = ['key' => 'mod', 'label' => $mod_label, 'formatter' => 'doceboModify', 'className' => 'img-cell'];
}
if ($permissions['del']) {
    $columns[] = ['key' => 'del', 'label' => $del_label, 'formatter' => 'doceboDelete', 'className' => 'img-cell'];
}

$params = [
    'id' => 'grouptable',
    'ajaxUrl' => 'ajax.adm_server.php?r=adm/groupmanagement/getdata&',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'groupid',
    'dir' => 'asc',
    'checkableRows' => true,
    'columns' => $columns,
    'fields' => ['id', 'groupid', 'description', 'usercount', 'membercount', 'mod', 'del'],
    'generateRequest' => 'GroupManagement.requestBuilder',
    'delDisplayField' => 'groupid',
    'events' => [
        'postRenderEvent' => 'GroupManagement.postRenderEvent',
    ],
];

if ($permissions['add']) {
    $add_link_title = Lang::t('_NEW', 'admin_directory');
    $add_link_1 = '<a id="add_group_link_1" class="forma-button forma-button-v1 btn-sm" href="ajax.adm_server.php?r=adm/groupmanagement/create" title="' . $add_link_title . '">'
    .'<i data-lucide="pencil"></i>' . $add_link_title . '</a>';
    $add_link_2 = '<a id="add_group_link_2" class="forma-button forma-button-v1 btn-sm" href="ajax.adm_server.php?r=adm/groupmanagement/create" title="' . $add_link_title . '">'
    .'<i data-lucide="pencil"></i>' . $add_link_title . '</a>';
    $params['rel_actions'] = [$add_link_1, $add_link_2];
}

?>
<!-- TABLE SKELETON CONTAINER -->
<div style="position: relative;">
    <div id="table-skeleton"></div>

    <?php
    
    $this->widget('table', $params);
    
    ?>
</div>
<script type="text/javascript">
    // Show skeleton on page load
    document.addEventListener('DOMContentLoaded', function() {
        showSkeleton('table-skeleton', 'table');
    });

    
</script>
<?php

?>
</div>
