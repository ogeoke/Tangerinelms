<?php $kaRoute = (string)($active ?? 'dashboard'); ?>
<nav class="ka-tabs" aria-label="Knowledge Assistant administration">
    <?php foreach (['dashboard' => ['show', 'Dashboard'], 'settings' => ['settings', 'Settings'], 'index' => ['index', 'Knowledge Index'], 'analytics' => ['analytics', 'Analytics'], 'unanswered' => ['unanswered', 'Unanswered Questions'], 'conversations' => ['conversations', 'Conversations']] as $key => $tab): ?>
        <a class="<?= $kaRoute === $key ? 'is-active' : '' ?>" href="index.php?r=adm/knowledgeassistant/<?= htmlspecialchars($tab[0], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tab[1], ENT_QUOTES, 'UTF-8') ?></a>
    <?php endforeach; ?>
</nav>
