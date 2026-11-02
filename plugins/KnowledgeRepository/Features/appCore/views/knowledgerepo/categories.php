<?php include __DIR__ . "/partials/_view.php";
$headerActions[] = [
        'label' => 'Back',
        'url' => 'index.php?r=adm/knowledgerepo/show',
        'class' => 'forma-button forma-button-v1',
        'icon' => '<i data-lucide="chevron-left"></i>'
];
if (!empty($permissions['manage_categories'])) {
    $headerActions[] = [
            'label' => 'New Category',
            'type' => 'button',
            'class' => 'forma-button kr-new-category',
            'icon' => '<i data-lucide="plus"></i>',
            'attributes' => [
                    'type' => 'button',
                    'data-bs-toggle' => 'modal',
                    'data-bs-target' => '#krCategoryModal'
            ]
    ];
}
echo getContentHeader('Category Management', [['label' => 'Knowledge Repository', 'url' => 'index.php?r=adm/knowledgerepo/show'], ['label' => 'Categories', 'url' => 'index.php?r=adm/knowledgerepo/categories']], 'Organize knowledge items into categories.', $headerActions); ?>
<div class="kr-category-page">
    <form method="get" action="index.php" class="kr-category-filter"><input type="hidden" name="r"
                                                                            value="adm/knowledgerepo/categories"/><input
                type="hidden" name="per_page" value="<?= (int)$perPage ?>"/><input type="hidden" name="page" value="1"/>
        <div class="kr-category-search"><i data-lucide="search" aria-hidden="true"></i><label class="visually-hidden"
                                                                                               for="filter_text">Search
                categories</label><input id="filter_text" type="text" name="filter_text" class="form-control"
                                         value="<?= $krEscape($filters['search']) ?>"
                                         placeholder="Search categories..."/></div>
        <div class="kr-category-filter-field"><label for="filter_status">Status</label><select id="filter_status"
                                                                                               name="filter_status"
                                                                                               class="form-select"><?php foreach (['' => 'All Status', 'active' => 'Active', 'inactive' => 'Inactive'] as $value => $label) : ?>
                    <option value="<?= $value ?>"<?= $filters['status'] === $value ? ' selected' : '' ?>><?= $label ?></option><?php
                endforeach; ?>
            </select></div>
        <div class="kr-category-filter-field"><label for="filter_parent">Parent Category</label><select
                    id="filter_parent" name="filter_parent"
                    class="form-select"><?php foreach ($parentFilterOptions as $value => $label) : ?>
                    <option value="<?= $krEscape($value) ?>"<?= (string)$filters['parent'] === (string)$value ? ' selected' : '' ?>><?= $krEscape($label) ?></option><?php
                endforeach; ?>
            </select></div>
        <div class="kr-action-group kr-filter-actions">
            <button type="submit" class="forma-button kr-category-filter-button"><i data-lucide="search"></i> Search
            </button>
            <a href="index.php?r=adm/knowledgerepo/categories"
               class="forma-button forma-button-v1 kr-category-filter-button"><i data-lucide="redo-2"></i> Reset</a>
        </div>
    </form>
    <section class="kr-category-card">
        <div class="kr-category-table-toolbar"><h3>Categories</h3><?php $selectId = 'kr_category_per_page';
            $queryParams = ['r' => 'adm/knowledgerepo/categories', 'filter_text' => $filters['search'], 'filter_status' => $filters['status'], 'filter_parent' => $filters['parent']];
            include __DIR__ . '/partials/_per_page.php'; ?></div><?php if (!empty($categories)) : ?>
            <div class="kr-category-table-scroll">
            <table class="kr-category-table">
                <thead>
                <tr>
                    <th>Category</th>
                    <th>Items</th>
                    <th>Status</th>
                    <th>Sort Order</th><?php if (!empty($permissions['manage_categories'])) : ?>
                        <th>Actions</th>
                    <?php endif; ?></tr>
                </thead>
                <tbody><?php foreach ($categories as $category) : ?>
                <tr class="kr-category-row<?= (int)$category['depth'] > 0 ? ' kr-child-category' : '' ?>"
                    data-id="<?= (int)$category['id'] ?>"
                    data-parent-id="<?= $category['parent_id'] === null ? '' : (int)$category['parent_id'] ?>">
                    <td>
                        <div class="kr-category-name kr-category-depth-<?= min((int)$category['depth'], 5) ?>"><?php if (!empty($category['has_children'])) : ?>
                                <button type="button" class="kr-category-caret"
                                        data-category-id="<?= (int)$category['id'] ?>"
                                        aria-label="Collapse <?= $krEscape($category['name']) ?>" aria-expanded="true">
                                    <i data-lucide="chevron-down" aria-hidden="true"></i></button>
                            <?php else :
                                ?><span
                                    class="kr-category-caret-placeholder" aria-hidden="true"></span>
                            <?php endif; ?><i
                                data-lucide="<?= !empty($category['has_children']) ? 'folder-open' : 'folder' ?>" class="kr-category-folder<?= $category['status'] === 'inactive' ? ' is-inactive' : '' ?>"></i><span
                                    class="<?= (int)$category['depth'] === 0 ? 'kr-category-parent-name' : '' ?>"><?= $krEscape($category['name']) ?></span><?php if (!empty($showGlobal) && !empty($category['is_global'])) : ?>
                            <span class="kr-global-badge" title="Global category: available to all tenants, managed by the platform administrator"><i data-lucide="globe"></i> Global</span><?php endif; ?>
                        </div>
                    </td>
                    <td><?= (int)$category['item_count'] ?></td>
                    <td>
                        <span class="kr-category-status kr-category-status--<?= $krEscape($category['status']) ?>"><?= $category['status'] === 'active' ? 'Active' : 'Inactive' ?></span>
                    </td>
                    <td><?= (int)$category['sort_order'] ?></td><?php if (!empty($permissions['manage_categories'])) : ?>
                        <td class="kr-category-actions"><?php if (!empty($category['can_edit'])) : ?>
                            <button type="button" class="kr-category-action kr-cat-edit" data-bs-toggle="modal"
                                    data-bs-target="#krCategoryModal" data-id="<?= (int)$category['id'] ?>"
                                    data-name="<?= $krEscape($category['name']) ?>"
                                    data-slug="<?= $krEscape($category['slug']) ?>"
                                    data-parent="<?= (int)($category['parent_id'] ?? 0) ?>"
                                    data-description="<?= $krEscape($category['description'] ?? '') ?>"
                                    data-status="<?= $krEscape($category['status']) ?>"
                                    data-sort-order="<?= (int)$category['sort_order'] ?>"
                                    data-global="<?= !empty($category['is_global']) ? '1' : '0' ?>" title="Edit Category"
                                    aria-label="Edit <?= $krEscape($category['name']) ?>"><i
                                        data-lucide="pencil"></i>
                            </button>
                            <button type="button" class="kr-category-action kr-cat-move-up"
                                    data-id="<?= (int)$category['id'] ?>" title="Move up"
                                    aria-label="Move <?= $krEscape($category['name']) ?> up"><i
                                        data-lucide="arrow-up"></i>
                            </button>
                            <button type="button" class="kr-category-action kr-cat-move-down"
                                    data-id="<?= (int)$category['id'] ?>" title="Move down"
                                    aria-label="Move <?= $krEscape($category['name']) ?> down"><i
                                        data-lucide="arrow-down"></i></button>
                            <button type="button" class="kr-category-action kr-category-delete kr-cat-delete"
                                    data-id="<?= (int)$category['id'] ?>"
                                    data-name="<?= $krEscape($category['name']) ?>"
                                    title="Delete Category" aria-label="Delete <?= $krEscape($category['name']) ?>"><i
                                        data-lucide="trash-2"></i></button><?php endif; ?>
                        </td>
                    <?php endif; ?></tr><?php
                endforeach; ?>
                </tbody>
            </table></div><?php $from = $startIndex + 1;
            $to = min($startIndex + count($categories), $total);
            $itemLabel = 'categories';
            include __DIR__ . '/partials/_pagination.php'; ?><?php
        else : ?>
            <div class="kr-category-empty"><i data-lucide="folder-open"></i><?php if ($hasFilters) :
                ?><h4>No categories
                match your search.</h4><a href="index.php?r=adm/knowledgerepo/categories"
                                          class="forma-button forma-button-v1">Reset Filters</a>
            <?php else :
                ?><h4>No
                categories have been created yet.</h4><p>Create categories to organize your Knowledge
                Repository.</p><?php if (!empty($permissions['manage_categories'])) : ?>
                <button type="button" class="forma-button kr-new-category" data-bs-toggle="modal"
                        data-bs-target="#krCategoryModal"><i data-lucide="plus"></i> New Category
                </button>
            <?php endif; ?><?php
            endif; ?></div><?php
        endif; ?></section>
    <?php if (!empty($permissions['manage_categories'])) : ?>
        <div class="modal fade kr-category-modal" id="krCategoryModal" tabindex="-1"
             aria-labelledby="krCategoryModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header"><h5 class="modal-title" id="krCategoryModalTitle">New Category</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form class="kr-category-form" novalidate>
                        <div class="modal-body">
                            <div class="alert alert-danger kr-category-errors d-none" role="alert"></div>
                            <input type="hidden" name="id" value="0"/>
                            <div class="mb-3"><label for="kr_category_name" class="form-label">Category Name <span
                                            aria-hidden="true">*</span></label><input id="kr_category_name" type="text"
                                                                                      name="name" class="form-control"
                                                                                      maxlength="255"
                                                                                      placeholder="e.g. Human Resources"
                                                                                      required/></div>
                            <div class="mb-3"><label for="kr_category_slug" class="form-label">Slug</label><input
                                        id="kr_category_slug" type="text" name="slug" class="form-control"
                                        maxlength="255"
                                        placeholder="human-resources"/><small>Auto-generated from category name</small>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6"><label for="kr_category_parent" class="form-label">Parent
                                        Category</label><select id="kr_category_parent" name="parent_id"
                                                                class="form-select"><?php foreach ($modalParentOptions as $value => $label) : ?>
                                            <option
                                            value="<?= $krEscape($value) ?>"><?= $krEscape($label) ?></option><?php
                                        endforeach; ?>
                                    </select></div>
                                <div class="col-md-6"><label class="form-label">Status</label>
                                    <div class="kr-category-status-options"><label><input type="radio" name="status"
                                                                                          value="active" checked/>
                                            Active</label><label><input type="radio" name="status" value="inactive"/>
                                            Inactive</label></div>
                                </div>
                            </div>
                            <div class="mb-3"><label for="kr_category_sort" class="form-label">Sort Order</label><input
                                        id="kr_category_sort" type="number" name="sort_order" class="form-control"
                                        min="0"
                                        step="1" value="0"/></div>
                            <div><label for="kr_category_description" class="form-label">Description</label><textarea
                                        id="kr_category_description" name="description" class="form-control" rows="4"
                                        maxlength="500"
                                        placeholder="Enter a brief description of this category..."></textarea></div><?php if (!empty($canManageGlobal)) : ?>
                            <div class="mt-3"><div class="form-check"><input class="form-check-input" type="checkbox"
                                                                             id="kr_category_global" name="is_global" value="1"/><label
                                            class="form-check-label" for="kr_category_global">Make this category available to all tenants</label></div>
                                <small>Global categories organize Global Knowledge. Only platform administrators can modify them.</small></div><?php endif; ?>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="forma-button forma-button-v1" data-bs-dismiss="modal">Cancel
                            </button>
                            <button type="submit" class="forma-button kr-category-save"><i data-lucide="save"></i>
                                <span>Save Category</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?></div>
<script>var krConfig = <?= $krJson(['ajaxUrl' => $ajaxUrl, 'authenticRequest' => $authenticRequest, 'lang' => new stdClass()]) ?>;</script>
<script src="<?= $krEscape(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeRepository/assets/knowledgerepo.admin.js?v=<?= (int)@filemtime(dirname(__DIR__, 4) . '/assets/knowledgerepo.admin.js') ?>"></script>
