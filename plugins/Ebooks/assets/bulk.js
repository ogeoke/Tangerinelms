/*
 * Bulk upload: the chosen files (at most 10) are listed, each with its own category and status, and sent one after the other to the server (each one is a
 * book of its own), with a result for each file. A file that fails does not stop the others. Nothing is sent until the administrator presses "Add the books".
 */
(function () {
    'use strict';

    var root = document.getElementById('ebk-bulk');
    if (!root) {
        return;
    }
    var strings = JSON.parse(root.getAttribute('data-strings') || '{}');
    var categories = JSON.parse(root.getAttribute('data-categories') || '[]');
    var maxBytes = (parseInt(root.getAttribute('data-max-mb'), 10) || 100) * 1048576;
    var maxBooks = parseInt(root.getAttribute('data-max-books'), 10) || 10;
    var batch = 'b' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
    var input = document.getElementById('ebk-b-files');
    var choose = document.getElementById('ebk-b-choose');
    var drop = document.getElementById('ebk-drop');
    var notice = document.getElementById('ebk-b-notice');
    var section = document.getElementById('ebk-b-section');
    var list = document.getElementById('ebk-b-list');
    var count = document.getElementById('ebk-b-count');
    var start = document.getElementById('ebk-b-start');
    var stop = document.getElementById('ebk-b-stop');
    var done = document.getElementById('ebk-b-done');
    var summary = document.getElementById('ebk-b-summary');
    var allCategory = document.getElementById('ebk-b-all-category');
    var allStatus = document.getElementById('ebk-b-all-status');
    var items = [];
    var running = false;
    var cancelled = false;

    function size(bytes) {
        return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function option(select, value, label) {
        var o = document.createElement('option');
        o.value = value;
        o.textContent = label;
        select.appendChild(o);
    }

    function categorySelect(withPrompt) {
        var s = document.createElement('select');
        if (withPrompt) { option(s, '', strings.category + '...'); }
        option(s, '0', strings.noCategory);
        categories.forEach(function (c) { option(s, String(c.id), c.name); });
        return s;
    }

    function statusSelect(withPrompt) {
        var s = document.createElement('select');
        if (withPrompt) { option(s, '', strings.status + '...'); }
        option(s, 'draft', strings.draft);
        option(s, 'published', strings.published);
        return s;
    }

    function fillAll() {
        allCategory.innerHTML = '';
        allStatus.innerHTML = '';
        option(allCategory, '', strings.category + '...');
        option(allCategory, '0', strings.noCategory);
        categories.forEach(function (c) { option(allCategory, String(c.id), c.name); });
        option(allStatus, '', strings.status + '...');
        option(allStatus, 'draft', strings.draft);
        option(allStatus, 'published', strings.published);
    }

    function showNotice(message) {
        notice.textContent = message || '';
        notice.hidden = !message;
    }

    function render(item) {
        // the result is one short word, so that a long title or a long reason never makes the row taller than it has to be
        var labels = { waiting: strings.waiting, sending: strings.sending, added: strings.added, failed: strings.notAdded };
        item.state.className = 'ebk-result is-' + item.status;
        item.state.innerHTML = '';
        if (item.link) {
            var a = document.createElement('a');
            a.href = item.link;
            a.textContent = labels[item.status];
            item.state.appendChild(a);
        } else {
            item.state.textContent = labels[item.status] || '';
        }
        item.name.textContent = item.title || item.file.name;
        item.reason.textContent = item.status === 'failed' ? item.message : '';
        item.reason.hidden = item.status !== 'failed';
        var locked = item.status !== 'waiting';
        item.category.disabled = locked;
        item.status_.disabled = locked;
    }

    function add(files) {
        var skipped = 0;
        Array.prototype.forEach.call(files, function (file) {
            if (items.some(function (i) { return i.file.name === file.name && i.file.size === file.size; })) {
                return;
            }
            if (items.length >= maxBooks) {
                skipped++;
                return;
            }
            var row = list.insertRow();
            var nameCell = row.insertCell();
            nameCell.className = 'ebk-bookname';
            var strong = document.createElement('strong');
            strong.textContent = file.name;
            var small = document.createElement('small');
            small.textContent = file.name + ' \u00b7 ' + size(file.size);
            var reason = document.createElement('small');
            reason.className = 'ebk-reason';
            reason.hidden = true;
            nameCell.appendChild(strong);
            nameCell.appendChild(small);
            nameCell.appendChild(reason);
            var catCell = row.insertCell();
            var statusCell = row.insertCell();
            var category = categorySelect(false);
            var status = statusSelect(false);
            catCell.appendChild(category);
            statusCell.appendChild(status);
            var state = row.insertCell();
            var tools = row.insertCell();
            var item = { file: file, row: row, state: state, name: strong, reason: reason, category: category, status_: status, status: 'waiting', message: '', title: '' };
            if (!/\.(pdf|epub)$/i.test(file.name)) {
                item.status = 'failed';
                item.message = strings.notBook;
            } else if (file.size > maxBytes) {
                item.status = 'failed';
                item.message = strings.tooBig;
            }
            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'ebk-linkbtn';
            remove.textContent = '×';
            remove.title = strings.remove;
            remove.setAttribute('aria-label', strings.remove);
            remove.addEventListener('click', function () {
                if (item.status === 'sending') { return; }
                items.splice(items.indexOf(item), 1);
                row.parentNode.removeChild(row);
                showNotice('');
                refresh();
            });
            tools.appendChild(remove);
            items.push(item);
            render(item);
        });
        showNotice(skipped > 0 ? strings.limit.replace('{n}', skipped) : '');
        refresh();
    }

    function refresh() {
        section.hidden = items.length === 0;
        count.textContent = items.length ? '(' + items.length + '/' + maxBooks + ')' : '';
        var waiting = items.filter(function (i) { return i.status === 'waiting'; }).length;
        start.disabled = running || waiting === 0;
        choose.disabled = running || items.length >= maxBooks;
    }

    function send(item) {
        item.status = 'sending';
        render(item);
        var data = new FormData();
        data.append('book_file', item.file, item.file.name);
        data.append('category_id', item.category.value);
        data.append('status', item.status_.value);
        data.append('batch', batch);
        if (document.getElementById('ebk-b-download').checked) { data.append('allow_download', '1'); }
        var mark = document.getElementById('ebk-b-watermark');
        if (mark.checked && !mark.disabled) { data.append('watermark', '1'); }
        data.append('token', root.getAttribute('data-token') || '');
        data.append('authentic_request', root.getAttribute('data-signature') || '');
        return fetch(root.getAttribute('data-url'), { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (answer) {
                if (answer && answer.ok) {
                    item.status = 'added';
                    item.title = answer.title;
                    item.link = 'index.php?r=adm/ebooks/edit&id=' + answer.id;
                } else {
                    item.status = 'failed';
                    item.message = (answer && answer.error) ? answer.error : strings.network;
                }
            })
            .catch(function () {
                item.status = 'failed';
                item.message = strings.network;
            })
            .then(function () { render(item); });
    }

    function run() {
        running = true;
        cancelled = false;
        start.disabled = true;
        stop.hidden = false;
        done.hidden = true;
        var queue = items.filter(function (i) { return i.status === 'waiting'; });
        var chain = Promise.resolve();
        queue.forEach(function (item) {
            chain = chain.then(function () {
                if (cancelled) {
                    return null;
                }
                return send(item);
            });
        });
        chain.then(function () {
            running = false;
            stop.hidden = true;
            var ok = items.filter(function (i) { return i.status === 'added'; }).length;
            var bad = items.filter(function (i) { return i.status === 'failed'; }).length;
            summary.textContent = (cancelled ? strings.cancelled + ' ' : '') + strings.summary.replace('{ok}', ok).replace('{bad}', bad);
            done.hidden = ok === 0;
            refresh();
        });
    }

    // the same category or status for every book that has not been sent yet
    allCategory.addEventListener('change', function () {
        if (allCategory.value === '') { return; }
        items.forEach(function (i) { if (i.status === 'waiting') { i.category.value = allCategory.value; } });
        allCategory.value = '';
    });
    allStatus.addEventListener('change', function () {
        if (allStatus.value === '') { return; }
        items.forEach(function (i) { if (i.status === 'waiting') { i.status_.value = allStatus.value; } });
        allStatus.value = '';
    });

    fillAll();
    choose.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () { add(input.files); input.value = ''; });
    start.addEventListener('click', run);
    stop.addEventListener('click', function () { cancelled = true; stop.hidden = true; });
    ['dragenter', 'dragover'].forEach(function (name) {
        drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
    });
    ['dragleave', 'drop'].forEach(function (name) {
        drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
    });
    drop.addEventListener('drop', function (e) { if (!running && e.dataTransfer && e.dataTransfer.files) { add(e.dataTransfer.files); } });
    drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (!choose.disabled) { input.click(); } } });
}());
