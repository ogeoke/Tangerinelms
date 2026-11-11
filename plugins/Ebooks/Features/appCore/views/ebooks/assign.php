<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($t('Required reading'), [['label' => $t('Contents')], ['label' => $t('Ebooks'), 'url' => 'index.php?r=adm/ebooks/show'], ['label' => $book['title']]]);
?>
<div class="ebk ebk-admin">
    <div class="ebk-toolbar">
        <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the books')); ?></a>
        <a class="forma-button" href="<?php echo $e($selectorUrl); ?>"><?php echo $e($t('Choose people')); ?></a>
    </div>
    <?php $tabBookId = (int)$book['id']; $tabActive = 'assign'; include __DIR__ . '/_tabs.php'; ?>
    <?php if (!empty($message)) { ?><div class="ebk-flash<?php echo !empty($message['error']) ? ' is-error' : ''; ?>" role="status"><?php echo $e($message['text']); ?></div><?php } ?>
    <?php if ($book['status'] !== 'published') { ?><div class="ebk-flash is-info" role="note"><?php echo $e($t('This book is a draft: assigned people do not see it until you publish it.')); ?></div><?php } ?>

    <h3 class="ebk-title"><?php echo $e($t('Assigned to')); ?> <small class="ebk-muted">(<?php echo count($labels); ?>)</small></h3>
    <?php if (!$labels) { ?>
        <div class="ebk-card ebk-empty"><p><?php echo $e($t('Nobody is chosen. Everybody in the company can still read the book; choosing people or groups makes it required reading for them, with the due date of the book.')); ?></p></div>
    <?php } else { ?>
        <div class="ebk-table-wrap"><table class="ebk-table">
            <thead><tr><th><?php echo $e($t('Type')); ?></th><th><?php echo $e($t('Name')); ?></th></tr></thead>
            <tbody><?php foreach ($labels as $l) { ?><tr><td><?php echo $e($l['kind']); ?></td><td><strong><?php echo $e($l['label']); ?></strong></td></tr><?php } ?></tbody>
        </table></div>
    <?php } ?>
    <p class="ebk-muted"><?php echo $e($book['due_date'] !== '' ? $t('Due date: {date}', ['{date}' => $book['due_date']]) : $t('No due date. You can set one when you edit the book.')); ?></p>

    <h3 class="ebk-title"><?php echo $e($t('Who is reading')); ?> <small class="ebk-muted">(<?php echo count($readers); ?>)</small></h3>
    <?php include __DIR__ . '/_readers_table.php'; ?>
</div>
</div>
