<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/*
 * The look of the "columns" step of the report builder: the time period in one row, the columns in groups with a search box, what is chosen on the
 * right (with a small preview of the table), and a bar with the buttons at the foot. It only reshapes the form that the report class made; every field
 * keeps its name, so what is saved is what was saved before. Without the script the form is still the plain one.
 */

/** a text of the page: the language's own when it has one, the English given here when it has none (the LMS answers a missing key with the key made readable) */
function report_design_text($lang, string $key, string $english): string
{
    $text = (string) $lang->def($key);
    $readable = strtolower(str_replace('_', ' ', trim($key, '_')));
    if ($text === '' || $text === $key || strtolower($text) === $readable) {
        return $english;
    }

    return $text;
}

/** the style and the script of the new look, to put after the form of the columns step */
function report_columns_design($lang): string
{
    $texts = [
        'columns' => report_design_text($lang, '_REPORT_COLUMNS_CARD', 'Report columns'),
        'find' => report_design_text($lang, '_REPORT_FIND_COLUMN', 'Find a column'),
        'selectedCount' => report_design_text($lang, '_REPORT_N_SELECTED', '{n} selected'),
        'selectedTitle' => report_design_text($lang, '_REPORT_SELECTED_COLUMNS', 'Selected columns'),
        'one' => report_design_text($lang, '_REPORT_ONE_COLUMN', '{n} column'),
        'many' => report_design_text($lang, '_REPORT_N_COLUMNS', '{n} columns'),
        'oneSelected' => report_design_text($lang, '_REPORT_ONE_COLUMN_SELECTED', '{n} column selected'),
        'manySelected' => report_design_text($lang, '_REPORT_N_COLUMNS_SELECTED', '{n} columns selected'),
        'info' => report_design_text($lang, '_REPORT_COLUMNS_WILL_APPEAR', 'These columns will appear in your report.'),
        'none' => report_design_text($lang, '_REPORT_NO_COLUMNS_YET', 'No column is selected yet. Tick the ones you need.'),
        'preview' => report_design_text($lang, '_REPORT_COLUMN_PREVIEW', 'Column preview'),
        'startDate' => report_design_text($lang, '_REPORT_START_DATE', 'Start date'),
        'endDate' => report_design_text($lang, '_REPORT_END_DATE', 'End date'),
        'remove' => report_design_text($lang, '_REPORT_REMOVE_COLUMN', 'Remove'),
    ];
    $json = json_encode($texts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

    return <<<HTML
<style>
.rc {
  --rc-line: color-mix(in srgb, var(--color-primary) 14%, #ffffff);
  --rc-soft: color-mix(in srgb, var(--color-primary) 8%, #ffffff);
  --rc-muted: var(--bs-secondary-color, #5f6b66);
  color: #1f2a24;
}
.rc * {
  box-sizing: border-box;
}
.rc-back {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin: 0 0 6px;
  color: var(--color-primary);
  text-decoration: none;
  font-size: 16px;
}
.rc-title {
  margin: 0;
  font-size: 34px;
  font-weight: 700;
  line-height: 1.15;
}
.rc-sub {
  margin: 4px 0 18px;
  font-size: 20px;
  color: var(--rc-muted);
}
.rc-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 380px;
  gap: 20px;
  align-items: start;
}
.rc-left {
  display: grid;
  gap: 20px;
  min-width: 0;
}
.rc-card {
  padding: 18px 22px;
  border: 1px solid var(--rc-line);
  border-radius: 12px;
  background: #fff;
}
.rc-card h2 {
  margin: 0;
  padding: 0;
  border: 0;
  background: transparent;
  font-size: 24px;
  font-weight: 700;
  color: #1f2a24;
}
.rc-card-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  flex-wrap: wrap;
  padding-bottom: 12px;
  margin-bottom: 12px;
  border-bottom: 1px solid var(--rc-line);
}
.rc-head-left {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}
.rc-pill {
  display: inline-block;
  padding: 3px 12px;
  border-radius: 999px;
  background: var(--rc-soft);
  color: var(--color-primary);
  font-size: 14px;
  font-weight: 600;
}
.rc-search {
  position: relative;
  margin: 0;
  width: 280px;
  max-width: 100%;
}
.rc-search svg {
  position: absolute;
  right: 12px;
  left: auto;
  top: 10px;
  width: 18px;
  height: 18px;
  color: var(--rc-muted);
}
.rc-search input {
  width: 100%;
  height: 38px;
  padding: 0 38px 0 12px !important;
  border: 1px solid var(--rc-line);
  border-radius: 8px;
  background: #fff;
  font-size: 15px;
}
/* the time period: the fields in a row, wrapping when there is no room for three */
.rc #timebelt_box {
  margin: 0;
  padding: 0;
  border: 0;
  background: transparent;
}
.rc #timebelt_box .fc_header, .rc .rc-cols .fc_header {
  display: none;
}
.rc #timebelt_box .fc_sec_header {
  display: none;
}
.rc #timebelt_box .fc_body_filter {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 16px;
  padding: 0;
  border: 0;
  background: transparent;
}
.rc #timebelt_box fieldset, .rc #timebelt_box .fieldset-content {
  display: contents;
  border: 0;
  padding: 0;
  margin: 0;
}
.rc #timebelt_box legend {
  display: none;
}
.rc #timebelt_box .form_line_l {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  min-width: 0;
  margin: 0;
  padding: 0;
  float: none;
  width: auto;
}
.rc #timebelt_box label {
  display: block;
  margin: 0;
  font-size: 15px;
  font-weight: 600;
}
.rc #timebelt_box select, .rc #timebelt_box input[type=date] {
  width: 100%;
  margin: 0;
  height: 42px;
  padding: 0 12px;
  border: 1px solid var(--rc-line);
  border-radius: 8px;
  background: #fff;
  font-size: 15px;
}
.rc #timebelt_box p {
  margin: 0;
}
/* the columns: groups with a title and a grid of boxes */
.rc .rc-cols {
  margin: 0;
  padding: 0;
  border: 0;
  background: transparent;
}
.rc .rc-cols .fc_body_filter {
  padding: 0;
  border: 0;
  background: transparent;
}
.rc .rc-cols fieldset {
  margin: 0 0 6px;
  padding: 0 0 12px;
  border: 0;
  border-bottom: 1px solid var(--rc-line);
  background: transparent;
}
.rc .rc-cols fieldset:last-of-type {
  border-bottom: 0;
}
.rc .rc-cols legend {
  float: none;
  width: auto;
  margin: 10px 0 8px;
  padding: 0;
  border: 0;
  font-size: 18px;
  font-weight: 700;
  color: #1f2a24;
}
.rc .rc-cols .fieldset-content {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
  gap: 6px 18px;
  padding: 0;
}
.rc .rc-cols .form_line_l {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 0;
  padding: 4px 0;
  float: none;
  width: auto;
}
.rc .rc-cols .form_line_l[hidden] {
  display: none;
}
.rc .rc-cols .nofloat, .rc .rc-cols br {
  display: none;
}
.rc .rc-cols input[type=checkbox] {
  flex: none;
  width: 18px;
  height: 18px;
  margin: 0;
  accent-color: var(--color-primary);
}
.rc .rc-cols label {
  margin: 0;
  font-size: 15px;
  font-weight: 400;
  cursor: pointer;
}
/* what is chosen */
.rc-side {
  position: sticky;
  top: 12px;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  min-width: 0;
}
.rc-wide {
  margin-top: 20px;
}
.rc-side h3, .rc-wide h3 {
  margin: 0;
  font-size: 22px;
  font-weight: 700;
}
.rc-chosen {
  list-style: none;
  margin: 12px 0 0;
  padding: 0;
  border-top: 1px solid var(--rc-line);
}
.rc-chosen li {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 2px;
  border-bottom: 1px solid var(--rc-line);
}
.rc-chosen .rc-tick {
  flex: none;
  width: 22px;
  height: 22px;
  border-radius: 4px;
  background: var(--color-primary);
  color: #fff;
  font-size: 15px;
  line-height: 22px;
  text-align: center;
}
.rc-chosen span.rc-name {
  flex: 1 1 auto;
  min-width: 0;
  font-size: 16px;
}
.rc-chosen button {
  flex: none;
  border: 0;
  background: transparent;
  color: var(--rc-muted);
  font-size: 22px;
  line-height: 1;
  cursor: pointer;
}
.rc-info {
  display: flex;
  gap: 10px;
  align-items: center;
  margin: 14px 0 0;
  padding: 12px 14px;
  border-radius: 8px;
  background: var(--rc-soft);
  color: var(--rc-muted);
  font-size: 14.5px;
}
.rc-preview {
  margin-top: 10px;
  overflow-x: auto;
  border: 1px solid var(--rc-line);
  border-radius: 8px;
}
.rc-preview table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14.5px;
}
.rc-preview th {
  padding: 10px 12px;
  background: var(--rc-soft);
  text-align: left;
  font-weight: 600;
  white-space: nowrap;
}
.rc-preview td {
  padding: 8px 12px;
  border-top: 1px solid var(--rc-line);
  color: var(--rc-muted);
}
.rc-footer {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  margin-top: 20px;
  padding: 14px 22px;
  border: 1px solid var(--rc-line);
  border-radius: 12px;
  background: #fff;
}
.rc-footer .form_elem_button {
  display: contents;
}
.rc-footer .forma-button {
  margin: 0;
  height: 42px;
}
.rc-footer .nofloat, .rc-footer br {
  display: none;
}
.rc-count {
  margin-left: auto;
  color: var(--rc-muted);
  font-size: 15px;
}
@media (max-width: 1100px) {
  .rc-grid {
    grid-template-columns: minmax(0, 1fr);
  }
  .rc-side {
    position: static;
  }
  .rc-title {
    font-size: 28px;
  }
}
</style>
<script>
(function () {
    var T = $json;
    // a column step without a box of its own (the course ratings, for one): its column groups are the fieldsets that hold a column checkbox
    function groupColumns() {
        var first = document.querySelector('input[name="cols[]"]');
        var form = first && first.closest('form');
        if (!form) { return null; }
        var sets = Array.prototype.slice.call(form.querySelectorAll('fieldset')).filter(function (f) { return f.querySelector('input[name="cols[]"]'); });
        if (!sets.length) { return null; }
        var wrap = document.createElement('div');
        sets[0].parentNode.insertBefore(wrap, sets[0]);
        sets.forEach(function (f) { wrap.appendChild(f); });
        return wrap;
    }
    function start() {
        if (document.getElementById('rc-root')) { return; }
        var colBox = document.getElementById('columns_sel_box') || document.getElementById('columns_selection') || groupColumns();
        var timeBox = document.getElementById('timebelt_box');
        if (!colBox || !colBox.querySelector('input[type=checkbox]')) { return; }
        colBox.classList.add('rc-cols');
        var form = colBox.closest('form');
        var buttons = form.querySelector('.form_elem_button');
        var inputs = Array.prototype.slice.call(colBox.querySelectorAll('input[type=checkbox]'));
        var searchIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>';
        function el(tag, cls, html) { var e = document.createElement(tag); if (cls) { e.className = cls; } if (html !== undefined) { e.innerHTML = html; } return e; }
        function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
        function labelOf(input) { var l = form.querySelector('label[for="' + input.id + '"]'); return l ? l.textContent.replace(/\s+/g, ' ').trim() : (input.value || input.name); }

        var root = el('div', 'rc'); root.id = 'rc-root';
        var grid = el('div', 'rc-grid'), left = el('div', 'rc-left'), side = el('div', 'rc-side');

        // the time period
        if (timeBox) {
            var timeCard = el('section', 'rc-card');
            var timeHead = el('div', 'rc-card-head'); timeHead.appendChild(el('h2', '', esc((timeBox.querySelector('h2') || {}).textContent || '')));
            timeCard.appendChild(timeHead); timeCard.appendChild(timeBox); left.appendChild(timeCard);
            [['start_time', T.startDate], ['end_time', T.endDate]].forEach(function (p) { var l = timeBox.querySelector('label[for^="' + p[0] + '"]'); if (l) { l.textContent = p[1]; } });
        }

        // the columns
        var colCard = el('section', 'rc-card');
        var head = el('div', 'rc-card-head'), headLeft = el('div', 'rc-head-left');
        headLeft.appendChild(el('h2', '', esc(T.columns)));
        var pill = el('span', 'rc-pill'); headLeft.appendChild(pill);
        var search = el('label', 'rc-search', searchIcon + '<input type="search" autocomplete="off" aria-label="' + esc(T.find).replace(/"/g, '&quot;') + '" placeholder="' + esc(T.find).replace(/"/g, '&quot;') + '">');
        head.appendChild(headLeft); head.appendChild(search);
        colCard.appendChild(head); colCard.appendChild(colBox);
        left.appendChild(colCard);

        // what is chosen, on the right
        var chosenCard = el('section', 'rc-card');
        var chosenHead = el('div', 'rc-card-head'); chosenHead.style.borderBottom = '0'; chosenHead.style.paddingBottom = '0'; chosenHead.style.marginBottom = '0';
        var chosenHeadLeft = el('div', 'rc-head-left'); chosenHeadLeft.appendChild(el('h3', '', esc(T.selectedTitle)));
        var chosenPill = el('span', 'rc-pill'); chosenHeadLeft.appendChild(chosenPill); chosenHead.appendChild(chosenHeadLeft);
        var list = el('ul', 'rc-chosen'); var info = el('p', 'rc-info', '<span aria-hidden="true">&#9432;</span> ' + esc(T.info));
        chosenCard.appendChild(chosenHead); chosenCard.appendChild(list); chosenCard.appendChild(info);
        var previewCard = el('section', 'rc-card rc-wide'); previewCard.appendChild(el('h3', '', esc(T.preview)));
        var preview = el('div', 'rc-preview'); previewCard.appendChild(preview);
        side.appendChild(chosenCard);

        grid.appendChild(left); grid.appendChild(side); root.appendChild(grid); root.appendChild(previewCard);
        var footer = el('div', 'rc-footer');
        if (buttons) { footer.appendChild(buttons); }
        var count = el('span', 'rc-count'); footer.appendChild(count);
        root.appendChild(footer);
        form.appendChild(root);

        function plural(n, one, many) { return (n === 1 ? one : many).replace('{n}', n); }
        function refresh() {
            var chosen = inputs.filter(function (i) { return i.checked; });
            pill.textContent = T.selectedCount.replace('{n}', chosen.length);
            chosenPill.textContent = plural(chosen.length, T.one, T.many);
            count.textContent = plural(chosen.length, T.oneSelected, T.manySelected);
            list.innerHTML = '';
            chosen.forEach(function (input) {
                var li = el('li'); li.appendChild(el('span', 'rc-tick', '&#10003;')); li.appendChild(el('span', 'rc-name', esc(labelOf(input))));
                var rm = el('button', '', '&times;'); rm.type = 'button'; rm.setAttribute('aria-label', T.remove + ': ' + labelOf(input));
                rm.addEventListener('click', function () { input.checked = false; input.dispatchEvent(new Event('change', { bubbles: true })); });
                li.appendChild(rm); list.appendChild(li);
            });
            info.style.display = chosen.length ? '' : 'none';
            var table = '<table><thead><tr>' + chosen.map(function (i) { return '<th>' + esc(labelOf(i)) + '</th>'; }).join('') + '</tr></thead><tbody>';
            for (var r = 0; r < 4; r++) { table += '<tr>' + chosen.map(function () { return '<td>&ndash;</td>'; }).join('') + '</tr>'; }
            preview.innerHTML = chosen.length ? table + '</tbody></table>' : '<p style="margin:12px;color:var(--rc-muted)">' + esc(T.none) + '</p>';
        }
        inputs.forEach(function (i) { i.addEventListener('change', refresh); });

        // the search box hides what does not match, and a group with nothing left
        var rows = inputs.map(function (i) { return { input: i, line: i.closest('.form_line_l') }; });
        search.querySelector('input').addEventListener('input', function () {
            var q = this.value.trim().toLowerCase();
            rows.forEach(function (r) { if (r.line) { r.line.hidden = q !== '' && labelOf(r.input).toLowerCase().indexOf(q) === -1; } });
            Array.prototype.forEach.call(colBox.querySelectorAll('fieldset'), function (f) { var any = f.querySelector('.form_line_l:not([hidden])'); f.style.display = any || q === '' ? '' : 'none'; });
        });
        refresh();
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
</script>
HTML;
}
