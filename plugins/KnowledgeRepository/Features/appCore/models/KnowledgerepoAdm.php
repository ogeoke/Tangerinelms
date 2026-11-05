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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

// Also loaded by Administrator Profiles (adminrules), outside this plugin's routes.
require_once __DIR__ . '/../../../Plugin.php';

/**
 * Admin model for the Knowledge Repository module.
 * Thin wrapper around the shared KnowledgeService.
 */
class KnowledgerepoAdm
{
    /** @var \Plugin\KnowledgeRepository\KnowledgeService */
    protected $service;

    public function __construct()
    {
        $this->service = \Plugin\KnowledgeRepository\KnowledgeService::getInstance();
    }

    /**
     * Permissions listed in Administrator Profiles (see AdminrulesAdm::createPerm).
     */
    public function getPerm()
    {
        return array_fill_keys(\Plugin\KnowledgeRepository\Plugin::ADMIN_PERMISSIONS, '');
    }

    // ---- Items -------------------------------------------------------------

    public function getStats($scope = '')
    {
        return $this->service->getStats((string)$scope);
    }

    public function getItemAnalytics($id)
    {
        return $this->service->getItemAnalytics((int)$id);
    }

    public function listItems($filters = [], $start = 0, $limit = 20, $sort = 'updated_at', $dir = 'desc')
    {
        return $this->service->listItems($filters, $start, $limit, $sort, $dir);
    }

    public function getItemDetail($id)
    {
        return $this->service->getItemDetail((int)$id);
    }

    public function saveItem(array $data)
    {
        $result = $this->service->saveItem($data);
        if (!empty($result['ok'])) {
            Events::trigger('knowledge.repository.changed', ['action' => 'update', 'knowledge_item_id' => (int)$result['id']]);
        }
        return $result;
    }

    public function setStatus($id, $status)
    {
        $result = $this->service->setStatus((int)$id, (string)$status);
        if (!empty($result['ok'])) Events::trigger('knowledge.repository.changed', ['action' => 'update', 'knowledge_item_id' => (int)$id]);
        return $result;
    }

    public function deleteItem($id, $deletedBy = null)
    {
        $id = (int)$id;
        $item = $this->service->getItemDetail($id);
        $ok = $this->service->deleteItem($id);
        if ($ok) {
            Events::trigger('knowledge.repository.deleted', [
                'knowledge_item_id' => $id,
                'title' => (string)($item['title'] ?? ''),
                'deleted_by' => $deletedBy === null ? null : (int)$deletedBy,
                'deleted_at' => date('Y-m-d H:i:s'),
            ]);
        }
        return $ok;
    }

    public function search($term, $filters = [], $start = 0, $limit = 20, $publicOnly = false)
    {
        return $this->service->search((string)$term, $filters, (int)$start, (int)$limit, (bool)$publicOnly);
    }

    // ---- Contents ----------------------------------------------------------

    public function getContent($id)
    {
        return $this->service->getContent((int)$id);
    }

    public function saveContent(array $data)
    {
        $result = $this->service->saveContent($data);
        if (!empty($result['ok'])) Events::trigger('knowledge.repository.changed', ['action' => 'update', 'knowledge_item_id' => (int)$data['knowledge_item_id']]);
        return $result;
    }

    public function deleteContent($id)
    {
        $content = $this->service->getContent((int)$id);
        $ok = $this->service->deleteContent((int)$id);
        if ($ok && $content) Events::trigger('knowledge.repository.changed', ['action' => 'update', 'knowledge_item_id' => (int)$content['knowledge_item_id']]);
        return $ok;
    }

    public function moveContent($id, $direction)
    {
        return $this->service->moveContent((int)$id, (string)$direction);
    }

    public function getFaqItems($contentId)
    {
        return $this->service->getFaqItems((int)$contentId);
    }

    public function saveFaqItems($contentId, array $items)
    {
        return $this->service->saveFaqItems((int)$contentId, $items);
    }

    public function deleteFaqItem($faqItemId)
    {
        return $this->service->deleteFaqItem((int)$faqItemId);
    }

    public function reorderFaqItems($contentId, array $ids)
    {
        return $this->service->reorderFaqItems((int)$contentId, $ids);
    }

    public function countFaqItems($contentId)
    {
        return $this->service->countFaqItems((int)$contentId);
    }

    // ---- Categories --------------------------------------------------------

    public function getCategoryTree()
    {
        return $this->service->getCategoryTree();
    }

