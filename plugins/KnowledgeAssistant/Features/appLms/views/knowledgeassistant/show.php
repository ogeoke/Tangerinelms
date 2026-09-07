<?php echo getContentHeader('Knowledge Assistant', [['label' => 'Knowledge Assistant', 'url' => 'index.php?r=lms/knowledgeassistant/show']], 'Ask questions grounded in your organization’s Knowledge Repository.', []); ?>
<div class="ka-app" data-ask-url="<?= htmlspecialchars($askUrl, ENT_QUOTES, 'UTF-8') ?>" data-archive-url="<?= htmlspecialchars($archiveUrl, ENT_QUOTES, 'UTF-8') ?>" data-restore-url="<?= htmlspecialchars($restoreUrl, ENT_QUOTES, 'UTF-8') ?>" data-rename-url="<?= htmlspecialchars($renameUrl, ENT_QUOTES, 'UTF-8') ?>" data-suggestions-url="<?= htmlspecialchars($suggestionsUrl, ENT_QUOTES, 'UTF-8') ?>" data-feedback-url="<?= htmlspecialchars($feedbackUrl, ENT_QUOTES, 'UTF-8') ?>" data-authentic-request="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>" data-conversation-id="<?= (int)$conversationId ?>" data-conversation-archived="<?= $isArchived ? 'true' : 'false' ?>">
    <?php include __DIR__ . '/_chat_sidebar.php'; ?>
    <section class="ka-chat">
        <header>
            <div class="ka-chat-heading">
                <span class="ka-assistant-mark" aria-hidden="true"><i class="fas fa-robot"></i></span>
                <div>
                    <strong>Knowledge Assistant</strong>
                    <small>Answers from the Knowledge Repository</small>
                </div>
            </div>
            <a class="ka-browse-link" href="index.php?r=lms/knowledgerepo/show">
                Browse Knowledge <i class="fas fa-external-link-alt" aria-hidden="true"></i>
            </a>
        </header>
        <div class="ka-messages" aria-live="polite">
            <?php if (!$messages): ?>
                <?php include __DIR__ . '/_empty_chat.php'; ?>
            <?php else: ?>
                <?php $kaPreviousMessageDate = null; ?>
                <?php foreach ($messages as $message): ?>
                    <?php
                    $kaMessageTimestamp = \Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp::format((string)($message['created_at'] ?? ''));
                    if ($kaMessageTimestamp['date_key'] !== '' && $kaMessageTimestamp['date_key'] !== $kaPreviousMessageDate) {
                        $kaDateKey = $kaMessageTimestamp['date_key'];
                        $kaDateLabel = $kaMessageTimestamp['date_label'];
                        include __DIR__ . '/_date_separator.php';
                        $kaPreviousMessageDate = $kaDateKey;
                    }
                    ?>
                    <?php include __DIR__ . '/_chat_message.php'; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div class="ka-status" role="status"></div>
        <?php if ($isArchived): ?>
            <div class="ka-archived-banner"><span><i class="fas fa-archive" aria-hidden="true"></i> This chat is archived.</span><button type="button" class="forma-button ka-restore-current">Restore chat</button></div>
        <?php endif; ?>
        <form class="ka-composer"<?= $isArchived ? ' hidden' : '' ?>>
            <label class="sr-only" for="ka-question">Ask a question</label>
            <textarea id="ka-question" name="question" maxlength="2000" rows="1" placeholder="Ask a question…" required></textarea>
            <button type="submit" aria-label="Send question"><i class="fas fa-paper-plane"></i></button>
        </form>
    </section>
    <div class="ka-confirm" hidden role="dialog" aria-modal="true" aria-labelledby="ka-confirm-title" aria-describedby="ka-confirm-copy">
        <div class="ka-confirm__card"><h3 id="ka-confirm-title">Archive this chat?</h3><p id="ka-confirm-copy">You can restore it later from Archived Chats.</p><div><button type="button" class="forma-button ka-confirm-archive">Archive</button><button type="button" class="ka-confirm-cancel">Cancel</button></div></div>
    </div>
    <div class="ka-rename-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="ka-rename-title">
        <form class="ka-rename-dialog__card"><h3 id="ka-rename-title">Rename chat</h3><label for="ka-rename-input">Chat title</label><input id="ka-rename-input" maxlength="150" required><div class="ka-rename-error" role="alert"></div><span><button type="submit" class="forma-button">Save</button><button type="button" class="ka-rename-cancel">Cancel</button></span></form>
    </div>
</div>
