<?php echo getContentHeader(Lang::t('_LOCATION', 'classroom'), [['label' => 'E-learning'], ['label' => Lang::t('_LOCATION', 'classroom')]]); ?>
<div class="std_block">

	<?php
$rel_action = [];
if ($this->perm['mod']) {
    $rel_action = ['<a id="addlocation_top" href="ajax.adm_server.php?r=alms/location/addmask" title="' . Lang::t('_ADD', 'standard') . '"><i data-lucide="file-plus-2" class="me-5" title="' . Lang::t('_ADD', 'standard') . '"></i><span>' . Lang::t('_ADD', 'standard') . '</span></a>',
                        '<a id="addlocation_bottom" href="ajax.adm_server.php?r=alms/location/addmask" title="' . Lang::t('_ADD', 'standard') . '"><i data-lucide="file-plus-2" class="me-5" title="' . Lang::t('_ADD', 'standard') . '"></i><span>' . Lang::t('_ADD', 'standard') . '</span></a>',
    ];
}

$this->widget('table', [
    'id' => 'locationlist',
    'ajaxUrl' => 'ajax.adm_server.php?r=alms/location/getlocation',
    'sort' => 'location',
    'columns' => [
        ['key' => 'location',
            'label' => Lang::t('_LOCATION', 'lms'),
            'sortable' => true, ],
        ['key' => 'location_classroom',
            'label' => '<span><i data-lucide="presentation" title="' . Lang::t('_CLASSROOM', 'classroom') . '"></i></span>',
            'formatter' => 'locationclassroom',
            'className' => 'img-cell', ],
        ['key' => 'location_mod',
            'label' => '<span><i data-lucide="pencil" title="' . Lang::t('_MOD', 'standard') . '"></i></span>',
            'formatter' => 'stdModify',
            'className' => 'img-cell', ],
        ['key' => 'location_del',
            'label' => '<span><i data-lucide="trash-2" title="' . Lang::t('_DEL', 'standard') . '"></i></span>',
            'formatter' => 'stdDelete',
            'className' => 'img-cell', ],
    ],
    'fields' => ['id_location', 'location', 'can_manage_classrooms', 'location_mod', 'location_del'],
    'delDisplayField' => 'location',
    'rel_actions' => $rel_action,
]);

    $this->widget('dialog', [
        'id' => 'location_add',
        'dynamicContent' => true,
        'ajaxUrl' => 'ajax.adm_server.php?r=alms/location/addmask',
        'callback' => 'function() { this.destroy(); DataTable_locationlist.refresh(); }',
        'callEvents' => [
            ['caller' => 'addlocation_top', 'event' => 'click'],
            ['caller' => 'addlocation_bottom', 'event' => 'click'],
        ],
    ]);

?>
<script type="text/javascript">

function locationclassroom(elLiner, oRecord, oColumn, oData) {
	if (oRecord.getData("can_manage_classrooms") <= 0) {
		elLiner.innerHTML = '';
	} else {
		var id_location = oRecord.getData("id_location");
		elLiner.innerHTML = '<a href="index.php?r=alms/location/show_classroom&amp;id_location='+id_location+'" '
			+' title="<?php echo Lang::t('_CLASSROOM', 'classroom'); ?>">'
			+'<i data-lucide="presentation"></i></a>';
	}
}

</script>
</div>