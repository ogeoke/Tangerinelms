/*
 * Add many books: the chosen files are sent one after the other to the server (each one is a book of its own), with a line and a result for each file.
 * A file that fails does not stop the others. Nothing is sent until the administrator presses "Add the books".
 */
(function () {
    'use strict';

    var root = document.getElementById('ebk-bulk');
    if (!root) {
        return;
    }
    var strings = JSON.parse(root.getAttribute('data-strings') || '{}');
    var maxBytes = (parseInt(root.getAttribute('data-max-mb'), 10) || 100) * 1048576;
    var input = document.getElementById('ebk-b-files');
    var drop = document.getElementById('ebk-drop');
    var list = document.getElementById('ebk-b-list');
    var wrap = document.getElementById('ebk-b-listwrap');
    var start = document.getElementById('ebk-b-start');
    var stop = document.getElementById('ebk-b-stop');
    var done = document.getElementById('ebk-b-done');
    var summary = document.getElementById('ebk-b-summary');
    var items = [];
    var running = false;
    var cancelled = false;

    function size(bytes) {
        return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function render(item) {
        item.state.className = 'ebk-result is-' + item.status;
        item.state.textContent = item.message || strings.waiting;
        if (item.link) {
            item.state.innerHTML = '';
            var a = document.createElement('a');
            a.href = item.link;
            a.textContent = item.message;
            item.state.appendChild(a);
        }
    }

    function add(files) {
        Array.prototype.forEach.call(files, function (file) {
            if (items.some(function (i) { return i.file.name === file.name && i.file.size === file.size && i.status !== 'failed'; })) {
                return;
            }
            var row = list.insertRow();
            var name = row.insertCell();
            name.textContent = file.name;
            row.insertCell().textContent = size(file.size);
            var state = row.insertCell();
            var tools = row.insertCell();
            var item = { file: file, row: row, state: state, status: 'waiting', message: '' };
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
                if (running && item.status === 'sending') { return; }
                items.splice(items.indexOf(item), 1);
                row.parentNode.removeChild(row);
                refresh();
            });
            tools.appendChild(remove);
            items.push(item);
            render(item);
        });
        refresh();
    }

    function refresh() {
        wrap.hidden = items.length === 0;
        var waiting = items.filter(function (i) { return i.status === 'waiting'; }).length;
        start.disabled = running || waiting === 0;
    }

    function field(name) {
        var el = document.getElementById(name);
        return el ? el : null;
    }

    function send(item) {
        item.status = 'sending';
        item.message = strings.sending;
        render(item);
        var data = new FormData();
        data.append('book_file', item.file, item.file.name);
        data.append('category_id', field('ebk-b-category').value);
        data.append('status', field('ebk-b-status').value);
        if (field('ebk-b-download').checked) { data.append('allow_download', '1'); }
        if (field('ebk-b-watermark').checked && !field('ebk-b-watermark').disabled) { data.append('watermark', '1'); }
        data.append('token', root.getAttribute('data-token') || '');
        data.append('authentic_request', root.getAttribute('data-signature') || '');
        return fetch(root.getAttribute('data-url'), { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (answer) {
                if (answer && answer.ok) {
                    item.status = 'added';
                    item.message = strings.added + ': ' + answer.title;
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

    input.addEventListener('change', function () { add(input.files); input.value = ''; });
    start.addEventListener('click', run);
    stop.addEventListener('click', function () { cancelled = true; stop.hidden = true; });
    ['dragenter', 'dragover'].forEach(function (name) {
        drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
    });
    ['dragleave', 'drop'].forEach(function (name) {
        drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
    });
    drop.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files) { add(e.dataTransfer.files); } });
    drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
}());
