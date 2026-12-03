<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($t('Readers'), [['label' => $t('Contents')], ['label' => $t('Ebooks'), 'url' => 'index.php?r=adm/ebooks/show'], ['label' => $book['title']]]);
?>
<div class="ebk ebk-admin">
    <p><a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the books')); ?></a></p>
    <?php $tabBookId = (int)$book['id']; $tabActive = 'readers'; include __DIR__ . '/_tabs.php'; ?>
    <h3 class="ebk-title"><?php echo $e($book['title']); ?> <small class="ebk-muted">(<?php echo count($readers); ?>)</small></h3>
    <?php include __DIR__ . '/_readers_table.php'; ?>
</div>
</div>
