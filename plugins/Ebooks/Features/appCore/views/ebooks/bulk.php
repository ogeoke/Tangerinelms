<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($t('Bulk upload'), [['label' => $t('Contents')], ['label' => $t('Ebooks'), 'url' => 'index.php?r=adm/ebooks/show'], ['label' => $t('Bulk upload')]]);
$strings = [
    'waiting' => $t('Waiting'), 'sending' => $t('Sending...'), 'added' => $t('Added'), 'notAdded' => $t('Not added'),
    'notBook' => $t('Only PDF and EPUB files can be added.'), 'tooBig' => $t('The file must be smaller than {mb} MB.', ['{mb}' => $maxMb]),
    'network' => $t('The upload was interrupted. Try this file again.'), 'summary' => $t('{ok} added, {bad} not added.'), 'cancelled' => $t('Stopped. The files not yet sent were not added.'),
    'remove' => $t('Remove from the list'), 'draft' => $t('Draft'), 'published' => $t('Published'), 'noCategory' => $t('No category'),
    'limit' => $t('You can add up to {max} books at a time. {n} file(s) were not added to the list.', ['{max}' => $maxBooks]),
    'category' => $t('Category'), 'status' => $t('Status'), 'duplicate' => $t('This file is already in the list.'),
];
$cats = [];
foreach ($categories as $c) {
    $cats[] = ['id' => (int)$c['id'], 'name' => (string)$c['name']];
}
?>
<div class="ebk ebk-admin">
    <p><a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the books')); ?></a></p>

    <div id="ebk-bulk" class="ebk-bulk"
         data-url="index.php?r=adm/ebooks/bulkone"
         data-token="<?php echo $e($token); ?>"
         data-signature="<?php echo $e($signature); ?>"
         data-max-mb="<?php echo (int)$maxMb; ?>"
         data-max-books="<?php echo (int)$maxBooks; ?>"
         data-categories="<?php echo $e(json_encode($cats, JSON_UNESCAPED_UNICODE)); ?>"
         data-strings="<?php echo $e(json_encode($strings, JSON_UNESCAPED_UNICODE)); ?>">

        <section class="ebk-card">
            <div class="ebk-drop" id="ebk-drop" tabindex="0">
                <svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4m0 0l-4 4m4-4l4 4"/><path d="M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/></svg>
                <p class="ebk-drop-title"><?php echo $e($t('Drop the files here')); ?></p>
                <p class="ebk-muted"><?php echo $e($t('or')); ?></p>
                <button type="button" class="forma-button forma-button-v1 ebk-choose" id="ebk-b-choose"><?php echo $e($t('Choose files')); ?></button>
                <input type="file" id="ebk-b-files" multiple accept=".pdf,.epub,application/pdf,application/epub+zip" class="ebk-sr" tabindex="-1">
                <p class="ebk-limit"><?php echo $e($t('You can add up to {max} books at a time. PDF or EPUB, up to {mb} MB each.', ['{max}' => $maxBooks, '{mb}' => $maxMb])); ?></p>
            </div>
            <p id="ebk-b-notice" class="ebk-flash is-error" role="alert" hidden></p>
        </section>

        <section class="ebk-card" id="ebk-b-section" hidden>
            <h3 class="ebk-title ebk-title-flat"><?php echo $e($t('Books to upload')); ?> <small class="ebk-muted" id="ebk-b-count"></small></h3>
            <p class="ebk-muted"><?php echo $e($t('Its title and author come from the file itself (or from its name). Choose the category and the status of each book; you can change anything afterwards with Edit.')); ?></p>
            <div class="ebk-allbar">
                <label for="ebk-b-all-category"><?php echo $e($t('Same for all')); ?>:</label>
                <select id="ebk-b-all-category" aria-label="<?php echo $e($t('Category for all the books')); ?>"></select>
                <select id="ebk-b-all-status" aria-label="<?php echo $e($t('Status for all the books')); ?>"></select>
            </div>
            <div class="ebk-table-wrap ebk-bulk-list">
                <table class="ebk-table"><thead><tr><th><?php echo $e($t('Title')); ?></th><th><?php echo $e($t('Category')); ?></th><th><?php echo $e($t('Status')); ?></th><th><?php echo $e($t('Result')); ?></th><th></th></tr></thead><tbody id="ebk-b-list"></tbody></table>
            </div>
            <div class="ebk-checks">
                <label><input type="checkbox" id="ebk-b-download"> <?php echo $e($t('Learners may download the files')); ?></label>
                <label><input type="checkbox" id="ebk-b-watermark" checked<?php echo $watermarkAllowed ? '' : ' disabled'; ?>> <?php echo $e($t('Write the reader\'s name faintly over the pages')); ?></label>
            </div>
            <p id="ebk-b-summary" class="ebk-muted" role="status" aria-live="polite"></p>
            <div class="ebk-formactions">
                <button type="button" class="forma-button" id="ebk-b-start" disabled><?php echo $e($t('Add the books')); ?></button>
                <button type="button" class="forma-button forma-button-v1" id="ebk-b-stop" hidden><?php echo $e($t('Stop')); ?></button>
                <a class="forma-button forma-button-v1" id="ebk-b-done" href="index.php?r=adm/ebooks/show" hidden><?php echo $e($t('Go to the books')); ?></a>
            </div>
            <p class="ebk-muted"><?php echo $e($t('Add only books your company owns or may share. A file already in the library (same name and size) is not added again.')); ?></p>
        </section>
    </div>
</div>
<script src="<?php echo $e($bulkJs); ?>"></script>
