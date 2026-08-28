<aside class="ka-sidebar">
    <a class="forma-button ka-new" href="index.php?r=lms/knowledgeassistant/show"><i class="fas fa-plus"></i> New Chat</a>
    <h3>Conversations</h3>
    <nav><?php foreach ($conversations as $conversation): ?><a class="<?= (int)$conversation['id'] === $conversationId ? 'is-active' : '' ?>" href="index.php?r=lms/knowledgeassistant/show&amp;id=<?= (int)$conversation['id'] ?>"><?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?></a><?php endforeach; ?></nav>
</aside>
