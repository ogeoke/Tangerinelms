// Usage: node plugins/CourseCreator/tests/scorm/runtime.test.js
// Tests the browser side of the packages (assets/scorm-runtime.js) without a browser: the time formats, the record of what has
// been seen, the SCORM 1.2 and 2004 connection against a pretend LMS, and the page code of each kind of content against
// pretend page elements.
'use strict';

const assert = require('assert');
const path = require('path');
const R = require(path.join(__dirname, '..', '..', 'assets', 'scorm-runtime.js'));

let passed = 0;
let failed = 0;
function check(name, fn) {
    try {
        fn();
        passed++;
    } catch (e) {
        failed++;
        console.log('FAIL: ' + name + ' (' + e.message.split('\n')[0] + ')');
    }
}

// ------------------------------------------------------------ pretend LMS

function lms12(initial) {
    const data = Object.assign({ 'cmi.core.lesson_status': 'not attempted', 'cmi.core.lesson_location': '', 'cmi.suspend_data': '' }, initial || {});
    const log = [];
    return {
        data, log,
        LMSInitialize() { log.push('init'); return 'true'; },
        LMSGetValue(k) { return data[k] === undefined ? '' : data[k]; },
        LMSSetValue(k, v) { data[k] = v; log.push('set ' + k + '=' + v); return 'true'; },
        LMSCommit() { log.push('commit'); return 'true'; },
        LMSFinish() { log.push('finish'); return 'true'; },
    };
}

function lms2004(initial) {
    const data = Object.assign({ 'cmi.completion_status': 'unknown', 'cmi.location': '', 'cmi.suspend_data': '' }, initial || {});
    const log = [];
    return {
        data, log,
        Initialize() { log.push('init'); return 'true'; },
        GetValue(k) { return data[k] === undefined ? '' : data[k]; },
        SetValue(k, v) { data[k] = v; log.push('set ' + k + '=' + v); return 'true'; },
        Commit() { log.push('commit'); return 'true'; },
        Terminate() { log.push('terminate'); return 'true'; },
    };
}

// ------------------------------------------------------------------ time

check('time 1.2: zero', () => assert.strictEqual(R.sessionTime12(0), '0000:00:00.00'));
check('time 1.2: an hour, a minute and a bit', () => assert.strictEqual(R.sessionTime12(3725.5), '0001:02:05.50'));
check('time 1.2: bad input is zero', () => assert.strictEqual(R.sessionTime12('x'), '0000:00:00.00'));
check('time 1.2: negative is zero', () => assert.strictEqual(R.sessionTime12(-5), '0000:00:00.00'));
check('time 2004: duration form', () => assert.strictEqual(R.sessionTime2004(3725.4), 'PT1H2M5S'));
check('time 2004: zero', () => assert.strictEqual(R.sessionTime2004(0), 'PT0H0M0S'));

// ------------------------------------------------------------- what is seen

check('seen: counts each second once', () => {
    const s = new R.Seen();
    assert.strictEqual(s.add(3), true);
    assert.strictEqual(s.add(3), false);
    assert.strictEqual(s.count, 1);
});
check('seen: ignores junk', () => {
    const s = new R.Seen();
    s.add('x'); s.add(-1); s.add(NaN);
    assert.strictEqual(s.count, 0);
});
check('seen: percent of a total', () => {
    const s = new R.Seen([0, 1, 2, 3, 4]);
    assert.strictEqual(s.percent(10), 50);
});
check('seen: seconds past the end do not count', () => {
    const s = new R.Seen([0, 1, 50]);
    assert.strictEqual(s.percent(2), 100);
});
check('seen: percent of nothing is zero', () => assert.strictEqual(new R.Seen([1]).percent(0), 0));
check('seen: list is sorted', () => assert.deepStrictEqual(new R.Seen([5, 1, 3]).list(), [1, 3, 5]));
check('ranges: round trip', () => {
    const list = [0, 1, 2, 3, 10, 11, 20];
    assert.strictEqual(R.encodeRanges(list), '0-3,10-11,20');
    assert.deepStrictEqual(R.decodeRanges('0-3,10-11,20'), list);
});
check('ranges: empty', () => {
    assert.strictEqual(R.encodeRanges([]), '');
    assert.deepStrictEqual(R.decodeRanges(''), []);
});
check('ranges: garbage is ignored', () => assert.deepStrictEqual(R.decodeRanges('a,5-3,2,-1,9999999-99999999,7'), [2, 7]));
check('ranges: a record that is too long is shortened but never loses a second', () => {
    const list = [];
    for (let i = 0; i < 4000; i += 2) list.push(i);   // 2000 separate ranges
    const text = R.encodeRanges(list, 300);
    assert.ok(text.length <= 300, 'length ' + text.length);
    const back = new R.Seen(R.decodeRanges(text));
    list.forEach((n) => assert.ok(back.has(n), 'lost ' + n));
});

