<?php
$kaWidgetEscape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<link rel="stylesheet" href="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-widget.css">
<div class="ka-widget" data-user-id="<?= (int)$widget['userId'] ?>" data-authentic-request="<?= $kaWidgetEscape($widget['authenticRequest']) ?>" data-ask-url="<?= $kaWidgetEscape($widget['askUrl']) ?>" data-state-url="<?= $kaWidgetEscape($widget['stateUrl']) ?>" data-feedback-url="<?= $kaWidgetEscape($widget['feedbackUrl']) ?>" data-full-url="<?= $kaWidgetEscape($widget['fullUrl']) ?>">
    <button class="ka-widget__trigger" type="button" aria-label="Open Knowledge Assistant" aria-expanded="false" aria-controls="ka-widget-panel">
        <i class="fa fa-comments" aria-hidden="true"></i><span class="ka-widget__sparkle" aria-hidden="true">✦</span>
    </button>
    <section class="ka-widget__panel" id="ka-widget-panel" aria-label="Knowledge Assistant" aria-hidden="true">
        <header class="ka-widget__header">
            <div class="ka-widget__identity"><span class="ka-widget__mark" aria-hidden="true">✦</span><span><strong>Knowledge Assistant</strong><small>Answers from the Knowledge Repository</small></span></div>
            <div class="ka-widget__actions">
                <button type="button" class="ka-widget__expand" title="Open full chat" aria-label="Open full chat"><i class="fa fa-expand" aria-hidden="true"></i></button>
                <button type="button" class="ka-widget__close" title="Close" aria-label="Close Knowledge Assistant">×</button>
            </div>
        </header>
        <div class="ka-widget__toolbar" hidden><button type="button" class="ka-widget__new"><i class="fa fa-plus" aria-hidden="true"></i> New Chat</button></div>
        <div class="ka-widget__messages" aria-live="polite">
            <div class="ka-widget__empty">
                <span class="ka-widget__avatar"><i class="fa fa-comments" aria-hidden="true"></i></span>
                <strong>How can I help you today?</strong>
                <p>Ask about information in the Knowledge Repository.</p>
                <span class="ka-widget__try">Try asking:</span>
                <button type="button" class="ka-widget__suggestion">How do I request annual leave?</button>
                <button type="button" class="ka-widget__suggestion">How do I reset my password?</button>
                <button type="button" class="ka-widget__suggestion">Where can I find the employee handbook?</button>
            </div>
        </div>
        <div class="ka-widget__status" role="status"></div>
        <form class="ka-widget__composer">
            <label class="sr-only" for="ka-widget-question">Ask a question</label>
            <textarea id="ka-widget-question" maxlength="2000" rows="1" placeholder="Ask a question…" required></textarea>
            <button type="submit" aria-label="Send question"><i class="fa fa-paper-plane" aria-hidden="true"></i></button>
        </form>
    </section>
</div>
<script src="<?= $kaWidgetEscape($widget['basePath']) ?>/plugins/KnowledgeAssistant/assets/knowledge-assistant-widget.js" defer></script>
