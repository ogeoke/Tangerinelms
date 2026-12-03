<?php
echo getContentHeader(
    'Application Logs',
    [
        ['label' => 'Settings', 'url' => 'index.php?r=adm/setting/show'],
        ['label' => 'Application Logs'],
    ],
    'View and manage application logs for debugging and monitoring system activities.',
    [[
        'type' => 'button',
        'label' => 'Clear Logs',
        'icon' => '<i data-lucide="trash-2"></i>',
        'class' => 'btn btn-outline-danger d-inline-flex align-items-center gap-2',
        'attributes' => ['id' => 'al-clear-btn', 'type' => 'button'],
    ]]
);
$signature = Util::getSignature();
$today = date('Y-m-d');
?>
<style>
    .al-card { background: #fff; border: 1px solid #e6ebe8; border-radius: 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); }
    .al-filters { padding: 16px 18px; margin-bottom: 16px; }
    .al-filters label { display: block; font-weight: 600; font-size: .85rem; line-height: 1.2; margin-bottom: 6px; }
    /* one control height for every filter input and both buttons */
    .al-filters .form-control, .al-filters .form-select, .al-filters .forma-button { height: 42px; min-height: 42px; box-sizing: border-box; font-size: .9rem; line-height: 1.2; border-radius: 8px; }
    .al-filters .form-control, .al-filters .form-select { padding: 0 12px; border: 1px solid #d0d5dd; }
    .al-filters .form-select { padding-right: 34px; }
    .al-filters input[type="date"] { display: flex; align-items: center; min-width: 0; }
    .al-filters .forma-button { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 0 18px; margin: 0; }
    .al-filters .al-dates { display: flex; align-items: center; gap: 8px; }
    .al-filters .al-dates > span { flex: 0 0 auto; }
    .al-layout { display: grid; grid-template-columns: minmax(320px, 5fr) 7fr; gap: 16px; align-items: start; }
    .al-panel { padding: 0; display: flex; flex-direction: column; min-width: 0; }
    .al-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 14px 16px; border-bottom: 1px solid #eef2f0; flex-wrap: wrap; }
    .al-panel-head h5 { margin: 0; font-size: 1.05rem; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .al-toolbar { display: flex; align-items: center; gap: 10px; padding: 10px 16px; border-bottom: 1px solid #eef2f0; flex-wrap: wrap; }
    .al-toolbar .al-spacer { flex: 1 1 auto; }
    .al-tb-btn { display: inline-flex; align-items: center; gap: 6px; height: 34px; padding: 0 12px; border: 1px solid #d0d5dd; border-radius: 8px; background: #fff; font-size: .85rem; cursor: pointer; }
    .al-tb-btn:hover:not(:disabled) { background: #f6faf8; }
    .al-tb-btn:disabled { opacity: .5; cursor: not-allowed; }
    .al-tb-btn.primary { background: var(--color-primary, #0a7b4f); border-color: var(--color-primary, #0a7b4f); color: #fff; }
    .al-tb-btn.primary:hover:not(:disabled) { background: var(--color-primary, #0a7b4f); opacity: .9; }
    .al-tb-btn svg, .al-tb-btn i { width: 16px; height: 16px; }
    .al-select-all { display: inline-flex; align-items: center; gap: 6px; font-size: .85rem; margin: 0; cursor: pointer; }
    .al-menu-wrap { position: relative; }
    .al-menu { position: absolute; right: 0; top: calc(100% + 6px); z-index: 20; min-width: 240px; background: #fff; border: 1px solid #e6ebe8; border-radius: 10px; box-shadow: 0 8px 24px rgba(16, 24, 40, .14); padding: 6px; display: none; }
    .al-menu.open { display: block; }
    .al-menu button { display: flex; width: 100%; align-items: center; gap: 8px; text-align: left; background: none; border: 0; border-radius: 6px; padding: 8px 10px; font-size: .85rem; cursor: pointer; }
    .al-menu button:hover:not(:disabled) { background: #f6faf8; }
    .al-menu button:disabled { opacity: .45; cursor: not-allowed; }
    .al-menu .al-menu-format { display: flex; align-items: center; gap: 8px; padding: 6px 10px 8px; border-bottom: 1px solid #eef2f0; margin-bottom: 4px; font-size: .8rem; color: #667085; }
    .al-menu .al-menu-format select { flex: 1; height: 30px; font-size: .85rem; }
    .al-list { max-height: 600px; overflow-y: auto; }
    .al-item { display: flex; align-items: stretch; border-left: 4px solid transparent; border-bottom: 1px solid #f1f4f2; }
    .al-item:hover { background: #f6faf8; }
    .al-item.active { background: var(--color-primary-light, #e8f5ee); border-left-color: var(--color-primary, #0a7b4f); }
    .al-check { display: flex; align-items: center; padding: 0 4px 0 12px; }
    .al-check input, .al-select-all input { width: 16px; height: 16px; cursor: pointer; }
    .al-item-main { flex: 1; min-width: 0; text-align: left; background: none; border: 0; padding: 12px 16px 12px 8px; cursor: pointer; }
    .al-item-top { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-weight: 600; font-size: .9rem; }
    .al-item-msg { color: #667085; font-size: .85rem; margin-top: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .al-badge { text-transform: capitalize; display: inline-block; padding: 2px 10px; border-radius: 6px; font-size: .75rem; font-weight: 600; background: #e4e7ec; color: #344054; }
    .al-badge.error { background: #fee4e2; color: #b42318; }
    .al-badge.warning { background: #fef0c7; color: #b54708; }
    .al-badge.info { background: #dbe7f6; color: #1d4e89; }
    .al-badge.request { background: #dcf3e5; color: #067647; }
    .al-state { padding: 40px 16px; text-align: center; color: #667085; }
    .al-detail-body { padding: 16px; min-width: 0; }
    .al-json-wrap { position: relative; border: 1px solid #e6ebe8; border-radius: 10px; background: #fafcfb; }
    .al-json { margin: 0; padding: 12px 14px 12px 0; max-height: 300px; overflow: auto; font: 12.5px/1.6 ui-monospace, SFMono-Regular, Menlo, monospace; counter-reset: ln; }
    .al-json .ln { display: block; white-space: pre; padding-left: 3.2em; position: relative; }
    .al-json .ln::before { counter-increment: ln; content: counter(ln); position: absolute; left: 0; width: 2.4em; text-align: right; color: #98a2b3; }
    .al-json-actions { position: absolute; top: 8px; right: 8px; z-index: 1; display: flex; gap: 6px; }
    .al-icon-btn { background: #fff; border: 1px solid #e6ebe8; border-radius: 8px; padding: 6px 8px; cursor: pointer; line-height: 1; }
    .al-icon-btn:hover { background: #f6faf8; }
    .j-key { color: #b42318; } .j-str { color: #067647; } .j-num { color: #1d4e89; } .j-bool, .j-null { color: #7a2eb8; }
    .al-fmt { width: 100%; border: 1px solid #e6ebe8; border-radius: 10px; border-collapse: separate; border-spacing: 0; overflow: hidden; }
    .al-fmt th, .al-fmt td { padding: 9px 14px; border-bottom: 1px solid #eef2f0; vertical-align: top; }
    .al-fmt tr:last-child th, .al-fmt tr:last-child td { border-bottom: 0; }
    .al-fmt th { width: 170px; font-weight: 600; background: #fff; white-space: nowrap; }
    .al-fmt td { word-break: break-word; }
    .al-fmt pre { margin: 0; padding: 8px 10px; background: #f6f8f7; border: 1px solid #eef2f0; border-radius: 8px; max-height: 260px; overflow: auto; font-size: 12px; white-space: pre-wrap; word-break: break-word; }
    @media (max-width: 991px) {
        .al-layout { grid-template-columns: 1fr; }
        .al-list { max-height: 360px; }
        .al-fmt th { width: 110px; white-space: normal; }
    }
    @media (max-width: 575px) {
        .al-filters .al-dates { flex-direction: column; align-items: stretch; }
        .al-filters .al-dates > span { display: none; }
        .al-filters .forma-button { flex: 1 1 100%; }
        .al-menu { right: auto; left: 0; }
    }
</style>

<div id="al-app">
    <div class="al-card al-filters">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-xl-3">
                <label for="al-type">Log Type</label>
                <select id="al-type" class="form-select">
                    <option value="all" selected>All logs</option>
                    <option value="errors">Errors &amp; diagnostics</option>
                    <option value="requests">Request logs</option>
                </select>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <label for="al-from">Date Range</label>
                <div class="al-dates">
                    <input type="date" id="al-from" class="form-control" value="<?php echo $today; ?>" max="<?php echo $today; ?>" aria-label="Start date">
                    <span>to</span>
                    <input type="date" id="al-to" class="form-control" value="<?php echo $today; ?>" max="<?php echo $today; ?>" aria-label="End date">
                </div>
            </div>
            <div class="col-12 col-md-8 col-xl-4">
                <label for="al-q">Search</label>
                <?php echo Form::getSearchBox(['input_id' => 'al-q', 'placeholder' => 'Search (email, user id, URL, status code, message...)', 'label' => 'Search', 'button_type' => 'submit']); ?>
            </div>
            <div class="col-12 col-md-4 col-xl-2">
                <label for="al-limit">Max Results</label>
                <select id="al-limit" class="form-select">
                    <option>50</option><option>100</option><option selected>200</option><option>500</option><option>1000</option>
                </select>
            </div>
            <div class="col-12 d-flex gap-2 flex-wrap">
                <button type="button" id="al-show" class="forma-button"><i data-lucide="search"></i> Show Logs</button>
                <button type="button" id="al-reset" class="forma-button forma-button-v1"><i data-lucide="refresh-cw"></i> Clear Filters</button>
            </div>
        </div>
    </div>

    <div class="al-layout">
        <section class="al-card al-panel" aria-label="Log entries">
            <div class="al-panel-head">
                <h5>Logs <small class="text-muted" id="al-count"></small>
                    <button type="button" id="al-refresh" class="al-icon-btn" title="Refresh" aria-label="Refresh"><i data-lucide="refresh-cw"></i></button>
                </h5>
                <select id="al-sort" class="form-select form-select-sm w-auto" aria-label="Sort order">
                    <option value="desc">Newest First</option>
                    <option value="asc">Oldest First</option>
                </select>
            </div>
            <div class="al-toolbar">
                <label class="al-select-all"><input type="checkbox" id="al-select-all" aria-label="Select all displayed entries"> Select all</label>
                <span class="text-muted" id="al-selected-count" aria-live="polite"></span>
                <span class="al-spacer"></span>
                <button type="button" id="al-dl-selected" class="al-tb-btn primary" style="display:none"><i data-lucide="download"></i> Download Selected</button>
                <div class="al-menu-wrap">
                    <button type="button" id="al-dl-toggle" class="al-tb-btn" aria-haspopup="true" aria-expanded="false"><i data-lucide="download"></i> Download Logs <i data-lucide="chevron-down"></i></button>
                    <div class="al-menu" id="al-dl-menu" role="menu">
                        <div class="al-menu-format">
                            <label for="al-format" class="mb-0">Format</label>
                            <select id="al-format" class="form-select form-select-sm"><option value="json">JSON</option><option value="csv">CSV</option></select>
                        </div>
                        <button type="button" role="menuitem" data-dl="selected" id="al-dl-m-selected"><i data-lucide="check-square"></i> Download Selected</button>
                        <button type="button" role="menuitem" data-dl="filtered"><i data-lucide="filter"></i> Download Filtered</button>
                        <button type="button" role="menuitem" data-dl="view"><i data-lucide="list"></i> Download Current View</button>
                    </div>
                </div>
            </div>
            <div class="al-list" id="al-list"></div>
        </section>

        <section class="al-card al-panel" aria-label="Log details">
            <div class="al-panel-head">
                <h5>Log Details <span id="al-detail-badge"></span></h5>
                <span class="text-muted" id="al-detail-time"></span>
            </div>
            <div class="al-detail-body" id="al-detail"><div class="al-state">Select a log entry to see its details.</div></div>
        </section>
    </div>
</div>

<script>
(function () {
    var SIGNATURE = <?php echo json_encode($signature); ?>;
    var DATA_URL = 'ajax.adm_server.php?r=adm/setting/applicationLogsData';
    var EXPORT_URL = 'ajax.adm_server.php?r=adm/setting/applicationLogsExport';
    var CLEAR_URL = 'ajax.adm_server.php?r=adm/setting/clearApplicationLogsSelection';
    var TODAY = <?php echo json_encode($today); ?>;
    var TZ = <?php echo json_encode(date_default_timezone_get()); ?>; // the LMS timezone ($cfg['timezone'])
    var entries = [], selected = null, checked = {};

    var $ = function (id) { return document.getElementById(id); };
    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function icons() { if (window.lucide && window.lucide.createIcons) { window.lucide.createIcons(); } }
    function pretty(o) { return JSON.stringify(o, null, 2); }

    function highlight(json) {
        var re = /("(\\u[a-fA-F0-9]{4}|\\[^u]|[^\\"])*"(\s*:)?|\b(true|false|null)\b|-?\d+(?:\.\d*)?(?:[eE][+\-]?\d+)?)/g;
        var out = '', last = 0, m;
        while ((m = re.exec(json)) !== null) {
            out += esc(json.slice(last, m.index));
            var cls = 'num';
            if (m[0].charAt(0) === '"') { cls = /:$/.test(m[0]) ? 'key' : 'str'; }
            else if (/^(true|false)$/.test(m[0])) { cls = 'bool'; }
            else if (m[0] === 'null') { cls = 'null'; }
            out += '<span class="j-' + cls + '">' + esc(m[0]) + '</span>';
            last = re.lastIndex;
        }
        out += esc(json.slice(last));
        return out.split('\n').map(function (l) { return '<span class="ln">' + l + '</span>'; }).join('');
    }

    // ---- time display: stored ISO stays untouched, only the screen shows the LMS timezone -------------------------
    var timeFmt = null, zoneFmt = null;
    try {
        timeFmt = new Intl.DateTimeFormat('en-US', {timeZone: TZ, year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true});
        zoneFmt = new Intl.DateTimeFormat('en-US', {timeZone: TZ, timeZoneName: 'short'});
    } catch (err) { /* unknown timezone: fall back to the raw timestamp */ }
    function ms(ts) { var t = Date.parse(ts); return isNaN(t) ? 0 : t; }
    function fmtTime(ts) {
        var t = Date.parse(ts);
        if (!ts) { return '(no timestamp)'; }
        if (isNaN(t) || !timeFmt) { return ts; }
        return timeFmt.format(new Date(t)).replace(/\u202f/g, ' ');
    }
    function timeTitle(ts) {
        var t = Date.parse(ts);
        if (!ts || isNaN(t) || !zoneFmt) { return ts || ''; }
        var zone = zoneFmt.formatToParts(new Date(t)).filter(function (p) { return p.type === 'timeZoneName'; })[0];
        return ts + ' (' + TZ + (zone ? ', ' + zone.value : '') + ')';
    }

    function badgeClass(e) {
        var t = String(e.type || '').toLowerCase();
        if (t === 'error' || t === 'critical') { return 'error'; }
        if (t === 'warning' || t === 'warn') { return 'warning'; }
        if (t === 'info') { return 'info'; }
        if (t === 'request') { return 'request'; }
        return '';
    }
    function summary(e) {
        if (e.message) { return e.message; }
        return [e.method, e.uri].filter(Boolean).join(' ');
    }

    function filters() {
        return {
            type: $('al-type').value, from: $('al-from').value || TODAY, to: $('al-to').value || TODAY,
            q: $('al-q').value.trim(), limit: $('al-limit').value
        };
    }
    function setState(html) { $('al-list').innerHTML = '<div class="al-state">' + html + '</div>'; }

    // ---- selection --------------------------------------------------------------------------------------------
    function selectedIndexes() { return Object.keys(checked).filter(function (k) { return checked[k]; }).map(Number); }
    function updateSelectionUi() {
        var n = selectedIndexes().length, all = $('al-select-all');
        $('al-selected-count').textContent = n ? n + ' selected' : '';
        $('al-dl-selected').style.display = n ? '' : 'none';
        $('al-dl-m-selected').disabled = !n;
        all.checked = entries.length > 0 && n === entries.length;
        all.indeterminate = n > 0 && n < entries.length;
        all.disabled = !entries.length;
    }

    function renderList() {
        var list = $('al-list');
        $('al-count').textContent = '(' + entries.length + (entries.length === 1 ? ' entry)' : ' entries)');
        updateSelectionUi();
        if (!entries.length) { setState('No log entries match these filters.'); return; }
        var order = entries.map(function (e, i) { return i; });
        order.sort(function (a, b) { return ms(entries[b].timestamp) - ms(entries[a].timestamp) || a - b; });
        if ($('al-sort').value === 'asc') { order.reverse(); }
        list.innerHTML = '';
        order.forEach(function (i) {
            var e = entries[i];
            var row = document.createElement('div');
            row.className = 'al-item' + (i === selected ? ' active' : '');
            var cb = document.createElement('label');
            cb.className = 'al-check';
            cb.innerHTML = '<input type="checkbox" aria-label="Select this entry">';
            var input = cb.firstChild;
            input.checked = !!checked[i];
            input.addEventListener('change', function () { checked[i] = input.checked; updateSelectionUi(); });
            var main = document.createElement('button');
            main.type = 'button';
            main.className = 'al-item-main';
            main.innerHTML = '<div class="al-item-top"><span title="' + esc(timeTitle(e.timestamp)) + '">' + esc(fmtTime(e.timestamp)) + '</span>' +
                '<span class="al-badge ' + badgeClass(e) + '">' + esc(e.type || 'unknown') + '</span></div>' +
                '<div class="al-item-msg">' + esc(summary(e)) + '</div>';
            main.addEventListener('click', function () { selected = i; renderList(); renderDetail(); });
            row.appendChild(cb);
            row.appendChild(main);
            list.appendChild(row);
        });
    }

    // ---- detail -----------------------------------------------------------------------------------------------
    function row(label, value) {
        if (value === undefined || value === null || value === '') { return ''; }
        return '<tr><th>' + esc(label) + '</th><td>' + value + '</td></tr>';
    }
    function block(v) { return '<pre>' + esc(typeof v === 'string' ? v : pretty(v)) + '</pre>'; }

    function renderDetail() {
        var box = $('al-detail');
        if (selected === null || !entries[selected]) {
            box.innerHTML = '<div class="al-state">Select a log entry to see its details.</div>';
            $('al-detail-badge').innerHTML = ''; $('al-detail-time').textContent = ''; $('al-detail-time').title = '';
            return;
        }
        var e = entries[selected], c = e.context || {}, ex = e.exception || {};
        var json = pretty(e);
        $('al-detail-badge').innerHTML = '<span class="al-badge ' + badgeClass(e) + '">' + esc(e.type || 'unknown') + '</span>';
        $('al-detail-time').textContent = fmtTime(e.timestamp); $('al-detail-time').title = timeTitle(e.timestamp);

        var user = e.user_id || (c.user && (c.user.email || c.user.userid));
        var req = [e.method || c.method, e.uri || c.uri].filter(Boolean).join(' ');
        var file = e.file ? e.file + (e.line ? ':' + e.line : '') : '';
        var rows = row('Timestamp', e.timestamp ? '<span title="' + esc(timeTitle(e.timestamp)) + '">' + esc(fmtTime(e.timestamp)) + '</span>' : '') +
            row('Type', e.type ? '<span class="al-badge ' + badgeClass(e) + '">' + esc(e.type) + '</span>' : '') +
            row('Message', esc(e.message)) +
            row('Request', esc(req)) +
            row('HTTP Status', c.status ? esc(c.status) : '') +
            row('User', user ? esc(user) : '') +
            row('Tenant', esc(e.tenant != null ? (typeof e.tenant === 'object' ? pretty(e.tenant) : e.tenant) : (c.session_tenant ? pretty(c.session_tenant) : ''))) +
            row('IP Address', esc(e.ip)) +
            row('Host', esc(c.host || (e.headers && e.headers.host))) +
            row('Referer', esc(c.referer || (e.headers && e.headers.referer))) +
            row('File', esc(file)) +
            row('Query', e.query && Object.keys(e.query).length ? block(e.query) : '') +
            row('Context', Object.keys(c).length ? block(c) : '') +
            row('Exception', ex.message ? esc(ex.message) : '') +
            row('Stack Trace', ex.trace ? block(ex.trace) : '') +
            row('Raw Entry', e.raw ? block(e.raw) : '');

        box.innerHTML =
            '<div class="al-json-wrap"><div class="al-json-actions">' +
            '<button type="button" class="al-icon-btn" id="al-download-one" title="Download this log (JSON)" aria-label="Download this log"><i data-lucide="download"></i></button>' +
            '<button type="button" class="al-icon-btn" id="al-copy" title="Copy JSON" aria-label="Copy JSON"><i data-lucide="copy"></i></button></div>' +
            '<pre class="al-json">' + highlight(json) + '</pre></div>' +
            '<h6 class="mt-3 mb-2">Formatted View</h6><table class="al-fmt"><tbody>' + rows + '</tbody></table>';
        $('al-copy').addEventListener('click', function () { copy(json); });
        $('al-download-one').addEventListener('click', function () {
            download('application-log-' + stamp(e.timestamp) + '.json', json, 'application/json');
        });
        icons();
    }

    // ---- notifications / copy / download ----------------------------------------------------------------------
    function toast(icon, title) {
        Swal.fire({toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 3000, timerProgressBar: true});
    }
    function fail(title, text) { Swal.fire({icon: 'error', title: title, text: text}); }
    function copy(text) {
        var done = function () { toast('success', 'JSON copied'); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done, function () { toast('error', 'Copy failed'); });
            return;
        }
        var t = document.createElement('textarea');
        t.value = text; document.body.appendChild(t); t.select();
        try { document.execCommand('copy'); done(); } catch (err) { toast('error', 'Copy failed'); }
        document.body.removeChild(t);
    }

    function stamp(ts) {
        var m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})/.exec(ts || '');
        return m ? m[1] + '-' + m[2] + '-' + m[3] + '-' + m[4] + m[5] + m[6] : 'unknown-time';
    }
    function download(name, content, mime) {
        var url = URL.createObjectURL(new Blob([content], {type: mime + ';charset=utf-8'}));
        var a = document.createElement('a');
        a.href = url; a.download = name;
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    }

    // CSV cell: JSON for objects, and a leading quote on =,+,-,@ so spreadsheets never run it as a formula
    function csvCell(v) {
        if (v === undefined || v === null) { return ''; }
        var s = typeof v === 'object' ? JSON.stringify(v) : String(v);
        if (/^[=+\-@\t\r]/.test(s)) { s = "'" + s; }
        return '"' + s.replace(/"/g, '""') + '"';
    }
    function toCsv(list) {
        var head = ['Timestamp (ISO 8601)', 'Date & Time (' + TZ + ')', 'Type', 'Message', 'Method', 'URL', 'User ID', 'Tenant', 'IP Address', 'Status Code', 'File', 'Line', 'Context'];
        var lines = [head.map(csvCell).join(',')];
        list.forEach(function (e) {
            var c = e.context || {};
            lines.push([
                e.timestamp, e.timestamp ? fmtTime(e.timestamp) : '', e.type, e.message || (e.raw ? 'Unparseable log entry' : ''), e.method || c.method, e.uri || c.uri,
                e.user_id || (c.user && (c.user.email || c.user.userid)), e.tenant != null ? e.tenant : c.session_tenant,
                e.ip, c.status, e.file, e.line, e.context || e.exception || e.raw
            ].map(csvCell).join(','));
        });
        return '﻿' + lines.join('\r\n');
    }
    function saveList(list, label) {
        var f = filters(), fmt = $('al-format').value;
        var range = f.from === f.to ? f.from : f.from + '_to_' + f.to;
        var name = 'application-logs-' + f.type + '-' + range + '-' + label + '.' + fmt;
        if (fmt === 'csv') { download(name, toCsv(list), 'text/csv'); }
        else { download(name, pretty(list), 'application/json'); }
        toast('success', list.length + (list.length === 1 ? ' log downloaded' : ' logs downloaded'));
    }

    function downloadSelected() {
        var list = selectedIndexes().sort(function (a, b) { return a - b; }).map(function (i) { return entries[i]; });
        if (!list.length) { toast('info', 'Select at least one log entry'); return; }
        saveList(list, 'selected');
    }
    function downloadView() {
        if (!entries.length) { toast('info', 'There are no logs to download'); return; }
        saveList(entries, 'view');
    }
    function downloadFiltered() {
        var f = filters();
        if (f.from > f.to) { toast('warning', 'The start date is after the end date'); return; }
        var qs = ['type', 'from', 'to', 'q'].map(function (k) { return k + '=' + encodeURIComponent(f[k]); }).join('&');
        Swal.fire({title: 'Preparing download...', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); }});
        fetch(EXPORT_URL + '&' + qs, {headers: {'X-Signature': SIGNATURE, 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                Swal.close();
                if (!d.success) { throw new Error(d.message || 'Export failed'); }
                if (!d.entries.length) { toast('info', 'No logs match these filters'); return; }
                saveList(d.entries, 'filtered');
            })
            .catch(function (err) { Swal.close(); fail('Download failed', err.message); });
    }

    function toggleMenu(open) {
        var menu = $('al-dl-menu');
        var next = open === undefined ? !menu.classList.contains('open') : open;
        menu.classList.toggle('open', next);
        $('al-dl-toggle').setAttribute('aria-expanded', next ? 'true' : 'false');
    }

    // ---- loading / clearing -----------------------------------------------------------------------------------
    function load() {
        var f = filters();
        if (f.from > f.to) { toast('warning', 'The start date is after the end date'); return Promise.resolve(); }
        var previous = selected !== null && entries[selected] ? pretty(entries[selected]) : null;
        setState('Loading logs...');
        var qs = Object.keys(f).map(function (k) { return k + '=' + encodeURIComponent(f[k]); }).join('&');
        return fetch(DATA_URL + '&' + qs, {headers: {'X-Signature': SIGNATURE, 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.success) { throw new Error(d.message || 'Request failed'); }
                entries = d.entries || [];
                selected = null; checked = {};
                if (previous !== null) {
                    for (var i = 0; i < entries.length; i++) { if (pretty(entries[i]) === previous) { selected = i; break; } }
                }
                renderList(); renderDetail();
            })
            .catch(function (err) {
                entries = []; selected = null; checked = {}; $('al-count').textContent = '';
                setState('Could not load logs: ' + esc(err.message));
                updateSelectionUi(); renderDetail();
            });
    }

    function clearLogs() {
        Swal.fire({
            title: 'Clear logs',
            html: '<p class="mb-2">This permanently deletes the selected log files. It cannot be undone.</p>',
            icon: 'warning',
            input: 'radio',
            inputOptions: {errors: 'Errors & Diagnostics', requests: 'Request Logs', all: 'All Application Logs'},
            inputValidator: function (v) { if (!v) { return 'Choose which logs to clear'; } },
            showCancelButton: true,
            confirmButtonText: 'Delete permanently',
            cancelButtonText: 'Cancel',
            customClass: {confirmButton: 'btn btn-danger me-2', cancelButton: 'forma-button forma-button-v1 btn-sm'},
            buttonsStyling: false
        }).then(function (res) {
            if (!res.isConfirmed) { return; }
            var body = new URLSearchParams({scope: res.value, authentic_request: SIGNATURE});
            fetch(CLEAR_URL, {method: 'POST', body: body, headers: {'X-Signature': SIGNATURE, 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.success) { throw new Error(d.message || 'Failed'); }
                    toast('success', 'Logs cleared');
                    return load();
                })
                .catch(function (err) { fail('Logs not cleared', err.message); });
        });
    }

    $('al-show').addEventListener('click', load);
    $('al-refresh').addEventListener('click', load);
    $('al-clear-btn').addEventListener('click', clearLogs);
    $('al-sort').addEventListener('change', renderList);
    $('al-q').addEventListener('keydown', function (e) { if (e.key === 'Enter') { load(); } });
    $('al-reset').addEventListener('click', function () {
        $('al-type').value = 'all'; $('al-from').value = TODAY; $('al-to').value = TODAY;
        $('al-q').value = ''; $('al-limit').value = '200'; $('al-sort').value = 'desc';
        load();
    });
    $('al-select-all').addEventListener('change', function () {
        var on = this.checked;
        entries.forEach(function (e, i) { checked[i] = on; });
        renderList();
    });
    $('al-dl-selected').addEventListener('click', downloadSelected);
    $('al-dl-toggle').addEventListener('click', function (e) { e.stopPropagation(); toggleMenu(); });
    $('al-dl-menu').addEventListener('click', function (e) {
        e.stopPropagation();
        var b = e.target.closest('button[data-dl]');
        if (!b || b.disabled) { return; }
        toggleMenu(false);
        ({selected: downloadSelected, filtered: downloadFiltered, view: downloadView})[b.getAttribute('data-dl')]();
    });
    document.addEventListener('click', function () { toggleMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { toggleMenu(false); } });

    icons();
    load();
})();
</script>
