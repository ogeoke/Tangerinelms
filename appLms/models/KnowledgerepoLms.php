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
 * LMS (student) model for the Knowledge Repository module.
 * All data access is public-visibility filtered through KnowledgeService.
 */
class KnowledgerepoLms
{
    /** @var \FormaLms\lib\Knowledge\KnowledgeService */
    protected $service;

    public function __construct()
    {
        $this->service = \FormaLms\lib\Knowledge\KnowledgeService::getInstance();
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

    public function getTypeCounts()
    {
        $stats = $this->service->getStats();

        return $stats['by_type'];
    }

    public function getTagsForItem($itemId)
    {
        return $this->service->getTagsForItem((int)$itemId);
    }

    public function recordView($itemId, $platform = 'web')
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = method_exists($user, 'getIdSt') ? (int)$user->getIdSt() : 0;
        $this->service->recordView((int)$itemId, $userId > 0 ? $userId : null, (string)$platform, 'view');
    }

    public function recordDownload($itemId)
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = method_exists($user, 'getIdSt') ? (int)$user->getIdSt() : 0;
        $this->service->recordView((int)$itemId, $userId > 0 ? $userId : null, 'web', 'download');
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
