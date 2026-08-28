<?php
include __DIR__ . "/partials/_view.php";
$category = $category ?? null;
$currentCategory = $category;
$tag = $tag ?? null;
$breadcrumbs = [['label' => 'Knowledge Repository', 'url' => 'index.php?r=lms/knowledgerepo/show']];
if (!empty($categoryTrail)) {
    foreach ($categoryTrail as $crumb) {
        $breadcrumbs[] = ['label' => $crumb['name'], 'url' => 'index.php?r=lms/knowledgerepo/category&id=' . (int)$crumb['id']];
    }
} else {
    $breadcrumbs[] = ['label' => $breadcrumbLabel, 'url' => '#'];
}
echo getContentHeader($title, $breadcrumbs, $category['description'] ?? 'Browse published knowledge available to you.', []);
$resetUrl = $category ? 'index.php?r=lms/knowledgerepo/category&id=' . (int)$category['id'] : ($tag ? 'index.php?r=lms/knowledgerepo/tag&id=' . (int)$tag['id'] : 'index.php?r=lms/knowledgerepo/search');
?>
<div class="kr-user-page kr-user-browse"><?php if ($category) : ?>
        <section class="kr-user-section kr-user-subcategories">
        <div class="kr-user-section-heading">
            <div><span>Explore</span>
                <h2>Subcategories</h2></div>
        </div><?php if (!empty($subcategories)) : ?>
            <div class="kr-user-category-grid"><?php foreach ($subcategories as $subcategory) :
                $category = $subcategory;
                $showDescription = true;
                include __DIR__ . '/category-card.php';
                                               endforeach;
                                               $category = $currentCategory; ?></div><?php
              else : ?>
            <div class="kr-user-inline-empty"><i
                        class="fas fa-folder-open"></i><span><strong>No subcategories</strong><small>This category does not contain subcategories.</small></span>
            </div>
              <?php endif; ?></section><?php
                                         endif; ?>
    <div class="kr-user-browse-layout<?= $tag ? ' kr-user-browse-layout--tag' : '' ?>">
        <section class="kr-user-results-panel">
            <form method="get" action="index.php"
                  class="kr-user-filter-form kr-user-filter-form--results <?= $category ? 'kr-user-filter-form--category' : ($tag ? 'kr-user-filter-form--tag' : 'kr-user-filter-form--search') ?>"><?php if ($category) : ?>
                    <input type="hidden" name="r" value="lms/knowledgerepo/category"/><input type="hidden" name="id"
                                                                                             value="<?= (int)$category['id'] ?>" /><?php
                                                                          elseif ($tag) : ?>
                    <input type="hidden" name="r" value="lms/knowledgerepo/tag"/><input type="hidden" name="id"
                                                                                        value="<?= (int)$tag['id'] ?>" /><?php
                                                                          else : ?>
                    <input type="hidden" name="r" value="lms/knowledgerepo/search"/>
                                                                          <?php endif; ?>
                <div class="kr-user-filter-search"><label for="kr_results_q">Search</label><input id="kr_results_q"
                                                                                                  class="form-control"
                                                                                                  type="search" name="q"
                                                                                                  value="<?= $krEscape($term) ?>"
                                                                                                  placeholder="Search knowledge..."/>
                </div>
                <?php if (!$category) : ?>
                    <div><label for="kr_results_type">Type</label><select id="kr_results_type" class="form-select"
                                                                          name="type">
                        <option value="">All types</option><?php foreach ($types as $key => $label) : ?>
                            <option value="<?= $krEscape($key) ?>"<?= $selectedType === $key ? ' selected' : '' ?>><?= $krEscape($label) ?></option><?php
                                                           endforeach; ?>
                    </select></div>
                    <div><label for="kr_results_category">Category</label><select id="kr_results_category"
                                                                                  class="form-select" name="category">
                        <option value="">All categories</option><?php foreach ($categories as $option) : ?>
                            <option value="<?= (int)$option['id'] ?>"<?= $categoryId === (int)$option['id'] ? ' selected' : '' ?>><?= str_repeat('— ', (int)($option['depth'] ?? 0)) . $krEscape($option['name']) ?></option><?php
                                                                endforeach; ?>
                    </select></div>
                <?php endif; ?><?php if (!$category && !$tag) : ?>
                    <div><label for="kr_results_tag">Tag</label><select id="kr_results_tag" class="form-select"
                                                                        name="tag">
                        <option value="">All tags</option><?php foreach ($tags as $option) : ?>
                            <option value="<?= (int)$option['id'] ?>"<?= $tagId === (int)$option['id'] ? ' selected' : '' ?>><?= $krEscape($option['name']) ?></option><?php
                                                          endforeach; ?>
                    </select></div>
                <?php endif; ?>
                <div><label for="kr_results_sort">Sort by</label><select id="kr_results_sort" class="form-select"
                                                                         name="sort"><?php foreach (['relevance' => 'Relevance', 'updated' => 'Recently updated', 'newest' => 'Newest published', 'title' => 'Title A–Z', 'popular' => 'Most viewed'] as $value => $label) : ?>
                            <option value="<?= $value ?>"<?= $selectedSort === $value ? ' selected' : '' ?>><?= $label ?></option><?php
                                                                                     endforeach; ?>
                    </select></div>
                <div class="kr-action-group kr-user-filter-actions kr-user-filter-actions--inline">
                    <button type="submit" class="forma-button"><i class="fas fa-search"></i> Search</button>
                    <a href="<?= $krEscape($resetUrl) ?>" class="forma-button forma-button-v1">Reset</a></div>
            </form>
            <div class="kr-user-results-heading">
                <div><h2><?= $term !== '' ? 'Results for “' . $krEscape($term) . '”' : 'Knowledge' ?></h2>
                    <p><?= (int)$results['total'] ?> <?= (int)$results['total'] === 1 ? 'item' : 'items' ?> found</p>
                </div>
                <form method="get" action="index.php" class="knr-per-page"><?php if ($category) :
                    ?><input type="hidden"
                                                                                                          name="r"
                                                                                                          value="lms/knowledgerepo/category"/>
                        <input type="hidden" name="id" value="<?= (int)$category['id'] ?>" /><?php
                                                                           elseif ($tag) : ?>
                        <input type="hidden" name="r" value="lms/knowledgerepo/tag"/><input type="hidden" name="id"
                                                                                            value="<?= (int)$tag['id'] ?>" /><?php
                                                                           else : ?>
                        <input type="hidden" name="r" value="lms/knowledgerepo/search"/><?php if ($tagId > 0) :
                            ?><input
                            type="hidden" name="tag"
                            value="<?= (int)$tagId ?>" /><?php
                                                                                        endif; ?><?php
                                                                           endif; ?><?php if ($selectedType !== '') : ?>
                        <input type="hidden" name="type"
                               value="<?= $krEscape($selectedType) ?>" /><?php
                                                                           endif; ?><?php if ($categoryId > 0) : ?>
                        <input type="hidden" name="category" value="<?= (int)$categoryId ?>" /><?php
                                                                           endif; ?><input
                            type="hidden" name="sort"
                            value="<?= $krEscape($selectedSort) ?>"/><?php if ($term !== '') :
                                ?><input type="hidden"
                                                                                                       name="q"
                                                                                                       value="<?= $krEscape($term) ?>" /><?php
                                   endif; ?>
                    <input type="hidden" name="page" value="1"/><label for="kr_user_per_page">Items per
                        page</label><select id="kr_user_per_page" name="per_page"
                                            class="form-select js-knr-per-page"><?php foreach ($perPageOptions as $option) : ?>
                            <option value="<?= (int)$option ?>"<?= (int)$perPage === (int)$option ? ' selected' : '' ?>><?= (int)$option ?></option><?php
                                                                                endforeach; ?>
                    </select></form>
            </div>
            <?php if (!empty($results['rows'])) : ?>
                <div
                class="kr-user-card-grid kr-user-card-grid--results<?= !empty($isSearchPage) ? ' kr-search-results-grid' : '' ?>"><?php $items = $results['rows'];
                include __DIR__ . '/item-cards.php'; ?></div><?php $from = $startIndex + 1;
                $to = min($startIndex + count($results['rows']), (int)$results['total']);
                $total = (int)$results['total'];
                $itemLabel = 'knowledge items';
                include __DIR__ . '/partials/_pagination.php'; ?><?php
            else : ?>
                <div class="kr-user-empty"><i class="fas fa-search"></i>
                <h3>No knowledge found</h3>
                <p><?= $category ? 'No knowledge has been published in this category yet.' : ($tag ? 'No knowledge currently uses this tag.' : 'Try another keyword or browse by category.') ?></p>
                <a class="forma-button forma-button-v1" href="index.php?r=lms/knowledgerepo/show">Browse Knowledge
                    Repository</a></div>
            <?php endif; ?></section>
        <?php if ($tag && !empty($popularTags)) : ?>
            <aside class="kr-user-tag-sidebar">
            <section class="kr-user-sidebar-card"><h2>Popular Tags</h2>
                <div class="kr-preview-sidebar-tags"><?php foreach ($popularTags as $popularTag) :
                    ?><a
                        class="kr-preview-tag<?= (int)$popularTag['id'] === (int)$tag['id'] ? ' is-active' : '' ?>"
                        href="index.php?r=lms/knowledgerepo/tag&amp;id=<?= (int)$popularTag['id'] ?>"><?= $krEscape($popularTag['name']) ?></a><?php
                                                     endforeach; ?>
                </div>
            </section></aside>
        <?php endif; ?></div>
</div>
