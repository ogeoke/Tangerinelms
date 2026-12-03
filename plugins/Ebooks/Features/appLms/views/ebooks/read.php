<?php
use Plugin\Ebooks\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$base = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Ebooks/assets';
$isPdf = $book['format'] === 'pdf';
$pdfjs = $base . '/vendor/pdfjs/pdf.min.js?v=' . (int)filemtime(_plugins_ . '/Ebooks/assets/vendor/pdfjs/pdf.min.js');
$worker = $base . '/vendor/pdfjs/pdf.worker.min.js?v=' . (int)filemtime(_plugins_ . '/Ebooks/assets/vendor/pdfjs/pdf.worker.min.js');
$reader = $base . '/reader.js?v=' . (int)filemtime(_plugins_ . '/Ebooks/assets/reader.js');
$strings = [
    'page' => $t('Page'), 'of' => $t('of'), 'chapter' => $t('Chapter'), 'loading' => $t('Loading...'), 'failed' => $t('The book could not be opened. Go back and try again.'),
    'finished' => $t('You finished this book.'), 'contents' => $t('Contents'), 'close' => $t('Close'),
];
?>
<div class="ebk ebk-readerpage">
    <div id="ebk-reader" class="ebk-reader is-<?php echo $e($book['format']); ?>"
         data-format="<?php echo $e($book['format']); ?>"
         data-id="<?php echo (int)$book['id']; ?>"
         data-start="<?php echo (int)$position; ?>"
         data-total="<?php echo (int)$total; ?>"
         data-file-url="index.php?r=lms/ebooks/file&amp;id=<?php echo (int)$book['id']; ?>"
         data-chapter-url="index.php?r=lms/ebooks/chapter&amp;id=<?php echo (int)$book['id']; ?>&amp;i="
         data-progress-url="index.php?r=lms/ebooks/progress"
         data-token="<?php echo $e($token); ?>"
         data-signature="<?php echo $e($signature); ?>"
         data-watermark="<?php echo $e($watermark); ?>"
         data-pdfjs="<?php echo $e($pdfjs); ?>"
         data-worker="<?php echo $e($worker); ?>"
         data-strings="<?php echo $e(json_encode($strings, JSON_UNESCAPED_UNICODE)); ?>">
        <header class="ebk-bar-top">
            <a class="ebk-iconbtn" href="index.php?r=lms/ebooks/book&amp;id=<?php echo (int)$book['id']; ?>" title="<?php echo $e($t('Close')); ?>" aria-label="<?php echo $e($t('Close')); ?>"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></a>
            <div class="ebk-reader-title"><strong><?php echo $e($book['title']); ?></strong><?php if ($book['author'] !== '') { ?><small><?php echo $e($book['author']); ?></small><?php } ?></div>
            <div class="ebk-reader-tools">
                <?php if (!$isPdf && $toc) { ?>
                    <label class="ebk-toc"><span class="ebk-sr"><?php echo $e($t('Contents')); ?></span>
                        <select id="ebk-toc" aria-label="<?php echo $e($t('Contents')); ?>">
                            <?php foreach ($toc as $item) { ?><option value="<?php echo (int)$item['index']; ?>"><?php echo $e($item['title']); ?></option><?php } ?>
                        </select>
                    </label>
                <?php } ?>
                <button type="button" class="ebk-iconbtn" id="ebk-smaller" title="<?php echo $e($isPdf ? $t('Zoom out') : $t('Smaller text')); ?>" aria-label="<?php echo $e($isPdf ? $t('Zoom out') : $t('Smaller text')); ?>">A&minus;</button>
                <button type="button" class="ebk-iconbtn" id="ebk-bigger" title="<?php echo $e($isPdf ? $t('Zoom in') : $t('Bigger text')); ?>" aria-label="<?php echo $e($isPdf ? $t('Zoom in') : $t('Bigger text')); ?>">A+</button>
            </div>
        </header>
        <div class="ebk-stage" id="ebk-stage" tabindex="0" aria-live="polite">
            <?php if ($isPdf) { ?><canvas id="ebk-canvas"></canvas><?php } else { ?><article id="ebk-chapter" class="ebk-chapter"></article><?php } ?>
            <div class="ebk-watermark" id="ebk-watermark" aria-hidden="true"></div>
            <p class="ebk-status" id="ebk-status"><?php echo $e($t('Loading...')); ?></p>
        </div>
        <footer class="ebk-bar-bottom">
            <button type="button" class="forma-button forma-button-v1" id="ebk-prev"><?php echo $e($t('Previous')); ?></button>
            <span class="ebk-where" id="ebk-where" aria-live="polite"></span>
            <button type="button" class="forma-button" id="ebk-next"><?php echo $e($t('Next')); ?></button>
        </footer>
        <div class="ebk-progressline"><span id="ebk-progressbar" style="width:0%"></span></div>
    </div>
</div>
<script type="module" src="<?php echo $e($reader); ?>"></script>
