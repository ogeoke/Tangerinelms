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

        // A link to a card (e.g. from the Hub) opens the tab that holds it.
        var target = window.location.hash && document.getElementById(window.location.hash.slice(1));
        var panel = target && target.hasAttribute('data-gmf-challenge-item') && target.closest('[data-gmf-panel]');
        if (panel && panel.hidden) {
            var tab = page.querySelector('[data-gmf-tab="' + panel.getAttribute('data-gmf-panel') + '"]');
            if (tab) tab.click();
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

        // Share (when the tenant allows badge sharing): the share dialog makes the public link on request, then offers
        // it to copy and to each network; Stop sharing ends the link. The badge's live link is kept in its data.
        var shareEndpoint = gallery.getAttribute('data-gmf-share-endpoint');
        // Open Badges 3.0: the same dialog offers the signed credential (baked PNG or JSON) as a download
        var obEndpoint = gallery.getAttribute('data-gmf-ob-endpoint');
        var shareBody = document.querySelector('[data-gmf-share-body]');
        if ((shareEndpoint || obEndpoint) && shareBody) {
            var shareToken = gallery.getAttribute('data-gmf-csrf') || '';
            var current = null;
            // the networks' own marks (the icon set has no brand icons); WhatsApp uses the chat icon
            var mark = function (d) { return '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="' + d + '"/></svg>'; };
            var NETWORKS = [
                ['linkedin', 'LinkedIn', mark('M20.45 20.45h-3.56v-5.57c0-1.33-.02-3.04-1.85-3.04-1.85 0-2.14 1.45-2.14 2.94v5.67H9.34V9h3.42v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28zM5.34 7.43a2.06 2.06 0 1 1 0-4.13 2.06 2.06 0 0 1 0 4.13zM7.12 20.45H3.56V9h3.56v11.45z')],
                ['x', 'X', mark('M18.24 2.25h3.31l-7.23 8.26 8.5 11.24h-6.66l-5.21-6.82-5.97 6.82H1.68l7.73-8.84L1.25 2.25h6.83l4.71 6.23 5.45-6.23zm-1.16 17.52h1.83L7.08 4.13H5.12l11.96 15.64z')],
                ['facebook', 'Facebook', mark('M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07')],
                ['whatsapp', 'WhatsApp', '<i data-lucide="message-circle" aria-hidden="true"></i>']
            ];
            var postShare = function (op, id) {
                var body = new FormData();
                body.append('op', op);
                body.append('id', String(id));
                body.append('authentic_request', shareToken);
                return window.fetch(shareEndpoint, {
                    method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Signature': shareToken, 'Accept': 'application/json' }
                }).then(function (r) { return r.json().catch(function () { return { ok: false }; }); }, function () {
                    return { ok: false, error: 'Check your connection and try again.' };
                });
            };
            var setLabel = function (b) {
                if (!shareEndpoint) return; // "Download" only: nothing to reflect
                gallery.querySelectorAll('[data-gmf-badge-item][data-id="' + b.id + '"] [data-gmf-badge-share]').forEach(function (btn) {
                    btn.querySelector('[data-gmf-share-label]').textContent = b.share ? 'Shared' : 'Share';
                    var icon = btn.querySelector('i, svg');
                    if (icon) {
                        var fresh = document.createElement('i');
                        fresh.setAttribute('data-lucide', b.share ? 'check' : 'share-2');
                        fresh.setAttribute('aria-hidden', 'true');
                        icon.replaceWith(fresh);
                    }
                });
            };
            var renderShare = function () {
                var b = current;
                var head = '<div class="gmf-badge-detail__head">' +
                    (b.artwork_url
                        ? '<span class="gmf-gallery-icon gmf-has-artwork" aria-hidden="true"><img src="' + esc(b.artwork_url) + '" alt=""></span>'
                        : '<span class="gmf-gallery-icon gmf-pastel-' + esc(b.tone) + '" aria-hidden="true"><i data-lucide="' + esc(b.icon) + '"></i></span>') +
                    '<div><strong>' + esc(b.name) + '</strong><span class="gmf-badge-share__earned">Earned ' + esc(b.earned_long || '') + '</span></div></div>';
                var download = function (format) { return obEndpoint + '&id=' + encodeURIComponent(b.id) + '&format=' + format; };
                var ob = !obEndpoint ? '' :
                    '<section class="gmf-badge-share__ob" aria-labelledby="gmf-share-ob-title">' +
                    '<h4 id="gmf-share-ob-title"><i data-lucide="badge-check" aria-hidden="true"></i> Open Badges 3.0</h4>' +
                    '<p>Download this badge as a signed, verifiable credential to keep in a digital wallet or import into another learning platform. It identifies you only by a hashed e-mail address.</p>' +
                    '<div class="gmf-badge-share__downloads">' +
                    '<a class="gmf-btn gmf-btn--outline gmf-btn--sm" href="' + esc(download('png')) + '" download><i data-lucide="image-down" aria-hidden="true"></i> Badge image (.png)</a>' +
                    '<a class="gmf-btn gmf-btn--outline gmf-btn--sm" href="' + esc(download('json')) + '" download><i data-lucide="file-json" aria-hidden="true"></i> Credential (.json)</a>' +
                    '</div></section>';
                if (!shareEndpoint) {
                    shareBody.innerHTML = head + ob;
                } else if (!b.share) {
                    shareBody.innerHTML = head +
                        '<p class="gmf-badge-share__intro">Share this badge on LinkedIn, X, Facebook or WhatsApp. Sharing creates a public page that shows <strong>your name</strong>, the badge and the date you earned it. You can stop sharing at any time, and the page then stops working.</p>' +
                        '<button type="button" class="gmf-btn" data-gmf-share-create><i data-lucide="link" aria-hidden="true"></i> Create share link</button>' + ob;
                } else {
                    var t = b.share.targets;
                    shareBody.innerHTML = head +
                        '<label class="gmf-badge-share__label" for="gmf-share-url">Public link</label>' +
                        '<div class="gmf-badge-share__link"><input id="gmf-share-url" type="text" readonly value="' + esc(b.share.url) + '">' +
                        '<button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-share-copy><i data-lucide="copy" aria-hidden="true"></i> Copy</button></div>' +
                        '<div class="gmf-badge-share__networks">' + NETWORKS.map(function (n) {
                            return '<a class="gmf-btn gmf-btn--outline gmf-badge-share__net gmf-badge-share__net--' + n[0] + '" href="' + esc(t[n[0]]) + '" target="_blank" rel="noopener noreferrer">' + n[2] + ' ' + esc(n[1]) + '</a>';
                        }).join('') + '</div>' +
                        '<div class="gmf-badge-share__more">' +
                        '<a class="gmf-hub-link" href="' + esc(t.linkedin_profile) + '" target="_blank" rel="noopener noreferrer"><i data-lucide="badge-plus" aria-hidden="true"></i> Add to LinkedIn profile</a>' +
                        '<a class="gmf-hub-link" href="' + esc(b.share.url) + '" target="_blank" rel="noopener noreferrer"><i data-lucide="external-link" aria-hidden="true"></i> Open public page</a>' +
                        '</div>' +
                        '<p class="gmf-badge-share__note">Anyone with the link can see your name, this badge and the date you earned it.</p>' +
                        '<button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-badge-share__stop" data-gmf-share-stop><i data-lucide="link-2-off" aria-hidden="true"></i> Stop sharing</button>' + ob;
                }
                if (window.lucide && window.lucide.createIcons) window.lucide.createIcons();
            };
            var act = function (op, button) {
                button.disabled = true;
                postShare(op, current.id).then(function (res) {
                    button.disabled = false;
                    if (!res || !res.ok) {
                        window.Gamification.toast({ type: 'error', title: op === 'share' ? 'Link not created' : 'Sharing not stopped', message: (res && res.error) || 'Please try again.' });
                        return;
                    }
                    current.share = res.share;
                    badges.forEach(function (x) { if (x.data.id === current.id) x.data.share = res.share; });
                    setLabel(current);
                    renderShare();
                    window.Gamification.toast({ type: 'success', title: op === 'share' ? 'Share link ready' : 'Sharing stopped', message: op === 'share' ? 'Copy the link or pick where to share it.' : 'The public page no longer works.' });
                    var focus = shareBody.querySelector(op === 'share' ? '[data-gmf-share-copy]' : '[data-gmf-share-create]');
                    if (focus) focus.focus();
                });
            };
            gallery.addEventListener('click', function (event) {
                var btn = event.target.closest('[data-gmf-badge-share]');
                if (!btn) return;
                var id = btn.closest('[data-gmf-badge-item]').getAttribute('data-id');
                current = badges.filter(function (x) { return String(x.data.id) === id; })[0].data;
                renderShare();
                window.Gamification.openModal('gmf-modal-badge-share');
            });
            shareBody.addEventListener('click', function (event) {
                var create = event.target.closest('[data-gmf-share-create]');
                var stop = event.target.closest('[data-gmf-share-stop]');
                var copy = event.target.closest('[data-gmf-share-copy]');
                if (create) act('share', create);
                if (stop) act('stop', stop);
                if (copy) {
                    var input = shareBody.querySelector('#gmf-share-url');
                    var done = function () { window.Gamification.toast({ type: 'success', title: 'Link copied' }); };
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(input.value).then(done, function () { input.select(); });
                    } else {
                        input.select();
                        try { document.execCommand('copy'); done(); } catch (e) { /* the link stays selected to copy by hand */ }
                    }
                }
            });
        }

        var saved = null;
        try { saved = window.localStorage.getItem(VIEW_KEY); } catch (e) { /* storage unavailable */ }
        setView(saved || 'grid', false);
    }

    // -------------------------------------------------------------- Rewards
    // Learner Rewards page: search / type filter over the reward cards, status filter + paging over the learner's
    // own requests and gifts, and the dialogs (reward details, redeem confirmation, request / gift details with the
    // status history). It presents what the server decided: eligibility, the "why not" text, the balance and the
    // statuses all come from the page data, and the redeem / cancel forms are normal CSRF-checked posts that the
    // server validates again (a repeated submit reuses the same request id and charges once).
    function initRewards() {
        var root = document.querySelector('[data-gmf-rwl]');
        if (!root) return;
        var dialog = root.querySelector('[data-gmf-rwl-dialog]');
        var titleEl = dialog.querySelector('[data-gmf-rwl-dialog-title]');
        var bodyEl = dialog.querySelector('[data-gmf-rwl-dialog-body]');
        var footEl = dialog.querySelector('[data-gmf-rwl-dialog-foot]');
        var csrf = root.getAttribute('data-csrf');
        var action = root.getAttribute('data-action');
        var points = root.getAttribute('data-points');
        var available = parseInt(root.getAttribute('data-available'), 10) || 0;

        function el(tag, cls, text) {
            var n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text !== undefined && text !== null) n.textContent = text;
            return n;
        }
        function fact(label, value) {
            var row = el('div', 'gmf-rwl-fact');
            row.appendChild(el('dt', null, label));
            var dd = el('dd', null, value);
            row.appendChild(dd);
            return row;
        }
        function image(item) {
            var box = el('div', 'gmf-rwl-dialog__media');
            if (item.image) { var img = el('img'); img.src = item.image; img.alt = item.name; box.appendChild(img); }
            else { var ph = el('span', 'gmf-rwl-reward__noimg'); var ic = el('i'); ic.setAttribute('data-lucide', 'gift'); ph.appendChild(ic); box.appendChild(ph); }
            return box;
        }
        function form(fields) {
            var f = el('form'); f.method = 'post'; f.action = action;
            var all = Object.assign({ authentic_request: csrf }, fields);
            Object.keys(all).forEach(function (k) { var i = el('input'); i.type = 'hidden'; i.name = k; i.value = all[k]; f.appendChild(i); });
            return f;
        }
        function open(title, body, foot) {
            titleEl.textContent = title;
            bodyEl.textContent = '';
            footEl.textContent = '';
            bodyEl.appendChild(body);
            foot.forEach(function (n) { footEl.appendChild(n); });
            if (!dialog.open) dialog.showModal();
            window.Gamification.refreshIcons();
        }
        function closeBtn(label) {
            var b = el('button', 'gmf-btn gmf-btn--ghost', label || 'Close');
            b.type = 'button';
            b.addEventListener('click', function () { dialog.close(); });
            return b;
        }
        function badge(status, label) { return el('span', 'gmf-rwl-badge gmf-rwl-badge--' + status, label); }
        function timeline(items) {
            var ol = el('ol', 'gmf-rwl-timeline');
            items.forEach(function (t) {
                var li = el('li');
                li.appendChild(el('strong', null, t.label));
                li.appendChild(el('span', 'gmf-rwl-sub', t.when));
                if (t.note) li.appendChild(el('span', 'gmf-rwl-note', t.note));
                ol.appendChild(li);
            });
            return ol;
        }
        dialog.addEventListener('click', function (event) { if (event.target === dialog) dialog.close(); });
        dialog.querySelector('[data-gmf-rwl-close]').addEventListener('click', function () { dialog.close(); });

        // ---- reward details + redeem confirmation
        function details(item) {
            var wrap = el('div', 'gmf-rwl-dialog__grid');
            wrap.appendChild(image(item));
            var dl = el('dl', 'gmf-rwl-facts');
            dl.appendChild(fact('Type', item.type_label));
            dl.appendChild(fact('Points required', item.points_short));
            dl.appendChild(fact('Stock', item.stock_label));
            if (item.min_level) dl.appendChild(fact('Minimum level', 'Level ' + item.min_level));
            if (item.from) dl.appendChild(fact('Available from', item.from));
            if (item.until) dl.appendChild(fact('Available until', item.until));
            dl.appendChild(fact('Limit per learner', item.limit ? String(item.limit) : 'No limit'));
            if (item.description) dl.appendChild(fact('About', item.description));
            dl.appendChild(fact('How you get it', item.instructions || 'You will be told how to collect it.'));
            if (item.criteria.length) dl.appendChild(fact('Requirements', item.criteria.join(' · ')));
            wrap.appendChild(dl);
            var note = item.can_redeem ? null : el('p', 'gmf-rwl-reason', item.reason);
            var box = el('div'); box.appendChild(wrap); if (note) box.appendChild(note);
            var redeem = el('button', 'gmf-btn', item.can_redeem ? 'Redeem reward' : 'Not available');
            redeem.type = 'button'; redeem.disabled = !item.can_redeem;
            redeem.addEventListener('click', function () { confirmRedeem(item); });
            open(item.name, box, [closeBtn(), redeem]);
        }
        function confirmRedeem(item) {
            var wrap = el('div', 'gmf-rwl-dialog__grid');
            wrap.appendChild(image(item));
            var dl = el('dl', 'gmf-rwl-facts');
            dl.appendChild(fact('Points required', item.points_short));
            dl.appendChild(fact('You have', available.toLocaleString() + ' ' + points));
            dl.appendChild(fact('After redeeming', item.after_label));
            dl.appendChild(fact('Stock', item.stock_label));
            dl.appendChild(fact('How you get it', item.instructions || 'You will be told how to collect it.'));
            if (item.criteria.length) dl.appendChild(fact('Conditions', item.criteria.join(' · ')));
            wrap.appendChild(dl);
            var box = el('div'); box.appendChild(wrap);
            box.appendChild(el('p', 'gmf-rwl-explain', item.confirm_note));
            var f = form({ op: 'redeem', id: item.id, request: item.uuid });
            var back = closeBtn('Back'); back.addEventListener('click', function () { details(item); });
            var submit = el('button', 'gmf-btn', 'Confirm and redeem'); submit.type = 'submit';
            f.appendChild(el('span', 'gmf-sr-only', 'Redeem ' + item.name));
            var actions = el('div', 'gmf-rwl-dialog__actions');
            actions.appendChild(back); actions.appendChild(submit); f.appendChild(actions);
            // One submit only: the button locks at once (the server also treats a repeated request id as the same request).
            f.addEventListener('submit', function () { submit.disabled = true; submit.textContent = 'Sending...'; });
            box.appendChild(f);
            open('Redeem ' + item.name + '?', box, []);
        }
        // ---- request / gift details
        function requestDetails(h) {
            var wrap = el('div', 'gmf-rwl-dialog__grid');
            wrap.appendChild(image(h));
            var dl = el('dl', 'gmf-rwl-facts');
            var status = el('dd'); status.appendChild(badge(h.status, h.status_label));
            var st = el('div', 'gmf-rwl-fact'); st.appendChild(el('dt', null, 'Status')); st.appendChild(status); dl.appendChild(st);
            if (h.status_help) dl.appendChild(fact('What happens next', h.status_help));
            dl.appendChild(fact('Type', h.type_label));
            dl.appendChild(fact('Points', h.points_label + ' · ' + h.points_state));
            dl.appendChild(fact('Requested', h.requested + ', ' + h.requested_time));
            if (h.instructions) dl.appendChild(fact('How you get it', h.instructions));
            if (h.learner_note) dl.appendChild(fact('Your note', h.learner_note));
            if (h.message) dl.appendChild(fact('Note from the administrator', h.message));
            wrap.appendChild(dl);
            var box = el('div'); box.appendChild(wrap);
            if (h.timeline.length) { box.appendChild(el('h3', 'gmf-rwl-dialog__sub', 'History')); box.appendChild(timeline(h.timeline)); }
            var foot = [closeBtn()];
            if (h.can_cancel) {
                var f = form({ op: 'cancel', id: h.id });
                var c = el('button', 'gmf-btn gmf-btn--danger', 'Cancel request'); c.type = 'submit';
                f.addEventListener('submit', function () { c.disabled = true; });
                f.appendChild(c); foot.push(f);
            }
            open(h.name, box, foot);
        }
        function giftDetails(g) {
            var wrap = el('div', 'gmf-rwl-dialog__grid');
            wrap.appendChild(image(g));
            var dl = el('dl', 'gmf-rwl-facts');
            var status = el('dd'); status.appendChild(badge(g.status, g.status_label));
            var st = el('div', 'gmf-rwl-fact'); st.appendChild(el('dt', null, 'Status')); st.appendChild(status); dl.appendChild(st);
            if (g.status_help) dl.appendChild(fact('What happens next', g.status_help));
            dl.appendChild(fact('Challenge', g.challenge));
            dl.appendChild(fact('Type', g.type_label));
            dl.appendChild(fact('Awarded', g.awarded + ', ' + g.awarded_time));
            dl.appendChild(fact('Points', 'None. A challenge gift is earned, not bought, and never changes your points.'));
            if (g.instructions) dl.appendChild(fact('How you get it', g.instructions));
            wrap.appendChild(dl);
            var box = el('div'); box.appendChild(wrap);
            if (g.timeline.length) { box.appendChild(el('h3', 'gmf-rwl-dialog__sub', 'History')); box.appendChild(timeline(g.timeline)); }
            open(g.name, box, [closeBtn()]);
        }
        function data(node, attr) { return JSON.parse(node.getAttribute(attr)); }

        // ---- marketplace: search + type
        var cards = [].slice.call(root.querySelectorAll('[data-gmf-rwl-item]'));
        var search = root.querySelector('[data-gmf-rwl-search]');
        var type = root.querySelector('[data-gmf-rwl-type]');
        var none = root.querySelector('[data-gmf-rwl-grid] ~ [data-gmf-rwl-none]');
        function filterCards() {
            var q = search.value.trim().toLowerCase();
            var shown = 0;
            cards.forEach(function (c) {
                var ok = (!q || c.getAttribute('data-search').indexOf(q) !== -1) && (!type.value || c.getAttribute('data-type') === type.value);
                c.hidden = !ok;
                if (ok) shown++;
            });
            if (none) none.hidden = shown !== 0;
        }
        if (search) { search.addEventListener('input', filterCards); type.addEventListener('change', filterCards); }
        cards.forEach(function (card) {
            var item = data(card, 'data-gmf-rwl-item');
            card.querySelectorAll('[data-gmf-rwl-details]').forEach(function (b) { b.addEventListener('click', function () { details(item); }); });
            var redeem = card.querySelector('[data-gmf-rwl-redeem]');
            if (redeem && item.can_redeem) redeem.addEventListener('click', function () { confirmRedeem(item); });
        });

        // ---- requests and gifts tables: status filter + paging
        root.querySelectorAll('[data-gmf-rwl-table]').forEach(function (section) {
            var rows = [].slice.call(section.querySelectorAll('[data-gmf-rwl-row]'));
            if (!rows.length) return;
            var status = section.querySelector('[data-gmf-rwl-status]');
            var per = section.querySelector('[data-gmf-rwl-per]');
            var pager = section.querySelector('[data-gmf-rwl-pager]');
            var count = section.querySelector('[data-gmf-rwl-count]');
            var wrap = section.querySelector('.gmf-rwl-tablewrap');
            var empty = section.querySelector('[data-gmf-rwl-none]');
            var page = 1;
            function render() {
                var hit = rows.filter(function (r) { return !status.value || r.getAttribute('data-status') === status.value; });
                var n = parseInt(per.value, 10) || 10;
                var pages = Math.max(1, Math.ceil(hit.length / n));
                page = Math.min(page, pages);
                var from = (page - 1) * n;
                rows.forEach(function (r) { r.hidden = true; });
                hit.slice(from, from + n).forEach(function (r) { r.hidden = false; });
                wrap.hidden = hit.length === 0;
                empty.hidden = hit.length !== 0;
                count.textContent = hit.length ? 'Showing ' + (from + 1) + ' to ' + Math.min(hit.length, from + n) + ' of ' + hit.length + ' entries' : 'No entries';
                pager.hidden = pages <= 1;
                if (pages > 1) renderRewardPager(pager, page, pages);
            }
            status.addEventListener('change', function () { page = 1; render(); });
            per.addEventListener('change', function () { page = 1; render(); });
            pager.addEventListener('click', function (event) {
                var b = event.target.closest('button[data-page]');
                if (!b || b.disabled) return;
                page = parseInt(b.getAttribute('data-page'), 10);
                render();
            });
            rows.forEach(function (row) {
                var r = row.querySelector('[data-gmf-rwl-view-request]');
                var g = row.querySelector('[data-gmf-rwl-view-gift]');
                if (r) r.addEventListener('click', function () { requestDetails(data(row, 'data-gmf-rwl-request')); });
                if (g) g.addEventListener('click', function () { giftDetails(data(row, 'data-gmf-rwl-gift')); });
            });
            render();
        });
    }

    function renderRewardPager(nav, page, pages) {
        var html = '<button type="button" data-page="' + (page - 1) + '" aria-label="Previous page"' + (page === 1 ? ' disabled' : '') + '><i data-lucide="chevron-left" aria-hidden="true"></i></button>';
        for (var p = 1; p <= pages; p++) {
            html += '<button type="button" data-page="' + p + '"' + (p === page ? ' class="is-active" aria-current="page"' : '') + ' aria-label="Page ' + p + '">' + p + '</button>';
        }
        html += '<button type="button" data-page="' + (page + 1) + '" aria-label="Next page"' + (page === pages ? ' disabled' : '') + '><i data-lucide="chevron-right" aria-hidden="true"></i></button>';
        nav.innerHTML = html;
        window.Gamification.refreshIcons();
    }

    document.addEventListener('DOMContentLoaded', function () {
        initBadgeGallery();
        initPolls();
        initQuizzes();
        initChallenges();
        initActivity();
        initRewards();
    });
})();
