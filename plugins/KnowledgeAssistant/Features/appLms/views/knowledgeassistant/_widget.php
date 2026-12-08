<?php
$kaTiga = rtrim((string)$widget['basePath'], '/') . '/plugins/KnowledgeAssistant/assets/tiga/';
$kaWidgetEscape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<link rel="stylesheet" href="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-widget.css?v=<?= (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledge-assistant-widget.css') ?>">
<link rel="stylesheet" href="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-widget-timestamps.css?v=<?= (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledge-assistant-widget-timestamps.css') ?>">
<div class="ka-widget" data-user-id="<?= (int)$widget['userId'] ?>" data-authentic-request="<?= $kaWidgetEscape($widget['authenticRequest']) ?>" data-ask-url="<?= $kaWidgetEscape($widget['askUrl']) ?>" data-state-url="<?= $kaWidgetEscape($widget['stateUrl']) ?>" data-conversations-url="<?= $kaWidgetEscape($widget['conversationsUrl']) ?>" data-archive-url="<?= $kaWidgetEscape($widget['archiveUrl']) ?>" data-restore-url="<?= $kaWidgetEscape($widget['restoreUrl']) ?>" data-rename-url="<?= $kaWidgetEscape($widget['renameUrl']) ?>" data-suggestions-url="<?= $kaWidgetEscape($widget['suggestionsUrl']) ?>" data-feedback-url="<?= $kaWidgetEscape($widget['feedbackUrl']) ?>" data-full-url="<?= $kaWidgetEscape($widget['fullUrl']) ?>" data-tiga-url="<?= $kaWidgetEscape($kaTiga) ?>">
    <button class="ka-widget__trigger ka-widget__trigger--face" type="button" aria-label="Open Knowledge Assistant" aria-expanded="false" aria-controls="ka-widget-panel">
        <img class="ka-widget__face" src="<?= $kaWidgetEscape($kaTiga) ?>face-smiling.webp" width="56" height="56" alt="" aria-hidden="true" decoding="async">
    </button>
    <section class="ka-widget__panel" id="ka-widget-panel" aria-label="Knowledge Assistant" aria-hidden="true">
        <header class="ka-widget__header">
            <div class="ka-widget__identity"><span class="ka-widget__persona" aria-hidden="true"><img src="<?= $kaWidgetEscape($kaTiga) ?>face-smiling.webp" width="44" height="44" alt="" decoding="async"></span><span><strong>Tari</strong><small>Your Knowledge Assistant</small></span></div>
            <div class="ka-widget__actions">
                <button type="button" class="ka-widget__sidebar-toggle" title="Conversations" aria-label="Show conversations" aria-expanded="false" aria-controls="ka-widget-sidebar"><i data-lucide="list" aria-hidden="true"></i></button>
                <button type="button" class="ka-widget__expand" title="Open full chat" aria-label="Open full chat"><i data-lucide="expand" aria-hidden="true"></i></button>
                <button type="button" class="ka-widget__close" title="Close" aria-label="Close Knowledge Assistant">×</button>
            </div>
        </header>
        <div class="ka-widget__body">
            <aside class="ka-widget__sidebar" id="ka-widget-sidebar" aria-label="Conversations" aria-hidden="true">
                <div class="ka-widget__sidebar-head">
                    <button type="button" class="ka-widget__new"><i data-lucide="plus" aria-hidden="true"></i> New Chat</button>
                    <button type="button" class="ka-widget__sidebar-close" aria-label="Close conversations"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
                </div>
                <div class="ka-widget__sidebar-label">Recent Chats</div>
                <div class="ka-widget__conversation-list" role="list"><div class="ka-widget__conversation-empty">Loading conversations…</div></div>
                <button type="button" class="ka-widget__archive-view" data-status="archived"><i data-lucide="archive" aria-hidden="true"></i><span>Archived Chats</span><i data-lucide="chevron-right" aria-hidden="true"></i></button>
            </aside>
            <div class="ka-widget__sidebar-scrim" aria-hidden="true"></div>
            <?php $kaChatTag = useNewUi() ? 'div' : 'main'; /* 1Gov: not <main>, the layout provides the page landmark */ ?><<?php echo $kaChatTag; ?> class="ka-widget__chat">
                <div class="ka-widget__chat-toolbar">
                    <button type="button" class="ka-widget__toolbar-new" aria-label="Start a new chat"><i data-lucide="plus" aria-hidden="true"></i><span>New Chat</span></button>
                </div>
                <div class="ka-widget__messages" aria-live="polite">
                    <div class="ka-widget__empty">
                        <img class="ka-widget__hello" src="<?= $kaWidgetEscape($kaTiga) ?>body-hello.webp" width="104" height="180" alt="" aria-hidden="true" decoding="async">
                        <strong>Hi, I am Tari. How can I help you today?</strong>
                        <p>Ask about information in the Knowledge Repository.</p>
                        <?php if (!empty($widget['suggestions'])): ?>
                            <span class="ka-widget__try">Try asking:</span>
                            <?php foreach ($widget['suggestions'] as $suggestion): ?>
                                <button type="button" class="ka-starter ka-widget__suggestion" data-question="<?= $kaWidgetEscape($suggestion['question']) ?>"><?= $kaWidgetEscape($suggestion['question']) ?></button>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="ka-widget__status" role="status"></div>
                <form class="ka-widget__composer">
                    <label class="sr-only" for="ka-widget-question">Ask a question</label>
                    <textarea id="ka-widget-question" maxlength="2000" rows="1" placeholder="Ask a question…" required></textarea>
                    <button type="submit" aria-label="Send question"><i data-lucide="send" aria-hidden="true"></i></button>
                </form>
            </<?php echo $kaChatTag; ?>>
            <div class="ka-widget__confirm" hidden role="dialog" aria-modal="true" aria-labelledby="ka-widget-confirm-title"><div><strong id="ka-widget-confirm-title">Archive this chat?</strong><p>You can restore it later from Archived Chats.</p><span><button type="button" class="ka-widget__confirm-archive">Archive</button><button type="button" class="ka-widget__confirm-cancel">Cancel</button></span></div></div>
            <div class="ka-widget__rename" hidden role="dialog" aria-modal="true" aria-labelledby="ka-widget-rename-title"><form><strong id="ka-widget-rename-title">Rename chat</strong><label for="ka-widget-rename-input">Chat title</label><input id="ka-widget-rename-input" maxlength="150" required><p class="ka-widget__rename-error" role="alert"></p><span><button type="submit" class="ka-widget__rename-save">Save</button><button type="button" class="ka-widget__rename-cancel">Cancel</button></span></form></div>
        </div>
    </section>
</div>
<script type="application/json" class="ka-widget__suggestions-data"><?= json_encode(array_values($widget['suggestions']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-suggestions.js" defer></script>
<script src="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-widget.js?v=<?= (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledge-assistant-widget.js') ?>" defer></script>
