<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($t('Ebooks'), [['label' => $t('Contents')], ['label' => $t('Ebooks')]]);
$statusLabel = ['draft' => $t('Draft'), 'published' => $t('Published')];
?>
<div class="ebk ebk-admin">
    <?php if (!empty($message)) { ?><div class="ebk-flash<?php echo !empty($message['error']) ? ' is-error' : ''; ?>" role="status"><?php echo $e($message['text']); ?></div><?php } ?>
    <?php if (!$enabled) { ?><div class="ebk-flash is-error" role="status"><?php echo $e($t('The library is switched off for learners. Switch it on in the settings.')); ?></div><?php } ?>

    <div class="ebk-toolbar">
        <div class="ebk-filters">
            <a class="ebk-chip<?php echo $filter === '' ? ' is-active' : ''; ?>" href="index.php?r=adm/ebooks/show"><?php echo $e($t('All')); ?></a>
            <a class="ebk-chip<?php echo $filter === 'published' ? ' is-active' : ''; ?>" href="index.php?r=adm/ebooks/show&amp;status=published"><?php echo $e($t('Published')); ?></a>
            <a class="ebk-chip<?php echo $filter === 'draft' ? ' is-active' : ''; ?>" href="index.php?r=adm/ebooks/show&amp;status=draft"><?php echo $e($t('Draft')); ?></a>
        </div>
        <div class="ebk-actions">
            <?php if ($canManage) { ?>
                <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/settings"><?php echo $e($t('Settings')); ?></a>
                <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/bulk"><?php echo $e($t('Add many books')); ?></a>
                <a class="forma-button" href="index.php?r=adm/ebooks/edit"><?php echo $e($t('Add a book')); ?></a>
            <?php } ?>
        </div>
    </div>

    <?php if (!$books) { ?>
        <div class="ebk-card ebk-empty"><h3><?php echo $e($t('No books yet')); ?></h3><p><?php echo $e($t('Add a PDF or an EPUB. A book is a draft until you publish it; then everybody in the company can read it.')); ?></p></div>
    <?php } else { ?>
        <div class="ebk-searchrow">
            <div class="ebk-searchbox">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input type="search" id="ebk-books-search" placeholder="<?php echo $e($t('Search books...')); ?>" aria-label="<?php echo $e($t('Search books...')); ?>" autocomplete="off">
            </div>
        </div>
        <?php if ($canManage) { ?>
            <form method="post" action="index.php?r=adm/ebooks/batch" id="ebk-batch" class="ebk-batch" onsubmit="return window.ebkBatchCheck ? window.ebkBatchCheck(this) : true;">
                <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                <label for="ebk-batch-action" class="ebk-sr"><?php echo $e($t('Action for the ticked books')); ?></label>
                <select name="action" id="ebk-batch-action" data-confirm-delete="<?php echo $e($t('Remove the ticked books, their files and their readers\' progress? This cannot be undone.')); ?>">
                    <option value=""><?php echo $e($t('For the ticked books...')); ?></option>
                    <option value="publish"><?php echo $e($t('Publish')); ?></option>
                    <option value="unpublish"><?php echo $e($t('Unpublish')); ?></option>
                    <option value="category"><?php echo $e($t('Put in a category')); ?></option>
                    <option value="delete"><?php echo $e($t('Remove')); ?></option>
                </select>
                <select name="category_id" id="ebk-batch-category" aria-label="<?php echo $e($t('Category')); ?>" hidden>
                    <option value="0"><?php echo $e($t('No category')); ?></option>
                    <?php foreach ($categories as $c) { ?><option value="<?php echo (int)$c['id']; ?>"><?php echo $e($c['name']); ?></option><?php } ?>
                </select>
                <button type="submit" class="forma-button forma-button-v1"><?php echo $e($t('Apply')); ?></button>
                <span class="ebk-muted" id="ebk-batch-count" data-label="<?php echo $e($t('ticked')); ?>" aria-live="polite"></span>
            </form>
        <?php } ?>
        <div class="ebk-table-wrap">
            <table class="ebk-table ebk-paged" id="ebk-books" data-search="ebk-books-search" data-template="<?php echo $e($t('Showing {from} - {to} of {total} books.')); ?>" data-rows="<?php echo $e($t('Rows per page')); ?>">
                <thead><tr>
                    <?php if ($canManage) { ?><th class="ebk-tick"><input type="checkbox" id="ebk-tick-all" aria-label="<?php echo $e($t('Tick all the books on this page')); ?>"></th><?php } ?>
                    <th><?php echo $e($t('Book')); ?></th>
                    <th><?php echo $e($t('Category')); ?></th>
                    <th><?php echo $e($t('Format')); ?></th>
                    <th><?php echo $e($t('Status')); ?></th>
                    <th><?php echo $e($t('Readers')); ?></th>
                    <th><?php echo $e($t('Finished')); ?></th>
                    <th><?php echo $e($t('Actions')); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($books as $b) { ?>
                    <tr>
                        <?php if ($canManage) { ?><td class="ebk-tick"><input type="checkbox" name="ids[]" value="<?php echo (int)$b['id']; ?>" form="ebk-batch" class="ebk-tick-one" aria-label="<?php echo $e($t('Tick {title}', ['{title}' => $b['title']])); ?>"></td><?php } ?>
                        <td>
                            <div class="ebk-bookcell">
                                <span class="ebk-thumb"><?php if ($b['cover_key'] !== null) { ?><img src="index.php?r=adm/ebooks/cover&amp;id=<?php echo (int)$b['id']; ?>" alt="" loading="lazy"><?php } else { ?><i data-lucide="book-open" aria-hidden="true"></i><?php } ?></span>
                                <span><strong><?php echo $e($b['title']); ?></strong><small><?php echo $e($b['author'] !== '' ? $b['author'] : '-'); ?></small></span>
                            </div>
                        </td>
                        <td><?php echo $b['category_name'] !== '' ? $e($b['category_name']) : '-'; ?></td>
                        <td><?php echo $e(strtoupper($b['format'])); ?> <small class="ebk-muted"><?php echo $e(Text::size((int)$b['size_bytes'])); ?></small></td>
                        <td><span class="ebk-pill is-<?php echo $e($b['status']); ?>"><?php echo $e($statusLabel[$b['status']] ?? $b['status']); ?></span></td>
                        <td><?php echo (int)$b['readers']; ?></td>
                        <td><?php echo (int)$b['finished']; ?></td>
                        <td class="ebk-rowactions">
                            <?php if ($canManage) { ?><a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/edit&amp;id=<?php echo (int)$b['id']; ?>"><?php echo $e($t('Edit')); ?></a>
                            <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/assign&amp;id=<?php echo (int)$b['id']; ?>"><?php echo $e($t('Required reading')); ?></a><?php } ?>
                            <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/readers&amp;id=<?php echo (int)$b['id']; ?>"><?php echo $e($t('Readers')); ?></a>
                            <?php if ($canManage) { ?>
                                <form method="post" action="index.php?r=adm/ebooks/<?php echo $b['status'] === 'published' ? 'unpublish' : 'publish'; ?>" class="ebk-inline">
                                    <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                                    <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
                                    <button type="submit" class="forma-button forma-button-v1"><?php echo $e($b['status'] === 'published' ? $t('Unpublish') : $t('Publish')); ?></button>
                                </form>
                                <form method="post" action="index.php?r=adm/ebooks/delete" class="ebk-inline" onsubmit="return confirm('<?php echo $e($t('Remove this book, its files and its readers\' progress? This cannot be undone.')); ?>');">
                                    <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                                    <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
                                    <button type="submit" class="forma-button forma-button-v1 ebk-danger"><?php echo $e($t('Remove')); ?></button>
                                </form>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <p class="ebk-muted ebk-space"><?php echo $e($t('Space used by the books: {used}{quota}', ['{used}' => Text::size((int)$used), '{quota}' => $quotaMb > 0 ? ' / ' . $quotaMb . ' MB' : ''])); ?></p>
    <?php } ?>

    <h3 class="ebk-title"><?php echo $e($t('Categories')); ?></h3>
    <div class="ebk-table-wrap">
        <table class="ebk-table">
            <thead><tr><th><?php echo $e($t('Category')); ?></th><th><?php echo $e($t('Books')); ?></th><?php if ($canManage) { ?><th><?php echo $e($t('Actions')); ?></th><?php } ?></tr></thead>
            <tbody>
            <?php foreach ($categories as $c) { ?>
                <tr>
                    <td><strong><?php echo $e($c['name']); ?></strong></td>
                    <td><?php echo (int)$c['books']; ?></td>
                    <?php if ($canManage) { ?>
                    <td class="ebk-rowactions">
                        <form method="post" action="index.php?r=adm/ebooks/renamecategory" class="ebk-inline ebk-rename">
                            <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                            <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                            <input type="text" name="name" value="<?php echo $e($c['name']); ?>" maxlength="150" aria-label="<?php echo $e($t('Category name')); ?>">
                            <button type="submit" class="forma-button forma-button-v1"><?php echo $e($t('Rename')); ?></button>
                        </form>
                        <form method="post" action="index.php?r=adm/ebooks/deletecategory" class="ebk-inline" onsubmit="return confirm('<?php echo $e($t('Remove this category? Its books stay, without a category.')); ?>');">
                            <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
                            <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                            <button type="submit" class="forma-button forma-button-v1 ebk-danger"><?php echo $e($t('Remove')); ?></button>
                        </form>
                    </td>
                    <?php } ?>
                </tr>
            <?php } ?>
            <?php if (!$categories) { ?><tr><td colspan="3" class="ebk-muted"><?php echo $e($t('No categories yet.')); ?></td></tr><?php } ?>
            </tbody>
        </table>
    </div>
    <?php if ($canManage) { ?>
        <form method="post" action="index.php?r=adm/ebooks/addcategory" class="ebk-addcategory">
            <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
            <div class="ebk-field grow"><label for="ebk-newcat"><?php echo $e($t('New category')); ?></label><input type="text" id="ebk-newcat" name="name" maxlength="150" required></div>
            <button type="submit" class="forma-button"><?php echo $e($t('Add category')); ?></button>
        </form>
    <?php } ?>
</div>
