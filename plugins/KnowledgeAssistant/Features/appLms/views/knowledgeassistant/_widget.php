<?php
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'knowledgeassistant');
};
$ta = static function (string $s) use ($tr): string {
    return htmlspecialchars($tr($s), ENT_QUOTES, 'UTF-8');
};
$kaWidgetEscape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<link rel="stylesheet" href="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-widget.css?v=<?= (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledge-assistant-widget.css') ?>">
<link rel="stylesheet" href="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-widget-timestamps.css?v=<?= (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledge-assistant-widget-timestamps.css') ?>">
<div class="ka-widget" data-user-id="<?= (int)$widget['userId'] ?>" data-authentic-request="<?= $kaWidgetEscape($widget['authenticRequest']) ?>" data-ask-url="<?= $kaWidgetEscape($widget['askUrl']) ?>" data-state-url="<?= $kaWidgetEscape($widget['stateUrl']) ?>" data-conversations-url="<?= $kaWidgetEscape($widget['conversationsUrl']) ?>" data-archive-url="<?= $kaWidgetEscape($widget['archiveUrl']) ?>" data-restore-url="<?= $kaWidgetEscape($widget['restoreUrl']) ?>" data-rename-url="<?= $kaWidgetEscape($widget['renameUrl']) ?>" data-suggestions-url="<?= $kaWidgetEscape($widget['suggestionsUrl']) ?>" data-feedback-url="<?= $kaWidgetEscape($widget['feedbackUrl']) ?>" data-full-url="<?= $kaWidgetEscape($widget['fullUrl']) ?>"<?php if (!empty($widget['course'])): $kaCourse = $widget['course']; ?> data-course-id="<?= (int)$kaCourse['id'] ?>" data-course-name="<?= $kaWidgetEscape($kaCourse['name']) ?>" data-course-ask-url="<?= $kaWidgetEscape($kaCourse['askUrl']) ?>" data-course-status-url="<?= $kaWidgetEscape($kaCourse['statusUrl']) ?>"<?php endif; ?>>
    <button class="ka-widget__trigger" type="button" aria-label="<?= $ta('Open Knowledge Assistant') ?>" aria-expanded="false" aria-controls="ka-widget-panel">
        <i data-lucide="bot-message-square" aria-hidden="true"></i>
    </button>
    <section class="ka-widget__panel" id="ka-widget-panel" aria-label="<?= $ta('Knowledge Assistant') ?>" aria-hidden="true">
        <header class="ka-widget__header">
            <div class="ka-widget__identity"><span><?php if (!empty($widget['course'])): ?><strong><?= $tr('Help with this course') ?></strong><small><?= $kaWidgetEscape($widget['course']['name']) ?></small><?php else: ?><strong><?= $tr('Knowledge Assistant') ?></strong><small><?= $tr('Answers from the Knowledge Repository') ?></small><?php endif; ?></span></div>
            <div class="ka-widget__actions">
                <button type="button" class="ka-widget__sidebar-toggle" title="<?= $ta('Conversations') ?>" aria-label="<?= $ta('Show conversations') ?>" aria-expanded="false" aria-controls="ka-widget-sidebar"><i data-lucide="list" aria-hidden="true"></i></button>
                <?php if (!empty($widget['knowledge'])): ?><button type="button" class="ka-widget__expand" title="<?= $ta('Open full chat') ?>" aria-label="<?= $ta('Open full chat') ?>"><i data-lucide="expand" aria-hidden="true"></i></button><?php endif; ?>
                <button type="button" class="ka-widget__close" title="<?= $ta('Close') ?>" aria-label="<?= $ta('Close Knowledge Assistant') ?>">×</button>
            </div>
        </header>
        <div class="ka-widget__body">
            <aside class="ka-widget__sidebar" id="ka-widget-sidebar" aria-label="<?= $ta('Conversations') ?>" aria-hidden="true">
                <div class="ka-widget__sidebar-head">
                    <button type="button" class="ka-widget__new"><i data-lucide="plus" aria-hidden="true"></i> <?= $tr('New Chat') ?></button>
                    <button type="button" class="ka-widget__sidebar-close" aria-label="<?= $ta('Close conversations') ?>"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
                </div>
                <div class="ka-widget__sidebar-label"><?= $tr('Recent Chats') ?></div>
                <div class="ka-widget__conversation-list" role="list"><div class="ka-widget__conversation-empty"><?= $tr('Loading conversations…') ?></div></div>
                <button type="button" class="ka-widget__archive-view" data-status="archived"><i data-lucide="archive" aria-hidden="true"></i><span><?= $tr('Archived Chats') ?></span><i data-lucide="chevron-right" aria-hidden="true"></i></button>
            </aside>
            <div class="ka-widget__sidebar-scrim" aria-hidden="true"></div>
            <main class="ka-widget__chat">
                <div class="ka-widget__chat-toolbar">
                    <button type="button" class="ka-widget__toolbar-new" aria-label="<?= $ta('Start a new chat') ?>"><i data-lucide="plus" aria-hidden="true"></i><span><?= $tr('New Chat') ?></span></button>
                </div>
                <div class="ka-widget__messages" aria-live="polite">
                    <div class="ka-widget__empty">
                        <span class="ka-widget__avatar"><i data-lucide="bot-message-square" aria-hidden="true"></i></span>
                        <?php if (!empty($widget['course'])): ?>
                            <strong><?= $tr('Help with this course') ?></strong>
                            <p><?= $tr('Ask a question, get a summary, or practise with a short quiz. Answers come from the material of') ?> <?= $kaWidgetEscape($widget['course']['name']) ?>.</p>
                        <?php else: ?>
                            <strong><?= $tr('How can I help you today?') ?></strong>
                            <p><?= $tr('Ask about information in the Knowledge Repository.') ?></p>
                        <?php endif; ?>
                        <?php if (!empty($widget['suggestions'])): ?>
                            <span class="ka-widget__try"><?= $tr('Try asking:') ?></span>
                            <?php foreach ($widget['suggestions'] as $suggestion): ?>
                                <button type="button" class="ka-starter ka-widget__suggestion" data-question="<?= $kaWidgetEscape($suggestion['question']) ?>"><?= $kaWidgetEscape($suggestion['question']) ?></button>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($widget['course'])): ?>
                    <div class="ka-widget__course-actions">
                        <button type="button" class="ka-course-action" data-mode="summary"><i data-lucide="list-checks" aria-hidden="true"></i> <?= $tr('Summarise') ?></button>
                        <button type="button" class="ka-course-action" data-mode="quiz"><i data-lucide="circle-help" aria-hidden="true"></i> <?= $tr('Practice quiz') ?></button>
                    </div>
                <?php endif; ?>
                <div class="ka-widget__status" role="status"></div>
                <form class="ka-widget__composer">
                    <label class="sr-only" for="ka-widget-question"><?= $tr('Ask a question') ?></label>
                    <textarea id="ka-widget-question" maxlength="2000" rows="1" placeholder="<?= $ta('Ask a question…') ?>" required></textarea>
                    <button type="submit" aria-label="<?= $ta('Send question') ?>"><i data-lucide="send" aria-hidden="true"></i></button>
                </form>
                <?php
                $kaPrivacyUrl = !empty($widget['course']) && preg_match('#^https?://#i', (string)($widget['course']['privacyUrl'] ?? '')) ? (string)$widget['course']['privacyUrl'] : '';
                $kaPrivacyText = !empty($widget['course']) ? trim((string)($widget['course']['privacyText'] ?? '')) : '';
                ?>
                <?php if ($kaPrivacyText !== ''): ?>
                    <p class="ka-widget__privacy"><?= $tr('Your questions are sent to an AI service to be answered.') ?> <button type="button" class="ka-widget__privacy-open" aria-haspopup="dialog"><?= $tr('How your questions are used') ?></button></p>
                <?php elseif ($kaPrivacyUrl !== ''): ?>
                    <p class="ka-widget__privacy"><?= $tr('Your questions are sent to an AI service to be answered.') ?> <a href="<?= $kaWidgetEscape($kaPrivacyUrl) ?>" target="_blank" rel="noopener noreferrer"><?= $tr('How your questions are used') ?></a></p>
                <?php endif; ?>
            </main>
            <?php if ($kaPrivacyText !== ''): ?>
                <div class="ka-widget__privacy-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="ka-widget-privacy-title"><div>
                    <strong id="ka-widget-privacy-title"><?= $tr('How your questions are used') ?></strong>
                    <div class="ka-widget__privacy-text"><?php foreach (preg_split('/\n{2,}/', $kaPrivacyText) as $kaParagraph): ?><p><?= nl2br($kaWidgetEscape(trim($kaParagraph)), false) ?></p><?php endforeach; ?></div>
                    <?php if ($kaPrivacyUrl !== ''): ?><p><a href="<?= $kaWidgetEscape($kaPrivacyUrl) ?>" target="_blank" rel="noopener noreferrer"><?= $tr('Read the full privacy page') ?></a></p><?php endif; ?>
                    <span><button type="button" class="ka-widget__privacy-close"><?= $tr('Close') ?></button></span>
                </div></div>
            <?php endif; ?>
            <div class="ka-widget__confirm" hidden role="dialog" aria-modal="true" aria-labelledby="ka-widget-confirm-title"><div><strong id="ka-widget-confirm-title"><?= $tr('Archive this chat?') ?></strong><p><?= $tr('You can restore it later from Archived Chats.') ?></p><span><button type="button" class="ka-widget__confirm-archive"><?= $tr('Archive') ?></button><button type="button" class="ka-widget__confirm-cancel"><?= $tr('Cancel') ?></button></span></div></div>
            <div class="ka-widget__rename" hidden role="dialog" aria-modal="true" aria-labelledby="ka-widget-rename-title"><form><strong id="ka-widget-rename-title"><?= $tr('Rename chat') ?></strong><label for="ka-widget-rename-input"><?= $tr('Chat title') ?></label><input id="ka-widget-rename-input" maxlength="150" required><p class="ka-widget__rename-error" role="alert"></p><span><button type="submit" class="ka-widget__rename-save"><?= $tr('Save') ?></button><button type="button" class="ka-widget__rename-cancel"><?= $tr('Cancel') ?></button></span></form></div>
        </div>
    </section>
</div>
<script type="application/json" class="ka-widget__texts"><?= json_encode(\Plugin\KnowledgeAssistant\Core\Support\Text::forScript(_plugins_ . '/KnowledgeAssistant/assets/knowledge-assistant-widget.js'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script type="application/json" class="ka-widget__suggestions-data"><?= json_encode(array_values($widget['suggestions']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-suggestions.js" defer></script>
<script src="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-widget.js?v=<?= (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledge-assistant-widget.js') ?>" defer></script>
