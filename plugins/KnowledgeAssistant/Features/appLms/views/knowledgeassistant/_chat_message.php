<?php
$kaRole = (string)$message['role'];
$kaTimestamp = \Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp::format((string)($message['created_at'] ?? ''));
?>
<article class="ka-message ka-message--<?= $kaRole === 'user' ? 'user' : 'assistant' ?>" data-message-id="<?= (int)$message['id'] ?>" data-message-date="<?= htmlspecialchars($kaTimestamp['date_key'], ENT_QUOTES, 'UTF-8') ?>" data-message-date-label="<?= htmlspecialchars($kaTimestamp['date_label'], ENT_QUOTES, 'UTF-8') ?>">
    <div class="ka-message-meta">
        <?php if ($kaRole !== 'user'): ?><img class="ka-message-face" src="<?= htmlspecialchars(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/tiga/', ENT_QUOTES, 'UTF-8') ?>face-smiling.webp" width="22" height="22" alt="" aria-hidden="true" loading="lazy"><?php endif; ?>
        <span class="ka-message-label"><?= $kaRole === 'user' ? 'You' : 'Assistant' ?></span>
        <?php if ($kaTimestamp['created_at_display'] !== ''): ?>
            <span class="ka-message-separator" aria-hidden="true">•</span>
            <time class="ka-message-time" datetime="<?= htmlspecialchars($kaTimestamp['created_at_iso'], ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($kaTimestamp['created_at_title'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($kaTimestamp['created_at_display'], ENT_QUOTES, 'UTF-8') ?></time>
        <?php endif; ?>
    </div>
    <div class="ka-bubble"><?= \Plugin\KnowledgeAssistant\Support\KnowledgeChatMessageFormatter::format((string)$message['message']) ?></div>
    <?php if ($kaRole === 'assistant' && !empty($message['sources'])): ?>
        <div class="ka-sources">
            <h4><span><i data-lucide="link" aria-hidden="true"></i> Sources</span><img class="ka-pointer" src="<?= htmlspecialchars(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/tiga/', ENT_QUOTES, 'UTF-8') ?>body-pointing.webp" width="38" height="46" alt="" aria-hidden="true" loading="lazy"></h4>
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
