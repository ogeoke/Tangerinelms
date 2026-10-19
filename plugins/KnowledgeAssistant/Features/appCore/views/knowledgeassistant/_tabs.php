<?php
$kaRoute = (string)($active ?? 'dashboard');
$kaTabs = ['dashboard' => ['show', 'Dashboard'], 'settings' => ['settings', 'Settings'], 'index' => ['index', 'Knowledge Index'], 'unanswered' => ['unanswered', 'Unanswered Questions'], 'conversations' => ['conversations', 'Conversations']];
$kaLinks = [];
foreach ($kaTabs as $key => $tab) {
    $kaLinks[$key] = ['index.php?r=adm/knowledgeassistant/' . $tab[0], $tab[1]];
}
// the usage and limits screen is the platform's super administrator's only
if (\Plugin\KnowledgeAssistant\Core\Usage\UsageAccess::currentUserAllowed()) {
    $kaLinks['usage'] = ['index.php?r=adm/knowledgeusage/usage', 'Usage and limits'];
}
?>
<nav class="ka-tabs" aria-label="Knowledge Assistant administration">
    <?php foreach ($kaLinks as $key => $link): ?>
        <a class="<?= $kaRoute === $key ? 'is-active' : '' ?>" href="<?= htmlspecialchars($link[0], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($link[1], ENT_QUOTES, 'UTF-8') ?></a>
    <?php endforeach; ?>
</nav>
