<?php echo getContentHeader('Knowledge Assistant Settings', [['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => 'Settings', 'url' => '#']], 'Configure the server-side AI provider and grounded response limits.', []); ?>
<?php $active = 'settings';
include __DIR__ . '/_tabs.php'; ?>
<?php if ((int)($_GET['saved'] ?? 0) === 1): ?>
    <div class="ka-notice">Settings saved.</div><?php endif; ?>
<section class="ka-provider-status" data-test-url="index.php?r=adm/knowledgeassistant/testconnection"
         data-authentic-request="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>">
    <div>
        <span class="ka-provider-status__eyebrow">AI Provider</span><strong><?= htmlspecialchars($providerStatus['provider'] . ' • ' . $providerStatus['model'], ENT_QUOTES, 'UTF-8') ?></strong>
    </div>
    <div class="ka-provider-status__state"><span
                class="ka-provider-badge is-<?= htmlspecialchars($providerStatus['status'], ENT_QUOTES, 'UTF-8') ?>"
                data-provider-status><?= htmlspecialchars($providerStatus['status_label'], ENT_QUOTES, 'UTF-8') ?></span><span>API Key: <?= $providerStatus['api_key_configured'] ? 'Configured' : 'Not configured' ?></span><span
                data-provider-tested>Last tested: <?= htmlspecialchars($providerStatus['tested_at_display'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <p data-provider-message><?= htmlspecialchars($providerStatus['message'], ENT_QUOTES, 'UTF-8') ?></p>
    <button type="button"
            class="forma-button ka-provider-test" <?= !$providerStatus['api_key_configured'] ? 'disabled' : '' ?>><?= $providerStatus['status'] === 'failed' ? 'Test Again' : 'Test Connection' ?></button>
</section>
<form class="ka-card ka-settings" method="post" action="index.php?r=adm/knowledgeassistant/savesettings">
    <input type="hidden" name="authentic_request"
           value="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>">
    <label>Enabled<select name="enabled">
            <option value="on" <?= $settings['enabled'] === 'on' ? 'selected' : '' ?>>On</option>
            <option value="off" <?= $settings['enabled'] === 'off' ? 'selected' : '' ?>>Off</option>
        </select></label>
    <label>Provider<select name="provider">
            <option value="openai">OpenAI</option>
        </select></label>
    <label>API Key<input type="password" name="api_key" value="" autocomplete="new-password"
                         placeholder="Leave blank to keep the current key"><small>The stored key is never returned to
            this page.</small><small class="ka-provider-unsaved" hidden>Save the settings before testing a newly entered
            API key.</small></label>
    <label>Model<input type="text" name="model" value="<?= htmlspecialchars($settings['model'], ENT_QUOTES, 'UTF-8') ?>"
                       maxlength="80"></label>
    <label><?= help_tip_label('Maximum Sources', 'How many passages from the Knowledge Repository the AI gets as context for each answer (1 to 12).') ?><input type="number" name="max_sources" min="1" max="12"
                                 value="<?= (int)$settings['max_sources'] ?>"></label>
    <label>Maximum Response Tokens<input type="number" name="max_tokens" min="100" max="4000"
                                         value="<?= (int)$settings['max_tokens'] ?>"></label>
    <label><?= help_tip_label('Conversation History Messages', 'How many earlier messages in the same conversation go to the AI with each new question (0 to 12). 0 makes each question stand alone.') ?><input type="number" name="history_limit" min="0" max="12"
                                               value="<?= (int)$settings['history_limit'] ?>"></label>
    <label>Show Sources<select name="show_sources">
            <option value="on" <?= $settings['show_sources'] === 'on' ? 'selected' : '' ?>>On</option>
            <option value="off" <?= $settings['show_sources'] === 'off' ? 'selected' : '' ?>>Off</option>
        </select></label>
    <label><?= help_tip_label('Strict Grounded Mode', 'Answers come only from the Knowledge Repository, not from the general knowledge of the AI model. This version keeps it on.') ?><select name="grounded_mode">
            <option value="on" selected>On</option>
        </select><small>Version 1 intentionally supports repository-only grounding.</small></label>
    <label><?= help_tip_label('High Confidence Score', 'A top match at or above this score (10 to 100) gets an answer with high confidence. An exact FAQ or heading match always counts as high.') ?><input type="number" name="confidence_high" min="10" max="100"
                                       value="<?= (int)$settings['confidence_high'] ?>"><small>Exact FAQ matches score
            at least 40.</small></label>
    <label><?= help_tip_label('Medium Confidence Score', 'A top match at or above this score gets an answer with medium confidence. It cannot be higher than the High Confidence Score.') ?><input type="number" name="confidence_medium" min="4" max="100"
                                         value="<?= (int)$settings['confidence_medium'] ?>"></label>
    <label><?= help_tip_label('Related Fallback Score', 'Below this score (1 to 100) the assistant does not answer and lists related items instead. Between this score and the Medium Confidence Score, it answers only when the top result is at least 8 points ahead of the next one. It cannot be higher than the Medium Confidence Score.') ?><input type="number" name="confidence_related" min="1" max="100"
                                        value="<?= (int)$settings['confidence_related'] ?>"></label>
    <label><?= help_tip_label('Maximum Related Items', 'How many related items the assistant lists when it does not answer (1 to 5).') ?><input type="number" name="related_limit" min="1" max="5"
                                       value="<?= (int)$settings['related_limit'] ?>"></label>
    <label>Follow-up Suggestions<select name="follow_ups_enabled">
            <option value="on" <?= $settings['follow_ups_enabled'] === 'on' ? 'selected' : '' ?>>On</option>
            <option value="off" <?= $settings['follow_ups_enabled'] === 'off' ? 'selected' : '' ?>>Off</option>
        </select></label>
    <label>Maximum Follow-ups<input type="number" name="follow_up_limit" min="1" max="3"
                                    value="<?= (int)$settings['follow_up_limit'] ?>"></label>
    <button class="forma-button" type="submit">Save Settings</button>
</form>
<script>
    (function () {
        const panel = document.querySelector('.ka-provider-status'),
            button = panel && panel.querySelector('.ka-provider-test'),
            badge = panel && panel.querySelector('[data-provider-status]'),
            tested = panel && panel.querySelector('[data-provider-tested]'),
            message = panel && panel.querySelector('[data-provider-message]'),
            key = document.querySelector('.ka-settings input[name="api_key"]'),
            unsaved = document.querySelector('.ka-provider-unsaved');
        if (!panel || !button) return;
        if (key) key.addEventListener('input', function () {
            const changed = this.value.trim() !== '';
            button.disabled = changed || button.dataset.testing === 'true';
            if (unsaved) unsaved.hidden = !changed;
        });
        button.addEventListener('click', async function () {
            if (key && key.value.trim() !== '') return;
            this.dataset.testing = 'true';
            this.disabled = true;
            this.textContent = 'Testing…';
            badge.className = 'ka-provider-badge is-testing';
            badge.textContent = 'Testing…';
            message.textContent = 'Contacting the configured provider and model.';
            try {
                const form = new FormData();
                form.append('authentic_request', panel.dataset.authenticRequest);
                const response = await fetch(panel.dataset.testUrl, {
                    method: 'POST',
                    body: form,
                    credentials: 'same-origin'
                });
                const json = await response.json();
                if (!json.data) throw new Error(json.message || 'Connection test failed.');
                const data = json.data;
                badge.className = 'ka-provider-badge is-' + data.status;
                badge.textContent = data.status_label;
                tested.textContent = 'Last tested: ' + data.tested_at_display;
                message.textContent = data.message;
                this.textContent = data.success ? 'Test Connection' : 'Test Again';
            } catch (error) {
                badge.className = 'ka-provider-badge is-failed';
                badge.textContent = 'Connection Failed';
                message.textContent = 'The connection test could not be completed.';
                this.textContent = 'Test Again';
            } finally {
                this.dataset.testing = 'false';
                this.disabled = false;
            }
        });
    }());
</script>
