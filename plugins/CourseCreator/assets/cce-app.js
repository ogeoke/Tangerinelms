// Course Creator lesson editor, part 3: the screen. The outline on the left, the lesson's blocks in the middle, the preview as a learner sees it, and the
// buttons that make the course. Everything the author does is kept in CCE.S and saved by cce-core.js a moment after the last change.
(function (w) {
    'use strict';
    var CCE = w.CCE;
    var root = document.getElementById('ccx');
    if (!CCE || !root) return;
    var el = CCE.el;
    var tr = CCE.tr;
    var S = CCE.S;
    var cfg = CCE.cfg;
    var T = CCE.types;
    var MAX_MODULES = 10;
    var MAX_LESSONS = 8;
    var app = document.getElementById('ccx-app');

    var ui = {};   // the pieces of the screen the code goes back to

    // ---- the lesson being edited
    function lessonOf(lid) { return S.lessons[lid]; }
    function currentLesson() { return S.current && S.current !== 'details' ? lessonOf(S.current) : null; }
    function findLesson(lid) {
        for (var m = 0; m < S.outline.modules.length; m++) for (var l = 0; l < S.outline.modules[m].lessons.length; l++) if (S.outline.modules[m].lessons[l].lid === lid) return {m: m, l: l, lesson: S.outline.modules[m].lessons[l]};
        return null;
    }
    function lessonCount() { return S.outline.modules.reduce(function (n, m) { return n + m.lessons.length; }, 0); }
    function load(lid) {
        if (S.lessons[lid]) return Promise.resolve(S.lessons[lid]);
        return fetch('index.php?r=alms/coursecreator/editorlesson&id=' + encodeURIComponent(cfg.id) + '&lid=' + encodeURIComponent(lid), {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (json) {
            if (!json.ok) throw new Error(json.message || tr('That lesson could not be opened.'));
            var l = json.lesson;
            l.blocks = l.blocks.map(CCE.fill).filter(Boolean);
            S.lessons[lid] = l;
            if (l.rev > S.rev) S.rev = l.rev;
            return l;
        });
    }

    // ---- the top bar and its status
    function buildTop() {
        var title = CCE.ui.textInput(S.outline.title, function (v) { S.outline.title = v; CCE.changedOutline(); }, {max: 120, label: tr('Title of the course'), placeholder: tr('Title of the course')});
        title.classList.add('ccx-coursetitle');
        ui.status = el('span', {class: 'ccx-status', role: 'status', 'aria-live': 'polite'});
        ui.retry = el('button', {type: 'button', class: 'ccx-link', hidden: true, text: tr('Try again'), onclick: function () { CCE.retry(); }});
        ui.top = el('div', {class: 'ccx-top'}, [title, el('span', {class: 'ccx-grow'}), ui.status, ui.retry,
            el('button', {type: 'button', class: 'ccx-btn', title: tr('See the lessons as a learner will see them. Nothing is changed.'), onclick: function () { openPreview(); }}, [CCE.icon('eye', 16), ' ' + tr('Preview')]),
            cfg.scorm ? el('button', {type: 'button', class: 'ccx-btn', title: tr('Download the lessons as a SCORM package, to use anywhere. Nothing is added to the course.'), onclick: exportScorm}, [CCE.icon('upload', 16), ' ' + tr('Export as SCORM')]) : null,
            el('button', {type: 'button', class: 'ccx-btn is-primary', onclick: createCourse, text: cfg.replace ? tr('Update the item in the course') : (cfg.into ? tr('Add to the course') : tr('Create the course')), title: cfg.replace ? tr('Replace the lessons of this item with these. The item keeps its place and settings.') : (cfg.into ? tr('Add these lessons to the course as one SCORM item. Nothing is added until you confirm.') : tr('Create the course from these lessons. Nothing is created until you confirm.'))})]);
        S.onStatus = function (st) {
            var map = {saved: tr('All changes saved'), saving: tr('Saving…'), pending: tr('Unsaved changes…'), error: st.message || tr('Not saved'), conflict: ''};
            ui.status.textContent = map[st.kind] || '';
            ui.status.className = 'ccx-status is-' + st.kind;
            ui.retry.hidden = st.kind !== 'error';
            if (st.kind === 'conflict') showConflict(st.message);
        };
        return ui.top;
    }
    function showConflict(message) {
        if (ui.conflict) return;
        ui.conflict = el('div', {class: 'ccx-modal', role: 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': 'ccx-conflict-title'}, [el('div', {class: 'ccx-dialog'}, [
            el('h2', {id: 'ccx-conflict-title', text: tr('This course was changed somewhere else')}), el('p', {text: message}),
            el('p', {text: tr('Your latest changes in this window were not saved, so that the other changes are not lost. Reload to see the latest version.')}),
            el('button', {type: 'button', class: 'ccx-btn is-primary', text: tr('Reload the page'), onclick: function () { S.locked = true; w.onbeforeunload = null; w.location.reload(); }})])]);
        document.body.appendChild(ui.conflict);
    }

    // ---- the outline
    function buildSide() {
        ui.outline = el('div', {class: 'ccx-outline'});
        // the lock switch is always in view, under Course details: learners finish each lesson before the next one opens
        var lockBox = el('input', {type: 'checkbox', id: 'ccx-lock', 'aria-label': tr('Lock the lessons in order')});
        lockBox.checked = S.outline.lock !== false && !!S.outline.lock;
        lockBox.addEventListener('change', function () { S.outline.lock = lockBox.checked; CCE.changedOutline(); });
        var lockRow = el('label', {class: 'ccx-check ccx-lockrow'}, [lockBox, el('span', {}, [CCE.icon('lock', 14), ' ' + tr('Lock the lessons in order'), CCE.tip(tr('Learners must finish each lesson before the next one opens, in the menu and with the Next button. They can always go back. Works with SCORM 1.2 packages, the kind this builder makes.'))])]);
        ui.side = el('aside', {class: 'ccx-side', 'aria-label': tr('Course outline')}, [
            el('button', {type: 'button', class: 'ccx-sidebtn', id: 'ccx-details-btn', onclick: function () { select('details'); }}, [CCE.icon('info', 16), ' ' + tr('Course details')]),
            lockRow,
            ui.outline,
            el('button', {type: 'button', class: 'ccx-btn is-quiet', onclick: addModule}, [CCE.icon('plus', 14), ' ' + tr('Add a module')])]);
        return ui.side;
    }
    function renderOutline() {
        ui.outline.textContent = '';
        document.getElementById('ccx-details-btn').classList.toggle('is-on', S.current === 'details');
        S.outline.modules.forEach(function (mod, mi) {
            var head = el('div', {class: 'ccx-modhead', 'data-module': mi}, [
                el('button', {type: 'button', class: 'ccx-grip', draggable: 'true', title: tr('Drag to move the module'), 'aria-label': tr('Drag to move the module')}, [CCE.icon('grip', 14)]),
                CCE.ui.textInput(mod.title, function (v) { mod.title = v; CCE.changedOutline(); }, {max: 120, label: tr('Module {n} title', {'{n}': mi + 1}), placeholder: tr('Title of the module')}),
                CCE.iconButton('up', tr('Move the module up'), function () { moveModule(mi, -1); }), CCE.iconButton('down', tr('Move the module down'), function () { moveModule(mi, 1); }),
                CCE.iconButton('trash', tr('Remove the module'), function () { removeModule(mi); })]);
            head.firstChild.addEventListener('dragstart', function (e) { startDrag(e, 'module:' + mi, head.parentNode); });
            head.firstChild.addEventListener('dragend', endDrag);
            var list = el('ul', {class: 'ccx-lessons', 'data-module': mi});
            mod.lessons.forEach(function (les, li) {
                var row = el('li', {class: 'ccx-lesson' + (S.current === les.lid ? ' is-on' : ''), 'data-lid': les.lid}, [
                    el('button', {type: 'button', class: 'ccx-grip', draggable: 'true', title: tr('Drag to move the lesson'), 'aria-label': tr('Drag to move the lesson')}, [CCE.icon('grip', 14)]),
                    el('button', {type: 'button', class: 'ccx-lessonbtn', onclick: function () { select(les.lid); }, 'aria-current': S.current === les.lid ? 'true' : null}, [
                        el('span', {class: 'ccx-lessonno', text: (mi + 1) + '.' + (li + 1)}), el('span', {class: 'ccx-lessontitle', text: les.title || tr('Untitled lesson')}), les.written ? null : el('span', {class: 'ccx-dot', title: tr('Not written yet')})]),
                    CCE.iconButton('up', tr('Move the lesson up'), function () { moveLesson(les.lid, -1); }), CCE.iconButton('down', tr('Move the lesson down'), function () { moveLesson(les.lid, 1); }),
                    CCE.iconButton('trash', tr('Remove the lesson'), function () { removeLesson(les.lid); })]);
                row.firstChild.addEventListener('dragstart', function (e) { startDrag(e, 'lesson:' + les.lid, row); });
                row.firstChild.addEventListener('dragend', endDrag);
                list.appendChild(row);
            });
            list.appendChild(el('li', {class: 'ccx-addlesson'}, [el('button', {type: 'button', class: 'ccx-link', onclick: function () { addLesson(mi); }}, [CCE.icon('plus', 14), ' ' + tr('Add a lesson')])]));
            ui.outline.appendChild(el('section', {class: 'ccx-module'}, [head, list]));
        });
    }
    function say(message) {
        if (!ui.toast) { ui.toast = el('div', {class: 'ccx-toast', role: 'status'}); document.body.appendChild(ui.toast); }
        ui.toast.textContent = message;
        ui.toast.classList.add('is-on');
        clearTimeout(say.t);
        say.t = setTimeout(function () { ui.toast.classList.remove('is-on'); }, 4200);
    }
    function addModule() {
        if (S.outline.modules.length >= MAX_MODULES) return say(tr('A course can have up to {n} modules.', {'{n}': MAX_MODULES}));
        var lid = CCE.uid();
        S.outline.modules.push({title: tr('New module'), lessons: [{lid: lid, title: tr('New lesson'), summary: '', written: false}]});
        S.lessons[lid] = {lid: lid, title: tr('New lesson'), summary: '', blocks: [], problems: [], media: {image: [], video: [], file: []}, rev: S.rev, local: true};
        CCE.changedOutline();
        select(lid, true);
    }
    function addLesson(mi) {
        if (S.outline.modules[mi].lessons.length >= MAX_LESSONS) return say(tr('A module can have up to {n} lessons.', {'{n}': MAX_LESSONS}));
        var lid = CCE.uid();
        S.outline.modules[mi].lessons.push({lid: lid, title: tr('New lesson'), summary: '', written: false});
        S.lessons[lid] = {lid: lid, title: tr('New lesson'), summary: '', blocks: [], problems: [], media: {image: [], video: [], file: []}, rev: S.rev, local: true};
        CCE.changedOutline();
        select(lid, true);
    }
    function removeLesson(lid) {
        var f = findLesson(lid);
        if (!f) return;
        if (lessonCount() <= 1) return say(tr('A course needs at least one lesson.'));
        if (!w.confirm(tr('Remove the lesson "{title}" and everything in it?', {'{title}': f.lesson.title || tr('Untitled lesson')}))) return;
        S.outline.modules[f.m].lessons.splice(f.l, 1);
        delete S.lessons[lid];
        delete S.dirtyLessons[lid];
        if (S.current === lid) { var first = S.outline.modules.reduce(function (a, m) { return a || (m.lessons[0] && m.lessons[0].lid); }, null); S.current = null; CCE.changedOutline(); select(first || 'details'); return; }
        CCE.changedOutline();
        renderOutline();
    }
    function removeModule(mi) {
        var mod = S.outline.modules[mi];
        if (lessonCount() - mod.lessons.length < 1) return say(tr('A course needs at least one lesson.'));
        if (!w.confirm(tr('Remove the module "{title}" with its {n} lessons?', {'{title}': mod.title, '{n}': mod.lessons.length}))) return;
        var wasCurrent = mod.lessons.some(function (l) { return l.lid === S.current; });
        mod.lessons.forEach(function (l) { delete S.lessons[l.lid]; delete S.dirtyLessons[l.lid]; });
        S.outline.modules.splice(mi, 1);
        CCE.changedOutline();
        if (wasCurrent) { S.current = null; var first = S.outline.modules.reduce(function (a, m) { return a || (m.lessons[0] && m.lessons[0].lid); }, null); select(first || 'details'); } else renderOutline();
    }
    function moveModule(mi, d) {
        var to = mi + d;
        if (to < 0 || to >= S.outline.modules.length) return;
        S.outline.modules.splice(to, 0, S.outline.modules.splice(mi, 1)[0]);
        CCE.changedOutline(); renderOutline();
    }
    function moveLesson(lid, d) {
        var f = findLesson(lid);
        if (!f) return;
        var list = S.outline.modules[f.m].lessons;
        var to = f.l + d;
        if (to >= 0 && to < list.length) { list.splice(to, 0, list.splice(f.l, 1)[0]); }
        else {
            // past the end of a module: into the next (or the one before)
            var nm = f.m + (d > 0 ? 1 : -1);
            if (nm < 0 || nm >= S.outline.modules.length) return;
            if (S.outline.modules[nm].lessons.length >= MAX_LESSONS) return say(tr('A module can have up to {n} lessons.', {'{n}': MAX_LESSONS}));
            var item = list.splice(f.l, 1)[0];
            if (d > 0) S.outline.modules[nm].lessons.unshift(item); else S.outline.modules[nm].lessons.push(item);
        }
        CCE.changedOutline(); renderOutline();
    }

    // ---- dragging (the outline and the blocks); a drag carries only its own kind of text, nothing from outside is accepted as a block
    var drag = null;
    function startDrag(e, what, node) {
        drag = what;
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', 'ccx:' + what); } catch (err) { /* some browsers need a value */ }
        if (e.dataTransfer.setDragImage && node) e.dataTransfer.setDragImage(node, 12, 12);
        setTimeout(function () { if (node) node.classList.add('is-dragging'); }, 0);
        root.classList.add('is-dragging');
    }
    function endDrag() {
        drag = null;
        root.classList.remove('is-dragging');
        root.querySelectorAll('.is-dragging, .is-dropbefore, .is-dropafter, .is-droptarget').forEach(function (n) { n.classList.remove('is-dragging', 'is-dropbefore', 'is-dropafter', 'is-droptarget'); });
        if (ui.dropline) ui.dropline.hidden = true;
    }
    function bindOutlineDrop() {
        ui.outline.addEventListener('dragover', function (e) {
            if (!drag || (drag.indexOf('lesson:') !== 0 && drag.indexOf('module:') !== 0)) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            ui.outline.querySelectorAll('.is-dropbefore, .is-dropafter, .is-droptarget').forEach(function (n) { n.classList.remove('is-dropbefore', 'is-dropafter', 'is-droptarget'); });
            var t = e.target.closest ? e.target : e.target.parentNode;
            if (drag.indexOf('lesson:') === 0) {
                var row = t.closest('.ccx-lesson');
                if (row) { var r = row.getBoundingClientRect(); row.classList.add(e.clientY < r.top + r.height / 2 ? 'is-dropbefore' : 'is-dropafter'); return; }
                var mod = t.closest('.ccx-module');
                if (mod) mod.classList.add('is-droptarget');
            } else {
                var m = t.closest('.ccx-module');
                if (m) { var rr = m.getBoundingClientRect(); m.classList.add(e.clientY < rr.top + rr.height / 2 ? 'is-dropbefore' : 'is-dropafter'); }
            }
        });
        ui.outline.addEventListener('drop', function (e) {
            if (!drag) return;
            e.preventDefault();
            var t = e.target.closest ? e.target : e.target.parentNode;
            var what = drag;
            var before = function (n, y) { var r = n.getBoundingClientRect(); return y < r.top + r.height / 2; };
            if (what.indexOf('lesson:') === 0) {
                var lid = what.slice(7);
                var f = findLesson(lid);
                if (!f) return endDrag();
                var row = t.closest('.ccx-lesson');
                var modEl = t.closest('.ccx-module');
                var targetMi = modEl ? Array.prototype.indexOf.call(ui.outline.children, modEl) : -1;
                if (targetMi < 0) return endDrag();
                var item = S.outline.modules[f.m].lessons.splice(f.l, 1)[0];
                var list = S.outline.modules[targetMi].lessons;
                if (list.length >= MAX_LESSONS && targetMi !== f.m) { S.outline.modules[f.m].lessons.splice(f.l, 0, item); endDrag(); return say(tr('A module can have up to {n} lessons.', {'{n}': MAX_LESSONS})); }
                var idx = list.length;
                if (row) { var rl = row.getAttribute('data-lid'); var at = list.map(function (x) { return x.lid; }).indexOf(rl); idx = at < 0 ? list.length : (before(row, e.clientY) ? at : at + 1); }
                list.splice(idx, 0, item);
            } else if (what.indexOf('module:') === 0) {
                var from = parseInt(what.slice(7), 10);
                var overEl = t.closest('.ccx-module');
                if (!overEl) return endDrag();
                var over = Array.prototype.indexOf.call(ui.outline.children, overEl);
                var moved = S.outline.modules.splice(from, 1)[0];
                var pos = over > from ? over - 1 : over;
                if (!before(overEl, e.clientY)) pos += 1;
                S.outline.modules.splice(Math.max(0, Math.min(pos, S.outline.modules.length)), 0, moved);
            }
            endDrag();
            CCE.changedOutline();
            renderOutline();
        });
    }

    // ---- selecting a lesson and drawing it
    function select(lid, fresh) {
        S.current = lid;
        renderOutline();
        ui.main.textContent = '';
        if (lid === 'details') { ui.main.appendChild(detailsView()); return; }
        ui.main.appendChild(el('p', {class: 'ccx-loading', text: tr('Opening the lesson…')}));
        var wanted = lid;
        load(lid).then(function (l) {
            if (S.current !== wanted) return;
            drawLesson(l, fresh);
        }).catch(function (err) {
            if (S.current !== wanted) return;
            ui.main.textContent = '';
            ui.main.appendChild(el('p', {class: 'ccx-error', role: 'alert', text: err.message}));
        });
    }
    function detailsView() {
        var desc = el('textarea', {class: 'ccx-textarea', rows: '6', maxlength: '1500', 'aria-label': tr('Description')});
        desc.value = S.outline.description || '';
        desc.addEventListener('input', function () { S.outline.description = desc.value; CCE.changedOutline(); });
        var obj = el('textarea', {class: 'ccx-textarea', rows: '5', 'aria-label': tr('Learning objectives')});
        obj.value = (S.outline.objectives || []).join('\n');
        obj.addEventListener('input', function () { S.outline.objectives = obj.value.split(/\n/).map(function (x) { return x.trim(); }).filter(Boolean); CCE.changedOutline(); });
        return el('div', {class: 'ccx-details'}, [el('h2', {text: tr('Course details')}),
            CCE.ui.field(tr('Description'), desc, tr('Shown in the course catalogue. A blank line starts a new paragraph.')),
            CCE.ui.field(tr('Learning objectives'), obj, tr('One on each line.')),
            cfg.sources === false ? el('p', {class: 'ccx-hint', text: tr('The AI wrote from general knowledge, so check the facts.')}) : null]);
    }
    function drawLesson(l) {
        ui.main.textContent = '';
        var f = findLesson(l.lid);
        var title = CCE.ui.textInput(l.title, function (v) { l.title = v; if (f) f.lesson.title = v; var node = ui.outline.querySelector('[data-lid="' + l.lid + '"] .ccx-lessontitle'); if (node) node.textContent = v || tr('Untitled lesson'); CCE.changedLesson(l.lid); CCE.changedOutline(); }, {big: true, max: 120, label: tr('Title of the lesson'), placeholder: tr('Title of the lesson')});
        title.classList.add('ccx-lessontitleinput');
        var summary = CCE.ui.textInput(l.summary || '', function (v) { l.summary = v; if (f) f.lesson.summary = v; CCE.changedLesson(l.lid); CCE.changedOutline(); }, {max: 300, label: tr('What this lesson teaches'), placeholder: tr('What this lesson teaches, in one sentence (optional)')});
        ui.blocks = el('div', {class: 'ccx-blocks'});
        ui.dropline = el('div', {class: 'ccx-dropline', hidden: true});
        ui.main.appendChild(el('div', {class: 'ccx-lessonhead'}, [title, summary,
            el('div', {class: 'ccx-lessonactions'}, [cfg.aiWrite ? el('button', {type: 'button', class: 'ccx-btn', onclick: function () { writeWithAi(l); }}, [CCE.icon('sparkles', 16), ' ' + tr('Write this lesson with AI')]) : null,
                el('button', {type: 'button', class: 'ccx-btn', onclick: function () { openPreview(); }}, [CCE.icon('eye', 16), ' ' + tr('Preview this lesson')])])]));
        ui.main.appendChild(ui.blocks);
        ui.main.appendChild(ui.dropline);
        ui.main.appendChild(el('div', {class: 'ccx-addbar'}, [el('button', {type: 'button', class: 'ccx-btn is-primary', onclick: function (e) { openPicker(e.currentTarget, l.blocks.length); }}, [CCE.icon('plus', 16), ' ' + tr('Add a block')]),
            el('span', {class: 'ccx-hint', text: tr('Or drop a picture, a video or a file here.')})]));
        renderBlocks(l);
        bindCanvas(l);
        if (title.value === tr('New lesson')) { title.focus(); title.select(); }
    }

    // ---- the blocks of a lesson
    function renderBlocks(l, focusId) {
        ui.blocks.textContent = '';
        if (!l.blocks.length) {
            ui.blocks.appendChild(el('div', {class: 'ccx-empty'}, [el('h3', {text: tr('Start building the lesson')}), el('p', {text: tr('A lesson is made of blocks: text, pictures, videos, lists, tabs and more. Add the first one.')}),
                el('div', {class: 'ccx-quick'}, ['text', 'heading', 'image', 'video', 'list'].map(function (t) {
                    return el('button', {type: 'button', class: 'ccx-btn', onclick: function () { addBlock(l, t, 0); }}, [CCE.icon(T[t].icon, 16), ' ' + T[t].label]);
                }))]));
            return;
        }
        l.blocks.forEach(function (b, i) {
            ui.blocks.appendChild(inserter(l, i));
            ui.blocks.appendChild(blockCard(l, b, i));
        });
        ui.blocks.appendChild(inserter(l, l.blocks.length));
        markProblems(l);
        if (focusId) {
            var card = ui.blocks.querySelector('[data-id="' + focusId + '"]');
            if (card) { var first = card.querySelector('.ccx-rich, input:not([type=checkbox]), textarea, select, .ccx-drop'); if (first) first.focus(); card.scrollIntoView({block: 'nearest', behavior: 'smooth'}); }
        }
    }
    function inserter(l, index) {
        return el('div', {class: 'ccx-inserter'}, [el('button', {type: 'button', class: 'ccx-insertbtn', title: tr('Add a block here'), 'aria-label': tr('Add a block here'), onclick: function (e) { openPicker(e.currentTarget, index); }}, [CCE.icon('plus', 14)])]);
    }
    function blockCard(l, b, i) {
        var t = T[b.type];
        var body = el('div', {class: 'ccx-blockbody'});
        var card = el('div', {class: 'ccx-block', 'data-id': b.id, 'data-type': b.type, role: 'group', 'aria-label': tr('Block {n}: {type}', {'{n}': i + 1, '{type}': t.label})});
        var ctx = {lid: l.lid, node: card, lesson: function () { return l; },
            changed: function () { CCE.changedLesson(l.lid); var n = card.querySelector('.ccx-problem'); if (n) { n.hidden = true; card.classList.remove('has-problem'); } l.written = true; var f = findLesson(l.lid); if (f && !f.lesson.written) { f.lesson.written = true; renderOutlineKeepFocus(); } },
            rerender: function () { fillBody(); }};
        function fillBody() {
            body.textContent = '';
            t.edit(b, ctx).forEach(function (n) { if (n) body.appendChild(n); });
        }
        var grip = el('button', {type: 'button', class: 'ccx-grip', draggable: 'true', title: tr('Drag to move the block'), 'aria-label': tr('Drag to move the block')}, [CCE.icon('grip', 16)]);
        grip.addEventListener('dragstart', function (e) { startDrag(e, 'block:' + b.id, card); });
        grip.addEventListener('dragend', endDrag);
        var head = el('div', {class: 'ccx-blockhead'}, [grip, CCE.icon(t.icon, 16), el('span', {class: 'ccx-blocktype', text: t.label}), el('span', {class: 'ccx-grow'}),
            CCE.iconButton('up', tr('Move the block up'), function () { moveBlock(l, b.id, -1); }), CCE.iconButton('down', tr('Move the block down'), function () { moveBlock(l, b.id, 1); }),
            CCE.iconButton('copy', tr('Duplicate the block'), function () { duplicateBlock(l, b.id); }), CCE.iconButton('trash', tr('Remove the block'), function () { removeBlock(l, b.id); })]);
        card.appendChild(head);
        card.appendChild(el('p', {class: 'ccx-problem', hidden: true}));
        card.appendChild(body);
        fillBody();
        return card;
    }
    function renderOutlineKeepFocus() {
        var a = document.activeElement;
        renderOutline();
        if (a && a.focus && document.body.contains(a)) a.focus();
    }
    function markProblems(l) {
        var by = {};
        (l.problems || []).forEach(function (p) { by[p[0]] = p[1]; });
        ui.blocks.querySelectorAll('.ccx-block').forEach(function (card) {
            var why = by[card.getAttribute('data-id')];
            var note = card.querySelector('.ccx-problem');
            card.classList.toggle('has-problem', !!why);
            if (note) { note.hidden = !why; note.textContent = why ? tr('Not in the lesson yet: {why}', {'{why}': CCE.reason(why)}) : ''; }
        });
    }
    CCE.onSaved = function (lid, lesson) {
        var l = lessonOf(lid);
        if (l && S.current === lid && ui.blocks) { l.problems = lesson.problems; markProblems(l); }
    };
    function addBlock(l, type, index) {
        var b = T[type].make();
        b.id = CCE.uid();
        l.blocks.splice(index, 0, b);
        CCE.changedLesson(l.lid);
        renderBlocks(l, b.id);
        return b;
    }
    function removeBlock(l, id) {
        var i = l.blocks.map(function (b) { return b.id; }).indexOf(id);
        if (i < 0) return;
        var removed = l.blocks.splice(i, 1)[0];
        CCE.changedLesson(l.lid);
        renderBlocks(l);
        say(tr('Block removed.'));
        // an undo for a mistaken click: the block comes back with the same pictures and videos (they are kept for a while)
        ui.undo = {lid: l.lid, block: removed, index: i};
        if (!ui.undoBar) { ui.undoBar = el('button', {type: 'button', class: 'ccx-undo', onclick: undo}, [CCE.icon('undo', 14), ' ' + tr('Undo')]); document.body.appendChild(ui.undoBar); }
        ui.undoBar.classList.add('is-on');
        clearTimeout(ui.undoTimer);
        ui.undoTimer = setTimeout(function () { ui.undoBar.classList.remove('is-on'); ui.undo = null; }, 9000);
    }
    function undo() {
        var u = ui.undo;
        if (!u) return;
        var l = lessonOf(u.lid);
        ui.undoBar.classList.remove('is-on');
        ui.undo = null;
        if (!l || S.current !== u.lid) return;
        l.blocks.splice(Math.min(u.index, l.blocks.length), 0, u.block);
        CCE.changedLesson(l.lid);
        renderBlocks(l, u.block.id);
    }
    function duplicateBlock(l, id) {
        var i = l.blocks.map(function (b) { return b.id; }).indexOf(id);
        if (i < 0) return;
        var copy = JSON.parse(JSON.stringify(l.blocks[i]));
        copy.id = CCE.uid();
        l.blocks.splice(i + 1, 0, copy);
        CCE.changedLesson(l.lid);
        renderBlocks(l, copy.id);
    }
    function moveBlock(l, id, d) {
        var i = l.blocks.map(function (b) { return b.id; }).indexOf(id);
        var to = i + d;
        if (i < 0 || to < 0 || to >= l.blocks.length) return;
        l.blocks.splice(to, 0, l.blocks.splice(i, 1)[0]);
        CCE.changedLesson(l.lid);
        renderBlocks(l);
        var card = ui.blocks.querySelector('[data-id="' + id + '"] .ccx-iconbtn[aria-label="' + (d < 0 ? tr('Move the block up') : tr('Move the block down')) + '"]');
        if (card) card.focus();
    }
    function moveBlockTo(l, id, index) {
        var i = l.blocks.map(function (b) { return b.id; }).indexOf(id);
        if (i < 0) return;
        var b = l.blocks.splice(i, 1)[0];
        if (index > i) index -= 1;
        l.blocks.splice(Math.max(0, Math.min(index, l.blocks.length)), 0, b);
        CCE.changedLesson(l.lid);
        renderBlocks(l);
    }

    // ---- the list of kinds of block
    function openPicker(anchor, index) {
        closePicker();
        var l = currentLesson();
        if (!l) return;
        var groups = CCE.groups.map(function (g) {
            return el('div', {class: 'ccx-pickgroup'}, [el('h4', {text: g[1]}), el('div', {class: 'ccx-pickgrid'}, Object.keys(T).filter(function (k) { return T[k].group === g[0]; }).map(function (k) {
                return el('button', {type: 'button', class: 'ccx-pick', onclick: function () { closePicker(); addBlock(l, k, index); }}, [CCE.icon(T[k].icon, 20), el('span', {text: T[k].label})]);
            }))]);
        });
        ui.picker = el('div', {class: 'ccx-picker', role: 'dialog', 'aria-label': tr('Choose a kind of block')}, [el('div', {class: 'ccx-pickhead'}, [el('strong', {text: tr('Add a block')}), CCE.iconButton('x', tr('Close'), closePicker)])].concat(groups));
        document.body.appendChild(ui.picker);
        var r = anchor.getBoundingClientRect();
        // the list opens ABOVE the button (a lesson grows downwards, so the space below the last block is where the page ends). When the window has less room above than the list
        // needs, the list gets that height and scrolls inside itself; only when there is almost no room above (a button at the very top of the window) does it open below
        var roomAbove = r.top - 16;
        var above = roomAbove >= 240;
        ui.picker.style.maxHeight = Math.max(200, above ? Math.min(roomAbove, 640) : Math.min(w.innerHeight - r.bottom - 24, 640)) + 'px';
        var height = ui.picker.offsetHeight;
        var top = above ? r.top + w.scrollY - height - 8 : r.bottom + w.scrollY + 8;
        var left = Math.max(8, Math.min(r.left + w.scrollX - 20, w.innerWidth - ui.picker.offsetWidth - 12));
        ui.picker.style.top = top + 'px';
        ui.picker.style.left = left + 'px';
        var first = ui.picker.querySelector('.ccx-pick');
        if (first) first.focus();
        setTimeout(function () { document.addEventListener('mousedown', outside, true); document.addEventListener('keydown', esc, true); }, 0);
        function outside(e) { if (ui.picker && !ui.picker.contains(e.target)) closePicker(); }
        function esc(e) { if (e.key === 'Escape') { closePicker(); anchor.focus(); } }
        ui.pickerOff = function () { document.removeEventListener('mousedown', outside, true); document.removeEventListener('keydown', esc, true); };
    }
    function closePicker() {
        if (ui.pickerOff) { ui.pickerOff(); ui.pickerOff = null; }
        if (ui.picker) { ui.picker.remove(); ui.picker = null; }
    }

    // ---- dragging blocks about, and dropping files onto the lesson
    function hasFiles(e) { return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1; }
    function dropIndex(l, e) {
        var cards = Array.prototype.slice.call(ui.blocks.querySelectorAll('.ccx-block'));
        for (var i = 0; i < cards.length; i++) {
            var r = cards[i].getBoundingClientRect();
            if (e.clientY < r.top + r.height / 2) return {index: i, y: r.top};
        }
        var last = cards[cards.length - 1];
        return {index: cards.length, y: last ? last.getBoundingClientRect().bottom : ui.blocks.getBoundingClientRect().top};
    }
    function bindCanvas(l) {
        var main = ui.main;
        main.ondragover = function (e) {
            var moving = drag && drag.indexOf('block:') === 0;
            if (!moving && !hasFiles(e)) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = moving ? 'move' : 'copy';
            var at = dropIndex(l, e);
            var box = main.getBoundingClientRect();
            ui.dropline.hidden = false;
            ui.dropline.style.top = (at.y - box.top + main.scrollTop - 2) + 'px';
            main.classList.toggle('is-filedrop', !moving);
        };
        main.ondragleave = function (e) { if (e.target === main) { ui.dropline.hidden = true; main.classList.remove('is-filedrop'); } };
        main.ondrop = function (e) {
            var moving = drag && drag.indexOf('block:') === 0;
            if (!moving && !hasFiles(e)) return;
            e.preventDefault();
            var at = dropIndex(l, e);
            ui.dropline.hidden = true;
            main.classList.remove('is-filedrop');
            if (moving) { var id = drag.slice(6); endDrag(); moveBlockTo(l, id, at.index); return; }
            var files = Array.prototype.slice.call(e.dataTransfer.files || []);
            endDrag();
            dropFiles(l, files, at.index);
        };
    }
    // each dropped file becomes a block of its kind, with the file going up as the block shows its progress
    function dropFiles(l, files, index) {
        files.slice(0, 10).forEach(function (file, n) {
            var kind = CCE.classify(file);
            var type = kind === 'image' ? 'image' : (kind === 'video' ? 'video' : 'file');
            var b = T[type].make();
            b.id = CCE.uid();
            l.blocks.splice(index + n, 0, b);
        });
        CCE.changedLesson(l.lid);
        renderBlocks(l);
        files.slice(0, 10).forEach(function (file, n) {
            var kind = CCE.classify(file);
            var b = l.blocks[index + n];
            var card = ui.blocks.querySelector('[data-id="' + b.id + '"]');
            var note = card && card.querySelector('.ccx-problem');
            if (note) { note.hidden = false; note.textContent = tr('Uploading {name}…', {'{name}': file.name}); }
            CCE.upload(l.lid, kind, file, {progress: function (done, total) { if (note) note.textContent = tr('Uploading {name}…', {'{name}': file.name}) + ' ' + Math.round(done * 100 / Math.max(1, total)) + '%'; }, error: function (m) { if (note) { note.hidden = false; note.textContent = m; note.classList.add('is-bad'); } }}).then(function (row) {
                b.key = row.key;
                if (kind === 'video') b.title = row.name;
                if (kind === 'file') b.name = row.name;
                CCE.changedLesson(l.lid);
                if (S.current === l.lid) renderBlocks(l);
            }).catch(function () { /* the message is in the block */ });
        });
    }

    // ---- the preview, as a learner will see the lesson
    function openPreview() {
        var l = currentLesson();
        if (!l) { say(tr('Open a lesson to preview it.')); return; }
        closePreview();
        var frame = el('iframe', {class: 'ccx-frame', title: tr('Preview of the lesson'), sandbox: 'allow-same-origin allow-popups allow-popups-to-escape-sandbox'});
        var setSize = function (n) { frame.style.width = n; };
        ui.preview = el('div', {class: 'ccx-preview', role: 'dialog', 'aria-label': tr('Preview of the lesson')}, [
            el('div', {class: 'ccx-previewbar'}, [el('strong', {text: tr('Preview')}), el('span', {class: 'ccx-hint', text: l.title}), el('span', {class: 'ccx-grow'}),
                CCE.iconButton('desktop', tr('Wide screen'), function () { setSize('100%'); }), CCE.iconButton('phone', tr('Phone'), function () { setSize('390px'); }), CCE.iconButton('x', tr('Close the preview'), closePreview)]),
            el('div', {class: 'ccx-frame-wrap'}, [frame])]);
        document.body.appendChild(ui.preview);
        CCE.flush().then(function () {
            frame.src = 'index.php?r=alms/coursecreator/editorpreview&id=' + encodeURIComponent(cfg.id) + '&lid=' + encodeURIComponent(l.lid) + '&t=' + Date.now();
        }).catch(function (err) { closePreview(); say(err.message); });
        document.addEventListener('keydown', previewEsc, true);
    }
    function previewEsc(e) { if (e.key === 'Escape') closePreview(); }
    function closePreview() {
        document.removeEventListener('keydown', previewEsc, true);
        if (ui.preview) { ui.preview.remove(); ui.preview = null; }
    }

    // ---- writing a lesson with the AI (the same function as before, now into the blocks)
    function readAnswer(response, onDelta) {
        if ((response.headers.get('content-type') || '').indexOf('text/event-stream') === -1 || !response.body) return response.json();
        var reader = response.body.getReader();
        var decoder = new TextDecoder();
        var buffer = '';
        var result = null;
        function handle(block) {
            var name = 'message';
            var data = [];
            block.split(/\r?\n/).forEach(function (line) {
                if (line.indexOf('event:') === 0) name = line.slice(6).trim();
                else if (line.indexOf('data:') === 0) data.push(line.slice(5).replace(/^ /, ''));
            });
            if (!data.length) return;
            var payload = JSON.parse(data.join('\n'));
            if (name === 'delta') onDelta(payload.text || '');
            else if (name === 'done' || name === 'error') result = payload;
        }
        function pump() {
            return reader.read().then(function (chunk) {
                if (chunk.done) {
                    if (buffer.trim()) handle(buffer);
                    if (!result) throw new Error(tr('The lesson was interrupted. Please try again.'));
                    return result;
                }
                buffer += decoder.decode(chunk.value, {stream: true});
                var blocks = buffer.split(/\r?\n\r?\n/);
                buffer = blocks.pop();
                blocks.forEach(handle);
                return pump();
            });
        }
        return pump();
    }
    function writeWithAi(l) {
        var hasText = l.blocks.some(function (b) { return ['heading', 'text', 'list', 'quote', 'callout'].indexOf(b.type) !== -1; });
        if (hasText && !w.confirm(tr('Write this lesson again with AI? The text blocks of the lesson are replaced. Pictures, videos and other blocks stay.'))) return;
        var live = el('pre', {class: 'ccx-live'});
        var stopper = new AbortController();
        var dialog = el('div', {class: 'ccx-modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': tr('Writing the lesson')}, [el('div', {class: 'ccx-dialog is-wide'}, [
            el('h2', {text: tr('Writing the lesson…')}), live, el('p', {class: 'ccx-hint', text: tr('The AI writes from the course plan. Read the lesson when it is done and change what you need.')}),
            el('button', {type: 'button', class: 'ccx-btn', text: tr('Stop'), onclick: function () { stopper.abort(); }})])]);
        document.body.appendChild(dialog);
        var started = false;
        CCE.flush().then(function () {
            var data = new FormData();
            data.append('token', cfg.token);
            data.append('authentic_request', cfg.signature);
            data.append('id', cfg.id);
            data.append('lid', l.lid);
            return fetch('index.php?r=alms/coursecreator/editorwrite', {method: 'POST', body: data, credentials: 'same-origin', signal: stopper.signal});
        }).then(function (response) {
            return readAnswer(response, function (text) { started = true; live.textContent += text; live.scrollTop = live.scrollHeight; });
        }).then(function (json) {
            if (json.stopped) { say(tr('Stopped. The lesson was left as it was.')); return; }
            if (!json.success) throw new Error(json.message || tr('The lesson could not be written.'));
            var fresh = json.lesson;
            fresh.blocks = fresh.blocks.map(CCE.fill).filter(Boolean);
            S.lessons[l.lid] = fresh;
            S.rev = fresh.rev;
            var f = findLesson(l.lid);
            if (f) f.lesson.written = true;
            if (S.current === l.lid) drawLesson(fresh);
            renderOutline();
            say(tr('The lesson was written. Read it and change what you need.'));
        }).catch(function (err) {
            if (err && err.name === 'AbortError') say(started ? tr('Stopped. The lesson was left as it was.') : tr('Stopped.'));
            else say((err && err.message) || tr('The lesson could not be written.'));
        }).then(function () { dialog.remove(); });
    }

    // ---- making the course, or a SCORM package
    function submitForm(id, extra) {
        var form = document.getElementById(id);
        if (!form) return;
        Object.keys(extra || {}).forEach(function (k) { var f = form.querySelector('[name="' + k + '"]'); if (f) f.value = extra[k]; });
        w.onbeforeunload = null;
        form.submit();
    }
    function createCourse(e) {
        var anchor = e.currentTarget;
        closePicker();
        function go(as, version) {
            closePicker();
            CCE.flush().then(function () {
                var problems = [];
                if (!S.outline.title.trim()) problems.push(tr('The course needs a title.'));
                S.outline.modules.forEach(function (m, i) { if (!m.lessons.length) problems.push(tr('Module {n} has no lessons. Add a lesson or remove the module.', {'{n}': i + 1})); });
                if (problems.length) { say(problems[0]); return; }
                if (!w.confirm(cfg.replace ? tr('Update the item in the course now? Learners who played it before will begin the updated lessons from the start.') : cfg.into ? tr('Add these lessons to the course now?') : tr('Create this course now? It is made closed, in preparation status.'))) return;
                submitForm('ccx-create-form', {as: as, scorm_version: version});
            }).catch(function (err) { say(err.message); });
        }
        function choice(title, hint, as, version) {
            return el('button', {type: 'button', class: 'ccx-pick', onclick: function () { go(as, version); }}, [el('span', {text: title}), el('small', {class: 'ccx-hint', text: hint})]);
        }
        var options = cfg.replace ? [
            choice(tr('Update the item (SCORM 1.2)'), tr('The item keeps its place in the course, its access and its settings. Its lessons are replaced by these. Works in every SCORM player.'), 'scorm', '1.2'),
            choice(tr('Update the item (SCORM 2004)'), tr('The same, as a SCORM 2004 package.'), 'scorm', '2004')
        ] : cfg.into ? [
            choice(tr('Add to the course (SCORM 1.2)'), tr('The lessons are added to this course as one SCORM package, tracked by the LMS like any SCORM. Works in every SCORM player.'), 'scorm', '1.2'),
            choice(tr('Add to the course (SCORM 2004)'), tr('The same, as a SCORM 2004 package.'), 'scorm', '2004')
        ] : cfg.scormCourse ? [
            choice(tr('A SCORM course (SCORM 1.2)'), tr('The lessons become one SCORM package in the course. Tracked by the LMS like any SCORM. Works in every SCORM player.'), 'scorm', '1.2'),
            choice(tr('A SCORM course (SCORM 2004)'), tr('The same, as a SCORM 2004 package.'), 'scorm', '2004')
        ] : [];
        if (!cfg.into) options.push(choice(tr('Lesson pages in the LMS'), tr('Each lesson is an HTML page of the course, which you can also edit in the course administration.'), 'pages', '1.2'));
        ui.picker = el('div', {class: 'ccx-picker is-small', role: 'dialog', 'aria-label': tr('Create the course as')}, [el('div', {class: 'ccx-pickhead'}, [el('strong', {text: cfg.replace ? tr('Update the item in the course as') : cfg.into ? tr('Add the lessons to the course as') : tr('Create the course as')}), CCE.iconButton('x', tr('Close'), closePicker)]),
            el('div', {class: 'ccx-pickgrid is-one'}, options)]);
        document.body.appendChild(ui.picker);
        var r = anchor.getBoundingClientRect();
        ui.picker.style.top = (r.bottom + w.scrollY + 8) + 'px';
        ui.picker.style.left = Math.max(8, Math.min(r.left + w.scrollX, w.innerWidth - ui.picker.offsetWidth - 12)) + 'px';
        setTimeout(function () { document.addEventListener('mousedown', outside, true); document.addEventListener('keydown', esc, true); }, 0);
        function outside(ev) { if (ui.picker && !ui.picker.contains(ev.target)) closePicker(); }
        function esc(ev) { if (ev.key === 'Escape') { closePicker(); anchor.focus(); } }
        ui.pickerOff = function () { document.removeEventListener('mousedown', outside, true); document.removeEventListener('keydown', esc, true); };
    }
    function exportScorm(e) {
        var anchor = e.currentTarget;
        closePicker();
        function go(version) { closePicker(); CCE.flush().then(function () { submitForm('ccx-export-form', {scorm_version: version}); }).catch(function (err) { say(err.message); }); }
        ui.picker = el('div', {class: 'ccx-picker is-small', role: 'dialog', 'aria-label': tr('SCORM version')}, [el('div', {class: 'ccx-pickhead'}, [el('strong', {text: tr('Export as a SCORM package')}), CCE.iconButton('x', tr('Close'), closePicker)]),
            el('div', {class: 'ccx-pickgrid is-one'}, [el('button', {type: 'button', class: 'ccx-pick', onclick: function () { go('1.2'); }}, [el('span', {text: tr('SCORM 1.2')})]), el('button', {type: 'button', class: 'ccx-pick', onclick: function () { go('2004'); }}, [el('span', {text: tr('SCORM 2004')})])]),
            el('p', {class: 'ccx-hint', text: tr('Makes a package of the lessons, with your pictures, videos and PDF files, for download or to add to a course. Nothing is created in the LMS.')})]);
        document.body.appendChild(ui.picker);
        var r = anchor.getBoundingClientRect();
        ui.picker.style.top = (r.bottom + w.scrollY + 8) + 'px';
        ui.picker.style.left = Math.max(8, Math.min(r.left + w.scrollX, w.innerWidth - ui.picker.offsetWidth - 12)) + 'px';
        setTimeout(function () { document.addEventListener('mousedown', outside, true); document.addEventListener('keydown', esc, true); }, 0);
        function outside(ev) { if (ui.picker && !ui.picker.contains(ev.target)) closePicker(); }
        function esc(ev) { if (ev.key === 'Escape') { closePicker(); anchor.focus(); } }
        ui.pickerOff = function () { document.removeEventListener('mousedown', outside, true); document.removeEventListener('keydown', esc, true); };
    }

    // ---- the first draw
    function start() {
        app.textContent = '';
        app.appendChild(buildTop());
        ui.main = el('main', {class: 'ccx-main', 'aria-label': tr('Lesson')});
        app.appendChild(el('div', {class: 'ccx-body'}, [buildSide(), ui.main]));
        bindOutlineDrop();
        S.outline.modules.forEach(function (m) { m.lessons.forEach(function (x) { x.written = !!x.written; }); });
        S.onStatus({kind: 'saved'});
        var first = S.outline.modules.reduce(function (a, m) { return a || (m.lessons[0] && m.lessons[0].lid); }, null);
        select(first || 'details');
        w.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); CCE.flush().catch(function () {}); } });
        document.addEventListener('dragover', function (e) { if (hasFiles(e) && !ui.main.contains(e.target)) e.preventDefault(); });
        document.addEventListener('drop', function (e) { if (hasFiles(e) && !ui.main.contains(e.target)) e.preventDefault(); });
    }
    start();
}(window));
