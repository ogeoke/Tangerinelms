<aside class="ka-sidebar">
    <a class="forma-button ka-new" href="index.php?r=lms/knowledgeassistant/show">
        <i class="fas fa-plus" aria-hidden="true"></i>
        <span>New Chat</span>
    </a>
    <h3>Conversations</h3>
    <nav aria-label="Conversations">
        <?php foreach ($conversations as $conversation): ?>
            <?php
            $kaConversationTime = strtotime((string)($conversation['updated_at'] ?? ''));
            $kaConversationDate = '';
            if ($kaConversationTime !== false) {
                $kaConversationDate = date('Y-m-d', $kaConversationTime) === date('Y-m-d')
                    ? date('g:i A', $kaConversationTime)
                    : date('M j', $kaConversationTime);
            }
            ?>
            <a class="<?= (int)$conversation['id'] === $conversationId ? 'is-active' : '' ?>" href="index.php?r=lms/knowledgeassistant/show&amp;id=<?= (int)$conversation['id'] ?>">
                <i class="far fa-comment" aria-hidden="true"></i>
                <span class="ka-conversation-title"><?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($kaConversationDate !== ''): ?>
                    <time datetime="<?= htmlspecialchars(date(DATE_ATOM, $kaConversationTime), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($kaConversationDate, ENT_QUOTES, 'UTF-8') ?></time>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>
