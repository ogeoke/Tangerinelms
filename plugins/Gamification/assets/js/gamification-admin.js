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

    // ------------------------------------------------------------- Badge form
    // Fills the Badge modal for Create (blank), Edit (the card's
    // data-gmf-badge-config) and Duplicate. Saving keeps the existing demo
    // behaviour (data-gmf-demo-form); the icon uses the shared icon picker.
    function initBadgeForm() {
        var form = document.querySelector('[data-gmf-badge-form]');
        if (!form) return;
        var modal = form.closest('.gmf-modal-overlay');
        var iconField = form.querySelector('[data-gmf-icon-field]');
        var blank = { name: '', icon: 'award', description: '', category: form.category.options[0].value, rarity: 'Common', criteria: '', xp_reward: 100, active: true };

        function load(c) {
            form.name.value = c.name;
            form.description.value = c.description;
            form.category.value = c.category;
            form.rarity.value = c.rarity;
            form.criteria.value = c.criteria;
            form.xp_reward.value = c.xp_reward;
            form.active.checked = c.active !== false;
            if (window.Gamification.iconPicker) window.Gamification.iconPicker.setFieldValue(iconField, c.icon);
        }

        // Capture phase: fill the form before the shared modal handler opens it.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal="' + modal.id + '"]');
            if (!opener) return;
            var item = opener.closest('[data-gmf-badge-item]');
            var config = blank;
            if (item) {
                try { config = JSON.parse(item.getAttribute('data-gmf-badge-config')); } catch (e) { config = blank; }
                if (opener.hasAttribute('data-gmf-badge-duplicate')) {
                    config = Object.assign({}, config, { name: config.name + ' (Copy)', active: true });
                }
            }
            load(config);
        }, true);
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
        initBadgeCatalog();
        initBadgeForm();
    });
})();
