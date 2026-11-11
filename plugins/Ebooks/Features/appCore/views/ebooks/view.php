<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($book['title'], [['label' => $t('Contents')], ['label' => $t('Ebooks'), 'url' => 'index.php?r=adm/ebooks/show'], ['label' => $t('Book')]]);
$statusLabel = ['draft' => $t('Draft'), 'published' => $t('Published')];
?>
<div class="ebk ebk-admin">
    <p><a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><i data-lucide="arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the books')); ?></a></p>
    <div class="ebk-card ebk-detail">
        <div class="ebk-detail-cover">
            <?php if ($book['cover_key'] !== null) { ?><img src="index.php?r=adm/ebooks/cover&amp;id=<?php echo (int)$book['id']; ?>" alt=""><?php } else { ?><i data-lucide="book-open" aria-hidden="true"></i><?php } ?>
        </div>
        <div class="ebk-detail-body">
            <p class="ebk-muted"><?php echo $e($book['author'] !== '' ? $book['author'] : '-'); ?></p>
            <p><span class="ebk-pill is-<?php echo $e($book['status']); ?>"><?php echo $e($statusLabel[$book['status']] ?? $book['status']); ?></span></p>
            <dl class="ebk-facts">
                <div><dt><?php echo $e($t('Category')); ?></dt><dd><?php echo $book['category_name'] !== '' ? $e($book['category_name']) : '-'; ?></dd></div>
                <div><dt><?php echo $e($t('Format')); ?></dt><dd><?php echo $e(strtoupper($book['format'])); ?> &middot; <?php echo $e(Text::size((int)$book['size_bytes'])); ?></dd></div>
                <div><dt><?php echo $e($t('Readers')); ?></dt><dd><?php echo (int)$book['readers']; ?></dd></div>
                <div><dt><?php echo $e($t('Finished')); ?></dt><dd><?php echo (int)$book['finished']; ?></dd></div>
            </dl>
            <?php if ($book['description'] !== '') { ?><p><?php echo nl2br($e($book['description'])); ?></p><?php } ?>
            <div class="ebk-detail-actions">
                <?php if ($canManage) { ?>
                    <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/edit&amp;id=<?php echo (int)$book['id']; ?>"><i data-lucide="pencil" aria-hidden="true"></i> <?php echo $e($t('Edit')); ?></a>
                    <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/assign&amp;id=<?php echo (int)$book['id']; ?>"><i data-lucide="calendar-check" aria-hidden="true"></i> <?php echo $e($t('Required reading')); ?></a>
                <?php } ?>
                <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/readers&amp;id=<?php echo (int)$book['id']; ?>"><i data-lucide="users" aria-hidden="true"></i> <?php echo $e($t('Readers')); ?></a>
                <?php if ($canManage) { ?>
                    <form method="post" action="index.php?r=adm/ebooks/<?php echo $book['status'] === 'published' ? 'unpublish' : 'publish'; ?>" class="ebk-inline">
                        <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                        <input type="hidden" name="id" value="<?php echo (int)$book['id']; ?>">
                        <button type="submit" class="forma-button forma-button-v1"><i data-lucide="<?php echo $book['status'] === 'published' ? 'eye-off' : 'eye'; ?>" aria-hidden="true"></i> <?php echo $e($book['status'] === 'published' ? $t('Unpublish') : $t('Publish')); ?></button>
                    </form>
                    <form method="post" action="index.php?r=adm/ebooks/delete" class="ebk-inline" data-confirm="<?php echo $e($t('Remove this book, its files and its readers\' progress? This cannot be undone.')); ?>">
                        <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                        <input type="hidden" name="id" value="<?php echo (int)$book['id']; ?>">
                        <button type="submit" class="forma-button forma-button-v1 ebk-danger"><i data-lucide="trash-2" aria-hidden="true"></i> <?php echo $e($t('Remove')); ?></button>
                    </form>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
