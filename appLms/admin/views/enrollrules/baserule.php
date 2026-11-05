<?php
echo getTitleArea([
    'index.php?r=alms/enrollrules/show' => Lang::t('_ENROLLRULES', 'enrollrules'),
    Lang::t('_MANAGE', 'enrollrules') . ': ' . $rule->title,
]);
?>
<div class="std_block">
<?php if (!$rule->rule_active) { ?>
<p class="er-off" style="padding:10px 14px;border:1px solid #f5c2c0;background:#fef3f2;color:#912018;border-radius:8px;margin:0 0 14px"><?php echo Lang::t('_ER_RULE_OFF', 'enrollrules', [], false, 'This rule is switched off. It enrols nobody, and Apply rule does nothing, until you switch it on in the list of rules.'); ?></p>
<?php } ?>
<script type="text/javascript">
var coursecheckbox = function(elLiner, oRecord, oColumn, oData) {
	var id_entity = oRecord.getData("id_entity");
	try{
		var txt = '<input type="checkbox" id="entity_course'+id_entity+'_'+oColumn.key+'" name="entity_course['+id_entity+']['+oColumn.key+']" value="1"';
		if(oData == 1) txt = txt+' checked="checked"';
		txt = txt+' />';
		elLiner.innerHTML = txt;
	}catch(e) {}
}
</script>
<?php
echo Form::openForm('entity_course_rule', 'index.php?r=alms/enrollrules/savebaserule&amp;id_rule=' . $id_rule);
$this->widget('table', [
    'id' => 'showrule',
    'ajaxUrl' => 'ajax.adm_server.php?r=alms/enrollrules/getbaserule&id_rule=' . $id_rule,
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => false,
    'dir' => 'asc',
    'columns' => $columns,
    'fields' => $keys,
    'show' => 'table',
    'rel_actions' => [
        '<a id="rule_course_over" class="ico-wt-sprite subs_add" href="index.php?r=alms/enrollrules/addcourses&amp;id_rule=' . $id_rule . '&amp;load=1"><span>' . Lang::t('_COURSES') . '</span></a>'
        . '<a id="rule_apply_over" class="ico-wt-sprite subs_mod" href="index.php?r=alms/enrollrules/applyrule&amp;id_rule=' . $id_rule . '"><span>' . Lang::t('_APPLY_RULE', 'enrollrules') . '</span></a>',

        '<a id="rule_course_below" class="ico-wt-sprite subs_add" href="index.php?r=alms/enrollrules/addcourses&amp;id_rule=' . $id_rule . '&amp;load=1"><span>' . Lang::t('_COURSES') . '</span></a>',
    ],
]);
$this->widget('dialog', [
        'width' => '300px',
        'id' => 'apply_rules_dialog',
        'header' => 'Enroll All Existing Users',
        'body' => Lang::t('_AREYOUSURE', 'kb') . '<form method="POST" id="enrollrules_apply_dialog_form" action="ajax.adm_server.php?r=alms/enrollrules/applyrule&id_rule=' . $id_rule . '"></form>',
        'callback' => 'function (o){
							this.destroy();
					}',
        'callEvents' => [
            ['caller' => 'rule_apply_over', 'event' => 'click'],
        ],
]);

echo Form::openButtonSpace()
    . Form::getButton('save', 'save', Lang::t('_SAVE', 'enrollrule'))
    . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'enrollrule'), 'forma-button forma-button-v1')
    . Form::closeButtonSpace()
    . Form::closeForm();
?>
</div>