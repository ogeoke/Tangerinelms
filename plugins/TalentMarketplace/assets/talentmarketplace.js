/* Talent Marketplace: the vacancy form can add another requirement row. Everything works without it too (three empty rows are always shown). */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        // tables marked tm-paged show their rows in pages: rows per page (remembered), Previous, page numbers, Next, and "Showing x - y of z"
        Array.prototype.forEach.call(document.querySelectorAll('table.tm-paged'), function (table) {
            var rows = Array.prototype.slice.call(table.tBodies[0].rows);
            var searchBox = table.getAttribute('data-search') ? document.getElementById(table.getAttribute('data-search')) : null;
            var wrap = table.closest('.tm-table-wrap') || table.parentNode;
            var foot = document.createElement('div');
            foot.className = 'tm-listfoot';
            foot.innerHTML = '<p class="tm-showing"></p><div class="tm-pager"></div>';
            wrap.parentNode.insertBefore(foot, wrap.nextSibling);
            var showing = foot.querySelector('.tm-showing');
            var pager = foot.querySelector('.tm-pager');
            var key = 'tmSize_' + (table.id || 'table');
            var size = 10;
            try { size = parseInt(window.localStorage.getItem(key), 10) || 10; } catch (err) { size = 10; }
            var page = 1;
            var sizes = [5, 10, 25, 50];
            var render = function () {
                var q = searchBox ? searchBox.value.trim().toLowerCase() : '';
                var hit = rows.filter(function (row) { return q === '' || row.textContent.toLowerCase().indexOf(q) !== -1; });
                var pages = Math.max(1, Math.ceil(hit.length / size));
                page = Math.min(Math.max(page, 1), pages);
                var from = (page - 1) * size;
                var to = Math.min(from + size, hit.length);
                rows.forEach(function (row) { row.style.display = 'none'; });
                hit.slice(from, to).forEach(function (row) { row.style.display = ''; });
                showing.textContent = table.getAttribute('data-template').replace('{from}', hit.length ? from + 1 : 0).replace('{to}', to).replace('{total}', hit.length);
                var label = table.getAttribute('data-rows');
                var html = '<label class="tm-pager-size">' + label + ' <select aria-label="' + label + '">';
                sizes.forEach(function (n) { html += '<option value="' + n + '"' + (n === size ? ' selected' : '') + '>' + n + '</option>'; });
                html += '</select></label><nav class="tm-pager-nav" aria-label="' + table.getAttribute('data-label') + '">';
                html += '<button type="button" data-go="' + (page - 1) + '"' + (page <= 1 ? ' disabled' : '') + ' aria-label="' + table.getAttribute('data-prev') + '">&lsaquo;</button>';
                var shown = [];
                for (var i = 1; i <= pages; i++) {
                    if (i === 1 || i === pages || Math.abs(i - page) <= 1) { shown.push(i); }
                }
                var last = 0;
                shown.forEach(function (n) {
                    if (n - last > 1) { html += '<span class="tm-pager-gap" aria-hidden="true">&hellip;</span>'; }
                    html += '<button type="button" data-go="' + n + '"' + (n === page ? ' class="is-current" aria-current="page"' : '') + '>' + n + '</button>';
                    last = n;
                });
                html += '<button type="button" data-go="' + (page + 1) + '"' + (page >= pages ? ' disabled' : '') + ' aria-label="' + table.getAttribute('data-next') + '">&rsaquo;</button></nav>';
                pager.innerHTML = html;
                table.dispatchEvent(new CustomEvent('tm-page', { bubbles: true }));
            };
            pager.addEventListener('click', function (event) {
                var go = event.target.closest('button[data-go]');
                if (go && !go.disabled) { page = parseInt(go.getAttribute('data-go'), 10); render(); }
            });
            pager.addEventListener('change', function (event) {
                if (event.target.tagName === 'SELECT') {
                    size = parseInt(event.target.value, 10) || 10;
                    try { window.localStorage.setItem(key, String(size)); } catch (err) { /* a private window: the choice is not kept */ }
                    page = 1;
                    render();
                }
            });
            if (searchBox) { searchBox.addEventListener('input', function () { page = 1; render(); }); }
            var heads = table.tHead ? Array.prototype.slice.call(table.tHead.rows[0].cells) : [];
            heads.forEach(function (th, col) {
                var kind = th.getAttribute('data-sort');
                if (!kind) { return; }
                th.style.cursor = 'pointer';
                th.setAttribute('aria-sort', 'none');
                th.addEventListener('click', function () {
                    var asc = th.getAttribute('aria-sort') !== 'ascending';
                    heads.forEach(function (h) { h.setAttribute('aria-sort', 'none'); });
                    th.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
                    rows.sort(function (a, b) {
                        var x = a.cells[col].getAttribute('data-value') || '';
                        var y = b.cells[col].getAttribute('data-value') || '';
                        var r = kind === 'num' ? (parseFloat(x) || 0) - (parseFloat(y) || 0) : x.localeCompare(y);
                        return asc ? r : -r;
                    });
                    rows.forEach(function (row) { table.tBodies[0].appendChild(row); });
                    page = 1;
                    render();
                });
            });
            render();
        });
        // the vacancy list of HR: search, sort by a heading, pages, the menu of a row (everything else works without this script)
        var list = document.getElementById('tm-vacancies');
        if (list) {
            var rows = Array.prototype.slice.call(list.tBodies[0].rows);
            var search = document.getElementById('tm-search');
            var showing = document.getElementById('tm-showing');
            var pager = document.getElementById('tm-pager');
            var size = 10;
            try { size = parseInt(window.localStorage.getItem('tmListSize'), 10) || 10; } catch (err) { size = 10; }
            var page = 1;
            var sizes = [5, 10, 25, 50];
            var render = function () {
                var q = search ? search.value.trim().toLowerCase() : '';
                var hit = rows.filter(function (row) { return q === '' || row.textContent.toLowerCase().indexOf(q) !== -1; });
                var pages = Math.max(1, Math.ceil(hit.length / size));
                page = Math.min(Math.max(page, 1), pages);
                var from = (page - 1) * size;
                var to = Math.min(from + size, hit.length);
                rows.forEach(function (row) { row.style.display = 'none'; });
                hit.slice(from, to).forEach(function (row) { row.style.display = ''; });
                if (showing) {
                    showing.textContent = showing.getAttribute('data-template').replace('{from}', hit.length ? from + 1 : 0).replace('{to}', to).replace('{total}', hit.length);
                }
                if (!pager) { return; }
                var html = '<label class="tm-pager-size">' + pager.getAttribute('data-rows') + ' <select aria-label="' + pager.getAttribute('data-rows') + '">';
                sizes.forEach(function (n) { html += '<option value="' + n + '"' + (n === size ? ' selected' : '') + '>' + n + '</option>'; });
                html += '</select></label><nav class="tm-pager-nav" aria-label="' + pager.getAttribute('data-label') + '">';
                html += '<button type="button" data-go="' + (page - 1) + '"' + (page <= 1 ? ' disabled' : '') + ' aria-label="' + pager.getAttribute('data-prev') + '">&lsaquo;</button>';
                var shown = [];
                for (var i = 1; i <= pages; i++) {
                    if (i === 1 || i === pages || Math.abs(i - page) <= 1) { shown.push(i); }
                }
                var last = 0;
                shown.forEach(function (n) {
                    if (n - last > 1) { html += '<span class="tm-pager-gap" aria-hidden="true">&hellip;</span>'; }
                    html += '<button type="button" data-go="' + n + '"' + (n === page ? ' class="is-current" aria-current="page"' : '') + '>' + n + '</button>';
                    last = n;
                });
                html += '<button type="button" data-go="' + (page + 1) + '"' + (page >= pages ? ' disabled' : '') + ' aria-label="' + pager.getAttribute('data-next') + '">&rsaquo;</button></nav>';
                pager.innerHTML = html;
            };
            if (pager) {
                pager.addEventListener('click', function (event) {
                    var go = event.target.closest('button[data-go]');
                    if (go && !go.disabled) { page = parseInt(go.getAttribute('data-go'), 10); render(); }
                });
                pager.addEventListener('change', function (event) {
                    if (event.target.tagName === 'SELECT') {
                        size = parseInt(event.target.value, 10) || 10;
                        try { window.localStorage.setItem('tmListSize', String(size)); } catch (err) { /* a private window: the choice is not kept */ }
                        page = 1;
                        render();
                    }
                });
            }
            if (search) { search.addEventListener('input', function () { page = 1; render(); }); }
            var heads = Array.prototype.slice.call(list.tHead.rows[0].cells);
            heads.forEach(function (th, col) {
                var kind = th.getAttribute('data-sort');
                if (!kind) { return; }
                th.style.cursor = 'pointer';
                th.setAttribute('aria-sort', 'none');
                th.addEventListener('click', function () {
                    var asc = th.getAttribute('aria-sort') !== 'ascending';
                    heads.forEach(function (h) { h.setAttribute('aria-sort', 'none'); });
                    th.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
                    rows.sort(function (a, b) {
                        var x = a.cells[col].getAttribute('data-value') || '';
                        var y = b.cells[col].getAttribute('data-value') || '';
                        var r = kind === 'num' ? (parseFloat(x) || 0) - (parseFloat(y) || 0) : x.localeCompare(y);
                        return asc ? r : -r;
                    });
                    rows.forEach(function (row) { list.tBodies[0].appendChild(row); });
                    page = 1;
                    render();
                });
            });
            // one menu open at a time; a click elsewhere or Escape closes it
            document.addEventListener('click', function (event) {
                Array.prototype.forEach.call(list.querySelectorAll('details.tm-kebab[open]'), function (d) {
                    if (!d.contains(event.target)) { d.removeAttribute('open'); }
                });
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    Array.prototype.forEach.call(list.querySelectorAll('details.tm-kebab[open]'), function (d) { d.removeAttribute('open'); });
                }
            });
            render();
        }
        // the suggested competences: tick rows (or all), then approve or reject them together
        var bulk = document.getElementById('tm-bulk');
        if (bulk) {
            var picks = Array.prototype.slice.call(bulk.querySelectorAll('.tm-pick'));
            var all = document.getElementById('tm-select-all');
            var count = document.getElementById('tm-bulk-count');
            var refresh = function () {
                var n = picks.filter(function (p) { return p.checked; }).length;
                if (count) { count.textContent = count.getAttribute('data-one').replace('{n}', n); }
                Array.prototype.forEach.call(bulk.querySelectorAll('[data-needs-selection]'), function (b) { b.disabled = n === 0; });
                if (all) { all.checked = n > 0 && n === picks.length; all.indeterminate = n > 0 && n < picks.length; }
            };
            // "select all" means the rows on the page that is shown
            if (all) { all.addEventListener('change', function () { picks.forEach(function (p) { if (p.closest('tr').style.display !== 'none') { p.checked = all.checked; } }); refresh(); }); }
            bulk.addEventListener('tm-page', function () { if (all) { all.checked = false; all.indeterminate = false; } });
            picks.forEach(function (p) { p.addEventListener('change', refresh); });
            refresh();
        }
        // on a phone a table is shown as cards: each cell carries the name of its column (see the stylesheet)
        Array.prototype.forEach.call(document.querySelectorAll('.tm-table'), function (table) {
            var heads = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
            Array.prototype.forEach.call(table.querySelectorAll('tbody tr'), function (row) {
                Array.prototype.forEach.call(row.cells, function (cell, i) {
                    if (heads[i]) { cell.setAttribute('data-label', heads[i]); }
                });
            });
        });
        var button = document.getElementById('tm-add-row');
        var table = document.getElementById('tm-requirements');
        if (!button || !table) {
            return;
        }
        button.addEventListener('click', function () {
            var body = table.tBodies[0];
            var last = body.rows[body.rows.length - 1];
            if (!last) {
                return;
            }
            var row = last.cloneNode(true);
            Array.prototype.forEach.call(row.querySelectorAll('select, input'), function (field) {
                if (field.type === 'hidden') {
                    field.value = 'manual';
                } else if (field.tagName === 'SELECT' && field.name === 'req_competence[]') {
                    field.selectedIndex = 0;
                } else if (field.tagName === 'SELECT') {
                    field.value = 'required';
                } else {
                    field.value = '';
                }
            });
            body.appendChild(row);
        });
    });
})();
