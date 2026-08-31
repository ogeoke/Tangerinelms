<?php echo getContentHeader('Knowledge Assistant', [['label' => 'Knowledge Assistant', 'url' => 'index.php?r=lms/knowledgeassistant/show']], 'Ask questions grounded in your organization’s Knowledge Repository.', []); ?>
<div class="ka-app" data-ask-url="<?= htmlspecialchars($askUrl, ENT_QUOTES, 'UTF-8') ?>" data-feedback-url="<?= htmlspecialchars($feedbackUrl, ENT_QUOTES, 'UTF-8') ?>" data-authentic-request="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>" data-conversation-id="<?= (int)$conversationId ?>">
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
        <form class="ka-composer">
            <label class="sr-only" for="ka-question">Ask a question</label>
            <textarea id="ka-question" name="question" maxlength="2000" rows="1" placeholder="Ask a question…" required></textarea>
            <button type="submit" aria-label="Send question"><i class="fas fa-paper-plane"></i></button>
        </form>
    </section>
</div>
