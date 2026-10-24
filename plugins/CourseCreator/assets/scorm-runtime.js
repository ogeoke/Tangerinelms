/*
 * Runtime of the SCORM packages made by the Tangerine365 SCORM Converter.
 *
 * Two parts. The first is plain logic with no page in it (time formats, the record of what has been watched, the SCORM
 * connection for 1.2 and 2004) and is tested with Node. The second is the small amount of page code for each kind of content:
 * video and audio, pages (slides, PDF pages), scrolling documents, an embedded PDF, and a single image.
 *
 * Written in plain ES5 so that it runs in older browsers and in the web views of mobile apps.
 */
(function (global) {
    'use strict';

    var Runtime = {};

    // ---------------------------------------------------------------- time

    function pad(n, size) {
        var s = String(n);
        while (s.length < size) {
            s = '0' + s;
        }
        return s;
    }

    /** SCORM 1.2 session time: HHHH:MM:SS.SS */
    Runtime.sessionTime12 = function (seconds) {
        seconds = Math.max(0, Number(seconds) || 0);
        var hundredths = Math.round(seconds * 100);
        var h = Math.floor(hundredths / 360000);
        var m = Math.floor((hundredths % 360000) / 6000);
        var s = Math.floor((hundredths % 6000) / 100);
        var c = hundredths % 100;
        return pad(h, 4) + ':' + pad(m, 2) + ':' + pad(s, 2) + '.' + pad(c, 2);
    };

    /** SCORM 2004 session time: an ISO 8601 duration such as PT1H2M3S */
    Runtime.sessionTime2004 = function (seconds) {
        seconds = Math.max(0, Math.round(Number(seconds) || 0));
        var h = Math.floor(seconds / 3600);
        var m = Math.floor((seconds % 3600) / 60);
        var s = seconds % 60;
        return 'PT' + h + 'H' + m + 'M' + s + 'S';
    };

    // ------------------------------------------------- what has been seen

    /**
     * The set of whole seconds (or page numbers) the learner has really seen, kept as sorted unique integers. Only
     * continuous playback adds to it, so skipping ahead does not count as watching.
     */
    function Seen(initial) {
        this.items = {};
        this.count = 0;
        if (initial) {
            for (var i = 0; i < initial.length; i++) {
                this.add(initial[i]);
            }
        }
    }

    Seen.prototype.add = function (n) {
        n = Math.floor(Number(n));
        if (isNaN(n) || n < 0 || this.items[n]) {
            return false;
        }
        this.items[n] = true;
        this.count++;
        return true;
    };

    Seen.prototype.has = function (n) {
        return !!this.items[Math.floor(Number(n))];
    };

    Seen.prototype.list = function () {
        var out = [];
        for (var k in this.items) {
            if (Object.prototype.hasOwnProperty.call(this.items, k)) {
                out.push(parseInt(k, 10));
            }
        }
        out.sort(function (a, b) {
            return a - b;
        });
        return out;
    };

    /** percent of a total (seconds of a video, number of pages) that has been seen, 0 to 100 */
    Seen.prototype.percent = function (total) {
        total = Math.floor(Number(total));
        if (!total || total < 1) {
            return 0;
        }
        var seen = 0;
        for (var k in this.items) {
            if (Object.prototype.hasOwnProperty.call(this.items, k) && parseInt(k, 10) < total) {
                seen++;
            }
        }
        return Math.min(100, (seen / total) * 100);
    };

    /** "0-12,30-45": the seen numbers as ranges, short enough for the limit SCORM 1.2 puts on the saved state */
    Runtime.encodeRanges = function (list, maxLength) {
        var ranges = [];
        var i;
        for (i = 0; i < list.length; i++) {
            var n = list[i];
            if (ranges.length && ranges[ranges.length - 1][1] === n - 1) {
                ranges[ranges.length - 1][1] = n;
            } else {
                ranges.push([n, n]);
            }
        }
        function text() {
            var parts = [];
            for (var j = 0; j < ranges.length; j++) {
                parts.push(ranges[j][0] === ranges[j][1] ? String(ranges[j][0]) : ranges[j][0] + '-' + ranges[j][1]);
            }
            return parts.join(',');
        }
        var out = text();
        // too long: close the smallest gaps first (this can only make the record a little more generous, never lose a range)
        while (maxLength && out.length > maxLength && ranges.length > 1) {
            var best = 1;
            for (i = 2; i < ranges.length; i++) {
                if (ranges[i][0] - ranges[i - 1][1] < ranges[best][0] - ranges[best - 1][1]) {
                    best = i;
                }
            }
            ranges[best - 1][1] = ranges[best][1];
            ranges.splice(best, 1);
            out = text();
        }
        return out;
    };

    Runtime.decodeRanges = function (text) {
        var list = [];
        if (!text) {
            return list;
        }
        var parts = String(text).split(',');
        for (var i = 0; i < parts.length; i++) {
            var m = /^(\d+)(?:-(\d+))?$/.exec(parts[i]);
            if (!m) {
                continue;
            }
            var from = parseInt(m[1], 10);
            var to = m[2] === undefined ? from : parseInt(m[2], 10);
            if (to < from || to - from > 200000) {
                continue;
            }
            for (var n = from; n <= to; n++) {
                list.push(n);
            }
        }
        return list;
    };

    Runtime.Seen = Seen;

    // ----------------------------------------------------- SCORM connection

    function isTrue(value) {
        return value === true || value === 'true';
    }

    function findApi(win, name) {
        var tries = 0;
        var current = win;
        while (current && tries < 20) {
            try {
                if (current[name]) {
                    return current[name];
                }
                if (current.parent && current.parent !== current) {
                    current = current.parent;
                } else {
                    break;
                }
            } catch (e) {
                break;
            }
            tries++;
        }
        return null;
    }

    function discover(win, name) {
        var api = findApi(win, name);
        if (!api) {
            try {
                if (win.opener) {
                    api = findApi(win.opener, name);
                }
            } catch (e) {
                api = null;
            }
        }
        return api;
    }

    /**
     * A connection to the LMS that hides the difference between SCORM 1.2 and 2004. When the page is opened outside an LMS
     * there is no connection and every call does nothing, so the content can still be tried out.
     *
     * @param {object} win the window to start looking from
     * @param {string} version "1.2" or "2004"; "auto" tries 2004 first, then 1.2
     */
    Runtime.connect = function (win, version) {
        var api = null;
        var kind = null;
        if (version === '2004' || version === 'auto') {
            api = discover(win, 'API_1484_11');
            kind = api ? '2004' : null;
        }
        if (!api && (version === '1.2' || version === 'auto')) {
            api = discover(win, 'API');
            kind = api ? '1.2' : null;
        }
        var is2004 = kind === '2004';
        var started = new Date().getTime();
        var open = false;
        var completed = false;
        var passed = false;

        var conn = {
            available: !!api,
            version: kind,
            isCompleted: function () {
                return completed;
            },
            get: function (name) {
                if (!api || !open) {
                    return '';
                }
                try {
                    return String(is2004 ? api.GetValue(name) : api.LMSGetValue(name));
                } catch (e) {
                    return '';
                }
            },
            set: function (name, value) {
                if (!api || !open) {
                    return false;
                }
                try {
                    return isTrue(is2004 ? api.SetValue(name, String(value)) : api.LMSSetValue(name, String(value)));
                } catch (e) {
                    return false;
                }
            },
            commit: function () {
                if (!api || !open) {
                    return false;
                }
                try {
                    return isTrue(is2004 ? api.Commit('') : api.LMSCommit(''));
                } catch (e) {
                    return false;
                }
            },
            /** Starts the attempt. Returns what was saved last time: location, suspend (text) and whether it was already completed. */
            start: function () {
                var state = { location: '', suspend: '', completed: false };
                if (!api) {
                    return state;
                }
                try {
                    open = isTrue(is2004 ? api.Initialize('') : api.LMSInitialize(''));
                } catch (e) {
                    open = false;
                }
                if (!open) {
                    return state;
                }
                var status = is2004 ? conn.get('cmi.completion_status') : conn.get('cmi.core.lesson_status');
                state.completed = status === 'completed' || status === 'passed';
                completed = state.completed;
                state.location = conn.get(is2004 ? 'cmi.location' : 'cmi.core.lesson_location');
                state.suspend = conn.get('cmi.suspend_data');
                if (!state.completed && (status === 'not attempted' || status === 'unknown' || status === '')) {
                    conn.set(is2004 ? 'cmi.completion_status' : 'cmi.core.lesson_status', 'incomplete');
                }
                conn.commit();
                return state;
            },
            setLocation: function (value) {
                conn.set(is2004 ? 'cmi.location' : 'cmi.core.lesson_location', String(value).substring(0, is2004 ? 1000 : 255));
            },
            setSuspend: function (value) {
                conn.set('cmi.suspend_data', String(value).substring(0, is2004 ? 64000 : 4000));
            },
            /** progress between 0 and 1 (SCORM 2004 keeps it, 1.2 has no place for it) */
            setProgress: function (fraction) {
                if (is2004) {
                    conn.set('cmi.progress_measure', Math.max(0, Math.min(1, fraction)).toFixed(2));
                }
            },
            complete: function () {
                if (completed) {
                    return;
                }
                completed = true;
                if (is2004) {
                    conn.set('cmi.completion_status', 'completed');
                    conn.set('cmi.progress_measure', '1');
                    conn.set('cmi.success_status', passed ? 'passed' : 'unknown');
                } else {
                    conn.set('cmi.core.lesson_status', passed ? 'passed' : 'completed');
                }
                conn.commit();
            },
            /**
             * The score of the activities of a lesson (right answers over all answers). The status is only ever raised: a lesson that was passed stays passed,
             * and a lesson that is not passed is left as it is (reading it to the end completes it; a low score does not fail it).
             */
            setScore: function (raw, max, passPercent) {
                if (!api || !open || !(max > 0)) {
                    return;
                }
                var fraction = Math.max(0, Math.min(1, raw / max));
                var pass = fraction * 100 >= (Number(passPercent) || 80);
                if (is2004) {
                    conn.set('cmi.score.min', '0');
                    conn.set('cmi.score.max', String(max));
                    conn.set('cmi.score.raw', String(raw));
                    conn.set('cmi.score.scaled', fraction.toFixed(2));
                } else {
                    conn.set('cmi.core.score.min', '0');
                    conn.set('cmi.core.score.max', String(max));
                    conn.set('cmi.core.score.raw', String(raw));
                }
                if (pass && !passed) {
                    passed = true;
                    completed = true;
                    if (is2004) {
                        conn.set('cmi.success_status', 'passed');
                        conn.set('cmi.completion_status', 'completed');
                    } else {
                        conn.set('cmi.core.lesson_status', 'passed');
                    }
                }
                conn.commit();
            },
            finish: function () {
                if (!api || !open) {
                    return;
                }
                var seconds = (new Date().getTime() - started) / 1000;
                if (is2004) {
                    conn.set('cmi.session_time', Runtime.sessionTime2004(seconds));
                    conn.set('cmi.exit', completed ? 'normal' : 'suspend');
                } else {
                    conn.set('cmi.core.session_time', Runtime.sessionTime12(seconds));
                    conn.set('cmi.core.exit', completed ? '' : 'suspend');
                }
                conn.commit();
                try {
                    if (is2004) {
                        api.Terminate('');
                    } else {
                        api.LMSFinish('');
                    }
                } catch (e) {
                    // the LMS window may already be closing
                }
                open = false;
            }
        };
        return conn;
    };

    // ---------------------------------------------------------- page code

    /**
     * Keeps what has been seen, saves it now and then, completes the attempt once enough has been seen, and says so on the page.
     * Shared by every kind of content.
     */
    Runtime.createSession = function (win, config, ui) {
        var conn = Runtime.connect(win, config.version || 'auto');
        var state = conn.start();
        var seen = new Seen(Runtime.decodeRanges(state.suspend));
        var threshold = Number(config.threshold) || 100;
        var dirty = false;
        var doneCallbacks = [];
        var session = {
            conn: conn,
            seen: seen,
            restoredLocation: state.location,
            wasCompleted: state.completed,
            threshold: threshold,
            mark: function (n) {
                if (seen.add(n)) {
                    dirty = true;
                    return true;
                }
                return false;
            },
            /** @param {number} total seconds or pages in all */
            evaluate: function (total) {
                var percent = seen.percent(total);
                if (ui && ui.progress) {
                    ui.progress(percent, conn.isCompleted() || percent >= threshold);
                }
                if (!conn.isCompleted() && percent >= threshold) {
                    session.completeNow();
                }
                return percent;
            },
            completeNow: function () {
                conn.complete();
                if (ui && ui.done) {
                    ui.done();
                }
                session.finished();
            },
            /** what to do once the lesson is completed (the Next button of a locked course unlocks) */
            onDone: function (fn) {
                if (conn.isCompleted() || state.completed) {
                    fn();
                } else {
                    doneCallbacks.push(fn);
                }
            },
            finished: function () {
                while (doneCallbacks.length) {
                    try {
                        doneCallbacks.shift()();
                    } catch (e) {
                        // a button that cannot unlock must not stop the lesson from completing
                    }
                }
                // the player's menu was drawn before this lesson was completed: ask it to read the lessons again, so the next one is open when Next is pressed
                if (typeof win.setTimeout !== 'function') {
                    return;
                }
                win.setTimeout(function () {
                    try {
                        var host = win.parent;
                        if (host && host !== win && host.StdUIPlayer && typeof host.StdUIPlayer.refresh === 'function') {
                            host.StdUIPlayer.refresh();
                        }
                    } catch (e) {
                        // a player of another site cannot be reached
                    }
                }, 900);
            },
            save: function (location, total) {
                if (dirty || location !== undefined) {
                    conn.setSuspend(Runtime.encodeRanges(seen.list(), is2004Limit(conn)));
                    if (location !== undefined) {
                        conn.setLocation(location);
                    }
                    if (total) {
                        conn.setProgress(seen.percent(total) / 100);
                    }
                    conn.commit();
                    dirty = false;
                }
            },
            end: function () {
                conn.finish();
            }
        };
        if (state.completed && ui && ui.done) {
            ui.done();
        }
        return session;
    };

    function is2004Limit(conn) {
        return conn.version === '2004' ? 60000 : 3500;
    }

    // ------------------------------------------------------- the page kinds

    function byId(doc, id) {
        return doc.getElementById(id);
    }

    function readConfig(doc) {
        var node = byId(doc, 'sco-config');
        try {
            return node ? JSON.parse(node.textContent || node.innerText || '{}') : {};
        } catch (e) {
            return {};
        }
    }

    function setText(node, text) {
        if (node) {
            node.textContent = text;
        }
    }

    function makeUi(doc, labels) {
        var bar = byId(doc, 'sco-bar');
        var label = byId(doc, 'sco-status');
        return {
            progress: function (percent, done) {
                if (bar) {
                    bar.style.width = Math.round(percent) + '%';
                }
                if (!done) {
                    setText(label, labels.progress.replace('{percent}', String(Math.round(percent))));
                }
            },
            done: function () {
                if (bar) {
                    bar.style.width = '100%';
                }
                setText(label, labels.done);
                var box = byId(doc, 'sco-progress');
                if (box && box.className.indexOf('is-done') < 0) {
                    box.className += ' is-done';
                }
            }
        };
    }

    function onLeave(win, fn) {
        var called = false;
        function once() {
            if (!called) {
                called = true;
                fn();
            }
        }
        win.addEventListener('pagehide', once);
        win.addEventListener('beforeunload', once);
        win.addEventListener('unload', once);
    }

    // video and audio: only continuous playing counts
    function startMedia(win, doc, config, labels) {
        var media = byId(doc, 'sco-media');
        if (!media) {
            return;
        }
        var ui = makeUi(doc, labels);
        var session = Runtime.createSession(win, config, ui);
        var last = null;
        var lastSaved = 0;

        function total() {
            return isFinite(media.duration) ? Math.floor(media.duration) : 0;
        }
        function tick() {
            var t = media.currentTime;
            if (!media.paused && !media.seeking && last !== null && t >= last && t - last < 1.6) {
                // a second counts once playing has gone past its end
                for (var s = Math.floor(last); s < Math.floor(t); s++) {
                    if (s < total()) {
                        session.mark(s);
                    }
                }
            }
            last = t;
            session.evaluate(total());
            var now = new Date().getTime();
            if (now - lastSaved > 15000) {
                lastSaved = now;
                session.save(String(Math.floor(t)), total());
            }
        }
        media.addEventListener('loadedmetadata', function () {
            var at = parseInt(session.restoredLocation, 10);
            if (!session.wasCompleted && at > 0 && at < total() - 2) {
                try {
                    media.currentTime = at;
                } catch (e) {
                    // not seekable yet
                }
            }
            session.evaluate(total());
        });
        media.addEventListener('timeupdate', tick);
        media.addEventListener('seeking', function () {
            last = null;
        });
        media.addEventListener('seeked', function () {
            last = media.currentTime;
        });
        media.addEventListener('pause', function () {
            session.save(String(Math.floor(media.currentTime)), total());
        });
        media.addEventListener('ended', function () {
            tick();
            session.save(String(Math.floor(media.currentTime)), total());
        });
        onLeave(win, function () {
            session.save(String(Math.floor(media.currentTime)), total());
            session.end();
        });
        return session;
    }

    // pages: slides of a presentation or pages of a PDF; every page has to be shown
    function startPages(win, doc, config, labels) {
        var pages = doc.getElementsByClassName('sco-page');
        var count = pages.length;
        if (!count) {
            return;
        }
        var ui = makeUi(doc, labels);
        var session = Runtime.createSession(win, config, ui);
        var current = 0;
        var prev = byId(doc, 'sco-prev');
        var next = byId(doc, 'sco-next');
        var counter = byId(doc, 'sco-counter');

        function show(i) {
            current = Math.max(0, Math.min(count - 1, i));
            for (var k = 0; k < count; k++) {
                pages[k].style.display = k === current ? 'block' : 'none';
            }
            session.mark(current);
            setText(counter, labels.page.replace('{n}', String(current + 1)).replace('{total}', String(count)));
            if (prev) {
                prev.disabled = current === 0;
            }
            if (next) {
                next.disabled = current === count - 1;
            }
            session.evaluate(count);
            session.save(String(current), count);
        }
        if (prev) {
            prev.addEventListener('click', function () {
                show(current - 1);
            });
        }
        if (next) {
            next.addEventListener('click', function () {
                show(current + 1);
            });
        }
        doc.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight' || e.key === 'PageDown') {
                show(current + 1);
            } else if (e.key === 'ArrowLeft' || e.key === 'PageUp') {
                show(current - 1);
            }
        });
        var at = parseInt(session.restoredLocation, 10);
        show(session.wasCompleted || isNaN(at) ? 0 : at);
        onLeave(win, function () {
            session.save(String(current), count);
            session.end();
        });
        return session;
    }

    // a text document: complete once the end has been on the screen
    /** the activities of a lesson (cc-activities.js, when the page has any) report what the learner scored */
    function bindActivities(win, session, config) {
        var activities = win.CCActivities;
        if (!activities || typeof activities.onChange !== 'function') {
            return;
        }
        activities.onChange(function (s) {
            session.conn.setScore(s.score, s.max, config.activityPass);
        });
    }

    function startScroll(win, doc, config, labels) {
        var end = byId(doc, 'sco-end');
        var ui = makeUi(doc, labels);
        var session = Runtime.createSession(win, config, ui);
        bindActivities(win, session, config);
        var done = session.wasCompleted;
        function reached() {
            if (!done) {
                done = true;
                session.completeNow();
            }
        }
        function check() {
            if (end && end.getBoundingClientRect().top < (win.innerHeight || doc.documentElement.clientHeight) + 4) {
                return true;
            }
            return false;
        }
        if (!done) {
            setText(byId(doc, 'sco-status'), labels.scroll);
            if (check()) {
                // the whole document fits on the screen: give the learner a moment to read it
                win.setTimeout(reached, 4000);
            } else {
                var look = function () {
                    if (check()) {
                        reached();
                    }
                };
                win.addEventListener('scroll', look);
                // some browsers and phone web views hold back scroll events, so the end is also looked for once a second
                win.setInterval(look, 1000);
            }
        }
        // where the learner stopped reading: kept with the attempt, so Resume brings them back to the same place (Start again begins at the top)
        var host = playerOf(win);
        var again = !!(host && host.__ccRestart);
        if (config.role === 'cover') {
            try {
                if (host) {
                    host.__ccRestart = false;
                }
            } catch (e) {
                // the player is of another site
            }
        } else if (!config.role) {
            var at = parseInt(session.restoredLocation, 10);
            if (!again && at > 0) {
                win.setTimeout(function () {
                    win.scrollTo(0, at);
                }, 60);
            }
        }
        onLeave(win, function () {
            session.save(config.role ? undefined : String(Math.max(0, Math.round(win.pageYOffset || 0))), 0);
            session.end();
        });
        return session;
    }

    // an embedded PDF, or any document the browser shows itself: the learner says when they have finished
    function startConfirm(win, doc, config, labels) {
        var button = byId(doc, 'sco-finish');
        var ui = makeUi(doc, labels);
        var session = Runtime.createSession(win, config, ui);
        var wait = Math.max(0, Number(config.minSeconds) || 0);
        if (session.wasCompleted) {
            if (button) {
                button.style.display = 'none';
            }
        } else if (button) {
            button.disabled = true;
            var left = wait;
            var update = function () {
                setText(button, left > 0 ? labels.wait.replace('{s}', String(left)) : labels.finish);
                button.disabled = left > 0;
            };
            update();
            var timer = win.setInterval(function () {
                left--;
                update();
                if (left <= 0) {
                    win.clearInterval(timer);
                }
            }, 1000);
            button.addEventListener('click', function () {
                if (!button.disabled) {
                    session.completeNow();
                    button.style.display = 'none';
                    session.save(undefined, 0);
                }
            });
        }
        onLeave(win, function () {
            session.end();
        });
        return session;
    }

    // a picture: complete after it has been on the screen a moment
    function startGlance(win, doc, config, labels) {
        var ui = makeUi(doc, labels);
        var session = Runtime.createSession(win, config, ui);
        if (!session.wasCompleted) {
            win.setTimeout(function () {
                session.completeNow();
                session.save(undefined, 0);
            }, Math.max(0, Number(config.minSeconds) || 2) * 1000);
        }
        onLeave(win, function () {
            session.end();
        });
        return session;
    }

    // ---- moving between the lessons of the package from the page itself: Previous, Next (Start on the cover) and Exit (on the last page)
    // The LMS's player holds the lessons and this page runs in a frame of it, on the same site, so it can ask the player to move (the player's own functions
    // playPrevSco, playNextSco and closeScormPlayer). A page opened on its own has no player, and then it has no buttons.
    function playerOf(win) {
        try {
            var host = win.parent;
            if (host && host !== win && host.scormPlayer && typeof host.scormPlayer.playNextSco === 'function') {
                return host;
            }
        } catch (e) {
            // a player of another site cannot be reached: no buttons
        }
        return null;
    }

    // where the learner is in the course, from the player's own list of lessons (the first page is the cover and the last the exit page): the lessons they have started,
    // the first one that is not finished, and the id of the first lesson
    function courseProgress(player) {
        var out = {started: false, resume: null, first: null};
        try {
            var nodes = player.xmlTree.selectNodes('//item[@isLeaf="1"]');
            for (var i = 1; i < nodes.length - 1; i++) {
                var id = nodes[i].getAttribute('id');
                var status = nodes[i].getAttribute('status');
                var done = status === 'completed' || status === 'passed';
                if (out.first === null) {
                    out.first = id;
                }
                if (done || status === 'incomplete') {
                    out.started = true;
                }
                if (!done && out.resume === null) {
                    out.resume = id;
                }
            }
        } catch (e) {
            // the list cannot be read: the cover offers Start course only
        }
        return out;
    }

    function pager(win, doc, config, labels, session) {
        var host = playerOf(win);
        if (!host || byId(doc, 'sco-pager')) {
            return null;
        }
        var player = host.scormPlayer;
        var hasPrev = false;
        var hasNext = false;
        // the player's own prevScoExists() and nextScoExists() measure from the lesson it has queued next, which is one step ahead once a lesson has started: the tree is asked directly
        try {
            var current = player.getCurrScoId();
            if (!current) {
                return null;
            }
            hasPrev = player.getPrevScoId(current) !== null;
            hasNext = player.getNextScoId(current) !== null;
        } catch (e) {
            return null;
        }
        var nav = doc.createElement('nav');
        nav.id = 'sco-pager';
        nav.className = 'sco-pager';
        nav.setAttribute('aria-label', labels.lessons || 'Lessons');
        function add(id, text, kind, action) {
            var button = doc.createElement('button');
            button.type = 'button';
            button.id = id;
            button.className = 'sco-pager__btn is-' + kind;
            button.textContent = text;
            button.addEventListener('click', action);
            nav.appendChild(button);

            return button;
        }
        // the cover is the first page: nothing comes before it, whatever the player says
        if (hasPrev && config.role !== 'cover') {
            add('sco-lesson-prev', '\u2039 ' + (labels.previous || 'Previous'), 'secondary', function () {
                player.playPrevSco();
            });
        }
        if (hasNext && config.role === 'cover') {
            var progress = courseProgress(player);
            var playLesson = function (id, again) {
                try {
                    host.__ccRestart = !!again;
                } catch (e) {
                    // the player is of another site
                }
                player.play(id, host.uiPlayer.cntSco);
            };
            if (progress.started && progress.resume !== null) {
                add('sco-lesson-resume', (labels.resume || 'Resume course') + ' \u203a', 'primary', function () {
                    playLesson(progress.resume, false);
                });
                add('sco-lesson-restart', labels.restart || 'Start again', 'secondary', function () {
                    playLesson(progress.first, true);
                });
            } else if (progress.started && progress.first !== null) {
                add('sco-lesson-restart', (labels.restart || 'Start again') + ' \u203a', 'primary', function () {
                    playLesson(progress.first, true);
                });
            } else {
                add('sco-lesson-next', (labels.start || 'Start course') + ' \u203a', 'primary', function () {
                    player.playNextSco();
                });
            }
        } else if (hasNext) {
            var nextButton = add('sco-lesson-next', (labels.next || 'Next') + ' \u203a', 'primary', function () {
                if (!config.lock) {
                    player.playNextSco();

                    return;
                }
                // a locked course: the player's list of lessons is read again first, so the lesson that was just completed has opened the next one
                var before = player.xmlTree;
                var tries = 0;
                try {
                    host.StdUIPlayer.refresh();
                } catch (e) {
                    player.playNextSco();

                    return;
                }
                (function wait() {
                    if (player.xmlTree !== before || ++tries > 20) {
                        player.playNextSco();
                    } else {
                        win.setTimeout(wait, 150);
                    }
                })();
            });
            // a locked course: the next lesson opens once this one is completed (the menu has it locked until then, too)
            var next = nextButton;
            if (config.lock && session && !session.wasCompleted) {
                next.disabled = true;
                next.className += ' is-locked';
                next.title = labels.locked || 'Finish this lesson to unlock the next one';
                var hint = doc.createElement('span');
                hint.className = 'sco-pager__hint';
                hint.id = 'sco-lock-hint';
                hint.textContent = next.title;
                next.setAttribute('aria-describedby', 'sco-lock-hint');
                nav.appendChild(hint);
                session.onDone(function () {
                    next.disabled = false;
                    next.className = next.className.replace(' is-locked', '');
                    next.removeAttribute('title');
                    next.removeAttribute('aria-describedby');
                    if (hint.parentNode) {
                        hint.parentNode.removeChild(hint);
                    }
                });
            }
        } else {
            add('sco-lesson-exit', labels.exit || 'Exit course', 'primary', function () {
                // the player's own close ends the session and saves what the learner did (it waits half a second to do it), but it does not leave the page: the page
                // then goes back to where the player was opened from, the address the player itself keeps for that
                if (typeof host.closeScormPlayer === 'function') {
                    host.closeScormPlayer();
                }
                var settings = host.playerConfig || {};
                var back = (settings.lms_base_url || '') + (settings.backurl || '');
                if (back !== '') {
                    win.setTimeout(function () {
                        try {
                            win.top.location.href = back;
                        } catch (e) {
                            host.location.href = back;
                        }
                    }, 900);
                }
            });
        }
        var main = doc.querySelector('main') || doc.body;
        main.appendChild(nav);

        return nav;
    }

    Runtime.start = function (win, doc) {
        var config = readConfig(doc);
        var labels = config.labels || {};
        var kinds = { media: startMedia, pages: startPages, scroll: startScroll, confirm: startConfirm, glance: startGlance };
        var starter = kinds[config.mode];
        var session = starter ? starter(win, doc, config, labels) : null;
        pager(win, doc, config, labels, session);

        return session;
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = Runtime;
    } else {
        global.ScoRuntime = Runtime;
        if (global.document) {
            var run = function () {
                global.ScoRuntime.start(global, global.document);
            };
            if (global.document.readyState === 'loading') {
                global.document.addEventListener('DOMContentLoaded', run);
            } else {
                run();
            }
        }
    }
})(typeof window !== 'undefined' ? window : this);