// ---------------------------------------------------------- the connection

check('connect 1.2: starts and marks the attempt incomplete', () => {
    const api = lms12();
    const conn = R.connect({ API: api, parent: null }, '1.2');
    const state = conn.start();
    assert.strictEqual(conn.available, true);
    assert.strictEqual(conn.version, '1.2');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
    assert.strictEqual(state.completed, false);
});
check('connect 1.2: an attempt already completed stays completed', () => {
    const api = lms12({ 'cmi.core.lesson_status': 'completed' });
    const conn = R.connect({ API: api }, '1.2');
    assert.strictEqual(conn.start().completed, true);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('connect 1.2: passed counts as done too', () => {
    const api = lms12({ 'cmi.core.lesson_status': 'passed' });
    assert.strictEqual(R.connect({ API: api }, '1.2').start().completed, true);
});
check('connect 1.2: complete and finish write the right values', () => {
    const api = lms12();
    const conn = R.connect({ API: api }, '1.2');
    conn.start();
    conn.complete();
    conn.finish();
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
    assert.ok(/^\d{4}:\d\d:\d\d\.\d\d$/.test(api.data['cmi.core.session_time']));
    assert.strictEqual(api.data['cmi.core.exit'], '');
    assert.deepStrictEqual(api.log.slice(-2), ['commit', 'finish']);
});
check('connect 1.2: leaving before completing suspends the attempt', () => {
    const api = lms12();
    const conn = R.connect({ API: api }, '1.2');
    conn.start();
    conn.finish();
    assert.strictEqual(api.data['cmi.core.exit'], 'suspend');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
});
check('connect 1.2: the saved state limits are kept', () => {
    const api = lms12();
    const conn = R.connect({ API: api }, '1.2');
    conn.start();
    conn.setSuspend('x'.repeat(9000));
    conn.setLocation('y'.repeat(900));
    assert.ok(api.data['cmi.suspend_data'].length <= 4000);
    assert.ok(api.data['cmi.core.lesson_location'].length <= 255);
});
check('connect 1.2: what was saved last time is handed back', () => {
    const api = lms12({ 'cmi.core.lesson_location': '42', 'cmi.suspend_data': '0-9' });
    const state = R.connect({ API: api }, '1.2').start();
    assert.strictEqual(state.location, '42');
    assert.strictEqual(state.suspend, '0-9');
});
check('connect 2004: completion, progress and exit', () => {
    const api = lms2004();
    const conn = R.connect({ API_1484_11: api }, '2004');
    conn.start();
    assert.strictEqual(api.data['cmi.completion_status'], 'incomplete');
    conn.setProgress(0.456);
    assert.strictEqual(api.data['cmi.progress_measure'], '0.46');
    conn.complete();
    conn.finish();
    assert.strictEqual(api.data['cmi.completion_status'], 'completed');
    assert.strictEqual(api.data['cmi.progress_measure'], '1');
    assert.strictEqual(api.data['cmi.exit'], 'normal');
    assert.ok(/^PT\d+H\d+M\d+S$/.test(api.data['cmi.session_time']));
    assert.deepStrictEqual(api.log.slice(-2), ['commit', 'terminate']);
});
check('connect 2004: leaving early suspends', () => {
    const api = lms2004();
    const conn = R.connect({ API_1484_11: api }, '2004');
    conn.start();
    conn.finish();
    assert.strictEqual(api.data['cmi.exit'], 'suspend');
});
check('connect auto: 2004 is preferred, 1.2 is the fallback', () => {
    assert.strictEqual(R.connect({ API_1484_11: lms2004(), API: lms12() }, 'auto').version, '2004');
    assert.strictEqual(R.connect({ API: lms12() }, 'auto').version, '1.2');
});
check('connect: the right API is not taken for the wrong version', () => {
    assert.strictEqual(R.connect({ API_1484_11: lms2004() }, '1.2').available, false);
    assert.strictEqual(R.connect({ API: lms12() }, '2004').available, false);
});
check('connect: the API is found in a parent window', () => {
    const api = lms12();
    const top = { API: api };
    const mid = { parent: top };
    mid.parent = top;
    const frame = { parent: mid };
    assert.strictEqual(R.connect(frame, '1.2').available, true);
});
check('connect: the API is found in the window that opened this one', () => {
    const api = lms12();
    const win = { opener: { API: api } };
    assert.strictEqual(R.connect(win, '1.2').available, true);
});
check('connect: a window that loops on itself is left', () => {
    const w = {};
    w.parent = w;
    assert.strictEqual(R.connect(w, '1.2').available, false);
});
check('connect: without an LMS nothing happens and nothing breaks', () => {
    const conn = R.connect({}, 'auto');
    const state = conn.start();
    conn.setLocation('1'); conn.setSuspend('2'); conn.setProgress(0.5); conn.complete(); conn.finish();
    assert.strictEqual(conn.available, false);
    assert.strictEqual(state.completed, false);
});
check('connect: an LMS that throws does not break the page', () => {
    const api = lms12();
    api.LMSSetValue = () => { throw new Error('gone'); };
    const conn = R.connect({ API: api }, '1.2');
    conn.start();
    conn.complete();
    conn.finish();
});
check('connect: nothing is written before the attempt has started', () => {
    const api = lms12();
    const conn = R.connect({ API: api }, '1.2');
    assert.strictEqual(conn.set('cmi.core.lesson_status', 'completed'), false);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'not attempted');
});

// ---------------------------------------------------------------- the session

check('session: completes when enough has been seen, not before', () => {
    const api = lms12();
    const session = R.createSession({ API: api }, { version: '1.2', threshold: 90 }, null);
    for (let s = 0; s < 8; s++) session.mark(s);
    session.evaluate(10);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
    session.mark(8);
    session.evaluate(10);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('session: earlier progress is restored', () => {
    const api = lms12({ 'cmi.suspend_data': '0-8', 'cmi.core.lesson_location': '8' });
    const session = R.createSession({ API: api }, { version: '1.2', threshold: 90 }, null);
    assert.strictEqual(session.seen.count, 9);
    assert.strictEqual(session.restoredLocation, '8');
    session.mark(9);
    session.evaluate(10);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('session: save writes the state and the location', () => {
    const api = lms12();
    const session = R.createSession({ API: api }, { version: '1.2', threshold: 100 }, null);
    session.mark(0); session.mark(1); session.mark(5);
    session.save('5', 10);
    assert.strictEqual(api.data['cmi.suspend_data'], '0-1,5');
    assert.strictEqual(api.data['cmi.core.lesson_location'], '5');
});
check('session: the interface is told the progress and when it is done', () => {
    const api = lms12();
    const events = [];
    const ui = { progress: (p, d) => events.push(['p', Math.round(p), d]), done: () => events.push(['done']) };
    const session = R.createSession({ API: api }, { version: '1.2', threshold: 50 }, ui);
    session.mark(0); session.mark(1);
    session.evaluate(4);
    assert.deepStrictEqual(events, [['p', 50, true], ['done']]);
});
check('session: an attempt completed before shows as done at once', () => {
    const api = lms12({ 'cmi.core.lesson_status': 'completed' });
    let done = 0;
    R.createSession({ API: api }, { version: '1.2' }, { done: () => done++ });
    assert.strictEqual(done, 1);
});

// ----------------------------------------------------------- pretend page

function element(extra) {
    const handlers = {};
    return Object.assign({
        handlers,
        style: {}, className: '', textContent: '', disabled: false,
        addEventListener(type, fn) { (handlers[type] = handlers[type] || []).push(fn); },
        fire(type, event) { (handlers[type] || []).forEach((fn) => fn(event || {})); },
    }, extra || {});
}

function page(elements, config, extraDoc) {
    const doc = element(Object.assign({
        elements,
        getElementById(id) {
            if (id === 'sco-config') return { textContent: JSON.stringify(config) };
            return elements[id] || null;
        },
        getElementsByClassName(name) { return elements['.' + name] || []; },
        documentElement: { clientHeight: 800 },
    }, extraDoc || {}));
    const timers = [];
    const win = element({
        innerHeight: 800,
        API: config.__api,
        setTimeout(fn, ms) { timers.push({ fn, ms, kind: 'timeout' }); return timers.length; },
        setInterval(fn, ms) { timers.push({ fn, ms, kind: 'interval' }); return timers.length; },
        clearInterval() {},
        timers,
    });
    win.document = doc;
    return { win, doc, timers };
}

const labels = { progress: 'Watched {percent}%', done: 'Completed', page: 'Page {n} of {total}', scroll: 'Scroll to the end', wait: 'Wait {s}', finish: 'I have finished' };

// ------------------------------------------------------------ video / audio

function mediaPage(api, duration, threshold) {
    const media = element({ currentTime: 0, duration, paused: true, seeking: false });
    const p = page({ 'sco-media': media, 'sco-bar': { style: {} }, 'sco-status': { textContent: '' }, 'sco-progress': { className: '' } }, { mode: 'media', version: '1.2', threshold, labels, __api: api });
    R.start(p.win, p.doc);
    media.fire('loadedmetadata');
    return { media, p };
}
function play(media, from, to) {
    media.paused = false;
    for (let t = from; t <= to; t += 1) {
        media.currentTime = t;
        media.fire('timeupdate');
    }
}

check('media: playing it through completes it', () => {
    const api = lms12();
    const { media } = mediaPage(api, 20, 90);
    play(media, 0, 19);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('media: playing half is not enough', () => {
    const api = lms12();
    const { media } = mediaPage(api, 20, 90);
    play(media, 0, 9);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
});
check('media: skipping to the end earns nothing', () => {
    const api = lms12();
    const { media } = mediaPage(api, 20, 90);
    play(media, 0, 2);
    media.seeking = true; media.fire('seeking'); media.currentTime = 19; media.seeking = false; media.fire('seeked');
    play(media, 19, 19);
    assert.notStrictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('media: jumping forward without the seek events earns nothing either', () => {
    const api = lms12();
    const { media } = mediaPage(api, 20, 90);
    play(media, 0, 2);
    media.currentTime = 18; media.fire('timeupdate');
    media.currentTime = 19; media.fire('timeupdate');
    assert.notStrictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('media: time while paused does not count', () => {
    const api = lms12();
    const { media } = mediaPage(api, 20, 90);
    media.paused = true;
    for (let t = 0; t < 20; t++) { media.currentTime = t; media.fire('timeupdate'); }
    assert.notStrictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('media: leaving saves where the learner got to', () => {
    const api = lms12();
    const { media, p } = mediaPage(api, 20, 90);
    play(media, 0, 6);
    p.win.fire('pagehide');
    assert.strictEqual(api.data['cmi.core.lesson_location'], '6');
    assert.strictEqual(api.data['cmi.suspend_data'], '0-5');
    assert.strictEqual(api.data['cmi.core.exit'], 'suspend');
});
check('media: coming back resumes at the saved place and keeps what was watched', () => {
    const api = lms12({ 'cmi.core.lesson_status': 'incomplete', 'cmi.core.lesson_location': '12', 'cmi.suspend_data': '0-11' });
    const { media } = mediaPage(api, 20, 90);
    assert.strictEqual(media.currentTime, 12);
    play(media, 12, 19);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('media: a finished attempt does not jump to the old place', () => {
    const api = lms12({ 'cmi.core.lesson_status': 'completed', 'cmi.core.lesson_location': '12', 'cmi.suspend_data': '0-19' });
    const { media } = mediaPage(api, 20, 90);
    assert.strictEqual(media.currentTime, 0);
});
check('media: the page shows progress and then the done message', () => {
    const api = lms12();
    const { media, p } = mediaPage(api, 10, 100);
    play(media, 0, 5);
    assert.strictEqual(p.doc.elements['sco-status'].textContent, 'Watched 50%');
    play(media, 6, 10);
    assert.strictEqual(p.doc.elements['sco-status'].textContent, 'Completed');
    assert.ok(p.doc.elements['sco-progress'].className.indexOf('is-done') >= 0);
});
check('media: a video without a known length is not completed', () => {
    const api = lms12();
    const { media } = mediaPage(api, NaN, 90);
    play(media, 0, 30);
    assert.notStrictEqual(api.data['cmi.core.lesson_status'], 'completed');
});

// ------------------------------------------------------------------ pages

function pagesPage(api, count, threshold) {
    const pages = [];
    for (let i = 0; i < count; i++) pages.push(element());
    const prev = element(); const next = element(); const counter = { textContent: '' };
    const p = page({ '.sco-page': pages, 'sco-prev': prev, 'sco-next': next, 'sco-counter': counter, 'sco-bar': { style: {} }, 'sco-status': { textContent: '' }, 'sco-progress': { className: '' } },
        { mode: 'pages', version: '1.2', threshold, labels, __api: api });
    R.start(p.win, p.doc);
    return { pages, prev, next, counter, p };
}

check('pages: only the first page is shown at the start', () => {
    const { pages, counter } = pagesPage(lms12(), 3, 100);
    assert.deepStrictEqual(pages.map((x) => x.style.display), ['block', 'none', 'none']);
    assert.strictEqual(counter.textContent, 'Page 1 of 3');
});
check('pages: going through every page completes it', () => {
    const api = lms12();
    const { next } = pagesPage(api, 3, 100);
    next.fire('click');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
    next.fire('click');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('pages: the buttons are off at the ends', () => {
    const { prev, next } = pagesPage(lms12(), 2, 100);
    assert.strictEqual(prev.disabled, true);
    assert.strictEqual(next.disabled, false);
    next.fire('click');
    assert.strictEqual(prev.disabled, false);
    assert.strictEqual(next.disabled, true);
});
check('pages: the arrow keys turn the pages', () => {
    const api = lms12();
    const { p } = pagesPage(api, 2, 100);
    p.doc.fire('keydown', { key: 'ArrowRight' });
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('pages: it cannot go past either end', () => {
    const { prev, next, pages } = pagesPage(lms12(), 2, 100);
    prev.fire('click');
    next.fire('click'); next.fire('click'); next.fire('click');
    assert.strictEqual(pages[1].style.display, 'block');
});
check('pages: the place is saved and found again', () => {
    const api = lms12();
    const first = pagesPage(api, 5, 100);
    first.next.fire('click'); first.next.fire('click');
    first.p.win.fire('pagehide');
    assert.strictEqual(api.data['cmi.core.lesson_location'], '2');
    const again = pagesPage(api, 5, 100);
    assert.strictEqual(again.pages[2].style.display, 'block');
});
check('pages: a lower threshold completes sooner', () => {
    const api = lms12();
    const { next } = pagesPage(api, 4, 50);
    next.fire('click');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('pages: a document with no pages does nothing', () => {
    const api = lms12();
    const p = page({ '.sco-page': [] }, { mode: 'pages', version: '1.2', labels, __api: api });
    R.start(p.win, p.doc);
    assert.strictEqual(api.log.length, 0);
});

// ------------------------------------------------------------ scrolling text

function scrollPage(api, endTop) {
    const end = { top: endTop, getBoundingClientRect() { return { top: this.top }; } };
    const p = page({ 'sco-end': end, 'sco-bar': { style: {} }, 'sco-status': { textContent: '' }, 'sco-progress': { className: '' } },
        { mode: 'scroll', version: '1.2', threshold: 100, labels, __api: api });
    R.start(p.win, p.doc);
    return { end, p };
}
check('scroll: reaching the end completes it', () => {
    const api = lms12();
    const { end, p } = scrollPage(api, 3000);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
    p.win.fire('scroll');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
    end.top = 600;
    p.win.fire('scroll');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('scroll: a short document completes after a moment, not at once', () => {
    const api = lms12();
    const { p } = scrollPage(api, 300);
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
    const timer = p.timers.find((t) => t.kind === 'timeout');
    assert.ok(timer && timer.ms >= 3000);
    timer.fn();
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('scroll: a browser that holds back scroll events is covered by looking once a second', () => {
    const api = lms12();
    const { end, p } = scrollPage(api, 3000);
    const look = p.timers.find((t) => t.kind === 'interval');
    assert.ok(look && look.ms === 1000);
    look.fn();
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'incomplete');
    end.top = 500;
    look.fn();
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('scroll: a short document does not start the once-a-second look (it has its own wait)', () => {
    const { p } = scrollPage(lms12(), 300);
    assert.strictEqual(p.timers.filter((t) => t.kind === 'interval').length, 0);
});
check('scroll: it completes only once', () => {
    const api = lms12();
    const { end, p } = scrollPage(api, 3000);
    end.top = 100;
    p.win.fire('scroll'); p.win.fire('scroll');
    assert.strictEqual(api.log.filter((l) => l === 'set cmi.core.lesson_status=completed').length, 1);
});

// ---------------------------------------------------------------- confirm

function confirmPage(api, minSeconds) {
    const button = element({ textContent: '' });
    const p = page({ 'sco-finish': button, 'sco-bar': { style: {} }, 'sco-status': { textContent: '' }, 'sco-progress': { className: '' } },
        { mode: 'confirm', version: '1.2', minSeconds, labels, __api: api });
    R.start(p.win, p.doc);
    return { button, p };
}
check('confirm: the button waits, then can be used', () => {
    const api = lms12();
    const { button, p } = confirmPage(api, 3);
    assert.strictEqual(button.disabled, true);
    assert.strictEqual(button.textContent, 'Wait 3');
    button.fire('click');
    assert.notStrictEqual(api.data['cmi.core.lesson_status'], 'completed');
    const tick = p.timers.find((t) => t.kind === 'interval').fn;
    tick(); tick(); tick();
    assert.strictEqual(button.disabled, false);
    assert.strictEqual(button.textContent, 'I have finished');
    button.fire('click');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('confirm: no wait when the setting is zero', () => {
    const api = lms12();
    const { button } = confirmPage(api, 0);
    assert.strictEqual(button.disabled, false);
    button.fire('click');
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});
check('confirm: a finished attempt hides the button', () => {
    const api = lms12({ 'cmi.core.lesson_status': 'completed' });
    const { button } = confirmPage(api, 5);
    assert.strictEqual(button.style.display, 'none');
});

// ------------------------------------------------------------------ image

check('glance: an image completes after its moment', () => {
    const api = lms12();
    const p = page({ 'sco-bar': { style: {} }, 'sco-status': { textContent: '' }, 'sco-progress': { className: '' } }, { mode: 'glance', version: '1.2', minSeconds: 2, labels, __api: api });
    R.start(p.win, p.doc);
    assert.notStrictEqual(api.data['cmi.core.lesson_status'], 'completed');
    p.timers.find((t) => t.kind === 'timeout').fn();
    assert.strictEqual(api.data['cmi.core.lesson_status'], 'completed');
});

// ----------------------------------------------------------------- the rest

check('start: a page with an unknown mode does nothing', () => {
    const p = page({}, { mode: 'nonsense', labels, __api: lms12() });
    assert.strictEqual(R.start(p.win, p.doc), null);
});
check('start: a page with a broken config does not throw', () => {
    const doc = { getElementById: () => ({ textContent: '{broken' }) };
    assert.strictEqual(R.start({}, doc), null);
});

console.log('\n' + passed + ' passed, ' + failed + ' failed');
process.exit(failed === 0 ? 0 : 1);
