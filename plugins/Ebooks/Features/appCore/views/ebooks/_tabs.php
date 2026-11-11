<?php
// the tabs of one book: Overview, Edit, Required reading, Readers (the page that includes this sets $tabBookId and $tabActive)
$tabCan = (bool)checkPerm('manage', true, 'ebooks', 'framework');
$tabItems = [['view', 'layout-dashboard', Plugin\Ebooks\Support\Text::t('Overview')]];
if ($tabCan) {
    $tabItems[] = ['edit', 'pencil', Plugin\Ebooks\Support\Text::t('Edit')];
    $tabItems[] = ['assign', 'calendar-check', Plugin\Ebooks\Support\Text::t('Required reading')];
}
$tabItems[] = ['readers', 'users', Plugin\Ebooks\Support\Text::t('Readers')];
?>
<div class="ebk-tabbox">
<nav class="ebk-tabs" aria-label="<?php echo Plugin\Ebooks\Support\Text::h(Plugin\Ebooks\Support\Text::t('Book')); ?>">
    <?php foreach ($tabItems as $tab) { ?>
        <a class="ebk-tab<?php echo $tab[0] === $tabActive ? ' is-active' : ''; ?>" href="index.php?r=adm/ebooks/<?php echo $tab[0]; ?>&amp;id=<?php echo (int)$tabBookId; ?>"<?php echo $tab[0] === $tabActive ? ' aria-current="page"' : ''; ?>><i data-lucide="<?php echo $tab[1]; ?>" aria-hidden="true"></i> <?php echo Plugin\Ebooks\Support\Text::h($tab[2]); ?></a>
    <?php } ?>
</nav>
