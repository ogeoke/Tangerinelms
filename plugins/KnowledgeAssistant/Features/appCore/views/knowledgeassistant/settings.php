<?php
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'knowledgeassistant');
};
$ta = static function (string $s) use ($tr): string {
    return htmlspecialchars($tr($s), ENT_QUOTES, 'UTF-8');
};
?>
<?php echo getContentHeader($tr('Knowledge Assistant Settings'), [['label' => $tr('Knowledge AI Assistant'), 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => $tr('Settings'), 'url' => '#']], $tr('Configure the server-side AI provider and grounded response limits.'), []); ?>
<?php $active = 'settings';
include __DIR__ . '/_tabs.php'; ?>
<?php if ((int)($_GET['saved'] ?? 0) === 1): ?>
    <div class="ka-notice"><?= $tr('Settings saved.') ?></div><?php endif; ?>
<section class="ka-provider-status" data-test-url="index.php?r=adm/knowledgeassistant/testconnection"
         data-authentic-request="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>">
    <div>
        <span class="ka-provider-status__eyebrow"><?= $tr('AI Provider') ?></span><strong><?= htmlspecialchars($providerStatus['provider'] . ' • ' . $providerStatus['model'], ENT_QUOTES, 'UTF-8') ?></strong>
    </div>
    <div class="ka-provider-status__state"><span
                class="ka-provider-badge is-<?= htmlspecialchars($providerStatus['status'], ENT_QUOTES, 'UTF-8') ?>"
                data-provider-status><?= htmlspecialchars($providerStatus['status_label'], ENT_QUOTES, 'UTF-8') ?></span><span><?= $providerStatus['api_key_configured'] ? $tr('API Key: Configured') : $tr('API Key: Not configured') ?></span><span
                data-provider-tested><?= $tr('Last tested:') ?> <?= htmlspecialchars($providerStatus['tested_at_display'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <p data-provider-message><?= htmlspecialchars($providerStatus['message'], ENT_QUOTES, 'UTF-8') ?></p>
    <button type="button"
            class="forma-button ka-provider-test" <?= !$providerStatus['api_key_configured'] ? 'disabled' : '' ?>><?= $providerStatus['status'] === 'failed' ? $tr('Test Again') : $tr('Test Connection') ?></button>
</section>
<form class="ka-card ka-settings" method="post" action="index.php?r=adm/knowledgeassistant/savesettings">
    <input type="hidden" name="authentic_request"
           value="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>">
    <label><?= $tr('All AI features') ?><select name="ai_enabled">
            <option value="on" <?= ($settings['ai_enabled'] ?? 'on') === 'on' ? 'selected' : '' ?>><?= $tr('On') ?></option>
            <option value="off" <?= ($settings['ai_enabled'] ?? 'on') === 'off' ? 'selected' : '' ?>><?= $tr('Off') ?></option>
        </select><small><?= $tr('The one switch for the knowledge chat, the course help, the Course Creator and Admin Insights. Off stops all of them at once.') ?></small></label>
    <label><?= $tr('Knowledge chat') ?><select name="enabled">
            <option value="on" <?= $settings['enabled'] === 'on' ? 'selected' : '' ?>><?= $tr('On') ?></option>
            <option value="off" <?= $settings['enabled'] === 'off' ? 'selected' : '' ?>><?= $tr('Off') ?></option>
        </select><small><?= $tr('The chat over the Knowledge Repository and the courses.') ?></small></label>
    <?php $currentProvider = \Plugin\KnowledgeAssistant\Core\Support\Settings::canonical((string)$settings['provider']) ?: 'openai'; ?>
    <label><?= $tr('Provider') ?><select name="provider">
            <?php foreach (\Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory::providers() as $providerKey => $providerName): ?>
                <option value="<?= htmlspecialchars($providerKey, ENT_QUOTES, 'UTF-8') ?>" <?= $currentProvider === $providerKey ? 'selected' : '' ?>><?= htmlspecialchars($tr($providerName), ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
        </select><small><?= $tr('The same provider, key and model are used by the knowledge chat, the course help, the Course Creator and Admin Insights. Azure OpenAI, OpenAI-compatible services and local models (Ollama ...) also need their address, below. Changing the provider keeps no key from the old one: enter the key for the new provider.') ?></small></label>
    <label><?= $tr('API Key') ?><input type="password" name="api_key" value="" autocomplete="new-password"
                         placeholder="<?= $ta('Leave blank to keep the current key') ?>"><small><?= $tr('The stored key is never returned to this page.') ?></small><small class="ka-provider-unsaved" hidden><?= $tr('Save the settings before testing a newly entered API key.') ?></small></label>
    <label><?= $tr('Model') ?><input type="text" name="model" value="<?= htmlspecialchars($settings['model'], ENT_QUOTES, 'UTF-8') ?>"
                       maxlength="80"></label>
    <?php foreach (\Plugin\KnowledgeAssistant\Core\Support\SettingsSchema::groups() as $groupTitle => $group): ?>
        <fieldset class="ka-settings-group">
            <legend><?= htmlspecialchars($groupTitle, ENT_QUOTES, 'UTF-8') ?></legend>
            <p class="ka-settings-group__help"><?= htmlspecialchars($group['help'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php foreach ($group['fields'] as $fieldName => $field):
                $locked = in_array($fieldName, \Plugin\KnowledgeAssistant\Core\Support\SettingsSchema::PLATFORM_ONLY, true) && !\Plugin\KnowledgeAssistant\Core\Usage\UsageAccess::currentUserAllowed();
                $value = (string)($settings[$fieldName] ?? ''); ?>
                <label><?= htmlspecialchars($field['label'], ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($field['type'] === 'onoff'): ?>
                        <select name="<?= $fieldName ?>" <?= $locked ? 'disabled' : '' ?>>
                            <option value="on" <?= $value === 'on' ? 'selected' : '' ?>><?= $tr('On') ?></option>
                            <option value="off" <?= $value !== 'on' ? 'selected' : '' ?>><?= $tr('Off') ?></option>
                        </select>
                    <?php elseif ($field['type'] === 'select'): ?>
                        <select name="<?= $fieldName ?>">
                            <?php foreach ($field['options'] as $optionValue => $optionLabel): ?>
                                <option value="<?= htmlspecialchars((string)$optionValue, ENT_QUOTES, 'UTF-8') ?>" <?= $value === (string)$optionValue ? 'selected' : '' ?>><?= htmlspecialchars($optionLabel, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($field['type'] === 'password'): ?>
                        <input type="password" name="<?= $fieldName ?>" value="" autocomplete="new-password" placeholder="<?= $ta('Leave blank to keep the current key') ?>">
                    <?php elseif ($field['type'] === 'int'): ?>
                        <input type="number" name="<?= $fieldName ?>" min="<?= (int)$field['min'] ?>" max="<?= (int)$field['max'] ?>" value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>">
                    <?php else: ?>
                        <input type="<?= $field['type'] === 'url' ? 'url' : 'text' ?>" name="<?= $fieldName ?>" value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" maxlength="<?= (int)($field['max_length'] ?? 255) ?>">
                    <?php endif; ?>
                    <?php if (!empty($field['help'])): ?><small><?= htmlspecialchars($field['help'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
    <?php endforeach; ?>
    <label><?= $tr('Maximum Sources') ?><input type="number" name="max_sources" min="1" max="12"
                                 value="<?= (int)$settings['max_sources'] ?>"></label>
    <label><?= $tr('Maximum Response Tokens') ?><input type="number" name="max_tokens" min="100" max="4000"
                                         value="<?= (int)$settings['max_tokens'] ?>"></label>
    <label><?= $tr('Conversation History Messages') ?><input type="number" name="history_limit" min="0" max="12"
                                               value="<?= (int)$settings['history_limit'] ?>"></label>
    <label><?= $tr('Show Sources') ?><select name="show_sources">
            <option value="on" <?= $settings['show_sources'] === 'on' ? 'selected' : '' ?>><?= $tr('On') ?></option>
            <option value="off" <?= $settings['show_sources'] === 'off' ? 'selected' : '' ?>><?= $tr('Off') ?></option>
        </select></label>
    <label><?= $tr('Strict Grounded Mode') ?><select name="grounded_mode">
            <option value="on" selected><?= $tr('On') ?></option>
        </select><small><?= $tr('Version 1 intentionally supports repository-only grounding.') ?></small></label>
    <label><?= $tr('High Confidence Score') ?><input type="number" name="confidence_high" min="10" max="100"
                                       value="<?= (int)$settings['confidence_high'] ?>"><small><?= $tr('Exact FAQ matches score at least 40.') ?></small></label>
    <label><?= $tr('Medium Confidence Score') ?><input type="number" name="confidence_medium" min="4" max="100"
                                         value="<?= (int)$settings['confidence_medium'] ?>"></label>
    <label><?= $tr('Related Fallback Score') ?><input type="number" name="confidence_related" min="1" max="100"
                                        value="<?= (int)$settings['confidence_related'] ?>"></label>
    <label><?= $tr('Maximum Related Items') ?><input type="number" name="related_limit" min="1" max="5"
                                       value="<?= (int)$settings['related_limit'] ?>"></label>
    <label><?= $tr('Follow-up Suggestions') ?><select name="follow_ups_enabled">
            <option value="on" <?= $settings['follow_ups_enabled'] === 'on' ? 'selected' : '' ?>><?= $tr('On') ?></option>
            <option value="off" <?= $settings['follow_ups_enabled'] === 'off' ? 'selected' : '' ?>><?= $tr('Off') ?></option>
        </select></label>
    <label><?= $tr('Maximum Follow-ups') ?><input type="number" name="follow_up_limit" min="1" max="3"
                                    value="<?= (int)$settings['follow_up_limit'] ?>"></label>
    <button class="forma-button" type="submit"><?= $tr('Save Settings') ?></button>
</form>
<script>
        const T = <?= json_encode(['testing' => $tr('Testing…'), 'contacting' => $tr('Contacting the configured provider and model.'), 'failed' => $tr('Connection test failed.'), 'lastTested' => $tr('Last tested:'), 'test' => $tr('Test Connection'), 'again' => $tr('Test Again'), 'connectionFailed' => $tr('Connection Failed'), 'notCompleted' => $tr('The connection test could not be completed.')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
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
            this.textContent = T.testing;
            badge.className = 'ka-provider-badge is-testing';
            badge.textContent = T.testing;
            message.textContent = T.contacting;
            try {
                const form = new FormData();
                form.append('authentic_request', panel.dataset.authenticRequest);
                const response = await fetch(panel.dataset.testUrl, {
                    method: 'POST',
                    body: form,
                    credentials: 'same-origin'
                });
                const json = await response.json();
                if (!json.data) throw new Error(json.message || T.failed);
                const data = json.data;
                badge.className = 'ka-provider-badge is-' + data.status;
                badge.textContent = data.status_label;
                tested.textContent = T.lastTested + ' ' + data.tested_at_display;
                message.textContent = data.message;
                this.textContent = data.success ? T.test : T.again;
            } catch (error) {
                badge.className = 'ka-provider-badge is-failed';
                badge.textContent = T.connectionFailed;
                message.textContent = T.notCompleted;
                this.textContent = T.again;
            } finally {
                this.dataset.testing = 'false';
                this.disabled = false;
            }
        });
    }());
</script>
