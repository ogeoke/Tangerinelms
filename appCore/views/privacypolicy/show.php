
<?php
$_add = !empty($permissions['add']) ? [[
    'label' => 'New policy',
    'url' => 'index.php?r=adm/privacypolicy/add',
    'icon' => '<i data-lucide="plus" aria-hidden="true"></i>',
]] : [];
echo getContentHeader(
    Lang::t('_PRIVACYPOLICIES', 'privacypolicies'),
    [['label' => Lang::t('_PRIVACYPOLICIES', 'privacypolicies')]],
    'Policies users must accept, and the org chart nodes each one applies to.',
    $_add
);
?>
<div class="box p-10 std_block">
<?php if (isset($_GET['res'])): ?>
    <?php $_ok = intval($_GET['res']) > 0; ?>
    <div class="alert alert-<?php echo $_ok ? 'success' : 'danger'; ?> alert-dismissible fade show" role="<?php echo $_ok ? 'status' : 'alert'; ?>">
        <?php echo $_ok ? Lang::t('_OPERATION_SUCCESSFUL', 'standard') : Lang::t('_OPERATION_FAILURE', 'standard'); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
<?php

if (isset($result_message)) {
    echo $result_message;
}

//--- SEARCH FILTER -------
echo Form::getInputGroup(
    Form::getInputTextfield('search_t', 'privacypolicies_filter_text', 'filter_text', $filter_text, '', 255, 'placeholder="Search policies" aria-label="Search policies"'),
    Form::getButton('privacypolicies_filter_set', 'filter_set', Lang::t('_SEARCH', 'standard'), 'search_b hidden')
    . Form::getButton('privacypolicies_filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'reset_b mb-0')
);

//--- TABLE -------

$columns = [
    ['key' => 'name', 'label' => Lang::t('_NAME', 'standard'), 'sortable' => true],
];
if ($permissions['mod']) {
    $columns[] = ['key' => 'assign', 'label' => '<i data-lucide="network" title="' . Lang::t('_ASSIGN_POLICY', 'privacypolicy') . '"></i>', 'formatter' => 'PrivacyPolicies.assignformatter', 'className' => 'img-cell'];
    $columns[] = ['key' => 'mod', 'label' => '<i data-lucide="pencil" title="' . Lang::t('_MOD', 'standard') . '"></i>', 'className' => 'img-cell'];
}
if ($permissions['del']) {
    $columns[] = ['key' => 'del', 'label' => '<i data-lucide="trash-2" title="' . Lang::t('_DEL', 'standard') . '"></i>', 'formatter' => 'doceboDelete', 'className' => 'img-cell'];
}

$this->widget('table', [
    'id' => 'policies_table',
    'ajaxUrl' => 'ajax.adm_server.php?r=adm/privacypolicy/gettabledata',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'name',
    'dir' => 'asc',
    'columns' => $columns,
    'fields' => ['id', 'name', 'is_assigned', 'mod', 'del'],
    'generateRequest' => 'PrivacyPolicies.requestBuilder',
    'delDisplayField' => 'name',
    'events' => [
        'beforeRenderEvent' => 'PrivacyPolicies.beforeRenderEvent',
        'postRenderEvent' => 'PrivacyPolicies.postRenderEvent',
    ],
]);

$this->widget('tree', [
    'id' => 'assign_orgchart_tree',
    'ajaxUrl' => 'ajax.adm_server.php?r=adm/usermanagement/gettreedata_create',
    'treeClass' => 'DialogOrgFolderTree',
    'languages' => [
        '_ROOT' => Tangerine365\lib\Get::sett('title_organigram_chart', Lang::t('_ORG_CHART', 'organization_chart')),
    ],
    'initialSelectedNode' => 0,
    'show' => 'tree',
    'useCheckboxes' => 'true',
    'initialSelectorData' => [],
    'setSelectedNodeOnServer' => false,
    'hiddenSelection' => 'assign_orgchart_hidden_selection',
    'runtime' => true,
]);

?>
</div>
<script type="text/javascript">

var DialogOrgFolderTree = function(id, oConfig) {
	DialogOrgFolderTree.superclass.constructor.call(this, id, oConfig);
};

YAHOO.lang.extend(DialogOrgFolderTree, FolderTree, {
	_nodeClickEvent: {
		eventFunction: function(o) { },
		eventScope: this
	},
	toString: function() {return "DialogOrgFolderTree '"+this.id+"'";}
});



var PrivacyPolicies = {
	filterText: "",
	oLangs: new LanguageManager(),

	init: function(oConfig) {
		this.filterText = oConfig.filterText;
		this.oLangs.set(oConfig.langs || {});
	},

	requestBuilder: function (oState, oSelf) {
		var sort, dir, startIndex, results;
		oState = oState || {pagination: null, sortedBy: null};
		startIndex = (oState.pagination) ? oState.pagination.recordOffset : 0;
		results = (oState.pagination) ? oState.pagination.rowsPerPage : null;
		sort = (oState.sortedBy) ? oState.sortedBy.key : oSelf.getColumnSet().keys[0].getKey();
		dir = (oState.sortedBy && oState.sortedBy.dir === YAHOO.widget.DataTable.CLASS_DESC) ? "desc" : "asc";
		return "&results=" + results +
				"&startIndex=" + startIndex +
				"&sort=" + sort +
				"&dir=" + dir+
				"&filter=" + encodeURIComponent(PrivacyPolicies.filterText);
	},

	setFilter: function() {
		PrivacyPolicies.filterText = document.getElementById("privacypolicies_filter_text").value;
		DataTable_policies_table.refresh();
	},

	resetFilter: function() {
		document.getElementById("privacypolicies_filter_text").value = "";
		PrivacyPolicies.filterText = "";
		DataTable_policies_table.refresh();
	},

	assignformatter: function(elLiner, oRecord, oColumn, oData) {
		var id = oRecord.getData("id");
		var url = 'ajax.adm_server.php?r=adm/privacypolicy/assign&id=' + id;
		var str = PrivacyPolicies.oLangs.get('_ASSIGN');
		var style = !oRecord.getData("is_assigned") ? 'subs_notice' : 'subs_elem'; var icon = !oRecord.getData("is_assigned") ? 'triangle-alert' : 'list';
		elLiner.innerHTML = '<a href="' + url + '" title="' + str
			+ '" class="ico-only ' + style + '" id="assign_orgchart_' + id + '"><i data-lucide="' + icon + '" aria-hidden="true"></i><span class="ico-label">'
			+ str + '</span></a>';
	},

	beforeRenderEvent: function() {
		var elList = YAHOO.util.Selector.query('a[id^=assign_orgchart_]');
		YAHOO.util.Event.purgeElement(elList);
	},

	postRenderEvent: function() {
		var elList = YAHOO.util.Selector.query('a[id^=assign_orgchart_]');
		YAHOO.util.Event.addListener(elList, "click", function(e) {
			var oDt = DataTable_policies_table;
			var oRecord = oDt.getRecord(this);
			CreateDialog("assign_orgchart_dialog", {
				//width: "700px",
				modal: true,
				close: true,
				visible: false,
				fixedcenter: false,
				constraintoviewport: false,
				draggable: true,
				hideaftersubmit: false,
				isDynamic: true,
				ajaxUrl: this.href,
				renderEvent: function(o) {
					var oScope = this;
					YAHOO.util.Event.onAvailable("assign_orgchart_tree", function() {
						var selection = o.selection || [], disabled = o.disabled || [];
						var elSel = YAHOO.util.Dom.get("assign_orgchart_hidden_selection");
						selection = elSel.value.split(",");
						disabled = YAHOO.util.Dom.get("already_assigned").value.split(",");
						YAHOO.runtimeWidgets["assign_orgchart_tree"]({
							initialSelectedNode: 0,
							initialSelectorData: selection,
							disabledNodes: disabled
						});
					});
					YAHOO.util.Event.onAvailable("assign_orgchart_container", function() {
						this.style.minWidth = "700px";
						oScope.center();
					});
				},
				beforeSubmitEvent: function() {
					var elSel = YAHOO.util.Dom.get("assign_orgchart_hidden_selection");
					if (elSel) elSel.value = TreeView_assign_orgchart_tree.oSelector.toString();
				},
				destroyEvent: function() {
					//free memory, DOM and resources
					TreeView_assign_orgchart_tree.destroy();
					TreeView_assign_orgchart_tree = null;
				},
				callback: function(o) {
					this.destroy();
					oDt.refresh();
				}
			}).call(this, e);
		});
	}
};

PrivacyPolicies.init({
	filterText: <?php echo json_encode((string) $filter_text); ?>,
	langs: {
		_ASSIGN: "<?php echo Lang::t('_ASSIGN_POLICY', 'privacypolicy'); ?>"
	}
});

(function () {
	var input = document.getElementById("privacypolicies_filter_text");
	input.addEventListener("keydown", function (e) {
		if (e.key === "Enter") { e.preventDefault(); PrivacyPolicies.setFilter(); }
	});
	document.getElementById("privacypolicies_filter_set").addEventListener("click", function (e) { e.preventDefault(); PrivacyPolicies.setFilter(); });
	document.getElementById("privacypolicies_filter_reset").addEventListener("click", function (e) { e.preventDefault(); PrivacyPolicies.resetFilter(); });
})();
</script>
