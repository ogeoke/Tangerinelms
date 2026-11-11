<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$isNew = $book === null;
// what the form shows: the saved book, or what was typed when the save was refused
$val = static function (string $key, $default = '') use ($book, $old) {
    if ($old && array_key_exists($key, $old)) {
        return $old[$key];
    }

    return $book !== null && array_key_exists($key, $book) ? $book[$key] : $default;
};
echo getContentHeader($isNew ? $t('Add a book') : $t('Edit the book'), [['label' => $t('Contents')], ['label' => $t('Ebooks'), 'url' => 'index.php?r=adm/ebooks/show'], ['label' => $isNew ? $t('Add a book') : $t('Edit the book')]]);
?>
<div class="ebk ebk-admin">
    <p><a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the books')); ?></a></p>
    <?php foreach ($errors as $error) { ?><div class="ebk-flash is-error" role="alert"><?php echo $e($error); ?></div><?php } ?>

    <form method="post" action="index.php?r=adm/ebooks/save" enctype="multipart/form-data" class="ebk-card ebk-form">
        <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
        <input type="hidden" name="id" value="<?php echo $isNew ? 0 : (int)$book['id']; ?>">

        <div class="ebk-field">
            <label for="ebk-file"><?php echo $e($isNew ? $t('Book file (PDF or EPUB)') : $t('Replace the file (PDF or EPUB, optional)')); ?></label>
            <input type="file" id="ebk-file" name="book_file" accept=".pdf,.epub,application/pdf,application/epub+zip"<?php echo $isNew ? ' required' : ''; ?>>
            <small><?php echo $e($t('Up to {mb} MB. The readers\' progress stays when you replace the file.', ['{mb}' => $maxMb])); ?><?php echo !$isNew ? ' ' . $e($t('Now: {name} ({format}, {size}).', ['{name}' => $book['original_name'], '{format}' => strtoupper($book['format']), '{size}' => Text::size((int)$book['size_bytes'])])) : ''; ?></small>
        </div>

        <div class="ebk-grid">
            <div class="ebk-field"><label for="ebk-title"><?php echo $e($t('Title')); ?></label><input type="text" id="ebk-title" name="title" maxlength="255" required value="<?php echo $e($val('title')); ?>"></div>
            <div class="ebk-field"><label for="ebk-author"><?php echo $e($t('Author')); ?></label><input type="text" id="ebk-author" name="author" maxlength="255" value="<?php echo $e($val('author')); ?>"></div>
            <div class="ebk-field">
                <label for="ebk-category"><?php echo $e($t('Category')); ?></label>
                <select id="ebk-category" name="category_id">
                    <option value="0"><?php echo $e($t('No category')); ?></option>
                    <?php foreach ($categories as $c) { ?><option value="<?php echo (int)$c['id']; ?>"<?php echo (int)$val('category_id', 0) === (int)$c['id'] ? ' selected' : ''; ?>><?php echo $e($c['name']); ?></option><?php } ?>
                </select>
            </div>
            <div class="ebk-field">
                <label for="ebk-status"><?php echo $e($t('Status')); ?></label>
                <select id="ebk-status" name="status">
                    <option value="draft"<?php echo $val('status', 'draft') !== 'published' ? ' selected' : ''; ?>><?php echo $e($t('Draft (learners do not see it)')); ?></option>
                    <option value="published"<?php echo $val('status', 'draft') === 'published' ? ' selected' : ''; ?>><?php echo $e($t('Published (everybody in the company sees it)')); ?></option>
                </select>
            </div>
        </div>

        <div class="ebk-field"><label for="ebk-description"><?php echo $e($t('Description')); ?></label><textarea id="ebk-description" name="description" rows="5" maxlength="5000"><?php echo $e($val('description')); ?></textarea></div>

        <div class="ebk-grid">
            <div class="ebk-field">
                <label for="ebk-cover"><?php echo $e($t('Cover picture (optional)')); ?></label>
                <input type="file" id="ebk-cover" name="cover" accept="image/jpeg,image/png,image/webp">
                <small><?php echo $e($t('JPG, PNG or WebP, up to 2 MB. An EPUB brings its own cover when you add none.')); ?></small>
                <?php if (!$isNew && $book['cover_key'] !== null) { ?>
                    <div class="ebk-cover-now"><img src="index.php?r=adm/ebooks/cover&amp;id=<?php echo (int)$book['id']; ?>" alt=""><label><input type="checkbox" name="remove_cover" value="1"> <?php echo $e($t('Remove the cover')); ?></label></div>
                <?php } ?>
            </div>
            <div class="ebk-field"><label for="ebk-due"><?php echo $e($t('Due date for required reading (optional)')); ?></label><input type="date" id="ebk-due" name="due_date" value="<?php echo $e($val('due_date')); ?>"><small><?php echo $e($t('Shown to the people the book is assigned to.')); ?></small></div>
        </div>

        <div class="ebk-checks">
            <label><input type="checkbox" name="allow_download" value="1"<?php echo $val('allow_download', 0) ? ' checked' : ''; ?>> <?php echo $e($t('Learners may download the file')); ?></label>
            <label><input type="checkbox" name="watermark" value="1"<?php echo $val('watermark', 1) ? ' checked' : ''; ?><?php echo $watermarkAllowed ? '' : ' disabled'; ?>> <?php echo $e($t('Write the reader\'s name faintly over the pages')); ?></label>
        </div>
        <p class="ebk-muted"><?php echo $e($t('A book can still be copied by a determined reader (a photo of the screen, for example). The download switch and the name are a deterrent, not a lock. Add only books your company owns or may share.')); ?></p>

        <div class="ebk-formactions">
            <button type="submit" class="forma-button"><?php echo $e($isNew ? $t('Add the book') : $t('Save')); ?></button>
            <a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><?php echo $e($t('Cancel')); ?></a>
        </div>
    </form>
</div>
