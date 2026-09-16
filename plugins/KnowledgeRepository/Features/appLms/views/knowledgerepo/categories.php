<?php include __DIR__ . "/partials/_view.php";
echo getContentHeader('All Categories', [['label' => 'Knowledge Repository', 'url' => 'index.php?r=lms/knowledgerepo/show'], ['label' => 'All Categories', 'url' => 'index.php?r=lms/knowledgerepo/categories']], 'Browse all knowledge categories.', []); ?>
<div class="kr-user-page kr-user-categories">
    <form method="get" action="index.php" class="kr-user-category-search"><input type="hidden" name="r"
                                                                                 value="lms/knowledgerepo/categories"/><input
                type="hidden" name="page" value="1"/><input type="hidden" name="per_page" value="<?= (int)$perPage ?>"/><i
                data-lucide="search" aria-hidden="true"></i><label class="visually-hidden" for="kr_category_search">Search
            categories</label><input id="kr_category_search" name="q" value="<?= $krEscape($term) ?>" type="search"
                                     class="form-control" placeholder="Search categories..." autocomplete="off"/>
        <button type="submit" class="visually-hidden">Search categories</button>
    </form>
    <?php if (!empty($categories)) : ?>
        <div class="kr-user-category-toolbar"><h2>Categories</h2>
        <form method="get" action="index.php" class="knr-per-page"><input type="hidden" name="r"
                                                                          value="lms/knowledgerepo/categories"/><?php if ($term !== '') : ?>
                <input type="hidden" name="q" value="<?= $krEscape($term) ?>" /><?php
                                                                                                                endif; ?><input type="hidden"
                                                                                                      name="page"
                                                                                                      value="1"/><label
                    for="kr_category_per_page">Items per page</label><select id="kr_category_per_page" name="per_page"
                                                                             class="form-select js-knr-per-page"><?php foreach ($perPageOptions as $option) : ?>
                    <option value="<?= (int)$option ?>"<?= (int)$perPage === (int)$option ? ' selected' : '' ?>><?= (int)$option ?></option><?php
                                                                                                                 endforeach; ?>
            </select></form></div>
        <div class="kr-user-category-index"><?php foreach ($categories as $category) : ?>
            <div class="kr-user-category-node" data-id="<?= (int)$category['id'] ?>"
                 data-parent-id="<?= $category['parent_id'] === null ? '' : (int)$category['parent_id'] ?>"
                 data-depth="<?= (int)$category['depth'] ?>">
            <div class="kr-user-category-flat-row"
                 style="--kr-category-depth: <?= min((int)$category['depth'], 8) ?>"><?php if (!empty($category['has_children'])) : ?>
                    <button type="button" class="kr-user-category-toggle kr-user-category-toggle-button"
                            aria-expanded="true" aria-label="Collapse <?= $krEscape($category['name']) ?>"><i
                                data-lucide="chevron-down" aria-hidden="true"></i></button>
                                             <?php else :
                                                    ?><span
                        class="kr-user-category-toggle" aria-hidden="true"></span>
                                             <?php endif; ?><a
                        href="index.php?r=lms/knowledgerepo/category&amp;id=<?= (int)$category['id'] ?>"><i
                                data-lucide="<?= !empty($category['has_children']) ? 'folder-open' : 'folder' ?>"></i> <?= $krEscape($category['name']) ?>
                </a><strong><?= (int)$category['count'] ?></strong></div></div><?php
                                            endforeach; ?>
        </div><?php $from = $startIndex + 1;
        $to = min($startIndex + count($categories), $total);
        $itemLabel = 'categories';
        include __DIR__ . '/partials/_pagination.php'; ?>
    <?php elseif ($term !== '') : ?>
        <div class="kr-user-empty"><i data-lucide="search"></i>
            <h3>No categories found</h3>
            <p>Try another search term.</p><a class="forma-button forma-button-v1"
                                              href="index.php?r=lms/knowledgerepo/categories">Clear Search</a>
        </div>
    <?php else : ?>
        <div class="kr-user-empty"><i data-lucide="folder-open"></i>
            <h3>No categories available</h3>
            <p>Knowledge categories will appear here when published content is available.</p></div>
    <?php endif; ?></div>
<script>(function () {
        document.addEventListener('click', function (event) {
            var toggle = event.target.closest('.kr-user-category-toggle-button');
            if (!toggle) {
                return;
            }
            var node = toggle.closest('.kr-user-category-node');
            var depth = parseInt(node.getAttribute('data-depth'), 10) || 0;
            var collapse = toggle.getAttribute('aria-expanded') === 'true';
            var sibling = node.nextElementSibling;
            while (sibling) {
                var siblingDepth = parseInt(sibling.getAttribute('data-depth'), 10) || 0;
                if (siblingDepth <= depth) {
                    break;
                }
                sibling.hidden = collapse;
                sibling = sibling.nextElementSibling;
            }
            toggle.setAttribute('aria-expanded', collapse ? 'false' : 'true');
            toggle.setAttribute('aria-label', (collapse ? 'Expand ' : 'Collapse ') + node.querySelector('a').textContent.trim());
                    toggle.querySelector('[data-lucide]').setAttribute('data-lucide', collapse ? 'chevron-right' : 'chevron-down');
                    lucide.createIcons({root: toggle});
        });
    }());</script>
