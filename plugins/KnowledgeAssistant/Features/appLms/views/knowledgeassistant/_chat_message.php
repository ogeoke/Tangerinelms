<?php $kaRole = (string)$message['role']; ?>
<article class="ka-message ka-message--<?= $kaRole === 'user' ? 'user' : 'assistant' ?>" data-message-id="<?= (int)$message['id'] ?>">
    <span class="ka-message-label"><?= $kaRole === 'user' ? 'You' : 'Assistant' ?></span>
    <div class="ka-bubble"><?= nl2br(htmlspecialchars($message['message'], ENT_QUOTES, 'UTF-8')) ?></div>
    <?php if ($kaRole === 'assistant' && !empty($message['sources'])): ?>
        <div class="ka-sources">
            <h4><i class="fas fa-link" aria-hidden="true"></i> Sources</h4>
            <?php $kaRenderedSources = []; ?>
            <?php foreach ($message['sources'] as $source): ?>
                <?php
                $kaSourceKey = (string)($source['url'] ?? '') . '|' . (string)($source['title'] ?? '');
                if (isset($kaRenderedSources[$kaSourceKey])) {
                    continue;
                }
                $kaRenderedSources[$kaSourceKey] = true;
                include __DIR__ . '/_source_card.php';
                ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($kaRole === 'assistant'): ?>
        <div class="ka-feedback" aria-label="Rate this answer">
            <button type="button" data-rating="1" title="Helpful">👍</button>
            <button type="button" data-rating="-1" title="Not helpful">👎</button>
        </div>
    <?php endif; ?>
</article>
