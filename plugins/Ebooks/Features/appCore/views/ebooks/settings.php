<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
echo getContentHeader($t('Ebooks settings'), [['label' => $t('Contents')], ['label' => $t('Ebooks'), 'url' => 'index.php?r=adm/ebooks/show'], ['label' => $t('Settings')]]);
?>
<div class="ebk ebk-admin">
    <p><a class="forma-button forma-button-v1" href="index.php?r=adm/ebooks/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e($t('Back to the books')); ?></a></p>
    <?php if (!empty($message)) { ?><div class="ebk-flash<?php echo !empty($message['error']) ? ' is-error' : ''; ?>" role="status"><?php echo $e($message['text']); ?></div><?php } ?>
    <form method="post" action="index.php?r=adm/ebooks/savesettings" class="ebk-card ebk-form">
        <input type="hidden" name="token" value="<?php echo $e($token); ?>"><?php echo $signature; ?>
        <div class="ebk-grid">
            <div class="ebk-field">
                <label for="ebk-s-enabled"><?php echo $e($t('The library is on for learners')); ?></label>
                <select id="ebk-s-enabled" name="ebooks_enabled"><option value="on"<?php echo $values['ebooks_enabled'] === 'on' ? ' selected' : ''; ?>><?php echo $e($t('On')); ?></option><option value="off"<?php echo $values['ebooks_enabled'] === 'off' ? ' selected' : ''; ?>><?php echo $e($t('Off')); ?></option></select>
                <small><?php echo $e($t('Off hides the library and every book from learners. Nothing is deleted.')); ?></small>
            </div>
            <div class="ebk-field">
                <label for="ebk-s-watermark"><?php echo $e($t('Reader\'s name over the pages')); ?></label>
                <select id="ebk-s-watermark" name="ebooks_watermark"><option value="on"<?php echo $values['ebooks_watermark'] === 'on' ? ' selected' : ''; ?>><?php echo $e($t('Allowed (each book chooses)')); ?></option><option value="off"<?php echo $values['ebooks_watermark'] === 'off' ? ' selected' : ''; ?>><?php echo $e($t('Never')); ?></option></select>
            </div>
            <div class="ebk-field">
                <label for="ebk-s-max"><?php echo $e($t('Biggest file (megabytes)')); ?></label>
                <input type="number" id="ebk-s-max" name="ebooks_max_mb" min="1" max="500" value="<?php echo $e($values['ebooks_max_mb']); ?>">
                <small><?php echo $e($t('The server may accept less: it has its own upload limit.')); ?></small>
            </div>
            <div class="ebk-field">
                <label for="ebk-s-space"><?php echo $e($t('Space for all the books (megabytes)')); ?></label>
                <input type="number" id="ebk-s-space" name="ebooks_storage_mb" min="0" value="<?php echo $e($values['ebooks_storage_mb']); ?>">
                <small><?php echo $e($t('0 means no limit. When it is full, no new book can be added.')); ?></small>
            </div>
        </div>
        <div class="ebk-formactions"><button type="submit" class="forma-button"><?php echo $e($t('Save settings')); ?></button></div>
    </form>
</div>
