<?php
include __DIR__ . "/partials/_view.php";
$breadcrumbs = [['label' => 'Knowledge Repository', 'url' => $homeUrl]];
foreach (($categoryTrail ?? []) as $trailCategory) {
    $breadcrumbs[] = ['label' => $trailCategory['name'], 'url' => 'index.php?r=lms/knowledgerepo/category&id=' . (int)$trailCategory['id']];
}
$breadcrumbs[] = ['label' => $item['title'], 'url' => 'index.php?r=lms/knowledgerepo/view&id=' . (int)$item['id']];
$headerActions[] = ['label' => 'Back to Knowledge Repository', 'url' => $homeUrl, 'class' => 'forma-button forma-button-v1', 'icon' => '<i data-lucide="chevron-left"></i>'];
echo getContentHeader($item['title'], $breadcrumbs, 'Knowledge article', $headerActions);
?>
<div class="kr-user-page kr-user-detail">
    <div class="kr-user-detail-layout">
        <?php $og_main_tag = use1GovBranding() ? 'div' : 'main'; /* 1Gov: the layout already provides the main landmark */ ?><<?php echo $og_main_tag; ?> class="kr-preview-main"><?php include _plugins_ . '/KnowledgeRepository/Features/appCore/views/knowledgerepo/partials/_knowledge_article.php'; ?></<?php echo $og_main_tag; ?>>
        <aside class="kr-user-sidebar">
            <?php if (!empty($item['related'])) : ?>
                <section class="kr-user-sidebar-card"><h2>Related Knowledge</h2>
                <div class="kr-preview-related-list"><?php foreach (array_slice($item['related'], 0, 6) as $related) : ?>
                        <a class="kr-preview-related-item"
                           href="index.php?r=lms/knowledgerepo/view&amp;id=<?= (int)$related['id'] ?>"><span
                                class="kr-preview-related-icon"><i
                                data-lucide="<?= $krEscape($typeIcons[$related['type']] ?? 'file') ?>"></i></span><span><strong><?= $krEscape($related['title']) ?></strong><small><?= $krEscape($typeLabels[$related['type']] ?? $related['type']) ?></small></span><i
                                data-lucide="chevron-right"></i></a>
                                                     <?php endforeach; ?></div></section><?php
            endif; ?>
            <?php if (!empty($categoryTrail)) : ?>
                <section class="kr-user-sidebar-card"><h2>Category</h2>
                <nav class="kr-user-category-trail"
                     aria-label="Knowledge category"><?php $last = count($categoryTrail) - 1;
                        foreach ($categoryTrail as $index => $trailCategory) :
                            ?><a
                        href="index.php?r=lms/knowledgerepo/category&amp;id=<?= (int)$trailCategory['id'] ?>"><?= $krEscape($trailCategory['name']) ?></a><?php if ($index !== $last) : ?>
                            <i data-lucide="chevron-right" aria-hidden="true"></i>
                                                                            <?php endif; ?><?php
                        endforeach; ?>
                </nav></section>
            <?php endif; ?>
            <?php if (!empty($item['tags'])) : ?>
                <section class="kr-user-sidebar-card"><h2>Tags</h2>
                <div class="kr-preview-sidebar-tags"><?php foreach ($item['tags'] as $tag) :
                    ?><a class="kr-preview-tag"
                                                                                                 href="<?= $krEscape($tagUrl . (int)$tag['id']) ?>"><?= $krEscape($tag['name']) ?></a><?php
                                                     endforeach; ?>
                </div></section>
            <?php endif; ?>
                    </aside>
    </div>
</div>
<?php include _plugins_ . '/KnowledgeRepository/Features/appCore/views/knowledgerepo/partials/_article_interactions.php'; ?>
