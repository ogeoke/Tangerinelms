<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

/**
 * Admin controller of the Knowledge Repository module.
 *
 * Route: index.php?r=adm/knowledgerepo/<task>
 * AJAX endpoints are reached through ajax.adm_server.php?r=adm/knowledgerepo/<task>.
 */
defined('IN_FORMA') or exit('Direct access is forbidden.');
class KnowledgerepoAdmController extends AdmController
{
    /** @var KnowledgerepoAdm */
    protected $model;

    /** @var Services_JSON */
    protected $json;

    /** @var array */
    protected $permissions;

    /** @var \FormaLms\lib\Knowledge\KnowledgeAttachmentManager */
    protected $attachmentManager;

    public function init()
    {
        parent::init();

        $this->model = new KnowledgerepoAdm();

        require_once _base_ . '/lib/lib.json.php';

        $this->json = new Services_JSON();
        $this->attachmentManager = new \FormaLms\lib\Knowledge\KnowledgeAttachmentManager();

        $this->permissions = [
            'view' => checkPerm('view', true, 'knowledgerepo', 'framework'),
            'add' => checkPerm('add', true, 'knowledgerepo', 'framework'),
            'mod' => checkPerm('mod', true, 'knowledgerepo', 'framework'),
            'del' => checkPerm('del', true, 'knowledgerepo', 'framework'),
            'publish' => checkPerm('publish', true, 'knowledgerepo', 'framework'),
            'manage_categories' => checkPerm('manage_categories', true, 'knowledgerepo', 'framework'),
            'manage_tags' => checkPerm('manage_tags', true, 'knowledgerepo', 'framework'),
        ];
        Util::get_css(FormaLms\lib\Get::rel_path('base') . '/addons/knowledgerepo/knowledgerepo.css',true,true);
        Util::get_js(FormaLms\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js', true, true);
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

        $results = (int)\FormaLms\lib\Get::req('results', DOTY_INT, (int)\FormaLms\lib\Get::sett('visuItem', 25));
        if ($results <= 0) {
            $results = 25;
        }
        $page = max(1, (int)\FormaLms\lib\Get::req('first', DOTY_INT, 1));
        $startIndex = ($page - 1) * $results;
        $sort = (string)\FormaLms\lib\Get::req('sort', DOTY_STRING, 'updated_at');
        $dir = (string)\FormaLms\lib\Get::req('dir', DOTY_STRING, 'desc');

        $filters = [
            'search' => trim((string)\FormaLms\lib\Get::req('filter_text', DOTY_STRING, '')),
            'type' => (string)\FormaLms\lib\Get::req('filter_type', DOTY_ALPHANUM, ''),
            'status' => (string)\FormaLms\lib\Get::req('filter_status', DOTY_ALPHANUM, ''),
            'category_id' => (int)\FormaLms\lib\Get::req('filter_category', DOTY_INT, 0),
            'tag_id' => (int)\FormaLms\lib\Get::req('filter_tag', DOTY_INT, 0),
            'featured' => \FormaLms\lib\Get::req('filter_featured', DOTY_ALPHANUM, ''),
        ];

        $list = $this->model->listItems($filters, $startIndex, $results, $sort, $dir);
        $rows = $list['rows'];
        $total = (int)$list['total'];

        // Batch-load tags for the page of items (avoids N+1)
        $itemIds = array_column($rows, 'id');
        $tagsMap = $this->model->getTagsForItems($itemIds);
        foreach ($rows as &$row) {
            $row['tags'] = $tagsMap[(int)$row['id']] ?? [];
        }
        unset($row);

        $queryBase = 'index.php?r=adm/knowledgerepo/show'
            . '&filter_text=' . urlencode($filters['search'])
            . '&filter_type=' . urlencode($filters['type'])
            . '&filter_status=' . urlencode($filters['status'])
            . '&filter_category=' . (int)$filters['category_id']
            . '&filter_tag=' . (int)$filters['tag_id']
            . '&filter_featured=' . urlencode((string)$filters['featured'])
            . '&sort=' . urlencode($sort) . '&dir=' . urlencode($dir);

        $tagsOptions = [0 => Lang::t('_KNR_ALL', 'knowledgerepo')];
        foreach ($this->model->listTags() as $tag) {
            $tagsOptions[$tag['id']] = $tag['name'];
        }

        $rawStats = $this->model->getStats();
        $stats = [
            'total_items' => (int)$rawStats['total'],
            'published' => (int)($rawStats['by_status']['published'] ?? 0),
            'draft' => (int)($rawStats['by_status']['draft'] ?? 0),
            'expired' => (int)$rawStats['expired'],
            'views_30d' => (int)$rawStats['views_30d'],
        ];

        require_once _base_ . '/lib/lib.navbar.php';
        $navBar = new NavBar('first', $results, $total, 'link');
        $navBar->setLink($queryBase);
        $pagination = $navBar->getNavBar();

        $this->render('show', [
            'permissions' => $this->permissions,
            'stats' => $stats,
            'items' => $rows,
            'total' => $total,
            'startIndex' => $startIndex,
            'results' => $results,
            'sort' => $sort,
            'dir' => $dir,
            'filters' => $filters,
            'typeOptions' => $this->typeOptions(true),
            'statusOptions' => $this->statusOptions(true),
            'categoryOptions' => $this->categoryOptionsWithAll(),
            'featuredOptions' => [
                '' => Lang::t('_KNR_ALL', 'knowledgerepo'),
                '1' => Lang::t('_YES', 'standard'),
                '0' => Lang::t('_NO', 'standard'),
            ],
            'tagOptions' => $tagsOptions,
            'mostViewed' => $this->model->getMostViewed(5),
            'mostDownloaded' => $this->model->getMostDownloaded(5),
            'pagination' => is_string($pagination) ? $pagination : '',
            'queryBase' => $queryBase,
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'authenticRequest' => Util::getSignature(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Create / edit
    // -------------------------------------------------------------------------

    public function edit($prefill = null, $errors = [])
    {
        $id = (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0);
        $item = $id > 0 ? $this->model->getItemDetail($id) : null;

        if ($id > 0 && $item === null) {
            UIFeedback::error(Lang::t('_KNR_ERR_NOT_FOUND', 'knowledgerepo'));
            Util::jump_to('index.php?r=adm/knowledgerepo/show&error=1');
        }

        if (is_array($prefill)) {
            $item = array_merge($item ?? $this->emptyItem(), $prefill);
        }

        $attachmentsGrouped = $id > 0
            ? $this->model->getAttachmentsGroupedByContent($id)
            : ['item' => [], 'content' => []];

        $blocks = [];
        foreach (($item['contents'] ?? []) as $block) {
            $blockId = (int)$block['id'];
            $blocks[] = $this->renderBlockPartial(
                $block,
                $attachmentsGrouped['content'][$blockId] ?? []
            );
        }

        $this->render('edit', [
            'permissions' => $this->permissions,
            'isEdit' => $id > 0,
            'item' => $item ?: $this->emptyItem(),
            'errors' => (array)$errors,
            'typeOptions' => $this->typeOptions(false),
            'statusOptions' => $this->statusOptions(false),
            'categoryOptions' => $this->categoryOptionsWithNone(),
            'relatedOptions' => $this->model->getRelatedItemsForSelect($id),
            'krRelatedItems' => $this->buildRelatedItemsJson($item['related'] ?? []),
            'tagsString' => implode(', ', array_column($item['tags'] ?? [], 'name')),
            'blocksHtml' => $blocks,
            'itemAttachments' => $attachmentsGrouped['item'],
            'authenticRequest' => Util::getSignature(),
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'formUrl' => 'index.php?r=adm/knowledgerepo/save',
            'backUrl' => 'index.php?r=adm/knowledgerepo/show',
            'downloadUrl' => 'index.php?r=adm/knowledgerepo/downloadattachment&id=',
            'jsLang' => [
                'confirmDeleteItem' => Lang::t('_KNR_CONFIRM_DELETE', 'knowledgerepo'),
                'confirmDeleteBlock' => Lang::t('_DEL', 'standard') . '?',
                'uploadError' => Lang::t('_KNR_ERR_UPLOAD', 'knowledgerepo'),
                'noBlocks' => Lang::t('_KNR_NO_BLOCKS', 'knowledgerepo'),
            ],
        ]);
    }

    /**
     * Create/update a knowledge item from POST.
     */
    public function save()
    {
        if (!$this->canModify()) {
            return;
        }

        if (\FormaLms\lib\Get::req('undo', DOTY_MIXED, false) !== false) {
            Util::jump_to('index.php?r=adm/knowledgerepo/show');
        }

        $id = (int)\FormaLms\lib\Get::pReq('id', DOTY_INT, 0);

        $data = [
            'id' => $id,
            'title' => (string)\FormaLms\lib\Get::pReq('title', DOTY_STRING, ''),
            'slug' => (string)\FormaLms\lib\Get::pReq('slug', DOTY_STRING, ''),
            'type' => (string)\FormaLms\lib\Get::pReq('type', DOTY_ALPHANUM, 'general'),
            'summary' => (string)\FormaLms\lib\Get::pReq('summary', DOTY_STRING, ''),
            'status' => (string)\FormaLms\lib\Get::pReq('status', DOTY_ALPHANUM, 'draft'),
            'category_id' => (int)\FormaLms\lib\Get::pReq('category_id', DOTY_INT, 0),
            'featured' => (bool)\FormaLms\lib\Get::pReq('featured', DOTY_MIXED, false),
            'review_date' => (string)\FormaLms\lib\Get::pReq('review_date', DOTY_STRING, ''),
            'expiry_date' => (string)\FormaLms\lib\Get::pReq('expiry_date', DOTY_STRING, ''),
            'user_id' => (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt(),
        ];

        $result = $this->model->saveItem($data);

        if (!$result['ok']) {
            foreach ($result['errors'] as $errorKey) {
                UIFeedback::error(Lang::t($errorKey, 'knowledgerepo'));
            }

            return $this->edit(array_merge($data, ['id' => $id]), $result['errors']);
        }

        $itemId = (int)$result['id'];

        $tagsRaw = (string)\FormaLms\lib\Get::pReq('tags', DOTY_STRING, '');
        $tags = array_values(array_unique(array_filter(array_map('trim', explode(',', $tagsRaw)), static function ($t) {
            return $t !== '';
        })));
        $this->model->syncItemTags($itemId, $tags);

        $relatedRaw = (string)\FormaLms\lib\Get::pReq('related', DOTY_STRING, '');
        $related = array_filter(array_map('intval', explode(',', $relatedRaw)));
        $relationResult = $this->model->syncRelations($itemId, $related);
        foreach ($relationResult['errors'] as $errorKey) {
            UIFeedback::error(Lang::t($errorKey, 'knowledgerepo'));
        }

        if ($id <= 0) {
            // first save: redirect to edit so the block builder becomes available
            Util::jump_to('index.php?r=adm/knowledgerepo/edit&id=' . $itemId . '&success=1');
        }

        Util::jump_to('index.php?r=adm/knowledgerepo/edit&id=' . $itemId . '&success=1');
    }

    // -------------------------------------------------------------------------
    // Status transitions
    // -------------------------------------------------------------------------

    public function setstatus()
    {
        if (!$this->permissions['publish']) {
            return $this->jsonOut(['success' => false, 'message' => Lang::t('_OPERATION_FAILURE', 'standard')]);
        }

        $id = (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0);
        $status = (string)\FormaLms\lib\Get::req('status', DOTY_ALPHANUM, '');

        $result = $this->model->setStatus($id, $status);

        echo $this->json->encode([
            'success' => (bool)$result['ok'],
            'message' => $result['ok']
                ? Lang::t('_KNR_STATUS_UPDATED', 'knowledgerepo')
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

        $id = (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0);

        $this->attachmentManager->deleteAllForItem($id);
        $deleted = $this->model->deleteItem($id);

        echo $this->json->encode([
            'success' => $deleted,
            'message' => $deleted
                ? Lang::t('_KNR_DELETED', 'knowledgerepo')
                : Lang::t('_OPERATION_FAILURE', 'standard'),
        ]);
    }

    // -------------------------------------------------------------------------
    // Content blocks (AJAX)
    // -------------------------------------------------------------------------

    public function addblock()
    {
        if (!$this->canModify()) {
            return $this->jsonOut(['success' => false]);
        }

        $itemId = (int)\FormaLms\lib\Get::req('knowledge_item_id', DOTY_INT, 0);
        $contentType = (string)\FormaLms\lib\Get::req('content_type', DOTY_ALPHANUM, '');

        $result = $this->model->saveContent([
            'knowledge_item_id' => $itemId,
            'content_type' => $contentType,
            'title' => (string)\FormaLms\lib\Get::req('title', DOTY_STRING, ''),
        ]);

        if (!$result['ok']) {
            return $this->jsonOut(['success' => false, 'message' => Lang::t('_OPERATION_FAILURE', 'standard')]);
        }

        $block = $this->model->getContent($result['id']);

        $this->jsonOut([
            'success' => true,
            'html' => $this->renderBlockPartial($block, []),
        ]);
    }

    public function saveblock()
    {
        if (!$this->canModify()) {
            return $this->jsonOut(['success' => false]);
        }

        $result = $this->model->saveContent([
            'id' => (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0),
            'knowledge_item_id' => (int)\FormaLms\lib\Get::req('knowledge_item_id', DOTY_INT, 0),
            'content_type' => (string)\FormaLms\lib\Get::req('content_type', DOTY_ALPHANUM, 'html'),
            'title' => (string)\FormaLms\lib\Get::req('title', DOTY_STRING, ''),
            'content' => (string)$this->rawPost('content'),
            'question' => (string)\FormaLms\lib\Get::req('question', DOTY_STRING, ''),
            'answer' => (string)$this->rawPost('answer'),
        ]);

        $this->jsonOut([
            'success' => $result['ok'],
            'message' => $result['ok'] ? '' : Lang::t('_OPERATION_FAILURE', 'standard'),
        ]);
    }

    public function moveblock()
    {
        if (!$this->canModify()) {
            return $this->jsonOut(['success' => false]);
        }

        $ok = $this->model->moveContent(
            (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0),
            (string)\FormaLms\lib\Get::req('direction', DOTY_ALPHANUM, 'down') === 'up' ? 'up' : 'down'
        );

        $this->jsonOut(['success' => $ok]);
    }

    public function delblock()
    {
        if (!$this->canModify()) {
            return $this->jsonOut(['success' => false]);
        }

        $id = (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0);

        // remove attachments bound to this block first
        $block = $this->model->getContent($id);
        if ($block !== null) {
            $grouped = $this->model->getAttachmentsGroupedByContent((int)$block['knowledge_item_id']);
            foreach ($grouped['content'][$id] ?? [] as $attachment) {
                $this->attachmentManager->delete((int)$attachment['id']);
            }
        }

        $this->jsonOut(['success' => $this->model->deleteContent($id)]);
    }

    // -------------------------------------------------------------------------
    // Attachments (AJAX + download)
    // -------------------------------------------------------------------------

    public function uploadattachment()
    {
        if (!$this->canModify()) {
            return $this->jsonOut(['success' => false]);
        }

        $file = isset($_FILES['file']) && is_array($_FILES['file']) ? $_FILES['file'] : [];

        $result = $this->attachmentManager->upload(
            $file,
            (int)\FormaLms\lib\Get::req('knowledge_item_id', DOTY_INT, 0),
            (int)\FormaLms\lib\Get::req('content_id', DOTY_INT, 0)
        );

        if (!$result['ok']) {
            return $this->jsonOut(['success' => false, 'message' => Lang::t('_KNR_ERR_UPLOAD', 'knowledgerepo')]);
        }

        $attachment = $result['attachment'];
        $attachment['download_url'] = 'index.php?r=adm/knowledgerepo/downloadattachment&id=' . (int)$attachment['id'];

        $this->jsonOut(['success' => true, 'attachment' => $attachment]);
    }

    public function delattachment()
    {
        if (!$this->canModify()) {
            return $this->jsonOut(['success' => false]);
        }

        $this->jsonOut(['success' => $this->attachmentManager->delete((int)\FormaLms\lib\Get::req('id', DOTY_INT, 0))]);
    }

    public function downloadattachment()
    {
        $attachment = $this->model->getAttachment((int)\FormaLms\lib\Get::gReq('id', DOTY_INT, 0));

        if ($attachment === null || $this->model->getItemDetail((int)$attachment['knowledge_item_id']) === null) {
            UIFeedback::error(Lang::t('_KNR_ERR_ATTACHMENT_NOT_FOUND', 'knowledgerepo'));
            Util::jump_to('index.php?r=adm/knowledgerepo/show&error=1');
        }

        $this->model->incrementDownloadCount((int)$attachment['id']);
        $this->attachmentManager->streamDownload($attachment);
    }

    // -------------------------------------------------------------------------
    // Categories management
    // -------------------------------------------------------------------------

    public function categories()
    {
        $counts = [];
        foreach ($this->model->getCategoriesWithCounts(false) as $catRow) {
            $counts[$catRow['id']] = $catRow['count'];
        }

        $this->render('categories', [
            'permissions' => $this->permissions,
            'categories' => $this->model->getCategoryTree(),
            'categoryCounts' => $counts,
            'parentOptions' => $this->categoryOptionsWithNone(),
            'authenticRequest' => Util::getSignature(),
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'saveUrl' => 'index.php?r=adm/knowledgerepo/savecategory',
            'backUrl' => 'index.php?r=adm/knowledgerepo/show',
            'jsLang' => [
                'confirmDelete' => Lang::t('_DEL', 'standard') . '?',
            ],
        ]);
    }

    public function savecategory()
    {
        if (!$this->permissions['manage_categories']) {
            Util::jump_to('index.php?r=adm/knowledgerepo/categories&error=1');
        }

        $result = $this->model->saveCategory([
            'id' => (int)\FormaLms\lib\Get::pReq('id', DOTY_INT, 0),
            'name' => (string)\FormaLms\lib\Get::pReq('name', DOTY_STRING, ''),
            'parent_id' => (int)\FormaLms\lib\Get::pReq('parent_id', DOTY_INT, 0),
            'description' => (string)\FormaLms\lib\Get::pReq('description', DOTY_STRING, ''),
            'status' => (string)\FormaLms\lib\Get::pReq('status', DOTY_ALPHANUM, 'active'),
        ]);

        foreach ($result['errors'] as $errorKey) {
            UIFeedback::error(Lang::t($errorKey, 'knowledgerepo'));
        }

        Util::jump_to('index.php?r=adm/knowledgerepo/categories' . ($result['ok'] ? '&success=1' : '&error=1'));
    }

    public function delcategory()
    {
        if (!$this->permissions['manage_categories']) {
            return $this->jsonOut(['success' => false]);
        }

        $this->jsonOut(['success' => $this->model->deleteCategory((int)\FormaLms\lib\Get::req('id', DOTY_INT, 0))]);
    }

    public function movecategory()
    {
        if (!$this->permissions['manage_categories']) {
            return $this->jsonOut(['success' => false]);
        }

        $ok = $this->model->moveCategory(
            (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0),
            (string)\FormaLms\lib\Get::req('direction', DOTY_ALPHANUM, 'down') === 'up' ? 'up' : 'down'
        );

        $this->jsonOut(['success' => $ok]);
    }

    // -------------------------------------------------------------------------
    // Tags management
    // -------------------------------------------------------------------------

    public function tags()
    {
        $filterText = trim((string)\FormaLms\lib\Get::req('filter_text', DOTY_STRING, ''));

        $this->render('tags', [
            'permissions' => $this->permissions,
            'tags' => $this->model->listTags($filterText),
            'filterText' => $filterText,
            'authenticRequest' => Util::getSignature(),
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'backUrl' => 'index.php?r=adm/knowledgerepo/show',
            'jsLang' => [
                'confirmDelete' => Lang::t('_DEL', 'standard') . '?',
            ],
        ]);
    }

    public function renametag()
    {
        if (!$this->permissions['manage_tags']) {
            return $this->jsonOut(['success' => false]);
        }

        $ok = $this->model->renameTag(
            (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0),
            (string)\FormaLms\lib\Get::req('name', DOTY_STRING, '')
        );

        $this->jsonOut(['success' => $ok]);
    }

    public function deltag()
    {
        if (!$this->permissions['manage_tags']) {
            return $this->jsonOut(['success' => false]);
        }

        $this->jsonOut(['success' => $this->model->deleteTag((int)\FormaLms\lib\Get::req('id', DOTY_INT, 0))]);
    }

    // -------------------------------------------------------------------------
    // AJAX search: tags
    // -------------------------------------------------------------------------

    public function searchtag()
    {
        $q = trim((string)\FormaLms\lib\Get::req('q', DOTY_STRING, ''));
        $tags = $this->model->searchTags($q, 15);

        $this->jsonOut(['success' => true, 'tags' => $tags]);
    }

    // -------------------------------------------------------------------------
    // AJAX search: knowledge items (for related selector)
    // -------------------------------------------------------------------------

    public function searchitem()
    {
        $q = trim((string)\FormaLms\lib\Get::req('q', DOTY_STRING, ''));
        $excludeId = (int)\FormaLms\lib\Get::req('exclude', DOTY_INT, 0);
        $items = $this->model->searchItems($q, $excludeId, 15);

        $this->jsonOut(['success' => true, 'items' => $items]);
    }

    // -------------------------------------------------------------------------
    // AJAX: reorder content blocks
    // -------------------------------------------------------------------------

    public function reorderblocks()
    {
        if (!$this->canModify()) {
            return $this->jsonOut(['success' => false]);
        }

        $ids = (array)\FormaLms\lib\Get::req('ids', DOTY_MIXED, []);
        $ids = array_values(array_map('intval', array_filter($ids)));
        $ok = $this->model->reorderContents($ids);

        $this->jsonOut(['success' => $ok]);
    }

    // -------------------------------------------------------------------------
    // Read-only preview
    // -------------------------------------------------------------------------

    public function view()
    {
        $idOrSlug = \FormaLms\lib\Get::req('id', DOTY_MIXED, 0);
        $item = ctype_digit((string)$idOrSlug)
            ? $this->model->getItemDetail((int)$idOrSlug)
            : null;

        if ($item === null) {
            UIFeedback::error(Lang::t('_KNR_ERR_NOT_FOUND', 'knowledgerepo'));
            Util::jump_to('index.php?r=adm/knowledgerepo/show&error=1');
        }

        $attachmentsGrouped = $this->model->getAttachmentsGroupedByContent((int)$item['id']);

        Util::get_css(FormaLms\lib\Get::rel_path('base') . '/addons/knowledgerepo/knowledgerepo.css');

        $embeds = [];
        foreach ($item['contents'] as $block) {
            if ($block['content_type'] === 'video') {
                $embeds[$block['id']] = \FormaLms\lib\Knowledge\KnowledgeService::getInstance()->videoEmbedUrl((string)$block['content']);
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
        ]);
    }

    // -------------------------------------------------------------------------
    // Internals
    // -------------------------------------------------------------------------

    private function renderBlockPartial(array $block, array $attachments): string
    {
        return (string)$this->render('_block', [
            'block' => $block,
            'attachments' => $attachments,
            'authenticRequest' => Util::getSignature(),
            'ajaxUrl' => 'ajax.adm_server.php?r=adm/knowledgerepo',
            'downloadUrl' => 'index.php?r=adm/knowledgerepo/downloadattachment&id=',
        ], true);
    }

    private function canModify(): bool
    {
        if (!$this->permissions['add'] && !$this->permissions['mod']) {
            $this->jsonOut(['success' => false, 'message' => Lang::t('_OPERATION_FAILURE', 'standard')]);

            return false;
        }

        return true;
    }

    private function typeOptions(bool $withAll): array
    {
        $options = [];
        if ($withAll) {
            $options[''] = Lang::t('_KNR_ALL', 'knowledgerepo');
        }
        $options += [
            'product' => Lang::t('_KNR_PRODUCTS', 'knowledgerepo'),
            'policy' => Lang::t('_KNR_POLICIES', 'knowledgerepo'),
            'sop' => Lang::t('_KNR_SOPS', 'knowledgerepo'),
            'faq' => Lang::t('_KNR_FAQS', 'knowledgerepo'),
            'general' => Lang::t('_KNR_GENERAL', 'knowledgerepo'),
        ];

        return $options;
    }

    private function statusOptions(bool $withAll): array
    {
        $options = [];
        if ($withAll) {
            $options[''] = Lang::t('_KNR_ALL', 'knowledgerepo');
        }
        $options += [
            'draft' => Lang::t('_KNR_DRAFT', 'knowledgerepo'),
            'published' => Lang::t('_KNR_PUBLISHED', 'knowledgerepo'),
            'archived' => Lang::t('_KNR_ARCHIVED', 'knowledgerepo'),
            'expired' => Lang::t('_KNR_EXPIRED', 'knowledgerepo'),
        ];

        return $options;
    }

    private function categoryOptionsWithAll(): array
    {
        return ['' => Lang::t('_KNR_ALL', 'knowledgerepo')] + $this->model->getCategoryOptions();
    }

    private function categoryOptionsWithNone(): array
    {
        return ['' => Lang::t('_KNR_NO_CATEGORY', 'knowledgerepo')] + $this->model->getCategoryOptions();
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
            'review_date' => null,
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

    private function jsonOut(array $output): void
    {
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
            ];
        }

        return json_encode($items);
    }
}
