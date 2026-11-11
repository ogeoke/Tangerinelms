<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($t('Add many books'), [['label' => $t('Contents')], ['label' => $t('Ebooks'), 'url' => 'index.php?r=adm/ebooks/show'], ['label' => $t('Add many books')]]);
$strings = [
    'waiting' => $t('Waiting'), 'sending' => $t('Sending...'), 'added' => $t('Added'), 'failed' => $t('Not added'), 'skipped' => $t('Not sent'),
    'notBook' => $t('Only PDF and EPUB files can be added.'), 'tooBig' => $t('The file must be smaller than {mb} MB.', ['{mb}' => $maxMb]),
    'network' => $t('The upload was interrupted. Try this file again.'), 'summary' => $t('{ok} added, {bad} not added.'), 'cancelled' => $t('Stopped. The files not yet sent were not added.'),
    'remove' => $t('Remove from the list'), 'open' => $t('Edit'),
];
?>
<div class="ebk ebk-admin">
    <p><a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the books')); ?></a></p>

    <div id="ebk-bulk" class="ebk-card ebk-form"
         data-url="index.php?r=adm/ebooks/bulkone"
         data-token="<?php echo $e($token); ?>"
         data-signature="<?php echo $e($signature); ?>"
         data-max-mb="<?php echo (int)$maxMb; ?>"
         data-strings="<?php echo $e(json_encode($strings, JSON_UNESCAPED_UNICODE)); ?>">
        <p class="ebk-muted"><?php echo $e($t('Choose or drop many PDF and EPUB files. Each one is sent on its own and becomes a book; its title and author come from the file itself (or from its name). You can change anything afterwards with Edit.')); ?></p>

        <div class="ebk-grid">
            <div class="ebk-field">
                <label for="ebk-b-category"><?php echo $e($t('Category for all of them')); ?></label>
                <select id="ebk-b-category">
                    <option value="0"><?php echo $e($t('No category')); ?></option>
                    <?php foreach ($categories as $c) { ?><option value="<?php echo (int)$c['id']; ?>"><?php echo $e($c['name']); ?></option><?php } ?>
                </select>
            </div>
            <div class="ebk-field">
                <label for="ebk-b-status"><?php echo $e($t('Status for all of them')); ?></label>
                <select id="ebk-b-status">
                    <option value="draft" selected><?php echo $e($t('Draft (learners do not see them until you publish)')); ?></option>
                    <option value="published"><?php echo $e($t('Published (everybody in the company sees them)')); ?></option>
                </select>
            </div>
        </div>
        <div class="ebk-checks">
            <label><input type="checkbox" id="ebk-b-download"> <?php echo $e($t('Learners may download the files')); ?></label>
            <label><input type="checkbox" id="ebk-b-watermark" checked<?php echo $watermarkAllowed ? '' : ' disabled'; ?>> <?php echo $e($t('Write the reader\'s name faintly over the pages')); ?></label>
        </div>

        <div class="ebk-drop" id="ebk-drop" tabindex="0">
            <p><strong><?php echo $e($t('Drop the files here')); ?></strong></p>
            <p class="ebk-muted"><?php echo $e($t('or')); ?></p>
            <label class="forma-button forma-button-v1" for="ebk-b-files"><?php echo $e($t('Choose files')); ?></label>
            <input type="file" id="ebk-b-files" multiple accept=".pdf,.epub,application/pdf,application/epub+zip" class="ebk-sr">
            <p class="ebk-muted"><?php echo $e($t('PDF or EPUB, up to {mb} MB each.', ['{mb}' => $maxMb])); ?></p>
        </div>

        <div class="ebk-table-wrap ebk-bulk-list" id="ebk-b-listwrap" hidden>
            <table class="ebk-table"><thead><tr><th><?php echo $e($t('File')); ?></th><th><?php echo $e($t('Size')); ?></th><th><?php echo $e($t('Result')); ?></th><th></th></tr></thead><tbody id="ebk-b-list"></tbody></table>
        </div>

        <p id="ebk-b-summary" class="ebk-muted" role="status" aria-live="polite"></p>
        <div class="ebk-formactions">
            <button type="button" class="forma-button" id="ebk-b-start" disabled><?php echo $e($t('Add the books')); ?></button>
            <button type="button" class="forma-button forma-button-v1" id="ebk-b-stop" hidden><?php echo $e($t('Stop')); ?></button>
            <a class="forma-button forma-button-v1" id="ebk-b-done" href="index.php?r=adm/ebooks/show" hidden><?php echo $e($t('Go to the books')); ?></a>
        </div>
        <p class="ebk-muted"><?php echo $e($t('Add only books your company owns or may share. A file already in the library (same name and size) is not added again.')); ?></p>
    </div>
</div>
<script src="<?php echo $e($bulkJs); ?>"></script>
