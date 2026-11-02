<?php include __DIR__ . "/partials/_view.php";
$headerActions[] = [
        'label' => 'Back',
        'url' => 'index.php?r=adm/knowledgerepo/show',
        'class' => 'forma-button forma-button-v1',
        'icon' => '<i data-lucide="chevron-left"></i>'
];

if (!empty($permissions['manage_tags'])) {
    $headerActions[] = [
            'label' => 'New Tag',
            'type' => 'button',
            'class' => 'forma-button knr-new-tag',
            'icon' => '<i data-lucide="plus"></i>',
            'attributes' => [
                    'type' => 'button',
                    'data-bs-toggle' => 'modal',
                    'data-bs-target' => '#knrTagModal'
            ]
    ];
}
echo getContentHeader('Tags Management', [['label' => 'Knowledge Repository', 'url' => 'index.php?r=adm/knowledgerepo/show'], ['label' => 'Tags', 'url' => 'index.php?r=adm/knowledgerepo/tags']], 'Manage tags used to categorize and find knowledge items.', $headerActions); ?>
<div class="knr-tags-page">
    <form method="get" action="index.php" class="kr-category-filter knr-tags-filter"><input type="hidden" name="r"
                                                                                            value="adm/knowledgerepo/tags"/><input
                type="hidden" name="per_page" value="<?= (int)$perPage ?>"/><input type="hidden" name="page" value="1"/>
        <div class="kr-category-search"><i data-lucide="search" aria-hidden="true"></i><label class="visually-hidden"
                                                                                               for="filter_text">Search
                tags</label><input id="filter_text" type="text" name="filter_text" class="form-control"
                                   value="<?= $krEscape($filterText) ?>" placeholder="Search tags..."/></div>
        <span class="knr-tags-filter__spacer" aria-hidden="true"></span>
        <div class="kr-action-group kr-filter-actions">
            <button type="submit" class="forma-button kr-category-filter-button"><i data-lucide="search"></i> Search
            </button>
            <a href="index.php?r=adm/knowledgerepo/tags" class="forma-button forma-button-v1 kr-category-filter-button"><i
                        data-lucide="redo-2"></i> Reset</a></div>
    </form>
    <section class="kr-category-card knr-tags-card">
        <div class="kr-category-table-toolbar"><h3>Tags</h3><?php $selectId = 'kr_tag_per_page';
            $queryParams = ['r' => 'adm/knowledgerepo/tags', 'filter_text' => $filterText];
            include __DIR__ . '/partials/_per_page.php'; ?></div><?php if (!empty($tags)) : ?>
            <div class="kr-category-table-scroll">
            <table class="kr-category-table knr-tags-table">
                <thead>
                <tr>
                    <th>Tag</th>
                    <th>Items</th>
                    <th>Usage</th><?php if (!empty($permissions['manage_tags'])) : ?>
                        <th>Actions</th>
                                  <?php endif; ?></tr>
                </thead>
                <tbody><?php foreach ($tags as $tag) : ?>
                    <tr data-id="<?= (int)$tag['id'] ?>">
                    <td>
                        <div class="knr-tag-cell"><span class="knr-tag-icon"><i data-lucide="tag"
                                                                                aria-hidden="true"></i></span><span><strong><?= $krEscape($tag['name']) ?></strong><small>/<?= $krEscape($tag['slug']) ?></small></span>
                        </div>
                    </td>
                    <td class="knr-tag-count"><?= (int)$tag['usage_count'] ?></td>
                    <td>
                    <div class="knr-tag-usage"><span class="knr-usage-bar" role="progressbar"
                                                     aria-label="<?= $krEscape($tag['name']) ?> usage"
                                                     aria-valuenow="<?= (int)$tag['usage_percent'] ?>" aria-valuemin="0"
                                                     aria-valuemax="100"><span
                                    style="width: <?= (int)$tag['usage_percent'] ?>%"></span></span><span><?= (int)$tag['usage_percent'] ?>%</span>
                    </div></td><?php if (!empty($permissions['manage_tags'])) : ?>
                        <td class="knr-tag-actions">
                        <button type="button" class="kr-category-action knr-tag-edit" data-bs-toggle="modal"
                                data-bs-target="#knrTagModal" data-id="<?= (int)$tag['id'] ?>"
                                data-name="<?= $krEscape($tag['name']) ?>" data-slug="<?= $krEscape($tag['slug']) ?>"
                                title="Edit Tag" aria-label="Edit <?= $krEscape($tag['name']) ?>"><i
                                    data-lucide="pencil"></i></button>
                        <button type="button" class="kr-category-action kr-category-delete knr-tag-delete"
                                data-id="<?= (int)$tag['id'] ?>" data-name="<?= $krEscape($tag['name']) ?>"
                                data-count="<?= (int)$tag['usage_count'] ?>" title="Delete Tag"
                                aria-label="Delete <?= $krEscape($tag['name']) ?>"><i data-lucide="trash-2"></i>
                        </button></td>
                               <?php endif; ?></tr><?php
                       endforeach; ?></tbody>
            </table></div><?php $from = $startIndex + 1;
            $to = min($startIndex + count($tags), $total);
            $itemLabel = 'tags';
            include __DIR__ . '/partials/_pagination.php'; ?><?php
            else : ?>
            <div class="kr-category-empty knr-tags-empty"><i data-lucide="tags"></i><?php if ($hasFilters) :
                ?><h4>No
                tags match your search.</h4><a href="index.php?r=adm/knowledgerepo/tags"
                                               class="forma-button forma-button-v1">Reset Filters</a>
                                                                                     <?php else :
                                                                                            ?><h4>
                No tags have been created yet.</h4><p>Tags help users find related knowledge
                content.</p><?php if (!empty($permissions['manage_tags'])) : ?>
                <button type="button" class="forma-button knr-new-tag" data-bs-toggle="modal"
                        data-bs-target="#knrTagModal"><i data-lucide="plus"></i> New Tag
                </button>
                            <?php endif; ?><?php
                                                                                     endif; ?></div><?php
            endif; ?></section>
    <?php if (!empty($permissions['manage_tags'])) : ?>
        <div class="modal fade kr-category-modal knr-tag-modal" id="knrTagModal" tabindex="-1"
             aria-labelledby="knrTagModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header"><h5 class="modal-title" id="knrTagModalTitle">New Tag</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form class="knr-tag-form" novalidate>
                        <div class="modal-body">
                            <div class="alert alert-danger knr-tag-errors d-none" role="alert"></div>
                            <input type="hidden" name="id" value="0"/>
                            <div class="mb-3"><label for="knr_tag_name" class="form-label">Tag Name <span
                                            aria-hidden="true">*</span></label><input id="knr_tag_name" type="text"
                                                                                      name="name" class="form-control"
                                                                                      maxlength="100"
                                                                                      placeholder="e.g. microsoft"
                                                                                      required/></div>
                            <div><label for="knr_tag_slug" class="form-label">Slug</label><input id="knr_tag_slug"
                                                                                                 type="text" name="slug"
                                                                                                 class="form-control"
                                                                                                 maxlength="100"
                                                                                                 placeholder="microsoft"/><small>Auto-generated
                                    from tag name</small></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="forma-button forma-button-v1" data-bs-dismiss="modal">Cancel
                            </button>
                            <button type="submit" class="forma-button knr-tag-save"><i data-lucide="save"></i> <span>Save Tag</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?></div>
<script>var krConfig = <?= $krJson(['ajaxUrl' => $ajaxUrl, 'authenticRequest' => $authenticRequest, 'lang' => new stdClass()]) ?>;</script>
<script src="<?= $krEscape(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeRepository/assets/knowledgerepo.admin.js?v=<?= (int)@filemtime(dirname(__DIR__, 4) . '/assets/knowledgerepo.admin.js') ?>"></script>
