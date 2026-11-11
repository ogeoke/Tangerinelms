<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($t('Ebooks'), [['label' => $t('Ebooks'), 'url' => '#']]);
$msg = (string)($_GET['msg'] ?? '');
$filtering = $lib['search'] !== '' || $lib['category'] > 0;
?>
<div class="ebk ebk-lib">
    <?php if ($msg === 'notfound') { ?><div class="ebk-flash is-error" role="status"><?php echo $e($t('That book was not found.')); ?></div><?php } ?>

    <form method="get" action="index.php" class="ebk-searchrow" role="search">
        <input type="hidden" name="r" value="lms/ebooks/show">
        <div class="ebk-searchbox">
            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input type="search" name="q" value="<?php echo $e($lib['search']); ?>" placeholder="<?php echo $e($t('Search books by title or author...')); ?>" aria-label="<?php echo $e($t('Search books')); ?>" autocomplete="off">
        </div>
        <?php if ($lib['category'] > 0) { ?><input type="hidden" name="category" value="<?php echo (int)$lib['category']; ?>"><?php } ?>
        <button type="submit" class="forma-button"><?php echo $e($t('Search')); ?></button>
    </form>

    <?php if ($lib['categories']) { ?>
        <nav class="ebk-filters" aria-label="<?php echo $e($t('Categories')); ?>">
            <a class="ebk-chip<?php echo $lib['category'] === 0 ? ' is-active' : ''; ?>" href="index.php?r=lms/ebooks/show<?php echo $lib['search'] !== '' ? '&amp;q=' . rawurlencode($lib['search']) : ''; ?>"><?php echo $e($t('All')); ?></a>
            <?php foreach ($lib['categories'] as $c) { ?>
                <a class="ebk-chip<?php echo $lib['category'] === $c['id'] ? ' is-active' : ''; ?>" href="index.php?r=lms/ebooks/show&amp;category=<?php echo (int)$c['id']; ?><?php echo $lib['search'] !== '' ? '&amp;q=' . rawurlencode($lib['search']) : ''; ?>"><?php echo $e($c['name']); ?></a>
            <?php } ?>
        </nav>
    <?php } ?>

    <?php if (!$filtering && $lib['assigned']) { ?>
        <h3 class="ebk-title"><?php echo $e($t('Assigned to you')); ?></h3>
        <div class="ebk-grid-books">
            <?php foreach ($lib['assigned'] as $b) { include __DIR__ . '/_card.php'; } ?>
        </div>
    <?php } ?>

    <?php if (!$filtering && $lib['continue']) { ?>
        <h3 class="ebk-title"><?php echo $e($t('Continue reading')); ?></h3>
        <div class="ebk-grid-books">
            <?php foreach ($lib['continue'] as $b) { include __DIR__ . '/_card.php'; } ?>
        </div>
    <?php } ?>

    <h3 class="ebk-title"><?php echo $e($filtering ? $t('Results') : $t('All books')); ?> <small class="ebk-muted">(<?php echo count($lib['books']); ?>)</small></h3>
    <?php if (!$lib['books']) { ?>
        <div class="ebk-card ebk-empty">
            <h3><?php echo $e($filtering ? $t('No book matches your search') : $t('The library is empty')); ?></h3>
            <p><?php echo $e($filtering ? $t('Try another word or another category.') : $t('Books your company adds will appear here.')); ?></p>
        </div>
    <?php } else { ?>
        <div class="ebk-grid-books">
            <?php foreach ($lib['books'] as $b) { include __DIR__ . '/_card.php'; } ?>
        </div>
    <?php } ?>
</div>
