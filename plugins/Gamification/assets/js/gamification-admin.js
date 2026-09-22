/**
 * LMS Gamification — admin screen interactions (Phase 2, UI only).
 * Rule Builder, Challenge Wizard and every "save"/"award" action here
 * are demonstration-only: nothing is sent to the server or persisted.
 * Each writes a friendly confirmation toast instead of a real request.
 */
(function () {
    'use strict';

    function demoSave(message) {
        window.Gamification.toast({ kind: 'xp', eyebrow: 'Demo only', title: message, body: 'Nothing was saved — this is a Phase 2 UI preview.', major: false });
    }

    // ----------------------------------------------------------- Rule builder
    function initRuleBuilder() {
        var builder = document.querySelector('[data-gmf-rule-builder]');
        if (!builder) return;

        var eventSelect = builder.querySelector('[data-gmf-rule-event]');
        var conditionsWrap = builder.querySelector('[data-gmf-rule-conditions]');
        var rewardsWrap = builder.querySelector('[data-gmf-rule-rewards]');
        var summary = builder.querySelector('[data-gmf-rule-summary]');
        var fieldOptions = JSON.parse(builder.getAttribute('data-fields') || '[]');
        var operatorOptions = JSON.parse(builder.getAttribute('data-operators') || '[]');
        var badgeOptions = JSON.parse(builder.getAttribute('data-badges') || '[]');

        function optionList(values) {
            return values.map(function (v) { return '<option value="' + window.Gamification.escapeHtml(v) + '">' + window.Gamification.escapeHtml(v) + '</option>'; }).join('');
        }

        function addCondition() {
            var row = document.createElement('div');
            row.className = 'gmf-rule-condition';
            row.innerHTML =
                '<select data-role="field">' + optionList(fieldOptions) + '</select>' +
                '<select data-role="operator">' + optionList(operatorOptions) + '</select>' +
                '<input type="text" data-role="value" placeholder="Value" />' +
                '<button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-role="remove" aria-label="Remove condition"><i data-lucide="x" aria-hidden="true"></i></button>';
            if (conditionsWrap.children.length > 0) {
                var and = document.createElement('div');
                and.className = 'gmf-rule-condition__and';
                and.textContent = 'AND';
                conditionsWrap.appendChild(and);
            }
            conditionsWrap.appendChild(row);
            window.Gamification.refreshIcons();
            updateSummary();
        }

        function addReward() {
            var row = document.createElement('div');
            row.className = 'gmf-rule-reward';
            row.innerHTML =
                '<select data-role="type"><option value="xp">XP amount</option><option value="badge">Award badge</option></select>' +
                '<input type="number" data-role="xp" min="0" step="10" value="50" style="width:90px" />' +
                '<select data-role="badge" hidden>' + optionList(badgeOptions) + '</select>' +
                '<button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-role="remove" aria-label="Remove reward"><i data-lucide="x" aria-hidden="true"></i></button>';
            if (rewardsWrap.children.length > 0) {
                var and = document.createElement('div');
                and.className = 'gmf-rule-reward__and';
                and.textContent = 'AND';
                rewardsWrap.appendChild(and);
            }
            rewardsWrap.appendChild(row);
            window.Gamification.refreshIcons();
            updateSummary();
        }

        function updateSummary() {
            var conditions = [].slice.call(conditionsWrap.querySelectorAll('.gmf-rule-condition')).map(function (row) {
                var field = row.querySelector('[data-role="field"]').value;
                var op = row.querySelector('[data-role="operator"]').value;
                var value = row.querySelector('[data-role="value"]').value || '…';
                return field + ' ' + op + ' ' + value;
            });
            var rewards = [].slice.call(rewardsWrap.querySelectorAll('.gmf-rule-reward')).map(function (row) {
                var type = row.querySelector('[data-role="type"]').value;
                if (type === 'xp') return '+' + (row.querySelector('[data-role="xp"]').value || 0) + ' XP';
                return 'Award badge "' + row.querySelector('[data-role="badge"]').value + '"';
            });
            var html = '<strong>WHEN</strong> ' + window.Gamification.escapeHtml(eventSelect.value) + '<br>';
            html += '<strong>IF</strong> ' + (conditions.length ? window.Gamification.escapeHtml(conditions.join(' AND ')) : '<em>no conditions</em>') + '<br>';
            html += '<strong>THEN</strong> ' + (rewards.length ? window.Gamification.escapeHtml(rewards.join(' AND ')) : '<em>no rewards yet</em>');
            summary.innerHTML = html;
        }

        builder.addEventListener('click', function (event) {
            if (event.target.closest('[data-gmf-add-condition]')) { event.preventDefault(); addCondition(); }
            if (event.target.closest('[data-gmf-add-reward]')) { event.preventDefault(); addReward(); }
            var removeBtn = event.target.closest('[data-role="remove"]');
            if (removeBtn) {
                event.preventDefault();
                var row = removeBtn.closest('.gmf-rule-condition, .gmf-rule-reward');
                var and = row.previousElementSibling;
                if (and && (and.classList.contains('gmf-rule-condition__and') || and.classList.contains('gmf-rule-reward__and'))) and.remove();
                row.remove();
                updateSummary();
            }
        });

        builder.addEventListener('input', updateSummary);
        builder.addEventListener('change', function (event) {
            if (event.target.matches('[data-role="type"]')) {
                var row = event.target.closest('.gmf-rule-reward');
                var isXp = event.target.value === 'xp';
                row.querySelector('[data-role="xp"]').hidden = !isXp;
                row.querySelector('[data-role="badge"]').hidden = isXp;
            }
            updateSummary();
        });

        var modal = builder.closest('.gmf-modal-overlay');
        var saveBtn = modal ? modal.querySelector('[data-gmf-rule-save]') : null;
        if (saveBtn) saveBtn.addEventListener('click', function (event) {
            event.preventDefault();
            demoSave('Rule preview saved');
            window.Gamification.closeModal(modal);
        });

        addCondition();
        addReward();
        updateSummary();
    }

    // -------------------------------------------------------- Challenge wizard
    function initChallengeWizard() {
        var wizard = document.querySelector('[data-gmf-wizard]');
        if (!wizard) return;
        var steps = [].slice.call(wizard.querySelectorAll('.gmf-wizard__step'));
        var panels = [].slice.call(wizard.querySelectorAll('.gmf-wizard__panel'));
        var current = 0;

        function show(index) {
            current = Math.max(0, Math.min(index, steps.length - 1));
            steps.forEach(function (step, i) {
                step.classList.toggle('is-active', i === current);
                step.classList.toggle('is-done', i < current);
            });
            panels.forEach(function (panel, i) { panel.classList.toggle('is-active', i === current); });
            if (current === steps.length - 1) buildReview();
        }

        function buildReview() {
            var review = wizard.querySelector('[data-gmf-wizard-review]');
            if (!review) return;
            var fields = wizard.querySelectorAll('[data-review-label]');
            var html = '';
            fields.forEach(function (field) {
                var value = field.value || field.textContent || '—';
                if (field.tagName === 'SELECT') value = field.options[field.selectedIndex] ? field.options[field.selectedIndex].text : value;
                html += '<dt>' + window.Gamification.escapeHtml(field.getAttribute('data-review-label')) + '</dt><dd>' + window.Gamification.escapeHtml(String(value)) + '</dd>';
            });
            review.innerHTML = html;
        }

        wizard.addEventListener('click', function (event) {
            var stepBtn = event.target.closest('.gmf-wizard__step');
            if (stepBtn) { show(steps.indexOf(stepBtn)); return; }
            if (event.target.closest('[data-gmf-wizard-next]')) { event.preventDefault(); show(current + 1); }
            if (event.target.closest('[data-gmf-wizard-prev]')) { event.preventDefault(); show(current - 1); }
            if (event.target.closest('[data-gmf-wizard-publish]')) {
                event.preventDefault();
                window.Gamification.toast({ kind: 'challenge', eyebrow: 'Demo only', title: 'Challenge preview published', body: 'Nothing was saved — this is a Phase 2 UI preview.', major: true });
                window.Gamification.closeModal(wizard.closest('.gmf-modal-overlay'));
                show(0);
            }
        });

        show(0);
    }

    // --------------------------------------------------- Generic demo forms
    function initDemoForms() {
        document.querySelectorAll('[data-gmf-demo-form]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var label = form.getAttribute('data-gmf-demo-form') || 'Saved';
                demoSave(label);
                var overlay = form.closest('.gmf-modal-overlay');
                if (overlay) window.Gamification.closeModal(overlay);
            });
        });
    }

    // -------------------------------------------- Learner manual adjustment
    function initManualAdjustment() {
        var form = document.querySelector('[data-gmf-adjust-form]');
        if (!form) return;
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var reason = form.querySelector('[name="reason"]');
            if (!reason.value.trim()) {
                reason.setCustomValidity('A reason is required for every manual adjustment.');
                reason.reportValidity();
                return;
            }
            reason.setCustomValidity('');
            var action = form.getAttribute('data-gmf-adjust-action') || 'Adjustment recorded';
            demoSave(action + ' (demo only, reason logged: "' + reason.value.trim() + '")');
            window.Gamification.closeModal(form.closest('.gmf-modal-overlay'));
            form.reset();
        });
    }

    // ----------------------------------------------------------- Settings form
    function initSettingsForm() {
        var form = document.querySelector('[data-gmf-settings-form]');
        if (!form) return;
        var singular = form.querySelector('[name="xp_singular"]');
        var plural = form.querySelector('[name="xp_plural"]');
        var preview = form.querySelector('[data-gmf-terminology-preview]');
        function updatePreview() {
            if (!preview) return;
            preview.textContent = '3,750 ' + (plural && plural.value ? plural.value : 'XP');
        }
        if (singular) singular.addEventListener('input', updatePreview);
        if (plural) plural.addEventListener('input', updatePreview);
        updatePreview();
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            demoSave('Settings saved');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initRuleBuilder();
        initChallengeWizard();
        initDemoForms();
        initManualAdjustment();
        initSettingsForm();
    });
})();
