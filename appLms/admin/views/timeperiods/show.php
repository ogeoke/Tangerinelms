<?php echo getContentHeader(Lang::t('_TIME_PERIODS', 'time_periods'), [['label' => 'E-learning Configuration'], ['label' => Lang::t('_TIME_PERIODS', 'time_periods')]]); ?>
<div class="std_block">
<div class="quick_search_form search_form-flex">
	<div>
		<div class="simple_search_box" id="usermanagement_simple_filter_options" style="display: block;">
			<?php
				echo Form::getSearchBox(['input_id' => 'filter_text', 'value' => $filter_text, 'placeholder' => 'Search', 'button_id' => 'filter_set', 'button_name' => 'filter_set', 'button_type' => 'button']) .
					Form::getButton('filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'reset_b mb-0');
			?>
		</div>
	</div>
</div>
<?php

//Table

$columns = [
    ['key' => 'title', 'label' => Lang::t('_NAME', 'standard'), 'sortable' => true],
    //array('key' => 'label', 'label' => Lang::t('_TAG'), 'sortable' => true, 'editor' => 'YAHOO.courseCellEditor()'),
    ['key' => 'start_date', 'label' => Lang::t('_DATE_BEGIN'), 'sortable' => true/*, 'className' => 'img-cell'*/],
    ['key' => 'end_date', 'label' => Lang::t('_DATE_END'), 'sortable' => true/*, 'className' => 'img-cell'*/],
];

if ($permissions['mod']) {
    $icon = Tangerine365\lib\Get::icon('pencil', Lang::t('_MOD', 'standard'));
    $columns[] = ['key' => 'mod', 'label' => $icon, 'formatter' => 'doceboModify', 'className' => 'img-cell'];
}
if ($permissions['del']) {
    $icon = Tangerine365\lib\Get::icon('trash-2', Lang::t('_DEL', 'standard'));
    $columns[] = ['key' => 'del', 'label' => $icon, 'formatter' => 'doceboDelete', 'className' => 'img-cell'];
}

$params = [
    'id' => 'timeperiods',
    'ajaxUrl' => 'ajax.adm_server.php?r=alms/timeperiods/gettimeperiodslist',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'title',
    'dir' => 'asc',
    'columns' => $columns,
    'fields' => ['id', 'title', 'label', 'start_date', 'end_date', 'mod', 'del'],
    'show' => 'table',
    'generateRequest' => 'YAHOO.TimePeriods.requestBuilder',
    'delDisplayField' => 'title',
];

if ($permissions['add']) {
    $rel_actions = [
        '<a id="add_over" class="ico-action subs_add" href="ajax.adm_server.php?r=alms/timeperiods/add"><i data-lucide="plus" aria-hidden="true"></i><span>' . Lang::t('_ADD', 'standard') . '</span></a>',
        '<a id="add_bott" class="ico-action subs_add" href="ajax.adm_server.php?r=alms/timeperiods/add"><i data-lucide="plus" aria-hidden="true"></i><span>' . Lang::t('_ADD', 'standard') . '</span></a>',
    ];
    $params['rel_actions'] = $rel_actions;
}

$this->widget('table', $params);
?>
</div>
<script type="text/javascript">
YAHOO.namespace("TimePeriods");

YAHOO.TimePeriods.filter = {
	text: ""
}

YAHOO.TimePeriods.requestBuilder = function(oState, oSelf) {
	var sort, dir, startIndex, results;
	oState = oState || {pagination: null, sortedBy: null};
	startIndex = (oState.pagination) ? oState.pagination.recordOffset : 0;
	results = (oState.pagination) ? oState.pagination.rowsPerPage : null;
	sort = (oState.sortedBy) ? oState.sortedBy.key : oSelf.getColumnSet().keys[0].getKey();
	dir = (oState.sortedBy && oState.sortedBy.dir === YAHOO.widget.DataTable.CLASS_DESC) ? "desc" : "asc";
	var filter_text = YAHOO.TimePeriods.filter.text;

	return "&results=" + results +
				"&startIndex=" + startIndex +
				"&sort=" + sort +
				"&dir=" + dir +
				(filter_text != "" ? "&filter_text="+filter_text : "");
}

YAHOO.util.Event.onDOMReady(function() {
	var D = YAHOO.util.Dom, E = YAHOO.util.Event;

	YAHOO.util.Event.addListener(["add_over", "add_bott"], "click", function(e) {
		CreateDialog("periodstable_createDialog", {
			modal: true,
			close: true,
			visible: false,
			fixedcenter: true,
			constraintoviewport: true,
			draggable: true,
			hideaftersubmit: false,
			isDynamic: true,
			ajaxUrl: this.href,
			callback: function() {
				this.destroy();
				DataTable_timeperiods.refresh();
			}
		}).call(this, e);
	});

	//filter behaviour events
	E.addListener('filter_text', "keypress", function(e) {
		switch (E.getCharCode(e)) {
			case 13: {
				E.preventDefault(e);
				YAHOO.TimePeriods.filter.text = this.value;
				DataTable_timeperiods.refresh();
			} break;
		}
	});

	E.addListener("filter_set", "click", function(e) {
		E.preventDefault(e);
		YAHOO.TimePeriods.filter.text = D.get("filter_text").value;
		DataTable_timeperiods.refresh();
	});

	E.addListener("filter_reset", "click", function(e) {
		E.preventDefault(e);
		D.get("filter_text").value = "";
		YAHOO.TimePeriods.filter.text = "";
		DataTable_timeperiods.refresh();
	});
})
</script>