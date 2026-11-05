<?php
echo getTitleArea([
    'index.php?r=alms/enrollrules/show' => Lang::t('_ENROLLRULES', 'enrollrules'),
    Lang::t('_MANAGE', 'enrollrules') . ': ' . $rule->title,
]);

$er = static function (string $key, string $english): string {
    return Lang::t($key, 'enrollrules', [], false, $english);
};
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$courseNames = [];
foreach ($courses as $idc => $name) {
    $courseNames[] = ['id' => (int) $idc, 'name' => (string) $name];
}
?>
<div class="std_block er-screen">
<style>
.er-screen { --er-g: var(--color-primary, #43672b); --er-line: var(--theme-border, #e5e7eb); --er-soft: color-mix(in srgb, var(--er-g) 12%, var(--theme-surface, #fff)); }
.er-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 0 0 16px; }
.er-bar a { text-decoration: none; }
.er-box { border: 1px solid var(--er-line); border-radius: 12px; background: var(--theme-surface, #fff); overflow: hidden; margin: 0 0 14px; }
.er-table { width: 100%; border-collapse: collapse; margin: 0; }
.er-table th { text-align: left; font-weight: 600; font-size: 14px; padding: 14px 20px; background: var(--theme-surface-muted, #f3f4f6); border-bottom: 1px solid var(--er-line); color: var(--theme-text, #323338); }
.er-table td { padding: 14px 20px; border-top: 1px solid var(--er-line); vertical-align: middle; font-size: 14px; }
.er-table tbody tr:first-child td { border-top: 0; }
.er-table .er-c1 { width: 24%; }
.er-table .er-c3 { width: 170px; text-align: right; white-space: nowrap; }
.er-name { font-weight: 600; font-size: 14px; }
.er-count { display: block; font-size: 12px; color: var(--theme-text-muted, #6b7280); font-weight: 400; margin-top: 2px; }
.er-pickrow td { background: var(--theme-surface-muted, #f8f9fb); }
.er-tags { display: flex; flex-wrap: wrap; gap: 6px; }
.er-tag { display: inline-flex; align-items: center; gap: 2px; background: var(--er-soft); color: var(--theme-text, #323338); border-radius: 999px; padding: 3px 4px 3px 12px; font-size: 13px; }
.er-tag button { border: 0; background: transparent; cursor: pointer; font-size: 16px; line-height: 1; padding: 0 6px; color: inherit; min-height: 0; }
.er-tag button:hover { color: #b42318; }
.er-none, .er-empty { margin: 0; font-size: 13px; color: var(--theme-text-muted, #6b7280); }
.er-empty { padding: 16px 20px; }
.er-add { border: 1px solid var(--er-g); color: var(--er-g); background: transparent; border-radius: 8px; padding: 6px 14px; font-size: 13px; cursor: pointer; }
.er-add:hover { background: var(--er-soft); }
.er-pick { max-width: 720px; }
.er-pick input[type=search] { width: 100%; box-sizing: border-box; }
.er-list { max-height: 220px; overflow: auto; border: 1px solid var(--er-line); border-radius: 8px; margin: 8px 0; }
.er-item { display: flex; align-items: center; gap: 10px; padding: 8px 12px; border-bottom: 1px solid var(--er-line); font-size: 13px; cursor: pointer; margin: 0; font-weight: 400; }
.er-item:last-child { border-bottom: 0; }
.er-item:hover { background: var(--er-soft); }
.er-item input { margin: 0; }
@media (max-width: 767px) {
  .er-table, .er-table tbody, .er-table tr, .er-table td { display: block; width: 100%; box-sizing: border-box; }
  .er-table thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
  .er-table .er-c1, .er-table .er-c3 { width: 100%; text-align: left; }
  .er-table td { border-top: 0; padding: 8px 16px; }
  .er-table tr.er-datarow { border-top: 1px solid var(--er-line); padding: 6px 0; }
  .er-table tbody tr.er-datarow:first-child { border-top: 0; }
}
.er-foot { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 12px; color: var(--theme-text-muted, #6b7280); }
</style>
<?php
echo Form::openForm('entity_course_rule', 'index.php?r=alms/enrollrules/saverule&amp;id_rule=' . $id_rule);
?>
<?php if (!$rule->rule_active) { ?>
<p class="er-off" style="padding:10px 14px;border:1px solid #f5c2c0;background:#fef3f2;color:#912018;border-radius:8px;margin:0 0 14px"><?php echo $er('_ER_RULE_OFF', 'This rule is switched off. It enrols nobody, and Apply rule does nothing, until you switch it on in the list of rules.'); ?></p>
<?php } ?>
<div class="er-bar">
<?php if ($tab != 'base') { ?>
    <a id="rule_entity_over" class="ico-wt-sprite subs_add" href="index.php?r=adm/userselector/show&amp;id=<?php echo (int) $id_rule; ?>&amp;instance=rule&amp;load=1&amp;tab_filters[]=<?php echo urlencode($tab); ?>"><span><?php echo $rule->rule_type_text; ?></span></a>
<?php } ?>
    <a id="rule_course_over" class="ico-wt-sprite subs_add" href="index.php?r=alms/enrollrules/addcourses&amp;id_rule=<?php echo (int) $id_rule; ?>&amp;load=1"><span><?php echo Lang::t('_COURSES', 'standard'); ?></span></a>
    <a id="rule_apply_over" class="ico-wt-sprite subs_mod" href="index.php?r=alms/enrollrules/applyrule&amp;id_rule=<?php echo (int) $id_rule; ?>"><span><?php echo Lang::t('_APPLY_RULE', 'enrollrules'); ?></span></a>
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
<script type="text/javascript">
(function () {
    var courses = <?php echo json_encode($courseNames, $jsonFlags); ?>;
    var rows = <?php echo json_encode($rows, $jsonFlags); ?>;
    var words = <?php echo json_encode([
        'head1' => (string) $rule->rule_type_text,
        'head2' => Lang::t('_COURSES', 'standard'),
        'add' => $er('_ER_ADD_COURSES', 'Add courses'),
        'courses' => $er('_ER_COURSES_COUNT', '{n} courses'),
        'none' => $er('_ER_NO_COURSE', 'No course yet. Nobody in this row gets anything from this rule.'),
        'search' => $er('_ER_SEARCH', 'Search courses'),
        'nomatch' => $er('_ER_NO_MATCH', 'No course matches.'),
        'selected' => $er('_ER_SELECTED', '{n} selected of {total}'),
        'done' => $er('_ER_DONE', 'Done'),
        'remove' => $er('_ER_REMOVE', 'Remove'),
        'empty' => $er('_ER_EMPTY', 'Nothing is chosen yet. Use the buttons above to add them.'),
        'nocourses' => $er('_ER_NO_RULE_COURSES', 'This rule has no course yet. Use the Courses button above to choose the courses of the rule first.'),
    ], $jsonFlags); ?>;
    var names = {};
    courses.forEach(function (c) { names[c.id] = c.name; });
    var open = -1;
    var query = '';
    var host = document.getElementById('er-rows');
    var inputs = document.getElementById('er-inputs');

    function esc(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function fill(text, vars) {
        Object.keys(vars).forEach(function (k) { text = text.replace('{' + k + '}', vars[k]); });
        return text;
    }
    function draw() {
        var html = '';
        if (!rows.length) {
            html = '<p class="er-empty">' + esc(words.empty) + '</p>';
        } else {
            if (!courses.length) { html += '<p class="er-empty">' + esc(words.nocourses) + '</p>'; }
            html += '<div class="er-box"><table class="er-table"><thead><tr><th class="er-c1">' + esc(words.head1) + '</th><th>' + esc(words.head2) + '</th><th class="er-c3"></th></tr></thead><tbody>';
            rows.forEach(function (row, i) {
                html += '<tr class="er-datarow"><td class="er-c1"><span class="er-name">' + esc(row.name) + '</span><span class="er-count">' + esc(fill(words.courses, { n: row.courses.length })) + '</span></td><td>';
                if (row.courses.length) {
                    html += '<div class="er-tags">' + row.courses.map(function (id) {
                        return '<span class="er-tag">' + esc(names[id] || id) + '<button type="button" data-rm="' + i + '_' + id + '" aria-label="' + esc(words.remove) + '">&times;</button></span>';
                    }).join('') + '</div>';
                } else {
                    html += '<p class="er-none">' + esc(words.none) + '</p>';
                }
                html += '</td><td class="er-c3"><button type="button" class="er-add" data-open="' + i + '">+ ' + esc(words.add) + '</button></td></tr>';
                if (open === i) {
                    html += '<tr class="er-pickrow"><td colspan="3"><div class="er-pick"><input type="search" id="er-q" placeholder="' + esc(words.search) + '" value="' + esc(query) + '"><div class="er-list" id="er-list">';
                    var shown = 0;
                    courses.forEach(function (c) {
                        if (query && c.name.toLowerCase().indexOf(query.toLowerCase()) < 0) { return; }
                        shown++;
                        html += '<label class="er-item"><input type="checkbox" data-tg="' + i + '_' + c.id + '"' + (row.courses.indexOf(c.id) > -1 ? ' checked="checked"' : '') + '> ' + esc(c.name) + '</label>';
                    });
                    if (!shown) { html += '<div class="er-item">' + esc(words.nomatch) + '</div>'; }
                    html += '</div><div class="er-foot"><span>' + esc(fill(words.selected, { n: row.courses.length, total: courses.length })) + '</span><button type="button" class="er-add" data-done="1">' + esc(words.done) + '</button></div></div></td></tr>';
                }
            });
            html += '</tbody></table></div>';
        }
        host.innerHTML = html;
        var h = '';
        rows.forEach(function (row) {
            h += '<input type="hidden" name="entity_present[' + esc(row.id) + ']" value="1">';
            row.courses.forEach(function (id) {
                h += '<input type="hidden" name="entity_course[' + esc(row.id) + '][course_' + id + ']" value="1">';
            });
        });
        inputs.innerHTML = h;
        var q = document.getElementById('er-q');
        if (q) {
            q.addEventListener('input', function () {
                var pos = q.selectionStart;
                query = q.value;
                draw();
                var n = document.getElementById('er-q');
                n.focus();
                n.setSelectionRange(pos, pos);
            });
            q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
        }
    }
    host.addEventListener('click', function (e) {
        var t = e.target.closest('[data-open],[data-rm],[data-done],[data-tg]');
        if (!t) { return; }
        if (t.getAttribute('data-open') !== null) {
            var i = parseInt(t.getAttribute('data-open'), 10);
            open = open === i ? -1 : i;
            query = '';
            draw();
        } else if (t.getAttribute('data-rm')) {
            var p = t.getAttribute('data-rm').split('_');
            var r = rows[parseInt(p[0], 10)];
            r.courses = r.courses.filter(function (x) { return x !== parseInt(p[1], 10); });
            draw();
        } else if (t.getAttribute('data-done')) {
            open = -1;
            query = '';
            draw();
        } else if (t.getAttribute('data-tg')) {
            var d = t.getAttribute('data-tg').split('_');
            var row = rows[parseInt(d[0], 10)];
            var id = parseInt(d[1], 10);
            var k = row.courses.indexOf(id);
            if (k > -1) { row.courses.splice(k, 1); } else { row.courses.push(id); }
            var list = document.getElementById('er-list');
            var top = list ? list.scrollTop : 0;
            draw();
            list = document.getElementById('er-list');
            if (list) { list.scrollTop = top; }
        }
    });
    draw();
})();
</script>
</div>
