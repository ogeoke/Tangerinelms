<?php
echo getTitleArea([
    'index.php?r=alms/enrollrules/show' => Lang::t('_ENROLLRULES', 'enrollrules'),
    Lang::t('_MANAGE', 'enrollrules') . ': ' . $rule->title,
]);

$er = static function (string $key, string $english): string {
    return Lang::t($key, 'enrollrules', [], false, $english);
};
$headLabel = Lang::t('_LANGUAGE', 'standard');
?>
<div class="std_block er-screen">
<?php include __DIR__ . '/_entitycourses_css.php'; ?>
<?php if (!$rule->rule_active) { ?>
<p class="er-off" style="padding:10px 14px;border:1px solid #f5c2c0;background:#fef3f2;color:#912018;border-radius:8px;margin:0 0 14px"><?php echo $er('_ER_RULE_OFF', 'This rule is switched off. It enrols nobody, and Apply rule does nothing, until you switch it on in the list of rules.'); ?></p>
<?php } ?>
<?php include __DIR__ . '/_approvalbox.php'; ?>
<?php
echo Form::openForm('entity_course_rule', 'index.php?r=alms/enrollrules/savebaserule&amp;id_rule=' . $id_rule);
?>
<div class="er-bar">
    <a id="rule_course_over" class="forma-button forma-button-v1" href="index.php?r=alms/enrollrules/addcourses&amp;id_rule=<?php echo (int) $id_rule; ?>&amp;load=1"><i data-lucide="book-open"></i><span><?php echo Lang::t('_COURSES'); ?></span></a>
    <a id="rule_apply_over" class="forma-button" href="index.php?r=alms/enrollrules/applyrule&amp;id_rule=<?php echo (int) $id_rule; ?>"><i data-lucide="play"></i><span><?php echo Lang::t('_APPLY_RULE', 'enrollrules'); ?></span></a>
</div>

<div id="er-rows"></div>
<div id="er-inputs"></div>
<?php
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
<?php include __DIR__ . '/_entitycourses_js.php'; ?>
</div>
