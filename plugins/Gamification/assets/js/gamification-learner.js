/**
 * LMS Gamification — learner screen interactions (Phase 2, UI only).
 * The badge gallery's filter / sort / view switch, poll voting and the Quiz Runner are fully client-side demonstrations:
 * answers are scored in the browser against data already embedded in
 * the page and nothing is ever sent to the server.
 */
(function () {
    'use strict';

    // -------------------------------------------------------------- Polls
    function initPolls() {
        document.querySelectorAll('[data-gmf-poll]').forEach(function (card) {
            if (card.getAttribute('data-voted') === '1') return;
            card.addEventListener('click', function (event) {
                var option = event.target.closest('[data-gmf-poll-option]');
                if (!option) return;
                var options = card.querySelectorAll('[data-gmf-poll-option]');
                var total = 0;
                var counts = [];
                options.forEach(function (btn) {
                    var count = parseInt(btn.getAttribute('data-votes'), 10) || 0;
                    if (btn === option) count += 1;
                    counts.push({ label: btn.textContent.trim(), count: count });
                    total += count;
                });
                var resultsWrap = card.querySelector('[data-gmf-poll-results]');
                var votingWrap = card.querySelector('[data-gmf-poll-voting]');
                if (resultsWrap) {
                    resultsWrap.innerHTML = counts.map(function (c) {
                        var pct = total ? Math.round((c.count / total) * 100) : 0;
                        return '<div class="gmf-poll-result"><span class="gmf-poll-result__bar" style="width:' + pct + '%"></span>' +
                            '<span class="gmf-poll-result__label"><span>' + window.Gamification.escapeHtml(c.label) + '</span><span>' + pct + '%</span></span></div>';
                    }).join('');
                    resultsWrap.hidden = false;
                }
                if (votingWrap) votingWrap.hidden = true;
                var xp = parseInt(card.getAttribute('data-xp-reward'), 10) || 0;
                if (xp) {
                    window.Gamification.toast({ type: 'xp', title: '+' + window.Gamification.formatPoints(xp) + ' awarded', message: 'Thanks for sharing your opinion in the poll!' });
                }
            });
        });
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

    // -------------------------------------------------------- Join challenge
    function initChallengeJoin() {
        document.querySelectorAll('[data-gmf-join-challenge]').forEach(function (button) {
            button.addEventListener('click', function () {
                button.textContent = 'Joined';
                button.disabled = true;
                window.Gamification.toast({ type: 'challenge', title: 'Challenge joined', message: '\u201c' + button.getAttribute('data-gmf-join-challenge') + '\u201d — your progress will appear here once you get started.' });
            });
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
        initChallengeJoin();
    });
})();
