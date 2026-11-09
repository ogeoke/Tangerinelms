// AI usage and limits: the tables of tenants get a search box, sortable columns and pages, so a long list stays manageable. A table says so with data-aiu-table="rows per page";
// the rows stay in the page (the fields in them are still sent when the form is saved), they are only shown or hidden.
(function () {
    'use strict';
    function text(cell) {
        return (cell ? cell.textContent : '').replace(/\s+/g, ' ').trim();
    }
    function number(cell) {
        var n = parseFloat(text(cell).replace(/[^0-9.\-]/g, ''));
        return isNaN(n) ? -1 : n;
    }
    function make(table) {
        var body = table.tBodies[0];
        if (!body || body.rows.length === 0) { return; }
        var rows = Array.prototype.slice.call(body.rows);
        var size = parseInt(table.getAttribute('data-aiu-table'), 10) || 10;
        var words = {};
        try { words = JSON.parse(table.getAttribute('data-aiu-words') || '{}'); } catch (e) { words = {}; }
        var state = { page: 0, query: '', col: -1, dir: 1 };
        var bar = document.createElement('div');
        bar.className = 'aiu-tablebar';
        var box = document.createElement('input');
        box.type = 'search';
        box.className = 'aiu-tablesearch';
        box.placeholder = words.search || 'Search';
        box.setAttribute('aria-label', words.search || 'Search');
        box.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
        bar.appendChild(box);
        var pager = document.createElement('div');
        pager.className = 'aiu-pager';
        var info = document.createElement('span');
        info.className = 'aiu-pager__info';
        var prev = document.createElement('button');
        prev.type = 'button'; prev.className = 'aiu-pager__btn'; prev.textContent = words.previous || 'Previous';
        var next = document.createElement('button');
        next.type = 'button'; next.className = 'aiu-pager__btn'; next.textContent = words.next || 'Next';
        pager.appendChild(info); pager.appendChild(prev); pager.appendChild(next);
        var empty = document.createElement('p');
        empty.className = 'aiu-sub aiu-tableempty'; empty.hidden = true; empty.textContent = words.none || 'No match.';
        table.parentNode.insertBefore(bar, table);
        table.parentNode.insertBefore(empty, table.nextSibling);
        table.parentNode.insertBefore(pager, empty.nextSibling);

        function matches() {
            var q = state.query.toLowerCase();
            return rows.filter(function (r) { return q === '' || text(r).toLowerCase().indexOf(q) !== -1 || Array.prototype.some.call(r.querySelectorAll('input'), function (i) { return i.value.toLowerCase().indexOf(q) !== -1; }); });
        }
        function draw() {
            var shown = matches();
            if (state.col >= 0) {
                var kind = (table.tHead.rows[0].cells[state.col].getAttribute('data-sort') || 'text');
                shown.sort(function (a, b) {
                    var x = kind === 'num' ? number(a.cells[state.col]) : text(a.cells[state.col]).toLowerCase();
                    var y = kind === 'num' ? number(b.cells[state.col]) : text(b.cells[state.col]).toLowerCase();
                    return (x < y ? -1 : (x > y ? 1 : 0)) * state.dir;
                });
                shown.forEach(function (r) { body.appendChild(r); });
            }
            var pages = Math.max(1, Math.ceil(shown.length / size));
            state.page = Math.min(state.page, pages - 1);
            var from = state.page * size;
            rows.forEach(function (r) { r.hidden = true; });
            shown.slice(from, from + size).forEach(function (r) { r.hidden = false; });
            empty.hidden = shown.length > 0;
            pager.hidden = shown.length <= size;
            info.textContent = (words.showing || 'Showing {from} to {to} of {total}').replace('{from}', shown.length ? from + 1 : 0).replace('{to}', Math.min(from + size, shown.length)).replace('{total}', shown.length);
            prev.disabled = state.page === 0;
            next.disabled = state.page >= pages - 1;
        }
        box.addEventListener('input', function () { state.query = box.value; state.page = 0; draw(); });
        prev.addEventListener('click', function () { state.page = Math.max(0, state.page - 1); draw(); });
        next.addEventListener('click', function () { state.page += 1; draw(); });
        Array.prototype.forEach.call(table.tHead.rows[0].cells, function (th, i) {
            if (!th.getAttribute('data-sort')) { return; }
            th.tabIndex = 0;
            th.setAttribute('role', 'button');
            th.classList.add('aiu-sortable');
            var go = function () {
                state.dir = state.col === i ? -state.dir : 1;
                state.col = i;
                Array.prototype.forEach.call(table.tHead.rows[0].cells, function (c) { c.removeAttribute('aria-sort'); });
                th.setAttribute('aria-sort', state.dir === 1 ? 'ascending' : 'descending');
                draw();
            };
            th.addEventListener('click', go);
            th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
        });
        draw();
    }
    Array.prototype.forEach.call(document.querySelectorAll('table[data-aiu-table]'), make);
}());
