<?php

$_back_url = 'index.php?r=alms/location/show';
$_add_url = 'index.php?r=alms/location/addclassroom&amp;id_location=' . (int) $id_location;

echo getContentHeader(Lang::t('_CLASSROOM', 'classroom'), [
    ['label' => Lang::t('_LOCATION', 'classroom'), 'url' => $_back_url],
    ['label' => Lang::t('_CLASSROOM', 'classroom')]
]);

?>
<div class="std_block">
<?php

echo getBackUi('index.php?r=alms/location/show', Lang::t('_BACK'));

$this->widget('table', [
    'id' => 'classroomlist',
    'ajaxUrl' => 'ajax.adm_server.php?r=alms/location/getclassroom&location_id=' . (int) $id_location,
    'sort' => 'classroom',
    'columns' => [
        ['key' => 'classroom',
            'label' => Lang::t('_CLASSROOM', 'lms'),
            'sortable' => true, ],
        ['key' => 'classroom_schedule',
            'label' => '<span title="' . Lang::t('_SCHEDULE', 'standard') . '"><i data-lucide="alarm-clock"></i><span class="screenreader">' . Lang::t('_SCHEDULE', 'standard') . '</span></span>',
            'formatter' => 'Schedule.SchedFormatter',
            'className' => 'img-cell', ],
        ['key' => 'classroom_mod',
            'label' => '<span title="' . Lang::t('_MOD', 'standard') . '"><i data-lucide="pencil"></i><span class="screenreader">' . Lang::t('_MOD', 'standard') . '</span></span>',
            'formatter' => 'Classroom.modFormatter',
            'className' => 'img-cell', ],
        ['key' => 'classroom_del',
            'label' => '<span title="' . Lang::t('_DEL', 'standard') . '"><i data-lucide="trash-2"></i><span class="screenreader">' . Lang::t('_DEL', 'standard') . '</span></span>',
            'formatter' => 'stdDelete',
            'className' => 'img-cell', ],
    ],
    'fields' => ['id_classroom', 'classroom', 'classroom_mod', 'classroom_del'],
    'delDisplayField' => 'classroom',
    'rel_actions' => [
        '<a id="addclassroom_top" href="' . $_add_url . '" title="' . Lang::t('_ADD', 'standard') . '"><i data-lucide="file-plus-2"></i><span>' . Lang::t('_ADD', 'standard') . '</span></a>',
        '<a id="addclassroom_bottom" href="' . $_add_url . '" title="' . Lang::t('_ADD', 'standard') . '"><i data-lucide="file-plus-2"></i><span>' . Lang::t('_ADD', 'standard') . '</span></a>',
    ],
]);

echo getBackUi('index.php?r=alms/location/show', Lang::t('_BACK'));

?>
<script type="text/javascript">

var Classroom = {
    modFormatter: function(elLiner, oRecord, oColumn, oData) {
        var id = oRecord.getData("id_classroom");
        elLiner.innerHTML = '<a href="index.php?r=alms/location/updateClassroom&amp;id_classroom='+id+'" '
            +'title="<?php echo Lang::t('_MOD', 'standard'); ?>">'
            +'<i data-lucide="pencil"></i><span class="screenreader"><?php echo Lang::t('_MOD', 'standard'); ?></span></a>';}
};

var Schedule = {
    SchedFormatter: function(elLiner, oRecord, oColumn, oData) {
        var id = oRecord.getData("id_classroom");
        elLiner.innerHTML = '<a href="index.php?r=alms/location/show_calendar&amp;id_classroom='+id+'" '
            +'title="<?php echo Lang::t('_SCHEDULE', 'standard'); ?>">'
            +'<i data-lucide="alarm-clock"></i><span class="screenreader"><?php echo Lang::t('_SCHEDULE', 'standard'); ?></span></a>';}

};


</script>
</div>
