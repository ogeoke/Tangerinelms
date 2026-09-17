// Tangerinelive Admin Settings JavaScript
// Shared by the Provider Overview page and every per-provider Configure page.

document.addEventListener('DOMContentLoaded', function () {
    initToggleLabelSync();
    initTestConnectionButtons();
    initGeneralSettingsAutosave();
});

/**
 * Keeps a toggle's adjacent "Enabled"/"Disabled" label text in sync with its
 * checked state, and (on a Configure page) toggles a --disabled class on the
 * provider card so its fields visually dim without ever being hidden —
 * Section 17: an admin can still configure/test a disabled provider.
 */
function initToggleLabelSync() {
    document.querySelectorAll('[data-provider-toggle]').forEach(function (toggle) {
        var key = toggle.getAttribute('data-provider-toggle');
        var label = document.querySelector('[data-toggle-label="' + key + '"]');
        var card = document.querySelector('[data-provider-card="' + key + '"]');

        function sync() {
            var enabled = toggle.checked;
            if (label) {
                label.textContent = enabled ? 'Enabled' : 'Disabled';
            }
            if (card) {
                card.classList.toggle('tl-provider-card--disabled', !enabled);
            }
        }

        toggle.addEventListener('change', sync);
        sync();
    });
}

/**
 * Test Connection: submits the provider's own form (its fields are already
 * named config[...]/secret[...], the same names the Save action reads) to
 * the shared testconnection endpoint, and renders the returned status as an
 * icon + message rather than emoji. Never renders a secret or token back —
 * the server only ever returns a status keyword and a sanitized message.
 */
function initTestConnectionButtons() {
    document.querySelectorAll('.tl-test-connection').forEach(function (button) {
        button.addEventListener('click', function () {
            runTestConnection(button);
        });
    });
}

function runTestConnection(button) {
    var provider = button.getAttribute('data-provider');
    var resultEl = document.querySelector('[data-provider-result="' + provider + '"]');
    var form = button.closest('form');
    if (!provider || !resultEl || !form) {
        return;
    }

    var formData = new FormData(form);
    formData.set('provider', provider);

    setTestConnectionState(button, resultEl, 'testing');

    fetch('index.php?r=alms/tangerinelive/testconnection', {
        method: 'POST',
        body: formData,
        credentials: 'same-origin'
    })
        .then(function (response) { return response.json(); })
        .then(function (data) {
            var status = data && data.status ? data.status : 'error';
            var message = data && data.message ? data.message : 'Unexpected response.';
            var isConnected = status === 'connected';
            setTestConnectionState(button, resultEl, isConnected ? 'success' : 'failure', status, message);
        })
        .catch(function () {
            setTestConnectionState(button, resultEl, 'failure', 'error', 'Network error while testing the connection.');
        });
}

var TEST_CONNECTION_ICON = {
    default: 'plug',
    testing: 'loader-circle',
    success: 'circle-check',
    failure: 'triangle-alert'
};

function setTestConnectionState(button, resultEl, state, status, message) {
    var iconName = TEST_CONNECTION_ICON[state] || TEST_CONNECTION_ICON.default;
    var label = button.querySelector('.tl-test-connection__label');

    button.disabled = state === 'testing';

    var icon = button.querySelector('svg, i[data-lucide]');
    if (icon) {
        var replacement = document.createElement('i');
        replacement.setAttribute('data-lucide', iconName);
        if (state === 'testing') {
            replacement.className = 'lucide-spin';
        }
        icon.replaceWith(replacement);
    }

    if (label) {
        label.textContent = state === 'testing' ? 'Testing...'
            : state === 'success' ? 'Connected'
            : state === 'failure' ? 'Connection Failed'
            : 'Test Connection';
    }

    if (state === 'testing') {
        resultEl.removeAttribute('data-status');
        resultEl.innerHTML = '';
    } else if (status && message) {
        resultEl.setAttribute('data-status', status);
        var resultIcon = document.createElement('i');
        resultIcon.setAttribute('data-lucide', state === 'success' ? 'circle-check' : 'triangle-alert');
        resultEl.innerHTML = '';
        resultEl.appendChild(resultIcon);
        var textNode = document.createElement('span');
        textNode.textContent = message;
        resultEl.appendChild(textNode);
    }

    if (window.lucide && window.lucide.createIcons) {
        window.lucide.createIcons({ root: button });
        window.lucide.createIcons({ root: resultEl });
    }

    if (state !== 'testing') {
        window.setTimeout(function () {
            var resetIcon = button.querySelector('svg, i[data-lucide]');
            if (resetIcon) {
                var reset = document.createElement('i');
                reset.setAttribute('data-lucide', TEST_CONNECTION_ICON.default);
                resetIcon.replaceWith(reset);
            }
            if (label) {
                label.textContent = 'Test Connection';
            }
            button.disabled = false;
            if (window.lucide && window.lucide.createIcons) {
                window.lucide.createIcons({ root: button });
            }
        }, state === 'success' || state === 'failure' ? 2500 : 0);
    }
}

