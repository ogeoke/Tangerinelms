<?php
/** the readers of one book: $readers (ProgressRepository::readersOf) */
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
?>
<?php if (!$readers) { ?>
    <div class="ebk-card ebk-empty"><p><?php echo $e($t('Nobody has opened this book yet.')); ?></p></div>
<?php } else { ?>
    <div class="ebk-table-wrap"><table class="ebk-table">
        <thead><tr><th><?php echo $e($t('Person')); ?></th><th><?php echo $e($t('Progress')); ?></th><th><?php echo $e($t('Started')); ?></th><th><?php echo $e($t('Last read')); ?></th><th><?php echo $e($t('Finished')); ?></th></tr></thead>
        <tbody>
        <?php foreach ($readers as $r) { ?>
            <tr>
                <td><strong><?php echo $e($r['name']); ?></strong><small><?php echo $e($r['username']); ?></small></td>
                <td><span class="ebk-bar" title="<?php echo (int)$r['percent']; ?>%"><span style="width:<?php echo (int)$r['percent']; ?>%"></span></span> <?php echo (int)$r['percent']; ?>%</td>
                <td><?php echo $e(substr($r['started_at'], 0, 10)); ?></td>
                <td><?php echo $e(substr($r['last_read_at'], 0, 16)); ?></td>
                <td><?php echo $r['finished_at'] !== '' ? $e(substr($r['finished_at'], 0, 10)) : '-'; ?></td>
            </tr>
        <?php } ?>
        </tbody>
    </table></div>
<?php } ?>
