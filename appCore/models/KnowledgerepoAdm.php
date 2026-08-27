<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Admin model for the Knowledge Repository module.
 * Thin wrapper around the shared KnowledgeService.
 */
class KnowledgerepoAdm
{
    /** @var \FormaLms\lib\Knowledge\KnowledgeService */
    protected $service;

    public function __construct()
    {
        $this->service = \FormaLms\lib\Knowledge\KnowledgeService::getInstance();
    }

    // ---- Items -------------------------------------------------------------

    public function getStats()
    {
        return $this->service->getStats();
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
        return $this->service->saveItem($data);
    }

    public function setStatus($id, $status)
    {
        return $this->service->setStatus((int)$id, (string)$status);
    }

    public function deleteItem($id)
    {
        return $this->service->deleteItem((int)$id);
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
        return $this->service->saveContent($data);
    }

    public function deleteContent($id)
    {
        return $this->service->deleteContent((int)$id);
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

    public function getCategoryOptions()
    {
        return $this->service->getCategoryOptions();
    }

    public function getCategory($id)
    {
        return $this->service->getCategory((int)$id);
    }

    public function saveCategory(array $data)
    {
        return $this->service->saveCategory($data);
    }

    public function deleteCategory($id)
    {
        return $this->service->deleteCategory((int)$id);
    }

    public function getCategoryDependencies($id)
    {
        return $this->service->getCategoryDependencies((int)$id);
    }

    public function moveCategory($id, $direction)
    {
        return $this->service->moveCategory((int)$id, (string)$direction);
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
        return $this->service->renameTag((int)$id, (string)$newName);
    }

    public function saveTag($id, $name, $slug = '')
    {
        return $this->service->saveTag((int)$id, (string)$name, (string)$slug);
    }

    public function countKnowledgeItems()
    {
        return $this->service->countKnowledgeItems();
    }

    public function deleteTag($id)
    {
        return $this->service->deleteTag((int)$id);
    }

    public function syncItemTags($itemId, array $tags)
    {
        $this->service->syncItemTags((int)$itemId, $tags);
    }

    public function getTagsForItems(array $itemIds): array
    {
        return $this->service->getTagsForItems($itemIds);
    }

    // ---- Related -----------------------------------------------------------

    public function syncRelations($itemId, array $relatedIds)
    {
        return $this->service->syncRelations((int)$itemId, $relatedIds);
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
        $userId = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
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