/**
 * Auto-saves the Default Provider select and (on a cloud install) the
 * tenant-fallback toggle on change — no Save button. Both current values
 * are always sent together, regardless of which one changed, so neither
 * field is ever reset by the other's save. The control that changed is
 * disabled for the duration of its own request (Section 8's "simple
 * approach is acceptable" — this alone prevents two overlapping saves of
 * the same field, since a disabled <select>/checkbox cannot fire another
 * change event until its current request finishes and re-enables it).
 * Backend validation (provider exists/enabled/configured, tenant scope) is
 * unchanged — this only changes how the existing savegeneral endpoint is
 * invoked, not what it's allowed to accept.
 */
function initGeneralSettingsAutosave() {
    var container = document.getElementById('tl-general-settings');
    if (!container) {
        return;
    }

    var url = container.getAttribute('data-savegeneral-url');
    var defaultProviderEl = document.getElementById('default_provider');
    var fallbackEl = document.getElementById('allow_tenant_provider_fallback');

    if (!url || !defaultProviderEl) {
        return;
    }

    function currentPayload() {
        var payload = { default_provider: defaultProviderEl.value };
        if (fallbackEl) {
            payload.allow_tenant_provider_fallback = fallbackEl.checked ? '1' : '';
        }
        return payload;
    }

    function save(changedEl, previousValueOrChecked, isCheckbox, onSuccess) {
        var statusKey = changedEl.getAttribute('data-autosave-field');
        var statusEl = document.querySelector('[data-autosave-status="' + statusKey + '"]');

        changedEl.disabled = true;
        setAutosaveState(statusEl, 'saving', 'Saving...');

        var body = new URLSearchParams(currentPayload());

        fetch(url, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.success) {
                    if (onSuccess) {
                        onSuccess();
                    }
                    setAutosaveState(statusEl, 'saved', 'Saved');
                    window.setTimeout(function () { setAutosaveState(statusEl, '', ''); }, 2500);
                } else {
                    revert(changedEl, previousValueOrChecked, isCheckbox);
                    setAutosaveState(statusEl, 'error', (data && data.message) || 'Could not update the default provider. Please try again.');
                }
            })
            .catch(function () {
                revert(changedEl, previousValueOrChecked, isCheckbox);
                setAutosaveState(statusEl, 'error', 'Could not update the default provider. Please try again.');
            })
            .finally(function () {
                changedEl.disabled = false;
            });
    }

    function revert(el, previousValueOrChecked, isCheckbox) {
        if (isCheckbox) {
            el.checked = previousValueOrChecked;
            // Update the adjacent Enabled/Disabled label without dispatching
            // a real 'change' event, which would otherwise re-trigger this
            // same autosave listener and fire an unwanted extra save of the
            // now-reverted (but already-persisted) value.
            var toggleKey = el.getAttribute('data-provider-toggle');
            var toggleLabel = toggleKey ? document.querySelector('[data-toggle-label="' + toggleKey + '"]') : null;
            if (toggleLabel) {
                toggleLabel.textContent = el.checked ? 'Enabled' : 'Disabled';
            }
        } else {
            el.value = previousValueOrChecked;
        }
    }

    defaultProviderEl.setAttribute('data-last-value', defaultProviderEl.value);
    defaultProviderEl.addEventListener('change', function () {
        var previous = defaultProviderEl.getAttribute('data-last-value');
        var next = defaultProviderEl.value;
        save(defaultProviderEl, previous, false, function () {
            defaultProviderEl.setAttribute('data-last-value', next);
        });
    });

    if (fallbackEl) {
        fallbackEl.addEventListener('change', function () {
            var previous = !fallbackEl.checked;
            save(fallbackEl, previous, true);
        });
    }
}

function setAutosaveState(statusEl, state, message) {
    if (!statusEl) {
        return;
    }

    if (!state) {
        statusEl.removeAttribute('data-state');
        statusEl.innerHTML = '';
        return;
    }

    statusEl.setAttribute('data-state', state);
    var iconName = state === 'saving' ? 'loader-circle' : state === 'saved' ? 'check' : 'triangle-alert';
    statusEl.innerHTML = '';
    var icon = document.createElement('i');
    icon.setAttribute('data-lucide', iconName);
    if (state === 'saving') {
        icon.className = 'lucide-spin';
    }
    statusEl.appendChild(icon);
    var text = document.createElement('span');
    text.textContent = message;
    statusEl.appendChild(text);

    if (window.lucide && window.lucide.createIcons) {
        window.lucide.createIcons({ root: statusEl });
    }
}
