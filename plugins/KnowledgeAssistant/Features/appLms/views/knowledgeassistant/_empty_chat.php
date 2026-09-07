<div class="ka-empty">
    <span class="ka-empty-icon" aria-hidden="true"><i class="fas fa-robot"></i></span>
    <h2>How can I help you today?</h2>
    <p>Ask about guides, policies, procedures, products, FAQs, and other information in the Knowledge Repository.</p>
    <?php if (!empty($suggestions)): ?>
        <div class="ka-starters" aria-label="Suggested questions">
            <?php foreach ($suggestions as $suggestion): ?>
                <button class="ka-starter" type="button" data-question="<?= htmlspecialchars($suggestion['question'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($suggestion['question'], ENT_QUOTES, 'UTF-8') ?></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
