// Course Creator lesson editor, part 1: what everything else uses (texts, small helpers, icons, the line to the server, saving as the author works).
// The server rebuilds and checks everything it is sent; this script only draws the editor and sends what the author did.
(function (w) {
    'use strict';
    var root = document.getElementById('ccx');
    if (!root) return;
    var CCE = w.CCE = {};
    var cfg = {};
    try { cfg = JSON.parse(root.getAttribute('data-config') || '{}') || {}; } catch (e) { cfg = {}; }
    var texts = {};
    try { texts = JSON.parse(root.getAttribute('data-texts') || '{}') || {}; } catch (e) { texts = {}; }
    CCE.cfg = cfg;
    CCE.root = root;

    // the texts a person reads, in the language of the LMS (the page gives them; a text that is not given is shown in English)
    function tr(text, subs) {
        var out = Object.prototype.hasOwnProperty.call(texts, text) && texts[text] ? texts[text] : text;
        if (subs) Object.keys(subs).forEach(function (k) { out = out.split(k).join(String(subs[k])); });
        return out;
    }
    CCE.tr = tr;

    // ---- small helpers
    CCE.uid = function () {
        var a = new Uint8Array(4);
        (w.crypto || w.msCrypto).getRandomValues(a);
        return Array.prototype.map.call(a, function (n) { return ('0' + n.toString(16)).slice(-2); }).join('');
    };
    // el('div', {class: 'x', onclick: fn, 'aria-label': 'y'}, [child, 'text'])
    CCE.el = function (tag, attrs, kids) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            var v = attrs[k];
            if (v === null || v === undefined || v === false) return;
            if (k === 'class') node.className = v;
            else if (k.indexOf('on') === 0 && typeof v === 'function') node.addEventListener(k.slice(2), v);
            else if (k === 'text') node.textContent = v;
            else if (k === 'html') node.innerHTML = v;
            else node.setAttribute(k, v === true ? '' : v);
        });
        [].concat(kids || []).forEach(function (kid) {
            if (kid === null || kid === undefined || kid === false) return;
            node.appendChild(typeof kid === 'string' || typeof kid === 'number' ? document.createTextNode(String(kid)) : kid);
        });
        return node;
    };
    CCE.debounce = function (fn, ms) {
        var t = null;
        var f = function () { var a = arguments; clearTimeout(t); t = setTimeout(function () { fn.apply(null, a); }, ms); };
        f.cancel = function () { clearTimeout(t); };
        return f;
    };
    CCE.bytes = function (n) {
        if (n >= 1048576) return (Math.round(n / 104857.6) / 10) + ' MB';
        if (n >= 1024) return Math.round(n / 1024) + ' KB';
        return n + ' B';
    };
    CCE.mediaUrl = function (kind, key) {
        return 'index.php?r=alms/coursecreator/editormedia&id=' + encodeURIComponent(cfg.id) + '&kind=' + encodeURIComponent(kind) + '&k=' + encodeURIComponent(key);
    };

    // ---- icons (drawn here, no outside file): a 24x24 box of strokes
    var ICON = {
        grip: '<circle cx="9" cy="6" r="1.4"/><circle cx="15" cy="6" r="1.4"/><circle cx="9" cy="12" r="1.4"/><circle cx="15" cy="12" r="1.4"/><circle cx="9" cy="18" r="1.4"/><circle cx="15" cy="18" r="1.4"/>',
        up: '<path d="M6 15l6-6 6 6"/>', down: '<path d="M6 9l6 6 6-6"/>', plus: '<path d="M12 5v14M5 12h14"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>',
        copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>', trash: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/>',
        heading: '<path d="M6 5v14M18 5v14M6 12h12"/>', text: '<path d="M5 6h14M5 11h14M5 16h9"/>', list: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
        quote: '<path d="M6 17c0-4 1-7 4-8M14 17c0-4 1-7 4-8"/><path d="M5 17h5v-4H5zM13 17h5v-4h-5z"/>', divider: '<path d="M4 12h16"/>', callout: '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>',
        button: '<rect x="3" y="8" width="18" height="8" rx="3"/><path d="M9 12h6"/>', image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-8 8"/>',
        imagetext: '<rect x="3" y="5" width="8" height="8" rx="1"/><path d="M14 6h7M14 10h7M3 17h18"/>', video: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9l5 3-5 3z"/>',
        file: '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/>', columns: '<rect x="3" y="5" width="8" height="14" rx="1"/><rect x="13" y="5" width="8" height="14" rx="1"/>',
        accordion: '<rect x="4" y="4" width="16" height="5" rx="1"/><rect x="4" y="11" width="16" height="9" rx="1"/>', tabs: '<path d="M3 9h18v10H3zM3 9V6h6v3M9 9V6h6v3"/>',
        flipcards: '<rect x="4" y="6" width="9" height="12" rx="1.5"/><path d="M16 8l3 4-3 4"/>', steps: '<circle cx="6" cy="6" r="2"/><circle cx="6" cy="18" r="2"/><path d="M6 8v8M10 6h9M10 18h9"/>',
        check: '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/>', blanks: '<path d="M4 8h4M11 8h9M4 16h9M16 16h4"/><path d="M4 12h16" stroke-dasharray="2 2"/>', sort: '<path d="M8 5v14M5 16l3 3 3-3M16 19V5M13 8l3-3 3 3"/>', match: '<circle cx="6" cy="7" r="2"/><circle cx="18" cy="7" r="2"/><circle cx="6" cy="17" r="2"/><circle cx="18" cy="17" r="2"/><path d="M8 7h8M8 17h8"/>', bold: '<path d="M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z"/>', italic: '<path d="M10 5h8M6 19h8M14 5l-4 14"/>',
        underline: '<path d="M7 4v7a5 5 0 0 0 10 0V4M5 20h14"/>', link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        eraser: '<path d="M4 16l9-9 6 6-6 6H8zM9 21h11"/>', eye: '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>', upload: '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
        sparkles: '<path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>',
        alert: '<path d="M12 3l10 18H2zM12 10v5M12 18h.01"/>', menu: '<path d="M4 6h16M4 12h16M4 18h16"/>', chevright: '<path d="M9 6l6 6-6 6"/>', module: '<path d="M3 7l9-4 9 4-9 4zM3 12l9 4 9-4M3 17l9 4 9-4"/>',
        lesson: '<path d="M5 4h11l3 3v13H5z"/><path d="M8 11h8M8 15h8"/>', phone: '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/>', desktop: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
        undo: '<path d="M9 7L4 12l5 5M4 12h10a6 6 0 0 1 0 12"/>', lock: '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>', info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'
    };
    CCE.icon = function (name, size) {
        var s = size || 18;
        return CCE.el('span', {class: 'ccx-icon', 'aria-hidden': 'true', html: '<svg viewBox="0 0 24 24" width="' + s + '" height="' + s + '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + (ICON[name] || ICON.info) + '</svg>'});
    };
    CCE.iconButton = function (name, label, onclick, extra) {
        return CCE.el('button', {type: 'button', class: 'ccx-iconbtn' + (extra ? ' ' + extra : ''), title: label, 'aria-label': label, onclick: onclick}, [CCE.icon(name, 16)]);
    };

    // ---- the state of the editor
    var S = CCE.S = {rev: cfg.rev || 0, outline: cfg.outline || {title: '', description: '', objectives: [], modules: []}, lessons: {}, localLessons: {}, current: null, dirtyOutline: false, dirtyLessons: {}, locked: false, failed: null, queue: Promise.resolve(), busy: 0, onStatus: null};

    function status(kind, message) {
        S.status = {kind: kind, message: message || ''};
        if (S.onStatus) S.onStatus(S.status);
    }
    CCE.status = status;

    // ---- the line to the server: one request at a time, so that the rev the server wants is always the last one it gave
    function postForm(action, fields, onProgress) {
        return new Promise(function (resolve, reject) {
            var data = new FormData();
            data.append('token', cfg.token);
            data.append('authentic_request', cfg.signature);
            data.append('id', cfg.id);
            Object.keys(fields || {}).forEach(function (k) {
                var v = fields[k];
                if (v instanceof File) data.append(k, v, v.name);
                else if (v !== undefined && v !== null) data.append(k, v);
            });
            var xhr = new XMLHttpRequest();
            xhr.open('POST', 'index.php?r=alms/coursecreator/' + action, true);
            xhr.withCredentials = true;
            if (onProgress && xhr.upload) xhr.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(e.loaded, e.total); };
            xhr.onload = function () {
                var json = null;
                try { json = JSON.parse(xhr.responseText); } catch (e) { json = null; }
                if (xhr.status >= 200 && xhr.status < 300 && json && json.ok) return resolve(json);
                var err = new Error(json && json.message ? json.message : (xhr.status === 413 ? tr('The file is larger than this server accepts.') : tr('That could not be done right now. Please try again later.')));
                err.conflict = !!(json && json.conflict);
                err.status = xhr.status;
                reject(err);
            };
            xhr.onerror = function () { reject(new Error(tr('The connection was lost. Your latest changes are not saved yet.'))); };
            xhr.onabort = function () { reject(new Error(tr('Cancelled.'))); };
            xhr.send(data);
            if (onProgress) onProgress.xhr = xhr;
        });
    }
    function enqueue(job) {
        S.busy += 1;
        var run = S.queue.then(job);
        S.queue = run.catch(function () {}).then(function () { S.busy -= 1; });
        return run;
    }
    // for a request that is not a save (an upload): the same line
    CCE.send = function (action, fields, onProgress) {
        return enqueue(function () {
            if (S.locked) return Promise.reject(new Error(tr('This course was changed in another window. Reload the page.')));
            return postForm(action, fields, onProgress).then(function (json) {
                if (json.media && json.media.rev !== undefined) S.rev = json.media.rev;
                return json;
            });
        });
    };

    function lockOnConflict(err) {
        if (err && err.conflict) {
            S.locked = true;
            status('conflict', err.message);
        }
        return err;
    }

    // ---- saving as the author works
    // what is saved travels as one base64 field: the LMS filters every value of a request, which would spoil the text of a lesson
    function pack(data) {
        var bytes = new TextEncoder().encode(JSON.stringify(data));
        var binary = '';
        for (var i = 0; i < bytes.length; i += 8192) binary += String.fromCharCode.apply(null, bytes.subarray(i, i + 8192));
        return w.btoa(binary);
    }
    function outlinePayload() {
        return pack({
            title: S.outline.title, description: S.outline.description, objectives: S.outline.objectives, lock: !!S.outline.lock,
            modules: S.outline.modules.map(function (m) { return {title: m.title, lessons: m.lessons.map(function (l) { return {lid: l.lid, title: l.title, summary: l.summary || ''}; })}; })
        });
    }
    function saveAll() {
        return enqueue(function () {
            if (S.locked) return Promise.resolve();
            // what this save is about to send; what the server did not confirm is waiting again if it fails
            var waiting = {outline: S.dirtyOutline, lessons: Object.keys(S.dirtyLessons)};
            var steps = Promise.resolve();
            if (waiting.outline) {
                S.dirtyOutline = false;
                steps = steps.then(function () {
                    return postForm('editorsave', {what: 'outline', rev: S.rev, payload: outlinePayload()}).then(function (json) { S.rev = json.rev; waiting.outline = false; });
                });
            }
            waiting.lessons.forEach(function (lid) {
                steps = steps.then(function () {
                    var l = S.lessons[lid];
                    if (!l || !S.dirtyLessons[lid]) { waiting.lessons = waiting.lessons.filter(function (x) { return x !== lid; }); return null; }
                    delete S.dirtyLessons[lid];
                    return postForm('editorsave', {what: 'lesson', rev: S.rev, payload: pack({lid: lid, title: l.title, summary: l.summary || '', blocks: l.blocks})}).then(function (json) {
                        S.rev = json.lesson.rev;
                        l.problems = json.lesson.problems;
                        l.media = json.lesson.media;
                        waiting.lessons = waiting.lessons.filter(function (x) { return x !== lid; });
                        if (CCE.onSaved) CCE.onSaved(lid, json.lesson);
                    });
                });
            });
            return steps.then(function () {
                if (S.dirtyOutline || Object.keys(S.dirtyLessons).length) return null;
                S.failed = null;
                status('saved');
                return null;
            }).catch(function (err) {
                lockOnConflict(err);
                if (waiting.outline) S.dirtyOutline = true;
                waiting.lessons.forEach(function (lid) { S.dirtyLessons[lid] = true; });
                S.failed = err;
                if (!S.locked) status('error', err.message);
                throw err;
            });
        });
    }
    var later = CCE.debounce(function () { saveAll().catch(function () {}); }, 800);
    function pending() {
        if (S.locked) return;
        status('pending');
        later();
    }
    CCE.changedOutline = function () { S.dirtyOutline = true; pending(); };
    CCE.changedLesson = function (lid) { S.dirtyLessons[lid] = true; pending(); };
    // saves everything that is waiting, now; resolves when the server has it
    CCE.flush = function () {
        later.cancel();
        if (S.locked) return Promise.reject(new Error(tr('This course was changed in another window. Reload the page.')));
        if (!S.dirtyOutline && !Object.keys(S.dirtyLessons).length && !S.busy) return Promise.resolve();
        status('saving');
        return saveAll();
    };
    CCE.retry = function () { status('saving'); return saveAll().catch(function () {}); };
    w.addEventListener('beforeunload', function (event) {
        if (S.locked || (!S.dirtyOutline && !Object.keys(S.dirtyLessons).length && !S.busy)) return undefined;
        event.preventDefault();
        event.returnValue = '';
        return '';
    });
    // the first save of what is waiting is sent when the page is hidden, so that closing a tab loses as little as it can
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden' && (S.dirtyOutline || Object.keys(S.dirtyLessons).length)) CCE.flush().catch(function () {}); });
    CCE.lockOnConflict = lockOnConflict;
    CCE.postForm = postForm;
}(window));
