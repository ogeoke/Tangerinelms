<?php $kaSource = $source; ?>
<a class="ka-source" href="<?= htmlspecialchars($kaSource['url'], ENT_QUOTES, 'UTF-8') ?>">
    <span class="ka-source-icon" aria-hidden="true"><i data-lucide="file-text"></i></span>
    <span class="ka-source-copy">
        <strong><?= htmlspecialchars($kaSource['title'], ENT_QUOTES, 'UTF-8') ?></strong>
        <small><?= htmlspecialchars(ucwords(str_replace('_', ' ', $kaSource['type'])) . ' • ' . $kaSource['section'], ENT_QUOTES, 'UTF-8') ?></small>
    </span>
    <i data-lucide="chevron-right" class="ka-source-arrow" aria-hidden="true"></i>
    <span class="sr-only">View Knowledge</span>
</a>
