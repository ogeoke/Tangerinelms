/**
 * LMS Gamification — learner screen interactions (Phase 2, UI only).
 * The badge gallery's filter / sort / view switch, the challenges page, poll voting and the Quiz Runner are fully client-side demonstrations:
 * answers are scored in the browser against data already embedded in
 * the page and nothing is ever sent to the server.
 */
(function () {
    'use strict';

    // -------------------------------------------------------------- Polls
    // Cards, their results and their order are server-rendered from
    // GamificationMockData::learnerPolls(). This filters (Active / Closed /
    // All) and sorts, enables Submit Vote only for a valid selection
    // (one option / 1..max_selections options / a rating), and records the
    // vote in the page only (Phase 2): the card switches to its voted state
    // once - a second click or submit is ignored - the results (only
    // present when the poll shares them) are recalculated with the same
    // rules as pollResults(), and the XP toast is shown.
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

        // ------------------------------------------------ Results
        // Same rules as GamificationMockData::pollResults(): single choice =
        // share of responses, multiple answers = share of participants,
        // rating = share per score plus the average.
        function updateResults(card, poll, picked) {
            var block = card.querySelector('[data-gmf-poll-results]');
            if (!block || !poll.tally) return;
            var tally = poll.tally;
            if (poll.type === 'rating_scale') tally[picked] = (tally[picked] || 0) + 1;
            else picked.forEach(function (i) { tally[i] = (tally[i] || 0) + 1; });
            var n = poll.participants;
            var sum = 0;
            block.querySelectorAll('[data-gmf-result]').forEach(function (row) {
                var key = +row.getAttribute('data-gmf-result');
                var votes = tally[key] || 0;
                var pct = n ? Math.round(votes / n * 100) : 0;
                if (poll.type === 'rating_scale') sum += key * votes;
                row.querySelector('[data-gmf-result-fill]').style.width = pct + '%';
                row.querySelector('[data-gmf-result-pct]').textContent = pct + '%';
                row.querySelector('[data-gmf-result-votes]').textContent = votes.toLocaleString('en-US');
                var mine = poll.type === 'rating_scale' ? key === picked : picked.indexOf(key) !== -1;
                row.classList.toggle('is-mine', mine);
                row.querySelector('[data-gmf-result-mine]').hidden = !mine;
            });
            var avg = block.querySelector('[data-gmf-result-average]');
            if (avg && n) {
                avg.hidden = false;
                avg.querySelector('[data-gmf-result-average-value]').textContent = (Math.round(sum / n * 10) / 10).toFixed(1);
            }
            block.hidden = false;
        }

        function vote(card) {
            if (card.getAttribute('data-voted') === '1' || !isValid(card)) return;
            card.setAttribute('data-voted', '1'); // guards double clicks / repeat submits
            var poll = dataOf(card);
            var picked = selection(card);
            poll.participants += 1;
            updateResults(card, poll, picked);
            poll.my_vote = picked;
            card.setAttribute('data-gmf-poll-data', JSON.stringify(poll));
            card.querySelector('[data-gmf-poll-participants]').textContent = poll.participants.toLocaleString('en-US');
            card.querySelector('[data-gmf-poll-participants-word]').textContent = poll.participants === 1 ? 'participant' : 'participants';
            var form = card.querySelector('[data-gmf-poll-form]');
            if (form) form.remove();
            var submit = card.querySelector('[data-gmf-poll-submit]');
            if (submit) submit.remove();
            if (!poll.show_results) card.querySelector('[data-gmf-poll-private]').hidden = false;
            var done = card.querySelector('[data-gmf-poll-done]');
            done.querySelector('[data-gmf-poll-done-text]').textContent = 'Vote submitted' + (poll.xp_reward ? ' · ' + poll.reward_label + ' awarded' : '');
            done.hidden = false;
            done.setAttribute('tabindex', '-1');
            done.focus();
            window.Gamification.refreshIcons();
            window.Gamification.toast({
                type: poll.xp_reward ? 'xp' : 'success',
                title: 'Vote submitted',
                message: (poll.xp_reward ? poll.reward_label + ' awarded for sharing your opinion.' : 'Thanks for sharing your opinion.')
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

        cards.forEach(function (card) {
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
        });
        render();
    }

    // --------------------------------------------------------- Quiz runner
    function initQuizzes() {
        document.querySelectorAll('[data-gmf-quiz-launch]').forEach(function (button) {
            button.addEventListener('click', function () {
                var quizId = button.getAttribute('data-gmf-quiz-launch');
                var dataScript = document.querySelector('[data-gmf-quiz-data="' + quizId + '"]');
                if (!dataScript) return;
                var quiz = JSON.parse(dataScript.textContent);
                runQuiz(quiz);
            });
        });
    }

    function runQuiz(quiz) {
        var overlayId = 'gmf-quiz-runner-overlay';
        var overlay = document.getElementById(overlayId);
        if (!overlay) return;
        var body = overlay.querySelector('[data-gmf-quiz-body]');
        var answers = new Array(quiz.questions.length).fill(null);
        var index = -1; // -1 = intro screen

        function renderIntro() {
            body.innerHTML =
                '<h3>' + window.Gamification.escapeHtml(quiz.title) + '</h3>' +
                '<p class="gmf-muted">' + window.Gamification.escapeHtml(quiz.description || '') + '</p>' +
                '<div class="gmf-quiz-runner__stat-grid">' +
                statTile('Questions', quiz.questions.length) +
                statTile('Pass score', quiz.pass_score + '%') +
                statTile('Reward', '+' + quiz.xp_reward + ' XP') +
                statTile('Perfect bonus', '+' + quiz.perfect_bonus + ' XP') +
                '</div>' +
                '<button type="button" class="gmf-btn gmf-btn--block" data-gmf-quiz-start>Start Quiz</button>';
            body.querySelector('[data-gmf-quiz-start]').addEventListener('click', function () { index = 0; renderQuestion(); });
        }

        function statTile(label, value) {
            return '<div class="gmf-quiz-runner__stat"><span>' + window.Gamification.escapeHtml(label) + '</span><strong>' + window.Gamification.escapeHtml(String(value)) + '</strong></div>';
        }

        function renderQuestion() {
            var question = quiz.questions[index];
            var progressPct = Math.round((index / quiz.questions.length) * 100);
            var html = '<div class="gmf-progress gmf-progress--sm"><div class="gmf-progress__bar" style="width:' + progressPct + '%"></div></div>' +
                '<p class="gmf-progress__label"><span>Question ' + (index + 1) + ' of ' + quiz.questions.length + '</span><span></span></p>' +
                '<p class="gmf-quiz-runner__question">' + window.Gamification.escapeHtml(question.prompt) + '</p>';
            question.options.forEach(function (option, i) {
                var selected = answers[index] === i ? ' is-selected' : '';
                html += '<button type="button" class="gmf-quiz-runner__option' + selected + '" data-option="' + i + '">' + window.Gamification.escapeHtml(option) + '</button>';
            });
            html += '<div class="gmf-wizard__nav">' +
                '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-quiz-back' + (index === 0 ? ' disabled' : '') + '>Back</button>' +
                '<button type="button" class="gmf-btn" data-gmf-quiz-next disabled>' + (index === quiz.questions.length - 1 ? 'See Results' : 'Next') + '</button>' +
                '</div>';
            body.innerHTML = html;
            window.Gamification.refreshIcons();

            body.querySelectorAll('[data-option]').forEach(function (opt) {
                opt.addEventListener('click', function () {
                    answers[index] = parseInt(opt.getAttribute('data-option'), 10);
                    body.querySelectorAll('[data-option]').forEach(function (o) { o.classList.remove('is-selected'); });
                    opt.classList.add('is-selected');
                    body.querySelector('[data-gmf-quiz-next]').disabled = false;
                });
            });
            var backBtn = body.querySelector('[data-gmf-quiz-back]');
            if (backBtn) backBtn.addEventListener('click', function () { index -= 1; renderQuestion(); });
            body.querySelector('[data-gmf-quiz-next]').addEventListener('click', function () {
                if (index < quiz.questions.length - 1) { index += 1; renderQuestion(); } else { renderResults(); }
            });
        }

        function renderResults() {
            var correct = 0;
            quiz.questions.forEach(function (q, i) { if (answers[i] === q.correct) correct += 1; });
            var scorePct = Math.round((correct / quiz.questions.length) * 100);
            var passed = scorePct >= quiz.pass_score;
            var perfect = correct === quiz.questions.length;
            var xpAwarded = passed ? quiz.xp_reward + (perfect ? quiz.perfect_bonus : 0) : 0;
            var icon = passed ? 'party-popper' : 'refresh-ccw';
            body.innerHTML =
                '<div class="gmf-quiz-runner__result ' + (passed ? 'is-pass' : 'is-fail') + '">' +
                '<i data-lucide="' + icon + '" aria-hidden="true"></i>' +
                '<h3>' + (passed ? 'Nice work!' : 'Not quite') + '</h3>' +
                '<p>You scored ' + correct + ' / ' + quiz.questions.length + ' (' + scorePct + '%)' + (passed ? ' — that’s a pass.' : ', below the ' + quiz.pass_score + '% pass mark.') + '</p>' +
                (perfect ? '<p><strong>Perfect score!</strong> Bonus XP included.</p>' : '') +
                (xpAwarded ? '<p class="gmf-xp-pill">+' + xpAwarded + ' XP</p>' : '') +
                '<button type="button" class="gmf-btn" data-gmf-quiz-done>Close</button>' +
                '</div>';
            window.Gamification.refreshIcons();
            body.querySelector('[data-gmf-quiz-done]').addEventListener('click', function () {
                window.Gamification.closeModal(overlay);
            });
            if (xpAwarded) {
                window.Gamification.toast({
                    type: 'xp',
                    icon: passed ? 'badge-check' : 'trophy',
                    title: '+' + window.Gamification.formatPoints(xpAwarded) + ' awarded',
                    message: (perfect ? 'Perfect score on ' : passed ? 'You passed ' : 'You completed ') + quiz.title + '.'
                });
            }
        }

        renderIntro();
        window.Gamification.openModal(overlayId);
    }

    // ---------------------------------------------------------- Challenges
    // Cards, their order and their actions are server-rendered from
    // GamificationMockData::learnerChallengeBoard(). This sorts the active
    // cards, expands "View All", fills the details dialog from a card's data
    // and joins client-side only (nothing is saved in Phase 2).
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
            var c = dataOf(card);
            var active = c.section === 'active';
            var label = active ? 'View Progress' : 'View Details';
            c.joined = true;
            c.participants += 1;
            c.participants_label = c.participants.toLocaleString('en-US') + ' joined';
            card.setAttribute('data-gmf-challenge', JSON.stringify(c));
            card.querySelector('[data-gmf-challenge-participants]').textContent = c.participants_label;
            if (!active) card.querySelector('[data-gmf-challenge-joined]').hidden = false;
            button.setAttribute('data-gmf-challenge-action', active ? 'progress' : 'details');
            button.setAttribute('aria-label', label + ': ' + c.title);
            button.classList.add('gmf-btn--outline');
            button.innerHTML = esc(label) + (active ? ' <i data-lucide="arrow-right" aria-hidden="true"></i>' : '');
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
    // badges (GamificationMockData::learnerBadgeGallery). This only filters,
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
            if (b.earned) facts.push(['Earned', esc(b.earned_long)]);
            detail.innerHTML =
                '<div class="gmf-badge-detail__head">' +
                '<span class="gmf-gallery-icon gmf-pastel-' + esc(b.earned ? b.tone : 'slate') + '" aria-hidden="true"><i data-lucide="' + esc(b.icon) + '"></i></span>' +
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
    });
})();
