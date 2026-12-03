<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($t('Categories'), [['label' => $t('Contents')], ['label' => $t('Ebooks'), 'url' => 'index.php?r=adm/ebooks/show'], ['label' => $t('Categories')]]);
?>
<div class="ebk ebk-admin">
    <p><a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the books')); ?></a></p>
    <?php if ($canManage) { ?>
        <form method="post" action="index.php?r=adm/ebooks/addcategory" class="ebk-addcategory">
            <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
            <div class="ebk-field grow"><label for="ebk-newcat"><?php echo $e($t('New category')); ?></label><input type="text" id="ebk-newcat" name="name" maxlength="150" required></div>
            <button type="submit" class="forma-button"><?php echo $e($t('Add category')); ?></button>
        </form>
    <?php } ?>
    <div class="ebk-table-wrap">
        <table class="ebk-table">
            <thead><tr><th><?php echo $e($t('Category')); ?></th><th><?php echo $e($t('Books')); ?></th><?php if ($canManage) { ?><th><?php echo $e($t('Actions')); ?></th><?php } ?></tr></thead>
            <tbody>
            <?php foreach ($categories as $c) { ?>
                <tr>
                    <td>
                        <strong class="ebk-catname"><?php echo $e($c['name']); ?></strong>
                        <?php if ($canManage) { ?>
                        <form method="post" action="index.php?r=adm/ebooks/renamecategory" class="ebk-inline ebk-rename" hidden>
                            <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                            <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                            <input type="text" name="name" value="<?php echo $e($c['name']); ?>" maxlength="150" aria-label="<?php echo $e($t('Category name')); ?>">
                            <button type="submit" class="forma-button"><?php echo $e($t('Save')); ?></button>
                            <button type="button" class="forma-button forma-button-v1" data-ebk-cancel><?php echo $e($t('Cancel')); ?></button>
                        </form>
                        <?php } ?>
                    </td>
                    <td><?php echo (int)$c['books']; ?></td>
                    <?php if ($canManage) { ?>
                    <td class="ebk-rowactions">
                        <button type="button" class="forma-button forma-button-v1" data-ebk-edit><i data-lucide="pencil" aria-hidden="true"></i> <?php echo $e($t('Edit')); ?></button>
                        <form method="post" action="index.php?r=adm/ebooks/deletecategory" class="ebk-inline" data-confirm="<?php echo $e($t('Remove this category? Its books stay, without a category.')); ?>">
                            <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                            <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                            <button type="submit" class="forma-button forma-button-v1 ebk-danger"><i data-lucide="trash-2" aria-hidden="true"></i> <?php echo $e($t('Remove')); ?></button>
                        </form>
                    </td>
                    <?php } ?>
                </tr>
            <?php } ?>
            <?php if (!$categories) { ?><tr><td colspan="3" class="ebk-muted"><?php echo $e($t('No categories yet.')); ?></td></tr><?php } ?>
            </tbody>
        </table>
    </div>
</div>
