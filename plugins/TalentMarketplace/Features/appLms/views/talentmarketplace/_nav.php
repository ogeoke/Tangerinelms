<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
$tmTabs = [
    'show' => [Plugin\TalentMarketplace\Support\Text::t('Vacancies'), 'index.php?r=lms/talentmarketplace/show'],
    'applications' => [Plugin\TalentMarketplace\Support\Text::t('My applications'), 'index.php?r=lms/talentmarketplace/applications'],
    'path' => [Plugin\TalentMarketplace\Support\Text::t('Path to a role'), 'index.php?r=lms/talentmarketplace/path'],
    'plan' => [Plugin\TalentMarketplace\Support\Text::t('My development plan'), 'index.php?r=lms/talentmarketplace/plan'],
];
?>
<nav class="tm-tabs" aria-label="Talent Marketplace">
    <?php foreach ($tmTabs as $key => $tab): ?>
        <a class="tm-tab<?= $key === $tmTab ? ' is-active' : '' ?>" href="<?= htmlspecialchars($tab[1], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tab[0], ENT_QUOTES, 'UTF-8') ?></a>
    <?php endforeach; ?>
</nav>
<?php if (!empty($message['text'])): ?>
    <div class="tm-flash <?= !empty($message['failed']) ? 'tm-flash--error' : 'tm-flash--ok' ?>" role="status"><?= htmlspecialchars($message['text'], ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
