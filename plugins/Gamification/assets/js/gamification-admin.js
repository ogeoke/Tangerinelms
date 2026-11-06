/**
 * LMS Gamification — admin screen interactions (Phase 2, UI only).
 * Rule Builder, Challenge Builder and the catalog pages save for real. The
 * "save"/"award" actions of the pages still in preview (Leaderboards, Polls,
 * Quizzes, Learners) are demonstration-only: nothing is sent to the server
 * or persisted; each writes a friendly confirmation toast instead.
 */
(function () {
    'use strict';

    var DEMO_MESSAGE = 'Demo only — this is a Phase 2 UI preview. No changes were saved.';

    // Phase 2 stand-in for every save/award action: a neutral demo toast.
    function demoSave(message) {
        window.Gamification.toast({ type: 'demo', title: message, message: DEMO_MESSAGE });
    }

    // ------------------------------------------------------- Catalog writes
    // Levels, Badges and Achievements save for real (M5). Each page's card
    // carries its endpoint (data-gmf-catalog-endpoint, the page's own route)
    // and the CSRF signature (data-gmf-csrf). The server checks the manage
    // permission and the signature, validates everything again and answers
    // JSON: { ok, message, html (re-rendered rows) } or { ok: false, error,
    // fields }. `fields` may be a FormData (file uploads) or a plain object.
    function catalogPost(card, fields) {
        var token = card.getAttribute('data-gmf-csrf') || '';
        var data = fields instanceof FormData ? fields : new FormData();
        if (!(fields instanceof FormData)) {
            Object.keys(fields).forEach(function (key) {
                var value = fields[key];
                data.append(key, value === true ? '1' : value === false ? '0' : value === null || value === undefined ? '' : String(value));
            });
        }
        data.append('authentic_request', token);
        return window.fetch(card.getAttribute('data-gmf-catalog-endpoint'), {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Signature': token, 'Accept': 'application/json' }
        }).then(function (response) {
            return response.json().catch(function () { return { ok: false }; }).then(function (body) {
                return { status: response.status, body: body || {} };
            });
        }, function () {
            return { status: 0, body: { ok: false, error: 'Check your connection and try again.' } };
        });
    }

    // Error toast for a refused / failed write (field errors are shown by the form).
    function catalogFailed(result, title) {
        var body = result.body || {};
        window.Gamification.toast({ type: 'error', title: title, message: body.error || 'Please try again.' });
    }

    // Confirmation for destructive actions (SweetAlert2 when the LMS loads it).
    function confirmDanger(title, text, button) {
        if (typeof window.Swal !== 'undefined') {
            return window.Swal.fire({
                title: title, text: text, icon: 'warning', showCancelButton: true,
                confirmButtonText: button, cancelButtonText: 'Cancel', buttonsStyling: false,
                customClass: { confirmButton: 'gmf-btn gmf-btn--danger gmf-btn--sm', cancelButton: 'gmf-btn gmf-btn--ghost gmf-btn--sm' },
            }).then(function (result) { return !!result.isConfirmed; });
        }
        return Promise.resolve(window.confirm(title + '\n\n' + text));
    }

    // ----------------------------------------------------------- Rule builder
    // Single-screen WHEN / IF / THEN builder shared by "New Rule", each row's
    // "Edit" and "Duplicate". Everything it offers comes from the server's
    // data-definition (RulePresenter::builder): the events of the event
    // registry, each with ONLY its own condition fields and the operators
    // valid for each field's type; frequencies; the tenant's badges.
    // Conditions combine with AND. Save posts to the server, which validates
    // everything again (unknown fields / operators / values are refused).
    function initRuleBuilder() {
        var form = document.querySelector('[data-gmf-rule-builder]');
        if (!form) return;

        var esc = window.Gamification.escapeHtml;
        var modal = form.closest('.gmf-modal-overlay');
        var def = JSON.parse(form.getAttribute('data-definition') || '{}');
        var events = indexBy(def.events, 'code');
        var card = document.querySelector('[data-gmf-rules-card]');
        var saveBtn = modal ? modal.querySelector('[data-gmf-rule-save]') : null;
        var conditionsError = form.querySelector('[data-gmf-rb-conditions-error]');
        var noFieldsNote = form.querySelector('[data-gmf-rb-no-fields]');
        var addConditionBtn = form.querySelector('[data-gmf-rb-add-condition]');
        var editingId = null;
        // Condition fields of the selected event only (the registry's allow-list).
        function eventFields() {
            var ev = events[eventSelect.value];
            return ev ? ev.fields : [];
        }
        function fieldDef(key) {
            return eventFields().filter(function (f) { return f.key === key; })[0] || null;
        }
        var rewardTypes = indexBy(def.reward_types, 'code');
        var frequencies = indexBy(def.frequencies, 'code');
        var pointLabel = def.point_label || window.Gamification.pointLabel(2);

        var nameInput = form.querySelector('[data-gmf-rb-name]');
        var eventSelect = form.querySelector('[data-gmf-rb-event]');
        var eventIcon = form.querySelector('[data-gmf-rb-event-icon]');
        var eventHelp = form.querySelector('[data-gmf-rb-event-help]');
        var conditionsWrap = form.querySelector('[data-gmf-rb-conditions]');
        var rewardsWrap = form.querySelector('[data-gmf-rb-rewards]');
        var rewardsError = form.querySelector('[data-gmf-rb-rewards-error]');
        var preview = form.querySelector('[data-gmf-rb-preview]');
        var frequencySelect = form.querySelector('[data-gmf-rb-frequency]');
        var maxInput = form.querySelector('[data-gmf-rb-max]');
        var maxHelp = form.querySelector('[data-gmf-rb-max-help]');
        var cooldownInput = form.querySelector('[data-gmf-rb-cooldown]');
        var cooldownHelp = form.querySelector('[data-gmf-rb-cooldown-help]');
        var rowSeq = 0;

        function indexBy(list, key) {
            var map = {};
            (list || []).forEach(function (item) { map[item[key]] = item; });
            return map;
        }

        function icon(name) {
            return '<i data-lucide="' + esc(name) + '" aria-hidden="true"></i>';
        }

        function optionTags(list, placeholder) {
            var html = placeholder ? '<option value="">' + esc(placeholder) + '</option>' : '';
            return html + list.map(function (item) {
                return '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>';
            }).join('');
        }

        function formatNumber(value) {
            var n = Number(value);
            return isFinite(n) ? n.toLocaleString('en-US') : String(value);
        }

        function listJoin(parts) {
            if (parts.length <= 1) return parts.join('');
            return parts.slice(0, -1).join(', ') + ' and ' + parts[parts.length - 1];
        }

        // ------------------------------------------------ Condition rows
        function buildConditionRow(condition) {
            condition = condition || {};
            var row = createRow('condition', 'Remove condition');
            var fieldList = eventFields().map(function (f) { return { value: f.key, label: f.label }; });
            row.querySelector('[data-role="controls"]').innerHTML =
                '<div class="gmf-rb-control gmf-rb-control--icon gmf-rb-row__type">' +
                '<span class="gmf-rb-control__icon" data-role="icon" aria-hidden="true"></span>' +
                '<select data-role="field">' + optionTags(fieldList) + '</select></div>' +
                '<div class="gmf-rb-control gmf-rb-row__operator"><select data-role="operator"></select></div>' +
                '<div class="gmf-rb-row__value" data-role="value-wrap"></div>';
            var fieldSelect = row.querySelector('[data-role="field"]');
            if (condition.field && fieldDef(condition.field)) fieldSelect.value = condition.field;
            renderConditionControls(row, condition.operator, condition.value);
            return row;
        }

        var FIELD_ICONS = { identifier: 'hash', integer: 'repeat', decimal: 'percent', boolean: 'toggle-left', enum: 'list', string: 'type' };

        // Operator and value controls follow the field's type: numbers get
        // = != > >= < <=, ids / enums / text get = !=, booleans = with Yes / No.
        function renderConditionControls(row, operator, value) {
            var field = fieldDef(row.querySelector('[data-role="field"]').value);
            if (!field) return;
            var opSelect = row.querySelector('[data-role="operator"]');
            opSelect.innerHTML = optionTags(field.operators.map(function (code) {
                return { value: code, label: def.operators[code].label };
            }));
            if (operator && field.operators.indexOf(operator) !== -1) opSelect.value = operator;

            var html;
            if (field.type === 'enum' || field.type === 'boolean') {
                var options = field.type === 'boolean' ? [{ value: 'true', label: 'Yes' }, { value: 'false', label: 'No' }] : field.options;
                html = '<div class="gmf-rb-control"><select data-role="value">' + optionTags(options, 'Select a value…') + '</select></div>';
            } else if (field.type === 'string') {
                html = '<div class="gmf-rb-control"><input type="text" data-role="value" maxlength="191" placeholder="Enter text"></div>';
            } else {
                html = '<div class="gmf-rb-input-group">' +
                    '<input type="number" data-role="value" step="' + (field.type === 'decimal' ? 'any' : '1') + '" inputmode="' + (field.type === 'decimal' ? 'decimal' : 'numeric') + '" placeholder="' + (field.type === 'identifier' ? 'Enter the ID' : 'Enter a number') + '"' +
                    (field.min !== null && field.min !== undefined ? ' min="' + field.min + '"' : (field.type === 'identifier' ? ' min="1"' : '')) +
                    (field.max !== null && field.max !== undefined ? ' max="' + field.max + '"' : '') + '>' +
                    (field.unit ? '<span class="gmf-rb-input-group__suffix">' + esc(field.unit) + '</span>' : '') +
                    '</div>';
            }
            row.querySelector('[data-role="value-wrap"]').innerHTML = html;
            var valueControl = row.querySelector('[data-role="value"]');
            if (value !== undefined && value !== null) valueControl.value = value;
            else if (field.type === 'enum' || field.type === 'boolean') valueControl.value = valueControl.options[1].value;
            valueControl.setAttribute('aria-describedby', row.getAttribute('data-error-id'));
            row.querySelector('[data-role="icon"]').innerHTML = icon(FIELD_ICONS[field.type] || 'filter');
        }

        // --------------------------------------------------- Reward rows
        function buildRewardRow(reward) {
            reward = reward || { type: 'xp' };
            var row = createRow('reward', 'Remove reward');
            var typeList = (def.reward_types || []).map(function (t) { return { value: t.code, label: t.label }; });
            row.querySelector('[data-role="controls"]').innerHTML =
                '<div class="gmf-rb-control gmf-rb-control--icon gmf-rb-row__type">' +
                '<span class="gmf-rb-control__icon" data-role="icon" aria-hidden="true"></span>' +
                '<select data-role="type">' + optionTags(typeList) + '</select></div>' +
                '<div class="gmf-rb-row__value" data-role="value-wrap"></div>';
            var typeSelect = row.querySelector('[data-role="type"]');
            if (rewardTypes[reward.type]) typeSelect.value = reward.type;
            renderRewardValue(row, reward);
            return row;
        }

        function renderRewardValue(row, reward) {
            reward = reward || {};
            var type = row.querySelector('[data-role="type"]').value;
            var wrap = row.querySelector('[data-role="value-wrap"]');
            if (type === 'xp') {
                wrap.innerHTML = '<div class="gmf-rb-input-group gmf-rb-input-group--xp">' +
                    '<input type="number" data-role="amount" min="1" step="1" inputmode="numeric" placeholder="0">' +
                    '<span class="gmf-rb-input-group__suffix">' + esc(pointLabel) + '</span></div>';
                wrap.querySelector('[data-role="amount"]').value = reward.amount !== undefined ? reward.amount : '';
            } else {
                var badges = (def.badges || []).slice();
                wrap.innerHTML = '<div class="gmf-rb-control"><select data-role="badge">' + optionTags(badges, badges.length ? 'Select a badge…' : 'No badges yet — create one on the Badges page') + '</select></div>';
                wrap.querySelector('[data-role="badge"]').value = reward.badge || '';
            }
            wrap.querySelector('input, select').setAttribute('aria-describedby', row.getAttribute('data-error-id'));
            row.querySelector('[data-role="icon"]').innerHTML = icon(rewardTypes[type] ? rewardTypes[type].icon : 'star');
        }

        function createRow(kind, removeLabel) {
            rowSeq += 1;
            var errorId = 'gmf-rb-row-' + rowSeq + '-error';
            var row = document.createElement('div');
            row.className = 'gmf-rb-row gmf-rb-row--' + kind;
            row.setAttribute('role', 'listitem');
            row.setAttribute('data-error-id', errorId);
            row.innerHTML =
                '<div class="gmf-rb-row__controls" data-role="controls"></div>' +
                '<button type="button" class="gmf-rb-remove" data-role="remove" aria-label="' + esc(removeLabel) + '">' + icon('x') + '</button>' +
                '<p class="gmf-rb-error" id="' + errorId + '" data-role="error" hidden></p>';
            return row;
        }

        // Gives every row control a numbered accessible name ("Condition 2
        // operator"), so screen-reader users can tell identical rows apart.
        function relabelRows() {
            [].forEach.call(conditionsWrap.children, function (row, i) {
                var n = 'Condition ' + (i + 1);
                row.querySelector('[data-role="field"]').setAttribute('aria-label', n + ' field');
                row.querySelector('[data-role="operator"]').setAttribute('aria-label', n + ' operator');
                row.querySelector('[data-role="value"]').setAttribute('aria-label', n + ' value');
                row.querySelector('[data-role="remove"]').setAttribute('aria-label', 'Remove condition ' + (i + 1));
            });
            [].forEach.call(rewardsWrap.children, function (row, i) {
                var n = 'Reward ' + (i + 1);
                row.querySelector('[data-role="type"]').setAttribute('aria-label', n + ' type');
                var value = row.querySelector('[data-role="amount"], [data-role="badge"]');
                value.setAttribute('aria-label', value.getAttribute('data-role') === 'amount' ? n + ' ' + pointLabel + ' amount' : n + ' badge');
                row.querySelector('[data-role="remove"]').setAttribute('aria-label', 'Remove reward ' + (i + 1));
            });
        }

        function refresh() {
            relabelRows();
            window.Gamification.refreshIcons();
            updatePreview();
        }

        // ------------------------------------------------------- Event
        // A new event keeps only the conditions its own fields support.
        function updateEvent(keepRows) {
            var ev = events[eventSelect.value];
            eventHelp.textContent = ev ? ev.description : 'Choose the LMS activity that should trigger this rule.';
            eventIcon.innerHTML = icon(ev ? ev.icon : 'zap');
            if (!keepRows) {
                [].slice.call(conditionsWrap.children).forEach(function (row) {
                    var key = row.querySelector('[data-role="field"]').value;
                    if (!fieldDef(key)) row.remove();
                    else {
                        var old = { operator: row.querySelector('[data-role="operator"]').value, value: row.querySelector('[data-role="value"]').value };
                        row.querySelector('[data-role="field"]').innerHTML = optionTags(eventFields().map(function (f) { return { value: f.key, label: f.label }; }));
                        row.querySelector('[data-role="field"]').value = key;
                        renderConditionControls(row, old.operator, old.value);
                    }
                });
            }
            var hasFields = eventFields().length > 0;
            addConditionBtn.disabled = !hasFields;
            noFieldsNote.hidden = hasFields || !ev;
            window.Gamification.refreshIcons();
        }

        // --------------------------------------------------- Frequency
        function applyFrequency() {
            var frequency = frequencies[frequencySelect.value];
            var limits = frequency ? frequency.limits : { max: true, cooldown: true };
            setLimitEnabled(maxInput, maxHelp, limits.max, '', 'Not needed — this frequency already allows one reward per learner.');
            setLimitEnabled(cooldownInput, cooldownHelp, limits.cooldown, '0', 'Only applies to repeatable rules.');
        }

        function setLimitEnabled(input, help, enabled, resetValue, disabledText) {
            input.disabled = !enabled;
            if (!enabled) {
                input.value = resetValue;
                clearError(input);
            }
            help.textContent = enabled ? help.getAttribute('data-default') : disabledText;
        }

        // ----------------------------------------------------- Preview
        function conditionPhrase(row) {
            var field = fieldDef(row.querySelector('[data-role="field"]').value);
            var operator = def.operators[row.querySelector('[data-role="operator"]').value];
            var control = row.querySelector('[data-role="value"]');
            var raw = control.value.trim();
            if (!field || !operator || raw === '') return null;
            var value = raw;
            if (field.type === 'enum' || field.type === 'boolean') {
                value = control.options[control.selectedIndex].text;
            } else if (field.type === 'string') {
                value = '“' + raw + '”';
            } else {
                if (!isFinite(Number(raw))) return null;
                value = formatNumber(raw) + (field.unit === '%' ? '%' : (field.unit ? ' ' + field.unit : ''));
            }
            return esc(field.label.toLowerCase() + ' ' + operator.phrase + ' ' + value);
        }

        function rewardPhrase(row) {
            var type = row.querySelector('[data-role="type"]').value;
            if (type === 'xp') {
                var amount = row.querySelector('[data-role="amount"]').value;
                if (amount === '' || !(Number(amount) > 0)) return null;
                return '<strong>' + esc(formatNumber(amount) + ' ' + pointLabel) + '</strong>';
            }
            var badgeSelect = row.querySelector('[data-role="badge"]');
            return badgeSelect.value ? 'the <span class="gmf-rb-chip">' + esc(badgeSelect.options[badgeSelect.selectedIndex].text) + '</span> badge' : null;
        }

        function updatePreview() {
            var ev = events[eventSelect.value];
            var conditions = [].map.call(conditionsWrap.children, conditionPhrase).filter(Boolean);
            var rewards = [].map.call(rewardsWrap.children, rewardPhrase).filter(Boolean);
            var html = '<span class="gmf-rb-kw gmf-rb-kw--when">When</span> ' +
                (ev ? esc(ev.phrase) : '<span class="gmf-rb-placeholder">an event happens</span>') + ', ';
            if (conditions.length) {
                html += '<span class="gmf-rb-kw gmf-rb-kw--if">if</span> ' + listJoin(conditions) + ', ';
            }
            html += '<span class="gmf-rb-kw gmf-rb-kw--then">then award</span> ' +
                (rewards.length ? listJoin(rewards) : '<span class="gmf-rb-placeholder">a reward</span>') + '.';
            preview.innerHTML = html;
        }

        // -------------------------------------------------- Validation
        function errorElFor(control) {
            if (control.id) return form.querySelector('[data-gmf-rb-error-for="' + control.id + '"]');
            var row = control.closest('.gmf-rb-row');
            return row ? row.querySelector('[data-role="error"]') : null;
        }

        function setError(control, message) {
            control.classList.add('is-invalid');
            control.setAttribute('aria-invalid', 'true');
            var el = errorElFor(control);
            if (el) { el.textContent = message; el.hidden = false; }
        }

        function clearError(control) {
            control.classList.remove('is-invalid');
            control.removeAttribute('aria-invalid');
            var row = control.closest('.gmf-rb-row');
            if (row && row.querySelector('.is-invalid')) return; // another control in this row still owns the message
            var el = errorElFor(control);
            if (el) { el.textContent = ''; el.hidden = true; }
        }

        function clearAllErrors() {
            [].forEach.call(form.querySelectorAll('.is-invalid'), clearError);
            rewardsError.hidden = true;
            rewardsError.textContent = '';
            conditionsError.hidden = true;
            conditionsError.textContent = '';
        }

        function isWholeNumber(value, min) {
            return /^\d+$/.test(value) && Number(value) >= min;
        }

        function validate() {
            clearAllErrors();
            var invalid = [];
            function fail(control, message) { setError(control, message); invalid.push(control); }

            if (!nameInput.value.trim()) fail(nameInput, 'Rule name is required.');
            if (!eventSelect.value) fail(eventSelect, 'Select an event.');

            [].forEach.call(conditionsWrap.children, function (row) {
                var field = fieldDef(row.querySelector('[data-role="field"]').value);
                var control = row.querySelector('[data-role="value"]');
                if (!field || !control) return;
                var value = control.value.trim();
                var numeric = ['integer', 'decimal', 'identifier'].indexOf(field.type) !== -1;
                if (numeric) {
                    var pattern = field.type === 'decimal' ? /^-?\d+(\.\d{1,6})?$/ : /^-?\d+$/;
                    var hasMin = field.min !== null && field.min !== undefined;
                    var hasMax = field.max !== null && field.max !== undefined;
                    if (control.validity && control.validity.badInput) fail(control, 'Enter a valid number.');
                    else if (value === '') fail(control, field.type === 'identifier' ? 'Enter the ID.' : 'Enter a number.');
                    else if (!pattern.test(value)) fail(control, field.type === 'decimal' ? 'Enter a number.' : 'Enter a whole number.');
                    else if (field.type === 'identifier' && Number(value) < 1) fail(control, 'Enter a positive ID.');
                    else if ((hasMin && Number(value) < field.min) || (hasMax && Number(value) > field.max)) {
                        fail(control, hasMax ? 'Enter a number between ' + field.min + ' and ' + field.max + '.' : 'Enter a number of at least ' + field.min + '.');
                    }
                } else if (value === '') {
                    fail(control, control.tagName === 'SELECT' ? 'Select a value.' : 'Enter a value.');
                }
            });

            if (!rewardsWrap.children.length) {
                rewardsError.textContent = 'Add at least one reward.';
                rewardsError.hidden = false;
                invalid.push(form.querySelector('[data-gmf-rb-add-reward]'));
            }
            [].forEach.call(rewardsWrap.children, function (row) {
                var amount = row.querySelector('[data-role="amount"]');
                var badge = row.querySelector('[data-role="badge"]');
                if (amount) {
                    if (amount.value === '' && !(amount.validity && amount.validity.badInput)) fail(amount, 'Enter an ' + pointLabel + ' amount.');
                    else if (!isWholeNumber(amount.value, 1)) fail(amount, 'Enter a whole number greater than 0.');
                }
                if (badge && !badge.value) fail(badge, 'Select a badge.');
            });

            if (!frequencySelect.value) fail(frequencySelect, 'Select a frequency.');
            if (!maxInput.disabled && (maxInput.value !== '' || maxInput.validity.badInput) && !isWholeNumber(maxInput.value, 1)) {
                fail(maxInput, 'Enter a whole number of 1 or more, or leave blank for unlimited.');
            }
            if (!cooldownInput.disabled && (cooldownInput.value !== '' || cooldownInput.validity.badInput) && !isWholeNumber(cooldownInput.value, 0)) {
                fail(cooldownInput, 'Enter 0 or a whole number of hours.');
            }

            if (invalid.length) invalid[0].focus();
            return invalid.length === 0;
        }

        // ------------------------------------------------ Load / open
        var MODES = {
            create: { title: 'Rule Builder', button: 'Save Rule' },
            edit: { title: 'Edit Rule', button: 'Save Changes' },
        };
        var title = modal ? modal.querySelector('#' + modal.id + '-title') : null;

        function load(config, mode) {
            config = config || def.defaults || {};
            mode = mode || 'create';
            editingId = mode === 'edit' ? config.id : null;
            if (title) title.textContent = MODES[mode].title;
            if (saveBtn) saveBtn.textContent = MODES[mode].button;
            clearAllErrors();
            nameInput.value = config.name || '';
            eventSelect.value = events[config.event] ? config.event : '';
            conditionsWrap.innerHTML = '';
            (config.conditions || []).forEach(function (c) { conditionsWrap.appendChild(buildConditionRow(c)); });
            rewardsWrap.innerHTML = '';
            (config.rewards || []).forEach(function (r) { rewardsWrap.appendChild(buildRewardRow(r)); });
            frequencySelect.value = frequencies[config.frequency] ? config.frequency : (def.frequencies[0] || {}).code;
            maxInput.value = config.max_per_learner === null || config.max_per_learner === undefined ? '' : config.max_per_learner;
            cooldownInput.value = config.cooldown_hours === null || config.cooldown_hours === undefined ? '0' : config.cooldown_hours;
            applyFrequency();
            updateEvent(true);
            refresh();
        }

        // Capture phase, so the form is filled before the shared modal
        // handler in gamification-core.js opens it and moves focus.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal="' + (modal ? modal.id : '') + '"]');
            if (!opener) return;
            var row = opener.closest('[data-gmf-rule-row]');
            var config = null;
            if (row) {
                try { config = JSON.parse(row.getAttribute('data-gmf-rule-config')); } catch (e) { config = null; }
            }
            if (row && opener.hasAttribute('data-gmf-rule-duplicate')) {
                load(Object.assign({}, config, { id: null, name: config.name + ' (Copy)' }), 'create');
            } else {
                load(config, row ? 'edit' : 'create');
            }
        }, true);

        form.addEventListener('click', function (event) {
            if (event.target.closest('[data-gmf-rb-add-condition]')) {
                var condition = buildConditionRow();
                conditionsWrap.appendChild(condition);
                refresh();
                condition.querySelector('select').focus();
                return;
            }
            if (event.target.closest('[data-gmf-rb-add-reward]')) {
                var reward = buildRewardRow({ type: 'xp' });
                rewardsWrap.appendChild(reward);
                rewardsError.hidden = true;
                refresh();
                reward.querySelector('select').focus();
                return;
            }
            var removeBtn = event.target.closest('[data-role="remove"]');
            if (removeBtn) {
                var row = removeBtn.closest('.gmf-rb-row');
                var list = row.parentElement;
                var next = row.nextElementSibling || row.previousElementSibling;
                row.remove();
                refresh();
                // Keep focus in the workflow instead of dropping it on <body>.
                var target = next ? next.querySelector('[data-role="remove"]') : list.parentElement.querySelector('.gmf-rb-add');
                if (target) target.focus();
            }
        });

        form.addEventListener('change', function (event) {
            var target = event.target;
            var row = target.closest('.gmf-rb-row');
            if (target.matches('[data-role="field"]')) {
                renderConditionControls(row);
                clearError(row.querySelector('[data-role="value"]'));
                refresh();
                return;
            }
            if (target.matches('[data-role="type"]')) {
                renderRewardValue(row);
                var error = row.querySelector('[data-role="error"]');
                error.hidden = true;
                error.textContent = '';
                refresh();
                return;
            }
            if (target === eventSelect) { updateEvent(false); relabelRows(); }
            if (target === frequencySelect) applyFrequency();
            if (target.classList.contains('is-invalid')) clearError(target);
            updatePreview();
        });

        form.addEventListener('input', function (event) {
            // Field/type selects rebuild their row on "change" (which fires
            // after "input"), so the row isn't consistent yet - skip them.
            if (event.target.matches('[data-role="field"], [data-role="type"]')) return;
            if (event.target.classList.contains('is-invalid')) clearError(event.target);
            updatePreview();
        });

        form.addEventListener('submit', function (event) { event.preventDefault(); });

        // Save: the form as the server expects it (conditions and rewards as JSON).
        function collect() {
            var conditions = [].map.call(conditionsWrap.children, function (row) {
                return { field: row.querySelector('[data-role="field"]').value, operator: row.querySelector('[data-role="operator"]').value, value: row.querySelector('[data-role="value"]').value.trim() };
            });
            var rewards = [].map.call(rewardsWrap.children, function (row) {
                var type = row.querySelector('[data-role="type"]').value;
                return type === 'xp' ? { type: 'xp', amount: row.querySelector('[data-role="amount"]').value } : { type: 'badge', badge: row.querySelector('[data-role="badge"]').value };
            });
            return {
                op: 'save', id: editingId || '', name: nameInput.value, event: eventSelect.value,
                conditions: JSON.stringify(conditions), rewards: JSON.stringify(rewards), frequency: frequencySelect.value,
                max_per_learner: maxInput.disabled ? '' : maxInput.value, cooldown_hours: cooldownInput.disabled ? '0' : cooldownInput.value
            };
        }

        function showServerErrors(fields) {
            var controls = { name: nameInput, event: eventSelect, frequency: frequencySelect, max_per_learner: maxInput, cooldown_hours: cooldownInput };
            var first = null;
            Object.keys(fields || {}).forEach(function (key) {
                if (controls[key]) {
                    setError(controls[key], fields[key]);
                    first = first || controls[key];
                } else if (key === 'rewards' || key === 'conditions') {
                    var el = key === 'rewards' ? rewardsError : conditionsError;
                    el.textContent = fields[key];
                    el.hidden = false;
                    first = first || el.previousElementSibling;
                }
            });
            if (first && first.focus) first.focus();
            return first !== null;
        }

        if (saveBtn) saveBtn.addEventListener('click', function (event) {
            event.preventDefault();
            if (!validate() || saveBtn.disabled) return;
            saveBtn.disabled = true;
            saveBtn.setAttribute('aria-busy', 'true');
            catalogPost(card, collect()).then(function (result) {
                saveBtn.disabled = false;
                saveBtn.removeAttribute('aria-busy');
                var body = result.body;
                if (result.status === 200 && body.ok) {
                    document.dispatchEvent(new CustomEvent('gmf:rules-saved', { detail: body }));
                    window.Gamification.closeModal(modal);
                    window.Gamification.toast({ type: 'success', title: body.message });
                    return;
                }
                if (!showServerErrors(body.fields)) catalogFailed(result, 'Rule not saved');
            });
        });

        load(def.defaults);
    }

    // ------------------------------------------------------------- Row menus
    // Every "..." / toolbar action menu in the admin (rules, levels, badges,
    // achievements, challenges, leaderboards, polls, quizzes, activity,
    // event log): a .gmf-row-menu next to its trigger, placed by the shared
    // Gamification.positionMenu (anchored to the trigger, flips above/below,
    // stays in the viewport). One controller: only one menu is open at a
    // time; outside click, choosing an item, Tab, resize and scroll close
    // it; Escape closes it and returns focus to the trigger. Opened from the
    // keyboard, focus moves to the first item and the arrow keys / Home /
    // End move between items.
    var rowMenuController = null;

    function getRowMenu() {
        if (rowMenuController) return rowMenuController;
        var openMenu = null;
        var openTrigger = null;
        var viaKeyboard = false;

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') viaKeyboard = true;
        }, true);
        document.addEventListener('pointerdown', function () { viaKeyboard = false; }, true);

        function items() {
            return openMenu ? [].slice.call(openMenu.querySelectorAll('[role="menuitem"]:not([disabled]), [role="menuitemradio"]:not([disabled])')) : [];
        }

        function close() {
            if (openMenu) {
                openMenu.classList.remove('show');
                openMenu.style.top = '';
                openMenu.style.left = '';
                openMenu.style.maxHeight = '';
            }
            if (openTrigger) openTrigger.setAttribute('aria-expanded', 'false');
            openMenu = null;
            openTrigger = null;
        }

        function open(trigger, menu) {
            close();
            menu.classList.add('show');
            window.Gamification.positionMenu(trigger, menu);
            trigger.setAttribute('aria-expanded', 'true');
            openMenu = menu;
            openTrigger = trigger;
            if (viaKeyboard && items()[0]) items()[0].focus();
        }

        function toggle(trigger) {
            var menu = trigger.parentElement.querySelector('.gmf-row-menu');
            if (!menu) return;
            if (openMenu === menu) close();
            else open(trigger, menu);
        }

        document.addEventListener('click', function (event) {
            if (!openMenu) return;
            if (openTrigger && openTrigger.contains(event.target)) return;
            // Inside the menu, only choosing an item closes it (page handlers
            // on the row/card have already run by the time this fires).
            if (openMenu.contains(event.target)) {
                var item = event.target.closest('[role="menuitem"], [role="menuitemradio"]');
                if (item && !item.disabled) close();
                return;
            }
            close();
        });
        document.addEventListener('keydown', function (event) {
            if (!openMenu) return;
            if (event.key === 'Escape') {
                var trigger = openTrigger;
                close();
                if (trigger) trigger.focus();
                return;
            }
            if (event.key === 'Tab') {
                close();
                return;
            }
            var list = items();
            if (!list.length || ['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) === -1) return;
            event.preventDefault();
            var index = list.indexOf(document.activeElement);
            var next = event.key === 'Home' ? 0
                : event.key === 'End' ? list.length - 1
                : event.key === 'ArrowDown' ? (index + 1) % list.length
                : (index <= 0 ? list.length - 1 : index - 1);
            list[next].focus();
        });
        window.addEventListener('resize', close);
        window.addEventListener('scroll', function (event) {
            // Scrolling inside the open menu itself (a long menu) keeps it open.
            if (openMenu && event.target !== openMenu) close();
        }, true);

        rowMenuController = { open: open, close: close, toggle: toggle };
        return rowMenuController;
    }

    // ---------------------------------------------------------- Reward rules table
    // Search/status filtering, client-side paging, width-based column
    // priority and the per-row "..." menu for the Reward Rules card:
    // Enable/Disable and Delete are saved on the server (which answers with
    // the stored rows re-rendered; a rule that has rewarded anyone or that a
    // badge links cannot be deleted), Duplicate opens the Rule Builder.
    function initRulesTable() {
        var table = document.querySelector('[data-gmf-rules-table]');
        if (!table) return;

        var card = table.closest('[data-gmf-rules-card]');
        var searchInput = document.getElementById('gmf-rules-search');
        var statusSelect = document.getElementById('gmf-rules-status');
        var countEl = document.querySelector('[data-gmf-rules-count]');
        var totalEl = document.querySelector('[data-gmf-rules-total]');
        var pager = document.querySelector('[data-gmf-rules-pager]');
        var wrap = document.querySelector('[data-gmf-rules-wrap]');
        var emptyState = document.querySelector('[data-gmf-rules-empty]');
        var perPage = parseInt(table.getAttribute('data-per-page'), 10) || 10;
        var page = 1;

        var rowMenu = getRowMenu();
        var closeRowMenu = rowMenu.close;

        // Search + Status filter, then client-side paging of the matches.
        function applyFilters() {
            if (!searchInput || !statusSelect || !countEl) return;
            var query = searchInput.value.trim().toLowerCase();
            var status = statusSelect.value;
            var all = [].slice.call(table.querySelectorAll('tbody tr[data-gmf-rule-row]'));
            var matched = all.filter(function (row) {
                var matchesQuery = !query || (row.getAttribute('data-gmf-rule-search') || '').indexOf(query) !== -1;
                var matchesStatus = status === 'all' || row.getAttribute('data-gmf-rule-status') === status;
                return matchesQuery && matchesStatus;
            });
            var pages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > pages) page = pages;
            var start = (page - 1) * perPage;
            all.forEach(function (row) { row.hidden = true; });
            matched.slice(start, start + perPage).forEach(function (row) { row.hidden = false; });

            // "Showing 8 of 8 rules"; with several pages "Showing 11-20 of 23 rules".
            var noun = function (n) { return n === 1 ? ' rule' : ' rules'; };
            countEl.textContent = pages > 1
                ? 'Showing ' + (start + 1) + '\u2013' + Math.min(start + perPage, matched.length) + ' of ' + matched.length + noun(matched.length) + (matched.length !== all.length ? ' (filtered from ' + all.length + ')' : '')
                : 'Showing ' + matched.length + ' of ' + all.length + noun(all.length);
            if (totalEl) totalEl.textContent = all.length;
            if (wrap) wrap.hidden = matched.length === 0;
            if (emptyState) emptyState.hidden = matched.length !== 0;
            if (pager) renderPager(pager, page, pages);
            if (card) sizeCard(true);
        }

        function refilter() {
            page = 1;
            applyFilters();
        }

        if (pager) pager.addEventListener('click', function (event) {
            var btn = event.target.closest('button[data-page]');
            if (!btn || btn.disabled) return;
            page = parseInt(btn.getAttribute('data-page'), 10) || 1;
            applyFilters();
        });

        // Column priority follows the card's own width (so an open LMS
        // sidebar counts), not the viewport: see the note in rules.php. Below
        // 640px the compact phone layout applies; otherwise the widest column
        // set (lg > md > sm) whose table fits without scrolling is used.
        var sizedWidth = 0;
        function sizeCard(force) {
            var width = card.clientWidth;
            if (!width || (width === sizedWidth && force !== true)) return;
            sizedWidth = width;
            var before = card.getAttribute('data-gmf-size');
            var sizes = width < 640 ? ['xs'] : ['lg', 'md', 'sm'];
            for (var i = 0; i < sizes.length; i++) {
                card.setAttribute('data-gmf-size', sizes[i]);
                if (!wrap || wrap.hidden || wrap.scrollWidth <= wrap.clientWidth + 1) break;
            }
            if (card.getAttribute('data-gmf-size') !== before) closeRowMenu();
        }
        if (card) {
            if (window.ResizeObserver) new ResizeObserver(sizeCard).observe(card);
            else window.addEventListener('resize', sizeCard);
        }

        var busy = false;

        // Replaces the rows with the server's stored rules.
        function apply(body) {
            table.tBodies[0].innerHTML = body.html || '';
            window.Gamification.refreshIcons();
            applyFilters();
        }
        document.addEventListener('gmf:rules-saved', function (event) { apply(event.detail); });

        function send(fields, title) {
            if (busy) return;
            busy = true;
            catalogPost(card, fields).then(function (result) {
                busy = false;
                if (result.status === 200 && result.body.ok) {
                    apply(result.body);
                    window.Gamification.toast({ type: 'success', title: result.body.message });
                    return;
                }
                catalogFailed(result, title);
            });
        }

        table.addEventListener('click', function (event) {
            var menuTrigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (menuTrigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(menuTrigger);
                return;
            }

            if (event.target.closest('[data-gmf-rule-duplicate]')) {
                closeRowMenu();
                return; // opens the Rule Builder (initRuleBuilder)
            }
            var action = event.target.closest('[data-gmf-rule-action]');
            if (!action || action.disabled) return;
            event.preventDefault();
            var row = action.closest('tr');
            var kind = action.getAttribute('data-gmf-rule-action');
            var config = JSON.parse(row.getAttribute('data-gmf-rule-config'));
            closeRowMenu();

            if (kind === 'toggle-status') {
                send({ op: 'toggle', id: config.id, active: !config.active }, config.active ? 'Rule not disabled' : 'Rule not enabled');
            } else if (kind === 'delete') {
                confirmDanger('Delete "' + config.name + '"?', 'This rule has not rewarded anyone yet, so it can be removed. This can\u2019t be undone.', 'Delete').then(function (ok) {
                    if (ok) send({ op: 'delete', id: config.id }, 'Rule not deleted');
                });
            }
        });

        if (searchInput) searchInput.addEventListener('input', refilter);
        if (statusSelect) statusSelect.addEventListener('change', refilter);
        document.addEventListener('click', function (event) {
            if (!event.target.closest('[data-gmf-rules-reset]')) return;
            if (searchInput) searchInput.value = '';
            if (statusSelect) statusSelect.value = 'all';
            refilter();
        });

        applyFilters();
    }

    // ------------------------------------------------------ Challenge Builder
    // The 7-step wizard (Details, Trigger, Conditions, Rewards, Eligibility,
    // Schedule, Review) in one modal, for Create, Edit (the row's
    // data-gmf-challenge-config) and Duplicate. One `state` object holds the
    // whole challenge: every control writes to it and render() derives the
    // stepper, footer, each step's preview and the Review summary from it,
    // so moving between steps never loses values. Types, triggers, condition
    // fields, option sources, badges and eligibility options come from the
    // form's data-definition (ChallengePresenter::builder(): the event
    // registry, the tenant's courses and badges). Saving posts to the
    // Challenges endpoint, which validates everything again server-side.
    function initChallengeBuilder() {
        var form = document.querySelector('[data-gmf-challenge-builder]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
        var modalBody = modal.querySelector('.gmf-modal__body');
        var esc = window.Gamification.escapeHtml;
        var def = JSON.parse(form.getAttribute('data-definition'));
        var points = def.point_label || window.Gamification.pointLabel(2);
        var maxLength = def.description_max || 255;
        function index(list, key) {
            var map = {};
            list.forEach(function (item) { map[item[key]] = item; });
            return map;
        }
        var types = index(def.types, 'value');
        var events = index(def.events, 'code');
        var badges = index(def.badges, 'id');
        var eligibilityOptions = index(def.eligibility, 'value');
        var nav = form.querySelector('.gmf-cb-steps');
        var stepButtons = [].slice.call(form.querySelectorAll('.gmf-cb-step'));
        var panels = [].slice.call(form.querySelectorAll('[data-gmf-cb-panel]'));
        var LAST = panels.length - 1;
        var STEP_NAMES = stepButtons.map(function (b) { return b.querySelector('.gmf-cb-step__label').textContent; });
        var footer = {
            back: modal.querySelector('[data-gmf-cb-back]'),
            next: modal.querySelector('[data-gmf-cb-next]'),
            save: modal.querySelector('[data-gmf-cb-save]'),
        };
        var inputs = {};
        [].forEach.call(form.querySelectorAll('[data-gmf-cb]'), function (el) { inputs[el.getAttribute('data-gmf-cb')] = el; });
        var iconField = form.querySelector('[data-gmf-icon-field]');
        var iconInput = iconField.querySelector('[data-gmf-icon-field-input]');
        var condList = form.querySelector('[data-gmf-cb-conditions]');
        var triggerNotice = form.querySelector('[data-gmf-cb-trigger-notice]');
        var badgeToggle = form.querySelector('[data-gmf-cb-badge-toggle]');
        var badgeDetails = form.querySelector('[data-gmf-cb-badge-details]');
        var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        var state = null;
        var mode = 'create';
        var editingId = null;
        var locked = [];
        var card = document.querySelector('[data-gmf-challenges-card]');
        var addConditionBtn = form.querySelector('[data-gmf-cb-add-condition]');
        var lockedNote = form.querySelector('[data-gmf-cb-locked-note]');
        var current = 0;
        var visited = 0;
        var uid = 0;
        var badgeOpen = false;
        var pristine = '';
        var discardModal = document.getElementById('gmf-modal-challenge-discard');

        // ------------------------------------------------ Formatting
        function number(value) {
            return Number(value).toLocaleString('en-US');
        }

        function whole(value) {
            return /^\d+$/.test(String(value)) ? Number(value) : null;
        }

        // 'YYYY-MM-DD' -> UTC midnight Date (no time-zone drift), or null.
        function parseDate(value) {
            var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
            if (!m) return null;
            var date = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
            return date.getUTCMonth() === +m[2] - 1 ? date : null;
        }

        function shortDate(d) {
            return d.getUTCDate() + ' ' + MONTHS[d.getUTCMonth()] + ' ' + d.getUTCFullYear();
        }

        function longDate(d) {
            return DAYS[d.getUTCDay()] + ', ' + shortDate(d);
        }

        function winnersLabel(n) {
            if (n === null) return 'Not set';
            if (n === 0) return 'Unlimited winners';
            return 'First ' + number(n) + (n === 1 ? ' learner' : ' learners');
        }

        function drawIcons(root) {
            [].forEach.call(root.querySelectorAll('[data-cb-lucide]'), function (el) { setLucideIcon(el, el.getAttribute('data-cb-lucide')); });
        }

        function setTone(el, tone) {
            el.className = el.className.replace(/\s*gmf-pastel-\S+/g, '') + ' gmf-pastel-' + tone;
        }

        // ------------------------------------------------ Conditions
        function triggerFields() {
            var event = events[state.trigger];
            return event ? event.fields : [];
        }

        function unitText(field) {
            if (!field.unit) return '';
            return field.unit === '%' ? '%' : ' ' + field.unit;
        }

        function optionsOf(field) {
            return (def.sources[field.source] || []).map(function (o) { return typeof o === 'object' ? o : { value: o, label: o }; });
        }

        // What a condition value reads as: a course's name rather than its id.
        function valueLabel(field, value) {
            if (field.type !== 'select') return String(value);
            var match = optionsOf(field).filter(function (o) { return String(o.value) === String(value); })[0];
            return match ? match.label : String(value);
        }

        function conditionHelp(c) {
            var field = def.fields[c.field];
            var template = field.help && field.help[c.operator];
            if (template && template.indexOf('{value}') === -1) return template;
            if (c.value === '') return field.type === 'number' ? 'Enter a value for this condition.' : 'Choose a value for this condition.';
            if (template) return template.replace('{value}', c.value.toLowerCase());
            return 'Only count progress when ' + field.noun + ' ' + def.operators[c.operator].phrase + ' ' + valueLabel(field, c.value) + unitText(field) + '.';
        }

        function valueControl(c, id) {
            var field = def.fields[c.field];
            var described = ' aria-describedby="' + id + '-help ' + id + '-error"';
            if (field.type === 'number') {
                var input = '<input type="number" id="' + id + '" data-role="value" value="' + esc(c.value) + '" step="1" inputmode="numeric"' +
                    (field.min !== undefined ? ' min="' + field.min + '"' : '') + (field.max !== undefined ? ' max="' + field.max + '"' : '') + described + '>';
                return field.unit ? '<div class="gmf-input-group">' + input + '<span class="gmf-input-group__suffix">' + esc(field.unit) + '</span></div>' : input;
            }
            var options = optionsOf(field).map(function (o) {
                return '<option value="' + esc(o.value) + '"' + (String(o.value) === c.value ? ' selected' : '') + '>' + esc(o.label) + '</option>';
            }).join('');
            return '<select id="' + id + '" data-role="value"' + described + '><option value="">' + esc(field.placeholder || 'Select…') + '</option>' + options + '</select>';
        }

        function renderConditions() {
            var available = triggerFields();
            condList.innerHTML = state.conditions.map(function (c, i) {
                var id = 'gmf-cb-c' + c.uid;
                var field = def.fields[c.field];
                var fieldOptions = available.map(function (key) {
                    return '<option value="' + esc(key) + '"' + (key === c.field ? ' selected' : '') + '>' + esc(def.fields[key].label) + '</option>';
                }).join('');
                var operatorOptions = field.operators.map(function (op) {
                    return '<option value="' + esc(op) + '"' + (op === c.operator ? ' selected' : '') + '>' + esc(def.operators[op].label) + '</option>';
                }).join('');
                return '<div class="gmf-cb-cond" role="listitem" data-uid="' + c.uid + '">' +
                    '<span class="gmf-cb-cond__num" aria-hidden="true">' + (i + 1) + '.</span>' +
                    '<div class="gmf-cb-cond__body"><div class="gmf-cb-cond__grid">' +
                    '<div class="gmf-field"><label for="' + id + '-field">Field</label><div class="gmf-select-icon">' +
                    '<span class="gmf-select-icon__icon gmf-pastel-' + esc(field.tone) + '" data-cb-lucide="' + esc(field.icon) + '" aria-hidden="true"></span>' +
                    '<select id="' + id + '-field" data-role="field" aria-label="Condition ' + (i + 1) + ' field">' + fieldOptions + '</select></div></div>' +
                    '<div class="gmf-field"><label for="' + id + '-operator">Operator</label><select id="' + id + '-operator" data-role="operator" aria-label="Condition ' + (i + 1) + ' operator">' + operatorOptions + '</select></div>' +
                    '<div class="gmf-field"><label for="' + id + '-value">Value</label>' + valueControl(c, id + '-value') + '</div>' +
                    '<button type="button" class="gmf-cb-cond__remove" data-role="remove" aria-label="Remove condition ' + (i + 1) + '"><span data-cb-lucide="trash-2" aria-hidden="true"></span></button>' +
                    '</div>' +
                    '<small class="gmf-cb-cond__help" id="' + id + '-value-help" data-role="help">' + esc(conditionHelp(c)) + '</small>' +
                    '<p class="gmf-field-error" id="' + id + '-value-error" hidden></p>' +
                    '</div></div>';
            }).join('');
            if (locked.indexOf('conditions') !== -1) {
                [].forEach.call(condList.querySelectorAll('select, input, button'), function (el) { el.disabled = true; });
            }
            drawIcons(condList);
        }

        function conditionFor(el) {
            var row = el.closest('.gmf-cb-cond');
            var id = row ? Number(row.getAttribute('data-uid')) : null;
            return state.conditions.filter(function (c) { return c.uid === id; })[0] || null;
        }

        function addCondition() {
            var available = triggerFields();
            if (!available.length) return;
            var used = state.conditions.map(function (c) { return c.field; });
            var key = available.filter(function (k) { return used.indexOf(k) === -1; })[0] || available[0];
            var c = { uid: ++uid, field: key, operator: def.fields[key].operators[0], value: '' };
            state.conditions.push(c);
            renderConditions();
            render();
            form.querySelector('#gmf-cb-c' + c.uid + '-field').focus();
        }

        // A new trigger keeps the conditions that still apply and says which
        // were removed (e.g. "Completion status" has no meaning for a login).
        function applyTrigger(code) {
            state.trigger = code;
            var available = triggerFields();
            var removed = state.conditions.filter(function (c) { return available.indexOf(c.field) === -1; });
            state.conditions = state.conditions.filter(function (c) { return available.indexOf(c.field) !== -1; });
            triggerNotice.hidden = !removed.length || !events[code];
            if (removed.length && events[code]) {
                var names = removed.map(function (c) { return def.fields[c.field].label; });
                triggerNotice.textContent = (removed.length === 1 ? 'The ' + names[0] + ' condition doesn’t' : removed.length + ' conditions (' + names.join(', ') + ') don’t') +
                    ' apply to ' + events[code].label + ' and ' + (removed.length === 1 ? 'was' : 'were') + ' removed.';
            }
            renderConditions();
        }

        // ------------------------------------------------ Validation
        function stepErrors(step) {
            var errors = [];
            function fail(el, message) { errors.push({ el: el, message: message }); }
            if (step === 0) {
                if (!types[state.type]) fail(inputs.type, 'Select a challenge type.');
                if (!state.title.trim()) fail(inputs.title, 'Enter a challenge title.');
                if (!state.icon) fail(iconInput, 'Choose an icon.');
                else if (window.Gamification.iconPicker && !window.Gamification.iconPicker.isValid(state.icon)) fail(iconInput, 'Choose an icon from the list.');
                if (!state.description.trim()) fail(inputs.description, 'Describe what learners need to do.');
                else if (state.description.length > maxLength) fail(inputs.description, 'Keep the description to ' + maxLength + ' characters or fewer.');
            } else if (step === 1) {
                var t = whole(state.target);
                if (!events[state.trigger]) fail(inputs.trigger, 'Select the event that moves learner progress forward.');
                else if (types[state.type] && types[state.type].triggers.indexOf(state.trigger) === -1) fail(inputs.trigger, 'A Score challenge counts a test: choose Test Completed or Test Passed.');
                if (t === null || t < 1 || t > (def.target_max || 1000)) fail(inputs.target, 'Enter a whole number from 1 to ' + number(def.target_max || 1000) + '.');
            } else if (step === 2) {
                if (state.type === 'score' && !state.conditions.some(function (c) { return c.field === 'score' && ['gte', 'gt', 'equals'].indexOf(c.operator) !== -1 && c.value !== ''; })) {
                    fail(addConditionBtn, 'A Score challenge needs a score condition (Score is at least …).');
                }
                state.conditions.forEach(function (c) {
                    var field = def.fields[c.field];
                    var el = form.querySelector('#gmf-cb-c' + c.uid + '-value');
                    if (c.value === '') {
                        fail(el, (field.type === 'number' ? 'Enter a value' : 'Choose a value') + ', or remove this condition.');
                    } else if (field.type === 'number') {
                        var n = whole(c.value);
                        var min = field.min !== undefined ? field.min : 0;
                        if (n === null || n < min || (field.max !== undefined && n > field.max)) {
                            fail(el, field.max !== undefined ? 'Enter a whole number from ' + min + ' to ' + field.max + '.' : 'Enter a whole number of ' + min + ' or more.');
                        }
                    }
                });
            } else if (step === 3) {
                if (whole(state.xp) === null) fail(inputs.xp, state.xp === '' ? 'Enter the ' + points + ' amount (0 for none).' : 'Enter a whole number of 0 or more.');
                if (state.badge && !badges[state.badge]) fail(inputs.badge, 'Choose a badge from the list.');
                if (whole(state.max_winners) === null) fail(inputs.max_winners, 'Enter 0 for unlimited winners, or the number of winners.');
                else if (state.type === 'first_to_complete' && whole(state.max_winners) === 0) fail(inputs.max_winners, 'A First to Complete challenge needs a number of winners (1 or more).');
            } else if (step === 4) {
                if (!eligibilityOptions[state.eligibility]) fail(inputs.eligibility, 'Select who can participate.');
            } else if (step === 5) {
                var start = parseDate(state.start_date);
                var end = parseDate(state.end_date);
                if (!start) fail(inputs.start_date, 'Choose a start date.');
                if (!end) fail(inputs.end_date, 'Choose an end date.');
                if (start && end && end < start) fail(inputs.end_date, 'The end date must be on or after the start date.');
            }
            return errors;
        }

        function invalidTarget(el) {
            return el === iconInput ? iconField.querySelector('.gmf-icon-field__display') : el;
        }

        function clearError(el) {
            if (!el) return;
            invalidTarget(el).classList.remove('is-invalid');
            invalidTarget(el).removeAttribute('aria-invalid');
            var message = form.querySelector('#' + el.id + '-error');
            if (message) { message.textContent = ''; message.hidden = true; }
        }

        function clearErrors(root) {
            [].forEach.call(root.querySelectorAll('.is-invalid'), function (el) { el.classList.remove('is-invalid'); el.removeAttribute('aria-invalid'); });
            [].forEach.call(root.querySelectorAll('.gmf-field-error'), function (el) { el.textContent = ''; el.hidden = true; });
        }

        function showErrors(errors) {
            errors.forEach(function (error) {
                if (!error.el) return;
                invalidTarget(error.el).classList.add('is-invalid');
                invalidTarget(error.el).setAttribute('aria-invalid', 'true');
                var message = form.querySelector('#' + error.el.id + '-error');
                if (message) { message.textContent = error.message; message.hidden = false; }
            });
            if (errors[0] && errors[0].el) invalidTarget(errors[0].el).focus();
        }

        function incompleteSteps() {
            var steps = [];
            for (var i = 0; i < LAST; i++) {
                var errors = stepErrors(i);
                if (errors.length) steps.push({ step: i, message: errors[0].message });
            }
            return steps;
        }

        // ------------------------------------------------ Navigation
        function show(step, focus) {
            current = step;
            visited = Math.max(visited, step);
            panels.forEach(function (panel, i) { panel.hidden = i !== step; });
            modalBody.scrollTop = 0;
            render();
            var li = stepButtons[step].parentNode;
            if (li.offsetLeft < nav.scrollLeft || li.offsetLeft + li.offsetWidth > nav.scrollLeft + nav.clientWidth) nav.scrollLeft = Math.max(0, li.offsetLeft - 16);
            if (focus) panels[step].focus({ preventScroll: true });
        }

        // Forward moves validate every step on the way (and stop, with inline
        // errors, at the first invalid one); moving back is always allowed.
        function goTo(target) {
            target = Math.max(0, Math.min(LAST, target));
            if (target === current) return;
            if (target > current) {
                for (var i = current; i < target; i++) {
                    var errors = stepErrors(i);
                    if (errors.length) {
                        if (i !== current) show(i, false);
                        showErrors(errors);
                        return;
                    }
                }
            }
            show(target, true);
        }

        // ------------------------------------------------ Render
        function dl(pairs) {
            return pairs.map(function (pair) { return '<div><dt>' + esc(pair[0]) + '</dt><dd>' + pair[1] + '</dd></div>'; }).join('');
        }

        function orMissing(value) {
            return value ? esc(value) : '<span class="gmf-cb-unset">Not set</span>';
        }

        function statusFor(start, end) {
            var today = parseDate(def.today);
            if (start && today < start) return 'Scheduled';
            if (end && today > end) return 'Completed';
            return 'Active';
        }

        function render() {
            var type = types[state.type];
            var event = events[state.trigger];
            var badge = badges[state.badge];
            var eligibility = eligibilityOptions[state.eligibility];
            var xp = whole(state.xp);
            var winners = whole(state.max_winners);
            var start = parseDate(state.start_date);
            var end = parseDate(state.end_date);
            var datesBackwards = !!(start && end && end < start);
            var days = start && end && !datesBackwards ? Math.max(1, Math.round((end - start) / 86400000)) : null;
            var status = statusFor(start, end);
            var saveLabel = mode === 'edit' ? 'Save Changes' : 'Create Challenge';
            var target = whole(state.target);
            var unit = state.type === 'streak' ? 'days' : (event ? event.units : '');

            var texts = {
                'target-label': type ? type.target_label : 'Required count',
                'target-unit': unit,
                'target-help': state.type === 'streak'
                    ? 'Consecutive days (server time) with at least one ' + (event ? event.label : 'qualifying') + ' event.'
                    : 'How many different ' + (unit || 'items') + ' a learner needs; repeating the same one counts once.',
                'type': type ? type.label : 'Challenge type',
                'type-help': type ? type.help : 'Select how learners win this challenge.',
                'title': state.title.trim() || 'Challenge title',
                'description': state.description.trim() || 'The challenge description will appear here.',
                'description-count': state.description.length + ' / ' + maxLength,
                'xp-plus': '+' + number(xp || 0) + ' ' + points,
                'xp': number(xp || 0) + ' ' + points,
                'starts': start ? 'Starts ' + shortDate(start) : 'Start date not set',
                'trigger-label': event ? event.label : 'No trigger selected',
                'trigger-summary': event ? event.summary : 'Choose the LMS event that moves learner progress forward.',
                'trigger-step': event ? event.step : 'A learner performs the selected activity.',
                'trigger-action': event ? event.action : 'Select a trigger event',
                'badge': badge ? badge.name : 'No badge',
                'badge-or-none': badge ? badge.name : 'No badge',
                'badge-description': badge ? badge.description : '',
                'badge-meta': badge ? badge.category + ' · ' + badge.rarity : '',
                'winners': winnersLabel(winners),
                'eligibility': eligibility ? eligibility.label : 'Not selected',
                'eligibility-help': eligibility ? eligibility.help : 'Choose who can take part.',
                'eligibility-open': eligibility ? (eligibility.value === 'all' ? 'Open to all learners' : eligibility.label) : 'Eligibility not set',
                'opt-in-long': state.opt_in ? 'Yes — learners must opt in.' : 'No — learners participate automatically.',
                'opt-in-short': state.opt_in ? 'Opt-in required' : 'Automatic participation',
                'start-long': start ? longDate(start) : 'Not set',
                'end-long': end ? longDate(end) : 'Not set',
                'duration': days ? days + (days === 1 ? ' day' : ' days') : '—',
                'duration-title': days ? days + '-day challenge' : (datesBackwards ? 'Check the dates' : 'Choose the challenge dates'),
                'duration-range': days ? 'Runs from ' + shortDate(start) + ' to ' + shortDate(end) + '.' : (datesBackwards ? 'The end date must be on or after the start date.' : 'Pick a start and end date to see how long the challenge runs.'),
                'date-range': start && end ? shortDate(start) + ' – ' + shortDate(end) : 'Dates not set',
                'ready-action': 'Click “' + saveLabel + '” to ' + (mode === 'edit' ? 'update it.' : 'publish it.'),
                'review-intro': 'Review your challenge configuration before ' + (mode === 'edit' ? 'saving it' : 'creating it') + '. You can go back to any step to make changes.',
            };
            [].forEach.call(form.querySelectorAll('[data-gmf-cb-p]'), function (el) {
                var text = texts[el.getAttribute('data-gmf-cb-p')];
                if (text !== undefined && el.textContent !== text) el.textContent = text;
            });

            var icons = {
                'type': type ? type.icon : 'list',
                'challenge': state.icon,
                'trigger': event ? event.icon : 'zap',
                'badge': badge ? badge.icon : 'award',
                'badge-select': badge ? badge.icon : 'award',
                'eligibility': eligibility ? eligibility.icon : 'users',
            };
            [].forEach.call(form.querySelectorAll('[data-gmf-cb-icon]'), function (el) {
                var key = el.getAttribute('data-gmf-cb-icon');
                setLucideIcon(el, icons[key]);
                if (key === 'badge' || key === 'badge-select') setTone(el, badge ? badge.tone : 'slate');
            });

            // Steps: current / completed (passed and still valid) / upcoming.
            stepButtons.forEach(function (button, i) {
                var isCurrent = i === current;
                var done = !isCurrent && i < LAST && i < visited && stepErrors(i).length === 0;
                button.classList.toggle('is-current', isCurrent);
                button.classList.toggle('is-done', done);
                button.disabled = i > visited;
                if (isCurrent) button.setAttribute('aria-current', 'step');
                else button.removeAttribute('aria-current');
                var num = button.querySelector('[data-gmf-cb-step-num]');
                if (done) setLucideIcon(num, 'check');
                else if (num.getAttribute('data-icon-name') !== String(i + 1)) { num.setAttribute('data-icon-name', String(i + 1)); num.textContent = String(i + 1); }
                button.querySelector('[data-gmf-cb-step-state]').textContent = isCurrent ? ' (current step)' : done ? ' (completed)' : '';
            });

            footer.back.hidden = current === 0;
            footer.next.hidden = current === LAST;
            footer.save.hidden = current !== LAST;
            footer.save.textContent = saveLabel;

            // Details / rewards extras
            form.querySelector('[data-gmf-cb-duration]').classList.toggle('is-invalid', datesBackwards);
            badgeToggle.hidden = !badge;
            if (!badge) badgeOpen = false;
            badgeDetails.hidden = !badgeOpen;
            badgeToggle.setAttribute('aria-expanded', badgeOpen ? 'true' : 'false');
            badgeToggle.querySelector('span').textContent = badgeOpen ? 'Hide badge details' : 'View badge details';

            // Conditions
            form.querySelector('[data-gmf-cb-conditions-empty]').hidden = state.conditions.length > 0;
            addConditionBtn.disabled = !triggerFields().length || locked.indexOf('conditions') !== -1;
            var preview = form.querySelector('[data-gmf-cb-cond-preview]');
            preview.innerHTML = state.conditions.length ? state.conditions.map(function (c) {
                var field = def.fields[c.field];
                return '<div class="gmf-cb-cond-card"><span class="gmf-cb-cond-card__icon gmf-pastel-' + esc(field.tone) + '" data-cb-lucide="' + esc(field.icon) + '" aria-hidden="true"></span>' +
                    '<div><span>' + esc(field.label + ' ' + def.operators[c.operator].label) + '</span><strong>' + (c.value !== '' ? esc(valueLabel(field, c.value) + unitText(field)) : '<span class="gmf-cb-unset">No value yet</span>') + '</strong></div></div>';
            }).join('<span class="gmf-cb-and">AND</span>') : '<p class="gmf-cb-cond-preview__empty">No conditions &mdash; every <strong>' + esc(texts['trigger-label']) + '</strong> event counts towards this challenge.</p>';
            drawIcons(preview);

            // Review
            var statusChip = '<span class="gmf-chip gmf-chip--dot gmf-chip--status-' + status.toLowerCase() + '">' + status + '</span>';
            var summaries = {
                details: [['Name', orMissing(state.title.trim())], ['Description', orMissing(state.description.trim())], ['Challenge type', orMissing(type && type.label)], ['Participation', 'Individual challenge'], ['Status', statusChip]],
                trigger: [['Trigger event', orMissing(event && event.label)], [type ? type.target_label : 'Target', target === null ? orMissing('') : esc(number(target) + ' ' + unit)]],
                conditions: state.conditions.length ? state.conditions.map(function (c) {
                    var field = def.fields[c.field];
                    return [field.label, esc(def.operators[c.operator].label) + ' ' + (c.value !== '' ? esc(valueLabel(field, c.value) + unitText(field)) : '<span class="gmf-cb-unset">Not set</span>')];
                }) : [['Conditions', 'None &mdash; qualifies on the trigger alone']],
                rewards: [[points + ' reward', xp === null ? orMissing('') : esc(number(xp) + ' ' + points)], ['Badge', badge ? esc(badge.name) : 'None'], ['Maximum winners', winners === null ? orMissing('') : winners === 0 ? 'Unlimited' : esc(number(winners))]],
                eligibility: [['Who can participate', orMissing(eligibility && eligibility.label)], ['Require opt-in', state.opt_in ? 'Yes' : 'No']],
                schedule: [['Start date', start ? esc(shortDate(start)) + ', 12:00 AM (server time)' : orMissing('')], ['End date', end ? esc(shortDate(end)) + ', 11:59 PM (server time)' : orMissing('')], ['Duration', days ? esc(texts.duration) : orMissing('')]],
            };
            Object.keys(summaries).forEach(function (key) {
                form.querySelector('[data-gmf-cb-summary="' + key + '"]').innerHTML = dl(summaries[key]);
            });
            var chip = form.querySelector('[data-gmf-cb-status-chip]');
            chip.className = 'gmf-chip gmf-chip--dot gmf-chip--status-' + status.toLowerCase();
            chip.textContent = status;
            form.querySelector('[data-gmf-cb-badge-fact]').hidden = !badge;
            form.querySelector('[data-gmf-cb-join]').hidden = !state.opt_in;
            form.querySelector('[data-gmf-cb-auto]').hidden = !!state.opt_in;
            var missing = incompleteSteps();
            form.querySelector('[data-gmf-cb-ready]').hidden = missing.length > 0;
            form.querySelector('[data-gmf-cb-not-ready]').hidden = missing.length === 0;
            form.querySelector('[data-gmf-cb-missing]').innerHTML = missing.map(function (m) {
                return '<li><button type="button" class="gmf-cb-link" data-gmf-cb-goto="' + m.step + '">' + esc(STEP_NAMES[m.step]) + '</button> &mdash; ' + esc(m.message) + '</li>';
            }).join('');
            footer.save.disabled = missing.length > 0;
        }

        // ------------------------------------------------ Load
        function load(config, nextMode, complete) {
            var c = Object.assign({}, def.defaults, config);
            mode = nextMode;
            state = {
                type: c.type, title: c.title, icon: c.icon, description: c.description,
                trigger: c.trigger, target: String(c.target),
                conditions: (c.conditions || []).map(function (cond) { return { uid: ++uid, field: cond.field, operator: cond.operator, value: String(cond.value) }; }),
                xp: String(c.xp), badge: c.badge ? String(c.badge) : '', gift: c.gift ? String(c.gift) : '', gift_instructions: c.gift_instructions || '', max_winners: String(c.max_winners),
                eligibility: c.eligibility, opt_in: !!c.opt_in,
                start_date: c.start_date, end_date: c.end_date,
            };
            ['type', 'title', 'description', 'trigger', 'target', 'xp', 'badge', 'gift', 'gift_instructions', 'max_winners', 'eligibility', 'start_date', 'end_date'].forEach(function (key) {
                if (inputs[key]) inputs[key].value = state[key];
            });
            inputs.opt_in.checked = state.opt_in;
            // Edit / Duplicate carry the server's id and, once learners take part, the fields it locks.
            editingId = nextMode === 'edit' && c.id ? c.id : null;
            locked = nextMode === 'edit' ? (c.locked || []) : [];
            ['type', 'trigger', 'target', 'xp', 'badge', 'gift', 'max_winners', 'eligibility', 'start_date', 'opt_in'].forEach(function (key) {
                if (inputs[key]) inputs[key].disabled = locked.indexOf(key) !== -1;
            });
            lockedNote.hidden = locked.length === 0;
            if (window.Gamification.iconPicker) window.Gamification.iconPicker.setFieldValue(iconField, state.icon);
            syncIconField(iconField);
            clearErrors(form);
            triggerNotice.hidden = true;
            badgeOpen = false;
            visited = complete ? LAST : 0;
            renderConditions();
            show(0, false);
            pristine = snapshot();
        }

        // ------------------------------------------------ Unsaved changes
        // The builder is static (backdrop and Escape don't close it). X and
        // Cancel ask before discarding once anything differs from what was
        // loaded, in Create and Edit alike.
        function snapshot() {
            return JSON.stringify(Object.assign({}, state, {
                conditions: state.conditions.map(function (c) { return [c.field, c.operator, c.value]; }),
            }));
        }

        function isDirty() {
            return snapshot() !== pristine;
        }

        modal.addEventListener('gmf:modal-close-request', function (event) {
            if (!isDirty() || !discardModal) return;
            event.preventDefault();
            window.Gamification.openModal(discardModal.id);
        });

        if (discardModal) {
            discardModal.querySelector('[data-gmf-cb-discard]').addEventListener('click', function () {
                window.Gamification.closeModal(discardModal);
                window.Gamification.closeModal(modal);
                load({}, 'create', false);
            });
        }

        // Capture phase: fill the builder before the shared modal handler opens it.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal="' + modal.id + '"]');
            if (!opener) return;
            var row = opener.closest('[data-gmf-challenge-row]');
            if (!row) {
                load({}, 'create', false);
                return;
            }
            var config = JSON.parse(row.getAttribute('data-gmf-challenge-config'));
            if (opener.getAttribute('data-gmf-challenge-action') === 'duplicate') {
                load(Object.assign({}, config, { id: null, title: config.title + ' (Copy)' }), 'create', true);
            } else {
                load(config, 'edit', true);
            }
        }, true);

        // ------------------------------------------------ Events
        function onInput(event) {
            var el = event.target;
            if (el.closest('[data-gmf-cb-conditions]')) {
                var c = conditionFor(el);
                if (!c) return;
                var role = el.getAttribute('data-role');
                if (role === 'field') {
                    if (el.value === c.field) return;
                    c.field = el.value;
                    c.operator = def.fields[c.field].operators[0];
                    c.value = '';
                    renderConditions();
                    form.querySelector('#gmf-cb-c' + c.uid + '-field').focus();
                } else if (role === 'operator' || role === 'value') {
                    c[role] = el.value;
                    if (role === 'value') clearError(el);
                    el.closest('.gmf-cb-cond').querySelector('[data-role="help"]').textContent = conditionHelp(c);
                }
                render();
                return;
            }
            var key = el === iconInput ? 'icon' : el.getAttribute('data-gmf-cb');
            if (!key) return;
            var value = el.type === 'checkbox' ? el.checked : el.value;
            if (key === 'trigger') {
                if (value !== state.trigger) applyTrigger(value);
            } else {
                state[key] = value;
            }
            clearError(el);
            if (key === 'start_date' || key === 'end_date') { clearError(inputs.start_date); clearError(inputs.end_date); }
            render();
        }
        form.addEventListener('input', onInput);
        form.addEventListener('change', onInput);
        // The chosen catalogue gift's picture and name, so the admin sees what winners receive.
        var giftSelect = inputs.gift;
        var giftPreview = form.querySelector('[data-gmf-cb-gift-preview]');
        function showGift() {
            if (!giftSelect || !giftPreview) return;
            var option = giftSelect.options[giftSelect.selectedIndex];
            giftPreview.hidden = !giftSelect.value;
            if (!giftSelect.value) return;
            var img = giftPreview.querySelector('img');
            var src = option.getAttribute('data-image');
            img.hidden = !src;
            if (src) img.src = src;
            giftPreview.querySelector('[data-gmf-cb-gift-name]').textContent = option.textContent;
        }
        if (giftSelect) {
            giftSelect.addEventListener('change', showGift);
            modal.addEventListener('gmf:modal-opened', showGift);
            window.setTimeout(showGift, 0);
        }
        form.addEventListener('submit', function (event) { event.preventDefault(); });

        form.addEventListener('click', function (event) {
            var goto = event.target.closest('[data-gmf-cb-goto]');
            if (goto) {
                goTo(Number(goto.getAttribute('data-gmf-cb-goto')));
                return;
            }
            if (event.target.closest('[data-gmf-cb-add-condition]')) {
                addCondition();
                return;
            }
            if (event.target.closest('[data-gmf-cb-badge-toggle]')) {
                badgeOpen = !badgeOpen;
                render();
                return;
            }
            var remove = event.target.closest('[data-role="remove"]');
            if (remove) {
                var c = conditionFor(remove);
                var at = state.conditions.indexOf(c);
                state.conditions.splice(at, 1);
                renderConditions();
                render();
                var next = state.conditions[Math.min(at, state.conditions.length - 1)];
                (next ? form.querySelector('#gmf-cb-c' + next.uid + '-field') : form.querySelector('[data-gmf-cb-add-condition]')).focus();
            }
        });

        footer.back.addEventListener('click', function () { goTo(current - 1); });
        footer.next.addEventListener('click', function () { goTo(current + 1); });
        footer.save.addEventListener('click', function () {
            var missing = incompleteSteps();
            if (missing.length) {
                show(missing[0].step, false);
                showErrors(stepErrors(missing[0].step));
                return;
            }
            save();
        });

        // Field the server named -> its input and wizard step.
        var FIELD_STEPS = { type: 0, title: 0, icon: 0, description: 0, trigger: 1, target: 1, conditions: 2, xp: 3, badge: 3, gift: 3, gift_instructions: 3, max_winners: 3, eligibility: 4, opt_in: 4, start_date: 5, end_date: 5 };
        function fieldElement(key) {
            if (key === 'icon') return iconInput;
            if (key === 'conditions') return addConditionBtn;
            return inputs[key] || null;
        }

        function save() {
            footer.save.disabled = true;
            catalogPost(card, {
                op: 'save', id: editingId || '', type: state.type, title: state.title.trim(), icon: state.icon, description: state.description.trim(),
                trigger: state.trigger, target: state.target,
                conditions: JSON.stringify(state.conditions.map(function (c) { return { field: c.field, operator: c.operator, value: c.value }; })),
                xp: state.xp, badge: state.badge, gift: state.gift, gift_instructions: state.gift_instructions, max_winners: state.max_winners, eligibility: state.eligibility, opt_in: state.opt_in,
                start_date: state.start_date, end_date: state.end_date
            }).then(function (result) {
                footer.save.disabled = false;
                var body = result.body || {};
                if (body.ok) {
                    pristine = snapshot();
                    window.Gamification.closeModal(modal);
                    document.dispatchEvent(new CustomEvent('gmf:challenges-updated', { detail: body }));
                    window.Gamification.toast({ type: 'success', title: body.message });
                    return;
                }
                var fields = body.fields || {};
                var keys = Object.keys(fields).filter(function (k) { return FIELD_STEPS[k] !== undefined; });
                if (keys.length) {
                    keys.sort(function (a, b) { return FIELD_STEPS[a] - FIELD_STEPS[b]; });
                    show(FIELD_STEPS[keys[0]], false);
                    showErrors(keys.filter(function (k) { return FIELD_STEPS[k] === FIELD_STEPS[keys[0]]; }).map(function (k) { return { el: fieldElement(k), message: fields[k] }; }));
                }
                catalogFailed(result, mode === 'edit' ? 'Challenge not saved' : 'Challenge not created');
            });
        }

        load({}, 'create', false);
    }

    // ----------------------------------------------------- Rewards (admin)
    // Rewards page: the create / edit form (type-specific fields, character counters, the image upload with a
    // preview and a client-side pre-check; the server validates the real file again) and the catalogue
    // (search, filters, paging, the row menu). No data is changed here: every action is an ordinary form POST.
    function initRewardsAdmin() {
        // Confirm prompts live on the forms themselves (delegated, so rows that are swapped in later keep working).
        document.addEventListener('submit', function (event) {
            var f = event.target.closest && event.target.closest('form[data-gmf-confirm]');
            if (f && !window.confirm(f.getAttribute('data-gmf-confirm'))) event.preventDefault();
        });
        initRewardModal();
        initRewardCatalogue();
        initRewardMenus();
        initRedemptionFilters();
    }

    // Row menus (details/summary): one open at a time, fixed-positioned so a scrolling table can't clip them,
    // closed by a click elsewhere, Escape, scrolling or resizing. Delegated, so a refreshed catalogue keeps working.
    function initRewardMenus() {
        function openMenus() { return [].slice.call(document.querySelectorAll('[data-gmf-rw-menu][open]')); }
        document.addEventListener('toggle', function (event) {
            var m = event.target;
            if (!m.matches || !m.matches('[data-gmf-rw-menu]') || !m.open) return;
            openMenus().forEach(function (o) { if (o !== m) o.open = false; });
            var rect = m.querySelector('summary').getBoundingClientRect();
            var list = m.querySelector('.gmf-rw-menu__list');
            list.style.top = Math.round(rect.bottom + 4) + 'px';
            list.style.right = Math.round(window.innerWidth - rect.right) + 'px';
        }, true);
        document.addEventListener('click', function (event) {
            openMenus().forEach(function (m) { if (!m.contains(event.target)) m.open = false; });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') openMenus().forEach(function (m) { m.open = false; });
        });
        ['scroll', 'resize'].forEach(function (name) {
            window.addEventListener(name, function () { openMenus().forEach(function (m) { m.open = false; }); }, true);
        });
    }

    // Redemptions page filters are plain GET forms: changing a select, a date or the search box (Enter or
    // leaving the field) submits it; the results always come from the database.
    function initRedemptionFilters() {
        document.querySelectorAll('form[data-gmf-rw-autosubmit]').forEach(function (form) {
            form.querySelectorAll('select, input[type="date"], input[type="search"]').forEach(function (el) {
                el.addEventListener('change', function () { form.submit(); });
            });
        });
    }

    // Create / edit reward dialog. The same form serves both: "Add reward" loads it blank, "Edit" fills it from the row.
    // It posts with fetch (X-Gmf-Ajax) so a validation error keeps the dialog, the typed values and the chosen file;
    // on success it closes, shows a toast and swaps in the refreshed catalogue. Unsaved changes are never discarded
    // silently (close button, Cancel, Escape and a click outside all ask first). Without JavaScript the form is a
    // normal POST and the server re-renders the dialog open with the errors.
    function initRewardModal() {
        var dialog = document.querySelector('[data-gmf-rw-modal]');
        var form = dialog && dialog.querySelector('[data-gmf-reward-form]');
        if (!form) return;
        var title = dialog.querySelector('[data-gmf-rw-modal-title]');
        var submit = dialog.querySelector('[data-gmf-rw-submit]');
        var foot = dialog.querySelector('[data-gmf-rw-modal-foot]');
        var discard = dialog.querySelector('[data-gmf-rw-discard]');
        var topError = dialog.querySelector('[data-gmf-rw-modal-error]');
        var type = form.querySelector('[data-gmf-reward-type]');
        var courseBox = form.querySelector('[data-gmf-reward-course]');
        var autoBox = form.querySelector('[data-gmf-reward-auto]');
        var only = form.querySelector('[data-gmf-reward-challenge-only]');
        var cost = form.querySelector('[data-gmf-reward-cost]');
        var file = form.querySelector('[data-gmf-reward-file]');
        var box = form.querySelector('[data-gmf-reward-preview-box]');
        var preview = form.querySelector('[data-gmf-reward-preview]');
        var clear = form.querySelector('[data-gmf-reward-clear]');
        var drop = form.querySelector('[data-gmf-reward-drop]');
        var fileError = form.querySelector('[data-gmf-reward-file-error]');
        var remove = form.querySelector('[data-gmf-reward-remove]');
        var maxBytes = parseInt(form.getAttribute('data-max-bytes'), 10) || 3145728;
        var original = preview.getAttribute('src') || '';
        var objectUrl = null;
        var baseline = '';
        var busy = false;

        function snapshot() {
            var parts = [];
            new FormData(form).forEach(function (v, k) {
                if (k === 'authentic_request') return;
                parts.push([k, v instanceof File ? v.name + ':' + v.size : v]);
            });
            return JSON.stringify(parts);
        }
        function dirty() { return snapshot() !== baseline; }
        function sync() {
            var course = type.value === 'course';
            courseBox.hidden = !course;
            autoBox.hidden = !course;
            cost.disabled = only.checked;
            if (only.checked) cost.value = '';
        }
        function counters() {
            form.querySelectorAll('[data-gmf-rw-count]').forEach(function (f) {
                document.getElementById(f.getAttribute('data-gmf-rw-count')).textContent = f.value.length + '/' + f.getAttribute('maxlength');
            });
        }
        function show(src) {
            preview.src = src || '';
            preview.hidden = !src;
            box.hidden = !src;
        }
        function release() { if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; } }
        function clearErrors() {
            form.querySelectorAll('[data-gmf-rw-err]').forEach(function (e) { e.remove(); });
            fileError.hidden = true;
            topError.hidden = true;
        }
        function fieldError(name, message) {
            if (name === 'image') { fileError.textContent = message; fileError.hidden = false; return; }
            var input = form.querySelector('[name="' + name + '"]');
            if (!input) return false;
            var p = document.createElement('p');
            p.className = 'gmf-field-error';
            p.setAttribute('data-gmf-rw-err', '');
            p.setAttribute('role', 'alert');
            p.textContent = message;
            (input.closest('.gmf-field') || input.parentNode).appendChild(p);
            return true;
        }
        function setBusy(on) {
            busy = on;
            submit.disabled = on;
            submit.dataset.label = submit.dataset.label || submit.textContent;
            submit.textContent = on ? 'Saving...' : submit.dataset.label;
        }
        function setMode(cfg) {
            var edit = !!cfg;
            title.textContent = edit ? 'Edit reward' : 'Create a reward';
            submit.textContent = submit.dataset.label = edit ? 'Save changes' : 'Create reward';
            var id = form.querySelector('input[name="id"]');
            if (edit) {
                if (!id) { id = document.createElement('input'); id.type = 'hidden'; id.name = 'id'; form.insertBefore(id, form.firstChild); }
                id.value = cfg.id;
            } else if (id) { id.remove(); }
        }
        function load(cfg) {
            clearErrors();
            release();
            var set = function (name, value) { var el = form.querySelector('[name="' + name + '"]'); if (el) el.value = value; };
            // Explicit values (not form.reset()): a server-rendered edit dialog must not leak into "Add reward".
            ['name', 'description', 'reward_type', 'points_cost', 'course_id', 'stock_remaining', 'max_per_learner', 'min_level', 'available_from', 'available_until', 'instructions'].forEach(function (k) {
                set(k, cfg && cfg[k] !== undefined ? cfg[k] : (k === 'reward_type' ? 'physical' : ''));
            });
            only.checked = !!(cfg && cfg.challenge_only);
            form.querySelector('[name="active"]').checked = cfg ? !!cfg.active : true;
            form.querySelector('[name="auto_approve"]').checked = !!(cfg && cfg.auto_approve);
            original = cfg ? (cfg.image_url || '') : '';
            remove.checked = false;
            file.value = '';
            show(original);
            setMode(cfg);
            sync();
            counters();
            setBusy(false);
            baseline = snapshot();
        }
        function openDialog(cfg) {
            load(cfg);
            discard.hidden = true;
            foot.hidden = false;
            if (!dialog.open) dialog.showModal();
            window.Gamification.refreshIcons();
            var first = form.querySelector('#gmf-rw-name');
            if (first) first.focus();
        }
        function closeDialog() {
            discard.hidden = true;
            foot.hidden = false;
            if (dialog.open) dialog.close();
        }
        function requestClose() {
            if (busy) return;
            if (!dirty()) { closeDialog(); return; }
            foot.hidden = true;
            discard.hidden = false;
        }

        // ---- type-specific fields, counters, image
        type.addEventListener('change', sync);
        only.addEventListener('change', sync);
        form.querySelectorAll('[data-gmf-rw-count]').forEach(function (f) { f.addEventListener('input', counters); });
        form.addEventListener('input', function (event) {
            var field = event.target.closest('.gmf-field');
            if (field) field.querySelectorAll('[data-gmf-rw-err]').forEach(function (e) { e.remove(); });
        });
        file.addEventListener('change', function () {
            fileError.hidden = true;
            release();
            var f = file.files && file.files[0];
            if (!f) { show(remove.checked ? '' : original); return; }
            var problem = null;
            if (['image/png', 'image/jpeg', 'image/webp'].indexOf(f.type) === -1) problem = 'Choose a PNG, JPEG or WebP image.';
            else if (f.size > maxBytes) problem = 'That image is larger than ' + Math.round(maxBytes / 1048576) + ' MB.';
            if (problem) { file.value = ''; fieldError('image', problem); show(remove.checked ? '' : original); return; }
            remove.checked = false;
            objectUrl = URL.createObjectURL(f);
            show(objectUrl);
        });
        clear.addEventListener('click', function () {
            fileError.hidden = true;
            if (file.files && file.files.length) { file.value = ''; release(); show(remove.checked ? '' : original); }
            else if (original) { remove.checked = true; show(''); }
        });
        ['dragenter', 'dragover'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
        ['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
        drop.addEventListener('drop', function (event) {
            if (event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files.length) {
                file.files = event.dataTransfer.files;
                file.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        // ---- opening and closing
        document.addEventListener('click', function (event) {
            var add = event.target.closest('[data-gmf-rw-open="create"]');
            if (add) { event.preventDefault(); openDialog(null); return; }
            var edit = event.target.closest('[data-gmf-rw-edit]');
            if (edit) {
                var row = edit.closest('[data-gmf-rw-row]');
                if (row) { event.preventDefault(); openDialog(JSON.parse(row.getAttribute('data-gmf-rw-config'))); }
            }
        });
        dialog.querySelector('[data-gmf-rw-modal-close]').addEventListener('click', requestClose);
        dialog.querySelector('[data-gmf-rw-modal-cancel]').addEventListener('click', requestClose);
        dialog.querySelector('[data-gmf-rw-keep]').addEventListener('click', function () { discard.hidden = true; foot.hidden = false; });
        dialog.querySelector('[data-gmf-rw-discard-yes]').addEventListener('click', closeDialog);
        dialog.addEventListener('cancel', function (event) { event.preventDefault(); requestClose(); });
        dialog.addEventListener('mousedown', function (event) { if (event.target === dialog) requestClose(); });

        // ---- saving
        form.addEventListener('submit', function (event) {
            if (!window.fetch || !window.FormData) return; // plain POST fallback
            event.preventDefault();
            if (busy) return;
            clearErrors();
            setBusy(true);
            window.fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Gmf-Ajax': '1', 'Accept': 'application/json' } })
                .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'The server could not save this reward. Please try again.' }; }); })
                .then(function (result) {
                    if (result && result.ok) {
                        baseline = snapshot();
                        closeDialog();
                        window.Gamification.toast({ type: 'success', title: result.message || 'Reward saved' });
                        return refreshCatalogue();
                    }
                    setBusy(false);
                    var placed = false;
                    Object.keys((result && result.fields) || {}).forEach(function (k) { if (fieldError(k, result.fields[k]) !== false) placed = true; });
                    topError.textContent = (result && (result.error || result.message)) || 'Your change could not be saved.';
                    topError.hidden = false;
                    var first = form.querySelector('[data-gmf-rw-err]') || topError;
                    if (first.scrollIntoView) first.scrollIntoView({ block: 'center' });
                })
                .catch(function () {
                    setBusy(false);
                    topError.textContent = 'The server could not be reached. Check your connection and try again.';
                    topError.hidden = false;
                });
        });

        // Refreshes the catalogue in place (the page is server-rendered, so the fresh page's catalogue card is swapped in).
        function refreshCatalogue() {
            var url = window.location.pathname + window.location.search.replace(/&edit=\d+/, '');
            return window.fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var fresh = doc.querySelector('[data-gmf-rw-catalogue]');
                var current = document.querySelector('[data-gmf-rw-catalogue]');
                if (!fresh || !current) { window.location.reload(); return; }
                current.replaceWith(fresh);
                window.Gamification.refreshIcons();
                initRewardCatalogue();
            }).catch(function () { window.location.reload(); });
        }

        // A server-rendered dialog (validation error without JavaScript, or ?edit=ID) opens with its values in place.
        if (dialog.hasAttribute('data-open')) {
            sync();
            counters();
            baseline = '';
            dialog.showModal();
        } else { baseline = snapshot(); }
    }

    function initRewardCatalogue() {
        var card = document.querySelector('[data-gmf-rw-catalogue]');
        var table = card && card.querySelector('[data-gmf-rw-table]');
        if (!table) return;
        var rows = [].slice.call(table.tBodies[0].querySelectorAll('[data-gmf-rw-row]'));
        var search = card.querySelector('[data-gmf-rw-search]');
        var filters = [].slice.call(card.querySelectorAll('[data-gmf-rw-filter]'));
        var perPageSelect = card.querySelector('[data-gmf-rw-perpage]');
        var pager = card.querySelector('[data-gmf-rw-pager]');
        var label = card.querySelector('[data-gmf-rw-count-label]');
        var empty = card.querySelector('[data-gmf-rw-empty]');
        var wrap = card.querySelector('.gmf-rw-table-wrap');
        var page = 1;

        function matches() {
            var q = search.value.trim().toLowerCase();
            return rows.filter(function (row) {
                if (q && row.getAttribute('data-search').indexOf(q) === -1) return false;
                return filters.every(function (f) { return !f.value || row.getAttribute('data-' + f.getAttribute('data-gmf-rw-filter')) === f.value; });
            });
        }
        function render() {
            var hit = matches();
            var per = parseInt(perPageSelect.value, 10) || 10;
            var pages = Math.max(1, Math.ceil(hit.length / per));
            page = Math.min(page, pages);
            var from = (page - 1) * per;
            rows.forEach(function (row) { row.hidden = true; });
            hit.slice(from, from + per).forEach(function (row) { row.hidden = false; });
            wrap.hidden = hit.length === 0;
            empty.hidden = hit.length !== 0;
            label.textContent = hit.length ? (from + 1) + '\u2013' + Math.min(hit.length, from + per) + ' of ' + hit.length : '0 of ' + rows.length;
            pager.hidden = pages <= 1;
            if (pages > 1) renderPager(pager, page, pages);
        }
        search.addEventListener('input', function () { page = 1; render(); });
        filters.forEach(function (f) { f.addEventListener('change', function () { page = 1; render(); }); });
        perPageSelect.addEventListener('change', function () { page = 1; render(); });
        pager.addEventListener('click', function (event) {
            var button = event.target.closest('button[data-page]');
            if (!button || button.disabled) return;
            page = parseInt(button.getAttribute('data-page'), 10);
            render();
        });
        render();
    }

    // ----------------------------------------------------- Leaderboards (admin)
    // Leaderboards (M7). The configuration panel holds the tenant's real
    // leaderboard settings: its switches preview their effect on the table
    // ("Anonymize" swaps names
    // for initials, "Leaderboards enabled" shows a note when off) and Save
    // stores them (POST op=config, CSRF-checked server-side). The standings
    // are searched and paged on the server (GET links). Export is still a
    // demo action (server-side standings export is a later milestone).
    function initLeaderboardAdmin() {
        var table = document.querySelector('[data-gmf-lb-table]');
        if (!table) return;
        var config = document.querySelector('[data-gmf-lb-config]');
        var card = config.closest('[data-gmf-catalog-endpoint]');
        var note = document.querySelector('[data-gmf-lb-disabled-note]');
        var exportBtn = document.querySelector('[data-gmf-lb-export]');
        var saveBtn = config.querySelector('[data-gmf-lb-save]');
        var rowMenu = getRowMenu();

        function applyConfig() {
            table.classList.toggle('is-anonymized', config.querySelector('[data-gmf-lb="anonymize"]').checked);
            note.hidden = config.querySelector('[data-gmf-lb="enabled"]').checked;
        }

        config.addEventListener('change', applyConfig);
        config.addEventListener('submit', function (event) { event.preventDefault(); });
        saveBtn.addEventListener('click', function () {
            saveBtn.disabled = true;
            catalogPost(card, {
                op: 'config',
                enabled: config.querySelector('[data-gmf-lb="enabled"]').checked,
                anonymize: config.querySelector('[data-gmf-lb="anonymize"]').checked,
                period: config.querySelector('[name="period"]').value
            }).then(function (result) {
                saveBtn.disabled = false;
                if (result.status === 200 && result.body.ok) {
                    window.Gamification.toast({ type: 'success', title: result.body.message || 'Leaderboard configuration saved' });
                    return;
                }
                catalogFailed(result, 'Configuration not saved');
            });
        });

        exportBtn.parentElement.addEventListener('click', function (event) {
            if (event.target.closest('[data-gmf-lb-export]')) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(exportBtn);
                return;
            }
            var item = event.target.closest('[data-gmf-lb-export-format]');
            if (!item) return;
            rowMenu.close();
            exportBtn.focus();
            // The Leaderboard report's server-side export (same standings: default period and search).
            var format = { CSV: 'csv', Excel: 'xlsx', PDF: 'pdf' }[item.getAttribute('data-gmf-lb-export-format')];
            var url = exportBtn.getAttribute('data-gmf-lb-export-url');
            if (format && url) window.location.href = url + '&format=' + format;
        });

        applyConfig();
    }

    // ------------------------------------------------------------ Polls table
    // Admin poll catalog: search (question), status and period filters and
    // sorting, all client-side over the rows' data-gmf-poll JSON. Row "..."
    // menus depend on status (Close Poll only while Active or Scheduled).
    // Edit / Duplicate / the header's Create Poll open the poll editor
    // (initPollEditor). Close and Delete are mock status changes with the
    // demo toast.
    function initPollsTable() {
        var table = document.querySelector('[data-gmf-polls-table]');
        if (!table) return;
        var tbody = table.querySelector('tbody');
        var search = document.getElementById('gmf-polls-search');
        var statusSelect = document.getElementById('gmf-polls-status');
        var periodSelect = document.getElementById('gmf-polls-period');
        var sortSelect = document.getElementById('gmf-polls-sort');
        var wrap = document.querySelector('[data-gmf-polls-wrap]');
        var empty = document.querySelector('[data-gmf-polls-empty]');
        var count = document.querySelector('[data-gmf-polls-count]');
        var resultsModal = document.getElementById('gmf-modal-poll-results');
        var deleteModal = document.getElementById('gmf-modal-poll-delete');
        var card = document.querySelector('[data-gmf-polls-card]');
        var rowMenu = getRowMenu();
        var esc = window.Gamification.escapeHtml;
        var DAY = 86400000;
        var today = Date.parse(table.getAttribute('data-today') + 'T00:00:00Z');
        var STATUS_ORDER = { Active: 0, Scheduled: 1, Completed: 2, Closed: 3 };
        var pendingDelete = null;

        function rows() {
            return [].slice.call(tbody.querySelectorAll('tr[data-gmf-poll-row]'));
        }

        function data(row) {
            return JSON.parse(row.getAttribute('data-gmf-poll'));
        }

        function time(date) {
            return Date.parse(date + 'T00:00:00Z');
        }

        function inPeriod(poll, period) {
            var start = time(poll.start_date);
            var end = time(poll.end_date);
            if (period === 'active_now') return start <= today && end >= today;
            if (period === 'last_30') return start <= today && end >= today - 30 * DAY;
            if (period === 'last_90') return start <= today && end >= today - 90 * DAY;
            if (period === 'this_year') {
                var year = new Date(today).getUTCFullYear();
                return new Date(start).getUTCFullYear() === year || new Date(end).getUTCFullYear() === year;
            }
            return true;
        }

        function compare(a, b) {
            switch (sortSelect.value) {
                case 'oldest': return time(a.start_date) - time(b.start_date);
                case 'votes': return b.votes - a.votes;
                case 'reward': return b.xp_reward - a.xp_reward || time(b.start_date) - time(a.start_date);
                case 'status': return STATUS_ORDER[a.status] - STATUS_ORDER[b.status] || time(b.start_date) - time(a.start_date);
                default: return time(b.start_date) - time(a.start_date);
            }
        }

        function render() {
            var query = search.value.trim().toLowerCase();
            var status = statusSelect.value;
            var period = periodSelect.value;
            var all = rows();
            all.sort(function (a, b) { return compare(data(a), data(b)); }).forEach(function (row) { tbody.appendChild(row); });
            var shown = 0;
            all.forEach(function (row) {
                var poll = data(row);
                var match = (!status || poll.status === status)
                    && inPeriod(poll, period)
                    && (!query || (poll.question + ' ' + poll.description).toLowerCase().indexOf(query) !== -1);
                row.hidden = !match;
                if (match) shown++;
            });
            var filtered = shown !== all.length;
            count.textContent = 'Showing ' + shown + ' of ' + (filtered ? all.length : shown) + (all.length === 1 ? ' poll' : ' polls');
            wrap.hidden = shown === 0;
            empty.hidden = shown !== 0;
        }

        function menuItem(action, icon, label, extra) {
            return '<li role="none"><button type="button" class="dropdown-item w-p100' + (action === 'delete' ? ' gmf-row-menu__danger' : '') + '" role="menuitem" data-gmf-poll-action="' + action + '"' + (extra || '') + '>' +
                '<i data-lucide="' + icon + '" aria-hidden="true"></i> <span>' + esc(label) + '</span></button></li>';
        }

        function buildMenu(row) {
            var poll = data(row);
            var html = '';
            if (poll.status !== 'Scheduled') html += menuItem('results', 'chart-no-axes-column', 'View Results');
            html += menuItem('duplicate', 'copy', 'Duplicate', ' data-gmf-open-modal="gmf-modal-poll"');
            if (poll.status === 'Active' || poll.status === 'Scheduled') html += menuItem('close', 'circle-stop', 'Close Poll');
            html += menuItem('delete', 'trash-2', 'Delete');
            row.querySelector('[data-gmf-poll-menu]').innerHTML = html;
        }

        // Close / Delete post to the server (Phase 5B), which answers with the
        // re-rendered rows (also after a Save in the editor).
        function write(fields, failTitle) {
            return catalogPost(card, fields).then(function (result) {
                if (result.body && result.body.ok) {
                    document.dispatchEvent(new CustomEvent('gmf:polls-updated', { detail: result.body }));
                    window.Gamification.toast({ type: 'success', title: result.body.message });
                    return true;
                }
                catalogFailed(result, failTitle);
                return false;
            });
        }

        document.addEventListener('gmf:polls-updated', function (event) {
            var detail = event.detail || {};
            if (typeof detail.html !== 'string') return;
            tbody.innerHTML = detail.html;
            rows().forEach(buildMenu);
            window.Gamification.refreshIcons();
            render();
        });

        function showResults(row) {
            var poll = data(row);
            resultsModal.querySelector('#gmf-modal-poll-results-title').textContent = poll.question;
            resultsModal.querySelector('[data-gmf-poll-results-meta]').textContent = poll.votes.toLocaleString('en-US') + (poll.votes === 1 ? ' participant' : ' participants') + ' · ' + poll.type_label + ' · ' + poll.status + (poll.anonymous ? ' · Anonymous' : '')
                + (poll.type === 'multiple_choice' ? ' · Share of participants per option' : '')
                + (poll.average !== null ? ' · Average ' + poll.average.toFixed(1) + ' / ' + poll.rating.max : '');
            resultsModal.querySelector('[data-gmf-poll-results-list]').innerHTML = poll.results.map(function (r) {
                return '<li><span class="gmf-poll-bars__label"><span>' + esc(r.label) + '</span><span>' + r.pct + '% <small>(' + r.votes.toLocaleString('en-US') + ')</small></span></span>' +
                    '<span class="gmf-poll-bars__track" aria-hidden="true"><span class="gmf-poll-bars__fill" style="width:' + r.pct + '%"></span></span></li>';
            }).join('');
            window.Gamification.openModal(resultsModal.id);
        }

        // ------------------------------------------------ Row actions
        table.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var action = event.target.closest('[data-gmf-poll-action]');
            if (!action) return;
            var row = action.closest('tr');
            var kind = action.getAttribute('data-gmf-poll-action');
            rowMenu.close();
            if (kind === 'results') showResults(row);
            else if (kind === 'close') {
                write({ op: 'close', id: data(row).id }, 'Poll not closed');
            } else if (kind === 'delete') {
                pendingDelete = row;
                var votes = data(row).votes;
                // A poll with responses is removed from the list but kept for the audit trail (server-side archive).
                deleteModal.querySelector('[data-gmf-poll-delete-text]').textContent = votes
                    ? '“' + data(row).question + '” will be removed. Its ' + votes.toLocaleString('en-US') + (votes === 1 ? ' response is' : ' responses are') + ' kept for the audit trail. This cannot be undone.'
                    : '“' + data(row).question + '” will be removed. This cannot be undone.';
                window.Gamification.openModal(deleteModal.id);
            }
            // 'duplicate' opens the poll modal via data-gmf-open-modal.
        });

        deleteModal.querySelector('[data-gmf-poll-delete-confirm]').addEventListener('click', function () {
            var row = pendingDelete;
            pendingDelete = null;
            window.Gamification.closeModal(deleteModal);
            if (row) write({ op: 'delete', id: data(row).id }, 'Poll not deleted').then(function () { search.focus(); });
        });

        search.addEventListener('input', render);
        [statusSelect, periodSelect, sortSelect].forEach(function (el) { el.addEventListener('change', render); });
        rows().forEach(buildMenu);
        window.Gamification.refreshIcons();
        render();
    }

    // ------------------------------------------------------------ Reports
    // The Generate Report form is a plain GET form (reports run server side,
    // see GamificationReports). This only shows the filters the chosen
    // report accepts - the others are disabled so they stay out of the URL -
    // updates the report help text, reveals the custom date inputs, and adds
    // busy states: "Generating..." (no double submits) and a short
    // "Preparing..." on an export link while the download starts.
    function initReports() {
        var form = document.querySelector('[data-gmf-report-form]');
        if (!form) return;
        var typeSelect = form.querySelector('[data-gmf-report-type]');
        var rangeSelect = form.querySelector('[data-gmf-report-range]');
        var custom = form.querySelector('[data-gmf-report-custom]');
        var help = form.querySelector('[data-gmf-report-help]');
        var submit = form.querySelector('[data-gmf-report-submit]');
        var definitions = JSON.parse(form.getAttribute('data-definitions') || '{}');

        function syncFilters() {
            var report = typeSelect.value;
            form.querySelectorAll('[data-gmf-report-filter]').forEach(function (field) {
                var on = (' ' + field.getAttribute('data-reports') + ' ').indexOf(' ' + report + ' ') !== -1;
                field.hidden = !on;
                field.querySelectorAll('select, input').forEach(function (control) { control.disabled = !on; });
            });
            if (definitions[report]) {
                help.textContent = definitions[report].help;
            }
            syncRange();
        }

        function syncRange() {
            var on = rangeSelect.value === 'custom' && !rangeSelect.disabled;
            custom.hidden = !on;
            custom.querySelectorAll('input').forEach(function (input) { input.disabled = !on; input.required = on; });
        }

        typeSelect.addEventListener('change', syncFilters);
        rangeSelect.addEventListener('change', syncRange);
        form.addEventListener('submit', function (event) {
            if (submit.disabled) { event.preventDefault(); return; }
            var from = form.querySelector('[name="from"]');
            var to = form.querySelector('[name="to"]');
            if (!custom.hidden && from.value && to.value && from.value > to.value) {
                // Keep the range the right way round.
                var swap = from.value; from.value = to.value; to.value = swap;
            }
            submit.disabled = true;
            submit.setAttribute('aria-busy', 'true');
            submit.querySelector('[data-gmf-report-submit-label]').textContent = 'Generating\u2026';
        });
        // Restored from the back/forward cache: re-enable the button.
        window.addEventListener('pageshow', function () {
            submit.disabled = false;
            submit.removeAttribute('aria-busy');
            submit.querySelector('[data-gmf-report-submit-label]').textContent = 'Generate Report';
        });
        syncFilters();
        initLearnerLookup(form);

        document.querySelectorAll('[data-gmf-report-export]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                if (link.getAttribute('aria-disabled') === 'true' || link.classList.contains('is-busy')) { event.preventDefault(); return; }
                var label = link.querySelector('span');
                var original = label.textContent;
                link.classList.add('is-busy');
                label.textContent = 'Preparing\u2026';
                window.setTimeout(function () { link.classList.remove('is-busy'); label.textContent = original; }, 2500);
            });
        });
    }

    // The Reports Learner filter: a lookup, not a list. Typing (2+ letters)
    // asks the server (?op=learners) for a few learners of this tenant -
    // id and display name only; the server validates the chosen id again
    // before running a report. Arrow keys move, Enter picks, Escape closes;
    // editing the text clears the choice, an empty field means all learners.
    function initLearnerLookup(form) {
        var input = form.querySelector('[data-gmf-learner-lookup]');
        if (!input) return;
        var hidden = form.querySelector('[data-gmf-learner-value]');
        var list = form.querySelector('[data-gmf-learner-list]');
        var endpoint = input.getAttribute('data-endpoint');
        var timer = null;
        var request = 0;
        var items = [];
        var active = -1;

        function close() {
            list.hidden = true;
            list.innerHTML = '';
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            items = [];
            active = -1;
        }
        function highlight(i) {
            active = i;
            Array.prototype.forEach.call(list.children, function (li, n) {
                li.setAttribute('aria-selected', n === i ? 'true' : 'false');
                li.classList.toggle('is-active', n === i);
            });
            if (i >= 0 && list.children[i]) input.setAttribute('aria-activedescendant', list.children[i].id);
            else input.removeAttribute('aria-activedescendant');
        }
        function pick(i) {
            if (!items[i]) return;
            hidden.value = String(items[i].id);
            input.value = items[i].name;
            close();
        }
        function render(learners, query) {
            items = learners;
            list.innerHTML = '';
            if (!learners.length) {
                var empty = document.createElement('li');
                empty.className = 'gmf-report-lookup__empty';
                empty.textContent = 'No learners match "' + query + '"';
                list.appendChild(empty);
            }
            learners.forEach(function (l, i) {
                var li = document.createElement('li');
                li.id = 'gmf-report-learner-option-' + i;
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', 'false');
                li.textContent = l.name;
                li.addEventListener('mousedown', function (event) { event.preventDefault(); pick(i); });
                list.appendChild(li);
            });
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            highlight(-1);
        }
        function search() {
            var query = input.value.trim();
            if (query.length < 2) { close(); return; }
            var mine = ++request;
            fetch(endpoint + '&q=' + encodeURIComponent(query), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (body) { if (mine === request && document.activeElement === input) render((body && body.learners) || [], query); })
                .catch(function () { close(); });
        }
        input.addEventListener('input', function () {
            hidden.value = '';
            window.clearTimeout(timer);
            timer = window.setTimeout(search, 250);
        });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' && items.length) { event.preventDefault(); highlight(Math.min(items.length - 1, active + 1)); }
            else if (event.key === 'ArrowUp' && items.length) { event.preventDefault(); highlight(Math.max(0, active - 1)); }
            else if (event.key === 'Enter' && !list.hidden && active >= 0) { event.preventDefault(); pick(active); }
            else if (event.key === 'Escape' && !list.hidden) { event.preventDefault(); close(); }
        });
        input.addEventListener('blur', function () {
            window.setTimeout(close, 100);
            if (!input.value.trim()) hidden.value = '';
        });
    }

    // ------------------------------------------------------------ Poll editor
    // One static modal for Create, Edit (the row's data-gmf-poll) and
    // Duplicate. The poll type decides the answer setup: single choice and
    // multiple answers use the option fields (2-6, add / remove / drag or
    // Alt+Arrow to reorder; multiple answers adds a maximum), a rating
    // scale uses optional low / high labels instead. The counters and the
    // live learner preview follow every change. Save validates inline and
    // shows the demo toast (Phase 2 - nothing is persisted).
    function initPollEditor() {
        var form = document.querySelector('[data-gmf-poll-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
        var esc = window.Gamification.escapeHtml;
        var list = form.querySelector('[data-gmf-poll-options]');
        var addBtn = form.querySelector('[data-gmf-poll-add-option]');
        var saveBtn = modal.querySelector('[data-gmf-poll-save]');
        var MIN = 2;
        var MAX = parseInt(form.getAttribute('data-max-options'), 10) || 6;
        var OPTION_MAX = parseInt(form.getAttribute('data-option-max'), 10) || 100;
        var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var el = form.elements;
        var table = document.querySelector('[data-gmf-polls-table]');
        var today = table ? table.getAttribute('data-today') : new Date().toISOString().slice(0, 10);
        var MODES = {
            create: { title: 'Create Poll', subtitle: 'Create a lightweight question to encourage learner participation.', button: 'Save Poll', toast: 'Poll created' },
            edit: { title: 'Edit Poll', subtitle: 'Update the poll question, options, schedule and participation settings.', button: 'Save Changes', toast: 'Poll saved' },
        };
        var TYPES = {
            single_choice: { label: 'Single choice', icon: 'circle-dot', hint: 'Select one option.' },
            multiple_choice: { label: 'Multiple answers', icon: 'list-checks', hint: 'Select all that apply.' },
            rating_scale: { label: 'Rating scale', icon: 'star', hint: 'Rate from 1 to 5.' }
        };
        var LABEL_MAX = 40;
        var card = document.querySelector('[data-gmf-polls-card]');
        var lockedNote = form.querySelector('[data-gmf-poll-locked-note]');
        var mode = 'create';
        var editingId = null;
        var locked = [];
        var options = [];
        var uid = 0;
        var dragging = null;

        function addDays(date, days) {
            var d = new Date(Date.parse(date + 'T00:00:00Z') + days * 86400000);
            return d.toISOString().slice(0, 10);
        }

        function formatDate(value) {
            var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
            return m ? m[3] + ' ' + MONTHS[+m[2] - 1] + ' ' + m[1] : null;
        }

        // ------------------------------------------------ Options list
        function renderOptions(focusUid) {
            list.innerHTML = options.map(function (o, i) {
                var id = 'gmf-poll-opt-' + o.uid;
                return '<div class="gmf-poll-choice" role="listitem" data-uid="' + o.uid + '">' +
                    '<div class="gmf-poll-choice__row">' +
                    '<span class="gmf-poll-choice__handle" data-gmf-poll-drag title="Drag to reorder" aria-hidden="true"><span data-cb-lucide="grip-vertical"></span></span>' +
                    '<input type="text" id="' + id + '" value="' + esc(o.text) + '" maxlength="' + OPTION_MAX + '" placeholder="Option ' + (i + 1) + '" aria-label="Option ' + (i + 1) + '" aria-describedby="' + id + '-error"' + (isLocked('options') ? ' disabled' : '') + '>' +
                    '<button type="button" class="gmf-poll-choice__remove" data-gmf-poll-remove aria-label="Remove option ' + (i + 1) + '"' + (options.length <= MIN || isLocked('options') ? ' disabled' : '') + '><span data-cb-lucide="trash-2"></span></button>' +
                    '</div><p class="gmf-field-error" id="' + id + '-error" hidden></p></div>';
            }).join('');
            [].forEach.call(list.querySelectorAll('[data-cb-lucide]'), function (node) { setLucideIcon(node, node.getAttribute('data-cb-lucide')); });
            addBtn.disabled = options.length >= MAX || isLocked('options');
            if (focusUid) list.querySelector('#gmf-poll-opt-' + focusUid).focus();
        }

        // Once a poll has responses, what learners answered is locked (the server refuses changes too).
        function isLocked(field) {
            return locked.indexOf(field) !== -1;
        }

        function applyLocks() {
            var controls = {
                question: [el.question], max_selections: [el.max_selections], low_label: [el.low_label], high_label: [el.high_label],
                start_date: [el.start_date], xp: [el.xp_reward], anonymous: [el.anonymous],
                type: [].slice.call(form.querySelectorAll('input[name="type"]'))
            };
            Object.keys(controls).forEach(function (field) {
                controls[field].forEach(function (control) { control.disabled = isLocked(field); });
            });
            if (lockedNote) lockedNote.hidden = locked.length === 0;
        }

        function optionFor(node) {
            var row = node.closest('.gmf-poll-choice');
            var id = row ? Number(row.getAttribute('data-uid')) : null;
            return options.filter(function (o) { return o.uid === id; })[0] || null;
        }

        function move(o, to) {
            var from = options.indexOf(o);
            if (isLocked('options') || to < 0 || to >= options.length || to === from) return;
            options.splice(from, 1);
            options.splice(to, 0, o);
            renderOptions(o.uid);
            renderPreview();
        }

        // ------------------------------------------------ Poll type
        function type() {
            var checked = form.querySelector('input[name="type"]:checked');
            return checked && TYPES[checked.value] ? checked.value : 'single_choice';
        }

        // Only the answer setup of the chosen type is shown.
        function showSections() {
            var t = type();
            form.querySelector('[data-gmf-poll-section="choice"]').hidden = t === 'rating_scale';
            form.querySelector('[data-gmf-poll-section="multiple"]').hidden = t !== 'multiple_choice';
            form.querySelector('[data-gmf-poll-section="rating"]').hidden = t !== 'rating_scale';
            [].forEach.call(form.querySelectorAll('.gmf-poll-type'), function (card) {
                card.classList.toggle('is-selected', card.querySelector('input').checked);
            });
        }

        // "Maximum selections": no limit, or 2 up to the number of options.
        function renderMax(value) {
            var select = el.max_selections;
            var current = value !== undefined ? value : select.value;
            var html = '<option value="">No limit</option>';
            for (var n = 2; n <= Math.max(2, options.length); n++) html += '<option value="' + n + '">Up to ' + n + '</option>';
            select.innerHTML = html;
            select.value = current && +current <= Math.max(2, options.length) ? String(current) : '';
        }

        // ------------------------------------------------ Preview
        function renderPreview() {
            var question = el.question.value.trim();
            var description = el.description.value.trim();
            var t = type();
            var multiple = t === 'multiple_choice';
            var rating = t === 'rating_scale';
            var q = form.querySelector('[data-gmf-poll-preview="question"]');
            q.textContent = question || 'Your poll question will appear here.';
            q.classList.toggle('is-placeholder', !question);
            var d = form.querySelector('[data-gmf-poll-preview="description"]');
            d.textContent = description;
            d.hidden = !description;
            var max = multiple && el.max_selections.value ? +el.max_selections.value : 0;
            form.querySelector('[data-gmf-poll-preview="hint"]').textContent = max ? 'Select up to ' + max + '.' : TYPES[t].hint;
            form.querySelector('[data-gmf-poll-preview="type"]').textContent = TYPES[t].label;
            setLucideIcon(form.querySelector('[data-gmf-poll-preview="icon"]'), TYPES[t].icon);
            var ratingBox = form.querySelector('[data-gmf-poll-preview="rating"]');
            ratingBox.hidden = !rating;
            form.querySelector('[data-gmf-poll-preview="low"]').textContent = el.low_label.value.trim();
            form.querySelector('[data-gmf-poll-preview="high"]').textContent = el.high_label.value.trim();
            var filled = options.filter(function (o) { return o.text.trim(); });
            var items = filled.length ? filled.map(function (o) { return { text: o.text.trim(), placeholder: false }; })
                : [{ text: 'Option 1', placeholder: true }, { text: 'Option 2', placeholder: true }];
            var ul = form.querySelector('[data-gmf-poll-preview="options"]');
            ul.hidden = rating;
            ul.classList.toggle('is-multiple', multiple);
            ul.innerHTML = items.map(function (item) {
                return '<li' + (item.placeholder ? ' class="is-placeholder"' : '') + '><span class="gmf-poll-preview__indicator" aria-hidden="true"></span><span>' + esc(item.text) + '</span></li>';
            }).join('');
            var xp = /^\d+$/.test(el.xp_reward.value) ? Number(el.xp_reward.value) : 0;
            form.querySelector('[data-gmf-poll-preview="xp"]').textContent = '+' + window.Gamification.formatPoints(xp);
            var start = formatDate(el.start_date.value);
            var end = formatDate(el.end_date.value);
            form.querySelector('[data-gmf-poll-preview="dates"]').textContent = start && end ? start + ' – ' + end : 'Dates not set';
            form.querySelector('[data-gmf-poll-preview="anonymous"]').hidden = !el.anonymous.checked;
            form.querySelector('[data-gmf-poll-count="question"]').textContent = el.question.value.length + ' / 255';
            form.querySelector('[data-gmf-poll-count="description"]').textContent = el.description.value.length + ' / 500';
        }

        // ------------------------------------------------ Validation
        function setError(control, message, errorId) {
            if (control) {
                control.classList.add('is-invalid');
                control.setAttribute('aria-invalid', 'true');
            }
            var node = form.querySelector('#' + (errorId || control.id + '-error'));
            node.textContent = message;
            node.hidden = false;
        }

        function clearError(control, errorId) {
            if (control) {
                control.classList.remove('is-invalid');
                control.removeAttribute('aria-invalid');
            }
            var node = form.querySelector('#' + (errorId || control.id + '-error'));
            if (node) { node.textContent = ''; node.hidden = true; }
        }

        function clearAll() {
            [].forEach.call(form.querySelectorAll('.is-invalid'), function (n) { n.classList.remove('is-invalid'); n.removeAttribute('aria-invalid'); });
            [].forEach.call(form.querySelectorAll('.gmf-field-error'), function (n) { n.textContent = ''; n.hidden = true; });
        }

        function validate() {
            clearAll();
            var first = null;
            function fail(control, message, errorId) {
                setError(control, message, errorId);
                if (!first) first = control || list.querySelector('input') || addBtn;
            }
            var question = el.question.value.trim();
            if (!question) fail(el.question, 'Enter the poll question.');
            else if (question.length > 255) fail(el.question, 'Keep the question to 255 characters or fewer.');
            var t = type();
            if (!form.querySelector('input[name="type"]:checked')) fail(null, 'Choose the poll type.', 'gmf-poll-type-error');
            var seen = {};
            var filled = 0;
            if (t !== 'rating_scale') options.forEach(function (o) {
                var input = list.querySelector('#gmf-poll-opt-' + o.uid);
                var text = o.text.trim();
                if (!text) return fail(input, 'Enter option text, or remove this option.');
                if (text.length > OPTION_MAX) return fail(input, 'Keep each option to ' + OPTION_MAX + ' characters or fewer.');
                var key = text.toLowerCase();
                if (seen[key]) return fail(input, 'This option is a duplicate of option ' + seen[key] + '.');
                seen[key] = options.indexOf(o) + 1;
                filled++;
            });
            if (t !== 'rating_scale' && filled < MIN && !list.querySelector('.is-invalid')) fail(null, 'Add at least ' + MIN + ' options.', 'gmf-poll-options-error');
            if (t === 'multiple_choice' && el.max_selections.value && +el.max_selections.value > filled && filled >= MIN) fail(el.max_selections, 'The maximum can\u2019t be more than the number of options (' + filled + ').');
            if (t === 'rating_scale') {
                [el.low_label, el.high_label].forEach(function (input) {
                    if (input.value.trim().length > LABEL_MAX) fail(input, 'Keep the label to ' + LABEL_MAX + ' characters or fewer.');
                });
            }
            var start = el.start_date.value;
            var end = el.end_date.value;
            if (!start) fail(el.start_date, 'Choose a start date.');
            if (!end) fail(el.end_date, 'Choose an end date.');
            if (start && end && end <= start) fail(el.end_date, 'The end date must be after the start date.');
            if (!/^\d+$/.test(el.xp_reward.value)) fail(el.xp_reward, el.xp_reward.value === '' ? 'Enter the XP reward (0 for none).' : 'Enter a whole number of 0 or more.');
            if (first) first.focus();
            return !first;
        }

        // ------------------------------------------------ Load
        function load(poll, nextMode) {
            mode = nextMode;
            editingId = mode === 'edit' && poll ? poll.id : null;
            locked = mode === 'edit' && poll && poll.locked ? poll.locked : [];
            modal.querySelector('#gmf-modal-poll-title').textContent = MODES[mode].title;
            modal.querySelector('#gmf-modal-poll-subtitle').textContent = MODES[mode].subtitle;
            saveBtn.textContent = MODES[mode].button;
            el.question.value = poll ? poll.question : '';
            el.description.value = poll ? poll.description : '';
            var t = poll && TYPES[poll.type] ? poll.type : 'single_choice';
            form.querySelector('input[name="type"][value="' + t + '"]').checked = true;
            var labels = poll && poll.options && poll.options.length ? poll.options.map(function (o) { return o.label; }) : ['', ''];
            options = labels.map(function (text) { return { uid: ++uid, text: text }; });
            el.low_label.value = poll && poll.rating ? poll.rating.low_label || '' : '';
            el.high_label.value = poll && poll.rating ? poll.rating.high_label || '' : '';
            el.start_date.value = poll ? poll.start_date : today;
            el.end_date.value = poll ? poll.end_date : addDays(today, 14);
            el.xp_reward.value = poll ? poll.xp_reward : 25;
            el.anonymous.checked = poll ? !!poll.anonymous : false;
            el.show_results.checked = poll ? poll.show_results !== false : true;
            clearAll();
            renderOptions();
            renderMax(poll && poll.max_selections ? poll.max_selections : '');
            applyLocks();
            showSections();
            renderPreview();
        }

        // Capture phase: fill the editor before the shared modal handler opens it.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal="' + modal.id + '"]');
            if (!opener) return;
            var row = opener.closest('[data-gmf-poll-row]');
            if (!row) { load(null, 'create'); return; }
            var poll = JSON.parse(row.getAttribute('data-gmf-poll'));
            if (opener.getAttribute('data-gmf-poll-action') === 'duplicate') load(Object.assign({}, poll, { question: poll.question + ' (Copy)' }), 'create');
            else load(poll, 'edit');
        }, true);

        // ------------------------------------------------ Events
        form.addEventListener('input', function (event) {
            var o = event.target.closest('[data-gmf-poll-options]') ? optionFor(event.target) : null;
            if (o) o.text = event.target.value;
            if (event.target.classList.contains('is-invalid')) clearError(event.target);
            if (o) clearError(null, 'gmf-poll-options-error');
            if (event.target === el.start_date || event.target === el.end_date) { clearError(el.start_date); clearError(el.end_date); }
            renderPreview();
        });
        form.addEventListener('change', function (event) {
            if (event.target.name === 'type') {
                clearError(null, 'gmf-poll-type-error');
                showSections();
            }
            renderPreview();
        });
        form.addEventListener('submit', function (event) { event.preventDefault(); });

        addBtn.addEventListener('click', function () {
            if (options.length >= MAX) return;
            var o = { uid: ++uid, text: '' };
            options.push(o);
            clearError(null, 'gmf-poll-options-error');
            renderOptions(o.uid);
            renderMax();
            renderPreview();
        });

        list.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-gmf-poll-remove]');
            if (!remove || options.length <= MIN) return;
            var o = optionFor(remove);
            var at = options.indexOf(o);
            options.splice(at, 1);
            var next = options[Math.min(at, options.length - 1)];
            renderOptions(next.uid);
            renderMax();
            renderPreview();
        });

        // Keyboard reorder: Alt + ArrowUp / ArrowDown inside an option.
        list.addEventListener('keydown', function (event) {
            if (!event.altKey || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
            var o = optionFor(event.target);
            if (!o) return;
            event.preventDefault();
            move(o, options.indexOf(o) + (event.key === 'ArrowUp' ? -1 : 1));
        });

        // Drag to reorder (native HTML5 drag and drop, started from the handle).
        list.addEventListener('mousedown', function (event) {
            var handle = event.target.closest('[data-gmf-poll-drag]');
            if (handle && !isLocked('options')) handle.closest('.gmf-poll-choice').setAttribute('draggable', 'true');
        });
        document.addEventListener('mouseup', function () {
            if (dragging) return;
            [].forEach.call(list.querySelectorAll('[draggable]'), function (row) { row.removeAttribute('draggable'); });
        });
        list.addEventListener('dragstart', function (event) {
            dragging = optionFor(event.target);
            if (!dragging) return;
            event.dataTransfer.effectAllowed = 'move';
            try { event.dataTransfer.setData('text/plain', ''); } catch (e) { /* older browsers */ }
            event.target.classList.add('is-dragging');
        });
        list.addEventListener('dragover', function (event) {
            if (!dragging) return;
            event.preventDefault();
            var over = event.target.closest('.gmf-poll-choice');
            var node = list.querySelector('[data-uid="' + dragging.uid + '"]');
            if (!over || over === node) return;
            var rect = over.getBoundingClientRect();
            list.insertBefore(node, event.clientY > rect.top + rect.height / 2 ? over.nextSibling : over);
        });
        list.addEventListener('dragend', function () {
            if (!dragging) return;
            var moved = dragging;
            dragging = null;
            var order = [].map.call(list.children, function (row) { return Number(row.getAttribute('data-uid')); });
            options.sort(function (a, b) { return order.indexOf(a.uid) - order.indexOf(b.uid); });
            renderOptions();
            list.querySelector('#gmf-poll-opt-' + moved.uid).focus();
            renderPreview();
        });

        // Server field errors -> the editor's fields (the server validates everything again).
        var FIELD_CONTROLS = {
            question: [el.question], type: [null, 'gmf-poll-type-error'], options: [null, 'gmf-poll-options-error'],
            max_selections: [el.max_selections], low_label: [el.low_label], high_label: [el.high_label],
            start_date: [el.start_date], end_date: [el.end_date], xp: [el.xp_reward]
        };

        var saving = false;
        saveBtn.addEventListener('click', function () {
            if (saving || !validate()) return;
            var t = type();
            var fields = {
                op: 'save', id: editingId, question: el.question.value.trim(), description: el.description.value.trim(), type: t,
                options: JSON.stringify(t === 'rating_scale' ? [] : options.map(function (o) { return o.text.trim(); })),
                max_selections: t === 'multiple_choice' ? el.max_selections.value : '',
                low_label: el.low_label.value.trim(), high_label: el.high_label.value.trim(),
                start_date: el.start_date.value, end_date: el.end_date.value, xp: el.xp_reward.value,
                anonymous: el.anonymous.checked, show_results: el.show_results.checked
            };
            saving = true;
            saveBtn.disabled = true;
            catalogPost(card, fields).then(function (result) {
                saving = false;
                saveBtn.disabled = false;
                var body = result.body || {};
                if (body.ok) {
                    window.Gamification.closeModal(modal);
                    document.dispatchEvent(new CustomEvent('gmf:polls-updated', { detail: body }));
                    window.Gamification.toast({ type: 'success', title: body.message || MODES[mode].toast });
                    return;
                }
                var first = null;
                Object.keys(body.fields || {}).forEach(function (field) {
                    var target = FIELD_CONTROLS[field];
                    if (!target) return;
                    setError(target[0], body.fields[field], target[1]);
                    if (!first) first = target[0];
                });
                if (first) first.focus();
                catalogFailed(result, mode === 'edit' ? 'Poll not saved' : 'Poll not created');
            });
        });

        load(null, 'create');
    }

    // ---------------------------------------------------------- Quizzes table
    // Admin quiz catalog: search (title + description), status and period
    // (created date) filters, sorting and paging, all client-side over each
    // row's data-gmf-quiz JSON. Row "..." menus: View, Duplicate, Close
    // (Active / Scheduled) or Activate (Closed / Draft), Delete (confirmed).
    // Edit / Duplicate / the header's Create Quiz open the quiz builder
    // (initQuizBuilder). Close / Activate / Delete post to the server
    // (Phase 5C), which answers with the rows and summary re-rendered (also
    // after a Save in the builder).
    function initQuizzesTable() {
        var table = document.querySelector('[data-gmf-quizzes-table]');
        if (!table) return;
        var card = table.closest('[data-gmf-catalog-endpoint]');
        var tbody = table.querySelector('tbody');
        var search = document.getElementById('gmf-quizzes-search');
        var statusSelect = document.getElementById('gmf-quizzes-status');
        var periodSelect = document.getElementById('gmf-quizzes-period');
        var sortSelect = document.getElementById('gmf-quizzes-sort');
        var wrap = document.querySelector('[data-gmf-quizzes-wrap]');
        var empty = document.querySelector('[data-gmf-quizzes-empty]');
        var count = document.querySelector('[data-gmf-quizzes-count]');
        var pager = document.querySelector('[data-gmf-quizzes-pager]');
        var viewModal = document.getElementById('gmf-modal-quiz-view');
        var deleteModal = document.getElementById('gmf-modal-quiz-delete');
        var perPage = parseInt(table.getAttribute('data-per-page'), 10) || 6;
        var today = Date.parse(table.getAttribute('data-today') + 'T00:00:00Z');
        var DAY = 86400000;
        var rowMenu = getRowMenu();
        var esc = window.Gamification.escapeHtml;
        var page = 1;
        var pendingDelete = null;

        function rows() {
            return [].slice.call(tbody.querySelectorAll('tr[data-gmf-quiz-row]'));
        }

        function data(row) {
            return JSON.parse(row.getAttribute('data-gmf-quiz'));
        }

        function created(quiz) {
            return Date.parse(quiz.created_at + 'T00:00:00Z');
        }

        function inPeriod(quiz, period) {
            var t = created(quiz);
            if (period === 'last_7') return t >= today - 7 * DAY && t <= today;
            if (period === 'last_30') return t >= today - 30 * DAY && t <= today;
            if (period === 'last_90') return t >= today - 90 * DAY && t <= today;
            if (period === 'this_year') return new Date(t).getUTCFullYear() === new Date(today).getUTCFullYear();
            return true;
        }

        function compare(a, b) {
            switch (sortSelect.value) {
                case 'oldest': return created(a) - created(b);
                case 'name': return a.title.localeCompare(b.title);
                case 'participants': return b.participants - a.participants || a.title.localeCompare(b.title);
                case 'score': return (b.average_score === null ? -1 : b.average_score) - (a.average_score === null ? -1 : a.average_score) || a.title.localeCompare(b.title);
                default: return created(b) - created(a);
            }
        }

        function render() {
            var query = search.value.trim().toLowerCase();
            var status = statusSelect.value;
            var period = periodSelect.value;
            var all = rows();
            all.sort(function (a, b) { return compare(data(a), data(b)); }).forEach(function (row) { tbody.appendChild(row); });
            var matched = all.filter(function (row) {
                var quiz = data(row);
                return (!status || quiz.status === status)
                    && inPeriod(quiz, period)
                    && (!query || (quiz.title + ' ' + quiz.description).toLowerCase().indexOf(query) !== -1);
            });
            var pages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > pages) page = pages;
            var visible = matched.slice((page - 1) * perPage, page * perPage);
            all.forEach(function (row) { row.hidden = visible.indexOf(row) === -1; });
            var filtered = matched.length !== all.length;
            count.textContent = 'Showing ' + visible.length + ' of ' + matched.length + (matched.length === 1 ? ' quiz' : ' quizzes') + (filtered ? ' (' + all.length + ' in total)' : '');
            wrap.hidden = matched.length === 0;
            empty.hidden = matched.length !== 0;
            renderPager(pager, page, pages);
        }

        function menuItem(action, icon, label, extra) {
            return '<li role="none"><button type="button" class="dropdown-item w-p100' + (action === 'delete' ? ' gmf-row-menu__danger' : '') + '" role="menuitem" data-gmf-quiz-action="' + action + '"' + (extra || '') + '>' +
                '<i data-lucide="' + icon + '" aria-hidden="true"></i> <span>' + esc(label) + '</span></button></li>';
        }

        function buildMenu(row) {
            var status = data(row).status;
            var html = menuItem('view', 'eye', 'View') + menuItem('duplicate', 'copy', 'Duplicate', ' data-gmf-open-modal="gmf-modal-quiz"');
            html += status === 'Active' || status === 'Scheduled' ? menuItem('close', 'circle-stop', 'Close quiz') : menuItem('activate', 'circle-play', 'Activate');
            html += menuItem('delete', 'trash-2', 'Delete');
            row.querySelector('[data-gmf-quiz-menu]').innerHTML = html;
        }

        function write(fields, failTitle) {
            return catalogPost(card, fields).then(function (result) {
                if (result.body && result.body.ok) {
                    document.dispatchEvent(new CustomEvent('gmf:quizzes-updated', { detail: result.body }));
                    window.Gamification.toast({ type: 'success', title: result.body.message });
                    return true;
                }
                catalogFailed(result, failTitle);
                return false;
            });
        }

        document.addEventListener('gmf:quizzes-updated', function (event) {
            var detail = event.detail || {};
            if (typeof detail.html !== 'string') return;
            tbody.innerHTML = detail.html;
            var stats = document.querySelector('.gmf-stat-cards');
            if (stats && typeof detail.summary === 'string') {
                var holder = document.createElement('div');
                holder.innerHTML = detail.summary.trim();
                if (holder.firstElementChild) stats.parentNode.replaceChild(holder.firstElementChild, stats);
            }
            rows().forEach(buildMenu);
            window.Gamification.refreshIcons();
            render();
        });

        function timeLabel(quiz) {
            return quiz.time_limit === null ? 'Unlimited' : quiz.time_limit + ' min';
        }

        function showView(row) {
            var quiz = data(row);
            viewModal.querySelector('#gmf-modal-quiz-view-title').textContent = quiz.title;
            viewModal.querySelector('[data-gmf-quiz-view-description]').textContent = quiz.description;
            var facts = [
                ['Status', quiz.status], ['Questions', quiz.question_count], ['Pass score', quiz.pass_score + '%'],
                ['Attempts allowed', quiz.attempts_allowed], ['Time limit', timeLabel(quiz)],
                ['Reward', '+' + quiz.xp_reward.toLocaleString('en-US') + ' XP (+' + quiz.perfect_bonus.toLocaleString('en-US') + ' for a perfect score)'],
                ['Participants', quiz.participants.toLocaleString('en-US')], ['Average score', quiz.average_score === null ? '—' : quiz.average_score + '%'],
            ];
            viewModal.querySelector('[data-gmf-quiz-view-facts]').innerHTML = facts.map(function (f) {
                return '<div><dt>' + esc(f[0]) + '</dt><dd>' + esc(String(f[1])) + '</dd></div>';
            }).join('');
            window.Gamification.openModal(viewModal.id);
        }

        // ------------------------------------------------ Row actions
        table.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var action = event.target.closest('[data-gmf-quiz-action]');
            if (!action) return;
            var row = action.closest('tr');
            var kind = action.getAttribute('data-gmf-quiz-action');
            rowMenu.close();
            if (kind === 'view') showView(row);
            else if (kind === 'close') write({ op: 'close', id: data(row).id }, 'Quiz not closed');
            else if (kind === 'activate') write({ op: 'activate', id: data(row).id }, 'Quiz not activated');
            else if (kind === 'delete') {
                pendingDelete = row;
                var quiz = data(row);
                // A quiz with attempts is archived by the server: its results are kept.
                deleteModal.querySelector('[data-gmf-quiz-delete-text]').textContent = quiz.attempts
                    ? '“' + quiz.title + '” will be removed. Its results for ' + quiz.participants.toLocaleString('en-US') + (quiz.participants === 1 ? ' participant' : ' participants') + ' are kept for the audit trail.'
                    : '“' + quiz.title + '” will be deleted. This cannot be undone.';
                window.Gamification.openModal(deleteModal.id);
            }
            // 'duplicate' opens the quiz modal via data-gmf-open-modal.
        });

        deleteModal.querySelector('[data-gmf-quiz-delete-confirm]').addEventListener('click', function () {
            var row = pendingDelete;
            pendingDelete = null;
            window.Gamification.closeModal(deleteModal);
            if (row) write({ op: 'delete', id: data(row).id }, 'Quiz not deleted').then(function () { search.focus(); });
        });

        function reset() {
            page = 1;
            render();
        }
        search.addEventListener('input', reset);
        [statusSelect, periodSelect, sortSelect].forEach(function (el) { el.addEventListener('change', reset); });
        pager.addEventListener('click', function (event) {
            var btn = event.target.closest('button[data-page]');
            if (!btn || btn.disabled) return;
            page = parseInt(btn.getAttribute('data-page'), 10);
            render();
        });
        rows().forEach(buildMenu);
        window.Gamification.refreshIcons();
        render();
    }

    // ------------------------------------------------------------ Quiz builder
    // One static modal for Create, Edit (the row's data-gmf-quiz) and
    // Duplicate. `questions` is the structured question list - [{uid, text,
    // options: [{uid, text}], correct: optionUid}] - edited in collapsible
    // rows (one open at a time) with add / remove / drag or Alt+Arrow
    // reorder. The learner preview (Question view of the open question, or
    // Summary view) and all counters are rendered from the form + list.
    // X / Cancel ask before discarding changes; Save validates inline and
    // posts to the server (Phase 5C), which validates everything again and
    // stores the quiz with its answer key. Once learners have taken a quiz,
    // its scoring fields are locked here and refused by the server.
    function initQuizBuilder() {
        var form = document.querySelector('[data-gmf-quiz-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
        var card = document.querySelector('[data-gmf-quizzes-card]');
        var lockedNote = form.querySelector('[data-gmf-quiz-locked-note]');
        var discardModal = document.getElementById('gmf-modal-quiz-discard');
        var esc = window.Gamification.escapeHtml;
        var el = form.elements;
        var list = form.querySelector('[data-gmf-qb-questions]');
        var addQuestionBtn = form.querySelector('[data-gmf-qb-add-question]');
        var saveBtn = modal.querySelector('[data-gmf-quiz-save]');
        var table = document.querySelector('[data-gmf-quizzes-table]');
        var today = table ? table.getAttribute('data-today') : new Date().toISOString().slice(0, 10);
        var LIMITS = {
            minQ: parseInt(form.getAttribute('data-min-questions'), 10) || 2,
            maxQ: parseInt(form.getAttribute('data-max-questions'), 10) || 10,
            minO: parseInt(form.getAttribute('data-min-options'), 10) || 2,
            maxO: parseInt(form.getAttribute('data-max-options'), 10) || 4,
        };
        var MODES = {
            create: { title: 'Create Quiz', subtitle: 'Create an engagement-focused quiz with instant feedback and rewards.', button: 'Save Quiz', toast: 'Quiz created' },
            edit: { title: 'Edit Quiz', subtitle: 'Update the quiz configuration, questions and rewards.', button: 'Save Changes', toast: 'Quiz saved' },
        };
        var mode = 'create';
        var questions = [];
        var expanded = null;
        var view = 'question';
        var uid = 0;
        var pristine = '';
        var dragging = null;
        var editingId = null;
        var locked = [];

        function whole(value) {
            return /^\d+$/.test(String(value)) ? Number(value) : null;
        }

        function addDays(date, days) {
            return new Date(Date.parse(date + 'T00:00:00Z') + days * 86400000).toISOString().slice(0, 10);
        }

        function newQuestion(text, options, correctIndex) {
            var opts = options.map(function (o) { return { uid: ++uid, text: o }; });
            return { uid: ++uid, text: text, options: opts, correct: opts[correctIndex] ? opts[correctIndex].uid : null };
        }

        function questionFor(node) {
            var row = node.closest('.gmf-qb-question');
            var id = row ? Number(row.getAttribute('data-uid')) : null;
            return questions.filter(function (q) { return q.uid === id; })[0] || null;
        }

        function optionFor(q, node) {
            var row = node.closest('.gmf-qb-option');
            var id = row ? Number(row.getAttribute('data-uid')) : null;
            return q.options.filter(function (o) { return o.uid === id; })[0] || null;
        }

        // Once learners have taken the quiz, what decided their results is locked (the server refuses changes too).
        function isLocked(field) {
            return locked.indexOf(field) !== -1;
        }

        function applyLocks() {
            var controls = {
                pass_score: [el.pass_score], attempts_allowed: [el.attempts_allowed], time_limit: [el.time_limit, el.time_unit],
                start_date: [el.start_date], xp_reward: [el.xp_reward], perfect_bonus: [el.perfect_bonus], badge: [el.badge]
            };
            Object.keys(controls).forEach(function (field) {
                controls[field].forEach(function (control) { control.disabled = isLocked(field); });
            });
            if (!isLocked('time_limit')) el.time_limit.disabled = el.time_unit.value === 'unlimited';
            if (lockedNote) lockedNote.hidden = locked.length === 0;
        }

        // ------------------------------------------------ Question list
        function renderQuestions(focusSelector) {
            list.innerHTML = questions.map(function (q, i) {
                var open = q.uid === expanded;
                var id = 'gmf-qb-q' + q.uid;
                var options = q.options.map(function (o, j) {
                    return '<div class="gmf-qb-option" data-uid="' + o.uid + '">' +
                        '<input type="radio" name="' + id + '-correct" id="' + id + '-o' + o.uid + '-correct" data-role="correct"' + (q.correct === o.uid ? ' checked' : '') + ' aria-label="Mark option ' + (j + 1) + ' as the correct answer">' +
                        '<input type="text" id="' + id + '-o' + o.uid + '" data-role="option" value="' + esc(o.text) + '" maxlength="120" placeholder="Option ' + (j + 1) + '" aria-label="Question ' + (i + 1) + ', option ' + (j + 1) + '">' +
                        '<button type="button" class="gmf-qb-icon-btn gmf-qb-icon-btn--danger" data-role="remove-option" aria-label="Remove option ' + (j + 1) + '"' + (q.options.length <= LIMITS.minO ? ' disabled' : '') + '><span data-cb-lucide="trash-2"></span></button>' +
                        '</div>';
                }).join('');
                return '<div class="gmf-qb-question' + (open ? ' is-open' : '') + '" role="listitem" data-uid="' + q.uid + '">' +
                    '<div class="gmf-qb-question__row">' +
                    '<span class="gmf-qb-question__handle" data-gmf-qb-drag title="Drag to reorder" aria-hidden="true"><span data-cb-lucide="grip-vertical"></span></span>' +
                    '<button type="button" class="gmf-qb-question__toggle" data-role="toggle" aria-expanded="' + open + '" aria-controls="' + id + '-editor" title="Alt + ↑/↓ to reorder">' +
                    '<span class="gmf-qb-question__num">' + (i + 1) + '</span>' +
                    '<span class="gmf-qb-question__text' + (q.text.trim() ? '' : ' is-empty') + '" data-role="summary">' + esc(q.text.trim() || 'Untitled question') + '</span>' +
                    '<span class="gmf-qb-question__count">' + q.options.length + ' options</span>' +
                    '<span class="gmf-qb-question__chevron" data-cb-lucide="chevron-down"></span>' +
                    '</button>' +
                    '<button type="button" class="gmf-qb-icon-btn gmf-qb-icon-btn--danger" data-role="remove-question" aria-label="Remove question ' + (i + 1) + '"' + (questions.length <= LIMITS.minQ ? ' disabled' : '') + '><span data-cb-lucide="trash-2"></span></button>' +
                    '</div>' +
                    '<div class="gmf-qb-question__editor" id="' + id + '-editor"' + (open ? '' : ' hidden') + '>' +
                    '<div class="gmf-field"><label for="' + id + '-text">Question</label>' +
                    '<input type="text" id="' + id + '-text" data-role="text" value="' + esc(q.text) + '" maxlength="255" placeholder="e.g. What is the main purpose of our product?"></div>' +
                    '<div class="gmf-field"><span class="gmf-field-label">Answer options</span><small>Select the correct answer.</small>' +
                    '<div class="gmf-qb-options" role="radiogroup" aria-label="Correct answer for question ' + (i + 1) + '">' + options + '</div>' +
                    '<button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-qb-add-option" data-role="add-option"' + (q.options.length >= LIMITS.maxO ? ' disabled' : '') + '><span data-cb-lucide="plus"></span> Add option</button></div>' +
                    '<p class="gmf-field-error" id="' + id + '-error" hidden></p>' +
                    '</div></div>';
            }).join('');
            [].forEach.call(list.querySelectorAll('[data-cb-lucide]'), function (node) { setLucideIcon(node, node.getAttribute('data-cb-lucide')); });
            addQuestionBtn.disabled = questions.length >= LIMITS.maxQ || isLocked('questions');
            if (isLocked('questions')) {
                // Read-only questions: they can still be expanded and previewed.
                [].forEach.call(list.querySelectorAll('input, button[data-role]:not([data-role="toggle"])'), function (control) { control.disabled = true; });
            }
            form.querySelector('[data-gmf-qb-question-count]').textContent = questions.length + (questions.length === 1 ? ' question' : ' questions') + ' (minimum ' + LIMITS.minQ + ', maximum ' + LIMITS.maxQ + ')';
            if (focusSelector) {
                var target = list.querySelector(focusSelector);
                if (target) target.focus();
            }
        }

        function moveQuestion(q, to) {
            var from = questions.indexOf(q);
            if (isLocked('questions') || to < 0 || to >= questions.length || to === from) return;
            questions.splice(from, 1);
            questions.splice(to, 0, q);
            renderQuestions('[data-uid="' + q.uid + '"] [data-role="toggle"]');
            renderPreview();
        }

        // ------------------------------------------------ Preview
        function timeLabel() {
            if (el.time_unit.value === 'unlimited') return 'Unlimited';
            var n = whole(el.time_limit.value);
            return n ? n + ' min' : '— min';
        }

        function setText(key, text) {
            [].forEach.call(form.querySelectorAll('[data-gmf-qb-p="' + key + '"]'), function (node) { node.textContent = text; });
        }

        function renderPreview() {
            var q = questions.filter(function (x) { return x.uid === expanded; })[0] || questions[0];
            var index = q ? questions.indexOf(q) : 0;
            var total = questions.length;
            var pct = total ? Math.round((index + 1) / total * 100) : 0;
            setText('progress-label', 'Question ' + (index + 1) + ' of ' + Math.max(total, 1));
            setText('progress-pct', pct + '%');
            form.querySelector('[data-gmf-qb-p="progress-bar"]').style.width = pct + '%';
            var prompt = form.querySelector('[data-gmf-qb-p="prompt"]');
            prompt.textContent = q && q.text.trim() ? q.text.trim() : 'Your question will appear here.';
            prompt.classList.toggle('is-placeholder', !(q && q.text.trim()));
            form.querySelector('[data-gmf-qb-p="answers"]').innerHTML = (q ? q.options : []).map(function (o, j) {
                var text = o.text.trim();
                return '<li class="' + (q.correct === o.uid ? 'is-correct' : '') + (text ? '' : ' is-placeholder') + '"><span class="gmf-qb-preview__radio" aria-hidden="true"></span><span>' + esc(text || 'Option ' + (j + 1)) + '</span>' +
                    (q.correct === o.uid ? '<span class="gmf-sr-only"> (correct answer)</span>' : '') + '</li>';
            }).join('');

            var xp = whole(el.xp_reward.value) || 0;
            var perfect = whole(el.perfect_bonus.value) || 0;
            var pass = whole(el.pass_score.value);
            var attempts = whole(el.attempts_allowed.value);
            setText('xp', '+' + window.Gamification.formatPoints(xp));
            setText('perfect', perfect ? '+' + window.Gamification.formatPoints(perfect) + ' perfect' : '');
            setText('time', timeLabel());
            setText('pass', 'Pass score: ' + (pass === null ? '—' : pass + '%'));
            setText('pass-long', 'Pass score ' + (pass === null ? '—' : pass + '%'));
            setText('attempts', attempts ? attempts + (attempts === 1 ? ' attempt allowed' : ' attempts allowed') : 'Attempts not set');
            setText('question-count', total + (total === 1 ? ' Question' : ' Questions'));
            var title = form.querySelector('[data-gmf-qb-p="title"]');
            title.textContent = el.title.value.trim() || 'Your quiz title will appear here.';
            title.classList.toggle('is-placeholder', !el.title.value.trim());
            var description = form.querySelector('[data-gmf-qb-p="description"]');
            description.textContent = el.description.value.trim();
            description.hidden = !el.description.value.trim();
            setText('badge', el.badge.value ? 'Badge: ' + el.badge.value : '');
            form.querySelector('[data-gmf-qb-p-badge]').hidden = !el.badge.value;
            form.querySelector('[data-gmf-qb-preview-question]').hidden = view !== 'question';
            form.querySelector('[data-gmf-qb-preview-summary]').hidden = view !== 'summary';
            // Summary view lists time and pass score itself; the footer keeps the rewards.
            form.querySelector('[data-gmf-qb-meta-time]').hidden = view === 'summary';
            form.querySelector('[data-gmf-qb-meta-pass]').hidden = view === 'summary';
            form.querySelector('[data-gmf-qb-count="title"]').textContent = el.title.value.length + ' / 255';
            form.querySelector('[data-gmf-qb-count="description"]').textContent = el.description.value.length + ' / 500';
            el.time_limit.disabled = el.time_unit.value === 'unlimited' || isLocked('time_limit');
        }

        // ------------------------------------------------ Validation
        function setError(control, message, errorId) {
            if (control) {
                control.classList.add('is-invalid');
                control.setAttribute('aria-invalid', 'true');
            }
            var node = form.querySelector('#' + (errorId || control.id + '-error'));
            node.textContent = message;
            node.hidden = false;
        }

        function clearError(control) {
            control.classList.remove('is-invalid');
            control.removeAttribute('aria-invalid');
            var node = form.querySelector('#' + control.id + '-error');
            if (node) { node.textContent = ''; node.hidden = true; }
        }

        function clearAll() {
            [].forEach.call(form.querySelectorAll('.is-invalid'), function (n) { n.classList.remove('is-invalid'); n.removeAttribute('aria-invalid'); });
            [].forEach.call(form.querySelectorAll('.gmf-field-error'), function (n) { n.textContent = ''; n.hidden = true; });
        }

        function questionProblems(q) {
            var problems = [];
            if (!q.text.trim()) problems.push({ field: 'text', message: 'Enter the question text.' });
            if (q.options.length < LIMITS.minO) problems.push({ message: 'Add at least ' + LIMITS.minO + ' options.' });
            if (q.options.length > LIMITS.maxO) problems.push({ message: 'Use no more than ' + LIMITS.maxO + ' options.' });
            var seen = {};
            q.options.forEach(function (o, j) {
                var text = o.text.trim().toLowerCase();
                if (!text) problems.push({ option: o, message: 'Option ' + (j + 1) + ' needs text.' });
                else if (seen[text]) problems.push({ option: o, message: 'Option ' + (j + 1) + ' repeats option ' + seen[text] + '.' });
                else seen[text] = j + 1;
            });
            if (!q.options.some(function (o) { return o.uid === q.correct; })) problems.push({ message: 'Select the correct answer.' });
            return problems;
        }

        function validate() {
            clearAll();
            var first = null;
            function fail(control, message, errorId) {
                setError(control, message, errorId);
                if (!first) first = control;
            }
            if (!el.title.value.trim()) fail(el.title, 'Enter the quiz title.');
            if (questions.length < LIMITS.minQ) setError(null, 'Add at least ' + LIMITS.minQ + ' questions.', 'gmf-quiz-questions-error');
            if (questions.length > LIMITS.maxQ) setError(null, 'Use no more than ' + LIMITS.maxQ + ' questions.', 'gmf-quiz-questions-error');
            // Open the first question with problems so its errors are visible.
            var broken = questions.filter(function (q) { return questionProblems(q).length; });
            if (broken.length && broken.indexOf(questions.filter(function (q) { return q.uid === expanded; })[0]) === -1) {
                expanded = broken[0].uid;
                renderQuestions();
            }
            broken.forEach(function (q) {
                var row = list.querySelector('[data-uid="' + q.uid + '"]');
                var problems = questionProblems(q);
                row.classList.add('is-invalid');
                setError(null, problems.map(function (p) { return p.message; }).join(' '), 'gmf-qb-q' + q.uid + '-error');
                problems.forEach(function (p) {
                    var control = p.field === 'text' ? row.querySelector('[data-role="text"]') : p.option ? row.querySelector('[data-uid="' + p.option.uid + '"] [data-role="option"]') : null;
                    if (control && !control.hidden) { control.classList.add('is-invalid'); control.setAttribute('aria-invalid', 'true'); }
                    if (!first) first = control && q.uid === expanded ? control : row.querySelector('[data-role="toggle"]');
                });
            });
            if (!first && questions.length < LIMITS.minQ) first = addQuestionBtn;
            var pass = whole(el.pass_score.value);
            if (pass === null || pass < 1 || pass > 100) fail(el.pass_score, 'Enter a whole number from 1 to 100.');
            var attempts = whole(el.attempts_allowed.value);
            if (attempts === null || attempts < 1) fail(el.attempts_allowed, 'Enter 1 or more attempts.');
            if (el.time_unit.value !== 'unlimited') {
                var time = whole(el.time_limit.value);
                if (time === null || time < 1 || time > 180) fail(el.time_limit, 'Enter 1–180 minutes, or choose Unlimited.');
            }
            if (whole(el.xp_reward.value) === null) fail(el.xp_reward, 'Enter a whole number of 0 or more.');
            if (whole(el.perfect_bonus.value) === null) fail(el.perfect_bonus, 'Enter a whole number of 0 or more.');
            if (!el.start_date.value) fail(el.start_date, 'Choose a start date.');
            if (!el.end_date.value) fail(el.end_date, 'Choose an end date.');
            if (el.start_date.value && el.end_date.value && el.end_date.value < el.start_date.value) fail(el.end_date, 'The end date must be on or after the start date.');
            if (first) first.focus();
            return !first && !broken.length && questions.length >= LIMITS.minQ;
        }

        // ------------------------------------------------ Load / dirty state
        function snapshot() {
            var values = ['title', 'description', 'pass_score', 'attempts_allowed', 'time_limit', 'time_unit', 'xp_reward', 'perfect_bonus', 'start_date', 'end_date', 'badge'].map(function (name) { return el[name].value; });
            values.push(el.leaderboard.checked);
            values.push(questions.map(function (q) {
                return [q.text, q.options.map(function (o) { return o.text; }), q.options.map(function (o) { return o.uid; }).indexOf(q.correct)];
            }));
            return JSON.stringify(values);
        }

        function load(quiz, nextMode) {
            mode = nextMode;
            editingId = mode === 'edit' && quiz ? quiz.id : null;
            locked = mode === 'edit' && quiz && quiz.locked ? quiz.locked : [];
            modal.querySelector('#gmf-modal-quiz-title').textContent = MODES[mode].title;
            modal.querySelector('#gmf-modal-quiz-subtitle').textContent = MODES[mode].subtitle;
            saveBtn.textContent = MODES[mode].button;
            el.title.value = quiz ? quiz.title : '';
            el.description.value = quiz ? quiz.description : '';
            el.pass_score.value = quiz ? quiz.pass_score : 70;
            el.attempts_allowed.value = quiz ? quiz.attempts_allowed : 3;
            el.time_unit.value = quiz && quiz.time_limit === null ? 'unlimited' : 'min';
            el.time_limit.value = quiz ? (quiz.time_limit === null ? '' : quiz.time_limit) : 5;
            el.xp_reward.value = quiz ? quiz.xp_reward : 100;
            el.perfect_bonus.value = quiz ? quiz.perfect_bonus : 50;
            el.start_date.value = quiz && quiz.start_date ? quiz.start_date : today;
            el.end_date.value = quiz && quiz.end_date ? quiz.end_date : addDays(today, 60);
            el.badge.value = quiz && quiz.badge ? quiz.badge : '';
            el.leaderboard.checked = quiz ? quiz.leaderboard !== false : true;
            questions = quiz && quiz.questions && quiz.questions.length
                ? quiz.questions.map(function (q) { return newQuestion(q.prompt, q.options, q.correct); })
                : [newQuestion('', ['', ''], 0), newQuestion('', ['', ''], 0)];
            expanded = questions[0].uid;
            view = 'question';
            [].forEach.call(form.querySelectorAll('[data-gmf-qb-view]'), function (b) {
                var on = b.getAttribute('data-gmf-qb-view') === view;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            clearAll();
            renderQuestions();
            renderPreview();
            applyLocks();
            pristine = snapshot();
        }

        // Capture phase: fill the builder before the shared modal handler opens it.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal="' + modal.id + '"]');
            if (!opener) return;
            var row = opener.closest('[data-gmf-quiz-row]');
            if (!row) { load(null, 'create'); return; }
            var quiz = JSON.parse(row.getAttribute('data-gmf-quiz'));
            if (opener.getAttribute('data-gmf-quiz-action') === 'duplicate') load(Object.assign({}, quiz, { title: quiz.title + ' (Copy)', locked: [] }), 'create');
            else load(quiz, 'edit');
        }, true);

        // X / Cancel: confirm before discarding changes (the modal is static,
        // so the backdrop and Escape never close it).
        modal.addEventListener('gmf:modal-close-request', function (event) {
            if (!discardModal || snapshot() === pristine) return;
            event.preventDefault();
            window.Gamification.openModal(discardModal.id);
        });
        if (discardModal) {
            discardModal.querySelector('[data-gmf-qb-discard]').addEventListener('click', function () {
                window.Gamification.closeModal(discardModal);
                window.Gamification.closeModal(modal);
                load(null, 'create');
            });
        }

        // ------------------------------------------------ Events
        form.addEventListener('input', function (event) {
            var target = event.target;
            var q = target.closest('[data-gmf-qb-questions]') ? questionFor(target) : null;
            if (q) {
                var role = target.getAttribute('data-role');
                if (role === 'text') {
                    q.text = target.value;
                    var summary = list.querySelector('[data-uid="' + q.uid + '"] [data-role="summary"]');
                    summary.textContent = q.text.trim() || 'Untitled question';
                    summary.classList.toggle('is-empty', !q.text.trim());
                } else if (role === 'option') {
                    optionFor(q, target).text = target.value;
                }
            }
            if (target.classList.contains('is-invalid')) clearError(target);
            if (target === el.start_date || target === el.end_date) { clearError(el.start_date); clearError(el.end_date); }
            renderPreview();
        });
        form.addEventListener('change', function (event) {
            var target = event.target;
            if (target.getAttribute('data-role') === 'correct') {
                var q = questionFor(target);
                q.correct = optionFor(q, target).uid;
            }
            if (target === el.time_unit && target.value === 'unlimited') clearError(el.time_limit);
            renderPreview();
        });
        form.addEventListener('submit', function (event) { event.preventDefault(); });

        form.addEventListener('click', function (event) {
            var viewBtn = event.target.closest('[data-gmf-qb-view]');
            if (viewBtn) {
                view = viewBtn.getAttribute('data-gmf-qb-view');
                [].forEach.call(form.querySelectorAll('[data-gmf-qb-view]'), function (b) {
                    var on = b === viewBtn;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                renderPreview();
                return;
            }
            var control = event.target.closest('button[data-role]');
            if (!control || !list.contains(control)) return;
            var q = questionFor(control);
            var role = control.getAttribute('data-role');
            if (role === 'toggle') {
                expanded = expanded === q.uid ? null : q.uid;
                renderQuestions('[data-uid="' + q.uid + '"] ' + (expanded ? '[data-role="text"]' : '[data-role="toggle"]'));
                renderPreview();
            } else if (role === 'remove-question' && questions.length > LIMITS.minQ) {
                var at = questions.indexOf(q);
                questions.splice(at, 1);
                if (expanded === q.uid) expanded = null;
                var next = questions[Math.min(at, questions.length - 1)];
                renderQuestions('[data-uid="' + next.uid + '"] [data-role="toggle"]');
                renderPreview();
            } else if (role === 'add-option' && q.options.length < LIMITS.maxO) {
                var o = { uid: ++uid, text: '' };
                q.options.push(o);
                renderQuestions('[data-uid="' + o.uid + '"] [data-role="option"]');
                renderPreview();
            } else if (role === 'remove-option' && q.options.length > LIMITS.minO) {
                var option = optionFor(q, control);
                var idx = q.options.indexOf(option);
                q.options.splice(idx, 1);
                if (q.correct === option.uid) q.correct = q.options[0].uid;
                var focus = q.options[Math.min(idx, q.options.length - 1)];
                renderQuestions('[data-uid="' + focus.uid + '"] [data-role="option"]');
                renderPreview();
            }
        });

        addQuestionBtn.addEventListener('click', function () {
            if (questions.length >= LIMITS.maxQ) return;
            var q = newQuestion('', ['', ''], 0);
            questions.push(q);
            expanded = q.uid;
            form.querySelector('#gmf-quiz-questions-error').hidden = true;
            renderQuestions('[data-uid="' + q.uid + '"] [data-role="text"]');
            renderPreview();
        });

        // Keyboard reorder: Alt + ArrowUp / ArrowDown on a question header.
        list.addEventListener('keydown', function (event) {
            if (!event.altKey || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') || !event.target.closest('[data-role="toggle"]')) return;
            event.preventDefault();
            var q = questionFor(event.target);
            moveQuestion(q, questions.indexOf(q) + (event.key === 'ArrowUp' ? -1 : 1));
        });

        // Drag to reorder (native HTML5 drag and drop, started from the handle).
        list.addEventListener('mousedown', function (event) {
            var handle = event.target.closest('[data-gmf-qb-drag]');
            if (handle && !isLocked('questions')) handle.closest('.gmf-qb-question').setAttribute('draggable', 'true');
        });
        document.addEventListener('mouseup', function () {
            if (dragging) return;
            [].forEach.call(list.querySelectorAll('[draggable]'), function (row) { row.removeAttribute('draggable'); });
        });
        list.addEventListener('dragstart', function (event) {
            if (!event.target.classList || !event.target.classList.contains('gmf-qb-question')) return;
            dragging = questionFor(event.target);
            event.dataTransfer.effectAllowed = 'move';
            try { event.dataTransfer.setData('text/plain', ''); } catch (e) { /* older browsers */ }
            event.target.classList.add('is-dragging');
        });
        list.addEventListener('dragover', function (event) {
            if (!dragging) return;
            event.preventDefault();
            var over = event.target.closest('.gmf-qb-question');
            var node = list.querySelector('.gmf-qb-question[data-uid="' + dragging.uid + '"]');
            if (!over || over === node) return;
            var rect = over.getBoundingClientRect();
            list.insertBefore(node, event.clientY > rect.top + rect.height / 2 ? over.nextSibling : over);
        });
        list.addEventListener('dragend', function () {
            if (!dragging) return;
            var moved = dragging;
            dragging = null;
            var order = [].map.call(list.children, function (row) { return Number(row.getAttribute('data-uid')); });
            questions.sort(function (a, b) { return order.indexOf(a.uid) - order.indexOf(b.uid); });
            renderQuestions('[data-uid="' + moved.uid + '"] [data-role="toggle"]');
            renderPreview();
        });

        // Server field => [control, error element id].
        var FIELD_CONTROLS = {
            title: [el.title], questions: [null, 'gmf-quiz-questions-error'], pass_score: [el.pass_score], attempts_allowed: [el.attempts_allowed],
            time_limit: [el.time_limit], xp_reward: [el.xp_reward], perfect_bonus: [el.perfect_bonus], start_date: [el.start_date], end_date: [el.end_date]
        };

        var saving = false;
        saveBtn.addEventListener('click', function () {
            if (saving || !validate()) return;
            var fields = {
                op: 'save', id: editingId, title: el.title.value.trim(), description: el.description.value.trim(),
                questions: JSON.stringify(questions.map(function (q) {
                    return { prompt: q.text.trim(), options: q.options.map(function (o) { return o.text.trim(); }), correct: q.options.map(function (o) { return o.uid; }).indexOf(q.correct) };
                })),
                pass_score: el.pass_score.value, attempts_allowed: el.attempts_allowed.value, time_unit: el.time_unit.value,
                time_limit: el.time_unit.value === 'unlimited' ? '' : el.time_limit.value, xp_reward: el.xp_reward.value, perfect_bonus: el.perfect_bonus.value,
                start_date: el.start_date.value, end_date: el.end_date.value, badge: el.badge.value, leaderboard: el.leaderboard.checked
            };
            saving = true;
            saveBtn.disabled = true;
            catalogPost(card, fields).then(function (result) {
                saving = false;
                saveBtn.disabled = false;
                var body = result.body || {};
                if (body.ok) {
                    pristine = snapshot();
                    window.Gamification.closeModal(modal);
                    document.dispatchEvent(new CustomEvent('gmf:quizzes-updated', { detail: body }));
                    window.Gamification.toast({ type: 'success', title: body.message || MODES[mode].toast });
                    return;
                }
                var first = null;
                Object.keys(body.fields || {}).forEach(function (field) {
                    var target = FIELD_CONTROLS[field];
                    if (!target) return;
                    setError(target[0], body.fields[field], target[1]);
                    if (!first) first = target[0];
                });
                if (first) first.focus();
                catalogFailed(result, mode === 'edit' ? 'Quiz not saved' : 'Quiz not created');
            });
        });

        load(null, 'create');
    }

    // ------------------------------------------------ Shared ledger helpers
    // Used by Activity / Transactions and the Event Log.
    var SHORT_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    // '2026-09-19 09:14' -> '19 Sep 2026, 09:14' (zero-padded day, as elsewhere)
    function friendlyDateTime(at) {
        var m = /^(\d{4})-(\d{2})-(\d{2})\s+(\d{2}:\d{2})/.exec(at || '');
        return m ? m[3] + ' ' + SHORT_MONTHS[+m[2] - 1] + ' ' + m[1] + ', ' + m[4] : at;
    }

    // Client-side CSV download (Phase 2: no server export endpoint).
    function downloadCsv(filename, header, rows) {
        function cell(value) {
            var text = value === null || value === undefined ? '' : String(value);
            return /[",\n]/.test(text) ? '"' + text.replace(/"/g, '""') + '"' : text;
        }
        var lines = [header.map(cell).join(',')].concat(rows.map(function (row) { return row.map(cell).join(','); }));
        var blob = new Blob([lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
    }

    // ------------------------------------------------ Activity / Transactions
    // The auditable ledger (M8a): the tenant's persisted reward records,
    // searched, filtered, sorted, paged and exported by the server (GET
    // form, links, op=export). Here: re-submitting the filter form, the
    // read-only Inspect dialog (op=inspect - details decided server-side)
    // and the row menus (learner profile link, copy the reference).
    function initTransactionsLedger() {
        var card = document.querySelector('[data-gmf-ledger]');
        if (!card) return;
        var table = card.querySelector('[data-gmf-ledger-table]');
        var form = card.querySelector('[data-gmf-ledger-filters]');
        var esc = window.Gamification.escapeHtml;
        var rowMenu = getRowMenu();
        var endpoint = card.getAttribute('data-gmf-inspect-endpoint');

        // Filters are a GET form (M8a): the server searches, filters, sorts
        // and pages. A changed select or date re-submits it; search submits
        // on Enter. The page always restarts at 1 (the form has no page).
        ['gmf-ledger-status', 'gmf-ledger-type', 'gmf-ledger-from', 'gmf-ledger-to', 'gmf-ledger-sort'].forEach(function (id) {
            document.getElementById(id).addEventListener('change', function () { form.submit(); });
        });

        // ------------------------------------------------ Header "..." menu (links)
        var moreBtn = card.querySelector('[data-gmf-ledger-more]');
        moreBtn.parentElement.addEventListener('click', function (event) {
            if (event.target.closest('[data-gmf-ledger-more]')) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(moreBtn);
            }
        });

        if (!table) return;

        // ------------------------------------------------ Inspect (server details) + row menus
        var modal = document.getElementById('gmf-modal-transaction');
        function inspect(row) {
            fetch(endpoint + '&key=' + encodeURIComponent(row.getAttribute('data-gmf-transaction-key')), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json().then(function (body) { return { status: r.status, body: body }; }); })
                .then(function (result) {
                    if (result.status !== 200 || !result.body.ok) {
                        window.Gamification.toast({ type: 'error', title: 'Transaction not found', message: (result.body && result.body.error) || 'This transaction could not be loaded.' });
                        return;
                    }
                    var t = result.body.transaction;
                    modal.querySelector('#gmf-modal-transaction-subtitle').textContent = 'Transaction ' + t.id + ' · ' + friendlyDateTime(t.at);
                    modal.querySelector('[data-gmf-transaction-initials]').textContent = t.initials;
                    modal.querySelector('[data-gmf-transaction-learner]').textContent = t.learner;
                    // Reward and status reuse the row's own pills, so the dialog and
                    // the table always share one visual language.
                    modal.querySelector('[data-gmf-transaction-facts]').innerHTML = result.body.facts.map(function (pair) {
                        var value = pair[0] === 'Reward' ? row.querySelector('.gmf-reward-pill').outerHTML
                            : pair[0] === 'Status' ? row.querySelector('[data-label="Status"] .gmf-chip').outerHTML : esc(pair[1]);
                        return '<div><dt>' + esc(pair[0]) + '</dt><dd>' + value + '</dd></div>';
                    }).join('');
                    // Only conditions a record actually persisted are listed; none are claimed otherwise.
                    var conditions = result.body.conditions || [];
                    modal.querySelector('.gmf-transaction-conditions').hidden = !conditions.length;
                    modal.querySelector('[data-gmf-transaction-conditions]').innerHTML = conditions.map(function (c) { return '<li>' + esc(c) + '</li>'; }).join('');
                    window.Gamification.refreshIcons();
                    window.Gamification.openModal(modal.id);
                })
                .catch(function () {
                    window.Gamification.toast({ type: 'error', title: 'Transaction not loaded', message: 'Please try again.' });
                });
        }

        table.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var row = event.target.closest('tr[data-gmf-transaction-row]');
            if (!row) return;
            if (event.target.closest('[data-gmf-transaction-inspect]')) inspect(row);
            else if (event.target.closest('[data-gmf-transaction-copy]')) {
                rowMenu.close();
                var id = row.getAttribute('data-gmf-transaction-id');
                if (navigator.clipboard) navigator.clipboard.writeText(id).catch(function () {});
                row.querySelector('[data-gmf-row-menu-trigger]').focus();
                window.Gamification.toast({ type: 'success', icon: 'copy', title: 'Transaction ID copied', message: 'Transaction ' + id + ' is on your clipboard.' });
            }
        });
    }

    // ------------------------------------------------------------ Event Log
    // Diagnostic view of observed LMS events and their evaluation: search
    // (event, learner, context, rules, result), event type, result and
    // date-range filters, sorting and paging over each row's data-gmf-event
    // JSON (GamificationMockData::eventLog()). Export downloads the filtered
    // rows as CSV (shared downloadCsv). Inspect opens the read-only Event
    // Details dialog, including the raw mock payload. Phase 2 mock data -
    // no real LMS events are subscribed to.
    function initEventLog() {
        var table = document.querySelector('[data-gmf-eventlog-table]');
        if (!table) return;
        var tbody = table.querySelector('tbody');
        var esc = window.Gamification.escapeHtml;
        var f = {
            search: document.getElementById('gmf-eventlog-search'),
            type: document.getElementById('gmf-eventlog-type'),
            result: document.getElementById('gmf-eventlog-result'),
            from: document.getElementById('gmf-eventlog-from'),
            to: document.getElementById('gmf-eventlog-to'),
            sort: document.getElementById('gmf-eventlog-sort'),
        };
        var wrap = document.querySelector('[data-gmf-eventlog-wrap]');
        var empty = document.querySelector('[data-gmf-eventlog-empty]');
        var count = document.querySelector('[data-gmf-eventlog-count]');
        var pager = document.querySelector('[data-gmf-eventlog-pager]');
        var perPage = parseInt(table.getAttribute('data-per-page'), 10) || 8;
        var rowMenu = getRowMenu();
        var rows = [].slice.call(tbody.querySelectorAll('tr[data-gmf-event-row]'));
        var page = 1;
        var matched = rows;

        function data(row) {
            if (!row.gmfData) row.gmfData = JSON.parse(row.getAttribute('data-gmf-event'));
            return row.gmfData;
        }

        function haystack(e) {
            return [e.event, e.learner, e.department,
                e.context.map(function (c) { return c[0] + ' ' + c[1]; }).join(' '),
                e.rules.map(function (r) { return r.name; }).join(' '),
                e.result.label, e.result.note, e.result.rewards.join(' ')].join(' ').toLowerCase();
        }

        function render() {
            var query = f.search.value.trim().toLowerCase();
            rows.sort(function (a, b) {
                return f.sort.value === 'oldest' ? data(a).at.localeCompare(data(b).at) : data(b).at.localeCompare(data(a).at);
            }).forEach(function (row) { tbody.appendChild(row); });
            matched = rows.filter(function (row) {
                var e = data(row);
                var day = e.at.slice(0, 10);
                return (!f.type.value || e.category === f.type.value)
                    && (!f.result.value || e.result.status === f.result.value)
                    && (!f.from.value || day >= f.from.value)
                    && (!f.to.value || day <= f.to.value)
                    && (!query || haystack(e).indexOf(query) !== -1);
            });
            var pages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > pages) page = pages;
            var start = (page - 1) * perPage;
            var visible = matched.slice(start, start + perPage);
            rows.forEach(function (row) { row.hidden = visible.indexOf(row) === -1; });
            count.textContent = matched.length
                ? 'Showing ' + (start + 1) + '–' + (start + visible.length) + ' of ' + matched.length.toLocaleString('en-US') + (matched.length === 1 ? ' event' : ' events')
                : 'Showing 0 of 0 events';
            wrap.hidden = matched.length === 0;
            empty.hidden = matched.length !== 0;
            renderPager(pager, page, pages);
        }

        function reset() {
            ['search', 'type', 'result', 'from', 'to'].forEach(function (key) { f[key].value = ''; });
            f.sort.value = 'newest';
            page = 1;
            render();
            f.search.focus();
        }

        f.search.addEventListener('input', function () { page = 1; render(); });
        ['type', 'result', 'from', 'to', 'sort'].forEach(function (key) {
            f[key].addEventListener('change', function () { page = 1; render(); });
        });
        pager.addEventListener('click', function (event) {
            var btn = event.target.closest('button[data-page]');
            if (!btn || btn.disabled) return;
            page = parseInt(btn.getAttribute('data-page'), 10);
            render();
        });
        document.addEventListener('click', function (event) {
            if (event.target.closest('[data-gmf-eventlog-reset]')) reset();
        });

        document.querySelector('[data-gmf-eventlog-export]').addEventListener('click', function () {
            downloadCsv('gamification-event-log.csv',
                ['Event ID', 'Event', 'Event type', 'Learner', 'Department', 'Context', 'Rules evaluated', 'Result', 'Rewards / note', 'Tenant', 'When'],
                matched.map(function (row) {
                    var e = data(row);
                    return [e.reference, e.event, e.category, e.learner, e.department,
                        e.context.map(function (c) { return c[0] + ': ' + c[1]; }).join('; '),
                        e.rules.map(function (r) { return r.name; }).join('; ') || 'No matching rule',
                        e.result.label, e.result.rewards.length ? e.result.rewards.join('; ') : e.result.note, e.tenant, e.at];
                }));
            window.Gamification.toast({ type: 'success', icon: 'download', title: matched.length + (matched.length === 1 ? ' event' : ' events') + ' exported', message: 'CSV of the current filters.' });
        });

        var moreBtn = document.querySelector('[data-gmf-eventlog-more]');
        moreBtn.parentElement.addEventListener('click', function (event) {
            if (event.target.closest('[data-gmf-eventlog-more]')) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(moreBtn);
                return;
            }
            if (event.target.closest('[data-gmf-eventlog-menu="reset"]')) {
                rowMenu.close();
                reset();
            }
        });

        // ------------------------------------------------ Event Details
        var modal = document.getElementById('gmf-modal-event');
        var OUTCOME = { matched: ['granted', 'Matched'], not_matched: ['skipped', 'Not matched'], disabled: ['disabled', 'Rule disabled'] };

        function facts(pairs) {
            return pairs.map(function (p) { return '<div><dt>' + esc(p[0]) + '</dt><dd>' + p[1] + '</dd></div>'; }).join('');
        }

        function inspect(row) {
            var e = data(row);
            modal.querySelector('#gmf-modal-event-subtitle').textContent = e.event + ' · ' + friendlyDateTime(e.at);
            modal.querySelector('[data-gmf-event-facts]').innerHTML = facts([
                ['Event name', '<code class="gmf-event-pill">' + esc(e.event) + '</code>'],
                ['Event ID', esc(e.reference)],
                ['Timestamp', esc(e.at)],
                ['Tenant', esc(e.tenant)],
            ]);
            modal.querySelector('[data-gmf-event-initials]').textContent = e.initials;
            modal.querySelector('[data-gmf-event-learner]').textContent = e.learner;
            modal.querySelector('[data-gmf-event-department]').textContent = e.department;
            modal.querySelector('[data-gmf-event-context]').innerHTML = facts(e.context.map(function (c) { return [c[0], esc(c[1])]; }));
            modal.querySelector('[data-gmf-event-rules]').innerHTML = e.rules.length ? e.rules.map(function (r) {
                var o = OUTCOME[r.outcome] || ['disabled', r.outcome];
                return '<div class="gmf-event-rule"><div class="gmf-event-rule__head"><strong>' + esc(r.name) + '</strong>' +
                    '<span class="gmf-chip gmf-chip--dot gmf-chip--status-' + o[0] + '">' + esc(o[1]) + '</span></div>' +
                    '<ul>' + r.conditions.map(function (c) { return '<li>' + esc(c) + '</li>'; }).join('') + '</ul></div>';
            }).join('') : '<p class="gmf-event-none">No matching rule - no rule applies to this event.</p>';
            // Outcome: the row's own result pills (same visual language as
            // the table), then any further rewards or the explanatory note.
            var outcome = modal.querySelector('[data-gmf-event-outcome]');
            outcome.innerHTML = '';
            outcome.appendChild(row.querySelector('.gmf-eventlog-result').cloneNode(true));
            var detail = e.result.rewards.length > 1 ? 'Also granted: ' + e.result.rewards.slice(1).join(', ') : e.result.note;
            if (detail) {
                var p = document.createElement('p');
                p.textContent = detail;
                outcome.appendChild(p);
            }
            modal.querySelector('[data-gmf-event-raw]').textContent = JSON.stringify(e.raw, null, 2);
            modal.querySelector('.gmf-event-raw').open = false;
            window.Gamification.openModal(modal.id);
        }

        table.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var row = event.target.closest('tr[data-gmf-event-row]');
            if (!row) return;
            if (event.target.closest('[data-gmf-event-inspect]')) inspect(row);
            else if (event.target.closest('[data-gmf-event-filter-type]')) {
                rowMenu.close();
                f.type.value = data(row).category;
                page = 1;
                render();
                f.type.focus();
            } else if (event.target.closest('[data-gmf-event-copy]')) {
                rowMenu.close();
                var id = data(row).reference;
                if (navigator.clipboard) navigator.clipboard.writeText(id).catch(function () {});
                row.querySelector('[data-gmf-row-menu-trigger]').focus();
                window.Gamification.toast({ type: 'success', icon: 'copy', title: 'Event ID copied', message: 'Event ' + id + ' is on your clipboard.' });
            }
        });

        render();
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

    // ------------------------------------------------------- Learners (admin)
    // Directory (M8a: the server searches, filters by level and pages - a
    // GET form and links) beside the selected learner's profile. Clicking a
    // row or View fetches that learner's profile (op=profile; the server
    // decides it, including whether the learner belongs to this
    // organisation) and redraws it; profile tabs are ARIA tabs. The six
    // manual operations share one static dialog - a reason is required,
    // removals show a warning and a red confirm - and are saved by the server
    // since M8b (POST + manage + CSRF, one submission token per opened dialog,
    // one request at a time); the answer carries the refreshed profile.
    function initLearnersAdmin() {
        var table = document.querySelector('[data-gmf-learners-table]');
        var filters = document.querySelector('[data-gmf-learners-filters]');
        var profileCard = document.querySelector('[data-gmf-learner-profile]');
        // The directory is server-side (M8a): search, level and pages are a
        // GET form and links. Changing the level re-submits the form.
        if (filters) {
            document.getElementById('gmf-learners-level').addEventListener('change', function () { filters.submit(); });
        }
        if (!table || !profileCard) return;
        var esc = window.Gamification.escapeHtml;
        var profile = JSON.parse(profileCard.getAttribute('data-profile'));
        var endpoint = profileCard.getAttribute('data-profile-endpoint');
        var rows = [].slice.call(table.querySelectorAll('tbody tr[data-gmf-learner-row]'));
        var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var loading = 0;

        function number(n) {
            return Number(n).toLocaleString('en-US');
        }

        // ------------------------------------------------ Profile
        function shortDate(iso) {
            var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
            return m ? Number(m[3]) + ' ' + MONTHS[+m[2] - 1] : '';
        }

        function setText(key, text) {
            [].forEach.call(profileCard.querySelectorAll('[data-lp="' + key + '"]'), function (node) { node.textContent = text; });
        }

        function setList(key, html) {
            [].forEach.call(profileCard.querySelectorAll('[data-lp-list="' + key + '"]'), function (node) { node.innerHTML = html; });
        }

        function setPresence(key, any) {
            [].forEach.call(profileCard.querySelectorAll('[data-lp-has="' + key + '"]'), function (node) { node.hidden = !any; });
            [].forEach.call(profileCard.querySelectorAll('[data-lp-none="' + key + '"]'), function (node) { node.hidden = any; });
        }

        function badgeItems(p) {
            if (!p.badges.length) return '<li class="gmf-lp-empty">No badges earned yet.</li>';
            return p.badges.map(function (b) {
                return '<li class="gmf-lp-badge"><span class="gmf-lp-badge__icon gmf-pastel-' + esc(b.tone) + '" data-cb-lucide="' + esc(b.icon) + '" aria-hidden="true"></span>' +
                    '<strong>' + esc(b.name) + '</strong><small>Earned ' + esc(shortDate(b.earned_at)) + '</small></li>';
            }).join('');
        }

        function progressItems(list) {
            if (!list.length) return '<li class="gmf-lp-empty">No achievements yet.</li>';
            return list.map(function (a) {
                var pct = a.target ? Math.min(100, Math.round(a.current / a.target * 100)) : 0;
                return '<li' + (pct === 100 ? ' class="is-complete"' : '') + '><span class="gmf-lp-progress__name">' + esc(a.name) + '</span>' +
                    '<span class="gmf-poll-bars__track" role="progressbar" aria-label="' + esc(a.name) + '" aria-valuemin="0" aria-valuemax="' + a.target + '" aria-valuenow="' + a.current + '"><span class="gmf-poll-bars__fill" style="width:' + pct + '%"></span></span>' +
                    '<span class="gmf-lp-progress__value">' + a.current + ' / ' + a.target + '</span></li>';
            }).join('');
        }

        function transactionRows(list) {
            if (!list.length) return '<tr><td colspan="3" class="gmf-muted-ink">No transactions yet.</td></tr>';
            return list.map(function (t) {
                return '<tr><td data-label="Reward">' + esc(t.reward) + '</td><td data-label="Source">' + esc(t.source) + '</td><td data-label="Date" class="gmf-lp-table__date">' + esc(t.at) + '</td></tr>';
            }).join('');
        }

        function renderProfile() {
            var p = profile;
            setText('initials', p.initials);
            setText('name', p.name);
            setText('email', p.email);
            var email = profileCard.querySelector('[data-lp="email"]');
            email.hidden = !p.email;
            email.setAttribute('href', p.email ? 'mailto:' + p.email : '#');
            setText('status', p.status);
            var status = profileCard.querySelector('[data-lp="status"]');
            status.classList.toggle('gmf-chip--status-active', p.active);
            status.classList.toggle('gmf-chip--status-disabled', !p.active);
            var next = p.next_level;
            var level = p.level;
            setText('level-title', level ? 'Level ' + level.number : 'No level yet');
            setText('level-name', level ? level.name : '');
            setText('level-xp', next ? number(p.xp) + ' / ' + window.Gamification.formatPoints(next.min_xp) : window.Gamification.formatPoints(p.xp) + (level ? ' · top level' : ''));
            setText('level-xp-long', next ? number(p.xp) + ' / ' + window.Gamification.formatPoints(next.min_xp) : window.Gamification.formatPoints(p.xp));
            setText('level-label', level ? 'Level ' + level.number + ' — ' + level.name : 'No level yet');
            setText('level-next', next ? window.Gamification.formatPoints(p.remaining) + ' to Level ' + next.number : (level ? 'Highest level reached' : ''));
            [].forEach.call(profileCard.querySelectorAll('[data-lp-bar]'), function (bar) { bar.style.width = p.percent + '%'; });
            // Streaks (S5): derived server-side from the day records; absent while the Streaks module is off.
            if (profileCard.querySelector('[data-lp="streak"]')) {
                var st = p.streak;
                if (!st || !st.tracked) {
                    setText('streak', '0 days');
                    setText('longest', 'No qualifying activity yet');
                } else {
                    setText('streak', st.current + (st.current === 1 ? ' day' : ' days'));
                    setText('longest', (st.at_risk ? 'At risk · ' : '') + 'Longest ' + st.longest + (st.longest === 1 ? ' day' : ' days') + ' · Last ' + st.last_day_label);
                }
            }
            setText('badges-earned', String(p.badges_earned));
            setText('badges-progress', 'of ' + p.badges_available + ' available');
            setText('achievements-earned', String(p.achievements_earned));
            setText('achievements-progress', p.achievements_in_progress + ' in progress');
            setText('badges-link', 'View all (' + p.badges_earned + ')');
            setText('achievements-link', 'View all (' + p.achievement_progress.length + ')');
            setText('badges-summary', p.badges_earned + (p.badges_earned === 1 ? ' badge' : ' badges') + ' earned of ' + p.badges_available + ' available. The most recent are shown first.');
            setText('achievements-summary', p.achievements_earned + (p.achievements_earned === 1 ? ' achievement' : ' achievements') + ' unlocked · ' + p.achievements_in_progress + ' in progress.');
            setText('transactions-summary', p.transactions_total > p.transactions.length
                ? 'The latest ' + p.transactions.length + ' of ' + number(p.transactions_total) + ' transactions. Search the learner on Activity / Transactions for the full history.'
                : number(p.transactions_total) + (p.transactions_total === 1 ? ' transaction.' : ' transactions.'));
            setList('badges', badgeItems(p));
            setList('achievements-short', progressItems(p.achievement_progress.slice(0, 3)));
            setList('achievements', progressItems(p.achievement_progress));
            setList('transactions-short', transactionRows(p.transactions.slice(0, 4)));
            setList('transactions', transactionRows(p.transactions));
            setList('challenges', p.challenges.map(function (c) {
                return '<tr><td data-label="Challenge">' + esc(c.title) + '</td><td data-label="Progress">' + esc(c.progress) + '</td><td data-label="Status">' + esc(c.status) + '</td><td data-label="Date" class="gmf-lp-table__date">' + esc(c.at) + '</td></tr>';
            }).join(''));
            setPresence('challenges', p.challenges.length > 0);
            setList('quizzes', p.quizzes.map(function (q) {
                return '<tr><td data-label="Quiz">' + esc(q.title) + '</td><td data-label="Attempts">' + number(q.attempts) + '</td><td data-label="Best score">' + esc(q.best) + '</td><td data-label="Status">' + esc(q.status) + '</td><td data-label="Last attempt" class="gmf-lp-table__date">' + esc(q.at) + '</td></tr>';
            }).join(''));
            setPresence('quizzes', p.quizzes.length > 0);
            [].forEach.call(profileCard.querySelectorAll('[data-cb-lucide]'), function (node) { setLucideIcon(node, node.getAttribute('data-cb-lucide')); });
        }

        function markSelected(id) {
            rows.forEach(function (row) {
                var on = row.getAttribute('data-gmf-learner-row') === String(id);
                row.classList.toggle('is-selected', on);
                if (on) row.setAttribute('aria-current', 'true');
                else row.removeAttribute('aria-current');
            });
        }

        // Selecting a learner fetches that learner's profile (the server
        // checks the learner belongs to this organisation).
        function select(id, href, focusProfile) {
            var ticket = ++loading;
            profileCard.setAttribute('aria-busy', 'true');
            fetch(endpoint + '&id=' + encodeURIComponent(id), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json().then(function (body) { return { status: r.status, body: body }; }); })
                .then(function (result) {
                    if (ticket !== loading) return;
                    profileCard.removeAttribute('aria-busy');
                    if (result.status !== 200 || !result.body.ok) {
                        window.Gamification.toast({ type: 'error', title: 'Learner not found', message: (result.body && result.body.error) || 'This learner could not be loaded.' });
                        return;
                    }
                    profile = result.body.profile;
                    markSelected(profile.id);
                    showTab('overview', false);
                    renderProfile();
                    if (href && window.history.replaceState) window.history.replaceState(null, '', href);
                    if (focusProfile) {
                        var heading = profileCard.querySelector('#gmf-lp-name');
                        heading.setAttribute('tabindex', '-1');
                        heading.focus({ preventScroll: window.innerWidth > 1100 });
                    }
                })
                .catch(function () {
                    if (ticket !== loading) return;
                    profileCard.removeAttribute('aria-busy');
                    window.Gamification.toast({ type: 'error', title: 'Profile not loaded', message: 'Please try again.' });
                });
        }

        table.addEventListener('click', function (event) {
            var row = event.target.closest('tr[data-gmf-learner-row]');
            if (!row || event.ctrlKey || event.metaKey || event.shiftKey || event.button > 0) return; // a new tab follows the link
            var link = row.querySelector('[data-gmf-learner-view]');
            event.preventDefault();
            select(row.getAttribute('data-gmf-learner-row'), link ? link.getAttribute('href') : null, !!event.target.closest('[data-gmf-learner-view]'));
        });

        // ------------------------------------------------ Profile tabs
        var tabs = [].slice.call(profileCard.querySelectorAll('[data-gmf-lp-tab]'));
        function showTab(key, focus) {
            tabs.forEach(function (tab) {
                var on = tab.getAttribute('data-gmf-lp-tab') === key;
                tab.classList.toggle('is-active', on);
                tab.setAttribute('aria-selected', on ? 'true' : 'false');
                tab.setAttribute('tabindex', on ? '0' : '-1');
                if (on && focus) tab.focus();
            });
            [].forEach.call(profileCard.querySelectorAll('[data-gmf-lp-panel]'), function (panel) {
                panel.hidden = panel.getAttribute('data-gmf-lp-panel') !== key;
            });
        }
        profileCard.addEventListener('click', function (event) {
            var tab = event.target.closest('[data-gmf-lp-tab]');
            if (tab) { showTab(tab.getAttribute('data-gmf-lp-tab'), false); return; }
            var link = event.target.closest('[data-gmf-lp-goto]');
            if (link) showTab(link.getAttribute('data-gmf-lp-goto'), true);
        });
        profileCard.querySelector('[role="tablist"]').addEventListener('keydown', function (event) {
            var i = tabs.indexOf(document.activeElement);
            if (i === -1) return;
            var next = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            showTab(tabs[(next + tabs.length) % tabs.length].getAttribute('data-gmf-lp-tab'), true);
        });

        // ------------------------------------------------ Manual adjustments
        var adjustModal = document.getElementById('gmf-modal-learner-adjust');
        var adjustForm = adjustModal.querySelector('[data-gmf-learner-adjust]');
        var confirmBtn = adjustModal.querySelector('[data-gmf-adjust-confirm]');
        var POINTS = window.Gamification.pointLabel(2); // tenant terminology (Settings)
        var options = { badge: JSON.parse(adjustForm.getAttribute('data-badges')), achievement: JSON.parse(adjustForm.getAttribute('data-achievements')) };
        var ACTIONS = {
            award_xp: { op: 'award_xp', title: 'Award ' + POINTS, field: 'amount', confirm: 'Award ' + POINTS },
            deduct_xp: { op: 'deduct_xp', title: 'Deduct ' + POINTS, field: 'amount', confirm: 'Deduct ' + POINTS, destructive: true },
            award_badge: { op: 'award_badge', title: 'Award Badge', field: 'badge', confirm: 'Award Badge' },
            revoke_badge: { op: 'revoke_badge', title: 'Revoke Badge', field: 'badge', confirm: 'Revoke Badge', destructive: true },
            award_achievement: { op: 'award_achievement', title: 'Award Achievement', field: 'achievement', confirm: 'Award Achievement' },
            revoke_achievement: { op: 'revoke_achievement', title: 'Revoke Achievement', field: 'achievement', confirm: 'Revoke Achievement', destructive: true },
        };
        var current = null;
        var submission = null; // one token per opened dialog: a retried or double submit is recognised by the server
        var busy = false;

        function newToken() {
            var bytes = new Uint8Array(16);
            window.crypto.getRandomValues(bytes);
            return [].map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
        }

        // What the picker offers (the server checks every choice again): awards list the
        // catalog, revokes list what the learner holds / has unlocked.
        function choices(action, p) {
            if (action.op === 'revoke_badge') return p.badges.map(function (b) { return { id: b.id, name: b.name }; });
            if (action.op === 'revoke_achievement') return p.achievement_progress.filter(function (a) { return a.state === 'earned'; }).map(function (a) { return { id: a.id, name: a.name }; });
            if (action.op === 'award_achievement') {
                var earned = p.achievement_progress.filter(function (a) { return a.state === 'earned'; }).map(function (a) { return a.id; });
                return options.achievement.filter(function (a) { return earned.indexOf(a.id) === -1; });
            }
            return options.badge;
        }

        function clearAdjustErrors() {
            [].forEach.call(adjustForm.querySelectorAll('.is-invalid'), function (n) { n.classList.remove('is-invalid'); n.removeAttribute('aria-invalid'); });
            [].forEach.call(adjustForm.querySelectorAll('.gmf-field-error'), function (n) { n.textContent = ''; n.hidden = true; });
        }

        function adjustError(control, message) {
            control.classList.add('is-invalid');
            control.setAttribute('aria-invalid', 'true');
            var node = adjustForm.querySelector('#' + control.id + '-error');
            node.textContent = message;
            node.hidden = false;
        }

        profileCard.addEventListener('click', function (event) {
            var btn = event.target.closest('[data-gmf-lp-action]');
            if (!btn) return;
            current = ACTIONS[btn.getAttribute('data-gmf-lp-action')];
            submission = newToken();
            var p = profile;
            adjustModal.querySelector('#gmf-modal-learner-adjust-title').textContent = current.title + ': ' + p.name;
            adjustForm.reset();
            clearAdjustErrors();
            adjustForm.querySelector('[data-gmf-adjust-warning]').hidden = !current.destructive;
            adjustForm.querySelector('[data-gmf-adjust-amount]').hidden = current.field !== 'amount';
            adjustForm.querySelector('[data-gmf-adjust-target]').hidden = current.field === 'amount';
            if (current.field !== 'amount') {
                adjustForm.querySelector('[data-gmf-adjust-target-label]').textContent = current.field === 'badge' ? 'Badge' : 'Achievement';
                adjustForm.elements.target.innerHTML = '<option value="">Select ' + (current.field === 'badge' ? 'a badge' : 'an achievement') + '…</option>' + choices(current, p).map(function (c) { return '<option value="' + esc(String(c.id)) + '">' + esc(c.name) + '</option>'; }).join('');
            }
            confirmBtn.textContent = current.confirm;
            confirmBtn.classList.toggle('gmf-btn--danger', !!current.destructive);
            window.Gamification.openModal(adjustModal.id);
        });

        confirmBtn.addEventListener('click', function () {
            if (!current || busy) return; // one request at a time; the server also recognises a repeated submission
            clearAdjustErrors();
            var first = null;
            if (current.field === 'amount') {
                var amount = adjustForm.elements.amount;
                if (!/^\d+$/.test(amount.value) || Number(amount.value) < 1) { adjustError(amount, 'Enter a whole number of 1 or more.'); first = first || amount; }
            } else if (!adjustForm.elements.target.value) {
                adjustError(adjustForm.elements.target, 'Choose ' + (current.field === 'badge' ? 'a badge.' : 'an achievement.'));
                first = first || adjustForm.elements.target;
            }
            var reason = adjustForm.elements.reason;
            if (!reason.value.trim()) { adjustError(reason, 'A reason is required for every manual adjustment.'); first = first || reason; }
            if (first) { first.focus(); return; }
            busy = true;
            confirmBtn.disabled = true;
            confirmBtn.setAttribute('aria-busy', 'true');
            var fields = { op: current.op, user: profile.id, reason: reason.value.trim(), token: submission };
            if (current.field === 'amount') fields.amount = adjustForm.elements.amount.value;
            else fields.target = adjustForm.elements.target.value;
            catalogPost(profileCard, fields).then(function (result) {
                busy = false;
                confirmBtn.disabled = false;
                confirmBtn.removeAttribute('aria-busy');
                var body = result.body || {};
                if (result.status === 200 && body.ok) {
                    window.Gamification.closeModal(adjustModal);
                    window.Gamification.toast({ type: 'success', title: body.message || 'Saved' });
                    if (body.profile) {
                        profile = body.profile;
                        renderProfile();
                        var row = table.querySelector('tr[data-gmf-learner-row="' + profile.id + '"]');
                        if (row) {
                            row.querySelector('[data-label="Level"]').textContent = profile.level_summary ? 'Lvl ' + profile.level_summary.number : '—';
                            row.querySelector('.gmf-learners-table__nowrap').textContent = profile.xp_label;
                        }
                    }
                    return;
                }
                // Field errors next to their field; anything else as the server's own message.
                var errors = body.fields || body.errors || {};
                var map = { amount: adjustForm.elements.amount, target: adjustForm.elements.target, reason: adjustForm.elements.reason };
                var shown = false;
                Object.keys(errors).forEach(function (key) {
                    if (map[key] && !map[key].closest('[hidden]')) { adjustError(map[key], errors[key]); shown = true; }
                });
                if (!shown) catalogFailed(result, current.title + ' not saved');
            });
        });
        adjustForm.addEventListener('input', function (event) {
            if (event.target.classList.contains('is-invalid')) {
                event.target.classList.remove('is-invalid');
                event.target.removeAttribute('aria-invalid');
                var node = adjustForm.querySelector('#' + event.target.id + '-error');
                if (node) node.hidden = true;
            }
        });
        adjustForm.addEventListener('submit', function (event) { event.preventDefault(); });

        renderProfile();
    }

    // ------------------------------------------------------------ Pagination
    // Client-side "< 1 2 3 >" pager (.gmf-pagination) shared by the Levels
    // and Badges management cards. Buttons carry data-page; the caller
    // listens for clicks and re-renders.
    // Up to 7 pages every number is shown; longer lists collapse to
    // 1 2 3 4 5 ... 13 around the current page.
    function pagerPages(page, pages) {
        if (pages <= 7) return Array.apply(null, { length: pages }).map(function (_, i) { return i + 1; });
        var start = Math.max(2, Math.min(page - 1, pages - 4));
        var end = Math.min(pages - 1, Math.max(page + 1, 5));
        if (page <= 4) start = 2;
        if (page >= pages - 3) end = pages - 1;
        var list = [1];
        if (start > 2) list.push('…');
        for (var p = start; p <= end; p++) list.push(p);
        if (end < pages - 1) list.push('…');
        list.push(pages);
        return list;
    }

    function renderPager(nav, page, pages) {
        var html = '<button type="button" data-page="' + (page - 1) + '" aria-label="Previous page"' + (page === 1 ? ' disabled' : '') + '><i data-lucide="chevron-left" aria-hidden="true"></i></button>';
        pagerPages(page, pages).forEach(function (p) {
            if (p === '…') {
                html += '<span class="gmf-pagination__gap" aria-hidden="true">…</span>';
                return;
            }
            html += '<button type="button" data-page="' + p + '"' + (p === page ? ' class="is-active" aria-current="page"' : '') + ' aria-label="Page ' + p + '">' + p + '</button>';
        });
        html += '<button type="button" data-page="' + (page + 1) + '" aria-label="Next page"' + (page === pages ? ' disabled' : '') + '><i data-lucide="chevron-right" aria-hidden="true"></i></button>';
        nav.innerHTML = html;
        window.Gamification.refreshIcons();
    }

    // ------------------------------------------------------------ Levels table
    // Level Ladder card: search, client-side pagination and the row actions.
    // Every change is saved on the server (move, enable/disable, delete),
    // which answers with the stored ladder re-rendered (the same PHP row
    // partial as the page), so the table always shows what was saved.
    // Ordering is the threshold: "Move up/down" swaps a level's threshold
    // with its neighbour. The level form's data-levels is kept in sync so
    // its client-side checks see the current ladder.
    function initLevelsTable() {
        var table = document.querySelector('[data-gmf-levels-table]');
        if (!table) return;
        var card = table.closest('[data-gmf-catalog-endpoint]');
        var tbody = table.tBodies[0];
        var searchInput = document.getElementById('gmf-levels-search');
        var wrap = document.querySelector('[data-gmf-levels-wrap]');
        var emptyState = document.querySelector('[data-gmf-levels-empty]');
        var countEl = document.querySelector('[data-gmf-levels-count]');
        var pager = document.querySelector('[data-gmf-levels-pager]');
        var liveStatus = document.querySelector('[data-gmf-levels-status]');
        var levelForm = document.querySelector('[data-gmf-level-form]');
        var perPage = parseInt(table.getAttribute('data-per-page'), 10) || 10;
        var page = 1;
        var rowMenu = getRowMenu();
        var busy = false;

        function rows() {
            return [].slice.call(tbody.querySelectorAll('tr[data-gmf-level-row]'));
        }

        function config(row) {
            return JSON.parse(row.getAttribute('data-gmf-level-config'));
        }

        function matches(row, query) {
            if (!query) return true;
            var c = config(row);
            var haystack = [c.name, c.description, String(c.number), String(c.min_xp), row.getAttribute('data-gmf-level-xp-label')].join(' ').toLowerCase();
            return haystack.indexOf(query) !== -1;
        }

        function render() {
            var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
            var all = rows();
            var matched = all.filter(function (row) { return matches(row, query); });
            var pages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > pages) page = pages;
            var start = (page - 1) * perPage;
            all.forEach(function (row) { row.hidden = true; });
            matched.slice(start, start + perPage).forEach(function (row) { row.hidden = false; });

            // "Showing 2 of 5 levels"; with several pages "Showing 11-20 of 23 levels".
            var noun = function (n) { return n === 1 ? ' level' : ' levels'; };
            countEl.textContent = pages > 1
                ? 'Showing ' + (start + 1) + '\u2013' + Math.min(start + perPage, matched.length) + ' of ' + matched.length + noun(matched.length) + (query ? ' (filtered from ' + all.length + ')' : '')
                : 'Showing ' + matched.length + ' of ' + all.length + noun(all.length);
            wrap.hidden = matched.length === 0;
            emptyState.hidden = matched.length !== 0;
            renderPager(pager, page, pages);
        }

        // Replaces the rows with the server's stored ladder.
        function apply(body) {
            tbody.innerHTML = body.html || '';
            if (levelForm && body.ladder) levelForm.setAttribute('data-levels', JSON.stringify(body.ladder));
            window.Gamification.refreshIcons();
            render();
        }

        function send(fields, title, done) {
            if (busy) return;
            busy = true;
            rowMenu.close();
            catalogPost(card, fields).then(function (result) {
                busy = false;
                if (result.status === 200 && result.body.ok) {
                    apply(result.body);
                    if (done) done(result.body);
                    return;
                }
                catalogFailed(result, title);
            });
        }

        function move(row, direction) {
            var c = config(row);
            send({ op: 'move', id: c.id, direction: direction }, 'Level not moved', function (body) {
                var moved = rows().filter(function (r) { return config(r).id === c.id; })[0];
                if (!moved) return;
                var button = moved.querySelector('[data-gmf-level-move="' + direction + '"]');
                (button.disabled ? moved.querySelector('[data-gmf-level-move="' + (direction === 'up' ? 'down' : 'up') + '"]') : button).focus();
                if (liveStatus) liveStatus.textContent = c.name + ' is now Level ' + config(moved).number + '.';
            });
        }

        function toggleStatus(row) {
            var c = config(row);
            send({ op: 'toggle', id: c.id, active: !c.active }, c.active ? 'Level not disabled' : 'Level not enabled', function (body) {
                window.Gamification.toast({ type: 'success', title: body.message });
            });
        }

        function remove(row) {
            var c = config(row);
            confirmDanger('Delete "' + c.name + '"?', 'Learners on this level move to the level below. This can\u2019t be undone.', 'Delete').then(function (ok) {
                if (!ok) return;
                send({ op: 'delete', id: c.id }, 'Level not deleted', function (body) {
                    window.Gamification.toast({ type: 'success', title: body.message });
                });
            });
        }

        table.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var moveBtn = event.target.closest('[data-gmf-level-move]');
            if (moveBtn && !moveBtn.disabled) {
                move(moveBtn.closest('tr'), moveBtn.getAttribute('data-gmf-level-move'));
                return;
            }
            var action = event.target.closest('[data-gmf-level-action]');
            if (action && !action.disabled) {
                rowMenu.close();
                var row = action.closest('tr');
                if (action.getAttribute('data-gmf-level-action') === 'delete') remove(row);
                else toggleStatus(row);
                return;
            }
            // Duplicate opens the Level modal (handled by initLevelForm).
            if (event.target.closest('[data-gmf-level-duplicate]')) rowMenu.close();
        });

        // A save from the level form (initLevelForm) brings the new ladder.
        document.addEventListener('gmf:levels-saved', function (event) { apply(event.detail); });

        if (searchInput) searchInput.addEventListener('input', function () {
            page = 1;
            render();
        });
        pager.addEventListener('click', function (event) {
            var btn = event.target.closest('button[data-page]');
            if (!btn || btn.disabled) return;
            page = parseInt(btn.getAttribute('data-page'), 10);
            render();
        });

        render();
    }

    // ---------------------------------------------------------- Badge catalog
    // Badge Catalog card: search + category + rarity filters, client-side
    // pagination (shared pager), and the per-badge menu (Duplicate,
    // Disable/Enable, Delete). Changes are saved on the server, which
    // answers with the stored catalog re-rendered (the PHP tile partial)
    // and fresh summary cards. A badge learners have earned can't be
    // deleted (the server refuses; its menu item is disabled).
    function initBadgeCatalog() {
        var grid = document.querySelector('[data-gmf-badges-grid]');
        if (!grid) return;
        var card = grid.closest('[data-gmf-catalog-endpoint]');
        var searchInput = document.getElementById('gmf-badges-search');
        var categorySelect = document.getElementById('gmf-badges-category');
        var raritySelect = document.getElementById('gmf-badges-rarity');
        var emptyState = document.querySelector('[data-gmf-badges-empty]');
        var countEl = document.querySelector('[data-gmf-badges-count]');
        var pager = document.querySelector('[data-gmf-badges-pager]');
        var perPage = parseInt(grid.getAttribute('data-per-page'), 10) || 8;
        var page = 1;
        var rowMenu = getRowMenu();
        var busy = false;

        function items() {
            return [].slice.call(grid.querySelectorAll('[data-gmf-badge-item]'));
        }

        function render() {
            var query = searchInput.value.trim().toLowerCase();
            var category = categorySelect.value;
            var rarity = raritySelect.value;
            var all = items();
            var matched = all.filter(function (item) {
                return (!category || item.getAttribute('data-category') === category)
                    && (!rarity || item.getAttribute('data-rarity') === rarity)
                    && (!query || item.getAttribute('data-search').indexOf(query) !== -1);
            });
            var pages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > pages) page = pages;
            var start = (page - 1) * perPage;
            var visible = matched.slice(start, start + perPage);
            all.forEach(function (item) { item.hidden = visible.indexOf(item) === -1; });

            var filtered = matched.length !== all.length;
            countEl.textContent = 'Showing ' + visible.length + ' of ' + matched.length + (matched.length === 1 ? ' badge' : ' badges') + (filtered ? ' (' + all.length + ' in total)' : '');
            grid.hidden = matched.length === 0;
            emptyState.hidden = matched.length !== 0;
            renderPager(pager, page, pages);
        }

        // Replaces the tiles (and summary cards) with the server's stored catalog.
        function apply(body) {
            grid.innerHTML = body.html || '';
            var stats = document.querySelector('.gmf-stat-cards');
            if (stats && body.stats) stats.outerHTML = body.stats;
            window.Gamification.refreshIcons();
            render();
        }

        function send(fields, title) {
            if (busy) return;
            busy = true;
            catalogPost(card, fields).then(function (result) {
                busy = false;
                if (result.status === 200 && result.body.ok) {
                    apply(result.body);
                    window.Gamification.toast({ type: 'success', title: result.body.message });
                    return;
                }
                catalogFailed(result, title);
            });
        }

        grid.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var action = event.target.closest('[data-gmf-badge-action]');
            if (action && !action.disabled) {
                rowMenu.close();
                var c = JSON.parse(action.closest('[data-gmf-badge-item]').getAttribute('data-gmf-badge-config'));
                if (action.getAttribute('data-gmf-badge-action') === 'delete') {
                    confirmDanger('Delete "' + c.name + '"?', 'Nobody has earned this badge yet, so it can be removed from the catalog. This can\u2019t be undone.', 'Delete').then(function (ok) {
                        if (ok) send({ op: 'delete', id: c.id }, 'Badge not deleted');
                    });
                } else {
                    send({ op: 'toggle', id: c.id, active: !c.active }, c.active ? 'Badge not disabled' : 'Badge not enabled');
                }
                return;
            }
            if (event.target.closest('[data-gmf-badge-duplicate]')) rowMenu.close();
        });

        // A save from the badge editor (initBadgeForm) brings the new catalog.
        document.addEventListener('gmf:badges-saved', function (event) {
            if (!event.detail.editing) page = 1;
            apply(event.detail);
        });

        function reset() {
            page = 1;
            render();
        }
        searchInput.addEventListener('input', reset);
        categorySelect.addEventListener('change', reset);
        raritySelect.addEventListener('change', reset);
        pager.addEventListener('click', function (event) {
            var btn = event.target.closest('button[data-page]');
            if (!btn || btn.disabled) return;
            page = parseInt(btn.getAttribute('data-page'), 10);
            render();
            grid.scrollIntoView({ block: 'nearest' });
        });

        render();
    }

    // ------------------------------------------------------- Achievements table
    // Admin achievement catalog: search (name, description, badge, unit) +
    // status filter + client-side paging (shared pager), and the per-row
    // menu (Duplicate, Disable/Enable, Delete - refused by the server once
    // any learner has history for it). Edit/Duplicate open the achievement
    // editor (initAchievementForm). Changes are saved on the server, which
    // answers with the rows re-rendered by the PHP row partial.
    function initAchievementsTable() {
        var table = document.querySelector('[data-gmf-achievements-table]');
        if (!table) return;
        var searchInput = document.getElementById('gmf-achievements-search');
        var statusSelect = document.getElementById('gmf-achievements-status');
        var wrap = document.querySelector('[data-gmf-achievements-wrap]');
        var emptyState = document.querySelector('[data-gmf-achievements-empty]');
        var countEl = document.querySelector('[data-gmf-achievements-count]');
        var pager = document.querySelector('[data-gmf-achievements-pager]');
        var perPage = parseInt(table.getAttribute('data-per-page'), 10) || 6;
        var page = 1;
        var rowMenu = getRowMenu();
        var card = table.closest('[data-gmf-catalog-endpoint]');
        var busy = false;

        function rows() {
            return [].slice.call(table.querySelectorAll('tbody tr[data-gmf-achievement-row]'));
        }

        function render() {
            var query = searchInput.value.trim().toLowerCase();
            var status = statusSelect.value;
            var all = rows();
            var matched = all.filter(function (row) {
                return (!status || row.getAttribute('data-status') === status)
                    && (!query || row.getAttribute('data-search').indexOf(query) !== -1);
            });
            var pages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > pages) page = pages;
            var visible = matched.slice((page - 1) * perPage, page * perPage);
            all.forEach(function (row) { row.hidden = visible.indexOf(row) === -1; });
            var filtered = matched.length !== all.length;
            countEl.textContent = 'Showing ' + visible.length + ' of ' + matched.length + (matched.length === 1 ? ' achievement' : ' achievements') + (filtered ? ' (' + all.length + ' in total)' : '');
            wrap.hidden = matched.length === 0;
            emptyState.hidden = matched.length !== 0;
            renderPager(pager, page, pages);
        }

        // Replaces the rows (and summary cards) with the server's stored catalog.
        function apply(body) {
            table.tBodies[0].innerHTML = body.html || '';
            var stats = document.querySelector('.gmf-stat-cards');
            if (stats && body.stats) stats.outerHTML = body.stats;
            window.Gamification.refreshIcons();
            render();
        }

        function send(fields, title) {
            if (busy) return;
            busy = true;
            catalogPost(card, fields).then(function (result) {
                busy = false;
                if (result.status === 200 && result.body.ok) {
                    apply(result.body);
                    window.Gamification.toast({ type: 'success', title: result.body.message });
                    return;
                }
                catalogFailed(result, title);
            });
        }

        document.addEventListener('gmf:achievements-saved', function (event) {
            if (!event.detail.editing) page = 1;
            apply(event.detail);
        });

        table.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var action = event.target.closest('[data-gmf-achievement-action]');
            if (action && !action.disabled) {
                rowMenu.close();
                var c = JSON.parse(action.closest('tr').getAttribute('data-gmf-achievement-config'));
                if (action.getAttribute('data-gmf-achievement-action') === 'delete') {
                    confirmDanger('Delete "' + c.name + '"?', 'Nobody has unlocked this achievement yet, so it can be removed from the catalog. This can\u2019t be undone.', 'Delete').then(function (ok) {
                        if (ok) send({ op: 'delete', id: c.id }, 'Achievement not deleted');
                    });
                } else {
                    send({ op: 'toggle', id: c.id, active: !c.active }, c.active ? 'Achievement not disabled' : 'Achievement not enabled');
                }
                return;
            }
            if (event.target.closest('[data-gmf-achievement-duplicate]')) rowMenu.close();
        });

        function reset() {
            page = 1;
            render();
        }
        searchInput.addEventListener('input', reset);
        statusSelect.addEventListener('change', reset);
        pager.addEventListener('click', function (event) {
            var btn = event.target.closest('button[data-page]');
            if (!btn || btn.disabled) return;
            page = parseInt(btn.getAttribute('data-page'), 10);
            render();
        });

        render();
    }

    // ------------------------------------------------------ Achievement editor
    // One modal for Create, Edit (the row's data-gmf-achievement-config) and
    // Duplicate. The progress type drives the target field (count, or a
    // level picker), its unit/help text, the one contextual scope field
    // that applies, and the plain-language "Achievement condition". A live
    // preview mirrors icon, name, description, reward and badge. Save posts
    // to the server (which validates again: badges and levels must be the
    // tenant's own) and shows its field errors inline.
    function initAchievementForm() {
        var form = document.querySelector('[data-gmf-achievement-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
        var esc = window.Gamification.escapeHtml;
        var title = modal.querySelector('#' + modal.id + '-title');
        var subtitle = modal.querySelector('#' + modal.id + '-subtitle');
        var saveBtn = modal.querySelector('[data-gmf-achievement-save]');
        var card = document.querySelector('[data-gmf-achievements-table]').closest('[data-gmf-catalog-endpoint]');
        var types = JSON.parse(form.getAttribute('data-progress-types') || '{}');
        var badges = {};
        JSON.parse(form.getAttribute('data-badges') || '[]').forEach(function (b) { badges[b.id] = b; });
        var levels = JSON.parse(form.getAttribute('data-levels') || '[]');
        var pointLabel = form.getAttribute('data-point-label') || window.Gamification.pointLabel(2);
        var iconField = form.querySelector('[data-gmf-icon-field]');
        var iconInput = iconField.querySelector('[data-gmf-icon-field-input]');
        var f = {
            name: form.querySelector('[name="name"]'),
            description: form.querySelector('[name="description"]'),
            type: form.querySelector('[name="type"]'),
            target: form.querySelector('[name="target"]'),
            level: form.querySelector('[name="level"]'),
            minScore: form.querySelector('[name="min_score"]'),
            xp: form.querySelector('[name="xp_reward"]'),
            badge: form.querySelector('[name="badge"]'),
            active: form.querySelector('[name="active"]'),
        };
        var ui = {
            countWrap: form.querySelector('[data-gmf-ach-target-count]'),
            levelWrap: form.querySelector('[data-gmf-ach-target-level]'),
            unit: form.querySelector('[data-gmf-ach-target-unit]'),
            help: form.querySelector('[data-gmf-ach-target-help]'),
            typeIcon: form.querySelector('[data-gmf-ach-type-icon]'),
            scopes: [].slice.call(form.querySelectorAll('[data-gmf-ach-scope]')),
            condition: form.querySelector('[data-gmf-ach-condition]'),
            counter: form.querySelector('[data-gmf-char-count]'),
            pIcon: form.querySelector('[data-gmf-ach-preview-icon]'),
            pName: form.querySelector('[data-gmf-ach-preview-name]'),
            pDesc: form.querySelector('[data-gmf-ach-preview-desc]'),
            pXp: form.querySelector('[data-gmf-ach-preview-xp]'),
            pBadge: form.querySelector('[data-gmf-ach-preview-badge]'),
            pBadgeIcon: form.querySelector('[data-gmf-ach-preview-badge-icon]'),
            pBadgeName: form.querySelector('[data-gmf-ach-preview-badge-name]'),
            badgeIcon: form.querySelector('[data-gmf-ach-badge-icon]'),
        };
        var maxLength = parseInt(f.description.getAttribute('maxlength'), 10) || 255;
        var blank = { id: null, name: '', description: '', icon: 'trophy', tone: 'blue', type: 'course_completion', target: 10, level: '', scope: 'all', scope_value: '', min_score: null, xp_reward: 500, badge: '', active: true };
        var current = blank;
        var mode = 'create';
        var MODES = {
            create: { title: 'Create Achievement', subtitle: 'Define a milestone learners can progress towards and unlock.', button: 'Create Achievement' },
            edit: { title: 'Edit Achievement', subtitle: 'Update the milestone, completion requirement and rewards.', button: 'Save Changes' },
        };

        function number(value) {
            return Number(value).toLocaleString('en-US');
        }

        function activeScope() {
            return ui.scopes.filter(function (el) { return !el.hidden; })[0] || null;
        }

        // Shows only the scope field (and sub-field) for the current type.
        function syncType() {
            var type = types[f.type.value];
            var scopeKind = type ? (type.scope || 'none') : null;
            ui.scopes.forEach(function (el) { el.hidden = el.getAttribute('data-gmf-ach-scope') !== scopeKind; });
            var isLevel = type && type.target === 'level';
            ui.countWrap.hidden = !!isLevel;
            ui.levelWrap.hidden = !isLevel;
            if (type && !isLevel) {
                ui.unit.textContent = Number(f.target.value) === 1 ? type.unit : type.unit_plural;
                ui.help.textContent = type.help;
            }
            setLucideIcon(ui.typeIcon, type ? type.icon : 'list-checks');
            var scope = activeScope();
            if (scope) {
                var select = scope.querySelector('[data-gmf-ach-scope-select]');
                [].forEach.call(scope.querySelectorAll('[data-gmf-ach-sub]'), function (sub) {
                    sub.hidden = !select || sub.getAttribute('data-gmf-ach-sub') !== select.value;
                });
            }
        }

        function scopeValue() {
            var scope = activeScope();
            if (!scope) return { scope: '', value: '', label: '' };
            var select = scope.querySelector('[data-gmf-ach-scope-select]');
            var sub = scope.querySelector('[data-gmf-ach-sub]:not([hidden]) [data-gmf-ach-scope-value]');
            return { scope: select ? select.value : '', value: sub ? sub.value : '', label: sub && sub.selectedIndex >= 0 ? sub.options[sub.selectedIndex].text : '' };
        }

        // Plain-language condition, e.g. "Learner must complete 10 courses
        // to unlock this achievement." The key quantity is highlighted.
        function conditionHtml() {
            var key = f.type.value;
            var type = types[key];
            if (!type) return 'Choose a progress type to describe the condition.';
            var n = Number(f.target.value);
            var hasN = f.target.value !== '' && n > 0;
            var qty = hasN ? '<span class="gmf-ach-condition__chip">' + esc(number(n) + ' ' + (n === 1 ? type.unit : type.unit_plural)) + '</span>' : '<span class="gmf-ach-condition__chip is-empty">a target</span>';
            var s = scopeValue();
            var html;
            switch (key) {
                case 'course_completion':
                    html = 'Learner must complete ' + qty + (s.scope === 'specific' ? ' in ' + esc(s.label) : s.scope === 'category' ? ' in the ' + esc(s.label) + ' category' : '') + ' to unlock this achievement.';
                    break;
                case 'lo_completion':
                    html = 'Learner must complete ' + qty + (s.scope === 'type' ? ' of type ' + esc(s.label) : s.scope === 'course' ? ' in ' + esc(s.label) : '') + ' to unlock this achievement.';
                    break;
                case 'quiz_passed':
                    var scopeText = { gamification: ' gamification', course_tests: '' }[s.scope] || '';
                    var noun = hasN ? '<span class="gmf-ach-condition__chip">' + esc(number(n) + scopeText + ' ' + (s.scope === 'course_tests' ? (n === 1 ? 'course test' : 'course tests') : (n === 1 ? 'quiz' : 'quizzes'))) + '</span>' : qty;
                    html = 'Learner must pass ' + noun + (f.minScore.value ? ' with a minimum score of ' + esc(f.minScore.value) + '%' : '') + '.';
                    break;
                case 'perfect_quiz':
                    html = 'Learner must score 100% on ' + qty + '.';
                    break;
                case 'badge_earned':
                    html = s.scope === 'specific'
                        ? 'Learner must earn the <span class="gmf-ach-condition__chip">' + esc(s.label) + '</span> badge.'
                        : 'Learner must earn ' + qty + (s.scope === 'category' ? ' from the ' + esc(s.label) + ' category' : '') + '.';
                    break;
                case 'level_reached':
                    var level = levels.filter(function (l) { return String(l.id) === f.level.value; })[0];
                    html = 'Learner must reach <span class="gmf-ach-condition__chip">' + esc(level ? level.name + ' — Level ' + level.number : 'a level') + '</span>.';
                    break;
                case 'learning_streak':
                    html = 'Learner must reach a ' + (hasN ? '<span class="gmf-ach-condition__chip">' + number(n) + '-day</span>' : qty) + ' learning streak (consecutive qualifying days; kept once earned).';
                    break;
                case 'learning_hours':
                    html = 'Learner must accumulate ' + (hasN ? '<span class="gmf-ach-condition__chip">' + number(n) + ' learning ' + (n === 1 ? 'hour' : 'hours') + '</span>' : qty) + '.';
                    break;
                case 'xp_earned':
                    html = 'Learner must earn ' + qty + ' in total.';
                    break;
                default:
                    html = 'Learner must ' + (key === 'poll_answered' ? 'answer ' : 'earn ') + qty + '.';
            }
            return html;
        }

        function updatePreview() {
            ui.pName.textContent = f.name.value.trim() || 'Achievement name';
            ui.pDesc.textContent = f.description.value.trim() || 'Achievement description will appear here.';
            ui.pIcon.className = 'gmf-badge-preview__icon gmf-pastel-' + (current.tone || 'blue');
            setLucideIcon(ui.pIcon, iconInput.value);
            var xp = /^\d+$/.test(f.xp.value) ? Number(f.xp.value) : 0;
            ui.pXp.textContent = '+' + number(xp) + ' ' + pointLabel;
            var badge = badges[f.badge.value];
            ui.pBadge.hidden = !badge;
            setLucideIcon(ui.badgeIcon, badge ? badge.icon : 'award');
            ui.badgeIcon.className = 'gmf-select-icon__icon' + (badge ? ' gmf-pastel-' + badge.tone : '');
            if (badge) {
                ui.pBadgeIcon.className = 'gmf-achievement-badge__icon gmf-pastel-' + badge.tone;
                setLucideIcon(ui.pBadgeIcon, badge.icon);
                ui.pBadgeName.textContent = badge.name;
            }
            ui.counter.textContent = f.description.value.length + '/' + maxLength;
            ui.condition.innerHTML = conditionHtml();
        }

        // ------------------------------------------------ Validation
        function target(control) {
            return control === iconInput ? iconField.querySelector('.gmf-icon-field__display') : control;
        }

        function setError(control, message) {
            target(control).classList.add('is-invalid');
            target(control).setAttribute('aria-invalid', 'true');
            var el = form.querySelector('#' + control.id + '-error');
            el.textContent = message;
            el.hidden = false;
        }

        function clearError(control) {
            target(control).classList.remove('is-invalid');
            target(control).removeAttribute('aria-invalid');
            var el = form.querySelector('#' + control.id + '-error');
            if (el) { el.textContent = ''; el.hidden = true; }
        }

        var extraErrors = [form.querySelector('[name="object_type"]'), form.querySelector('[name="scope_badge"]'), f.badge];
        var validated = [f.name, iconInput, f.description, f.type, f.target, f.level, f.minScore, f.xp].concat(extraErrors);
        var byServerName = {
            name: f.name, icon: iconInput, description: f.description, type: f.type, target: f.target, level: f.level,
            min_score: f.minScore, xp_reward: f.xp, badge: f.badge, object_type: extraErrors[0], scope_badge: extraErrors[1]
        };

        function validate() {
            var invalid = [];
            function fail(control, message) { setError(control, message); invalid.push(control); }
            validated.forEach(clearError);
            if (!f.name.value.trim()) fail(f.name, 'Achievement name is required.');
            if (!iconInput.value) fail(iconInput, 'Choose an icon.');
            else if (window.Gamification.iconPicker && !window.Gamification.iconPicker.isValid(iconInput.value)) fail(iconInput, 'Choose an icon from the list.');
            if (!f.description.value.trim()) fail(f.description, 'Describe what learners need to do.');
            else if (f.description.value.length > maxLength) fail(f.description, 'Keep the description to ' + maxLength + ' characters or fewer.');
            var type = types[f.type.value];
            if (!type) fail(f.type, 'Select a progress type.');
            else if (type.target === 'level') {
                if (!f.level.value) fail(f.level, 'Select the level learners must reach.');
            } else if (!/^\d+$/.test(f.target.value) || Number(f.target.value) < 1) {
                fail(f.target, 'Enter a whole number of 1 or more.');
            }
            if (type && type.scope === 'assessment' && f.minScore.value !== '' && !(/^\d+$/.test(f.minScore.value) && Number(f.minScore.value) >= 1 && Number(f.minScore.value) <= 100)) {
                fail(f.minScore, 'Enter a score between 1 and 100, or leave it blank.');
            }
            if (!/^\d+$/.test(f.xp.value)) fail(f.xp, f.xp.value === '' ? 'Enter a reward amount (0 for none).' : 'Enter a whole number of 0 or more.');
            if (invalid.length) target(invalid[0]).focus();
            return invalid.length === 0;
        }

        // ------------------------------------------------ Load
        function setScope(config) {
            var type = types[config.type];
            var scope = type && type.scope ? form.querySelector('[data-gmf-ach-scope="' + type.scope + '"]') : null;
            if (!scope) return;
            var select = scope.querySelector('[data-gmf-ach-scope-select]');
            if (select) select.value = [].some.call(select.options, function (o) { return o.value === config.scope; }) ? config.scope : select.options[0].value;
            var sub = select ? scope.querySelector('[data-gmf-ach-sub="' + select.value + '"] [data-gmf-ach-scope-value]') : null;
            if (sub && config.scope_value) sub.value = config.scope_value;
        }

        function load(config, nextMode) {
            current = Object.assign({}, blank, config);
            mode = nextMode;
            title.textContent = MODES[mode].title;
            subtitle.textContent = MODES[mode].subtitle;
            saveBtn.textContent = MODES[mode].button;
            validated.forEach(clearError);
            f.name.value = current.name;
            f.description.value = current.description;
            f.type.value = current.type;
            f.target.value = types[current.type] && types[current.type].target === 'level' ? 1 : current.target;
            f.level.value = String(current.level || '');
            if (!f.level.value && f.level.options.length) f.level.value = f.level.options[0].value;
            f.minScore.value = current.min_score || '';
            f.xp.value = current.xp_reward;
            f.badge.value = current.badge || '';
            f.active.checked = current.active !== false;
            form.querySelectorAll('[data-gmf-ach-scope-select]').forEach(function (sel) { sel.value = sel.options[0].value; });
            setScope(current);
            if (window.Gamification.iconPicker) window.Gamification.iconPicker.setFieldValue(iconField, current.icon);
            syncIconField(iconField);
            syncType();
            updatePreview();
        }

        // Capture phase: fill the form before the shared modal handler opens it.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal="' + modal.id + '"]');
            if (!opener) return;
            var row = opener.closest('[data-gmf-achievement-row]');
            if (!row) {
                load(blank, 'create');
                return;
            }
            var config = JSON.parse(row.getAttribute('data-gmf-achievement-config'));
            if (opener.hasAttribute('data-gmf-achievement-duplicate')) {
                load(Object.assign({}, config, { id: null, name: config.name + ' (Copy)', active: true }), 'create');
            } else {
                load(config, 'edit');
            }
        }, true);

        form.addEventListener('input', function (event) {
            if (event.target.classList.contains('is-invalid')) clearError(event.target);
            if (event.target === f.target) syncType();
            updatePreview();
        });
        form.addEventListener('change', function (event) {
            if (event.target.classList.contains('is-invalid')) clearError(event.target);
            if (event.target === iconInput) clearError(iconInput);
            if (event.target === f.type || event.target.hasAttribute('data-gmf-ach-scope-select')) syncType();
            updatePreview();
        });
        form.addEventListener('submit', function (event) { event.preventDefault(); });
        saveBtn.addEventListener('click', function () {
            if (!validate() || saveBtn.disabled) return;
            var data = new FormData(form);
            data.set('op', 'save');
            data.set('id', mode === 'edit' ? String(current.id) : '');
            data.set('icon', iconInput.value);
            data.set('active', f.active.checked ? '1' : '0');
            var editing = mode === 'edit';
            saveBtn.disabled = true;
            saveBtn.setAttribute('aria-busy', 'true');
            catalogPost(card, data).then(function (result) {
                saveBtn.disabled = false;
                saveBtn.removeAttribute('aria-busy');
                var body = result.body;
                if (result.status === 200 && body.ok) {
                    body.editing = editing;
                    document.dispatchEvent(new CustomEvent('gmf:achievements-saved', { detail: body }));
                    window.Gamification.closeModal(modal);
                    window.Gamification.toast({ type: 'success', title: body.message });
                    return;
                }
                var first = null;
                var unplaced = [];
                Object.keys(body.fields || {}).forEach(function (field) {
                    var control = byServerName[field];
                    if (!control || !form.querySelector('#' + control.id + '-error')) { unplaced.push(body.fields[field]); return; }
                    setError(control, body.fields[field]);
                    first = first || control;
                });
                if (first) target(first).focus();
                if (!first || unplaced.length) window.Gamification.toast({ type: 'error', title: 'Achievement not saved', message: unplaced.join(' ') || body.error || 'Please try again.' });
            });
        });
    }

    // ------------------------------------------------------- Challenges table
    // Admin challenge catalog: search + status + type filters, client-side
    // paging (shared pager), and a status-aware "..." menu built per row:
    //   Active    - View participants, Duplicate, End early, Disable
    //   Scheduled - View participants, Duplicate, Disable
    //   Completed - View participants, Duplicate
    //   Disabled  - View participants, Duplicate, Enable
    // (the plan's challenge actions: edit, end early, view participants; no
    // Delete). Edit/Duplicate open the existing Challenge Builder wizard.
    // End early / Disable / Enable post to the server (Phase 5A), which
    // answers with the re-rendered rows; the participants dialog fetches the
    // challenge's real participants.
    function initChallengesTable() {
        var table = document.querySelector('[data-gmf-challenges-table]');
        if (!table) return;
        var searchInput = document.getElementById('gmf-challenges-search');
        var statusSelect = document.getElementById('gmf-challenges-status');
        var typeSelect = document.getElementById('gmf-challenges-type');
        var wrap = document.querySelector('[data-gmf-challenges-wrap]');
        var emptyState = document.querySelector('[data-gmf-challenges-empty]');
        var countEl = document.querySelector('[data-gmf-challenges-count]');
        var pager = document.querySelector('[data-gmf-challenges-pager]');
        var perPage = parseInt(table.getAttribute('data-per-page'), 10) || 6;
        var page = 1;
        var rowMenu = getRowMenu();
        var esc = window.Gamification.escapeHtml;

        function rows() {
            return [].slice.call(table.querySelectorAll('tbody tr[data-gmf-challenge-row]'));
        }

        function data(row) {
            return JSON.parse(row.getAttribute('data-gmf-challenge'));
        }

        function menuItem(action, iconName, label) {
            var attrs = action === 'duplicate' ? ' data-gmf-open-modal="gmf-modal-challenge"' : '';
            return '<li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-challenge-action="' + action + '"' + attrs + '>' +
                '<i data-lucide="' + iconName + '" aria-hidden="true"></i> <span>' + esc(label) + '</span></button></li>';
        }

        function buildMenu(row) {
            var status = data(row).status;
            var html = menuItem('participants', 'users', 'View participants') + menuItem('duplicate', 'copy', 'Duplicate');
            if (status === 'Active') html += menuItem('end', 'square', 'End early');
            if (status === 'Active' || status === 'Scheduled') html += menuItem('disable', 'pause', 'Disable');
            if (status === 'Disabled') html += menuItem('enable', 'play', 'Enable');
            row.querySelector('[data-gmf-challenge-menu]').innerHTML = html;
        }

        function render() {
            var query = searchInput.value.trim().toLowerCase();
            var status = statusSelect.value;
            var type = typeSelect.value;
            var all = rows();
            var matched = all.filter(function (row) {
                return (!status || row.getAttribute('data-status') === status)
                    && (!type || row.getAttribute('data-type') === type)
                    && (!query || row.getAttribute('data-search').indexOf(query) !== -1);
            });
            var pages = Math.max(1, Math.ceil(matched.length / perPage));
            if (page > pages) page = pages;
            var visible = matched.slice((page - 1) * perPage, page * perPage);
            all.forEach(function (row) { row.hidden = visible.indexOf(row) === -1; });
            var filtered = matched.length !== all.length;
            countEl.textContent = 'Showing ' + visible.length + ' of ' + matched.length + (matched.length === 1 ? ' challenge' : ' challenges') + (filtered ? ' (' + all.length + ' in total)' : '');
            wrap.hidden = matched.length === 0;
            emptyState.hidden = matched.length !== 0;
            renderPager(pager, page, pages);
        }

        // ------------------------------------------ Participants
        var card = document.querySelector('[data-gmf-challenges-card]');
        var participantsModal = document.getElementById('gmf-modal-challenge-participants');
        function showParticipants(row) {
            if (!participantsModal) return;
            var c = data(row);
            var box = participantsModal.querySelector('[data-gmf-participants]');
            participantsModal.querySelector('#gmf-modal-challenge-participants-title').textContent = 'Participants — ' + c.title;
            window.fetch(card.getAttribute('data-gmf-catalog-endpoint') + '&participants=' + encodeURIComponent(c.id), {
                credentials: 'same-origin', headers: { 'Accept': 'application/json' }
            }).then(function (response) { return response.json(); }).then(function (body) {
                if (!body || !body.ok) throw new Error(body && body.error);
                box.querySelector('[data-gmf-participants-summary]').textContent = body.total
                    ? 'Showing ' + body.shown + ' of ' + body.total.toLocaleString('en-US') + (body.total === 1 ? ' participant' : ' participants') + '.'
                    : '';
                box.querySelector('[data-gmf-participants-rows]').innerHTML = body.rows.map(function (learner) {
                    return '<tr><td data-label="Learner"><span class="gmf-avatar">' + esc(learner.initials) + '</span> ' + esc(learner.name) + '</td>' +
                        '<td data-label="Department">' + esc(learner.department) + '</td>' +
                        '<td data-label="Result"><span class="gmf-chip gmf-chip--status-' + esc(learner.status) + '">' + esc(learner.result) + '</span></td></tr>';
                }).join('');
                box.querySelector('[data-gmf-participants-wrap]').hidden = body.shown === 0;
                box.querySelector('[data-gmf-participants-empty]').hidden = body.shown !== 0;
                window.Gamification.openModal('gmf-modal-challenge-participants');
            }).catch(function (error) {
                window.Gamification.toast({ type: 'error', title: 'Participants could not be loaded', message: (error && error.message) || 'Please try again.' });
            });
        }

        // Rows (and the summary cards) re-rendered by the server after any write.
        document.addEventListener('gmf:challenges-updated', function (event) {
            var detail = event.detail || {};
            if (typeof detail.html === 'string') {
                table.querySelector('tbody').innerHTML = detail.html;
                rows().forEach(buildMenu);
            }
            var cards = document.querySelectorAll('.gmf-stat-cards .gmf-kpi-card');
            (detail.summary || []).forEach(function (metric, i) {
                if (!cards[i]) return;
                cards[i].querySelector('.gmf-kpi-card__value').textContent = metric.value;
                cards[i].querySelector('.gmf-kpi-card__context').textContent = metric.context;
            });
            window.Gamification.refreshIcons();
            render();
        });

        function changeStatus(row, op, done) {
            catalogPost(card, { op: op, id: data(row).id }).then(function (result) {
                if (result.body && result.body.ok) {
                    document.dispatchEvent(new CustomEvent('gmf:challenges-updated', { detail: result.body }));
                    window.Gamification.toast({ type: 'success', title: result.body.message });
                    return;
                }
                catalogFailed(result, done);
            });
        }

        table.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var action = event.target.closest('[data-gmf-challenge-action]');
            if (!action) return;
            var row = action.closest('tr');
            var kind = action.getAttribute('data-gmf-challenge-action');
            rowMenu.close();
            if (kind === 'participants') showParticipants(row);
            else if (kind === 'end') {
                confirmDanger('End this challenge now?', '“' + data(row).title + '” stops counting progress now. Completions so far stand.', 'End challenge').then(function (ok) {
                    if (ok) changeStatus(row, 'end', 'Challenge not ended');
                });
            } else if (kind === 'disable') changeStatus(row, 'disable', 'Challenge not disabled');
            else if (kind === 'enable') changeStatus(row, 'enable', 'Challenge not enabled');
            // 'duplicate' opens the Challenge Builder via data-gmf-open-modal.
        });

        function reset() {
            page = 1;
            render();
        }
        searchInput.addEventListener('input', reset);
        statusSelect.addEventListener('change', reset);
        typeSelect.addEventListener('change', reset);
        pager.addEventListener('click', function (event) {
            var btn = event.target.closest('button[data-page]');
            if (!btn || btn.disabled) return;
            page = parseInt(btn.getAttribute('data-page'), 10);
            render();
        });

        rows().forEach(buildMenu);
        window.Gamification.refreshIcons();
        render();
    }

    // --------------------------------------------------------- Direct icons
    // Draws a Lucide icon straight into `container` (only when the name
    // changes). Live previews use this instead of Gamification.refreshIcons():
    // lucide.createIcons() re-renders EVERY icon on the page (drawn SVGs
    // keep data-lucide), which can swap a button's SVG out from under a click.
    function setLucideIcon(container, name) {
        if (container.getAttribute('data-icon-name') === (name || '')) return;
        container.setAttribute('data-icon-name', name || '');
        container.innerHTML = '';
        if (!name) return;
        var lucide = window.lucide;
        var node = lucide && lucide.icons ? lucide.icons[name.replace(/(^\w|-\w)/g, function (m) { return m.replace('-', '').toUpperCase(); })] : null;
        if (node && typeof lucide.createElement === 'function') {
            var svg = lucide.createElement(node);
            svg.setAttribute('aria-hidden', 'true');
            svg.classList.add('lucide', 'lucide-' + name);
            container.appendChild(svg);
        } else {
            container.innerHTML = '<i data-lucide="' + window.Gamification.escapeHtml(name) + '" aria-hidden="true"></i>';
            window.Gamification.refreshIcons();
        }
    }

    // ------------------------------------------------------ Icon field extras
    // Opt-in gmf_icon_field() options, built on the icon picker's public API
    // (the picker itself is untouched): `clearable` ("x" empties the field)
    // and `friendly_name` ("Shield Check" instead of "shield-check").
    function syncIconField(field) {
        var input = field.querySelector('[data-gmf-icon-field-input]');
        var clear = field.querySelector('[data-gmf-icon-field-clear]');
        if (clear) clear.hidden = !input.value;
        if (field.hasAttribute('data-gmf-icon-field-friendly') && input.value && window.Gamification.iconPicker) {
            field.querySelector('[data-gmf-icon-field-name]').textContent = window.Gamification.iconPicker.label(input.value);
        }
    }

    function initIconFieldExtras() {
        document.addEventListener('click', function (event) {
            var clear = event.target.closest('[data-gmf-icon-field-clear]');
            if (!clear || !window.Gamification.iconPicker) return;
            var field = clear.closest('[data-gmf-icon-field]');
            window.Gamification.iconPicker.setFieldValue(field, '');
            syncIconField(field);
            field.querySelector('.gmf-icon-field__display').focus();
        });
        document.addEventListener('change', function (event) {
            var input = event.target.closest('[data-gmf-icon-field-input]');
            if (input) syncIconField(input.closest('[data-gmf-icon-field]'));
        });
    }

    // ------------------------------------------------------------ Badge editor
    // One modal for Create (blank), Edit (the tile's data-gmf-badge-config)
    // and Duplicate: the title, subtitle and primary button follow the mode.
    // A live preview mirrors the name, description, icon (or artwork) and
    // rarity. Save posts the form as multipart data (the artwork file, if
    // one was chosen); the server validates everything - including the
    // image's real type and size - and answers with the stored catalog or
    // field errors shown inline.
    function initBadgeForm() {
        var form = document.querySelector('[data-gmf-badge-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
        var card = document.querySelector('[data-gmf-badges-grid]').closest('[data-gmf-catalog-endpoint]');
        var title = modal.querySelector('#' + modal.id + '-title');
        var subtitle = modal.querySelector('#' + modal.id + '-subtitle');
        var saveBtn = modal.querySelector('[data-gmf-badge-save]');
        var iconField = form.querySelector('[data-gmf-icon-field]');
        var iconInput = iconField.querySelector('[data-gmf-icon-field-input]');
        var artwork = form.querySelector('[name="artwork"]');
        var artworkRemove = form.querySelector('[data-gmf-badge-artwork-remove]');
        var counter = form.querySelector('[data-gmf-char-count]');
        var fields = {
            name: form.querySelector('[name="name"]'),
            description: form.querySelector('[name="description"]'),
            category: form.querySelector('[name="category"]'),
            rarity: form.querySelector('[name="rarity"]'),
            criteria: form.querySelector('[name="criteria"]'),
            xp: form.querySelector('[name="xp_reward"]'),
            max: form.querySelector('[name="max_obtainable"]'),
            active: form.querySelector('[name="active"]'),
        };
        var byServerName = { name: fields.name, description: fields.description, icon: iconInput, category: fields.category, rarity: fields.rarity, criteria: fields.criteria, xp_reward: fields.xp, max_obtainable: fields.max, artwork: artwork };
        var preview = {
            icon: form.querySelector('[data-gmf-badge-preview-icon]'),
            name: form.querySelector('[data-gmf-badge-preview-name]'),
            desc: form.querySelector('[data-gmf-badge-preview-desc]'),
            rarity: form.querySelector('[data-gmf-badge-preview-rarity]'),
        };
        var maxLength = parseInt(fields.description.getAttribute('maxlength'), 10) || 255;
        var MAX_BYTES = 1048576;
        var TYPES = ['image/png', 'image/jpeg', 'image/webp'];
        var TONES = { Common: 'slate', Uncommon: 'green', Rare: 'blue', Epic: 'purple', Legendary: 'yellow' };
        var blank = { id: null, name: '', description: '', icon: 'award', category: '', rarity: 'Common', criteria: 'manual', xp_reward: 100, max_obtainable: 1, active: true, artwork_url: null };
        var current = blank;
        var mode = 'create';
        var chosenUrl = '';        // object URL of a newly chosen file
        var removeExisting = false; // the stored artwork is to be removed on save

        var MODES = {
            create: { title: 'Create Badge', subtitle: 'Set up a new badge to recognize learner achievements.', button: 'Create Badge' },
            edit: { title: 'Edit Badge', subtitle: "Update this badge's appearance, criteria and rewards.", button: 'Save Changes' },
        };

        function setMode(next) {
            mode = next;
            title.textContent = MODES[mode].title;
            subtitle.textContent = MODES[mode].subtitle;
            saveBtn.textContent = MODES[mode].button;
        }

        function artworkShown() {
            return chosenUrl || (!removeExisting && current.artwork_url) || '';
        }

        function updatePreview() {
            preview.name.textContent = fields.name.value.trim() || 'Badge Name';
            preview.desc.textContent = fields.description.value.trim() || 'Badge description will appear here for learners.';
            var rarity = fields.rarity.value || 'Common';
            preview.rarity.className = 'gmf-chip gmf-rarity--' + rarity.toLowerCase();
            preview.rarity.textContent = rarity;
            var url = artworkShown();
            preview.icon.className = 'gmf-badge-preview__icon gmf-pastel-' + (TONES[rarity] || 'blue') + (url ? ' has-artwork' : '');
            if (url) {
                preview.icon.removeAttribute('data-icon-name');
                preview.icon.innerHTML = '';
                var img = document.createElement('img');
                img.src = url;
                img.alt = '';
                preview.icon.appendChild(img);
            } else {
                setLucideIcon(preview.icon, iconInput.value);
            }
            artworkRemove.hidden = !url;
            counter.textContent = fields.description.value.length + '/' + maxLength;
        }

        function clearChosen() {
            if (chosenUrl) URL.revokeObjectURL(chosenUrl);
            chosenUrl = '';
            artwork.value = '';
        }

        // ------------------------------------------------ Validation
        function target(control) {
            return control === iconInput ? iconField.querySelector('.gmf-icon-field__display') : control;
        }

        function setError(control, message) {
            target(control).classList.add('is-invalid');
            target(control).setAttribute('aria-invalid', 'true');
            var el = form.querySelector('#' + control.id + '-error');
            el.textContent = message;
            el.hidden = false;
        }

        function clearError(control) {
            target(control).classList.remove('is-invalid');
            target(control).removeAttribute('aria-invalid');
            var el = form.querySelector('#' + control.id + '-error');
            if (el) { el.textContent = ''; el.hidden = true; }
        }

        var validated = [fields.name, fields.description, iconInput, fields.category, fields.rarity, fields.criteria, fields.xp, fields.max, artwork];

        // Quick client-side check of a chosen file (the server checks the real content).
        function artworkProblem() {
            var file = artwork.files && artwork.files[0];
            if (!file) return '';
            if (TYPES.indexOf(file.type) === -1) return 'Upload a PNG, JPEG or WebP image.';
            if (file.size > MAX_BYTES) return 'The image is too large. Upload a file of at most 1 MB.';
            return '';
        }

        function validate() {
            var invalid = [];
            function fail(control, message) { setError(control, message); invalid.push(control); }
            validated.forEach(clearError);
            if (!fields.name.value.trim()) fail(fields.name, 'Badge name is required.');
            if (!fields.description.value.trim()) fail(fields.description, 'Describe how learners earn this badge.');
            else if (fields.description.value.length > maxLength) fail(fields.description, 'Keep the description to ' + maxLength + ' characters or fewer.');
            if (!iconInput.value) fail(iconInput, 'Choose an icon.');
            else if (window.Gamification.iconPicker && !window.Gamification.iconPicker.isValid(iconInput.value)) fail(iconInput, 'Choose an icon from the list.');
            if (!fields.category.value) fail(fields.category, 'Select a category.');
            if (!fields.rarity.value) fail(fields.rarity, 'Select a rarity.');
            if (!fields.criteria.value) fail(fields.criteria, 'Select how this badge is earned.');
            if (!/^\d+$/.test(fields.xp.value)) fail(fields.xp, fields.xp.value === '' ? 'Enter a reward amount (0 for none).' : 'Enter a whole number of 0 or more.');
            if (!/^\d+$/.test(fields.max.value) || Number(fields.max.value) < 1) fail(fields.max, 'Enter a whole number of 1 or more.');
            var problem = artworkProblem();
            if (problem) fail(artwork, problem);
            if (invalid.length) target(invalid[0]).focus();
            return invalid.length === 0;
        }

        // ------------------------------------------------ Load / save
        function load(config, nextMode) {
            current = Object.assign({}, blank, config);
            setMode(nextMode);
            clearChosen();
            removeExisting = false;
            validated.forEach(clearError);
            fields.name.value = current.name;
            fields.description.value = current.description;
            fields.category.value = current.category;
            fields.rarity.value = current.rarity;
            fields.criteria.value = current.criteria;
            if (!fields.criteria.value) fields.criteria.value = 'manual';
            fields.xp.value = current.xp_reward;
            fields.max.value = current.max_obtainable;
            fields.active.checked = current.active !== false;
            if (window.Gamification.iconPicker) window.Gamification.iconPicker.setFieldValue(iconField, current.icon);
            syncIconField(iconField);
            updatePreview();
        }

        // Capture phase: fill the form before the shared modal handler opens it.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal="' + modal.id + '"]');
            if (!opener) return;
            var item = opener.closest('[data-gmf-badge-item]');
            if (!item) {
                load(blank, 'create');
                return;
            }
            var config = JSON.parse(item.getAttribute('data-gmf-badge-config'));
            if (opener.hasAttribute('data-gmf-badge-duplicate')) {
                // A copy starts without artwork: files belong to one badge.
                load(Object.assign({}, config, { id: null, name: config.name + ' (Copy)', active: true, artwork_url: null }), 'create');
            } else {
                load(config, 'edit');
            }
        }, true);

        form.addEventListener('input', function (event) {
            if (event.target.classList.contains('is-invalid')) clearError(event.target);
            updatePreview();
        });
        form.addEventListener('change', function (event) {
            if (event.target.classList.contains('is-invalid')) clearError(event.target);
            if (event.target === iconInput) clearError(iconInput);
            updatePreview();
        });
        artwork.addEventListener('change', function () {
            var file = artwork.files && artwork.files[0];
            if (chosenUrl) URL.revokeObjectURL(chosenUrl);
            chosenUrl = '';
            clearError(artwork);
            var problem = artworkProblem();
            if (problem) setError(artwork, problem);
            else if (file) chosenUrl = URL.createObjectURL(file);
            updatePreview();
        });
        artworkRemove.addEventListener('click', function () {
            if (chosenUrl) clearChosen();
            else removeExisting = true;
            clearError(artwork);
            updatePreview();
            artwork.focus();
        });
        form.addEventListener('submit', function (event) { event.preventDefault(); });
        modal.addEventListener('gmf:modal-closed', clearChosen);

        saveBtn.addEventListener('click', function () {
            if (!validate() || saveBtn.disabled) return;
            var data = new FormData(form);
            if (!(artwork.files && artwork.files[0])) data.delete('artwork');
            data.set('op', 'save');
            data.set('id', mode === 'edit' ? String(current.id) : '');
            data.set('icon', iconInput.value);
            data.set('active', fields.active.checked ? '1' : '0');
            data.set('artwork_remove', removeExisting ? '1' : '0');
            var editing = mode === 'edit';
            saveBtn.disabled = true;
            saveBtn.setAttribute('aria-busy', 'true');
            catalogPost(card, data).then(function (result) {
                saveBtn.disabled = false;
                saveBtn.removeAttribute('aria-busy');
                var body = result.body;
                if (result.status === 200 && body.ok) {
                    body.editing = editing;
                    document.dispatchEvent(new CustomEvent('gmf:badges-saved', { detail: body }));
                    window.Gamification.closeModal(modal);
                    window.Gamification.toast({ type: 'success', title: body.message });
                    return;
                }
                var first = null;
                Object.keys(body.fields || {}).forEach(function (field) {
                    var control = byServerName[field];
                    if (!control) return;
                    setError(control, body.fields[field]);
                    first = first || control;
                });
                if (first) target(first).focus();
                else catalogFailed(result, 'Badge not saved');
            });
        });
    }

    // ------------------------------------------------------------- Level form
    // One Level modal for Create ("Create Level", defaults), Edit (the row's
    // data-gmf-level-config) and Duplicate. The level number is not typed:
    // it follows from the threshold, so it is shown read-only and updated
    // live from the minimum XP. Client checks mirror the server's
    // (LevelCatalogService::validate); Save posts to the server, whose field
    // errors are shown inline and whose stored ladder replaces the table.
    function initLevelForm() {
        var form = document.querySelector('[data-gmf-level-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
        var card = document.querySelector('[data-gmf-levels-table]').closest('[data-gmf-catalog-endpoint]');
        var saveBtn = modal.querySelector('[data-gmf-level-save]');
        var levels = JSON.parse(form.getAttribute('data-levels') || '[]');
        var defaults = JSON.parse(form.getAttribute('data-defaults') || '{}');
        var number = form.querySelector('[name="number"]');
        var name = form.querySelector('[name="name"]');
        var minXp = form.querySelector('[name="min_xp"]');
        var description = form.querySelector('[name="description"]');
        var active = form.querySelector('[name="active"]');
        var iconField = form.querySelector('[data-gmf-icon-field]');
        var iconInput = iconField.querySelector('[data-gmf-icon-field-input]');
        var counter = form.querySelector('[data-gmf-char-count]');
        var maxLength = parseInt(description.getAttribute('maxlength'), 10) || 255;
        var editingId = null;
        var controls = { name: name, min_xp: minXp, description: description, icon: iconInput, active: active };

        function errorEl(control) {
            return form.querySelector('#' + control.id + '-error') || form.querySelector('#gmf-level-active-error');
        }

        function target(control) {
            return control === iconInput ? iconField.querySelector('.gmf-icon-field__display') : control;
        }

        function setError(control, message) {
            target(control).classList.add('is-invalid');
            target(control).setAttribute('aria-invalid', 'true');
            var el = errorEl(control);
            el.textContent = message;
            el.hidden = false;
        }

        function clearError(control) {
            target(control).classList.remove('is-invalid');
            target(control).removeAttribute('aria-invalid');
            var el = errorEl(control);
            if (el) { el.textContent = ''; el.hidden = true; }
        }

        function clearAll() {
            [name, minXp, description, iconInput, active].forEach(clearError);
        }

        function updateCounter() {
            counter.textContent = description.value.length + '/' + maxLength;
        }

        // The number this level will have: its position by threshold.
        function syncNumber() {
            var others = levels.filter(function (l) { return l.id !== editingId; });
            if (!/^\d+$/.test(minXp.value)) {
                number.value = editingId ? (levels.filter(function (l) { return l.id === editingId; })[0] || {}).number || '' : others.length + 1;
                return;
            }
            var xp = Number(minXp.value);
            number.value = others.filter(function (l) { return l.min_xp < xp; }).length + 1;
        }

        function load(config) {
            // Re-read the ladder each time: the table rewrites data-levels after every save.
            levels = JSON.parse(form.getAttribute('data-levels') || '[]');
            editingId = config.id || null;
            clearAll();
            name.value = config.name || '';
            minXp.value = config.min_xp === null || config.min_xp === undefined ? '' : config.min_xp;
            description.value = config.description || '';
            active.checked = config.active !== false;
            var others = levels.filter(function (l) { return l.id !== editingId; });
            var highest = others.reduce(function (max, l) { return Math.max(max, l.min_xp); }, 0);
            minXp.placeholder = editingId ? '' : 'e.g. ' + (highest ? highest * 2 : 100);
            window.Gamification.iconPicker.setFieldValue(iconField, config.icon || '');
            syncNumber();
            updateCounter();
        }

        function validate() {
            var invalid = [];
            function fail(control, message) { setError(control, message); invalid.push(control); }
            clearAll();
            var others = levels.filter(function (l) { return l.id !== editingId; });

            if (!name.value.trim()) fail(name, 'Level name is required.');

            if (minXp.value === '' && !minXp.validity.badInput) fail(minXp, 'Enter the minimum ' + window.Gamification.pointLabel(2) + '.');
            else if (!/^\d+$/.test(minXp.value)) fail(minXp, 'Enter a whole number of 0 or more.');
            else {
                var taken = others.filter(function (l) { return l.min_xp === Number(minXp.value); })[0];
                if (taken) fail(minXp, 'Level ' + taken.number + ' (' + taken.name + ') already starts at ' + window.Gamification.formatPoints(taken.min_xp) + '. Each level needs its own threshold.');
            }

            if (!iconInput.value) fail(iconInput, 'Choose an icon.');
            else if (!window.Gamification.iconPicker.isValid(iconInput.value)) fail(iconInput, 'Choose an icon from the list.');

            if (description.value.length > maxLength) fail(description, 'Keep the description to ' + maxLength + ' characters or fewer.');

            if (invalid.length) target(invalid[0]).focus();
            return invalid.length === 0;
        }

        // Capture phase: fill the form before the shared modal handler opens it.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal="' + modal.id + '"]');
            if (!opener) return;
            var row = opener.closest('[data-gmf-level-row]');
            var config = defaults;
            if (row) {
                try { config = JSON.parse(row.getAttribute('data-gmf-level-config')); } catch (e) { config = defaults; }
            }
            if (row && opener.hasAttribute('data-gmf-level-duplicate')) {
                // Duplicate = Create, pre-filled from this level; it needs its own threshold.
                config = { id: null, name: config.name + ' (Copy)', min_xp: null, icon: config.icon, description: config.description, active: true };
            }
            load(config);
        }, true);

        form.addEventListener('input', function (event) {
            if (event.target === description) updateCounter();
            if (event.target === minXp) syncNumber();
            if (event.target.classList.contains('is-invalid')) clearError(event.target);
        });
        iconInput.addEventListener('change', function () { clearError(iconInput); });
        form.addEventListener('submit', function (event) { event.preventDefault(); });

        saveBtn.addEventListener('click', function () {
            if (!validate() || saveBtn.disabled) return;
            saveBtn.disabled = true;
            saveBtn.setAttribute('aria-busy', 'true');
            catalogPost(card, {
                op: 'save', id: editingId || '', name: name.value, min_xp: minXp.value,
                icon: iconInput.value, description: description.value, active: active.checked
            }).then(function (result) {
                saveBtn.disabled = false;
                saveBtn.removeAttribute('aria-busy');
                var body = result.body;
                if (result.status === 200 && body.ok) {
                    document.dispatchEvent(new CustomEvent('gmf:levels-saved', { detail: body }));
                    window.Gamification.closeModal(modal);
                    window.Gamification.toast({ type: 'success', title: body.message });
                    return;
                }
                var first = null;
                Object.keys(body.fields || {}).forEach(function (field) {
                    var control = controls[field];
                    if (!control) return;
                    setError(control, body.fields[field]);
                    first = first || control;
                });
                if (first) target(first).focus();
                else catalogFailed(result, 'Level not saved');
            });
        });
    }

    // ----------------------------------------------------------- Settings form
    // Settings -> General -> Point terminology: singular/plural/symbol,
    // presets that fill those fields (which stay editable - edits switch
    // the preset to "Custom") and a live formatting preview. Everything is
    // saved with the page-level "Save Settings" (demo only in Phase 2).
    function initSettingsForm() {
        var form = document.querySelector('[data-gmf-settings-form]');
        if (!form) return;
        var singular = form.querySelector('[name="xp_singular"]');
        var plural = form.querySelector('[name="xp_plural"]');
        var symbol = form.querySelector('[name="xp_symbol"]');
        var presetSelect = form.querySelector('[data-gmf-terminology-preset]');
        var preview = form.querySelector('[data-gmf-terminology-preview]');
        var presets = presetSelect ? JSON.parse(presetSelect.getAttribute('data-presets') || '[]') : [];

        function value(input) {
            return input ? input.value.trim() : '';
        }

        // A punctuation-style symbol ("$", "★") reads as a prefix; a word-
        // style one ("pt") as a suffix.
        function withSymbol(amount, sym) {
            return /^[^A-Za-z0-9]+$/.test(sym) ? sym + amount : amount + ' ' + sym;
        }

        function updatePreview() {
            if (!preview) return;
            var one = value(singular) || value(plural) || 'XP';
            var many = value(plural) || one;
            var parts = one === many ? ['3,750 ' + many] : ['1 ' + one, '3,750 ' + many];
            if (value(symbol)) parts.push(withSymbol('3,750', value(symbol)));
            preview.textContent = parts.join(' \u00b7 ');
        }

        function syncPreset() {
            if (!presetSelect) return;
            var match = presets.filter(function (p) {
                return p.singular === value(singular) && p.plural === value(plural) && p.symbol === value(symbol);
            })[0];
            presetSelect.value = match ? match.label : '';
        }

        if (presetSelect) presetSelect.addEventListener('change', function () {
            var preset = presets.filter(function (p) { return p.label === presetSelect.value; })[0];
            if (!preset) return;
            singular.value = preset.singular;
            plural.value = preset.plural;
            if (symbol) symbol.value = preset.symbol;
            updatePreview();
        });
        [singular, plural, symbol].forEach(function (input) {
            if (!input) return;
            input.addEventListener('input', function () {
                syncPreset();
                updatePreview();
            });
        });
        syncPreset();
        updatePreview();

        // ------------------------------------------------ Dirty state / reset
        // The page renders the tenant's saved settings. Changes show
        // "Unsaved changes" and a leave-page warning until Save; Reset fills
        // in the server's defaults (data-gmf-settings-defaults) for review -
        // nothing is stored until Save.
        var dirtyNote = form.querySelector('[data-gmf-settings-dirty]');
        var resetModal = document.getElementById('gmf-modal-settings-reset');
        var named = [].slice.call(form.querySelectorAll('[name]'));

        function snapshot() {
            var state = {};
            named.forEach(function (el) { state[el.name] = el.type === 'checkbox' ? el.checked : el.value; });
            return state;
        }

        function same(a, b) {
            return JSON.stringify(a) === JSON.stringify(b);
        }

        var saved = snapshot();
        var defaults = saved;
        try {
            defaults = JSON.parse(form.getAttribute('data-gmf-settings-defaults') || 'null') || saved;
        } catch (e) { /* keep the saved state as the fallback */ }

        function refreshDirty() {
            if (dirtyNote) dirtyNote.hidden = same(snapshot(), saved);
        }

        // The Position and Celebration level selects update this page's toast
        // container live, so the preview (and any toast) shows where and how
        // notifications will appear.
        var positionSelect = form.querySelector('[name="notifications[position]"]');
        function syncToastPosition() {
            if (positionSelect) window.Gamification.setToastPosition(positionSelect.value);
        }
        if (positionSelect) positionSelect.addEventListener('change', syncToastPosition);
        var levelSelect = form.querySelector('[name="notifications[celebration]"]');
        var previewNote = form.querySelector('[data-gmf-preview-note]');
        function syncCelebrationLevel() {
            if (levelSelect) window.Gamification.setCelebrationLevel(levelSelect.value);
            if (previewNote) previewNote.innerHTML = '';
        }
        if (levelSelect) levelSelect.addEventListener('change', syncCelebrationLevel);

        function applyState(state) {
            named.forEach(function (el) {
                if (!(el.name in state)) return;
                if (el.type === 'checkbox') el.checked = state[el.name];
                else el.value = state[el.name];
            });
            syncPreset();
            updatePreview();
            syncToastPosition();
            syncCelebrationLevel();
            refreshDirty();
        }

        form.addEventListener('input', refreshDirty);
        form.addEventListener('change', refreshDirty);
        window.addEventListener('beforeunload', function (event) {
            if (same(snapshot(), saved)) return;
            event.preventDefault();
            event.returnValue = '';
        });

        // ------------------------------------------------ Save
        // Posts the whole form to this page (same route, POST). The server
        // checks the manage permission and the CSRF signature, validates
        // every field and answers JSON: the saved state, or field errors
        // shown inline (the .is-invalid / .gmf-field-error convention).
        var submitBtn = form.querySelector('button[type="submit"]');

        function controlFor(name) {
            return named.filter(function (el) { return el.name === name; })[0] || null;
        }

        function clearFieldErrors() {
            [].forEach.call(form.querySelectorAll('.is-invalid'), function (el) {
                el.classList.remove('is-invalid');
                el.removeAttribute('aria-invalid');
            });
            [].forEach.call(form.querySelectorAll('[data-gmf-settings-error]'), function (el) { el.remove(); });
        }

        function showFieldErrors(fields) {
            var first = null;
            var unplaced = [];
            Object.keys(fields || {}).forEach(function (name) {
                var control = controlFor(name);
                var field = control && control.closest('.gmf-field');
                if (!field) { unplaced.push(fields[name]); return; }
                control.classList.add('is-invalid');
                control.setAttribute('aria-invalid', 'true');
                var error = document.createElement('p');
                error.className = 'gmf-field-error';
                error.id = (control.id || control.name) + '-server-error';
                error.setAttribute('data-gmf-settings-error', '');
                error.textContent = fields[name];
                field.appendChild(error);
                control.setAttribute('aria-describedby', ((control.getAttribute('aria-describedby') || '').replace(error.id, '') + ' ' + error.id).trim());
                first = first || control;
            });
            if (first) first.focus();
            return unplaced;
        }

        form.addEventListener('input', function (event) {
            if (event.target.classList && event.target.classList.contains('is-invalid')) {
                event.target.classList.remove('is-invalid');
                event.target.removeAttribute('aria-invalid');
                var error = document.getElementById((event.target.id || event.target.name) + '-server-error');
                if (error) error.remove();
            }
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!window.fetch || !window.FormData) return;
            clearFieldErrors();
            var token = form.getAttribute('data-gmf-csrf') || '';
            var data = new FormData(form);
            data.append('authentic_request', token);
            if (submitBtn) { submitBtn.disabled = true; submitBtn.setAttribute('aria-busy', 'true'); }
            window.fetch(form.getAttribute('action'), {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { 'X-Signature': token, 'Accept': 'application/json' }
            }).then(function (response) {
                return response.json().catch(function () { return { ok: false }; }).then(function (body) {
                    return { status: response.status, body: body || {} };
                });
            }).then(function (result) {
                var body = result.body;
                if (result.status === 200 && body.ok) {
                    if (body.state) applyState(body.state);
                    if (body.terminology) window.Gamification.setTerminology(body.terminology);
                    saved = snapshot();
                    refreshDirty();
                    window.Gamification.toast({ type: 'success', title: 'Settings saved', message: body.message || 'Your settings have been saved.' });
                    return;
                }
                var unplaced = result.status === 422 ? showFieldErrors(body.fields) : [];
                window.Gamification.toast({
                    type: 'error',
                    title: result.status === 422 ? 'Settings not saved' : 'Could not save settings',
                    message: unplaced.length ? unplaced.join(' ') : (body.error || 'Please try again.')
                });
            }).catch(function () {
                window.Gamification.toast({ type: 'error', title: 'Could not save settings', message: 'Check your connection and try again.' });
            }).then(function () {
                if (submitBtn) { submitBtn.disabled = false; submitBtn.removeAttribute('aria-busy'); }
            });
        });

        var resetBtn = form.querySelector('[data-gmf-settings-reset]');
        if (resetBtn) resetBtn.addEventListener('click', function () {
            if (same(snapshot(), defaults)) {
                window.Gamification.toast({ type: 'info', title: 'Already using the defaults', message: 'Nothing to reset.' });
                return;
            }
            window.Gamification.openModal(resetModal.id);
        });
        if (resetModal) resetModal.querySelector('[data-gmf-settings-reset-confirm]').addEventListener('click', function () {
            applyState(defaults);
            window.Gamification.closeModal(resetModal);
            window.Gamification.toast({ type: 'info', icon: 'rotate-ccw', title: 'Defaults restored', message: 'Review them, then click Save Settings to keep them.' });
        });

        // "Preview a celebration toast" renders through the same
        // Gamification.toast() as real notifications, in the selected
        // celebration level. With "None" there is nothing to preview, so it
        // explains that inline instead (admin feedback, not a toast).
        var previewToast = form.querySelector('[data-gmf-preview-toast]');
        if (previewToast) previewToast.addEventListener('click', function () {
            var level = levelSelect ? levelSelect.value : 'standard';
            if (level === 'none') {
                if (previewNote) {
                    previewNote.innerHTML = '<i data-lucide="bell-off" aria-hidden="true"></i><span><strong>Celebration notifications are disabled.</strong> ' +
                        'Learners won\'t see celebration toasts; rewards, levels and badges are still granted.</span>';
                    window.Gamification.refreshIcons();
                }
                return;
            }
            if (previewNote) previewNote.innerHTML = '';
            window.Gamification.toast({ type: 'level', title: 'Level up!', message: 'You reached Level 4 — Expert', celebrationLevel: level });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initRuleBuilder();
        initRulesTable();
        initChallengeBuilder();
        initLeaderboardAdmin();
        initRewardsAdmin();
        initReports();
        initPollsTable();
        initPollEditor();
        initQuizzesTable();
        initQuizBuilder();
        initDemoForms();
        initLearnersAdmin();
        initTransactionsLedger();
        initEventLog();
        initSettingsForm();
        initLevelForm();
        initLevelsTable();
        initIconFieldExtras();
        initBadgeCatalog();
        initBadgeForm();
        initAchievementsTable();
        initAchievementForm();
        initChallengesTable();
    });
})();
