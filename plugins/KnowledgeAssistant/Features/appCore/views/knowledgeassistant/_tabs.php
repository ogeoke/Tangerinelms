<?php
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'knowledgeassistant');
};
$ta = static function (string $s) use ($tr): string {
    return htmlspecialchars($tr($s), ENT_QUOTES, 'UTF-8');
};
$kaRoute = (string)($active ?? 'dashboard');
$kaTabs = ['dashboard' => ['show', $tr('Dashboard')], 'settings' => ['settings', $tr('Settings')], 'index' => ['index', $tr('Knowledge Index')], 'unanswered' => ['unanswered', $tr('Unanswered Questions')], 'conversations' => ['conversations', $tr('Conversations')]];
$kaLinks = [];
foreach ($kaTabs as $key => $tab) {
    $kaLinks[$key] = ['index.php?r=adm/knowledgeassistant/' . $tab[0], $tab[1]];
}
// the usage and limits screen is the platform's super administrator's only
if (\Plugin\KnowledgeAssistant\Core\Usage\UsageAccess::currentUserAllowed()) {
    $kaLinks['usage'] = ['index.php?r=adm/setting/show&active_tab=ka_usage', $tr('AI Usage and Limits')];
} elseif (\Plugin\KnowledgeAssistant\Core\Usage\UsageAccess::clientAllowed((string)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId(), \Plugin\KnowledgeAssistant\Core\Support\Tenant::currentId())) {
    // a client's own administrator: its usage, and the purchase of tokens
    $kaLinks['account'] = ['index.php?r=adm/knowledgeaccount/show', $tr('AI Usage')];
}
?>
<nav class="ka-tabs" aria-label="<?= $ta('Knowledge Assistant administration') ?>">
    <?php foreach ($kaLinks as $key => $link): ?>
        <a class="<?= $kaRoute === $key ? 'is-active' : '' ?>" href="<?= htmlspecialchars($link[0], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($link[1], ENT_QUOTES, 'UTF-8') ?></a>
    <?php endforeach; ?>
</nav>
