<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($book['title'], [['label' => $t('Ebooks'), 'url' => 'index.php?r=lms/ebooks/show'], ['label' => $book['title'], 'url' => '#']]);
$p = $book['progress'];
$hue = abs(crc32($book['title'])) % 360;
$words = preg_split('/\s+/u', trim($book['title']));
$initials = mb_strtoupper(mb_substr($words[0] ?? '', 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : ''));
?>
<div class="ebk ebk-lib">
    <p><a class="forma-button forma-button-v1" href="index.php?r=lms/ebooks/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the library')); ?></a></p>
    <section class="ebk-card ebk-detail">
        <div class="ebk-cover ebk-cover-big">
            <?php if ($book['cover_key'] !== null) { ?><img src="index.php?r=lms/ebooks/cover&amp;id=<?php echo (int)$book['id']; ?>" alt="">
            <?php } else { ?><span class="ebk-placeholder" style="--h:<?php echo (int)$hue; ?>"><span><?php echo $e($initials); ?></span></span><?php } ?>
        </div>
        <div class="ebk-detail-body">
            <h2><?php echo $e($book['title']); ?></h2>
            <?php if ($book['author'] !== '') { ?><p class="ebk-author"><?php echo $e($book['author']); ?></p><?php } ?>
            <div class="ebk-tags">
                <?php if ($book['assigned']) { ?><span class="ebk-pill is-required"><?php echo $e($t('Required reading')); ?></span><?php } ?>
                <?php if ($book['overdue']) { ?><span class="ebk-pill is-overdue"><?php echo $e($t('Overdue')); ?></span>
                <?php } elseif ($book['assigned'] && $book['due_date'] !== '' && !($p && $p['finished'])) { ?><span class="ebk-pill"><?php echo $e($t('Due {date}', ['{date}' => $book['due_date']])); ?></span><?php } ?>
                <?php if ($p && $p['finished']) { ?><span class="ebk-pill is-done"><?php echo $e($t('Finished')); ?></span><?php } ?>
                <?php if ($book['category_name'] !== '') { ?><span class="ebk-pill is-cat"><?php echo $e($book['category_name']); ?></span><?php } ?>
            </div>
            <dl class="ebk-facts">
                <div><dt><?php echo $e($t('Format')); ?></dt><dd><?php echo $e(strtoupper($book['format'])); ?></dd></div>
                <div><dt><?php echo $e($t('Size')); ?></dt><dd><?php echo $e(Text::size((int)$book['size_bytes'])); ?></dd></div>
                <?php if ($book['pages']) { ?><div><dt><?php echo $e($book['format'] === 'epub' ? $t('Chapters') : $t('Pages')); ?></dt><dd><?php echo (int)$book['pages']; ?></dd></div><?php } ?>
            </dl>
            <?php if ($p) { ?>
                <p class="ebk-progress-line"><span class="ebk-bar"><span style="width:<?php echo (int)$p['percent']; ?>%"></span></span> <?php echo $e($p['finished'] ? $t('You finished this book.') : $t('You are at {percent}%.', ['{percent}' => (int)$p['percent']])); ?></p>
            <?php } ?>
            <?php if ($book['description'] !== '') { ?><div class="ebk-description"><?php echo Text::plain($book['description']); ?></div><?php } ?>
            <div class="ebk-detail-actions">
                <a class="forma-button" href="index.php?r=lms/ebooks/read&amp;id=<?php echo (int)$book['id']; ?>"><?php echo $e($p && !$p['finished'] ? $t('Continue reading') : ($p ? $t('Read again') : $t('Start reading'))); ?></a>
                <button type="button" class="forma-button forma-button-v1 ebk-fav<?php echo $book['favourite'] ? ' is-on' : ''; ?>" data-ebk-fav="<?php echo (int)$book['id']; ?>" data-token="<?php echo $e($token); ?>" data-signature="<?php echo $e($signature); ?>" aria-pressed="<?php echo $book['favourite'] ? 'true' : 'false'; ?>" data-on="<?php echo $e($t('Remove from favourites')); ?>" data-off="<?php echo $e($t('Add to favourites')); ?>"><?php echo $e($book['favourite'] ? $t('Remove from favourites') : $t('Add to favourites')); ?></button>
                <?php if ($book['allow_download']) { ?><a class="forma-button forma-button-v1" href="index.php?r=lms/ebooks/download&amp;id=<?php echo (int)$book['id']; ?>"><?php echo $e($t('Download')); ?></a><?php } ?>
            </div>
        </div>
    </section>
</div>
