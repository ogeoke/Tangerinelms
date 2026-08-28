<?php echo getContentHeader('Knowledge AI Assistant', [['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show']], 'Grounded answers derived from the Knowledge Repository.', []); ?>
<?php $active = 'dashboard'; include __DIR__ . '/_tabs.php'; ?>
<div class="ka-stat-grid">
    <?php foreach (['items' => 'Indexed Knowledge Items', 'chunks' => 'Search Chunks', 'conversations' => 'Conversations', 'questions' => 'Questions Asked', 'helpful' => 'Helpful Responses', 'provider_errors' => 'Provider Errors'] as $key => $label): ?>
        <article class="ka-stat"><span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span><strong><?= number_format((int)($stats[$key] ?? 0)) ?></strong></article>
    <?php endforeach; ?>
</div>
