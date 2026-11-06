<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
/** the tabs of the HR screens; $tmTab is the current one */
$tmTabs = [
    'show' => [Plugin\TalentMarketplace\Support\Text::t('Vacancies'), 'index.php?r=adm/talentmarketplace/show', true],
    'pool' => [Plugin\TalentMarketplace\Support\Text::t('Talent pool'), 'index.php?r=adm/talentmarketplace/pool', checkPerm('review', true, 'talentmarketplace', 'framework')],
    'plans' => [Plugin\TalentMarketplace\Support\Text::t('Development plans'), 'index.php?r=adm/talentmarketplace/plans', checkPerm('review', true, 'talentmarketplace', 'framework')],
    'skills' => [Plugin\TalentMarketplace\Support\Text::t('Skills'), 'index.php?r=adm/talentmarketplace/skills', checkPerm('manage', true, 'talentmarketplace', 'framework')],
    'settings' => [Plugin\TalentMarketplace\Support\Text::t('Settings'), 'index.php?r=adm/talentmarketplace/settings', checkPerm('manage', true, 'talentmarketplace', 'framework')],
];
?>
<nav class="tm-tabs" aria-label="Talent Marketplace">
    <?php foreach ($tmTabs as $key => $tab): ?>
        <?php if ($tab[2]): ?>
            <a class="tm-tab<?= $key === $tmTab ? ' is-active' : '' ?>" href="<?= htmlspecialchars($tab[1], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tab[0], ENT_QUOTES, 'UTF-8') ?></a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
<?php if (!empty($message['text'])): ?>
    <div class="tm-flash <?= !empty($message['failed']) ? 'tm-flash--error' : 'tm-flash--ok' ?>" role="status"><?= htmlspecialchars($message['text'], ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
