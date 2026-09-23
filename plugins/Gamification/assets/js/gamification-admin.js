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
    // Single-screen WHEN / IF / THEN builder shared by "New Rule" and each
    // row's "Edit". Everything it offers (events, condition fields and their
    // operators/values, reward types, frequencies, badges, create defaults)
    // comes from GamificationMockData::ruleBuilderDefinition() via
    // data-definition. Condition/reward rows are built here and the
    // natural-language preview is regenerated from the form on every change.
    // Phase 2: Save only validates and shows the demo toast.
    function initRuleBuilder() {
        var form = document.querySelector('[data-gmf-rule-builder]');
        if (!form) return;

        var esc = window.Gamification.escapeHtml;
        var modal = form.closest('.gmf-modal-overlay');
        var def = JSON.parse(form.getAttribute('data-definition') || '{}');
        var events = indexBy(def.events, 'code');
        var fields = indexBy(def.fields, 'key');
        var rewardTypes = indexBy(def.reward_types, 'code');
        var frequencies = indexBy(def.frequencies, 'code');
        var pointLabel = def.point_label || 'XP';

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

        function asOptions(values) {
            return values.map(function (v) { return { value: v, label: v }; });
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
            var fieldList = (def.fields || []).map(function (f) { return { value: f.key, label: f.label }; });
            row.querySelector('[data-role="controls"]').innerHTML =
                '<div class="gmf-rb-control gmf-rb-control--icon gmf-rb-row__type">' +
                '<span class="gmf-rb-control__icon" data-role="icon" aria-hidden="true"></span>' +
                '<select data-role="field">' + optionTags(fieldList) + '</select></div>' +
                '<div class="gmf-rb-control gmf-rb-row__operator"><select data-role="operator"></select></div>' +
                '<div class="gmf-rb-row__value" data-role="value-wrap"></div>';
            var fieldSelect = row.querySelector('[data-role="field"]');
            if (condition.field && fields[condition.field]) fieldSelect.value = condition.field;
            renderConditionControls(row, condition.operator, condition.value);
            return row;
        }

        function renderConditionControls(row, operator, value) {
            var field = fields[row.querySelector('[data-role="field"]').value];
            var opSelect = row.querySelector('[data-role="operator"]');
            opSelect.innerHTML = optionTags(field.operators.map(function (code) {
                return { value: code, label: def.operators[code].label };
            }));
            if (operator && field.operators.indexOf(operator) !== -1) opSelect.value = operator;

            var html;
            if (field.type === 'select') {
                var values = field.options.slice();
                if (value && values.indexOf(value) === -1) values.unshift(value);
                html = '<div class="gmf-rb-control"><select data-role="value">' + optionTags(asOptions(values), 'Select a value…') + '</select></div>';
            } else if (field.type === 'number') {
                html = '<div class="gmf-rb-input-group">' +
                    '<input type="number" data-role="value" step="1" inputmode="numeric" placeholder="Enter a number"' +
                    (field.min !== undefined ? ' min="' + field.min + '"' : '') +
                    (field.max !== undefined ? ' max="' + field.max + '"' : '') + '>' +
                    (field.unit ? '<span class="gmf-rb-input-group__suffix">' + esc(field.unit) + '</span>' : '') +
                    '</div>';
            } else {
                html = '<div class="gmf-rb-control"><input type="text" data-role="value" placeholder="Enter text"></div>';
            }
            row.querySelector('[data-role="value-wrap"]').innerHTML = html;
            var valueControl = row.querySelector('[data-role="value"]');
            if (value !== undefined && value !== null) valueControl.value = value;
            else if (field.type === 'select' && field.options.length) valueControl.value = field.options[0];
            valueControl.setAttribute('aria-describedby', row.getAttribute('data-error-id'));
            row.querySelector('[data-role="icon"]').innerHTML = icon(field.icon);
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
                if (reward.badge && badges.indexOf(reward.badge) === -1) badges.unshift(reward.badge);
                wrap.innerHTML = '<div class="gmf-rb-control"><select data-role="badge">' + optionTags(asOptions(badges), 'Select a badge…') + '</select></div>';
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
        function updateEvent() {
            var ev = events[eventSelect.value];
            eventHelp.textContent = ev ? ev.description : 'Choose the LMS activity that should trigger this rule.';
            eventIcon.innerHTML = icon(ev ? ev.icon : 'zap');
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
            var field = fields[row.querySelector('[data-role="field"]').value];
            var operator = def.operators[row.querySelector('[data-role="operator"]').value];
            var control = row.querySelector('[data-role="value"]');
            var raw = control.value.trim();
            if (!field || !operator || raw === '') return null;
            var value = raw;
            if (field.type === 'number') {
                if (!isFinite(Number(raw))) return null;
                value = formatNumber(raw) + (field.unit === '%' ? '%' : (field.unit ? ' ' + field.unit : ''));
            } else if (field.type === 'text') {
                value = '“' + raw + '”';
            }
            return esc(field.noun + ' ' + operator.phrase + ' ' + value);
        }

        function rewardPhrase(row) {
            var type = row.querySelector('[data-role="type"]').value;
            if (type === 'xp') {
                var amount = row.querySelector('[data-role="amount"]').value;
                if (amount === '' || !(Number(amount) > 0)) return null;
                return '<strong>' + esc(formatNumber(amount) + ' ' + pointLabel) + '</strong>';
            }
            var badge = row.querySelector('[data-role="badge"]').value;
            return badge ? 'the <span class="gmf-rb-chip">' + esc(badge) + '</span> badge' : null;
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
                var field = fields[row.querySelector('[data-role="field"]').value];
                var control = row.querySelector('[data-role="value"]');
                var value = control.value.trim();
                if (field.type === 'number') {
                    if (control.validity && control.validity.badInput) fail(control, 'Enter a valid number.');
                    else if (value === '') fail(control, 'Enter a number.');
                    else if (!isFinite(Number(value))) fail(control, 'Enter a valid number.');
                    else if ((field.min !== undefined && Number(value) < field.min) || (field.max !== undefined && Number(value) > field.max)) {
                        fail(control, field.max !== undefined ? 'Enter a number between ' + field.min + ' and ' + field.max + '.' : 'Enter a number of at least ' + field.min + '.');
                    }
                } else if (value === '') {
                    fail(control, field.type === 'select' ? 'Select a value.' : 'Enter a value.');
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
        function load(config) {
            config = config || def.defaults || {};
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
            updateEvent();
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
            load(config);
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
            if (target === eventSelect) updateEvent();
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

        var saveBtn = modal ? modal.querySelector('[data-gmf-rule-save]') : null;
        if (saveBtn) saveBtn.addEventListener('click', function (event) {
            event.preventDefault();
            if (!validate()) return;
            demoSave('Rule preview saved');
            window.Gamification.closeModal(modal);
        });

        load(def.defaults);
    }

    // ------------------------------------------------------------- Row menus
    // The per-row "..." menus (Reward Rules, Levels): a Bootstrap
    // .dropdown-menu (.gmf-row-menu) positioned with position: fixed next to
    // its trigger, so the table wrapper's overflow can't clip it. One shared
    // controller: only one menu is open at a time, and outside click,
    // Escape (focus back to the trigger), resize and scroll close it.
    var rowMenuController = null;

    function getRowMenu() {
        if (rowMenuController) return rowMenuController;
        var openMenu = null;
        var openTrigger = null;

        function close() {
            if (openMenu) {
                openMenu.classList.remove('show');
                openMenu.style.top = '';
                openMenu.style.left = '';
            }
            if (openTrigger) openTrigger.setAttribute('aria-expanded', 'false');
            openMenu = null;
            openTrigger = null;
        }

        function open(trigger, menu) {
            close();
            menu.classList.add('show');
            var rect = trigger.getBoundingClientRect();
            var menuWidth = menu.offsetWidth;
            var left = Math.max(8, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 8));
            menu.style.top = Math.round(rect.bottom - 30) + 'px';
            menu.style.left = Math.round(left) + 'px';
            trigger.setAttribute('aria-expanded', 'true');
            openMenu = menu;
            openTrigger = trigger;
        }

        function toggle(trigger) {
            var menu = trigger.parentElement.querySelector('.gmf-row-menu');
            if (!menu) return;
            if (openMenu === menu) close();
            else open(trigger, menu);
        }

        document.addEventListener('click', function (event) {
            if (!openMenu) return;
            if (openMenu.contains(event.target) || (openTrigger && openTrigger.contains(event.target))) return;
            close();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && openMenu) {
                var trigger = openTrigger;
                close();
                if (trigger) trigger.focus();
            }
        });
        window.addEventListener('resize', close);
        window.addEventListener('scroll', close, true);

        rowMenuController = { open: open, close: close, toggle: toggle };
        return rowMenuController;
    }

    // ---------------------------------------------------------- Reward rules table
    // Search/status filtering and the per-row "..." menu (Enable/Disable,
    // Duplicate, Delete) for the Reward Rules table. All state lives in the
    // DOM (data-gmf-rule-status / data-gmf-rule-search on each <tr>) and
    // nothing is persisted - Phase 2 mock UI only.
    function initRulesTable() {
        var table = document.querySelector('[data-gmf-rules-table]');
        if (!table) return;

        var searchInput = document.getElementById('gmf-rules-search');
        var statusSelect = document.getElementById('gmf-rules-status');
        var countEl = document.querySelector('[data-gmf-rules-count]');
        var wrap = document.querySelector('[data-gmf-rules-wrap]');
        var emptyState = document.querySelector('[data-gmf-rules-empty]');

        var rowMenu = getRowMenu();
        var closeRowMenu = rowMenu.close;

        function applyFilters() {
            if (!searchInput || !statusSelect || !countEl) return;
            var query = searchInput.value.trim().toLowerCase();
            var status = statusSelect.value;
            var rows = [].slice.call(table.querySelectorAll('tbody tr[data-gmf-rule-row]'));
            var visible = 0;
            rows.forEach(function (row) {
                var matchesQuery = !query || (row.getAttribute('data-gmf-rule-search') || '').indexOf(query) !== -1;
                var matchesStatus = status === 'all' || row.getAttribute('data-gmf-rule-status') === status;
                var show = matchesQuery && matchesStatus;
                row.hidden = !show;
                if (show) visible += 1;
            });
            countEl.textContent = visible + (visible === 1 ? ' rule' : ' rules');
            if (wrap) wrap.hidden = visible === 0;
            if (emptyState) emptyState.hidden = visible !== 0;
        }

        function setRowStatus(row, status) {
            row.setAttribute('data-gmf-rule-status', status.toLowerCase());
            var pill = row.querySelector('[data-gmf-rule-status-pill]');
            if (pill) {
                pill.className = 'gmf-chip gmf-chip--dot gmf-chip--status-' + status.toLowerCase();
                pill.textContent = status;
            }
            var toggleBtn = row.querySelector('[data-gmf-rule-action="toggle-status"]');
            if (toggleBtn) {
                var isActive = status === 'Active';
                toggleBtn.innerHTML = '<i data-lucide="' + (isActive ? 'pause' : 'play') + '" aria-hidden="true"></i> <span>' + (isActive ? 'Disable' : 'Enable') + '</span>';
            }
            window.Gamification.refreshIcons();
        }

        function duplicateRow(row) {
            var clone = row.cloneNode(true);
            var nameEl = clone.querySelector('[data-gmf-rule-name]');
            if (nameEl) nameEl.textContent = nameEl.textContent + ' (Copy)';
            clone.setAttribute('data-gmf-rule-search', (clone.getAttribute('data-gmf-rule-search') || '') + ' copy');
            try {
                var config = JSON.parse(clone.getAttribute('data-gmf-rule-config'));
                config.name += ' (Copy)';
                clone.setAttribute('data-gmf-rule-config', JSON.stringify(config));
            } catch (e) { /* no builder config on this row */ }
            var menu = clone.querySelector('.gmf-row-menu');
            if (menu) { menu.classList.remove('show'); menu.style.top = ''; menu.style.left = ''; }
            var trigger = clone.querySelector('[data-gmf-row-menu-trigger]');
            if (trigger) trigger.setAttribute('aria-expanded', 'false');
            row.insertAdjacentElement('afterend', clone);
        }

        function confirmDelete(row) {
            var nameEl = row.querySelector('[data-gmf-rule-name]');
            var name = nameEl ? nameEl.textContent : 'this rule';

            function remove() {
                row.remove();
                applyFilters();
            }

            if (typeof window.Swal !== 'undefined') {
                window.Swal.fire({
                    title: 'Delete "' + name + '"?',
                    text: 'This only removes the mock rule from this preview - nothing is deleted from a database.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Delete',
                    cancelButtonText: 'Cancel',
                    buttonsStyling: false,
                    customClass: { confirmButton: 'gmf-btn gmf-btn--danger gmf-btn--sm', cancelButton: 'gmf-btn gmf-btn--ghost gmf-btn--sm' },
                }).then(function (result) {
                    if (result.isConfirmed) remove();
                });
            } else if (window.confirm('Delete "' + name + '"? This only affects this mock preview.')) {
                remove();
            }
        }

        table.addEventListener('click', function (event) {
            var menuTrigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (menuTrigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(menuTrigger);
                return;
            }

            var action = event.target.closest('[data-gmf-rule-action]');
            if (!action) return;
            event.preventDefault();
            var row = action.closest('tr');
            var kind = action.getAttribute('data-gmf-rule-action');
            closeRowMenu();

            if (kind === 'toggle-status') {
                setRowStatus(row, row.getAttribute('data-gmf-rule-status') === 'active' ? 'Disabled' : 'Active');
                applyFilters();
            } else if (kind === 'duplicate') {
                duplicateRow(row);
                applyFilters();
            } else if (kind === 'delete') {
                confirmDelete(row);
            }
        });

        if (searchInput) searchInput.addEventListener('input', applyFilters);
        if (statusSelect) statusSelect.addEventListener('change', applyFilters);
        document.addEventListener('click', function (event) {
            if (!event.target.closest('[data-gmf-rules-reset]')) return;
            if (searchInput) searchInput.value = '';
            if (statusSelect) statusSelect.value = 'all';
            applyFilters();
        });

        applyFilters();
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

    // ------------------------------------------------------------ Pagination
    // Client-side "< 1 2 3 >" pager (.gmf-pagination) shared by the Levels
    // and Badges management cards. Buttons carry data-page; the caller
    // listens for clicks and re-renders.
    function renderPager(nav, page, pages) {
        var html = '<button type="button" data-page="' + (page - 1) + '" aria-label="Previous page"' + (page === 1 ? ' disabled' : '') + '><i data-lucide="chevron-left" aria-hidden="true"></i></button>';
        for (var p = 1; p <= pages; p++) {
            html += '<button type="button" data-page="' + p + '"' + (p === page ? ' class="is-active" aria-current="page"' : '') + ' aria-label="Page ' + p + '">' + p + '</button>';
        }
        html += '<button type="button" data-page="' + (page + 1) + '" aria-label="Next page"' + (page === pages ? ' disabled' : '') + '><i data-lucide="chevron-right" aria-hidden="true"></i></button>';
        nav.innerHTML = html;
        window.Gamification.refreshIcons();
    }

    // ------------------------------------------------------------ Levels table
    // Level Ladder card: search, client-side pagination, reorder and the
    // per-row menu (Duplicate, Disable/Enable). Phase 2 mock behaviour only.
    // Reordering moves a level (name, icon, description, status) up or down
    // the ladder while each rung keeps its number and XP threshold, so the
    // thresholds always climb. The level form's data-levels is kept in sync
    // so its validation checks the current ladder.
    function initLevelsTable() {
        var table = document.querySelector('[data-gmf-levels-table]');
        if (!table) return;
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
        var esc = window.Gamification.escapeHtml;

        function rows() {
            return [].slice.call(tbody.querySelectorAll('tr[data-gmf-level-row]'));
        }

        function config(row) {
            return JSON.parse(row.getAttribute('data-gmf-level-config'));
        }

        // Rungs (number, threshold, formatted threshold) by position, taken
        // from the initial order - they never move.
        var rungs = rows().map(function (row) {
            var c = config(row);
            return { number: c.number, min_xp: c.min_xp, label: row.getAttribute('data-gmf-level-xp-label') };
        });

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

        // Re-applies each position's rung and the per-row labels/states
        // after a reorder or status change.
        function syncLadder() {
            var all = rows();
            all.forEach(function (row, index) {
                var c = config(row);
                var rung = rungs[index];
                c.number = rung.number;
                c.min_xp = rung.min_xp;
                row.setAttribute('data-gmf-level-config', JSON.stringify(c));
                row.setAttribute('data-gmf-level-xp-label', rung.label);
                row.querySelector('[data-gmf-level-number]').textContent = rung.number;
                row.querySelector('[data-gmf-level-xp]').textContent = rung.label;
                row.querySelector('[data-gmf-level-move="up"]').disabled = index === 0;
                row.querySelector('[data-gmf-level-move="down"]').disabled = index === all.length - 1;
                var toggle = row.querySelector('[data-gmf-level-action="toggle-status"]');
                // Every learner starts on the first level, so it can't be disabled.
                var lockFirst = index === 0 && c.active;
                toggle.disabled = lockFirst;
                if (lockFirst) toggle.setAttribute('title', 'The first level can’t be disabled — every learner starts here.');
                else toggle.removeAttribute('title');
            });
            if (levelForm) {
                levelForm.setAttribute('data-levels', JSON.stringify(all.map(function (row) {
                    var c = config(row);
                    return { id: c.id, number: c.number, min_xp: c.min_xp };
                })));
            }
        }

        function move(row, direction) {
            var sibling = direction === 'up' ? row.previousElementSibling : row.nextElementSibling;
            if (!sibling) return;
            if (direction === 'up') tbody.insertBefore(row, sibling);
            else tbody.insertBefore(sibling, row);
            syncLadder();
            render();
            var button = row.querySelector('[data-gmf-level-move="' + direction + '"]');
            // Keep focus on the moved level; fall back to the other arrow at the ends.
            (button.disabled ? row.querySelector('[data-gmf-level-move="' + (direction === 'up' ? 'down' : 'up') + '"]') : button).focus();
            var c = config(row);
            if (liveStatus) liveStatus.textContent = c.name + ' is now Level ' + c.number + '.';
        }

        function toggleStatus(row) {
            var c = config(row);
            c.active = !c.active;
            row.setAttribute('data-gmf-level-config', JSON.stringify(c));
            row.setAttribute('data-gmf-level-status', c.active ? 'active' : 'disabled');
            var pill = row.querySelector('[data-gmf-level-status-pill]');
            pill.className = 'gmf-chip gmf-chip--status-' + (c.active ? 'active' : 'disabled');
            pill.textContent = c.active ? 'Active' : 'Disabled';
            var toggle = row.querySelector('[data-gmf-level-action="toggle-status"]');
            toggle.innerHTML = '<i data-lucide="' + (c.active ? 'pause' : 'play') + '" aria-hidden="true"></i> <span>' + esc(c.active ? 'Disable' : 'Enable') + '</span>';
            window.Gamification.refreshIcons();
            syncLadder();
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
                toggleStatus(action.closest('tr'));
                return;
            }
            // Duplicate opens the Level modal (handled by initLevelForm).
            if (event.target.closest('[data-gmf-level-duplicate]')) rowMenu.close();
        });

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

        syncLadder();
        render();
    }

    // ---------------------------------------------------------- Badge catalog
    // Badge Catalog card: search + category + rarity filters, client-side
    // pagination (shared pager), and the per-badge menu (Duplicate,
    // Disable/Enable). No Delete: the plan's badge lifecycle is
    // create/edit/deactivate. Phase 2 mock behaviour only.
    function initBadgeCatalog() {
        var grid = document.querySelector('[data-gmf-badges-grid]');
        if (!grid) return;
        var searchInput = document.getElementById('gmf-badges-search');
        var categorySelect = document.getElementById('gmf-badges-category');
        var raritySelect = document.getElementById('gmf-badges-rarity');
        var emptyState = document.querySelector('[data-gmf-badges-empty]');
        var countEl = document.querySelector('[data-gmf-badges-count]');
        var pager = document.querySelector('[data-gmf-badges-pager]');
        var perPage = parseInt(grid.getAttribute('data-per-page'), 10) || 8;
        var page = 1;
        var rowMenu = getRowMenu();
        var esc = window.Gamification.escapeHtml;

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

        function toggleStatus(item) {
            var c = JSON.parse(item.getAttribute('data-gmf-badge-config'));
            c.active = !c.active;
            item.setAttribute('data-gmf-badge-config', JSON.stringify(c));
            var pill = item.querySelector('[data-gmf-badge-status-pill]');
            pill.className = 'gmf-chip gmf-chip--status-' + (c.active ? 'active' : 'disabled');
            pill.textContent = c.active ? 'Active' : 'Disabled';
            var toggle = item.querySelector('[data-gmf-badge-action="toggle-status"]');
            toggle.innerHTML = '<i data-lucide="' + (c.active ? 'pause' : 'play') + '" aria-hidden="true"></i> <span>' + esc(c.active ? 'Disable' : 'Enable') + '</span>';
            window.Gamification.refreshIcons();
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
            if (action) {
                rowMenu.close();
                toggleStatus(action.closest('[data-gmf-badge-item]'));
                return;
            }
            if (event.target.closest('[data-gmf-badge-duplicate]')) rowMenu.close();
        });

        // Mock save from the badge editor: update the card, or add a new one
        // at the top of the catalog.
        var pointLabel = grid.getAttribute('data-point-label') || 'XP';
        document.addEventListener('gmf:badge-saved', function (event) {
            var c = event.detail;
            var item = items().filter(function (el) { return JSON.parse(el.getAttribute('data-gmf-badge-config')).id === c.id; })[0];
            var isNew = !item;
            if (isNew) {
                item = items()[0].cloneNode(true);
                item.querySelector('[data-gmf-badge-name]').id = 'gmf-badge-' + c.id + '-name';
                item.setAttribute('aria-labelledby', 'gmf-badge-' + c.id + '-name');
                item.querySelector('[data-gmf-badge-earned]').textContent = '0 learners earned this';
                grid.insertBefore(item, grid.firstChild);
            }
            item.setAttribute('data-gmf-badge-config', JSON.stringify(c));
            item.setAttribute('data-category', c.category);
            item.setAttribute('data-rarity', c.rarity);
            item.setAttribute('data-search', [c.name, c.description, c.category, c.criteria_text, c.rarity].join(' ').toLowerCase());
            var icon = item.querySelector('[data-gmf-badge-icon]');
            icon.className = 'gmf-badge-tile__icon gmf-pastel-' + (c.tone || 'blue');
            icon.innerHTML = '<i data-lucide="' + esc(c.icon) + '" aria-hidden="true"></i>';
            var rarity = item.querySelector('[data-gmf-badge-rarity]');
            rarity.className = 'gmf-chip gmf-rarity--' + c.rarity.toLowerCase();
            rarity.textContent = c.rarity;
            item.querySelector('[data-gmf-badge-name]').textContent = c.name;
            item.querySelector('[data-gmf-badge-description]').textContent = c.description;
            item.querySelector('[data-gmf-badge-criteria]').textContent = c.criteria_text;
            item.querySelector('[data-gmf-badge-xp]').textContent = '+' + c.xp_reward.toLocaleString('en-US') + ' ' + pointLabel;
            item.querySelector('.gmf-badge-tile__edit').setAttribute('aria-label', 'Edit ' + c.name);
            item.querySelector('[data-gmf-row-menu-trigger]').setAttribute('aria-label', 'More actions for ' + c.name);
            item.querySelector('.gmf-row-menu').setAttribute('aria-label', 'More actions for ' + c.name);
            // Reuse the status toggle to render the pill and menu label.
            c.active = !c.active;
            item.setAttribute('data-gmf-badge-config', JSON.stringify(c));
            toggleStatus(item);
            window.Gamification.refreshIcons();
            if (isNew) page = 1;
            render();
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
    // menu (Duplicate, Disable/Enable; no Delete - the plan's achievement
    // lifecycle is create/edit/deactivate). Edit/Duplicate open the
    // achievement editor (initAchievementForm). Phase 2 mock behaviour only.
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
        var esc = window.Gamification.escapeHtml;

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

        function toggleStatus(row) {
            var c = JSON.parse(row.getAttribute('data-gmf-achievement-config'));
            c.active = !c.active;
            row.setAttribute('data-gmf-achievement-config', JSON.stringify(c));
            row.setAttribute('data-status', c.active ? 'active' : 'disabled');
            var pill = row.querySelector('[data-gmf-achievement-status-pill]');
            pill.className = 'gmf-chip gmf-chip--dot gmf-chip--status-' + (c.active ? 'active' : 'disabled');
            pill.textContent = c.active ? 'Active' : 'Disabled';
            var toggle = row.querySelector('[data-gmf-achievement-action="toggle-status"]');
            toggle.innerHTML = '<i data-lucide="' + (c.active ? 'pause' : 'play') + '" aria-hidden="true"></i> <span>' + esc(c.active ? 'Disable' : 'Enable') + '</span>';
            window.Gamification.refreshIcons();
            render();
        }

        table.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-gmf-row-menu-trigger]');
            if (trigger) {
                event.preventDefault();
                event.stopPropagation();
                rowMenu.toggle(trigger);
                return;
            }
            var action = event.target.closest('[data-gmf-achievement-action]');
            if (action) {
                rowMenu.close();
                toggleStatus(action.closest('tr'));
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
    // preview mirrors icon, name, description, reward and badge. Saving
    // only validates and shows the demo toast (Phase 2 - nothing persisted).
    function initAchievementForm() {
        var form = document.querySelector('[data-gmf-achievement-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
        var esc = window.Gamification.escapeHtml;
        var title = modal.querySelector('#' + modal.id + '-title');
        var subtitle = modal.querySelector('#' + modal.id + '-subtitle');
        var saveBtn = modal.querySelector('[data-gmf-achievement-save]');
        var types = JSON.parse(form.getAttribute('data-progress-types') || '{}');
        var badges = {};
        JSON.parse(form.getAttribute('data-badges') || '[]').forEach(function (b) { badges[b.name] = b; });
        var levels = JSON.parse(form.getAttribute('data-levels') || '[]');
        var pointLabel = form.getAttribute('data-point-label') || 'XP';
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
        var blank = { id: null, name: '', description: '', icon: 'trophy', tone: 'blue', type: 'course_completion', target: 10, scope: 'all', scope_value: '', min_score: null, xp_reward: 500, badge: '', active: true };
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
            if (!scope) return { scope: '', value: '' };
            var select = scope.querySelector('[data-gmf-ach-scope-select]');
            var sub = scope.querySelector('[data-gmf-ach-sub]:not([hidden]) [data-gmf-ach-scope-value]');
            return { scope: select ? select.value : '', value: sub ? sub.value : '' };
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
                    html = 'Learner must complete ' + qty + (s.scope === 'specific' ? ' in ' + esc(s.value) : s.scope === 'category' ? ' in the ' + esc(s.value) + ' category' : '') + ' to unlock this achievement.';
                    break;
                case 'lo_completion':
                    html = 'Learner must complete ' + qty + (s.scope === 'type' ? ' of type ' + esc(s.value) : s.scope === 'course' ? ' in ' + esc(s.value) : '') + ' to unlock this achievement.';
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
                        ? 'Learner must earn the <span class="gmf-ach-condition__chip">' + esc(s.value) + '</span> badge.'
                        : 'Learner must earn ' + qty + (s.scope === 'category' ? ' from the ' + esc(s.value) + ' category' : '') + '.';
                    break;
                case 'level_reached':
                    var level = levels.filter(function (l) { return String(l.number) === f.level.value; })[0];
                    html = 'Learner must reach <span class="gmf-ach-condition__chip">' + esc(level ? level.name + ' — Level ' + level.number : 'a level') + '</span>.';
                    break;
                case 'learning_streak':
                    html = 'Learner must maintain a ' + (hasN ? '<span class="gmf-ach-condition__chip">' + number(n) + '-day</span>' : qty) + ' learning streak.';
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

        var validated = [f.name, iconInput, f.description, f.type, f.target, f.level, f.minScore, f.xp];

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
            f.level.value = String(current.target);
            if (!f.level.value) f.level.value = f.level.options[0].value;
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
            if (!validate()) return;
            demoSave(mode === 'create' ? 'Achievement created' : 'Achievement saved');
            window.Gamification.closeModal(modal);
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
    // Phase 2 mock behaviour only - nothing is persisted.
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

        function setStatus(row, status) {
            var c = data(row);
            c.status = status;
            row.setAttribute('data-gmf-challenge', JSON.stringify(c));
            row.setAttribute('data-status', status.toLowerCase());
            var pill = row.querySelector('[data-gmf-challenge-status-pill]');
            pill.className = 'gmf-chip gmf-chip--dot gmf-chip--status-' + status.toLowerCase();
            pill.textContent = status;
            buildMenu(row);
            window.Gamification.refreshIcons();
            render();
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

        // ------------------------------------------ Participants (mock)
        var participantsModal = document.getElementById('gmf-modal-challenge-participants');
        function showParticipants(row) {
            if (!participantsModal) return;
            var c = data(row);
            var box = participantsModal.querySelector('[data-gmf-participants]');
            var pool = JSON.parse(box.getAttribute('data-pool') || '[]');
            var shown = Math.min(c.participants, pool.length);
            participantsModal.querySelector('#gmf-modal-challenge-participants-title').textContent = 'Participants — ' + c.title;
            box.querySelector('[data-gmf-participants-summary]').textContent = c.participants
                ? 'Showing ' + shown + ' of ' + c.participants.toLocaleString('en-US') + (c.participants === 1 ? ' participant' : ' participants') + '.'
                : '';
            box.querySelector('[data-gmf-participants-rows]').innerHTML = pool.slice(0, shown).map(function (learner, i) {
                var result;
                if (c.type === 'First to complete' && c.status === 'Completed' && i < c.max_winners) result = ['completed', 'Winner'];
                else if (c.status === 'Completed') result = i % 3 === 2 ? ['disabled', 'Did not finish'] : ['active', 'Completed'];
                else result = i % 2 ? ['scheduled', 'In progress'] : ['active', 'Completed'];
                return '<tr><td data-label="Learner"><span class="gmf-avatar">' + esc(learner.initials) + '</span> ' + esc(learner.name) + '</td>' +
                    '<td data-label="Department">' + esc(learner.department) + '</td>' +
                    '<td data-label="Result"><span class="gmf-chip gmf-chip--status-' + result[0] + '">' + esc(result[1]) + '</span></td></tr>';
            }).join('');
            box.querySelector('[data-gmf-participants-wrap]').hidden = shown === 0;
            box.querySelector('[data-gmf-participants-empty]').hidden = shown !== 0;
            window.Gamification.openModal('gmf-modal-challenge-participants');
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
                setStatus(row, 'Completed');
                window.Gamification.toast({ kind: 'challenge', eyebrow: 'Demo only', title: data(row).title + ' ended early', body: 'Nothing was saved — this is a Phase 2 UI preview.', major: false });
            } else if (kind === 'disable') setStatus(row, 'Disabled');
            else if (kind === 'enable') setStatus(row, 'Active');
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
    // One modal for Create (blank), Edit (the card's data-gmf-badge-config)
    // and Duplicate: the title, subtitle and primary button follow the mode.
    // A live preview mirrors the name, description, icon (or chosen artwork,
    // client-side only) and rarity. Save validates, then dispatches
    // "gmf:badge-saved" so the Badge Catalog updates or adds the card
    // (Phase 2 mock - nothing is persisted or uploaded).
    function initBadgeForm() {
        var form = document.querySelector('[data-gmf-badge-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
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
        var preview = {
            icon: form.querySelector('[data-gmf-badge-preview-icon]'),
            name: form.querySelector('[data-gmf-badge-preview-name]'),
            desc: form.querySelector('[data-gmf-badge-preview-desc]'),
            rarity: form.querySelector('[data-gmf-badge-preview-rarity]'),
        };
        var criteriaLabels = {};
        JSON.parse(form.getAttribute('data-criteria-options') || '[]').forEach(function (o) { criteriaLabels[o.value] = o.label; });
        var maxLength = parseInt(fields.description.getAttribute('maxlength'), 10) || 255;
        var nextId = parseInt(form.getAttribute('data-next-id'), 10) || 1;
        var blank = { id: null, name: '', description: '', icon: 'award', tone: 'blue', category: '', rarity: 'Common', criteria: 'manual', criteria_text: '', xp_reward: 100, max_obtainable: 1, active: true };
        var current = blank;
        var mode = 'create';
        var artworkUrl = '';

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

        function updatePreview() {
            preview.name.textContent = fields.name.value.trim() || 'Badge Name';
            preview.desc.textContent = fields.description.value.trim() || 'Badge description will appear here for learners.';
            var rarity = fields.rarity.value || 'Common';
            preview.rarity.className = 'gmf-chip gmf-rarity--' + rarity.toLowerCase();
            preview.rarity.textContent = rarity;
            preview.icon.className = 'gmf-badge-preview__icon gmf-pastel-' + (current.tone || 'blue') + (artworkUrl ? ' has-artwork' : '');
            if (artworkUrl) {
                preview.icon.removeAttribute('data-icon-name');
                preview.icon.innerHTML = '<img src="' + artworkUrl + '" alt="">';
            } else {
                setLucideIcon(preview.icon, iconInput.value);
            }
            counter.textContent = fields.description.value.length + '/' + maxLength;
        }

        function clearArtwork() {
            if (artworkUrl) URL.revokeObjectURL(artworkUrl);
            artworkUrl = '';
            artwork.value = '';
            artworkRemove.hidden = true;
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

        var validated = [fields.name, fields.description, iconInput, fields.category, fields.rarity, fields.criteria, fields.xp, fields.max];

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
            if (invalid.length) target(invalid[0]).focus();
            return invalid.length === 0;
        }

        // ------------------------------------------------ Load / save
        function load(config, nextMode) {
            current = Object.assign({}, blank, config);
            setMode(nextMode);
            clearArtwork();
            validated.forEach(clearError);
            fields.name.value = current.name;
            fields.description.value = current.description;
            fields.category.value = current.category;
            fields.rarity.value = current.rarity;
            fields.criteria.value = current.criteria;
            fields.xp.value = current.xp_reward;
            fields.max.value = current.max_obtainable;
            fields.active.checked = current.active !== false;
            if (window.Gamification.iconPicker) window.Gamification.iconPicker.setFieldValue(iconField, current.icon);
            syncIconField(iconField);
            updatePreview();
        }

        function collect() {
            var criteria = fields.criteria.value;
            var criteriaText = criteria === current.criteria && current.criteria_text
                ? current.criteria_text
                : (criteria === 'manual' ? 'Awarded manually by an administrator' : 'Earned via "' + (criteriaLabels[criteria] || '').replace(/^Rule: /, '') + '"');
            return Object.assign({}, current, {
                id: mode === 'edit' ? current.id : nextId++,
                name: fields.name.value.trim(),
                description: fields.description.value.trim(),
                icon: iconInput.value,
                category: fields.category.value,
                rarity: fields.rarity.value,
                criteria: criteria,
                criteria_text: criteriaText,
                xp_reward: Number(fields.xp.value),
                max_obtainable: Number(fields.max.value),
                active: fields.active.checked,
            });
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
                load(Object.assign({}, config, { id: null, name: config.name + ' (Copy)', active: true }), 'create');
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
            if (artworkUrl) URL.revokeObjectURL(artworkUrl);
            artworkUrl = file && /^image\//.test(file.type) ? URL.createObjectURL(file) : '';
            artworkRemove.hidden = !artworkUrl;
            updatePreview();
        });
        artworkRemove.addEventListener('click', function () {
            clearArtwork();
            updatePreview();
            artwork.focus();
        });
        form.addEventListener('submit', function (event) { event.preventDefault(); });
        modal.addEventListener('gmf:modal-closed', clearArtwork);

        saveBtn.addEventListener('click', function () {
            if (!validate()) return;
            var saved = collect();
            var wasCreate = mode === 'create';
            document.dispatchEvent(new CustomEvent('gmf:badge-saved', { detail: saved }));
            demoSave(wasCreate ? 'Badge created' : 'Badge saved');
            window.Gamification.closeModal(modal);
        });
    }

    // ------------------------------------------------------------- Level form
    // One Level modal for Create ("Create Level", defaults) and Edit (the
    // row's data-gmf-level-config). The icon is a gmf_icon_field() backed by
    // the shared icon picker. Validation is client-side against the mock
    // ladder in data-levels; Save only shows the demo toast (Phase 2).
    function initLevelForm() {
        var form = document.querySelector('[data-gmf-level-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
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

        function errorEl(control) {
            return form.querySelector('#' + control.id + '-error');
        }

        function setError(control, message) {
            var target = control === iconInput ? iconField.querySelector('.gmf-icon-field__display') : control;
            target.classList.add('is-invalid');
            target.setAttribute('aria-invalid', 'true');
            var el = errorEl(control);
            el.textContent = message;
            el.hidden = false;
        }

        function clearError(control) {
            var target = control === iconInput ? iconField.querySelector('.gmf-icon-field__display') : control;
            target.classList.remove('is-invalid');
            target.removeAttribute('aria-invalid');
            var el = errorEl(control);
            el.textContent = '';
            el.hidden = true;
        }

        function updateCounter() {
            counter.textContent = description.value.length + '/' + maxLength;
        }

        function load(config) {
            // Re-read the ladder each time: the Levels table rewrites
            // data-levels after a reorder or status change.
            levels = JSON.parse(form.getAttribute('data-levels') || '[]');
            editingId = config.id || null;
            [number, name, minXp, description, iconInput].forEach(clearError);
            number.value = config.number || '';
            name.value = config.name || '';
            minXp.value = config.min_xp === null || config.min_xp === undefined ? '' : config.min_xp;
            description.value = config.description || '';
            active.checked = config.active !== false;
            var others = levels.filter(function (l) { return l.id !== editingId; });
            var highest = others.reduce(function (max, l) { return Math.max(max, l.min_xp); }, 0);
            minXp.placeholder = editingId ? '' : 'e.g. ' + (highest ? highest * 2 : 100);
            window.Gamification.iconPicker.setFieldValue(iconField, config.icon || '');
            updateCounter();
        }

        function isWhole(value, min) {
            return /^\d+$/.test(value) && Number(value) >= min;
        }

        function validate() {
            var invalid = [];
            function fail(control, message) { setError(control, message); invalid.push(control); }
            [number, name, minXp, description, iconInput].forEach(clearError);

            var others = levels.filter(function (l) { return l.id !== editingId; });
            var num = Number(number.value);
            if (number.value === '') fail(number, 'Enter a level number.');
            else if (!isWhole(number.value, 1)) fail(number, 'Enter a whole number of 1 or more.');
            else if (others.some(function (l) { return l.number === num; })) fail(number, 'Level ' + num + ' already exists.');
            else if (num > others.length + 1) fail(number, 'Level numbers must be consecutive — the next free number is ' + (others.length + 1) + '.');

            if (!name.value.trim()) fail(name, 'Level name is required.');

            if (minXp.value === '' && !minXp.validity.badInput) fail(minXp, 'Enter the minimum XP.');
            else if (!isWhole(minXp.value, 0)) fail(minXp, 'Enter a whole number of 0 or more.');
            else if (invalid.indexOf(number) === -1) {
                // The ladder must climb: above the level below, below the level above.
                var xp = Number(minXp.value);
                var below = others.filter(function (l) { return l.number < num; }).sort(function (a, b) { return b.number - a.number; })[0];
                var above = others.filter(function (l) { return l.number > num; }).sort(function (a, b) { return a.number - b.number; })[0];
                if (below && xp <= below.min_xp) fail(minXp, 'Must be more than Level ' + below.number + ' (' + below.min_xp.toLocaleString('en-US') + ' XP).');
                else if (above && xp >= above.min_xp) fail(minXp, 'Must be less than Level ' + above.number + ' (' + above.min_xp.toLocaleString('en-US') + ' XP).');
            }

            if (!iconInput.value) fail(iconInput, 'Choose an icon.');
            else if (!window.Gamification.iconPicker.isValid(iconInput.value)) fail(iconInput, 'Choose an icon from the list.');

            if (description.value.length > maxLength) fail(description, 'Keep the description to ' + maxLength + ' characters or fewer.');

            if (invalid.length) {
                var first = invalid[0] === iconInput ? iconField.querySelector('.gmf-icon-field__display') : invalid[0];
                first.focus();
            }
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
                // Duplicate = Create, pre-filled from this level; the new level
                // goes on the end of the ladder and needs its own threshold.
                var count = JSON.parse(form.getAttribute('data-levels') || '[]').length;
                config = { id: null, number: count + 1, name: config.name + ' (Copy)', min_xp: null, icon: config.icon, description: config.description, active: true };
            }
            load(config);
        }, true);

        form.addEventListener('input', function (event) {
            if (event.target === description) updateCounter();
            if (event.target.classList.contains('is-invalid')) clearError(event.target);
        });
        iconInput.addEventListener('change', function () { clearError(iconInput); });
        form.addEventListener('submit', function (event) { event.preventDefault(); });

        modal.querySelector('[data-gmf-level-save]').addEventListener('click', function () {
            if (!validate()) return;
            demoSave('Level saved');
            window.Gamification.closeModal(modal);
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
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            demoSave('Settings saved');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initRuleBuilder();
        initRulesTable();
        initChallengeWizard();
        initDemoForms();
        initManualAdjustment();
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
