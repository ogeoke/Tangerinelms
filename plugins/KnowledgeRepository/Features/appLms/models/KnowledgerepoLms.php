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

use Plugin\KnowledgeRepository\KnowledgeService;

/**
 * LMS-side model of the Knowledge Repository: public visibility only.
 */
class KnowledgerepoLms
{
    /** @var KnowledgeService */
    protected $service;

    public function __construct()
    {
        $this->service = KnowledgeService::getInstance();
    }

    public function getVisibleItem($idOrSlug, $adminView = false)
    {
        return $this->service->getVisibleItem($idOrSlug, (bool)$adminView);
    }

    public function search($term, $filters = [], $start = 0, $limit = 20)
    {
        return $this->service->search((string)$term, $filters, (int)$start, (int)$limit, true);
    }

    public function getFeatured($limit = 6)
    {
        return $this->service->getFeatured((int)$limit);
    }

    public function getRecent($limit = 8)
    {
        return $this->service->getRecent((int)$limit);
    }

    public function getPopular($limit = 6)
    {
        return $this->service->getPopular((int)$limit);
    }

    public function getCategoriesWithCounts()
    {
        return $this->service->getCategoriesWithCounts(true);
    }

    public function getCategory($id)
    {
        return $this->service->getCategory((int)$id);
    }

    public function getCategoryChildren($id)
    {
        return $this->service->getCategoryChildren((int)$id);
    }

    public function getCategoryDescendantIds($id)
    {
        return $this->service->getCategoryDescendantIds((int)$id, true);
    }

    public function getCategoryBreadcrumbs($id)
    {
        return $this->service->getCategoryBreadcrumbs((int)$id);
    }

    public function getCategoryHierarchyWithCounts()
    {
        return $this->service->getCategoryHierarchyWithCounts();
    }

    public function getTag($id)
    {
        return $this->service->getTag((int)$id);
    }

    public function getTagBySlug($slug)
    {
        return $this->service->getTagBySlug((string)$slug);
    }

    public function getTypeCounts()
    {
        $stats = $this->service->getStats();

        return $stats['by_type'] ?? [];
    }

    public function getTagsForItem($itemId)
    {
        return $this->service->getTagsForItem((int)$itemId);
    }

    /**
     * @param string $platform web|mobile
     */
    public function recordView($itemId, $platform = 'web')
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $this->service->recordView((int)$itemId, (int)$userId > 0 ? (int)$userId : null, $platform === 'mobile' ? 'mobile' : 'web');
    }

    public function recordDownload($itemId)
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $this->service->recordView((int)$itemId, (int)$userId > 0 ? (int)$userId : null, 'web', 'download');
    }

    public function getAttachment($id)
    {
        return $this->service->getAttachment((int)$id);
    }

    public function incrementDownloadCount($attachmentId)
    {
        $this->service->incrementDownloadCount((int)$attachmentId);
    }
}
