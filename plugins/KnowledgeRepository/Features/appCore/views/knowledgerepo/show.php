<?php
include __DIR__ . "/partials/_view.php";
$headerActions = [];
if (!empty($permissions['manage_categories'])) {
    $headerActions[] = ['label' => 'Categories', 'url' => 'index.php?r=adm/knowledgerepo/categories', 'class' => 'forma-button forma-button-v1 kr-header-secondary-mobile', 'icon' => '<i data-lucide="network"></i>'];
}
if (!empty($permissions['manage_tags'])) {
    $headerActions[] = ['label' => 'Tags', 'url' => 'index.php?r=adm/knowledgerepo/tags', 'class' => 'forma-button forma-button-v1 kr-header-secondary-mobile', 'icon' => '<i data-lucide="tags"></i>'];
}
if (!empty($permissions['add'])) {
    $headerActions[] = ['label' => 'New Knowledge', 'url' => 'index.php?r=adm/knowledgerepo/create', 'class' => 'forma-button kr-action-primary-mobile', 'icon' => '<i data-lucide="plus"></i>'];
}
echo getContentHeader('Knowledge Repository', [['label' => 'Contents'], ['label' => 'Knowledge Repository', 'url' => 'index.php?r=adm/knowledgerepo/show']], "Manage your organization's products, policies, SOPs, FAQs and other knowledge content.", $headerActions);
$typeLabels = ['product' => 'Product', 'policy' => 'Policy', 'sop' => 'SOP', 'faq' => 'FAQ', 'general' => 'General'];
$scopeQuery = !empty($scopeOptions) ? '&filter_scope=' . urlencode($filters['scope']) : '';
$filterControls = [['type', 'Type', $typeOptions], ['category', 'Category', $categoryOptions], ['status', 'Status', $statusOptions], ['featured', 'Featured', $featuredOptions]];
if (!empty($scopeOptions)) {
    array_unshift($filterControls, ['scope', 'Knowledge', $scopeOptions]);
}
?>
<div class="kr-page">
    <div class="kr-stat-grid"><?php foreach ([['', 'total', 'file-text', 'Total Items', 'total_items'], ['&filter_status=published', 'published', 'circle-check', 'Published', 'published'], ['&filter_status=draft', 'draft', 'file', 'Draft', 'draft'], ['&filter_status=expired', 'expired', 'triangle-alert', 'Expired', 'expired']] as $stat) : ?>
            <a href="index.php?r=adm/knowledgerepo/show<?= $stat[0] . $krEscape($scopeQuery) ?>" class="kr-stat-card kr-stat--<?= $stat[1] ?>">
            <span class="kr-stat-icon"><i data-lucide="<?= $stat[2] ?>"></i></span><span><span
                        class="kr-stat-label"><?= $stat[3] ?></span><strong
                        class="kr-stat-value"><?= (int)$stats[$stat[4]] ?></strong><?php if ($stat[1] === 'total' && !empty($isTenantViewer) && ($filters['scope'] ?? '') === 'tenant' && $stats['global_available'] > 0) : ?><small
                        class="kr-stat-note">+<?= (int)$stats['global_available'] ?> global available</small><?php endif; ?></span></a><?php
                              endforeach; ?>
        <div class="kr-stat-card kr-stat--views"><span class="kr-stat-icon"><i data-lucide="eye"></i></span><span><span
                        class="kr-stat-label">Views (30 days)</span><strong
                        class="kr-stat-value"><?= (int)$stats['views_30d'] ?></strong></span></div>
    </div>
    <form method="get" action="index.php" class="kr-filter-bar"><input type="hidden" name="r"
                                                                       value="adm/knowledgerepo/show"/><input
                type="hidden" name="per_page" value="<?= (int)$perPage ?>"/><input type="hidden" name="page" value="1"/>
        <div class="kr-search-field"><i data-lucide="search"></i><label class="visually-hidden"
                                                                         for="filter_text"><?= $krEscape(Lang::t('_SEARCH', 'standard')) ?></label><input
                    type="text" id="filter_text" name="filter_text" class="form-control"
                    value="<?= $krEscape($filters['search']) ?>" placeholder="Search knowledge..."/>
        </div><?php foreach ($filterControls as $filter) :
            $key = $filter[0] === 'category' ? 'category_id' : $filter[0]; ?>
            <div class="kr-filter-field"><label for="filter_<?= $filter[0] ?>"><?= $filter[1] ?></label><select
                    id="filter_<?= $filter[0] ?>" name="filter_<?= $filter[0] ?>"
                    class="form-select"><?php foreach ($filter[2] as $value => $label) : ?>
                    <option value="<?= $krEscape($value) ?>"<?= (string)$filters[$key] === (string)$value ? ' selected' : '' ?>><?= $krEscape($label) ?></option><?php
                                        endforeach; ?>
            </select></div>
              <?php endforeach; ?>
        <div class="kr-action-group kr-filter-actions">
            <button type="submit" class="forma-button kr-filter-button"><i
                        data-lucide="search"></i> <?= $krEscape(Lang::t('_SEARCH', 'standard')) ?></button>
            <a href="index.php?r=adm/knowledgerepo/show" class="forma-button forma-button-v1 kr-filter-button"><i
                        data-lucide="redo-2"></i> <?= $krEscape(Lang::t('_RESET', 'standard')) ?></a></div>
    </form>
    <section class="kr-items-card">
        <header class="kr-items-header">
            <div><h3>Knowledge Items</h3>
                <p>Manage products, policies, SOPs, FAQs and other knowledge content.</p>
            </div><?php $selectId = 'kr_results';
            $queryParams = ['r' => 'adm/knowledgerepo/show', 'filter_text' => $filters['search'], 'filter_type' => $filters['type'], 'filter_status' => $filters['status'], 'filter_category' => $filters['category_id'], 'filter_tag' => $filters['tag_id'], 'filter_featured' => $filters['featured'], 'filter_scope' => $filters['scope'], 'sort' => $sort, 'dir' => $dir];
            include __DIR__ . '/partials/_per_page.php'; ?></header>
        <?php if (!empty($items)) : ?>
            <div class="kr-table-frame">
            <div class="kr-table-scroll">
                <table class="kr-table">
                    <thead>
                    <tr>
                        <th>
                            <a href="<?= $krEscape($queryBase . '&sort=title&dir=' . (($dir === 'asc' && $sort === 'title') ? 'desc' : 'asc')) ?>">Title
                                <i data-lucide="arrow-up-down"></i></a></th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Category</th>
                        <th>Tags</th>
                        <th>
                            <a href="<?= $krEscape($queryBase . '&sort=published_at&dir=' . (($dir === 'asc' && $sort === 'published_at') ? 'desc' : 'asc')) ?>">Published
                                <i data-lucide="arrow-up-down"></i></a></th>
                        <th>
                            <a href="<?= $krEscape($queryBase . '&sort=updated_at&dir=' . (($dir === 'asc' && $sort === 'updated_at') ? 'desc' : 'asc')) ?>">Last
                                Modified <i data-lucide="arrow-up-down"></i></a></th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $listItem) : ?>
                        <tr>
                        <td class="kr-col-title"><?php if (!empty($listItem['is_featured'])) :
                            ?><i
                                    data-lucide="star" class="kr-star" title="Featured"></i>
                                                 <?php endif; ?><a
                                    href="index.php?r=adm/knowledgerepo/view&amp;id=<?= (int)$listItem['id'] ?>"><?= $krEscape($listItem['title']) ?></a><?php if (!empty($listItem['is_global'])) : ?>
                            <span class="kr-global-badge" title="Global Knowledge: available to all tenants, managed by the platform administrator"><i data-lucide="globe"></i> Global</span><?php endif; ?>
                        </td>
                        <td>
                            <span class="kr-type-badge kr-type--<?= $krEscape($listItem['type']) ?>"><?= $krEscape($typeLabels[$listItem['type']] ?? $listItem['type']) ?></span>
                        </td>
                        <td><?php $displayStatus = !empty($listItem['is_expired']) ? 'expired' : $listItem['status']; ?>
                            <span class="kr-status-badge kr-status--<?= $krEscape($displayStatus) ?>"><?= $krEscape(ucfirst($displayStatus)) ?></span>
                        </td>
                        <td><?= !empty($listItem['category_name']) ? $krEscape($listItem['category_name']) : '&mdash;' ?></td>
                        <td class="kr-tags-cell"><?php if (!empty($listItem['tags'])) :
                            ?><?php foreach (array_slice($listItem['tags'], 0, 2) as $tag) : ?>
                                <span class="kr-tag-chip"><?= $krEscape($tag['name']) ?></span><?php
                            endforeach; ?><?php if (count($listItem['tags']) > 2) : ?>
                                <span class="kr-tag-chip kr-tag-more">
                                +<?= count($listItem['tags']) - 2 ?></span><?php
                            endif; ?><?php
                                                 else :
                                                        ?>&mdash;<?php
                                                 endif; ?>
                        </td>
                        <td><?= $listItem['published_at_display'] ? $krEscape($listItem['published_at_display']) : '&mdash;' ?></td>
                        <td><?= $listItem['updated_at_display'] ? $krEscape($listItem['updated_at_display']) : '&mdash;' ?></td>
                        <td class="kr-actions-cell">
                            <div class="knr-action-dropdown">
                                <button class="kr-action-btn" type="button" aria-haspopup="menu" aria-expanded="false"
                                        aria-label="Actions"><i data-lucide="ellipsis-vertical"></i></button>
                                <ul class="kr-action-menu-source" hidden>
                                    <li><a class="dropdown-item"
                                           href="index.php?r=adm/knowledgerepo/view&amp;id=<?= (int)$listItem['id'] ?>"><i
                                                    data-lucide="eye"></i> View</a>
                                    </li><?php $rowEditable = !empty($listItem['can_edit']); if (!empty($permissions['mod']) && $rowEditable) : ?>
                                        <li><a class="dropdown-item"
                                               href="index.php?r=adm/knowledgerepo/edit&amp;id=<?= (int)$listItem['id'] ?>"><i
                                                    data-lucide="pencil"></i> <?= $krEscape(Lang::t('_MOD', 'standard')) ?>
                                        </a>
                                        </li>
                                         <?php endif; ?><?php if (!empty($permissions['publish']) && $rowEditable && $listItem['status'] !== 'published') : ?>
                                        <li>
                                        <button type="button" class="dropdown-item kr-publish"
                                                data-id="<?= (int)$listItem['id'] ?>"><i data-lucide="check"></i>
                                            Publish
                                        </button>
                                        </li>
                                         <?php endif; ?><?php if (!empty($permissions['publish']) && $rowEditable && $listItem['status'] !== 'archived') : ?>
                                        <li>
                                        <button type="button" class="dropdown-item kr-archive"
                                                data-id="<?= (int)$listItem['id'] ?>"><i data-lucide="archive"></i>
                                            Archive
                                        </button></li>
                                         <?php endif; ?><?php if (!empty($permissions['del']) && $rowEditable) : ?>
                                        <li>
                                            <hr class="dropdown-divider"/>
                                        </li>
                                        <li>
                                        <button type="button" class="dropdown-item text-danger kr-delete"
                                                data-id="<?= (int)$listItem['id'] ?>"><i
                                                    data-lucide="trash-2"></i> <?= $krEscape(Lang::t('_DEL', 'standard')) ?>
                                        </button></li>
                                         <?php endif; ?></ul>
                            </div>
                        </td></tr>
                    <?php endforeach; ?></tbody>
                </table>
            </div></div><?php $from = $startIndex + 1;
            $to = min($startIndex + count($items), $total);
            $itemLabel = 'knowledge items';
            include __DIR__ . '/partials/_pagination.php'; ?>
        <?php else : ?>
            <div class="kr-empty-state"><?php if ($hasFilters) :
                ?><i data-lucide="search"></i><p>Try adjusting your
                filters or create new knowledge.</p><a href="index.php?r=adm/knowledgerepo/show"
                                                       class="forma-button forma-button-v1"><i
                        data-lucide="redo-2"></i> Reset Filters</a>
                                        <?php else :
                                            ?><i data-lucide="book-open"></i><p>
                No knowledge items have been created yet.</p><?php if (!empty($permissions['add'])) :
                    ?><a
                    href="index.php?r=adm/knowledgerepo/create" class="forma-button"><i data-lucide="plus"></i> New
                Knowledge</a>
                                                             <?php endif; ?><?php
                                        endif; ?></div><?php
        endif; ?></section>
</div>
<script>var krConfig = <?= $krJson(['ajaxUrl' => $ajaxUrl, 'authenticRequest' => $authenticRequest, 'lang' => ['confirmDeleteItem' => 'Are you sure you want to delete this?', 'deleteAction' => 'Delete', 'cancelAction' => 'Cancel']]) ?>;</script>
<script src="<?= $krEscape(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeRepository/assets/knowledgerepo.admin.js?v=<?= (int)@filemtime(dirname(__DIR__, 4) . '/assets/knowledgerepo.admin.js') ?>"></script>
