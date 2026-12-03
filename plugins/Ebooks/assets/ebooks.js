/* Ebooks: the favourite button of the library and the search and paging of the administrators' book table. No library needed. */
(function () {
    'use strict';

    // ---- favourite -----------------------------------------------------------------------------------
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-ebk-fav]') : null;
        if (!button || button.disabled) {
            return;
        }
        event.preventDefault();
        var data = new FormData();
        data.append('id', button.getAttribute('data-ebk-fav'));
        data.append('token', button.getAttribute('data-token') || '');
        data.append('authentic_request', button.getAttribute('data-signature') || '');
        button.disabled = true;
        fetch('index.php?r=lms/ebooks/favourite', { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (answer) {
                if (!answer || !answer.ok) {
                    return;
                }
                button.classList.toggle('is-on', !!answer.favourite);
                button.setAttribute('aria-pressed', answer.favourite ? 'true' : 'false');
                var label = answer.favourite ? button.getAttribute('data-on') : button.getAttribute('data-off');
                if (label) {
                    button.textContent = label;
                }
            })
            .catch(function () { /* the button simply stays as it was */ })
            .then(function () { button.disabled = false; });
    });

    // ---- the book table: search and pages ------------------------------------------------------------
    function pager(table) {
        var search = table.getAttribute('data-search') ? document.getElementById(table.getAttribute('data-search')) : null;
        var rows = Array.prototype.slice.call(table.tBodies[0].rows);
        var size = 10;
        var page = 1;
        var template = table.getAttribute('data-template') || 'Showing {from} - {to} of {total}.';
        var rowsLabel = table.getAttribute('data-rows') || 'Rows per page';
        var bar = document.createElement('div');
        bar.className = 'ebk-pager';
        table.parentNode.parentNode.insertBefore(bar, table.parentNode.nextSibling);

        function matching() {
            var q = search ? search.value.trim().toLowerCase() : '';
            return rows.filter(function (row) { return q === '' || row.textContent.toLowerCase().indexOf(q) !== -1; });
        }

        function draw() {
            var list = matching();
            var pages = Math.max(1, Math.ceil(list.length / size));
            page = Math.min(page, pages);
            rows.forEach(function (row) { row.style.display = 'none'; });
            list.slice((page - 1) * size, page * size).forEach(function (row) { row.style.display = ''; });
            var from = list.length ? (page - 1) * size + 1 : 0;
            var to = Math.min(page * size, list.length);
            bar.innerHTML = '';
            var info = document.createElement('span');
            info.className = 'ebk-muted';
            info.textContent = template.replace('{from}', from).replace('{to}', to).replace('{total}', list.length);
            var controls = document.createElement('span');
            controls.className = 'ebk-pager-controls';
            var label = document.createElement('label');
            label.textContent = rowsLabel + ' ';
            var select = document.createElement('select');
            [10, 25, 50].forEach(function (n) {
                var o = document.createElement('option');
                o.value = n;
                o.textContent = n;
                o.selected = n === size;
                select.appendChild(o);
            });
            select.addEventListener('change', function () { size = parseInt(select.value, 10); page = 1; draw(); });
            label.appendChild(select);
            controls.appendChild(label);
            for (var p = 1; p <= pages && p <= 12; p++) {
                (function (n) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'ebk-page' + (n === page ? ' is-active' : '');
                    b.textContent = n;
                    b.addEventListener('click', function () { page = n; draw(); });
                    controls.appendChild(b);
                }(p));
            }
            bar.appendChild(info);
            bar.appendChild(controls);
        }

        if (search) {
            search.addEventListener('input', function () { page = 1; draw(); });
        }
        draw();
    }

    // ---- the ticked books: tick all (on the page shown), the category list only when it is needed, a count, and a question before removing ----
    function batch() {
        var form = document.getElementById('ebk-batch');
        if (!form) {
            return;
        }
        var all = document.getElementById('ebk-tick-all');
        var action = document.getElementById('ebk-batch-action');
        var category = document.getElementById('ebk-batch-category');
        var count = document.getElementById('ebk-batch-count');
        function ticks() { return Array.prototype.slice.call(document.querySelectorAll('.ebk-tick-one')); }
        function update() {
            var n = ticks().filter(function (c) { return c.checked; }).length;
            count.textContent = n ? n + ' ' + (count.getAttribute('data-label') || '') : '';
            category.hidden = action.value !== 'category';
        }
        if (all) {
            all.addEventListener('change', function () {
                ticks().forEach(function (c) {
                    var row = c.closest('tr');
                    if (!row || row.style.display !== 'none') { c.checked = all.checked; }
                });
                update();
            });
        }
        document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('ebk-tick-one')) { update(); } });
        action.addEventListener('change', update);
        window.ebkBatchCheck = function (f) {
            var n = ticks().filter(function (c) { return c.checked; }).length;
            if (!action.value || n === 0) {
                count.textContent = '!';
                return false;
            }
            return action.value !== 'delete' || window.confirm(action.getAttribute('data-confirm-delete') || '');
        };
        update();
    }


    // a form with data-confirm asks first (the text is in an attribute, so an apostrophe in it cannot break anything)
    document.addEventListener('submit', function (e) {
        var message = e.target && e.target.getAttribute ? e.target.getAttribute('data-confirm') : null;
        if (message && !window.confirm(message)) {
            e.preventDefault();
        }
    });
    // the Edit button of a category shows its name field in place
    document.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-ebk-edit],[data-ebk-cancel]') : null;
        if (!b) { return; }
        var row = b.closest('tr');
        var editing = b.hasAttribute('data-ebk-edit');
        row.querySelector('.ebk-catname').hidden = editing;
        row.querySelector('.ebk-rename').hidden = !editing;
        if (editing) { row.querySelector('.ebk-rename input[type=text]').focus(); }
    });

    document.addEventListener('DOMContentLoaded', function () {
        Array.prototype.forEach.call(document.querySelectorAll('table.ebk-paged'), pager);
        batch();
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    });
}());
