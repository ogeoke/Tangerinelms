<?php echo getContentHeader('Knowledge Assistant Settings', [['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => 'Settings', 'url' => '#']], 'Configure the server-side AI provider and grounded response limits.', []); ?>
<?php $active = 'settings'; include __DIR__ . '/_tabs.php'; ?>
<?php if ((int)($_GET['saved'] ?? 0) === 1): ?><div class="ka-notice">Settings saved.</div><?php endif; ?>
<form class="ka-card ka-settings" method="post" action="index.php?r=adm/knowledgeassistant/savesettings">
    <input type="hidden" name="authentic_request" value="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>">
    <label>Enabled<select name="enabled"><option value="on" <?= $settings['enabled'] === 'on' ? 'selected' : '' ?>>On</option><option value="off" <?= $settings['enabled'] === 'off' ? 'selected' : '' ?>>Off</option></select></label>
    <label>Provider<select name="provider"><option value="openai">OpenAI</option></select></label>
    <label>API Key<input type="password" name="api_key" value="" autocomplete="new-password" placeholder="Leave blank to keep the current key"><small>The stored key is never returned to this page.</small></label>
    <label>Model<input type="text" name="model" value="<?= htmlspecialchars($settings['model'], ENT_QUOTES, 'UTF-8') ?>" maxlength="80"></label>
    <label>Maximum Sources<input type="number" name="max_sources" min="1" max="12" value="<?= (int)$settings['max_sources'] ?>"></label>
    <label>Maximum Response Tokens<input type="number" name="max_tokens" min="100" max="4000" value="<?= (int)$settings['max_tokens'] ?>"></label>
    <label>Conversation History Messages<input type="number" name="history_limit" min="0" max="12" value="<?= (int)$settings['history_limit'] ?>"></label>
    <label>Show Sources<select name="show_sources"><option value="on" <?= $settings['show_sources'] === 'on' ? 'selected' : '' ?>>On</option><option value="off" <?= $settings['show_sources'] === 'off' ? 'selected' : '' ?>>Off</option></select></label>
    <label>Strict Grounded Mode<select name="grounded_mode"><option value="on" selected>On</option></select><small>Version 1 intentionally supports repository-only grounding.</small></label>
    <label>High Confidence Score<input type="number" name="confidence_high" min="10" max="100" value="<?= (int)$settings['confidence_high'] ?>"><small>Exact FAQ matches score at least 40.</small></label>
    <label>Medium Confidence Score<input type="number" name="confidence_medium" min="4" max="100" value="<?= (int)$settings['confidence_medium'] ?>"></label>
    <label>Related Fallback Score<input type="number" name="confidence_related" min="1" max="100" value="<?= (int)$settings['confidence_related'] ?>"></label>
    <label>Maximum Related Items<input type="number" name="related_limit" min="1" max="5" value="<?= (int)$settings['related_limit'] ?>"></label>
    <label>Follow-up Suggestions<select name="follow_ups_enabled"><option value="on" <?= $settings['follow_ups_enabled'] === 'on' ? 'selected' : '' ?>>On</option><option value="off" <?= $settings['follow_ups_enabled'] === 'off' ? 'selected' : '' ?>>Off</option></select></label>
    <label>Maximum Follow-ups<input type="number" name="follow_up_limit" min="1" max="3" value="<?= (int)$settings['follow_up_limit'] ?>"></label>
    <button class="forma-button" type="submit">Save Settings</button>
</form>