    public function getCategoryOptions(?array $owner = null)
    {
        return $this->service->getCategoryOptions($owner);
    }

    public function getCategory($id)
    {
        return $this->service->getCategory((int)$id);
    }

    public function saveCategory(array $data)
    {
        $result = $this->service->saveCategory($data);
        if (!empty($result['ok'])) Events::trigger('knowledge.repository.rebuild', []);
        return $result;
    }

    public function deleteCategory($id)
    {
        $ok = $this->service->deleteCategory((int)$id);
        if ($ok) Events::trigger('knowledge.repository.rebuild', []);
        return $ok;
    }

    public function getCategoryDependencies($id)
    {
        return $this->service->getCategoryDependencies((int)$id);
    }

    public function moveCategory($id, $direction)
    {
        $ok = $this->service->moveCategory((int)$id, (string)$direction);
        if ($ok) Events::trigger('knowledge.repository.rebuild', []);
        return $ok;
    }

    public function getCategoriesWithCounts($publicOnly = true)
    {
        return $this->service->getCategoriesWithCounts((bool)$publicOnly);
    }

    // ---- Tags --------------------------------------------------------------

    public function listTags($search = '')
    {
        return $this->service->listTags((string)$search);
    }

    public function renameTag($id, $newName)
    {
        $result = $this->service->renameTag((int)$id, (string)$newName);
        if ($result) Events::trigger('knowledge.repository.rebuild', []);
        return $result;
    }

    public function saveTag($id, $name, $slug = '')
    {
        $result = $this->service->saveTag((int)$id, (string)$name, (string)$slug);
        if (!empty($result['ok'])) Events::trigger('knowledge.repository.rebuild', []);
        return $result;
    }

    public function countKnowledgeItems()
    {
        return $this->service->countKnowledgeItems();
    }

    public function deleteTag($id)
    {
        $ok = $this->service->deleteTag((int)$id);
        if ($ok) Events::trigger('knowledge.repository.rebuild', []);
        return $ok;
    }

    public function syncItemTags($itemId, array $tags)
    {
        $this->service->syncItemTags((int)$itemId, $tags);
        Events::trigger('knowledge.repository.changed', ['action' => 'update', 'knowledge_item_id' => (int)$itemId]);
    }

    public function getTagsForItems(array $itemIds): array
    {
        return $this->service->getTagsForItems($itemIds);
    }

    // ---- Related -----------------------------------------------------------

    public function syncRelations($itemId, array $relatedIds)
    {
        $result = $this->service->syncRelations((int)$itemId, $relatedIds);
        Events::trigger('knowledge.repository.changed', ['action' => 'update', 'knowledge_item_id' => (int)$itemId]);
        return $result;
    }

    public function getRelatedItemsForSelect($excludeId = 0)
    {
        [$rows] = array_values($this->service->listItems([], 0, 1000, 'title', 'asc'));
        $options = [];
        foreach ($rows as $row) {
            if ((int)$row['id'] === (int)$excludeId) {
                continue;
            }
            $options[(int)$row['id']] = '[' . $row['type'] . '] ' . $row['title'];
        }

        return $options;
    }

    // ---- Attachments -------------------------------------------------------

    public function getAttachment($id)
    {
        return $this->service->getAttachment((int)$id);
    }

    public function getAttachmentsGroupedByContent($itemId)
    {
        return $this->service->getAttachmentsGroupedByContent((int)$itemId);
    }

    // ---- Analytics ---------------------------------------------------------

    public function recordView($itemId, $action = 'view')
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $this->service->recordView((int)$itemId, $userId > 0 ? $userId : null, 'web', (string)$action);
    }

    public function incrementDownloadCount($attachmentId)
    {
        $this->service->incrementDownloadCount((int)$attachmentId);
    }

    public function getMostViewed($limit = 5)
    {
        return $this->service->getMostViewed((int)$limit);
    }

    public function getMostDownloaded($limit = 5)
    {
        return $this->service->getMostDownloaded((int)$limit);
    }

    // ---- AJAX Search --------------------------------------------------------

    public function searchTags($q, $limit = 15)
    {
        return $this->service->searchTags((string)$q, (int)$limit);
    }

    public function searchItems($q, $excludeId = 0, $limit = 15)
    {
        return $this->service->searchItems((string)$q, (int)$excludeId, (int)$limit);
    }

    public function reorderContents(array $ids)
    {
        return $this->service->reorderContents($ids);
    }
}
