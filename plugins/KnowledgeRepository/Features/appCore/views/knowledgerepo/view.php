<?php
include __DIR__ . "/partials/_view.php";
$headerActions = [];
$canEdit = !isset($canEdit) || $canEdit;
if (!empty($permissions['mod']) && $canEdit) {
    $headerActions[] = ['label' => 'Back to Edit', 'url' => 'index.php?r=adm/knowledgerepo/edit&id=' . (int)$item['id'], 'class' => 'forma-button forma-button-v1', 'icon' => '<i data-lucide="chevron-left"></i>'];
}
if (!empty($permissions['publish']) && $canEdit && $item['status'] !== 'published') {
    $headerActions[] = ['label' => 'Publish', 'type' => 'button', 'class' => 'forma-button kr-publish', 'icon' => '<i data-lucide="check"></i>', 'attributes' => ['type' => 'button', 'data-id' => (int)$item['id']]];
}
if (!empty($permissions['publish']) && $canEdit && $item['status'] === 'published') {
    $headerActions[] = ['label' => 'Archive', 'type' => 'button', 'class' => 'forma-button forma-button-v1 kr-archive', 'icon' => '<i data-lucide="archive"></i>', 'attributes' => ['type' => 'button', 'data-id' => (int)$item['id']]];
}
echo getContentHeader('Preview Knowledge Item', [['label' => 'Knowledge Repository', 'url' => 'index.php?r=adm/knowledgerepo/show'], ['label' => 'Preview Knowledge Item', 'url' => 'index.php?r=adm/knowledgerepo/view&id=' . (int)$item['id']]], 'This is how this knowledge item will appear to users.', $headerActions);
$typeLabels = ['product' => 'Product', 'policy' => 'Policy', 'sop' => 'SOP', 'faq' => 'FAQ', 'general' => 'General'];
$typeIcons = ['product' => 'boxes', 'policy' => 'file-text', 'sop' => 'clipboard-list', 'faq' => 'circle-help', 'general' => 'file'];
$isAdminPreview = true;
?>
<?php if (!$canEdit) : ?>
<div class="kr-managed-notice" role="note"><i data-lucide="globe"></i><span>This is Global Knowledge, managed by the platform administrator. You can read and reference it, but not change it.</span></div>
<?php endif; ?>
<div class="kr-preview-layout">
    <main class="kr-preview-main"><?php include __DIR__ . '/partials/_knowledge_article.php'; ?></main>
    <aside class="kr-preview-sidebar">
        <section class="kr-preview-info-card"><h2>Item Information</h2>
            <div class="kr-preview-info-row">
                <span>Type</span><strong><?= $krEscape($typeLabels[$item['type']] ?? $item['type']) ?></strong></div>
            <div class="kr-preview-info-row">
                <span>Category</span><strong><?= $krEscape($item['category_name'] ?: '—') ?></strong>
            </div><?php $displayStatus = !empty($item['is_expired']) ? 'expired' : $item['status']; ?>
            <div class="kr-preview-info-row"><span>Status</span><strong><span
                            class="kr-preview-status kr-preview-status--<?= $krEscape($displayStatus) ?>"><?= $krEscape(ucfirst($displayStatus)) ?></span></strong>
            </div>
<?php if (!empty($item['is_global'])) : ?>
            <div class="kr-preview-info-row">
                <span>Availability</span><strong><span class="kr-global-badge"><i data-lucide="globe"></i> Global</span></strong>
            </div><?php endif; ?>
            <div class="kr-preview-info-row">
                <span>Featured</span><strong><?= !empty($item['is_featured']) ? '<i data-lucide="star" class="kr-preview-featured"></i> Yes' : 'No' ?></strong>
            </div>
            <div class="kr-preview-info-row">
                <span>Expiry Date</span><strong><?= $krEscape(!empty($item['expiry_date']) ? $krDate($item['expiry_date']) : '—') ?></strong>
            </div>
        </section>
        <section class="kr-preview-info-card"><h2>Tags</h2><?php if (!empty($item['tags'])) : ?>
                <div class="kr-preview-sidebar-tags"><?php foreach ($item['tags'] as $tag) :
                    ?><span
                        class="kr-preview-tag"><?= $krEscape($tag['name']) ?></span><?php
                                                     endforeach; ?>
                </div>
                                                           <?php else :
                                                                ?><p class="kr-preview-empty">No tags</p><?php
                                                           endif; ?></section>
        <section class="kr-preview-info-card"><h2>Related Knowledge</h2><?php if (!empty($item['related'])) : ?>
                <div class="kr-preview-related-list"><?php foreach (array_slice($item['related'], 0, 5) as $related) : ?>
                    <a class="kr-preview-related-item"
                       href="index.php?r=adm/knowledgerepo/view&amp;id=<?= (int)$related['id'] ?>"><span
                            class="kr-preview-related-icon"><i
                                data-lucide="<?= $krEscape($typeIcons[$related['type']] ?? 'file') ?>"></i></span><span><strong><?= $krEscape($related['title']) ?></strong><small><?= $krEscape($typeLabels[$related['type']] ?? $related['type']) ?></small></span><i
                            data-lucide="chevron-right"></i></a>
                                                     <?php endforeach; ?></div><?php
                                                                        else :
                                                                            ?><p
                    class="kr-preview-empty">No related knowledge</p>
                                                                        <?php endif; ?></section>
        <section class="kr-preview-info-card"><h2>Statistics</h2>
            <div class="kr-preview-stat-row"><span>Views</span><strong><?= (int)($analytics['views'] ?? 0) ?></strong>
            </div>
            <div class="kr-preview-stat-row">
                <span>Downloads</span><strong><?= (int)($analytics['downloads'] ?? 0) ?></strong></div>
            <div class="kr-preview-stat-row">
                <span>Last viewed</span><strong><?= $krEscape(!empty($analytics['last_viewed']) ? $krDate($analytics['last_viewed']) : 'Never') ?></strong>
            </div>
        </section>
    </aside>
</div>
<?php include __DIR__ . '/partials/_article_interactions.php'; ?>
<script>var krConfig = <?= $krJson(['ajaxUrl' => $ajaxUrl, 'authenticRequest' => $authenticRequest, 'lang' => ['confirmDeleteItem' => 'Are you sure you want to delete this?', 'deleteAction' => 'Delete', 'cancelAction' => 'Cancel']]) ?>;</script>
<script src="<?= $krEscape(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeRepository/assets/knowledgerepo.admin.js"></script>
