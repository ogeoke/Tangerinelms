<?php $kaSource = $source; ?>
<a class="ka-source" href="<?= htmlspecialchars($kaSource['url'], ENT_QUOTES, 'UTF-8') ?>">
    <i class="fas fa-file-alt" aria-hidden="true"></i>
    <span><strong><?= htmlspecialchars($kaSource['title'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars(ucwords(str_replace('_', ' ', $kaSource['type'])) . ' • ' . $kaSource['section'], ENT_QUOTES, 'UTF-8') ?></small></span>
    <span class="sr-only">View Knowledge</span>
</a>
