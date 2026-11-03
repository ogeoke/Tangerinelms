<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 */

/**
 * Admin controller of the Knowledge Repository module.
 *
 * Route: index.php?r=adm/knowledgerepo/<task>
 * AJAX endpoints are reached through ajax.adm_server.php?r=adm/knowledgerepo/<task>.
 */
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
class KnowledgerepoAdmController extends AdmController
{
    /** @var KnowledgerepoAdm */
    protected $model;

    /** @var Services_JSON */
    protected $json;

    /** @var array */
    protected $permissions;

    /** @var \Plugin\KnowledgeRepository\KnowledgeAttachmentManager */
    protected $attachmentManager;

    /** @var \Plugin\KnowledgeRepository\KnowledgeService */
    protected $service;

    public function init()
    {
        \Plugin\KnowledgeRepository\Plugin::bootstrap();
        if (!\Plugin\KnowledgeRepository\Plugin::isAvailable()) {
            http_response_code(404);
            exit('Knowledge Repository is not available on this instance.');
        }
        parent::init();

        $this->model = new KnowledgerepoAdm();

        require_once _base_ . '/lib/lib.json.php';

        $this->json = new Services_JSON();
        $this->attachmentManager = new \Plugin\KnowledgeRepository\KnowledgeAttachmentManager();
        $this->service = \Plugin\KnowledgeRepository\KnowledgeService::getInstance();

        $this->permissions = [
            'view' => checkPerm('view', true, 'knowledgerepo', 'framework'),
            'add' => checkPerm('add', true, 'knowledgerepo', 'framework'),
            'mod' => checkPerm('mod', true, 'knowledgerepo', 'framework'),
            'del' => checkPerm('del', true, 'knowledgerepo', 'framework'),
            'publish' => checkPerm('publish', true, 'knowledgerepo', 'framework'),
            'manage_categories' => checkPerm('manage_categories', true, 'knowledgerepo', 'framework'),
            'manage_tags' => checkPerm('manage_tags', true, 'knowledgerepo', 'framework'),
        ];
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeRepository/assets/knowledgerepo.css',true,true);
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/select2/select2.min.css', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/select2/select2.full.min.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeRepository/assets/knowledgerepo.pagination.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js', true, true);
    }

    // -------------------------------------------------------------------------
    // Listing + dashboard
    // -------------------------------------------------------------------------

    public function show()
    {
        if (isset($_GET['error'])) {
            \UIFeedback::error(\Lang::t('_OPERATION_FAILURE', 'standard'));
        }
        if (isset($_GET['success'])) {
            \UIFeedback::info(\Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        }
        if (isset($_GET['unanswered_linked'])) {
            \UIFeedback::info($_GET['unanswered_linked'] === 'resolved'
                ? 'Knowledge created successfully. The unanswered question has been marked Resolved.'
                : 'Knowledge created successfully. The unanswered question is now Reviewing and will resolve when this item is published.');
        }

        $allowedPerPage = [10, 25, 50, 100];
        $requestedPerPage = (int)\Tangerine365\lib\Get::req('per_page', DOTY_INT, (int)\Tangerine365\lib\Get::sett('visuItem', 25));
        $results = in_array($requestedPerPage, $allowedPerPage, true) ? $requestedPerPage : 25;
        $page = max(1, (int)\Tangerine365\lib\Get::req('page', DOTY_INT, 1));
        $startIndex = ($page - 1) * $results;
        $sort = (string)\Tangerine365\lib\Get::req('sort', DOTY_STRING, 'updated_at');
        $dir = (string)\Tangerine365\lib\Get::req('dir', DOTY_STRING, 'desc');

        $filters = [
            'search' => trim((string)\Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '')),
            'type' => (string)\Tangerine365\lib\Get::req('filter_type', DOTY_ALPHANUM, ''),
            'status' => (string)\Tangerine365\lib\Get::req('filter_status', DOTY_ALPHANUM, ''),
            'category_id' => (int)\Tangerine365\lib\Get::req('filter_category', DOTY_INT, 0),
            'tag_id' => (int)\Tangerine365\lib\Get::req('filter_tag', DOTY_INT, 0),
            'featured' => \Tangerine365\lib\Get::req('filter_featured', DOTY_ALPHANUM, ''),
            'scope' => '',
        ];
        $scopeOptions = $this->scopeOptions();
        if ($scopeOptions) {
            $requestedScope = (string)\Tangerine365\lib\Get::req('filter_scope', DOTY_ALPHANUM, (string)array_key_first($scopeOptions));
            $filters['scope'] = array_key_exists($requestedScope, $scopeOptions) ? $requestedScope : (string)array_key_first($scopeOptions);
        }

        $list = $this->model->listItems($filters, $startIndex, $results, $sort, $dir);
        $rows = $list['rows'];
        $total = (int)$list['total'];
        if ($startIndex >= $total && $total > 0) {
            $page = 1;
            $startIndex = 0;
            $list = $this->model->listItems($filters, 0, $results, $sort, $dir);
            $rows = $list['rows'];
        }

        // Batch-load tags for the page of items (avoids N+1)
        $itemIds = array_column($rows, 'id');
        $tagsMap = $this->model->getTagsForItems($itemIds);
        foreach ($rows as &$row) {
            $row['tags'] = $tagsMap[(int)$row['id']] ?? [];
            $row['published_at_display'] = !empty($row['published_at'])
                ? \Format::date($row['published_at'], 'date')
                : '';
            $row['updated_at_display'] = !empty($row['updated_at'])
                ? \Format::date($row['updated_at'], 'date')
                : '';
        }
        unset($row);

        $queryBase = 'index.php?r=adm/knowledgerepo/show'
            . '&filter_text=' . urlencode($filters['search'])
            . '&filter_type=' . urlencode($filters['type'])
            . '&filter_status=' . urlencode($filters['status'])
            . '&filter_category=' . (int)$filters['category_id']
            . '&filter_tag=' . (int)$filters['tag_id']
            . '&filter_featured=' . urlencode((string)$filters['featured'])
            . '&filter_scope=' . urlencode($filters['scope'])
            . '&sort=' . urlencode($sort) . '&dir=' . urlencode($dir)
            . '&per_page=' . $results;

        $tagsOptions = [0 => 'All tags'];
        foreach ($this->model->listTags() as $tag) {
            $tagsOptions[$tag['id']] = $tag['name'];
        }

        $rawStats = $this->model->getStats($filters['scope']);
        $stats = [
            'total_items' => (int)$rawStats['total'],
            'published' => (int)($rawStats['by_status']['published'] ?? 0),
            'draft' => (int)($rawStats['by_status']['draft'] ?? 0),
            'expired' => (int)$rawStats['expired'],
            'views_30d' => (int)$rawStats['views_30d'],
            'global_available' => (int)$rawStats['global_available'],
        ];

        $pagination = $this->buildPagination($page, $results, $total, $queryBase);
        $this->render('show', [
            'permissions' => $this->permissions,
            'stats' => $stats,
            'items' => $rows,
            'total' => $total,
            'startIndex' => $startIndex,
            'results' => $results,
            'perPage' => $results,
            'perPageOptions' => $allowedPerPage,
            'sort' => $sort,
            'dir' => $dir,
            'filters' => $filters,
            'hasFilters' => $filters['search'] !== ''
                || $filters['type'] !== ''
                || $filters['status'] !== ''
                || $filters['category_id'] > 0
                || $filters['tag_id'] > 0
                || $filters['featured'] !== ''
                || ($scopeOptions && $filters['scope'] !== (string)array_key_first($scopeOptions)),
            'typeOptions' => $this->typeOptions(true),
            'statusOptions' => $this->statusOptions(true),
            'categoryOptions' => $this->categoryOptionsWithAll(),
            'featuredOptions' => [
                '' => 'All',
                '1' => Lang::t('_YES', 'standard'),
                '0' => Lang::t('_NO', 'standard'),
            ],
            'tagOptions' => $tagsOptions,
            'scopeOptions' => $scopeOptions,
            'isTenantViewer' => \Plugin\KnowledgeRepository\KnowledgeTenantScope::tenantId() !== null,
            'mostViewed' => $this->model->getMostViewed(5),
            'mostDownloaded' => $this->model->getMostDownloaded(5),
            'pagination' => $pagination,
            'queryBase' => $queryBase,
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'authenticRequest' => Util::getSignature(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Create / edit
    // -------------------------------------------------------------------------

    public function create($prefill = null, $errors = [])
    {
        if (!$this->permissions['add']) {
            UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
            Util::jump_to('index.php?r=adm/knowledgerepo/show');
        }

        $origin = $this->knowledgeAssistantOriginContext();
        $item = is_array($prefill)
            ? array_merge($this->emptyItem(), $prefill, ['id' => 0])
            : $this->emptyItem();
        if ($origin && !is_array($prefill)) {
            $item['title'] = mb_substr($origin['question'], 0, 255);
        }

        $this->renderKnowledgeForm('create', $item, (array)$errors, $origin);
    }

    public function edit($prefill = null, $errors = [])
    {
        if (!$this->permissions['mod']) {
            UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
            Util::jump_to('index.php?r=adm/knowledgerepo/show');
        }
        if (isset($_GET['unanswered_linked'])) {
            UIFeedback::info($_GET['unanswered_linked'] === 'resolved'
                ? 'Knowledge created successfully. The unanswered question has been marked Resolved.'
                : 'Knowledge created successfully. The unanswered question is now Reviewing and will resolve when this item is published.');
        }

        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        if ($id <= 0) {
            Util::jump_to('index.php?r=adm/knowledgerepo/create');
        }

        $item = $this->model->getItemDetail($id);
        if ($item === null) {
            UIFeedback::error('Knowledge item not found');
            Util::jump_to('index.php?r=adm/knowledgerepo/show&error=1');
        }
        if (empty($item['can_edit'])) {
            // global knowledge seen by a tenant: read-only preview
            Util::jump_to('index.php?r=adm/knowledgerepo/view&id=' . $id);
        }
        if (is_array($prefill)) {
            $item = array_merge($item, $prefill, ['id' => $id]);
        }

        $this->renderKnowledgeForm('edit', $item, (array)$errors);
    }

    private function renderKnowledgeForm(string $mode, array $item, array $errors, ?array $origin = null): void
    {
        $id = $mode === 'edit' ? (int)$item['id'] : 0;
        $attachmentsGrouped = $id > 0
            ? $this->model->getAttachmentsGroupedByContent($id)
            : ['item' => [], 'content' => []];
        $blocks = [];
        foreach (($item['contents'] ?? []) as $block) {
            $blockId = (int)$block['id'];
            $blocks[] = $this->renderBlockPartial($block, $attachmentsGrouped['content'][$blockId] ?? []);
        }

        $owner = $id > 0
            ? \Plugin\KnowledgeRepository\KnowledgeTenantScope::ownerOf($item)
            : \Plugin\KnowledgeRepository\KnowledgeTenantScope::newOwner(false);
        $owner['is_global'] = false; // a global item may move back to any platform category; the save validates it

        $this->render($mode, [
            'permissions' => $this->permissions,
            'mode' => $mode,
            'item' => $item,
            'errors' => $errors,
            'typeOptions' => $this->typeOptions(false),
            'statusOptions' => $this->statusOptions(false),
            'categoryOptions' => ['' => 'No category'] + $this->model->getCategoryOptions($owner),
            'canManageGlobal' => \Plugin\KnowledgeRepository\KnowledgeTenantScope::canManageGlobal() && $owner['tenant_id'] === null,
            'availableTags' => $this->model->listTags(),
            'relatedOptions' => $this->model->getRelatedItemsForSelect($id),
            'krRelatedItems' => $this->buildRelatedItemsJson($item['related'] ?? []),
            'tagsString' => implode(', ', array_column($item['tags'] ?? [], 'name')),
            'blocksHtml' => $blocks,
            'itemAttachments' => $attachmentsGrouped['item'],
            'authenticRequest' => Util::getSignature(),
            'unansweredOrigin' => $origin,
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'formUrl' => $mode === 'edit'
                ? 'index.php?r=adm/knowledgerepo/save'
                : 'index.php?r=adm/knowledgerepo/savecreate',
            'backUrl' => 'index.php?r=adm/knowledgerepo/show',
            'downloadUrl' => 'index.php?r=adm/knowledgerepo/downloadattachment&id=',
            'jsLang' => [
                'confirmDeleteItem' => 'Are you sure you want to delete this knowledge item? This operation cannot be undone.',
                'confirmDeleteBlock' => 'Are you sure you want to delete this content block?',
                'deleteAction' => Lang::t('_DEL', 'standard'),
                'cancelAction' => Lang::t('_CANCEL', 'standard'),
                'saveError' => 'Unable to save this content block.',
                'uploadError' => 'Upload failed or file type not allowed',
                'noBlocks' => 'No content blocks have been added yet.',
            ],
        ]);
    }

    public function savecreate()
    {
        if (!$this->permissions['add']) {
            return;
        }

        $this->persistKnowledge(0, 'create');
    }

    public function save()
    {
        if (!$this->permissions['mod']) {
            return;
        }

        $id = (int)\Tangerine365\lib\Get::pReq('id', DOTY_INT, 0);
        if ($id <= 0 || $this->model->getItemDetail($id) === null) {
            UIFeedback::error('Knowledge item not found');
            Util::jump_to('index.php?r=adm/knowledgerepo/show&error=1');
        }

        $this->persistKnowledge($id, 'edit');
    }

    private function persistKnowledge(int $id, string $mode): void
    {

        if (\Tangerine365\lib\Get::req('undo', DOTY_MIXED, false) !== false) {
            Util::jump_to('index.php?r=adm/knowledgerepo/show');
        }

        $requestedStatus = (string)\Tangerine365\lib\Get::pReq('status', DOTY_ALPHANUM, 'draft');
        if (!$this->permissions['publish'] && $requestedStatus !== 'draft') {
            $existingItem = $id > 0 ? $this->model->getItemDetail($id) : null;
            $requestedStatus = $existingItem['status'] ?? 'draft';
        }

        $data = [
            'id' => $id,
            'title' => (string)\Tangerine365\lib\Get::pReq('title', DOTY_STRING, ''),
            'slug' => (string)\Tangerine365\lib\Get::pReq('slug', DOTY_STRING, ''),
            'type' => (string)\Tangerine365\lib\Get::pReq('type', DOTY_ALPHANUM, 'general'),
            'summary' => (string)\Tangerine365\lib\Get::pReq('summary', DOTY_STRING, ''),
            'status' => $requestedStatus,
            'category_id' => (int)\Tangerine365\lib\Get::pReq('category_id', DOTY_INT, 0),
            'featured' => (bool)\Tangerine365\lib\Get::pReq('featured', DOTY_MIXED, false),
            'expiry_date' => (string)\Tangerine365\lib\Get::pReq('expiry_date', DOTY_STRING, ''),
            'user_id' => (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
            // only sent by the base Super Admin's form; anyone else posting it is refused by the service
            'is_global' => array_key_exists('is_global', $_POST) ? (int)$_POST['is_global'] === 1 : null,
        ];

        $origin = $mode === 'create' ? $this->knowledgeAssistantOriginContext() : null;

        $result = $this->model->saveItem($data);

        if (!$result['ok']) {
            foreach ($result['errors'] as $errorKey) {
                UIFeedback::error($errorKey);
            }

            if ($mode === 'create') {
                $this->create($data, $result['errors']);
            } else {
                $this->edit($data, $result['errors']);
            }

            return;
        }

        $itemId = (int)$result['id'];

        $this->auditKnowledge(
            $mode === 'create' ? 'Knowledge Item Creation' : 'Knowledge Item Edit',
            $mode === 'create' ? 'Knowledge item created' : 'Knowledge item updated',
            $mode === 'create' ? 'knowledge_item.created' : 'knowledge_item.updated',
            'knowledge_item', 'Knowledge Item', $itemId, $data['title'],
            ['Status' => (string)$requestedStatus, 'Type' => (string)$data['type']]
        );

        $tagsRaw = (string)\Tangerine365\lib\Get::pReq('tags', DOTY_STRING, '');
        $tags = array_values(array_unique(array_filter(array_map('trim', explode(',', $tagsRaw)), static function ($t) {
            return $t !== '';
        })));
        if (!$this->permissions['manage_tags']) {
            $allowedTags = array_map(static function (array $tag): string {
                return mb_strtolower($tag['name']);
            }, $this->model->listTags());
            $tags = array_values(array_filter($tags, static function (string $tag) use ($allowedTags): bool {
                return in_array(mb_strtolower($tag), $allowedTags, true);
            }));
        }
        $this->model->syncItemTags($itemId, $tags);

        $relatedRaw = (string)\Tangerine365\lib\Get::pReq('related', DOTY_STRING, '');
        $related = array_filter(array_map('intval', explode(',', $relatedRaw)));
        $relationResult = $this->model->syncRelations($itemId, $related);
        foreach ($relationResult['errors'] as $errorKey) {
            UIFeedback::error($errorKey);
        }

        $eventResult = Events::trigger('knowledge.repository.saved', [
            'knowledge_item_id' => $itemId,
            'status' => $requestedStatus,
            'admin_user_id' => $data['user_id'],
            'origin_unanswered_question_id' => $origin ? (int)$origin['id'] : 0,
            'origin_linked' => false,
        ]);
        $linkedQuery = !empty($eventResult['origin_linked'])
            ? '&unanswered_linked=' . ($requestedStatus === 'published' ? 'resolved' : 'reviewing')
            : '';

        if ($this->permissions['mod']) {
            Util::jump_to('index.php?r=adm/knowledgerepo/edit&id=' . $itemId . '&success=1' . $linkedQuery);
        }

        Util::jump_to('index.php?r=adm/knowledgerepo/show&success=1' . $linkedQuery);
    }

    /**
     * Ask optional modules to validate and describe an authoring origin. No
     * listener means ordinary Knowledge Repository creation continues normally.
     */
    private function knowledgeAssistantOriginContext(): ?array
    {
        $id = (int)\Tangerine365\lib\Get::req('unanswered_question_id', DOTY_INT,
            (int)\Tangerine365\lib\Get::req('unanswered_id', DOTY_INT, 0));
        if ($id <= 0) return null;
        $result = Events::trigger('knowledge.repository.create_context', [
            'unanswered_question_id' => $id,
            'admin_user_id' => (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
            'origin' => null,
        ]);
        if (isset($result['origin']) && is_array($result['origin'])) return $result['origin'];
        error_log('Knowledge Repository unanswered-question origin was unavailable or invalid (ID ' . $id . ').');
        return null;
    }

    // -------------------------------------------------------------------------
    // Status transitions
    // -------------------------------------------------------------------------

    public function setstatus()
    {
        if (!$this->permissions['publish']) {
            return $this->jsonOut(['success' => false, 'message' => Lang::t('_OPERATION_FAILURE', 'standard')]);
        }

        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $status = (string)\Tangerine365\lib\Get::req('status', DOTY_ALPHANUM, '');

        $result = $this->model->setStatus($id, $status);

        if (!empty($result['ok'])) {
            $auditItem = $this->model->getItemDetail($id);
            $this->auditKnowledge('Knowledge Item Status Change', 'Knowledge item status changed', 'knowledge_item.status_changed', 'knowledge_item', 'Knowledge Item', $id, $auditItem['title'] ?? null, ['New Status' => $status]);
        }

        echo $this->json->encode([
            'success' => (bool)$result['ok'],
            'message' => $result['ok']
                ? 'Status updated successfully'
                : Lang::t('_OPERATION_FAILURE', 'standard'),
        ]);
    }

    // -------------------------------------------------------------------------
    // Delete
    // -------------------------------------------------------------------------

    public function delete()
    {
        if (!$this->permissions['del']) {
            return $this->jsonOut(['success' => false, 'message' => Lang::t('_OPERATION_FAILURE', 'standard')]);
        }

        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);

        $auditItem = $this->model->getItemDetail($id);
        $this->attachmentManager->deleteAllForItem($id);
        $deleted = $this->model->deleteItem($id, (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        if ($deleted) {
            $this->auditKnowledge('Knowledge Item Deletion', 'Knowledge item deleted', 'knowledge_item.deleted', 'knowledge_item', 'Knowledge Item', $id, $auditItem['title'] ?? null);
        }

        echo $this->json->encode([
            'success' => $deleted,
            'message' => $deleted
                ? 'Knowledge item deleted successfully'
                : Lang::t('_OPERATION_FAILURE', 'standard'),
        ]);
    }

    // -------------------------------------------------------------------------
    // Content blocks (AJAX)
    // -------------------------------------------------------------------------

    public function addblock()
    {
        if (!$this->canModify()) {
            return; // canModify() has already sent the JSON failure response
        }

        $itemId = (int)\Tangerine365\lib\Get::req('knowledge_item_id', DOTY_INT, 0);
        $contentType = (string)\Tangerine365\lib\Get::req('content_type', DOTY_ALPHANUM, '');

        $result = $this->model->saveContent([
            'knowledge_item_id' => $itemId,
            'content_type' => $contentType,
            'title' => (string)\Tangerine365\lib\Get::req('title', DOTY_STRING, ''),
        ]);

        if (!$result['ok']) {
            return $this->jsonOut([
                'success' => false,
                'message' => reset($result['errors']) ?: 'Unable to create this content block.',
                'errors' => $result['errors'],
            ]);
        }

        $block = $this->model->getContent($result['id']);

        $this->auditKnowledge('Knowledge Content Block Creation', 'Content block added to a knowledge item', 'knowledge_item.updated', 'knowledge_item', 'Knowledge Item', $itemId, null, ['Block Type' => $contentType]);

        $this->jsonOut([
            'success' => true,
            'html' => $this->renderBlockPartial($block, []),
        ]);
    }

    public function saveblock()
    {
        if (!$this->canModify()) {
            return; // canModify() has already sent the JSON failure response
        }

        try {
        $faqItems = $_POST['faq_items'] ?? [];
        if (!is_array($faqItems)) {
            $faqItems = [];
        }
        $contentId = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $itemId = (int)\Tangerine365\lib\Get::req('knowledge_item_id', DOTY_INT, 0);
        $contentType = (string)\Tangerine365\lib\Get::req('content_type', DOTY_ALPHANUM, 'html');
        $sourceType = $contentType === 'video'
            ? (string)\Tangerine365\lib\Get::req('source_type', DOTY_ALPHANUM, 'external')
            : null;
        $existingAttachments = [];
        $fileAvailable = true;
        $videoAvailable = true;
        $hasNewFile = false;
        if ($contentType === 'file' || $contentType === 'video') {
            $grouped = $this->model->getAttachmentsGroupedByContent($itemId);
            $existingAttachments = $grouped['content'][$contentId] ?? [];
            $hasNewFile = isset($_FILES['file']) && is_array($_FILES['file'])
                && (int)($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($contentType === 'file') {
                $fileAvailable = $hasNewFile || !empty($existingAttachments);
            } elseif ($sourceType === 'upload') {
                $videoAvailable = $hasNewFile || !empty($existingAttachments);
            }
        }

        $newVideoAttachment = null;
        if ($contentType === 'video' && $sourceType === 'upload' && $hasNewFile) {
            $upload = $this->attachmentManager->upload($_FILES['file'], $itemId, $contentId, 'video');
            if (!$upload['ok']) {
                return $this->jsonOut([
                    'success' => false,
                    'message' => 'Please correct the highlighted fields.',
                    'errors' => ['video_file' => implode(' ', $upload['errors'])],
                ], 422);
            }
            $newVideoAttachment = $upload['attachment'];
            $videoAvailable = true;
        }

        try {
            $result = $this->model->saveContent([
                'id' => $contentId,
                'knowledge_item_id' => $itemId,
                'content_type' => $contentType,
                'title' => (string)\Tangerine365\lib\Get::req('title', DOTY_STRING, ''),
                'description' => (string)\Tangerine365\lib\Get::req('description', DOTY_STRING, ''),
                'source_type' => $sourceType,
                'content' => (string)$this->rawPost('content'),
                'faq_items' => $faqItems,
                'file_available' => $fileAvailable,
                'video_available' => $videoAvailable,
            ]);
        } catch (\Throwable $e) {
            // never leave the just-uploaded video behind when its block could not be saved
            if ($newVideoAttachment !== null) {
                $this->attachmentManager->delete((int)$newVideoAttachment['id']);
            }
            throw $e;
        }

        if (!$result['ok'] && $newVideoAttachment !== null) {
            $this->attachmentManager->delete((int)$newVideoAttachment['id']);
        }

        $newFileAttachment = null;
        if ($result['ok'] && $contentType === 'file' && !empty($hasNewFile)) {
            $upload = $this->attachmentManager->upload($_FILES['file'], $itemId, $contentId);
            if (!$upload['ok']) {
                return $this->jsonOut([
                    'success' => false,
                    'message' => 'Please correct the highlighted fields.',
                    'errors' => ['file' => implode(' ', $upload['errors'])],
                ], 422);
            }
            $newFileAttachment = $upload['attachment'];
        }

        // From here the block is saved. Everything below is clean-up, the response and side effects: a failure
        // in any of them is logged but must never turn a persisted save into a reported failure.
        $attachments = [];
        $block = null;
        if ($result['ok']) {
            try {
                $replacement = $newVideoAttachment ?? $newFileAttachment;
                if ($replacement !== null || ($contentType === 'video' && $sourceType === 'external')) {
                    // The replacement is stored and registered first; every other attachment of this block
                    // (re-read now, so a concurrent duplicate save cannot leave extras behind) is then removed.
                    $current = $this->model->getAttachmentsGroupedByContent($itemId);
                    foreach ($current['content'][$contentId] ?? [] as $oldAttachment) {
                        if ($replacement === null || (int)$oldAttachment['id'] !== (int)$replacement['id']) {
                            $this->attachmentManager->delete((int)$oldAttachment['id']);
                        }
                    }
                }
                if ($contentType === 'file' || $contentType === 'video') {
                    $grouped = $this->model->getAttachmentsGroupedByContent($itemId);
                    foreach ($grouped['content'][$contentId] ?? [] as $attachment) {
                        $attachments[] = $this->decorateAttachment($attachment);
                    }
                }
                $block = $this->model->getContent((int)$result['id']);
            } catch (\Throwable $e) {
                $this->logSaveFailure('Knowledge content block saved but its response could not be built.', $e, $itemId, $contentId, $contentType);
            }

            try {
                Events::trigger('knowledge.repository.changed', ['action' => 'update', 'knowledge_item_id' => $itemId]);
                $this->auditKnowledge('Knowledge Content Block Edit', 'Content block of a knowledge item saved', 'knowledge_item.updated', 'knowledge_item', 'Knowledge Item', $itemId, null, ['Block Type' => $contentType, 'Block Id' => (string)$contentId]);
            } catch (\Throwable $e) {
                $this->logSaveFailure('Knowledge content block saved but a follow-up step failed.', $e, $itemId, $contentId, $contentType);
            }
        }

        $this->jsonOut([
            'success' => $result['ok'],
            'message' => $result['ok']
                ? ($contentType === 'file' ? 'File content saved successfully.' : '')
                : 'Please correct the highlighted fields.',
            'errors' => $result['ok'] ? [] : $result['errors'],
            'block' => $result['ok'] ? $block : null,
            'attachments' => $attachments,
            'data' => in_array($contentType, ['file', 'video'], true) ? ['attachment' => $attachments[0] ?? null] : null,
        ], $result['ok'] ? 200 : 422);
        } catch (\Throwable $e) {
            $this->logSaveFailure(
                'Knowledge content block save failed.',
                $e,
                (int)\Tangerine365\lib\Get::req('knowledge_item_id', DOTY_INT, 0),
                (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0),
                (string)\Tangerine365\lib\Get::req('content_type', DOTY_ALPHANUM, '')
            );
            $this->jsonOut([
                'success' => false,
                'message' => 'Unable to save this content block. Please try again.',
                'errors' => [],
            ], 500);
        }
    }

    /** Technical detail goes to the application log only; users see a generic message. */
    private function logSaveFailure(string $message, \Throwable $e, int $itemId, int $contentId, string $contentType): void
    {
        error_log('Knowledge Repository: ' . $message . ' ' . $e->getMessage());
        try {
            require_once _base_ . '/lib/logging/ApplicationLogger.php';
            \ApplicationLogger::logError($message, [
                'component' => 'knowledgerepository',
                'operation' => 'save_content_block',
                'knowledge_item_id' => $itemId,
                'content_id' => $contentId,
                'content_type' => $contentType,
                'exception' => $e,
            ]);
        } catch (\Throwable $loggingError) {
            // logging must never break the response
        }
    }

    public function moveblock()
    {
        if (!$this->canModify()) {
            return; // canModify() has already sent the JSON failure response
        }

        $ok = $this->model->moveContent(
            (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0),
            (string)\Tangerine365\lib\Get::req('direction', DOTY_ALPHANUM, 'down') === 'up' ? 'up' : 'down'
        );

        if ($ok) {
            $this->auditKnowledge('Knowledge Content Block Order', 'Content block moved', 'knowledge_item.updated', 'knowledge_content', 'Content Block', (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        }

        $this->jsonOut(['success' => $ok]);
    }

    public function delblock()
    {
        if (!$this->canModify()) {
            return; // canModify() has already sent the JSON failure response
        }

        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);

        // remove attachments bound to this block first
        $block = $this->model->getContent($id);
        if ($block !== null) {
            $grouped = $this->model->getAttachmentsGroupedByContent((int)$block['knowledge_item_id']);
            foreach ($grouped['content'][$id] ?? [] as $attachment) {
                $this->attachmentManager->delete((int)$attachment['id']);
            }
        }

        $deletedBlock = $this->model->deleteContent($id);
        if ($deletedBlock) {
            $this->auditKnowledge('Knowledge Content Block Deletion', 'Content block removed from a knowledge item', 'knowledge_item.updated', 'knowledge_item', 'Knowledge Item', $block['knowledge_item_id'] ?? null, null, ['Block Type' => (string)($block['content_type'] ?? ''), 'Block Id' => (string)$id]);
        }

        $this->jsonOut(['success' => $deletedBlock]);
    }

    /** Parse a pasted FAQ text or an uploaded .txt/.csv file into question/answer pairs for review. */
    public function importfaqpreview()
    {
        if (!$this->canModify()) {
            return;
        }

        $isCsv = false;
        $file = isset($_FILES['file']) && is_array($_FILES['file']) ? $_FILES['file'] : null;
        if ($file !== null && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int)$file['error'] !== UPLOAD_ERR_OK) {
                return $this->jsonOut(['success' => false, 'message' => 'The file could not be uploaded.']);
            }
            if ((int)$file['size'] > 2 * 1024 * 1024) {
                return $this->jsonOut(['success' => false, 'message' => 'File is too large. Maximum size is 2 MB.']);
            }
            $extension = strtolower((string)pathinfo((string)$file['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['txt', 'csv'], true)) {
                return $this->jsonOut(['success' => false, 'message' => 'Only .txt and .csv files are supported.']);
            }
            $isCsv = $extension === 'csv';
            $text = (string)file_get_contents($file['tmp_name']);
        } else {
            $text = $this->rawPost('text');
        }

        $text = trim($text);
        if ($text === '') {
            return $this->jsonOut(['success' => false, 'message' => 'Please paste some text or choose a file to import.']);
        }

        $result = $isCsv ? $this->service->parseFaqCsv($text) : $this->service->parseFaqText($text);

        if (!$result['items']) {
            return $this->jsonOut(['success' => false, 'message' => 'No valid question and answer pairs were found.']);
        }

        $this->jsonOut([
            'success' => true,
            'items' => $result['items'],
            'skipped' => $result['skipped'],
            'duplicates' => $result['duplicates'],
        ]);
    }

    // -------------------------------------------------------------------------
    // Attachments (AJAX + download)
    // -------------------------------------------------------------------------

    public function uploadattachment()
    {
        if (!$this->canModify()) {
            return; // canModify() has already sent the JSON failure response
        }

        $file = isset($_FILES['file']) && is_array($_FILES['file']) ? $_FILES['file'] : [];

        $result = $this->attachmentManager->upload(
            $file,
            (int)\Tangerine365\lib\Get::req('knowledge_item_id', DOTY_INT, 0),
            (int)\Tangerine365\lib\Get::req('content_id', DOTY_INT, 0)
        );

        if (!$result['ok']) {
            return $this->jsonOut(['success' => false, 'message' => 'Upload failed or file type not allowed']);
        }

        $attachment = $result['attachment'];
        $attachment['download_url'] = 'index.php?r=adm/knowledgerepo/downloadattachment&id=' . (int)$attachment['id'];

        Events::trigger('knowledge.repository.changed', [
            'action' => 'update',
            'knowledge_item_id' => (int)$attachment['knowledge_item_id'],
        ]);

        $this->auditKnowledge('Knowledge Attachment Upload', 'File attached to a knowledge item', 'knowledge_item.updated', 'knowledge_item', 'Knowledge Item', (int)$attachment['knowledge_item_id'], null, ['File' => (string)($file['name'] ?? '')]);

        $this->jsonOut(['success' => true, 'attachment' => $attachment]);
    }

    public function delattachment()
    {
        if (!$this->canModify()) {
            return; // canModify() has already sent the JSON failure response
        }

        $attachmentId = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $attachment = $this->model->getAttachment($attachmentId);
        $deleted = $this->attachmentManager->delete($attachmentId);
        if ($deleted && $attachment) {
            Events::trigger('knowledge.repository.changed', ['action' => 'update', 'knowledge_item_id' => (int)$attachment['knowledge_item_id']]);
            $this->auditKnowledge('Knowledge Attachment Deletion', 'Attachment removed from a knowledge item', 'knowledge_item.updated', 'knowledge_item', 'Knowledge Item', (int)$attachment['knowledge_item_id'], null, ['Attachment Id' => (string)$attachmentId]);
        }
        $this->jsonOut(['success' => $deleted]);
    }

    public function downloadattachment()
    {
        $attachment = $this->model->getAttachment((int)\Tangerine365\lib\Get::gReq('id', DOTY_INT, 0));

        if ($attachment === null || $this->model->getItemDetail((int)$attachment['knowledge_item_id']) === null) {
            UIFeedback::error('Attachment not found');
            Util::jump_to('index.php?r=adm/knowledgerepo/show&error=1');
        }

        $this->model->incrementDownloadCount((int)$attachment['id']);
        if (strpos((string)$attachment['mime_type'], 'video/') === 0) {
            $this->attachmentManager->streamVideo($attachment);
        }
        $this->attachmentManager->streamDownload($attachment);
    }

    // -------------------------------------------------------------------------
    // Categories management
    // -------------------------------------------------------------------------

    public function categories()
    {
        $filters = [
            'search' => trim((string)\Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '')),
            'status' => (string)\Tangerine365\lib\Get::req('filter_status', DOTY_ALPHANUM, ''),
            'parent' => (string)\Tangerine365\lib\Get::req('filter_parent', DOTY_MIXED, 'all'),
        ];
        $allowedPerPage = [10, 25, 50, 100];
        $requestedPerPage = (int)\Tangerine365\lib\Get::req('per_page', DOTY_INT, 25);
        $results = in_array($requestedPerPage, $allowedPerPage, true) ? $requestedPerPage : 25;
        $page = max(1, (int)\Tangerine365\lib\Get::req('page', DOTY_INT, 1));

        $counts = [];
        foreach ($this->model->getCategoriesWithCounts(false) as $catRow) {
            $counts[$catRow['id']] = $catRow['count'];
        }

        $allCategories = $this->model->getCategoryTree();
        $categories = array_values(array_filter($allCategories, static function (array $category) use ($filters): bool {
            if ($filters['search'] !== '') {
                $haystack = $category['name'] . ' ' . $category['description'] . ' ' . $category['slug'];
                if (stripos($haystack, $filters['search']) === false) {
                    return false;
                }
            }
            if ($filters['status'] !== '' && $category['status'] !== $filters['status']) {
                return false;
            }
            if ($filters['parent'] === 'none' && $category['parent_id'] !== null) {
                return false;
            }
            if (ctype_digit($filters['parent']) && (int)$category['parent_id'] !== (int)$filters['parent']) {
                return false;
            }

            return true;
        }));

        foreach ($categories as &$category) {
            $category['item_count'] = (int)($counts[$category['id']] ?? 0);
        }
        unset($category);

        $total = count($categories);
        $startIndex = ($page - 1) * $results;
        if ($startIndex >= $total && $total > 0) {
            $page = 1;
            $startIndex = 0;
        }
        $categories = array_slice($categories, $startIndex, $results);

        // A toggle is useful only when at least one child is present in the
        // rendered hierarchy. Build this map once from the current page so
        // filters and pagination never produce an empty expand control.
        $visibleChildParents = [];
        foreach ($categories as $category) {
            if ($category['parent_id'] !== null) {
                $visibleChildParents[(int)$category['parent_id']] = true;
            }
        }
        foreach ($categories as &$category) {
            $category['has_children'] = isset($visibleChildParents[(int)$category['id']]);
        }
        unset($category);

        $queryBase = 'index.php?r=adm/knowledgerepo/categories'
            . '&filter_text=' . urlencode($filters['search'])
            . '&filter_status=' . urlencode($filters['status'])
            . '&filter_parent=' . urlencode($filters['parent'])
            . '&per_page=' . $results;
        $pagination = $this->buildPagination($page, $results, $total, $queryBase);

        $parentFilterOptions = ['all' => 'All', 'none' => 'No Parent Category'];
        $modalParentOptions = ['' => 'No parent category'];
        foreach ($allCategories as $category) {
            $label = str_repeat('— ', (int)$category['depth']) . $category['name'];
            $parentFilterOptions[(string)$category['id']] = $label;
            if (!empty($category['can_edit'])) {
                $modalParentOptions[(string)$category['id']] = $label . (!empty($category['is_global']) ? ' (Global)' : '');
            }
        }

        $this->render('categories', [
            'permissions' => $this->permissions,
            'categories' => $categories,
            'filters' => $filters,
            'hasFilters' => $filters['search'] !== '' || $filters['status'] !== '' || $filters['parent'] !== 'all',
            'parentFilterOptions' => $parentFilterOptions,
            'modalParentOptions' => $modalParentOptions,
            'canManageGlobal' => \Plugin\KnowledgeRepository\KnowledgeTenantScope::canManageGlobal(),
            'showGlobal' => \Plugin\KnowledgeRepository\KnowledgeTenantScope::isCloud(),
            'total' => $total,
            'startIndex' => $startIndex,
            'perPage' => $results,
            'perPageOptions' => $allowedPerPage,
            'pagination' => $pagination,
            'authenticRequest' => Util::getSignature(),
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'saveUrl' => 'index.php?r=adm/knowledgerepo/savecategory',
            'backUrl' => 'index.php?r=adm/knowledgerepo/show',
        ]);
    }

    public function savecategory()
    {
        if (!$this->permissions['manage_categories']) {
            Util::jump_to('index.php?r=adm/knowledgerepo/categories&error=1');
        }

        $result = $this->model->saveCategory([
            'id' => (int)\Tangerine365\lib\Get::pReq('id', DOTY_INT, 0),
            'name' => (string)\Tangerine365\lib\Get::pReq('name', DOTY_STRING, ''),
            'slug' => (string)\Tangerine365\lib\Get::pReq('slug', DOTY_STRING, ''),
            'parent_id' => (int)\Tangerine365\lib\Get::pReq('parent_id', DOTY_INT, 0),
            'description' => (string)\Tangerine365\lib\Get::pReq('description', DOTY_STRING, ''),
            'status' => (string)\Tangerine365\lib\Get::pReq('status', DOTY_ALPHANUM, 'active'),
            'sort_order' => (int)\Tangerine365\lib\Get::pReq('sort_order', DOTY_INT, 0),
            'is_global' => array_key_exists('is_global', $_POST) ? (int)$_POST['is_global'] === 1 : null,
        ]);

        if (!empty($result['ok'])) {
            $auditCategoryId = (int)\Tangerine365\lib\Get::pReq('id', DOTY_INT, 0);
            $this->auditKnowledge($auditCategoryId > 0 ? 'Knowledge Category Edit' : 'Knowledge Category Creation', $auditCategoryId > 0 ? 'Knowledge category updated' : 'Knowledge category created', $auditCategoryId > 0 ? 'knowledge_category.updated' : 'knowledge_category.created', 'knowledge_category', 'Knowledge Category', $auditCategoryId ?: ($result['id'] ?? null), (string)\Tangerine365\lib\Get::pReq('name', DOTY_STRING, ''), ['Status' => (string)\Tangerine365\lib\Get::pReq('status', DOTY_ALPHANUM, 'active')]);
        }

        foreach ($result['errors'] as $errorKey) {
            UIFeedback::error($errorKey);
        }

        Util::jump_to('index.php?r=adm/knowledgerepo/categories' . ($result['ok'] ? '&success=1' : '&error=1'));
    }

    public function savecategoryajax()
    {
        if (!$this->permissions['manage_categories']) {
            return $this->jsonOut(['success' => false, 'errors' => ['You do not have permission to manage categories.']]);
        }

        $result = $this->model->saveCategory([
            'id' => (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0),
            'name' => (string)\Tangerine365\lib\Get::req('name', DOTY_STRING, ''),
            'slug' => (string)\Tangerine365\lib\Get::req('slug', DOTY_STRING, ''),
            'parent_id' => (int)\Tangerine365\lib\Get::req('parent_id', DOTY_INT, 0),
            'description' => (string)\Tangerine365\lib\Get::req('description', DOTY_STRING, ''),
            'status' => (string)\Tangerine365\lib\Get::req('status', DOTY_ALPHANUM, 'active'),
            'sort_order' => (int)\Tangerine365\lib\Get::req('sort_order', DOTY_INT, 0),
            'is_global' => array_key_exists('is_global', $_POST) ? (int)$_POST['is_global'] === 1 : null,
        ]);

        if (!empty($result['ok'])) {
            $auditCategoryId = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
            $this->auditKnowledge($auditCategoryId > 0 ? 'Knowledge Category Edit' : 'Knowledge Category Creation', $auditCategoryId > 0 ? 'Knowledge category updated' : 'Knowledge category created', $auditCategoryId > 0 ? 'knowledge_category.updated' : 'knowledge_category.created', 'knowledge_category', 'Knowledge Category', $auditCategoryId ?: ($result['id'] ?? null), (string)\Tangerine365\lib\Get::req('name', DOTY_STRING, ''), ['Status' => (string)\Tangerine365\lib\Get::req('status', DOTY_ALPHANUM, 'active')]);
        }

        $this->jsonOut(['success' => (bool)$result['ok'], 'errors' => $result['errors']]);
    }

    public function delcategory()
    {
        if (!$this->permissions['manage_categories']) {
            return $this->jsonOut(['success' => false]);
        }

        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $dependencies = $this->model->getCategoryDependencies($id);
        if ($dependencies['items'] > 0) {
            return $this->jsonOut(['success' => false, 'message' => 'This category cannot be deleted because it contains knowledge items.']);
        }
        if ($dependencies['children'] > 0) {
            return $this->jsonOut(['success' => false, 'message' => 'Move or delete its subcategories first.']);
        }

        $categoryDeleted = $this->model->deleteCategory($id);
        if ($categoryDeleted) {
            $this->auditKnowledge('Knowledge Category Deletion', 'Knowledge category deleted', 'knowledge_category.deleted', 'knowledge_category', 'Knowledge Category', $id);
        }

        $this->jsonOut(['success' => $categoryDeleted, 'message' => 'Category deleted.']);
    }

    public function movecategory()
    {
        if (!$this->permissions['manage_categories']) {
            return $this->jsonOut(['success' => false]);
        }

        $ok = $this->model->moveCategory(
            (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0),
            (string)\Tangerine365\lib\Get::req('direction', DOTY_ALPHANUM, 'down') === 'up' ? 'up' : 'down'
        );

        if ($ok) {
            $this->auditKnowledge('Knowledge Category Order', 'Knowledge category moved', 'knowledge_category.updated', 'knowledge_category', 'Knowledge Category', (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        }

        $this->jsonOut(['success' => $ok]);
    }

    // -------------------------------------------------------------------------
    // Tags management
    // -------------------------------------------------------------------------

    public function tags()
    {
        $filterText = trim((string)\Tangerine365\lib\Get::req('filter_text', DOTY_STRING, ''));
        $allowedPerPage = [10, 25, 50, 100];
        $requestedPerPage = (int)\Tangerine365\lib\Get::req('per_page', DOTY_INT, 25);
        $perPage = in_array($requestedPerPage, $allowedPerPage, true) ? $requestedPerPage : 25;
        $page = max(1, (int)\Tangerine365\lib\Get::req('page', DOTY_INT, 1));
        $allTags = $this->model->listTags($filterText);
        $totalKnowledgeItems = $this->model->countKnowledgeItems();
        foreach ($allTags as &$tag) {
            $tag['usage_percent'] = $totalKnowledgeItems > 0
                ? min(100, (int)round(((int)$tag['usage_count'] / $totalKnowledgeItems) * 100))
                : 0;
        }
        unset($tag);
        $total = count($allTags);
        $startIndex = ($page - 1) * $perPage;
        if ($startIndex >= $total && $total > 0) {
            $page = 1;
            $startIndex = 0;
        }
        $queryBase = 'index.php?r=adm/knowledgerepo/tags&filter_text=' . urlencode($filterText) . '&per_page=' . $perPage;

        $this->render('tags', [
            'permissions' => $this->permissions,
            'tags' => array_slice($allTags, $startIndex, $perPage),
            'filterText' => $filterText,
            'hasFilters' => $filterText !== '',
            'total' => $total,
            'startIndex' => $startIndex,
            'perPage' => $perPage,
            'perPageOptions' => $allowedPerPage,
            'pagination' => $this->buildPagination($page, $perPage, $total, $queryBase),
            'authenticRequest' => Util::getSignature(),
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'backUrl' => 'index.php?r=adm/knowledgerepo/show',
        ]);
    }

    private function buildPagination(int $page, int $perPage, int $total, string $queryBase): array
    {
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $totalPages);
        $numbers = [1, $totalPages];
        for ($number = max(1, $page - 1); $number <= min($totalPages, $page + 1); ++$number) {
            $numbers[] = $number;
        }
        $numbers = array_values(array_unique($numbers));
        sort($numbers);
        $items = [];
        $previous = 0;
        foreach ($numbers as $number) {
            if ($previous && $number > $previous + 1) {
                $items[] = ['ellipsis' => true];
            }
            $items[] = ['page' => $number, 'url' => $queryBase . '&page=' . $number, 'active' => $number === $page];
            $previous = $number;
        }

        return [
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'previousUrl' => $page > 1 ? $queryBase . '&page=' . ($page - 1) : '',
            'nextUrl' => $page < $totalPages ? $queryBase . '&page=' . ($page + 1) : '',
            'items' => $items,
        ];
    }

    public function renametag()
    {
        if (!$this->permissions['manage_tags']) {
            return $this->jsonOut(['success' => false]);
        }

        $ok = $this->model->renameTag(
            (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0),
            (string)\Tangerine365\lib\Get::req('name', DOTY_STRING, '')
        );

        if ($ok) {
            $this->auditKnowledge('Knowledge Tag Rename', 'Knowledge tag renamed', 'knowledge_tag.updated', 'knowledge_tag', 'Knowledge Tag', (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), (string)\Tangerine365\lib\Get::req('name', DOTY_STRING, ''));
        }

        $this->jsonOut(['success' => $ok]);
    }

    public function savetagajax()
    {
        if (!$this->permissions['manage_tags']) {
            return $this->jsonOut(['success' => false, 'errors' => ['You do not have permission to manage tags.']]);
        }

        $result = $this->model->saveTag(
            (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0),
            (string)\Tangerine365\lib\Get::req('name', DOTY_STRING, ''),
            (string)\Tangerine365\lib\Get::req('slug', DOTY_STRING, '')
        );
        if (!empty($result['ok'])) {
            $auditTagId = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
            $this->auditKnowledge($auditTagId > 0 ? 'Knowledge Tag Edit' : 'Knowledge Tag Creation', $auditTagId > 0 ? 'Knowledge tag updated' : 'Knowledge tag created', $auditTagId > 0 ? 'knowledge_tag.updated' : 'knowledge_tag.created', 'knowledge_tag', 'Knowledge Tag', $auditTagId ?: ($result['id'] ?? null), (string)\Tangerine365\lib\Get::req('name', DOTY_STRING, ''));
        }
        $this->jsonOut(['success' => (bool)$result['ok'], 'errors' => $result['errors']]);
    }

    public function deltag()
    {
        if (!$this->permissions['manage_tags']) {
            return $this->jsonOut(['success' => false]);
        }

        $ok = $this->model->deleteTag((int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        if ($ok) {
            $this->auditKnowledge('Knowledge Tag Deletion', 'Knowledge tag deleted', 'knowledge_tag.deleted', 'knowledge_tag', 'Knowledge Tag', (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        }
        $this->jsonOut(['success' => $ok, 'message' => $ok ? 'Tag deleted.' : 'The tag could not be deleted.']);
    }

    // -------------------------------------------------------------------------
    // AJAX search: tags
    // -------------------------------------------------------------------------

    public function searchtag()
    {
        $q = trim((string)\Tangerine365\lib\Get::req('q', DOTY_STRING, ''));
        $tags = $this->model->searchTags($q, 15);

        $this->jsonOut(['success' => true, 'tags' => $tags]);
    }

    // -------------------------------------------------------------------------
    // AJAX search: knowledge items (for related selector)
    // -------------------------------------------------------------------------

    public function searchitem()
    {
        $q = trim((string)\Tangerine365\lib\Get::req('q', DOTY_STRING, ''));
        $excludeId = (int)\Tangerine365\lib\Get::req('exclude', DOTY_INT, 0);
        $items = $this->model->searchItems($q, $excludeId, 15);

        $this->jsonOut(['success' => true, 'items' => $items]);
    }

    // -------------------------------------------------------------------------
    // AJAX: reorder content blocks
    // -------------------------------------------------------------------------

    public function reorderblocks()
    {
        if (!$this->canModify()) {
            return; // canModify() has already sent the JSON failure response
        }

        $ids = (array)\Tangerine365\lib\Get::req('ids', DOTY_MIXED, []);
        $ids = array_values(array_map('intval', array_filter($ids)));
        $ok = $this->model->reorderContents($ids);
        if ($ok) {
            $this->auditKnowledge('Knowledge Content Block Order', 'Content blocks reordered', 'knowledge_item.updated', 'knowledge_content', 'Content Block', null, 'Content blocks order', ['Blocks' => count($ids)]);
        }

        $this->jsonOut(['success' => $ok]);
    }

    // -------------------------------------------------------------------------
    // Read-only preview
    // -------------------------------------------------------------------------

    public function view()
    {
        $idOrSlug = \Tangerine365\lib\Get::req('id', DOTY_MIXED, 0);
        $item = ctype_digit((string)$idOrSlug)
            ? $this->model->getItemDetail((int)$idOrSlug)
            : null;

        if ($item === null) {
            UIFeedback::error('Knowledge item not found');
            Util::jump_to('index.php?r=adm/knowledgerepo/show&error=1');
        }

        $attachmentsGrouped = $this->model->getAttachmentsGroupedByContent((int)$item['id']);
        $attachmentsGrouped['item'] = array_map([$this, 'decorateAttachment'], $attachmentsGrouped['item']);
        foreach ($attachmentsGrouped['content'] as &$contentAttachments) {
            $contentAttachments = array_map([$this, 'decorateAttachment'], $contentAttachments);
        }
        unset($contentAttachments);

        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeRepository/assets/knowledgerepo.css');

        $embeds = [];
        foreach ($item['contents'] as $block) {
            if ($block['content_type'] === 'video') {
                $embeds[$block['id']] = \Plugin\KnowledgeRepository\KnowledgeService::getInstance()->videoEmbedUrl((string)$block['content']);
            }
        }

        $this->render('view', [
            'item' => $item,
            'itemAttachments' => $attachmentsGrouped['item'],
            'attachmentsByContent' => $attachmentsGrouped['content'],
            'embeds' => array_filter($embeds),
            'backUrl' => 'index.php?r=adm/knowledgerepo/edit&id=' . (int)$item['id'],
            'downloadUrl' => 'index.php?r=adm/knowledgerepo/downloadattachment&id=',
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'authenticRequest' => Util::getSignature(),
            'permissions' => $this->permissions,
            'canEdit' => !empty($item['can_edit']),
            'analytics' => $this->model->getItemAnalytics((int)$item['id']),
        ]);
    }

    public function viewPath()
    {
        return _plugins_ . '/KnowledgeRepository/Features/appCore/views';
    }

    // -------------------------------------------------------------------------
    // Internals
    // -------------------------------------------------------------------------

    private function renderBlockPartial(array $block, array $attachments): string
    {
        $attachments = array_map([$this, 'decorateAttachment'], $attachments);
        $videoMaxBytes = $this->attachmentManager->getEffectiveVideoMaxSize();
        return (string)$this->render('_block', [
            'block' => $block,
            'attachments' => $attachments,
            'authenticRequest' => Util::getSignature(),
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'downloadUrl' => 'index.php?r=adm/knowledgerepo/downloadattachment&id=',
            'videoMaxBytes' => $videoMaxBytes,
            'videoMaxLabel' => $this->formatBytes($videoMaxBytes),
        ], true);
    }

    private function decorateAttachment(array $attachment): array
    {
        $attachment = $this->service->decorateAttachment($attachment);
        $attachment['download_url'] = 'index.php?r=adm/knowledgerepo/downloadattachment&id=' . (int)$attachment['id'];

        return $attachment;
    }

    private function formatBytes(int $bytes): string
    {
        return $bytes >= 1048576
            ? round($bytes / 1048576, $bytes >= 104857600 ? 0 : 1) . ' MB'
            : round($bytes / 1024, 1) . ' KB';
    }

    private function canModify(): bool
    {
        if (!$this->permissions['mod']) {
            $this->jsonOut(['success' => false, 'message' => 'You do not have permission to change this knowledge item.'], 403);

            return false;
        }

        return true;
    }

    private function typeOptions(bool $withAll): array
    {
        $options = [];
        if ($withAll) {
            $options[''] = 'All types';
        }
        $options += [
            'product' => 'Products',
            'policy' => 'Policies',
            'sop' => 'SOPs',
            'faq' => 'FAQs',
            'general' => 'General',
        ];

        return $options;
    }

    private function statusOptions(bool $withAll): array
    {
        $options = [];
        if ($withAll) {
            $options[''] = 'All statuses';
        }
        $options += [
            'draft' => 'Draft',
            'published' => 'Published',
            'archived' => 'Archived',
            'expired' => 'Expired',
        ];

        return $options;
    }

    private function categoryOptionsWithAll(): array
    {
        return ['' => 'All categories'] + $this->model->getCategoryOptions();
    }

    /**
     * Ownership filter of the listing on a cloud installation, first option = default. The base Super Admin sees
     * the whole platform; a tenant starts on its own knowledge so totals are not inflated by global knowledge.
     */
    private function scopeOptions(): array
    {
        if (!\Plugin\KnowledgeRepository\KnowledgeTenantScope::isCloud() || !\Plugin\KnowledgeRepository\KnowledgeTenantScope::hasColumns()) {
            return [];
        }
        if (\Plugin\KnowledgeRepository\KnowledgeTenantScope::tenantId() !== null) {
            return ['tenant' => "My Organization's Knowledge", 'global' => 'Global Knowledge', 'all' => 'All Accessible Knowledge'];
        }
        if (\Plugin\KnowledgeRepository\KnowledgeTenantScope::isPlatformAdmin()) {
            return ['all' => 'All Knowledge', 'global' => 'Global Knowledge', 'tenant' => 'Tenant Knowledge'];
        }

        return ['all' => 'All Knowledge', 'global' => 'Global Knowledge', 'tenant' => 'Platform Knowledge'];
    }

    private function emptyItem(): array
    {
        return [
            'id' => 0,
            'title' => '',
            'slug' => '',
            'type' => 'product',
            'summary' => '',
            'status' => 'draft',
            'category_id' => null,
            'category_name' => '',
            'is_featured' => 0,
            'is_global' => 0,
            'can_edit' => 1,
            'expiry_date' => null,
            'published_at' => null,
            'created_at' => null,
            'updated_at' => null,
            'tags' => [],
            'tag_ids' => [],
            'contents' => [],
            'related' => [],
            'related_ids' => [],
            'attachments' => [],
        ];
    }

    /**
     * Raw POST value bypassing the global strip_tags filter, needed for
     * rich HTML bodies (sanitized separately by the service).
     */
    private function rawPost(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * Audit event for a Knowledge Repository change (best effort, never alters the flow).
     */
    private function auditKnowledge(string $action, string $summary, string $eventType, string $resourceType, string $resourceLabel, $id, $name = null, array $context = [], string $result = 'success'): void
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $summary,
            'event_type' => $eventType,
            'category' => 'knowledge',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource($resourceType, $id ? (int)$id : null, $name !== null && $name !== '' ? (string)$name : null, ['label' => $resourceLabel]),
            'context' => $context,
            'result' => $result,
        ]);
    }

    private function jsonOut(array $output, int $status = 200): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            if ($status !== 200) {
                http_response_code($status);
            }
        }
        echo $this->json->encode($output);
    }

    /**
     * Build a JSON-safe array of related items for initial JS rendering.
     */
    private function buildRelatedItemsJson(array $related): string
    {
        $items = [];
        foreach ($related as $r) {
            $items[] = [
                'id' => (int)$r['id'],
                'title' => $r['title'] ?? '',
                'type' => $r['type'] ?? '',
                'status' => $r['status'] ?? '',
            ];
        }

        return json_encode($items);
    }
}
