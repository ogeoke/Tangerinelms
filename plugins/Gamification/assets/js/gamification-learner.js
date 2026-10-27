/**
 * LMS Gamification — learner screen interactions: the badge gallery's
 * filter / sort / view switch, challenges, poll voting, the Quiz Runner
 * (scored on the server since Phase 5C). Celebration notifications are polled
 * by gamification-notify.js.
 */
(function () {
    'use strict';

    // -------------------------------------------------------------- Polls
    // Cards, their results and their order are server-rendered from
    // PollResponseService::board() (Phase 5B). This filters (Active / Closed
    // / All) and sorts, enables Submit Vote only for a valid selection
    // (one option / 1..max_selections options / a rating) and posts the vote
    // (op=vote with the CSRF token). The server validates it, stores one
    // response per learner and answers with the card re-rendered - its
    // voted state and, when the poll shares them, the real results - which
    // replaces this card. The button is disabled while the request runs; a
    // repeated submission is answered with the stored response.
    function initPolls() {
        var page = document.querySelector('[data-gmf-polls]');
        if (!page) return;
        var grid = page.querySelector('[data-gmf-poll-grid]');
        var empty = page.querySelector('[data-gmf-poll-empty]');
        var status = page.querySelector('[data-gmf-poll-status]');
        var sortSelect = page.querySelector('[data-gmf-poll-sort]');
        var emptyStates = JSON.parse(page.getAttribute('data-empty') || '{}');
        var esc = window.Gamification.escapeHtml;
        var cards = [].slice.call(grid.querySelectorAll('[data-gmf-poll-card]'));
        var filter = 'active';
        var endpoint = page.getAttribute('data-gmf-endpoint');
        var token = page.getAttribute('data-gmf-csrf') || '';
        var dataOf = function (card) { return JSON.parse(card.getAttribute('data-gmf-poll-data')); };
        var attr = function (card, name) { return card.getAttribute('data-' + name) || ''; };
        var cmp = function (a, b) { return a < b ? -1 : a > b ? 1 : 0; };
        var STATE_ORDER = { active: 0, upcoming: 1, closed: 2 };

        // Closing soon: open polls by end date, then upcoming, then closed
        // (most recently closed first).
        var SORTS = {
            closing: function (a, b) {
                var sa = attr(a, 'state'), sb = attr(b, 'state');
                if (sa !== sb) return STATE_ORDER[sa] - STATE_ORDER[sb];
                return sa === 'closed' ? cmp(attr(b, 'end'), attr(a, 'end')) : cmp(attr(a, 'end'), attr(b, 'end'));
            },
            newest: function (a, b) { return cmp(attr(b, 'start'), attr(a, 'start')); },
            xp: function (a, b) { return (+attr(b, 'xp') - +attr(a, 'xp')) || cmp(attr(a, 'end'), attr(b, 'end')); }
        };
        var FILTERS = {
            active: function (card) { return attr(card, 'state') === 'active'; },
            closed: function (card) { return attr(card, 'state') === 'closed'; },
            all: function () { return true; }
        };

        function render() {
            var sort = SORTS[sortSelect.value] || SORTS.closing;
            var shown = 0;
            cards.map(function (card, i) { return { card: card, i: i }; })
                .sort(function (a, b) { return sort(a.card, b.card) || a.i - b.i; })
                .forEach(function (entry) {
                    var visible = FILTERS[filter](entry.card);
                    entry.card.hidden = !visible;
                    if (visible) shown++;
                    grid.appendChild(entry.card);
                });
            grid.hidden = !shown;
            empty.hidden = !!shown;
            if (!shown) {
                var state = emptyStates[filter] || emptyStates.all;
                empty.querySelector('.gmf-gallery-empty__icon').innerHTML = '<i data-lucide="' + esc(state[0]) + '"></i>';
                empty.querySelector('[data-gmf-empty-title]').textContent = state[1];
                empty.querySelector('[data-gmf-empty-text]').textContent = state[2];
                window.Gamification.refreshIcons();
            }
            status.textContent = shown + (shown === 1 ? ' poll' : ' polls') + ' shown';
        }

        page.querySelectorAll('[data-gmf-poll-filter]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                filter = btn.getAttribute('data-gmf-poll-filter');
                page.querySelectorAll('[data-gmf-poll-filter]').forEach(function (b) {
                    var on = b === btn;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                render();
            });
        });
        sortSelect.addEventListener('change', render);

        // ------------------------------------------------ Selection
        function selection(card) {
            var poll = dataOf(card);
            var checked = [].slice.call(card.querySelectorAll('[data-gmf-poll-form] input:checked')).map(function (i) { return +i.value; });
            if (poll.type === 'rating_scale') return checked.length ? checked[0] : null;
            return checked;
        }

        function isValid(card) {
            var poll = dataOf(card);
            var picked = selection(card);
            if (poll.type === 'rating_scale') return picked !== null;
            if (poll.type === 'single_choice') return picked.length === 1;
            return picked.length >= 1 && (!poll.max_selections || picked.length <= poll.max_selections);
        }

        function paintRating(card, value) {
            card.querySelectorAll('.gmf-rating__star').forEach(function (star, i) {
                star.classList.toggle('is-on', value !== null && i < value);
            });
        }

        function sync(card) {
            var poll = dataOf(card);
            if (poll.type === 'multiple_choice' && poll.max_selections) {
                // At the limit, the remaining boxes are disabled.
                var boxes = card.querySelectorAll('[data-gmf-poll-form] input[type="checkbox"]');
                var count = card.querySelectorAll('[data-gmf-poll-form] input:checked').length;
                boxes.forEach(function (box) {
                    box.disabled = !box.checked && count >= poll.max_selections;
                    box.closest('.gmf-poll-choices__item').classList.toggle('is-disabled', box.disabled);
                });
            }
            if (poll.type === 'rating_scale') paintRating(card, selection(card));
            card.querySelectorAll('.gmf-poll-choices__item').forEach(function (item) {
                item.classList.toggle('is-checked', item.querySelector('input').checked);
            });
            var submit = card.querySelector('[data-gmf-poll-submit]');
            if (submit) submit.disabled = !isValid(card);
        }

        // ------------------------------------------------ Vote (server)
        function vote(card) {
            if (card.getAttribute('data-voted') === '1' || card.getAttribute('data-busy') === '1' || !isValid(card)) return;
            card.setAttribute('data-busy', '1'); // guards double clicks / repeat submits while the request runs
            var poll = dataOf(card);
            var picked = selection(card);
            var submit = card.querySelector('[data-gmf-poll-submit]');
            if (submit) submit.disabled = true;
            var body = new FormData();
            body.append('op', 'vote');
            body.append('id', String(poll.id));
            if (poll.type === 'rating_scale') body.append('rating', String(picked));
            else picked.forEach(function (id) { body.append('options[]', String(id)); });
            body.append('authentic_request', token);
            window.fetch(endpoint, {
                method: 'POST', body: body, credentials: 'same-origin',
                headers: { 'X-Signature': token, 'Accept': 'application/json' }
            }).then(function (response) {
                return response.json().catch(function () { return { ok: false }; });
            }, function () {
                return { ok: false, error: 'Check your connection and try again.' };
            }).then(function (result) {
                card.removeAttribute('data-busy');
                if (!result || !result.ok || typeof result.html !== 'string') {
                    if (submit) submit.disabled = !isValid(card);
                    window.Gamification.toast({ type: 'error', title: 'Vote not submitted', message: (result && result.error) || 'Please try again.' });
                    return;
                }
                if (window.Gamification.checkNotifications) window.Gamification.checkNotifications();
                var holder = document.createElement('ul');
                holder.innerHTML = result.html.trim();
                var fresh = holder.firstElementChild;
                fresh.hidden = card.hidden;
                card.parentNode.replaceChild(fresh, card);
                cards[cards.indexOf(card)] = fresh;
                bind(fresh);
                var done = fresh.querySelector('[data-gmf-poll-done]');
                var recorded = result.status === 'recorded';
                if (done) {
                    done.querySelector('[data-gmf-poll-done-text]').textContent = recorded ? 'Vote submitted' + (result.card.xp_reward ? ' · ' + result.card.reward_label + ' awarded' : '') : 'You already voted in this poll.';
                    done.hidden = false;
                    done.setAttribute('tabindex', '-1');
                    done.focus();
                }
                window.Gamification.refreshIcons();
                window.Gamification.toast(recorded ? {
                    type: result.card.xp_reward ? 'xp' : 'success',
                    title: 'Vote submitted',
                    message: (result.card.xp_reward ? result.card.reward_label + ' awarded for sharing your opinion.' : 'Thanks for sharing your opinion.')
                } : { type: 'info', title: 'Already voted', message: result.message });
            });
        }

        // ------------------------------------------------ Results dialog
        var modal = document.querySelector('[data-gmf-poll-modal]');
        function showResults(card) {
            var poll = dataOf(card);
            var block = card.querySelector('[data-gmf-poll-results]');
            if (!block || !modal) return;
            document.getElementById('gmf-modal-poll-results-title').textContent = poll.question;
            modal.innerHTML = '<p class="gmf-poll-modal__meta">' + poll.participants.toLocaleString('en-US') + (poll.participants === 1 ? ' participant' : ' participants') + ' · ' + esc(card.querySelector('.gmf-poll-card__meta span').textContent.trim()) + '</p>';
            var copy = block.cloneNode(true);
            copy.hidden = false;
            copy.classList.add('gmf-poll-results--detail');
            modal.appendChild(copy);
            window.Gamification.refreshIcons();
            window.Gamification.openModal('gmf-modal-poll-results');
        }

        function bind(card) {
            card.addEventListener('change', function (event) {
                if (event.target.closest('[data-gmf-poll-form]')) sync(card);
            });
            card.addEventListener('click', function (event) {
                if (event.target.closest('[data-gmf-poll-submit]')) vote(card);
                else if (event.target.closest('[data-gmf-poll-view-results]')) showResults(card);
            });
            var form = card.querySelector('[data-gmf-poll-form]');
            if (form) form.addEventListener('submit', function (event) { event.preventDefault(); vote(card); });
            // Rating: hovering previews the score.
            var rating = card.querySelector('[data-gmf-rating]');
            if (rating) {
                rating.querySelectorAll('.gmf-rating__star').forEach(function (star, i) {
                    star.addEventListener('mouseenter', function () { paintRating(card, i + 1); });
                });
                rating.addEventListener('mouseleave', function () { paintRating(card, selection(card)); });
            }
            if (form) sync(card);
        }
        cards.forEach(bind);
        render();
    }

    // ------------------------------------------------------------- Quizzes
    // Cards, their state and action are server-rendered from
    // QuizAttemptService::board() (Phase 5C). This filters (Active /
    // Completed / All, category), searches and sorts; Start / Retry Quiz
    // open the Quiz Runner, View Results shows the learner's attempts. The
    // runner asks the server for the questions (POST op=start - they never
    // carry the answer key) and submits the chosen option per question (POST
    // op=submit); the server scores the attempt and answers with the result
    // and the re-rendered card. Nothing is scored or awarded in the browser.
    function initQuizzes() {
        var page = document.querySelector('[data-gmf-quizzes]');
        if (!page) return;
        var endpoint = page.getAttribute('data-gmf-endpoint');
        var token = page.getAttribute('data-gmf-csrf') || '';
        var grid = page.querySelector('[data-gmf-quiz-grid]');
        var empty = page.querySelector('[data-gmf-quiz-empty]');
        var status = page.querySelector('[data-gmf-quiz-status]');
        var sortSelect = page.querySelector('[data-gmf-quiz-sort]');
        var categorySelect = page.querySelector('[data-gmf-quiz-category]');
        var search = page.querySelector('[data-gmf-quiz-search]');
        var emptyStates = JSON.parse(page.getAttribute('data-empty') || '{}');
        var esc = window.Gamification.escapeHtml;
        var cards = [].slice.call(grid.querySelectorAll('[data-gmf-quiz-card]'));
        var filter = 'active';
        var attr = function (card, name) { return card.getAttribute('data-' + name) || ''; };
        var dataOf = function (card) { return JSON.parse(card.getAttribute('data-gmf-quiz')); };
        var cmp = function (a, b) { return a < b ? -1 : a > b ? 1 : 0; };
        var GROUP_ORDER = { active: 0, other: 1, completed: 2 };
        // No end date sorts after every dated quiz.
        var endOf = function (card) { return attr(card, 'end') || '9999-12-31'; };

        var SORTS = {
            closing: function (a, b) { return (GROUP_ORDER[attr(a, 'group')] - GROUP_ORDER[attr(b, 'group')]) || cmp(endOf(a), endOf(b)); },
            newest: function (a, b) { return cmp(attr(b, 'start'), attr(a, 'start')); },
            xp: function (a, b) { return (+attr(b, 'xp') - +attr(a, 'xp')) || cmp(endOf(a), endOf(b)); }
        };

        function render() {
            var sort = SORTS[sortSelect.value] || SORTS.closing;
            var query = search.value.trim().toLowerCase();
            var category = categorySelect ? categorySelect.value : '';
            var shown = 0;
            cards.map(function (card, i) { return { card: card, i: i }; })
                .sort(function (a, b) { return sort(a.card, b.card) || a.i - b.i; })
                .forEach(function (entry) {
                    var card = entry.card;
                    var visible = (filter === 'all' || attr(card, 'group') === filter)
                        && (!category || attr(card, 'category') === category)
                        && (!query || attr(card, 'search').indexOf(query) !== -1);
                    card.hidden = !visible;
                    if (visible) shown++;
                    grid.appendChild(card);
                });
            grid.hidden = !shown;
            empty.hidden = !!shown;
            if (!shown) {
                var state = (query || category) ? emptyStates.search : (emptyStates[filter] || emptyStates.all);
                empty.querySelector('.gmf-gallery-empty__icon').innerHTML = '<i data-lucide="' + esc(state[0]) + '"></i>';
                empty.querySelector('[data-gmf-empty-title]').textContent = state[1];
                empty.querySelector('[data-gmf-empty-text]').textContent = state[2];
                window.Gamification.refreshIcons();
            }
            status.textContent = shown + (shown === 1 ? ' quiz' : ' quizzes') + ' shown';
        }

        page.querySelectorAll('[data-gmf-quiz-filter]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                filter = btn.getAttribute('data-gmf-quiz-filter');
                page.querySelectorAll('[data-gmf-quiz-filter]').forEach(function (b) {
                    var on = b === btn;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                render();
            });
        });
        sortSelect.addEventListener('change', render);
        if (categorySelect) categorySelect.addEventListener('change', render);
        search.addEventListener('input', render);

        // ------------------------------------------------ Results dialog
        var resultsBody = document.querySelector('[data-gmf-quiz-results-body]');
        function minutes(sec) {
            if (sec === null || sec === undefined) return '—';
            var m = Math.floor(sec / 60), s = sec % 60;
            return m ? m + ' min' + (s ? ' ' + s + 's' : '') : s + 's';
        }
        function showResults(card) {
            var q = dataOf(card);
            var passed = q.state === 'passed';
            document.getElementById('gmf-modal-quiz-results-title').textContent = q.title;
            var facts = [
                ['Result', passed ? 'Passed' : 'Not passed'],
                ['Best score', q.best_score + '% (' + q.pass_score + '% needed)'],
                ['Attempts used', q.attempts_used + ' of ' + q.attempts_allowed],
                ['Reward', q.earned_label || 'None — a pass is needed']
            ];
            resultsBody.innerHTML =
                '<dl class="gmf-badge-detail__facts">' + facts.map(function (f) { return '<div><dt>' + esc(f[0]) + '</dt><dd>' + esc(f[1]) + '</dd></div>'; }).join('') + '</dl>' +
                '<table class="gmf-quiz-results__table"><caption class="gmf-sr-only">Your attempts</caption><thead><tr><th scope="col">Attempt</th><th scope="col">Date</th><th scope="col">Score</th><th scope="col">Time</th></tr></thead><tbody>' +
                q.attempts.map(function (a, i) {
                    return '<tr><td>' + (i + 1) + '</td><td>' + esc(a.date) + '</td><td>' + a.score + '% <span class="gmf-quiz-results__mark ' + (a.passed ? 'is-pass' : 'is-fail') + '">' + (a.passed ? 'Pass' : 'Below pass') + '</span></td><td>' + esc(minutes(a.time_taken)) + '</td></tr>';
                }).join('') + '</tbody></table>';
            window.Gamification.openModal('gmf-modal-quiz-results');
        }

        // ------------------------------------------------ Server calls
        function post(fields) {
            var body = new FormData();
            Object.keys(fields).forEach(function (key) {
                var value = fields[key];
                if (value && typeof value === 'object') Object.keys(value).forEach(function (k) { body.append(key + '[' + k + ']', String(value[k])); });
                else body.append(key, String(value));
            });
            body.append('authentic_request', token);
            return window.fetch(endpoint, {
                method: 'POST', body: body, credentials: 'same-origin',
                headers: { 'X-Signature': token, 'Accept': 'application/json' }
            }).then(function (response) {
                return response.json().catch(function () { return { ok: false }; });
            }, function () {
                return { ok: false, error: 'Check your connection and try again.' };
            });
        }

        // After a submission: the server's re-rendered card replaces this one.
        function replaceCard(card, html) {
            var holder = document.createElement('ul');
            holder.innerHTML = html.trim();
            var fresh = holder.firstElementChild;
            if (!fresh) return;
            fresh.hidden = card.hidden;
            card.parentNode.replaceChild(fresh, card);
            cards[cards.indexOf(card)] = fresh;
            window.Gamification.refreshIcons();
            render();
        }

        grid.addEventListener('click', function (event) {
            var card = event.target.closest('[data-gmf-quiz-card]');
            if (!card) return;
            if (event.target.closest('[data-gmf-quiz-results]')) { showResults(card); return; }
            var launch = event.target.closest('[data-gmf-quiz-launch]');
            if (!launch) return;
            var id = dataOf(card).id;
            runQuiz(dataOf(card), {
                start: function () { return post({ op: 'start', id: id }); },
                submit: function (answers) { return post({ op: 'submit', id: id, answers: answers }); },
                done: function (response) { if (typeof response.html === 'string') replaceCard(card, response.html); }
            });
        });
        render();
    }

    // The Quiz Runner: intro (from the card), then the questions the server
    // returned for this run, then the server's result. `server` is
    // { start(), submit(answers), done(response) }; answers are
    // { question id: option id } - the answer key never reaches the browser.
    var quizTicker = null; // the open runner's countdown interval

    function runQuiz(quiz, server) {
        var overlayId = 'gmf-quiz-runner-overlay';
        var overlay = document.getElementById(overlayId);
        if (!overlay) return;
        var body = overlay.querySelector('[data-gmf-quiz-body]');
        var questions = [];
        var answers = [];
        var index = -1; // -1 = intro screen
        var busy = false;
        // Countdown for timed quizzes: display only - the server decides expiry at Submit.
        var endsAt = null;
        stopTimer(); // a previous run's countdown (the modal is shared)
        var points = function (n) { return '+' + window.Gamification.formatPoints(n); };
        var esc = window.Gamification.escapeHtml;

        function failed(title, response) {
            window.Gamification.toast({ type: 'error', title: title, message: (response && response.error) || 'Please try again.' });
        }

        function renderIntro() {
            body.innerHTML =
                '<h3>' + esc(quiz.title) + '</h3>' +
                '<p class="gmf-muted">' + esc(quiz.description || '') + '</p>' +
                '<div class="gmf-quiz-runner__stat-grid">' +
                statTile('Questions', quiz.question_count) +
                statTile('Pass score', quiz.pass_score + '%') +
                (quiz.time_limit ? statTile('Time limit', quiz.time_limit + ' min') : '') +
                statTile('Reward', points(quiz.xp_reward)) +
                (quiz.perfect_bonus ? statTile('Perfect bonus', points(quiz.perfect_bonus)) : '') +
                '</div>' +
                '<button type="button" class="gmf-btn gmf-btn--block" data-gmf-quiz-start>Start Quiz</button>';
            var startBtn = body.querySelector('[data-gmf-quiz-start]');
            startBtn.addEventListener('click', function () {
                if (busy) return;
                busy = true;
                startBtn.disabled = true;
                server.start().then(function (response) {
                    busy = false;
                    if (!response || !response.ok || !response.quiz || !response.quiz.questions || !response.quiz.questions.length) {
                        startBtn.disabled = false;
                        failed('Quiz not started', response);
                        return;
                    }
                    questions = response.quiz.questions;
                    answers = new Array(questions.length).fill(null);
                    endsAt = response.quiz.seconds_left ? Date.now() + response.quiz.seconds_left * 1000 : null;
                    stopTimer();
                    if (endsAt) quizTicker = window.setInterval(tick, 1000);
                    index = 0;
                    renderQuestion();
                });
            });
        }

        function tick() {
            var node = body.querySelector('[data-gmf-quiz-timer]');
            if (!node || !endsAt) return;
            var left = Math.max(0, Math.round((endsAt - Date.now()) / 1000));
            node.textContent = left ? 'Time remaining: ' + Math.floor(left / 60) + ':' + ('0' + left % 60).slice(-2) : 'Time is up';
        }

        function stopTimer() {
            if (quizTicker) window.clearInterval(quizTicker);
            quizTicker = null;
        }

        function statTile(label, value) {
            return '<div class="gmf-quiz-runner__stat"><span>' + esc(label) + '</span><strong>' + esc(String(value)) + '</strong></div>';
        }

        function renderQuestion() {
            var question = questions[index];
            var progressPct = Math.round((index / questions.length) * 100);
            var html = '<div class="gmf-progress gmf-progress--sm"><div class="gmf-progress__bar" style="width:' + progressPct + '%"></div></div>' +
                '<p class="gmf-progress__label"><span>Question ' + (index + 1) + ' of ' + questions.length + '</span><span data-gmf-quiz-timer></span></p>' +
                '<p class="gmf-quiz-runner__question">' + esc(question.prompt) + '</p>';
            question.options.forEach(function (option) {
                var selected = answers[index] === option.id ? ' is-selected' : '';
                html += '<button type="button" class="gmf-quiz-runner__option' + selected + '" data-option="' + option.id + '">' + esc(option.label) + '</button>';
            });
            html += '<div class="gmf-wizard__nav">' +
                '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-quiz-back' + (index === 0 ? ' disabled' : '') + '>Back</button>' +
                '<button type="button" class="gmf-btn" data-gmf-quiz-next' + (answers[index] === null ? ' disabled' : '') + '>' + (index === questions.length - 1 ? 'See Results' : 'Next') + '</button>' +
                '</div>';
            body.innerHTML = html;
            window.Gamification.refreshIcons();
            tick();

            body.querySelectorAll('[data-option]').forEach(function (opt) {
                opt.addEventListener('click', function () {
                    answers[index] = parseInt(opt.getAttribute('data-option'), 10);
                    body.querySelectorAll('[data-option]').forEach(function (o) { o.classList.remove('is-selected'); });
                    opt.classList.add('is-selected');
                    body.querySelector('[data-gmf-quiz-next]').disabled = false;
                });
            });
            var backBtn = body.querySelector('[data-gmf-quiz-back]');
            if (backBtn) backBtn.addEventListener('click', function () { if (!busy) { index -= 1; renderQuestion(); } });
            var nextBtn = body.querySelector('[data-gmf-quiz-next]');
            nextBtn.addEventListener('click', function () {
                if (index < questions.length - 1) { index += 1; renderQuestion(); } else { submit(nextBtn); }
            });
        }

        // One submission per run: repeat clicks are ignored while it runs;
        // the server refuses or merges any replay.
        function submit(button) {
            if (busy) return;
            busy = true;
            button.disabled = true;
            var picked = {};
            questions.forEach(function (q, i) { picked[q.id] = answers[i]; });
            server.submit(picked).then(function (response) {
                busy = false;
                if (response && response.expired) {
                    // The server refused it: the run's time is up. No attempt was used; the learner may start again.
                    stopTimer();
                    failed('Quiz time has expired', response);
                    renderIntro();
                    return;
                }
                if (!response || !response.ok || !response.result) {
                    button.disabled = false;
                    failed('Quiz not submitted', response);
                    return;
                }
                stopTimer();
                renderResults(response.result, response.status === 'recorded');
                server.done(response);
                if (window.Gamification.checkNotifications) window.Gamification.checkNotifications();
            });
        }

        function renderResults(result, recorded) {
            var passed = result.passed;
            var perfect = result.perfect;
            var xpAwarded = recorded && passed ? result.xp_earned : 0;
            var icon = passed ? 'party-popper' : 'refresh-ccw';
            body.innerHTML =
                '<div class="gmf-quiz-runner__result ' + (passed ? 'is-pass' : 'is-fail') + '">' +
                '<i data-lucide="' + icon + '" aria-hidden="true"></i>' +
                '<h3>' + (passed ? 'Nice work!' : 'Not quite') + '</h3>' +
                '<p>You scored ' + result.score + ' / ' + result.max_score + ' (' + result.pct + '%)' + (passed ? ' — that’s a pass.' : ', below the ' + quiz.pass_score + '% pass mark.') + '</p>' +
                (perfect && quiz.perfect_bonus ? '<p><strong>Perfect score!</strong> Bonus ' + esc(window.Gamification.pointLabel(2)) + ' included.</p>' : '') +
                (xpAwarded ? '<p class="gmf-xp-pill">' + points(xpAwarded) + '</p>' : '') +
                '<button type="button" class="gmf-btn" data-gmf-quiz-done>Close</button>' +
                '</div>';
            window.Gamification.refreshIcons();
            body.querySelector('[data-gmf-quiz-done]').addEventListener('click', function () {
                window.Gamification.closeModal(overlay);
            });
            if (xpAwarded) {
                window.Gamification.toast({
                    type: 'xp',
                    icon: 'badge-check',
                    title: '+' + window.Gamification.formatPoints(xpAwarded) + ' awarded',
                    message: (perfect ? 'Perfect score on ' : 'You passed ') + quiz.title + '.'
                });
            } else if (!recorded) {
                window.Gamification.toast({ type: 'info', title: 'Already submitted', message: 'This attempt was already submitted.' });
            }
        }

        renderIntro();
        window.Gamification.openModal(overlayId);
    }

    // ---------------------------------------------------------- Challenges
    // Cards, their order and their actions are server-rendered from
    // ChallengeLearnerService::board(). This sorts the active cards, expands
    // "View All", fills the details dialog from a card's data and joins
    // through the server (POST op=join with the CSRF token): the server
    // decides whether joining is allowed and answers with the updated card.
    function initChallenges() {
        var page = document.querySelector('[data-gmf-challenges]');
        if (!page) return;
        var esc = window.Gamification.escapeHtml;
        var dataOf = function (card) { return JSON.parse(card.getAttribute('data-gmf-challenge')); };

        // Sort by (active section).
        var sortSelect = page.querySelector('[data-gmf-challenge-sort]');
        if (sortSelect) {
            var grid = page.querySelector('[data-gmf-challenge-section="active"] [data-gmf-challenge-grid]');
            var num = function (card, key) { return parseInt(card.getAttribute('data-' + key), 10) || 0; };
            var str = function (card, key) { return card.getAttribute('data-' + key) || ''; };
            var cmp = function (a, b) { return a < b ? -1 : a > b ? 1 : 0; };
            var SORTS = {
                end: function (a, b) { return cmp(str(a, 'end'), str(b, 'end')); },
                newest: function (a, b) { return cmp(str(b, 'start'), str(a, 'start')); },
                progress: function (a, b) { return num(b, 'percent') - num(a, 'percent'); },
                reward: function (a, b) { return num(b, 'reward') - num(a, 'reward'); }
            };
            var cards = [].slice.call(grid.querySelectorAll('[data-gmf-challenge-item]'));
            sortSelect.addEventListener('change', function () {
                var sort = SORTS[sortSelect.value] || SORTS.end;
                // Stable: ties keep the server's order (soonest end date).
                cards.map(function (card, i) { return { card: card, i: i }; })
                    .sort(function (a, b) { return sort(a.card, b.card) || a.i - b.i; })
                    .forEach(function (entry) { grid.appendChild(entry.card); });
            });
        }

        // View All / Show less (sections with more cards than the preview).
        function setExpanded(section, expanded) {
            var toggle = section.querySelector('[data-gmf-challenge-more]');
            if (!toggle) return;
            var limit = parseInt(section.getAttribute('data-limit'), 10) || 0;
            var cards = section.querySelectorAll('[data-gmf-challenge-item]');
            cards.forEach(function (card, i) { card.hidden = !expanded && i >= limit; });
            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            toggle.classList.toggle('is-expanded', expanded);
            toggle.querySelector('[data-gmf-more-label]').textContent = expanded ? 'Show less' : 'View All (' + cards.length + ')';
        }
        page.querySelectorAll('[data-gmf-challenge-section]').forEach(function (section) {
            var toggle = section.querySelector('[data-gmf-challenge-more]');
            if (!toggle) return;
            var all = [].slice.call(section.querySelectorAll('[data-gmf-challenge-item]'));
            var firstHidden = section.querySelector('[data-gmf-challenge-item][hidden]');
            section.setAttribute('data-limit', String(firstHidden ? all.indexOf(firstHidden) : all.length));
            toggle.addEventListener('click', function () {
                setExpanded(section, toggle.getAttribute('aria-expanded') !== 'true');
            });
        });

        // A link to a card beyond the preview (e.g. from the Hub) expands its section.
        var target = window.location.hash && document.getElementById(window.location.hash.slice(1));
        if (target && target.hasAttribute('data-gmf-challenge-item') && target.hidden) {
            setExpanded(target.closest('[data-gmf-challenge-section]'), true);
            target.scrollIntoView();
        }

        // Actions: View Progress / View Details open the dialog; Join joins.
        var detail = document.querySelector('[data-gmf-challenge-detail]');
        function showDetails(card) {
            var c = dataOf(card);
            var tracking = c.joined && c.section === 'active';
            var facts = [['Type', esc(c.type)], ['Goal', esc(c.goal_label)]];
            if (tracking) facts.push(['Your progress', esc(c.progress_label) + ' (' + c.percent + '%)']);
            facts.push(['Reward', esc(c.reward_label) + (c.reward_badge ? ' + ' + esc(c.reward_badge) + ' badge' : '')]);
            facts.push(['Dates', esc(c.window_label)]);
            if (c.completed_label) facts.push(['Completed', esc(c.completed_label)]);
            facts.push(['Participants', esc(c.participants_label)]);
            if (c.eligibility) facts.push(['Open to', esc(c.eligibility)]);
            if (c.winner) facts.push(['Winner', esc(c.winner)]);
            detail.innerHTML =
                '<div class="gmf-badge-detail__head">' +
                '<span class="gmf-chl-card__icon gmf-pastel-' + esc(c.tone) + '" aria-hidden="true"><i data-lucide="' + esc(c.icon) + '"></i></span>' +
                '<div><strong>' + esc(c.title) + '</strong><span class="gmf-chl-card__pills">' +
                '<span class="gmf-chl-pill gmf-chl-pill--' + esc(c.section) + '">' + esc(c.status_label) + '</span>' +
                (c.joined && c.section !== 'completed' ? '<span class="gmf-chl-pill gmf-chl-pill--joined"><i data-lucide="check" aria-hidden="true"></i> Joined</span>' : '') +
                '</span></div></div>' +
                '<p class="gmf-badge-detail__desc">' + esc(c.description) + '</p>' +
                (tracking ? '<div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + c.percent + '" aria-label="Progress"><span style="width:' + c.percent + '%"></span></div>' : '') +
                '<dl class="gmf-badge-detail__facts">' + facts.map(function (f) { return '<div><dt>' + f[0] + '</dt><dd>' + f[1] + '</dd></div>'; }).join('') + '</dl>';
            window.Gamification.openModal('gmf-modal-challenge-details');
        }

        function join(card, button) {
            var token = page.getAttribute('data-gmf-csrf') || '';
            var body = new FormData();
            body.append('op', 'join');
            body.append('id', String(dataOf(card).id));
            body.append('authentic_request', token);
            button.disabled = true;
            window.fetch(page.getAttribute('data-gmf-endpoint'), {
                method: 'POST', body: body, credentials: 'same-origin',
                headers: { 'X-Signature': token, 'Accept': 'application/json' }
            }).then(function (response) {
                return response.json().catch(function () { return { ok: false }; });
            }, function () {
                return { ok: false, error: 'Check your connection and try again.' };
            }).then(function (result) {
                button.disabled = false;
                if (!result || !result.ok || !result.card) {
                    window.Gamification.toast({ type: 'error', title: 'Could not join', message: (result && result.error) || 'Please try again.' });
                    return;
                }
                joined(card, button, result.card);
            });
        }

        // The server's card after joining: joined, participants, its action.
        function joined(card, button, server) {
            var c = Object.assign(dataOf(card), {
                joined: server.joined, participants: server.participants, participants_label: server.participants_label,
                percent: server.percent, progress_label: server.progress_label
            });
            var active = c.section === 'active';
            var label = server.action_label;
            card.setAttribute('data-gmf-challenge', JSON.stringify(c));
            card.querySelector('[data-gmf-challenge-participants]').textContent = c.participants_label;
            if (!active) card.querySelector('[data-gmf-challenge-joined]').hidden = false;
            button.setAttribute('data-gmf-challenge-action', server.action);
            button.setAttribute('aria-label', label + ': ' + c.title);
            button.classList.add('gmf-btn--outline');
            button.innerHTML = esc(label) + (server.action === 'progress' ? ' <i data-lucide="arrow-right" aria-hidden="true"></i>' : '');
            window.Gamification.refreshIcons();
            button.focus();
            window.Gamification.toast({
                type: 'challenge',
                title: 'Challenge joined',
                message: '“' + c.title + '” — ' + (active ? 'your progress will appear here once you get started.' : 'you’re all set for when it starts.')
            });
        }

        page.addEventListener('click', function (event) {
            var button = event.target.closest('[data-gmf-challenge-action]');
            if (!button) return;
            var card = button.closest('[data-gmf-challenge-item]');
            if (button.getAttribute('data-gmf-challenge-action') === 'join') join(card, button);
            else showDetails(card);
        });
    }

    // ------------------------------------------------------------ Activity
    // "Load more activity" is a link to the same page with a larger limit
    // (filter and search stay in the URL). With JS it fetches that page and
    // appends only the rows not shown yet - the server keeps the order
    // (newest first) - then takes over the next link. If the request fails
    // the link is simply followed.
    function initActivity() {
        var list = document.querySelector('[data-gmf-activity-list]');
        if (!list) return;
        var status = document.querySelector('[data-gmf-activity-status]');
        document.addEventListener('click', function (event) {
            var more = event.target.closest('[data-gmf-activity-more]');
            if (!more || !window.fetch || !window.DOMParser) return;
            event.preventDefault();
            if (more.getAttribute('aria-busy') === 'true') return;
            more.setAttribute('aria-busy', 'true');
            var href = more.getAttribute('href').split('#')[0];
            window.fetch(href, { credentials: 'same-origin' })
                .then(function (response) {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    return response.text();
                })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var incoming = doc.querySelectorAll('[data-gmf-activity-list] [data-gmf-activity-row]');
                    if (!incoming.length) throw new Error('No rows');
                    var first = null;
                    incoming.forEach(function (row) {
                        if (document.getElementById(row.id)) return;
                        var node = document.importNode(row, true);
                        list.appendChild(node);
                        if (!first) first = node;
                    });
                    var next = doc.querySelector('[data-gmf-activity-more]');
                    if (next) {
                        more.setAttribute('href', next.getAttribute('href'));
                        more.setAttribute('data-limit', next.getAttribute('data-limit'));
                        more.removeAttribute('aria-busy');
                    } else {
                        more.closest('.gmf-act-more').remove();
                    }
                    var nextStatus = doc.querySelector('[data-gmf-activity-status]');
                    if (status && nextStatus) status.textContent = nextStatus.textContent;
                    window.Gamification.refreshIcons();
                    if (first) {
                        first.setAttribute('tabindex', '-1');
                        first.focus({ preventScroll: true });
                    }
                })
                .catch(function () { window.location.href = more.getAttribute('href'); });
        });
    }

    // ---------------------------------------------------------- Leaderboard
    // The toolbar is a plain GET form (ranking and paging are server side);
    // changing the scope applies it straight away.
    function initLeaderboard() {
        document.querySelectorAll('[data-gmf-lb-autosubmit]').forEach(function (select) {
            select.addEventListener('change', function () { select.form.submit(); });
        });
    }

    // ------------------------------------------------------- Badge gallery
    // The grid and the list are two presentations of the same server-rendered
    // badges (LearnerCatalogService::badgeGallery - the learner's real grants). This only filters,
    // sorts and switches view - applying the same visibility and order to
    // both by badge id - and fills the View Details dialog from the badge's
    // data. Filter and sort survive a view switch; the view is remembered.
    function initBadgeGallery() {
        var gallery = document.querySelector('[data-gmf-badge-gallery]');
        if (!gallery) return;
        var grid = gallery.querySelector('[data-gmf-badge-grid]');
        var list = gallery.querySelector('[data-gmf-badge-list]');
        var rows = gallery.querySelector('[data-gmf-badge-rows]');
        var sortSelect = gallery.querySelector('[data-gmf-badge-sort]');
        var empty = gallery.querySelector('[data-gmf-badge-empty]');
        var status = gallery.querySelector('[data-gmf-badge-status]');
        var emptyStates = JSON.parse(gallery.getAttribute('data-empty') || '{}');
        var esc = window.Gamification.escapeHtml;
        var VIEW_KEY = 'gmf.badgeView';
        var filter = 'all';
        var view = 'grid';

        var badges = [].slice.call(grid.querySelectorAll('[data-gmf-badge-item]')).map(function (card) {
            var data = JSON.parse(card.getAttribute('data-gmf-badge'));
            return { data: data, card: card, row: rows.querySelector('[data-gmf-badge-item][data-id="' + data.id + '"]') };
        });

        var FILTERS = {
            all: function () { return true; },
            earned: function (b) { return b.earned; },
            recent: function (b) { return b.recent; },
            locked: function (b) { return !b.earned; }
        };
        var byName = function (a, b) { return a.name.localeCompare(b.name); };
        // Earned badges by date, then the rest by how close they are.
        var byEarned = function (dir) {
            return function (a, b) {
                if (a.earned !== b.earned) return a.earned ? -1 : 1;
                if (a.earned) return dir * (a.earned_at < b.earned_at ? -1 : a.earned_at > b.earned_at ? 1 : 0) || byName(a, b);
                return ((b.progress ? b.progress.percent : 0) - (a.progress ? a.progress.percent : 0)) || byName(a, b);
            };
        };
        var SORTS = {
            newest: byEarned(-1),
            oldest: byEarned(1),
            'name-asc': byName,
            'name-desc': function (a, b) { return byName(b, a); },
            rarity: function (a, b) { return (b.rarity_rank - a.rarity_rank) || byName(a, b); }
        };

        function render() {
            var sort = SORTS[sortSelect.value] || SORTS.newest;
            var ordered = badges.slice().sort(function (a, b) { return sort(a.data, b.data); });
            var shown = 0;
            ordered.forEach(function (b) {
                var visible = FILTERS[filter](b.data);
                if (visible) shown++;
                b.card.hidden = !visible;
                b.row.hidden = !visible;
                grid.appendChild(b.card);
                rows.appendChild(b.row);
            });
            grid.hidden = view !== 'grid' || !shown;
            list.hidden = view !== 'list' || !shown;
            empty.hidden = !!shown;
            if (!shown) {
                var state = emptyStates[filter] || emptyStates.all;
                empty.querySelector('[data-gmf-empty-title]').textContent = state[1];
                empty.querySelector('[data-gmf-empty-text]').textContent = state[2];
                var icon = empty.querySelector('.gmf-gallery-empty__icon');
                icon.innerHTML = '<i data-lucide="' + esc(state[0]) + '"></i>';
                window.Gamification.refreshIcons();
            }
            status.textContent = shown + (shown === 1 ? ' badge' : ' badges') + ' shown';
        }

        gallery.querySelectorAll('[data-gmf-badge-filter]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                filter = btn.getAttribute('data-gmf-badge-filter');
                gallery.querySelectorAll('[data-gmf-badge-filter]').forEach(function (b) {
                    var on = b === btn;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                render();
            });
        });

        function setView(next, remember) {
            view = next === 'list' ? 'list' : 'grid';
            gallery.querySelectorAll('[data-gmf-badge-view]').forEach(function (b) {
                var on = b.getAttribute('data-gmf-badge-view') === view;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            if (remember) {
                try { window.localStorage.setItem(VIEW_KEY, view); } catch (e) { /* storage unavailable */ }
            }
            render();
        }
        gallery.querySelectorAll('[data-gmf-badge-view]').forEach(function (btn) {
            btn.addEventListener('click', function () { setView(btn.getAttribute('data-gmf-badge-view'), true); });
        });
        sortSelect.addEventListener('change', render);

        // View Details: the badge's own data, in the shared modal.
        var detail = document.querySelector('[data-gmf-badge-detail]');
        rows.addEventListener('click', function (event) {
            var btn = event.target.closest('[data-gmf-badge-details]');
            if (!btn) return;
            var id = btn.closest('[data-gmf-badge-item]').getAttribute('data-id');
            var b = badges.filter(function (x) { return String(x.data.id) === id; })[0].data;
            var facts = [
                ['Requirement', esc(b.requirement)],
                ['Reward', esc(b.xp_label)],
                ['Status', esc(b.status)]
            ];
            if (b.progress) facts.push(['Progress', b.progress.current + ' / ' + b.progress.target + ' (' + b.progress.percent + '%)']);
            if (b.earned) facts.push([b.times > 1 ? 'Last earned' : 'Earned', esc(b.earned_long)]);
            detail.innerHTML =
                '<div class="gmf-badge-detail__head">' +
                (b.earned && b.artwork_url
                    ? '<span class="gmf-gallery-icon gmf-has-artwork" aria-hidden="true"><img src="' + esc(b.artwork_url) + '" alt=""></span>'
                    : '<span class="gmf-gallery-icon gmf-pastel-' + esc(b.earned ? b.tone : 'slate') + '" aria-hidden="true"><i data-lucide="' + esc(b.icon) + '"></i></span>') +
                '<div><strong>' + esc(b.name) + '</strong><span class="gmf-chip gmf-rarity-pill gmf-rarity--' + esc(b.rarity.toLowerCase()) + '">' + esc(b.rarity) + '</span></div>' +
                '</div>' +
                '<p class="gmf-badge-detail__desc">' + esc(b.description) + '</p>' +
                (b.progress ? '<div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + b.progress.percent + '" aria-label="Progress"><span style="width:' + b.progress.percent + '%"></span></div>' : '') +
                '<dl class="gmf-badge-detail__facts">' + facts.map(function (f) { return '<div><dt>' + f[0] + '</dt><dd>' + f[1] + '</dd></div>'; }).join('') + '</dl>';
            window.Gamification.openModal('gmf-modal-badge-details');
        });

        var saved = null;
        try { saved = window.localStorage.getItem(VIEW_KEY); } catch (e) { /* storage unavailable */ }
        setView(saved || 'grid', false);
    }

    document.addEventListener('DOMContentLoaded', function () {
        initBadgeGallery();
        initPolls();
        initQuizzes();
        initChallenges();
        initLeaderboard();
        initActivity();
    });
})();
