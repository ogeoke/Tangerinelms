/**
 * LMS Gamification — learner screen interactions (Phase 2, UI only).
 * Poll voting and the Quiz Runner are fully client-side demonstrations:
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
                    window.Gamification.toast({ type: 'success', icon: 'trophy', title: '+' + window.Gamification.formatPoints(xp) + ' awarded', message: 'Thanks for sharing your opinion in the poll!' });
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
                    type: 'success',
                    icon: passed ? 'badge-check' : 'trophy',
                    title: '+' + window.Gamification.formatPoints(xpAwarded) + ' awarded',
                    message: (perfect ? 'Perfect score on ' : passed ? 'You passed ' : 'You completed ') + quiz.title + '.',
                    celebrate: perfect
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
                window.Gamification.toast({ type: 'info', icon: 'flag', title: 'Challenge joined', message: '\u201c' + button.getAttribute('data-gmf-join-challenge') + '\u201d — your progress will appear here once you get started.' });
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initPolls();
        initQuizzes();
        initChallengeJoin();
    });
})();
