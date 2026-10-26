/* Talent Marketplace: the vacancy form can add another requirement row. Everything works without it too (three empty rows are always shown). */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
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
