// The activities of a lesson made in the SCORM Builder: fill in the blanks, put in order, match pairs. The page holds them as plain fields (they work as a form
// without this script); this script adds the Check, Try again and Show the answers buttons, marks what is right, and tells the page what the learner scored.
// It is a file of the plugin: the LMS page gets it from the plugin (so the lesson itself carries no script, which the LMS's text editor would take out),
// and a SCORM package carries its own copy, where scorm-runtime.js reports the score to the LMS.
// No library, no network, nothing is stored; the right answers are in the page (as they are in any such activity), so this is practice, not a secret test.
(function (w) {
    'use strict';
    var doc = w.document;
    if (!doc || w.CCActivities) return;

    var listeners = [];
    var items = [];

    function norm(text) {
        var t = String(text || '').replace(/\s+/g, ' ').trim().toLowerCase();
        try { t = t.normalize('NFD').replace(/[̀-ͯ]/g, ''); } catch (e) { /* an old browser keeps the accents */ }
        return t;
    }
    function el(tag, attrs, text) {
        var n = doc.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
        if (text !== undefined) n.textContent = text;
        return n;
    }
    function label(node, key, fallback) {
        var v = node.getAttribute('data-l-' + key);
        return v || fallback;
    }
    function fill(text, n, total) { return String(text).replace('{n}', n).replace('{total}', total); }
    function each(list, fn) { Array.prototype.forEach.call(list, fn); }

    // ---- what the learner scored, over every activity of the page
    function summary() {
        var score = 0, max = 0, attempted = 0;
        items.forEach(function (it) {
            score += it.best;
            max += it.total;
            if (it.checked) attempted += 1;
        });
        return {score: score, max: max, activities: items.length, attempted: attempted, percent: max ? Math.round(score * 100 / max) : 0};
    }
    function changed() {
        var s = summary();
        listeners.forEach(function (fn) { try { fn(s); } catch (e) { /* a listener must not stop the page */ } });
    }

    // ---- the buttons and the result, the same for every kind
    function frame(node, kind) {
        var it = {node: node, kind: kind, total: 0, best: 0, checked: false, revealed: false};
        var result = el('p', {'class': 'cc-act-result', 'role': 'status', 'aria-live': 'polite'});
        var check = el('button', {'type': 'button', 'class': 'cc-act-btn'}, label(node, 'check', 'Check'));
        var retry = el('button', {'type': 'button', 'class': 'cc-act-btn is-quiet', 'hidden': ''}, label(node, 'retry', 'Try again'));
        var show = el('button', {'type': 'button', 'class': 'cc-act-btn is-quiet', 'hidden': ''}, label(node, 'solution', 'Show the answers'));
        var bar = el('div', {'class': 'cc-act-bar'});
        bar.appendChild(check); bar.appendChild(retry); bar.appendChild(show); bar.appendChild(result);
        node.appendChild(bar);
        it.ui = {check: check, retry: retry, show: show, result: result};
        return it;
    }
    function wire(it, impl) {
        var ui = it.ui, node = it.node;
        function after(right, total) {
            it.checked = true;
            if (!it.revealed && right > it.best) it.best = right;
            var done = right === total;
            ui.result.textContent = done ? label(node, 'all-right', 'All right.') : fill(label(node, 'result', 'You got {n} of {total} right.'), right, total);
            ui.result.className = 'cc-act-result' + (done ? ' is-done' : '');
            ui.retry.hidden = done;
            ui.show.hidden = done;
            ui.check.hidden = false;
            changed();
        }
        ui.check.addEventListener('click', function () { var r = impl.check(); after(r, it.total); });
        ui.retry.addEventListener('click', function () {
            it.revealed = false;
            impl.retry();
            ui.result.textContent = '';
            ui.retry.hidden = true;
            ui.show.hidden = true;
            ui.check.hidden = false;
            changed();
        });
        ui.show.addEventListener('click', function () {
            it.revealed = true;
            impl.reveal();
            ui.result.textContent = '';
            ui.show.hidden = true;
            ui.retry.hidden = false;
            ui.check.hidden = true;
        });
    }

    // ---- fill in the blanks
    function blanks(node) {
        var it = frame(node, 'blanks');
        var fields = [];
        each(node.querySelectorAll('.cc-blank'), function (f) {
            fields.push({node: f, answers: (f.getAttribute('data-answers') || '').split('|').map(norm).filter(Boolean), shown: (f.getAttribute('data-answers') || '').split('|')[0]});
        });
        it.total = fields.length;
        function ok(f) { return f.answers.indexOf(norm(f.node.value)) !== -1; }
        wire(it, {
            check: function () {
                var right = 0;
                fields.forEach(function (f) {
                    var good = ok(f);
                    if (good) right += 1;
                    f.node.classList.toggle('is-right', good);
                    f.node.classList.toggle('is-wrong', !good);
                    f.node.setAttribute('aria-invalid', good ? 'false' : 'true');
                });
                return right;
            },
            retry: function () {
                var first = null;
                fields.forEach(function (f) {
                    if (!f.node.classList.contains('is-right')) {
                        if (f.node.tagName === 'SELECT') f.node.selectedIndex = 0; else f.node.value = '';
                        f.node.classList.remove('is-wrong');
                        f.node.removeAttribute('aria-invalid');
                        f.node.disabled = false;
                        if (!first) first = f.node;
                    }
                });
                if (first) first.focus();
            },
            reveal: function () {
                fields.forEach(function (f) {
                    if (!ok(f)) {
                        if (f.node.tagName === 'SELECT') {
                            each(f.node.options, function (o, i) { if (norm(o.value || o.text) === norm(f.shown)) f.node.selectedIndex = i; });
                        } else {
                            f.node.value = f.shown;
                        }
                        f.node.classList.remove('is-wrong');
                        f.node.classList.add('is-right');
                    }
                });
            }
        });
        return it;
    }

    // ---- put in order
    function shuffle(list) {
        var a = list.slice();
        for (var i = a.length - 1; i > 0; i--) {
            var j = Math.floor(Math.random() * (i + 1));
            var t = a[i]; a[i] = a[j]; a[j] = t;
        }
        return a;
    }
    function sort(node) {
        var it = frame(node, 'sort');
        var ol = node.querySelector('.cc-sort-list');
        var rows = Array.prototype.slice.call(ol.children);
        it.total = rows.length;
        rows.forEach(function (li) {
            var text = el('span', {'class': 'cc-sort-text'}, li.textContent);
            li.textContent = '';
            li.appendChild(text);
            var up = el('button', {'type': 'button', 'class': 'cc-move', 'aria-label': label(node, 'move-up', 'Move up')}, '▲');
            var down = el('button', {'type': 'button', 'class': 'cc-move', 'aria-label': label(node, 'move-down', 'Move down')}, '▼');
            up.addEventListener('click', function () { move(li, -1, up); });
            down.addEventListener('click', function () { move(li, 1, down); });
            li.appendChild(up); li.appendChild(down);
        });
        function current() { return Array.prototype.slice.call(ol.children); }
        function edges() {
            var now = current();
            now.forEach(function (li, i) { li.querySelector('.cc-move').disabled = i === 0; li.querySelectorAll('.cc-move')[1].disabled = i === now.length - 1; });
        }
        function clear() { current().forEach(function (li) { li.classList.remove('is-right', 'is-wrong'); }); }
        function move(li, by, button) {
            var now = current();
            var i = now.indexOf(li), j = i + by;
            if (j < 0 || j >= now.length) return;
            if (by < 0) ol.insertBefore(li, now[j]); else ol.insertBefore(now[j], li);
            clear(); edges();
            // keep the focus on the button the learner pressed, or on its twin when that one is now at the end
            if (button.disabled) li.querySelectorAll('.cc-move')[by < 0 ? 1 : 0].focus(); else button.focus();
        }
        // a different order from the right one, so there is something to do
        var order = shuffle(rows);
        for (var tries = 0; tries < 10 && rows.length > 1 && order.every(function (li, i) { return li === rows[i]; }); tries++) order = shuffle(rows);
        order.forEach(function (li) { ol.appendChild(li); });
        edges();
        wire(it, {
            check: function () {
                var right = 0;
                current().forEach(function (li, i) {
                    var good = Number(li.getAttribute('data-pos')) === i + 1;
                    if (good) right += 1;
                    li.classList.toggle('is-right', good);
                    li.classList.toggle('is-wrong', !good);
                });
                return right;
            },
            retry: function () { clear(); },
            reveal: function () { rows.forEach(function (li) { ol.appendChild(li); }); clear(); edges(); current().forEach(function (li) { li.classList.add('is-right'); }); }
        });
        return it;
    }

    // ---- match pairs
    function match(node) {
        var it = frame(node, 'match');
        var picks = Array.prototype.slice.call(node.querySelectorAll('.cc-pick'));
        it.total = picks.length;
        function ok(p) { return norm(p.value) !== '' && norm(p.value) === norm(p.getAttribute('data-answer')); }
        wire(it, {
            check: function () {
                var right = 0;
                picks.forEach(function (p) {
                    var good = ok(p);
                    if (good) right += 1;
                    p.classList.toggle('is-right', good);
                    p.classList.toggle('is-wrong', !good);
                });
                return right;
            },
            retry: function () {
                var first = null;
                picks.forEach(function (p) {
                    if (!p.classList.contains('is-right')) { p.selectedIndex = 0; p.classList.remove('is-wrong'); if (!first) first = p; }
                });
                if (first) first.focus();
            },
            reveal: function () {
                picks.forEach(function (p) {
                    if (!ok(p)) {
                        each(p.options, function (o, i) { if (norm(o.value || o.text) === norm(p.getAttribute('data-answer'))) p.selectedIndex = i; });
                        p.classList.remove('is-wrong'); p.classList.add('is-right');
                    }
                });
            }
        });
        return it;
    }

    var KINDS = {blanks: blanks, sort: sort, match: match};
    function init() {
        each(doc.querySelectorAll('.cc-act[data-cc-activity]'), function (node) {
            if (node.getAttribute('data-cc-ready')) return;
            var make = KINDS[node.getAttribute('data-cc-activity')];
            if (!make) return;
            node.setAttribute('data-cc-ready', '1');
            try { items.push(make(node)); } catch (e) { /* an activity that cannot start stays a plain form */ }
        });
        if (items.length) changed();
    }

    w.CCActivities = {
        init: init,
        summary: summary,
        /** fn(summary) is called after every Check, Try again; summary: score, max, activities, attempted, percent */
        onChange: function (fn) { if (typeof fn === 'function') listeners.push(fn); },
        count: function () { return items.length; }
    };
    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', init); else init();
}(window));
