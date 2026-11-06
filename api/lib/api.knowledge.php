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

use Tangerine365\lib\Tangerine365User;
use Tangerine365\lib\Get;
use Plugin\KnowledgeRepository\KnowledgeService;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Knowledge Repository API for mobile applications.
 *
 * Routes:
 *   GET /api/knowledge                      published items (filters: search, type, category_id, tag_id, featured, page, limit)
 *   GET|POST /api/knowledge/getResource     item detail (param: knowledgeId; records a mobile view)
 *   GET /api/knowledge/search               search (params: q or search, type, category_id, tag_id)
 *   GET /api/knowledge/types                available item types
 *   GET /api/knowledge/type/{type}          published items of one type (path param; filters: category_id, tag_id, featured, page, limit)
 *   GET /api/knowledge/categories           categories with public item counts
 *   GET /api/knowledge/tags                 most used tags (param: limit)
 *   GET /api/knowledge/related              related published items (param: knowledgeId)
 *   GET /api/knowledge/attachments          attachments of an item (param: knowledgeId)
 */
class Knowledge_API extends API
{
    /** @var KnowledgeService */
    protected $service;

    /** @var KnowledgerepoLms */
    protected $model;

    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
        $plugin = _plugins_ . '/KnowledgeRepository/Plugin.php';
        if (!is_file($plugin)) return;
        require_once $plugin;
        if (!\Plugin\KnowledgeRepository\Plugin::isAvailable()) return;
        $this->service = KnowledgeService::getInstance();
        $this->model = \Plugin\KnowledgeRepository\Plugin::createLmsModel();
    }

    public function call($name, $params)
    {
        if (!class_exists('Plugin\\KnowledgeRepository\\Plugin', false) || !\Plugin\KnowledgeRepository\Plugin::isAvailable()) {
            http_response_code(404);

            return ['success' => false, 'message' => 'Knowledge Repository is not available on this instance.'];
        }

        // Tenant rules follow the token's user (never a tenant passed in the request).
        $userId = (int)$this->getAuthenticatedUserId();
        if ($userId > 0) {
            return \Plugin\KnowledgeRepository\KnowledgeTenantScope::asUser($userId, function () use ($name, $params) {
                return parent::call($name, $params);
            });
        }

        return parent::call($name, $params);
    }

    public function checkAuthentication($code, $idst, $userid, $module = '')
    {
        if (!class_exists('Plugin\\KnowledgeRepository\\Plugin', false) || !\Plugin\KnowledgeRepository\Plugin::isAvailable()) {
            http_response_code(404);

            return ['success' => false, 'message' => 'Knowledge Repository is not available on this instance.'];
        }

        return parent::checkAuthentication($code, $idst, $userid, $module);
    }

    /** Item list. */
    public function index($params)
    {
        try {
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = max(1, min(100, (int)($params['limit'] ?? 20)));
            $offset = ($page - 1) * $limit;

            $result = $this->service->listItems(
                [
                    'search' => (string)($params['search'] ?? ''),
                    'type' => (string)($params['type'] ?? ''),
                    'category_id' => (int)($params['category_id'] ?? 0),
                    'tag_id' => (int)($params['tag_id'] ?? 0),
                    'featured' => isset($params['featured']) ? ($params['featured'] === '1' || $params['featured'] === 'true' ? 1 : 0) : '',
                    'public_only' => 1,
                ],
                $offset,
                $limit,
                'published_at',
                'desc'
            );

            return [
                'success' => true,
                'message' => 'Items fetched successfully',
                'data' => [
                    'total' => $result['total'],
                    'page' => $page,
                    'limit' => $limit,
                    'items' => array_map([$this, 'apiItemRow'], $result['rows']),
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** Route: GET|POST /api/knowledge/getResource (param: knowledgeId). */
    public function getResource($params)
    {
        if (!in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'POST'], true)) {
            http_response_code(405);

            return ['success' => false, 'message' => 'Method not allowed'];
        }

        try {
            $reference = trim((string)($params['knowledgeId'] ?? ($params['slug'] ?? '')));
            if ($reference === '') {
                http_response_code(422);

                return ['success' => false, 'message' => 'Missing item reference'];
            }

            return $this->itemDetail($reference);
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    public function search($params)
    {
        try {
            $term = trim((string)($params['q'] ?? ($params['search'] ?? '')));
            if ($term === '') {
                http_response_code(422);

                return ['success' => false, 'message' => 'Missing search term'];
            }

            $limit = max(1, min(100, (int)($params['limit'] ?? 30)));

            $result = $this->model->search($term, [
                'type' => (string)($params['type'] ?? ''),
                'category_id' => (int)($params['category_id'] ?? 0),
                'tag_id' => (int)($params['tag_id'] ?? 0),
            ], 0, $limit);

            return [
                'success' => true,
                'message' => 'Search completed successfully',
                'data' => [
                    'term' => $term,
                    'total' => $result['total'],
                    'items' => array_map([$this, 'apiItemRow'], $result['rows']),
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    public function types($params)
    {
        try {
            return [
                'success' => true,
                'message' => 'Types fetched successfully',
                'data' => ['types' => $this->service->getTypes()],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** Route: GET /api/knowledge/type/{type} — published items of a single type. */
    public function type($params)
    {
        try {
            $type = trim((string)($params[0] ?? ($params['type'] ?? '')));
            if ($type === '' || !in_array($type, $this->service->getTypes(), true)) {
                http_response_code(422);

                return ['success' => false, 'message' => 'Invalid or missing type'];
            }

            $page = max(1, (int)($params['page'] ?? 1));
            $limit = max(1, min(100, (int)($params['limit'] ?? 20)));
            $offset = ($page - 1) * $limit;

            $result = $this->service->listItems(
                [
                    'type' => $type,
                    'category_id' => (int)($params['category_id'] ?? 0),
                    'tag_id' => (int)($params['tag_id'] ?? 0),
                    'featured' => isset($params['featured']) ? ($params['featured'] === '1' || $params['featured'] === 'true' ? 1 : 0) : '',
                    'public_only' => 1,
                ],
                $offset,
                $limit,
                'published_at',
                'desc'
            );

            return [
                'success' => true,
                'message' => 'Items fetched successfully',
                'data' => [
                    'type' => $type,
                    'total' => $result['total'],
                    'page' => $page,
                    'limit' => $limit,
                    'items' => array_map([$this, 'apiItemRow'], $result['rows']),
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    public function categories($params)
    {
        try {
            $categories = [];
            foreach ($this->service->getCategoriesWithCounts(true) as $cat) {
                $categories[] = [
                    'id' => $cat['id'],
                    'name' => $cat['name'],
                    'slug' => $cat['slug'],
                    'parent_id' => $cat['parent_id'],
                    'depth' => $cat['depth'],
                    'count' => $cat['count'],
                ];
            }

            return [
                'success' => true,
                'message' => 'Categories fetched successfully',
                'data' => ['categories' => $categories],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    public function tags($params)
    {
        try {
            $limit = max(1, min(50, (int)($params['limit'] ?? 20)));
            $tags = [];
            foreach ($this->service->getPopularTags($limit) as $tag) {
                $tags[] = [
                    'id' => $tag['id'],
                    'name' => $tag['name'],
                    'slug' => $tag['slug'],
                    'usage_count' => $tag['usage_count'],
                ];
            }

            return [
                'success' => true,
                'message' => 'Tags fetched successfully',
                'data' => ['tags' => $tags],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    public function related($params)
    {
        try {
            if (empty($params['knowledgeId'])) {
                http_response_code(422);

                return ['success' => false, 'message' => 'Missing item reference'];
            }

            $itemId = $this->resolveItemId($params['knowledgeId']);
            if ($itemId <= 0 || $this->model->getVisibleItem($itemId) === null) {
                http_response_code(404);

                return ['success' => false, 'message' => 'Item not found'];
            }

            $related = [];
            foreach ($this->service->getRelated($itemId, true) as $row) {
                $related[] = $this->apiItemRow($row);
            }

            return [
                'success' => true,
                'message' => 'Related items fetched successfully',
                'data' => ['related' => $related],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    public function attachments($params)
    {
        try {
            if (empty($params['knowledgeId'])) {
                http_response_code(422);

                return ['success' => false, 'message' => 'Missing item reference'];
            }

            $itemId = $this->resolveItemId($params['knowledgeId']);
            if ($itemId <= 0 || $this->model->getVisibleItem($itemId) === null) {
                http_response_code(404);

                return ['success' => false, 'message' => 'Item not found'];
            }

            $attachments = [];
            foreach ($this->service->getAttachmentsForItem($itemId) as $att) {
                $attachments[] = $this->apiAttachment($att);
            }

            return [
                'success' => true,
                'message' => 'Attachments fetched successfully',
                'data' => ['attachments' => $attachments],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** Route: GET /api/knowledge/download?attachmentId={attachmentId}. */
    public function download($params)
    {
        $attachmentId = (int)($params['attachmentId'] ?? 0);
        if ($attachmentId <= 0) {
            http_response_code(422);
            return ['success' => false, 'message' => 'Missing attachment reference'];
        }

        $attachment = $this->service->getAttachment($attachmentId);
        if ($attachment === null || $this->model->getVisibleItem((int)$attachment['knowledge_item_id']) === null) {
            http_response_code(404);
            return ['success' => false, 'message' => 'Attachment not found'];
        }

        $this->service->incrementDownloadCount($attachmentId);
        $this->model->recordDownload((int)$attachment['knowledge_item_id']);
        $manager = new \Plugin\KnowledgeRepository\KnowledgeAttachmentManager();
        if (strpos((string)$attachment['mime_type'], 'video/') === 0) {
            $manager->streamVideo($attachment);
        }
        $manager->streamDownload($attachment);
        exit;
    }

    // ------------------------------------------------------------------ internals

    private function itemDetail($reference)
    {
        $itemId = $this->resolveItemId($reference);
        if ($itemId > 0) {
            $item = $this->model->getVisibleItem($itemId);
        } else {
            $item = $this->model->getVisibleItem((string)$reference);
        }

        if ($item === null) {
            http_response_code(404);

            return ['success' => false, 'message' => 'Item not found'];
        }

        $currentUser = Tangerine365User::getCurrentUser();
        $this->service->recordView((int)$item['id'], $currentUser ? (int)$currentUser->getIdSt() : null, 'mobile');

        $grouped = $this->service->getAttachmentsGroupedByContent((int)$item['id']);

        $contents = [];
        foreach ($item['contents'] as $block) {
            $entry = [
                'id' => (int)$block['id'],
                'title' => (string)$block['title'],
                'content_type' => (string)$block['content_type'],
                'sort_order' => (int)$block['sort_order'],
            ];

            switch ($block['content_type']) {
                case 'html':
                    $entry['html'] = $block['content'];

                    break;
                case 'faq':
                    $entry['type'] = 'faq';
                    $entry['description'] = (string)$block['description'];
                    $entry['items'] = array_map(static function (array $faq): array {
                        return [
                            'id' => (int)$faq['id'],
                            'question' => (string)$faq['question'],
                            'answer' => (string)$faq['answer'],
                            'sort_order' => (int)$faq['sort_order'],
                        ];
                    }, $block['faq_items'] ?? []);

                    break;
                case 'link':
                    $entry['type'] = 'link';
                    $entry['description'] = (string)$block['description'];
                    $entry['url'] = $this->normalizeWebUrl((string)$block['content']);

                    break;
                case 'video':
                    $entry['type'] = 'video';
                    $entry['description'] = (string)$block['description'];
                    $entry['source_type'] = (string)$block['source_type'];
                    if ($block['source_type'] === 'upload') {
                        $videoAttachments = $grouped['content'][(int)$block['id']] ?? [];
                        $file = $videoAttachments ? $this->apiAttachment($videoAttachments[0]) : null;
                        $entry['file'] = $file === null ? null : [
                            'name' => $file['filename'],
                            'mime_type' => $file['mime_type'],
                            'size' => $file['size'],
                            'url' => $file['download_url'],
                        ];
                    } else {
                        $entry['url'] = $this->normalizeWebUrl((string)$block['content']);
                        $embed = $this->service->videoEmbedUrl((string)$block['content']);
                        $entry['embed_url'] = $embed !== null ? $embed : '';
                    }

                    break;
                case 'file':
                    $entry['attachments'] = array_map(
                        [$this, 'apiAttachment'],
                        $grouped['content'][(int)$block['id']] ?? []
                    );

                    break;
            }

            $contents[] = $entry;
        }

        $tags = [];
        foreach ($item['tags'] as $tag) {
            $tags[] = ['id' => $tag['id'], 'name' => $tag['name'], 'slug' => $tag['slug']];
        }

        $related = [];
        foreach ($this->service->getRelated((int)$item['id'], true) as $row) {
            $related[] = $this->apiItemRow($row);
        }

        $itemAttachments = array_map([$this, 'apiAttachment'], $grouped['item']);

        return [
            'success' => true,
            'message' => 'Item fetched successfully',
            'data' => [
                'id' => (int)$item['id'],
                'title' => (string)$item['title'],
                'slug' => (string)$item['slug'],
                'type' => (string)$item['type'],
                'summary' => (string)$item['summary'],
                'status' => (string)$item['status'],
                'is_featured' => (int)$item['is_featured'],
                'category_id' => $item['category_id'],
                'category_name' => (string)$item['category_name'],
                'expiry_date' => $item['expiry_date'],
                'published_at' => $item['published_at'],
                'updated_at' => $item['updated_at'],
                'tags' => $tags,
                'contents' => $contents,
                'attachments' => $itemAttachments,
                'related' => $related,
            ],
        ];
    }

    private function resolveItemId($reference): int
    {
        if (ctype_digit((string)$reference)) {
            return (int)$reference;
        }

        return (int)$this->service->getItemIdBySlug((string)$reference);
    }

    private function apiItemRow(array $row): array
    {
        return [
            'id' => (int)$row['id'],
            'title' => (string)$row['title'],
            'slug' => (string)$row['slug'],
            'type' => (string)$row['type'],
            'summary' => (string)$row['summary'],
            'category_id' => $row['category_id'],
            'category_name' => (string)($row['category_name'] ?? ''),
            'is_featured' => (int)$row['is_featured'],
            'published_at' => $row['published_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    private function apiAttachment(array $att): array
    {
        return [
            'id' => (int)$att['id'],
            'filename' => (string)$att['original_filename'],
            'mime_type' => (string)($att['mime_type'] ?? ''),
            'size' => (int)$att['file_size'],
            'download_url' => rtrim((string)Get::sett('url', ''), '/') . '/api/rest.php?q=/api/knowledge/download&attachmentId=' . (int)$att['id'],
        ];
    }
}
