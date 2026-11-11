<?php
/** one book as a card: $b = a book of Library::forUser, $token and $signature for the favourite button */
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$hue = abs(crc32($b['title'])) % 360;
$p = $b['progress'];
$words = preg_split('/\s+/u', trim($b['title']));
$initials = mb_strtoupper(mb_substr($words[0] ?? '', 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : ''));
?>
<article class="ebk-card-book" data-title="<?php echo $e(mb_strtolower($b['title'] . ' ' . $b['author'])); ?>">
    <a class="ebk-cover" href="index.php?r=lms/ebooks/book&amp;id=<?php echo (int)$b['id']; ?>" aria-label="<?php echo $e($b['title']); ?>">
        <?php if ($b['cover_key'] !== null) { ?>
            <img src="index.php?r=lms/ebooks/cover&amp;id=<?php echo (int)$b['id']; ?>" alt="" loading="lazy">
        <?php } else { ?>
            <span class="ebk-placeholder" style="--h:<?php echo (int)$hue; ?>"><span><?php echo $e($initials); ?></span></span>
        <?php } ?>
        <span class="ebk-format"><?php echo $e(strtoupper($b['format'])); ?></span>
    </a>
    <div class="ebk-info">
        <a class="ebk-name" href="index.php?r=lms/ebooks/book&amp;id=<?php echo (int)$b['id']; ?>"><?php echo $e($b['title']); ?></a>
        <span class="ebk-author"><?php echo $e($b['author'] !== '' ? $b['author'] : ' '); ?></span>
        <div class="ebk-tags">
            <?php if ($b['assigned']) { ?><span class="ebk-pill is-required"><?php echo $e($t('Required')); ?></span><?php } ?>
            <?php if ($b['overdue']) { ?><span class="ebk-pill is-overdue"><?php echo $e($t('Overdue')); ?></span>
            <?php } elseif ($b['assigned'] && $b['due_date'] !== '' && !($p && $p['finished'])) { ?><span class="ebk-pill"><?php echo $e($t('Due {date}', ['{date}' => $b['due_date']])); ?></span><?php } ?>
            <?php if ($p && $p['finished']) { ?><span class="ebk-pill is-done"><?php echo $e($t('Finished')); ?></span><?php } ?>
            <?php if ($b['category_name'] !== '') { ?><span class="ebk-pill is-cat"><?php echo $e($b['category_name']); ?></span><?php } ?>
        </div>
        <?php if ($p && !$p['finished']) { ?><span class="ebk-bar" title="<?php echo (int)$p['percent']; ?>%"><span style="width:<?php echo (int)$p['percent']; ?>%"></span></span><?php } ?>
        <div class="ebk-cardactions">
            <a class="forma-button" href="index.php?r=lms/ebooks/read&amp;id=<?php echo (int)$b['id']; ?>"><?php echo $e($p && !$p['finished'] ? $t('Continue') : ($p ? $t('Read again') : $t('Read'))); ?></a>
            <button type="button" class="ebk-fav<?php echo $b['favourite'] ? ' is-on' : ''; ?>" data-ebk-fav="<?php echo (int)$b['id']; ?>" data-token="<?php echo $e($token); ?>" data-signature="<?php echo $e($signature); ?>" aria-pressed="<?php echo $b['favourite'] ? 'true' : 'false'; ?>" title="<?php echo $e($t('Favourite')); ?>" aria-label="<?php echo $e($t('Favourite')); ?>"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></button>
        </div>
    </div>
</article>
