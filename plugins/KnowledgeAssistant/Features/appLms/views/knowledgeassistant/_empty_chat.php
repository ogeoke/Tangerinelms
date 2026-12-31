<div class="ka-empty">
    <img class="ka-hello" src="<?= htmlspecialchars(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/tari/', ENT_QUOTES, 'UTF-8') ?>body-hello.webp" width="104" height="180" alt="" aria-hidden="true" decoding="async">
    <h2>Hi, I am Tari. How can I help you today?</h2>
    <p><?= htmlspecialchars(\Plugin\KnowledgeAssistant\Core\Support\Text::t('Ask about your courses, deadlines and results, problems using the platform, or information in the Knowledge Repository.', [], 'knowledgeassistant'), ENT_QUOTES, 'UTF-8') ?></p>
    <?php if (!empty($suggestions)): ?>
        <div class="ka-starters" aria-label="Suggested questions">
            <?php foreach ($suggestions as $suggestion): ?>
                <button class="ka-starter" type="button" data-question="<?= htmlspecialchars($suggestion['question'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($suggestion['question'], ENT_QUOTES, 'UTF-8') ?></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
