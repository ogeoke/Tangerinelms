<?php
$er = isset($er) ? $er : static function (string $key, string $english): string {
    return Lang::t($key, 'enrollrules', [], false, $english);
};
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$courseNames = [];
foreach ($courses as $idc => $name) {
    $courseNames[] = ['id' => (int) $idc, 'name' => (string) $name];
}
?>
<script type="text/javascript">
(function () {
    var courses = <?php echo json_encode($courseNames, $jsonFlags); ?>;
    var rows = <?php echo json_encode($rows, $jsonFlags); ?>;
    var words = <?php echo json_encode([
        'head1' => (string) $headLabel,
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
                    html += '<tr class="er-pickrow"><td colspan="3"><div class="er-pick"><div class="er-search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg><input type="search" id="er-q" placeholder="' + esc(words.search) + '" aria-label="' + esc(words.search) + '" autocomplete="off" value="' + esc(query) + '"></div><div class="er-list" id="er-list">';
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
