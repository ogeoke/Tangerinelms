<?php Tangerine365\lib\Get::title(Lang::t('_ENROLLRULES', 'enrollrules')); ?>
<div class="std_block">
<script type="text/javascript">
var RulesActiveFormatter = function(elLiner, oRecord, oColumn, oData) {
	var id = 'rule_change_' + oRecord.getData("id_rule");
	var isActive = (oData.indexOf('1') !== -1);
	var iconName = isActive ? 'toggle-right' : 'toggle-left';
	var colorClass = isActive ? 'text-primary' : 'text-muted';
	var tooltip = isActive 
		? '<?php echo Lang::t('_DEACTIVATE', 'enrollrules'); ?>' 
		: '<?php echo Lang::t('_ACTIVATE', 'enrollrules'); ?>';

	elLiner.innerHTML = '<a id="' + id + '" href="ajax.adm_server.php?r=alms/enrollrules/activate&id_rule=' 
		+ oRecord.getData("id_rule") + '" '
		+ 'title="' + tooltip + '">'
		+ '<i data-lucide="' + iconName + '" class="' + colorClass + '"></i></a>';
};

function change_rules_status(e) {
	YAHOO.util.Event.preventDefault(e);
	YAHOO.util.Connect.asyncRequest("POST", this.href, {
		success:function(o) {
			var icon = o.argument[0].querySelector('i');
			if (icon.getAttribute('data-lucide') === 'toggle-left') {
				icon.setAttribute('data-lucide', 'toggle-right');
				icon.classList.remove('text-muted');
				icon.classList.add('text-primary');
			} else {
				icon.setAttribute('data-lucide', 'toggle-left');
				icon.classList.remove('text-primary');
				icon.classList.add('text-muted');
			}
			lucide.createIcons({root: icon.parentElement});
		},
		failure:function(o) {},
		argument: [this]
	});
}

function mod_rule(e) {
	YAHOO.util.Event.preventDefault(e);
	CreateDialog("user_rules_mod", {
		modal: true,
		close: true,
		visible: false,
		fixedcenter: true,
		constraintoviewport: true,
		draggable: true,
		hideaftersubmit: false,
		isDynamic: true,
		ajaxUrl: this.href,
		confirmOnly: false,
		directSubmit: false,
		callback: function() {
			this.destroy();
			DataTable_enrollrules.refresh();
		}
	}).call(this, e);
}
</script>
<?php
$this->widget('table', [
    'id' => 'enrollrules',
    'ajaxUrl' => 'ajax.adm_server.php?r=alms/enrollrules/get',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'title',
    'dir' => 'asc',
    'columns' => [
        ['key' => 'lang_code', 'label' => Lang::t('_LANGUAGE', 'enrollrules'), 'sortable' => true, 'className' => 'img-cell'],
        ['key' => 'title', 'label' => Lang::t('_TITLE', 'enrollrules'), 'sortable' => true],
        ['key' => 'rule_type_text', 'label' => Lang::t('_TYPE', 'enrollrules')],
        ['key' => 'rule_active', 'label' => '<span><i data-lucide="toggle-right" title="' . Lang::t('_ACTIVE', 'enrollrules') . '"></i></span>', 'formatter' => 'RulesActiveFormatter', 'className' => 'img-cell'],
        ['key' => 'mod_elem', 'label' => '<span><i data-lucide="settings" title="' . Lang::t('_MANAGE', 'enrollrules') . '"></i></span>', 'className' => 'img-cell'],
        ['key' => 'mod', 'label' => '<span><i data-lucide="pencil" title="' . Lang::t('_MOD', 'enrollrules') . '"></i></span>', 'className' => 'img-cell'],
        ['key' => 'del', 'label' => '<span><i data-lucide="trash-2" title="' . Lang::t('_DEL', 'enrollrules') . '"></i></span>', 'formatter' => 'doceboDelete', 'className' => 'img-cell'],
    ],
    'fields' => ['id_rule', 'title', 'lang_code', 'rule_type', 'rule_type_text', 'creation_date', 'rule_active', 'mod_elem', 'mod', 'del'],
    'show' => 'table',
    'delDisplayField' => 'title',
    'events' => [
        'beforeRenderEvent' => 'function() {
			var rlist = YAHOO.util.Selector.query("a[id^=rule_change_]");
			for (var i=0; i<rlist.length; i++) YAHOO.util.Event.purgeElement(rlist[i]);

			var mlist = YAHOO.util.Selector.query("a[id^=mod_rules_]");
			for (var i=0; i<mlist.length; i++) YAHOO.util.Event.purgeElement(mlist[i]);
		}',
        'postRenderEvent' => 'function() {
			var rlist = YAHOO.util.Selector.query("a[id^=rule_change_]");
			YAHOO.util.Event.addListener(rlist, "click", change_rules_status);

			var mlist = YAHOO.util.Selector.query("a[id^=mod_rules_]");
			YAHOO.util.Event.addListener(mlist, "click", mod_rule);
		}',
    ],
    'rel_actions' => [
        '<a id="enrollrules_add_over" href="index.php?r=alms/enrollrules/add"><i data-lucide="file-plus-2" class="me-5"></i><span>' . Lang::t('_ADD', 'enrollrules') . '</span></a>'
        . '<a href="index.php?r=alms/enrollrules/showlog"><i data-lucide="file-text" class="me-5"></i><span>' . Lang::t('_SHOW_LOGS', 'enrollrules') . '</span></a>'
        . '<a href="index.php?r=alms/enrollrules/approvals"><i data-lucide="check-circle-2" class="me-5"></i><span>' . Lang::t('_ER_APPROVALS', 'enrollrules', [], false, 'Approvals') . '</span></a>',
        '<a id="enrollrules_add_below" href="index.php?r=alms/enrollrules/add"><i data-lucide="file-plus-2" class="me-5"></i><span>' . Lang::t('_ADD', 'enrollrules') . '</span></a>'
        . '<a href="index.php?r=alms/enrollrules/showlog"><i data-lucide="file-text" class="me-5"></i><span>' . Lang::t('_SHOW_LOGS', 'enrollrules') . '</span></a>'
        . '<a href="index.php?r=alms/enrollrules/approvals"><i data-lucide="check-circle-2" class="me-5"></i><span>' . Lang::t('_ER_APPROVALS', 'enrollrules', [], false, 'Approvals') . '</span></a>',
    ],
]);

$this->widget('dialog', [
    'id' => 'add_rules_dialog',
    'dynamicContent' => true,
    'ajaxUrl' => '"ajax.adm_server.php?r=alms/enrollrules/add"',
    'dynamicAjaxUrl' => true,
    'callback' => 'function() {
		this.destroy();
		DataTable_enrollrules.refresh();
	}',
    'callEvents' => [
        ['caller' => 'enrollrules_add_over', 'event' => 'click'],
        ['caller' => 'enrollrules_add_below', 'event' => 'click'],
    ],
]);
?>
</div>
