<?php
echo getContentHeader(Lang::t('_FUNCTIONAL_ROLE', 'fncroles'), [
    ['label' => Lang::t('_FUNCTIONAL_ROLE', 'fncroles'), 'url' => 'index.php?r=adm/functionalroles/show']
]);
?>
<div class="std_block">
<?php

//--- SEARCH FILTER -------

$this->widget('tablefilter', [
    'id' => 'functionalroles',
    'filter_text' => $filter_text,
    'js_callback_set' => 'FunctionalRoles.setFilter',
    'js_callback_reset' => 'FunctionalRoles.resetFilter',
    'fullwidth' => true
]);

//--- TABLE -------

$icon_users = '<span><i data-lucide="users" title="' . Lang::t('_USERS', 'standard') . '"></i></span>';
$icon_competences = '<span><i data-lucide="star" title="' . Lang::t('_COMPETENCES', 'competences') . '"></i></span>';
//$icon_courses = '<span class="ico-sprite subs_course"><span>'.Lang::t('_COURSES', 'standard').'</span></span>';
$icon_mod = '<span><i data-lucide="pencil" title="' . Lang::t('_MOD', 'standard') . '"></i></span>';
$icon_del = '<span><i data-lucide="trash-2" title="' . Lang::t('_DEL', 'standard') . '"></i></span>';

$icon_show = '<span><i data-lucide="list" title="' . Lang::t('_COURSES', 'fncroles') . '"></i></span>';
$icon_gap_analisys = '<span><i data-lucide="search" title="' . Lang::t('_GAP_ANALYSIS', 'fncroles') . '"></i></span>';

$columns = [
    ['key' => 'group', 'label' => Lang::t('_GROUPS', 'standard'), 'sortable' => true],
    ['key' => 'name', 'label' => Lang::t('_FUNCTIONAL_ROLE', 'fncroles'), 'sortable' => true],
    ['key' => 'description', 'label' => Lang::t('_DESCRIPTION', 'standard')],
    ['key' => 'users', 'label' => $icon_users, 'formatter' => 'FunctionalRoles.usersFormatter', 'className' => 'img-cell'],
    ['key' => 'competences', 'label' => $icon_competences, 'formatter' => 'FunctionalRoles.competencesFormatter', 'className' => 'img-cell'],
    //array('key' => 'courses', 'label' => $icon_courses, 'formatter'=>'FunctionalRoles.coursesFormatter', 'className' => 'img-cell'),

    ['key' => 'show_courses', 'label' => $icon_show, 'formatter' => 'FunctionalRoles.showCoursesFormatter', 'className' => 'img-cell'],
    ['key' => 'gap_analisys', 'label' => $icon_gap_analisys, 'formatter' => 'FunctionalRoles.gapAnalisysFormatter', 'className' => 'img-cell'],
];

if ($permissions['mod']) {
    $columns[] = ['key' => 'mod', 'label' => $icon_mod, 'formatter' => 'stdModify', 'className' => 'img-cell'];
}
if ($permissions['del']) {
    $columns[] = ['key' => 'del', 'label' => $icon_del, 'formatter' => 'stdDelete', 'className' => 'img-cell'];
}

$rel_action_over = '<a id="man_groups_over" class="me-5" '
    . 'href="index.php?r=adm/functionalroles/show_groups" title="' . Lang::t('_MANAGE_GROUPS', 'fncroles') . '">'
    . '<i data-lucide="pencil" class="me-5"></i>'
    . '<span>' . Lang::t('_MANAGE_GROUPS', 'fncroles') . '</span></a>'
    . ($permissions['add'] ? '<a id="add_fncrole_over" class="" '
    . 'href="ajax.adm_server.php?r=adm/functionalroles/add_fncrole" title="' . Lang::t('_ADD', 'fncroles') . '">'
    . '<i data-lucide="file-plus-2" class="me-5"></i>'
    . '<span>' . Lang::t('_ADD', 'fncroles') . '</span></a>' : '');

$rel_action_bottom = '<a id="man_groups_bottom" class="me-5" '
    . 'href="index.php?r=adm/functionalroles/show_groups" title="' . Lang::t('_MANAGE_GROUPS', 'fncroles') . '">'
    . '<i data-lucide="pencil" class="me-5"></i>'
    . '<span>' . Lang::t('_MANAGE_GROUPS', 'fncroles') . '</span></a>'
    . ($permissions['add'] ? '<a id="add_fncrole_bottom" class="" '
    . 'href="ajax.adm_server.php?r=adm/functionalroles/add_fncrole" title="' . Lang::t('_ADD', 'fncroles') . '">'
    . '<i data-lucide="file-plus-2" class="me-5"></i>'
    . '<span>' . Lang::t('_ADD', 'fncroles') . '</span></a>' : '');

if ($permissions['add']) {
    $this->widget('dialog', [
        'id' => 'add_fncrole_dialog',
        'dynamicContent' => true,
        'ajaxUrl' => 'ajax.adm_server.php?r=adm/functionalroles/add_fncrole',
        'renderEvent' => 'FunctionalRoles.dialogRenderEvent',
        'callback' => 'function() { this.destroy(); DataTable_fncroles_table.refresh(); }',
        'callEvents' => [
            ['caller' => 'add_fncrole_over', 'event' => 'click'],
            ['caller' => 'add_fncrole_bottom', 'event' => 'click'],
        ],
    ]);
}

$this->widget('table', [
    'id' => 'fncroles_table',
    'ajaxUrl' => 'ajax.adm_server.php?r=adm/functionalroles/gettabledata',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'name',
    'dir' => 'asc',
    'generateRequest' => 'FunctionalRoles.requestBuilder',
    'columns' => $columns,
    'fields' => ['group', 'id', 'name', 'description', 'users', 'competences', 'courses', 'mod', 'del'],
    'rel_actions' => [$rel_action_over, $rel_action_bottom],
    'delDisplayField' => 'name',
    'stdModifyRenderEvent' => 'FunctionalRoles.dialogRenderEvent',
    'events' => [
        'beforeRenderEvent' => 'FunctionalRoles.beforeRenderEvent',
        'postRenderEvent' => 'FunctionalRoles.postRenderEvent',
    ],
]);

?>
</div>
<script type="text/javascript">
FunctionalRoles.init({
	currentLanguage: "<?php echo Lang::get(); ?>",
	langs: {
		_MOD: "<?php echo Lang::t('_MOD', 'standard'); ?>",
		_USERS: "<?php echo Lang::t('_USERS', 'standard'); ?>",
		_COMPETENCES: "<?php echo Lang::t('_COMPETENCES', 'competences'); ?>",
		_COURSES: "<?php echo Lang::t('_COURSES', 'fncroles'); ?>",
		_GAP_ANALYSIS: "<?php echo Lang::t('_GAP_ANALYSIS', 'fncroles'); ?>"
	}
});
</script>