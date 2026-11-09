// SCORM Builder's test builder: the questions of an AI draft, each one editable, and the options of the test.
// The text of a question and of an answer is written in the LMS's own TinyMCE (CCE.rich, from cce-blocks.js). The server rebuilds and checks everything it is sent
// (Plugin\CourseCreator\Test\Questions); this script only draws the builder and sends what the author did.
(function (w) {
    'use strict';
    var CCE = w.CCE;
    if (!CCE || !CCE.root) return;
    var el = CCE.el, tr = CCE.tr, cfg = CCE.cfg;
    var app = document.getElementById('ccx-app');
    var KINDS = [['single', tr('One right answer')], ['multiple', tr('Several right answers')], ['truefalse', tr('True or false')], ['match', tr('Match the pairs')], ['blank', tr('Fill the blank')]];
    var MARK = '[answer]';
    var MAX_OPTIONS = 6;
    var Q = (cfg.questions || []).map(clone);
    var title = cfg.title || '';
    var options = cfg.options && !Array.isArray(cfg.options) ? JSON.parse(JSON.stringify(cfg.options)) : {};
    var ui = {};
    var state = {kind: 'saved', message: '', busy: 0, dirty: false, failed: false};

    function clone(q) { return JSON.parse(JSON.stringify(q)); }
    function plain(html) { var d = document.createElement('div'); d.innerHTML = html || ''; return (d.textContent || '').trim(); }

    // why a question cannot go in a test yet ('' when it can): the same rules as the server's
    function problem(q) {
        if (!plain(q.question)) return tr('The question has no text.');
        if (q.type === 'truefalse') return q.correct.length === 1 ? '' : tr('Choose whether the statement is true or false.');
        if (q.type === 'match') {
            var pairs = q.options.map(function (o, i) { return [plain(o), plain((q.matches || [])[i])]; }).filter(function (p) { return p[0] !== '' && p[1] !== ''; });
            if (pairs.length < 2) return tr('Write at least two pairs.');
            if (pairs.some(function (p, i) { return pairs.some(function (o, k) { return k !== i && (o[0] === p[0] || o[1] === p[1]); }); })) return tr('Two items on one side are the same.');
            return '';
        }
        if (q.type === 'blank' && plain(q.question).split(MARK).length !== 2) return tr('Write [answer] once in the question, where the word is missing.');
        var texts = q.options.map(plain).filter(function (t) { return t !== ''; });
        if (texts.length < 2) return tr('Write at least two answers.');
        if (texts.filter(function (t, i) { return texts.indexOf(t) !== i; }).length) return tr('Two answers are the same.');
        var right = q.correct.filter(function (n) { return plain(q.options[n]) !== ''; });
        if (q.type === 'single' && right.length !== 1) return tr('Choose the right answer.');
        if (q.type === 'multiple' && (right.length < 1 || right.length >= texts.length)) return tr('Choose the right answers: at least one, and not all.');
        return '';
    }

    // ---- saving as the author works
    function pack(data) {
        var bytes = new TextEncoder().encode(JSON.stringify(data));
        var binary = '';
        for (var i = 0; i < bytes.length; i += 8192) binary += String.fromCharCode.apply(null, bytes.subarray(i, i + 8192));
        return w.btoa(binary);
    }
    function setStatus(kind, message) {
        state.kind = kind; state.message = message || '';
        if (!ui.status) return;
        ui.status.textContent = kind === 'saved' ? tr('All changes saved') : kind === 'saving' ? tr('Saving…') : kind === 'pending' ? tr('Unsaved changes…') : (message || tr('Could not be saved.'));
        ui.status.className = 'ccx-status' + (kind === 'error' ? ' is-error' : '');
    }
    var queue = Promise.resolve();
    function save() {
        state.dirty = false;
        setStatus('saving');
        state.busy += 1;
        var run = queue.then(function () {
            return CCE.postForm('testsave', {payload: pack({questions: Q, title: title, options: options})});
        });
        queue = run.catch(function () {}).then(function () { state.busy -= 1; });
        return run.then(function () {
            if (!state.dirty) setStatus('saved');
            state.failed = false;
        }).catch(function (err) {
            state.dirty = true; state.failed = true;
            setStatus('error', err.message);
            throw err;
        });
    }
    var later = CCE.debounce(function () { save().catch(function () {}); }, 800);
    function notice(text) { if (!ui.notice) return; ui.notice.textContent = text || ''; ui.notice.hidden = !text; }
    function changed() { notice(''); state.dirty = true; setStatus('pending'); later(); refreshStatusBar(); }
    function flush() {
        later.cancel();
        if (!state.dirty && !state.busy) return Promise.resolve();
        return save();
    }
    w.addEventListener('beforeunload', function (e) { if (state.dirty || state.busy) { e.preventDefault(); e.returnValue = ''; return ''; } return undefined; });

    // ---- the questions
    var cards = [];
    function refreshStatusBar() {
        var bad = Q.filter(function (q) { return problem(q) !== ''; }).length;
        if (ui.count) ui.count.textContent = (Q.length === 1 ? tr('1 question') : tr('{n} questions', {'{n}': Q.length})) + (bad ? ' · ' + (bad === 1 ? tr('1 is not complete') : tr('{n} are not complete', {'{n}': bad})) : '');
        cards.forEach(function (c) { c.check(); });
    }
    function newQuestion(type) {
        var q = {type: type, question: '', options: type === 'truefalse' ? [] : type === 'match' ? ['', '', ''] : ['', '', '', ''], correct: [], explanation: ''};
        if (type === 'match') q.matches = ['', '', ''];
        return q;
    }
    function setType(q, type) {
        if (q.type === type) return;
        if (type === 'truefalse') { q.options = []; q.correct = []; }
        else if (type === 'match') {
            q.options = q.options.length ? q.options : ['', '', '']; q.matches = q.options.map(function () { return ''; }); q.correct = [];
        } else {
            if (q.type === 'truefalse') { q.options = ['', '', '', '']; q.correct = []; }
            if (q.type === 'match') { q.options = ['', '', '', '']; q.correct = []; }
            if (type === 'single' || type === 'blank') q.correct = q.correct.slice(0, 1);
        }
        if (type !== 'match') delete q.matches;
        q.type = type;
    }

    function drawQuestion(q, i) {
        var badge = el('span', {class: 'cct-badge', hidden: true});
        var answers = el('div', {class: 'cct-answers'});
        var card = el('div', {class: 'ccx-block cct-q', 'data-type': q.type});
        function drawAnswers() {
            answers.textContent = '';
            card.setAttribute('data-type', q.type);
            if (q.type === 'truefalse') {
                [[0, cfg.words['true']], [1, cfg.words['false']]].forEach(function (pair) {
                    var radio = el('input', {type: 'radio', name: 'cct-' + i + '-tf', 'aria-label': pair[1]});
                    radio.checked = q.correct[0] === pair[0];
                    radio.addEventListener('change', function () { q.correct = [pair[0]]; changed(); });
                    answers.appendChild(el('label', {class: 'cct-tf'}, [radio, ' ', pair[1]]));
                });
                return;
            }
            if (q.type === 'match') {
                q.options.forEach(function (option, k) {
                    var left = CCE.rich(option, function (v) { q.options[k] = v; changed(); }, {small: true, label: tr('Item {n}', {'{n}': k + 1}), placeholder: tr('Item {n}', {'{n}': k + 1})});
                    var right = CCE.rich((q.matches || [])[k], function (v) { q.matches[k] = v; changed(); }, {small: true, label: tr('Goes with {n}', {'{n}': k + 1}), placeholder: tr('Goes with {n}', {'{n}': k + 1})});
                    var remove = CCE.iconButton('x', tr('Remove this pair'), function () {
                        if (q.options.length <= 2) return;
                        q.options.splice(k, 1); q.matches.splice(k, 1);
                        drawAnswers(); changed();
                    });
                    answers.appendChild(el('div', {class: 'cct-pair'}, [left, right, remove]));
                });
                if (q.options.length < MAX_OPTIONS) {
                    answers.appendChild(CCE.ui.button(tr('Add a pair'), function () { q.options.push(''); q.matches.push(''); drawAnswers(); changed(); }, 'is-quiet'));
                }
                return;
            }
            q.options.forEach(function (option, k) {
                var marker = el('input', {type: q.type === 'multiple' ? 'checkbox' : 'radio', name: 'cct-' + i + '-right', 'aria-label': tr('This answer is right')});
                marker.checked = q.correct.indexOf(k) !== -1;
                marker.addEventListener('change', function () {
                    if (q.type === 'multiple') q.correct = marker.checked ? q.correct.concat([k]).sort() : q.correct.filter(function (n) { return n !== k; });
                    else q.correct = [k];
                    changed();
                });
                var field = CCE.rich(option, function (v) { q.options[k] = v; changed(); }, {small: true, label: tr('Answer {n}', {'{n}': k + 1}), placeholder: tr('Answer {n}', {'{n}': k + 1})});
                var remove = CCE.iconButton('x', tr('Remove this answer'), function () {
                    if (q.options.length <= 2) return;
                    q.options.splice(k, 1);
                    q.correct = q.correct.filter(function (n) { return n !== k; }).map(function (n) { return n > k ? n - 1 : n; });
                    drawAnswers(); changed();
                });
                answers.appendChild(el('div', {class: 'cct-answer'}, [marker, field, remove]));
            });
            if (q.options.length < MAX_OPTIONS) {
                answers.appendChild(CCE.ui.button(tr('Add an answer'), function () { q.options.push(''); drawAnswers(); changed(); }, 'is-quiet'));
            }
        }
        var kind = CCE.ui.select(q.type, KINDS, function (v) { setType(q, v); drawAnswers(); changed(); }, tr('Kind of question'));
        var head = el('div', {class: 'ccx-blockhead cct-head'}, [
            el('strong', {class: 'cct-num', text: String(i + 1) + '.'}), kind, badge,
            el('span', {class: 'ccx-spacer'}),
            CCE.iconButton('up', tr('Move the question up'), function () { move(i, -1); }),
            CCE.iconButton('down', tr('Move the question down'), function () { move(i, 1); }),
            CCE.iconButton('copy', tr('Duplicate the question'), function () { if (Q.length < cfg.maxQuestions) { Q.splice(i + 1, 0, clone(q)); redraw(); changed(); } }),
            CCE.iconButton('trash', tr('Remove the question'), function () { if (Q.length > 1 && w.confirm(tr('Remove this question?'))) { Q.splice(i, 1); redraw(); changed(); } })
        ]);
        var body = el('div', {class: 'ccx-blockbody'}, [
            CCE.ui.field(tr('Question'), CCE.rich(q.question, function (v) { q.question = v; changed(); }, {label: tr('Question'), placeholder: tr('Write the question')})),
            el('div', {class: 'ccx-field'}, [el('span', {class: 'ccx-label', text: q.type === 'truefalse' ? tr('Is the statement true or false?') : q.type === 'match' ? tr('Pairs (each item on the left goes with the one on its right)') : q.type === 'blank' ? tr('Words to choose from (mark the right one; write [answer] in the question)') : tr('Answers (mark the right one)')}), answers]),
            CCE.ui.field(tr('Explanation (shown with the right answer)'), CCE.rich(q.explanation, function (v) { q.explanation = v; changed(); }, {small: true, label: tr('Explanation'), placeholder: tr('Why this is the answer')}))
        ]);
        card.appendChild(head); card.appendChild(body);
        drawAnswers();
        cards.push({check: function () { var p = problem(q); badge.hidden = p === ''; badge.textContent = p; }, node: card});
        return card;
    }
    function move(i, by) {
        var j = i + by;
        if (j < 0 || j >= Q.length) return;
        var t = Q[i]; Q[i] = Q[j]; Q[j] = t;
        redraw(); changed();
    }
    function redraw() {
        cards = [];
        ui.list.textContent = '';
        Q.forEach(function (q, i) { ui.list.appendChild(drawQuestion(q, i)); });
        refreshStatusBar();
    }

    // ---- the options of the test
    function optionsPanel() {
        function num(key, label, hint, min, max) {
            var input = el('input', {type: 'number', class: 'ccx-input', min: min, max: max, value: options[key] !== undefined ? options[key] : '', 'aria-label': label, style: 'max-width:140px'});
            input.addEventListener('input', function () {
                var n = parseInt(input.value, 10);
                if (input.value !== '' && n >= min && n <= max) options[key] = n; else delete options[key];
                changed();
            });
            return CCE.ui.field(label, input, hint);
        }
        function check(key, label) {
            var box = el('input', {type: 'checkbox', 'aria-label': label});
            box.checked = !!options[key];
            box.addEventListener('change', function () { if (box.checked) options[key] = true; else delete options[key]; changed(); });
            return el('label', {class: 'cct-check'}, [box, ' ', label]);
        }
        return el('details', {class: 'ccx-card cct-options'}, [
            el('summary', {text: tr('Options of the test (optional)')}),
            el('p', {class: 'ccx-hint', text: tr('What you leave empty stays as the LMS makes a new test. You can change every option later in the test itself.')}),
            el('div', {class: 'ccx-grid2'}, [
                num('pass_percent', tr('Pass mark (percent of the points)'), tr('One point for each right answer.'), 1, 100),
                num('time_minutes', tr('Time limit (minutes)'), tr('For the whole test.'), 1, 600),
                num('max_attempts', tr('Most attempts'), tr('Leave empty for no limit.'), 1, 50)
            ]),
            check('shuffle_questions', tr('Show the questions in a random order')),
            check('shuffle_answers', tr('Show the answers in a random order'))
        ]);
    }

    // ---- making the test
    function make() {
        var bad = -1;
        Q.forEach(function (q, i) { if (bad < 0 && problem(q)) bad = i; });
        if (bad >= 0) {
            notice(tr('Question {n} is not complete: {why}', {'{n}': bad + 1, '{why}': problem(Q[bad])}));
            if (cards[bad]) cards[bad].node.scrollIntoView({block: 'center', behavior: 'smooth'});
            return;
        }
        if (cfg.made > 0 && !w.confirm(tr('These questions were already put in a test. Make another new test with them?'))) return;
        flush().then(function () {
            var form = document.getElementById('cct-make');
            form.querySelector('[name="title"]').value = title || cfg.defaultTitle;
            Array.prototype.slice.call(form.querySelectorAll('input[name="q[]"]')).forEach(function (n) { n.remove(); });
            Q.forEach(function (q, i) { form.appendChild(el('input', {type: 'hidden', name: 'q[]', value: String(i)})); });
            w.onbeforeunload = null;
            form.submit();
        }).catch(function (err) { notice(err.message); });
    }

    // ---- the first draw
    function start() {
        app.textContent = '';
        var titleInput = CCE.ui.textInput(title, function (v) { title = v; changed(); }, {max: 120, label: tr('Name of the test'), placeholder: cfg.defaultTitle});
        titleInput.className += ' cct-title';
        ui.status = el('span', {class: 'ccx-status', role: 'status', 'aria-live': 'polite'});
        ui.count = el('span', {class: 'cct-count'});
        ui.notice = el('p', {class: 'ccx-error', role: 'alert', hidden: true});
        ui.list = el('div', {class: 'cct-list'});
        var add = el('div', {class: 'cct-add'}, KINDS.map(function (k) {
            return CCE.ui.button('+ ' + k[1], function () { if (Q.length >= cfg.maxQuestions) { setStatus('error', tr('A test can have at most {n} questions here.', {'{n}': cfg.maxQuestions})); return; } Q.push(newQuestion(k[0])); redraw(); changed(); }, 'is-quiet');
        }));
        var makeButton = el('button', {type: 'button', class: 'ccx-btn is-primary', onclick: make, text: cfg.target > 0 ? tr('Add the questions to the test') : tr('Make the test in the course')});
        app.appendChild(el('div', {class: 'ccx-top cct-top'}, [el('label', {class: 'cct-titlefield'}, [el('span', {class: 'ccx-label', text: cfg.target > 0 ? tr('Questions added to the test you came from') : tr('Name of the test')}), cfg.target > 0 ? el('span', {}) : titleInput]), ui.count, ui.status, makeButton]));
        app.appendChild(el('div', {class: 'ccx-body cct-body'}, [ui.notice, cfg.target > 0 ? null : optionsPanel(), ui.list, add,
            el('p', {class: 'ccx-hint', text: cfg.target > 0
                ? tr('The questions are added at the end of the test. Nothing else of the test is changed: its options, its visibility and its other questions stay as they are.')
                : tr('The test is made in this course. Open it in the course afterwards to check it and set its options.')})]));
        setStatus('saved');
        redraw();
    }
    start();
}(window));
