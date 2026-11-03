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

namespace Plugin\KnowledgeRepository;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Business and data-access layer for the Knowledge Repository module.
 *
 * Shared by the admin backend (adm/knowledgerepo), the student frontend
 * (lms/knowledgerepo) and the REST API (/api/knowledge). All queries are
 * written through the application DB helpers so they work on both MySQL
 * and MSSQL installations.
 */
class KnowledgeService
{
    const TYPE_PRODUCT = 'product';
    const TYPE_POLICY = 'policy';
    const TYPE_SOP = 'sop';
    const TYPE_FAQ = 'faq';
    const TYPE_GENERAL = 'general';

    const STATUS_DRAFT = 'draft';
    const STATUS_PUBLISHED = 'published';
    const STATUS_ARCHIVED = 'archived';

    const CONTENT_HTML = 'html';
    const CONTENT_FILE = 'file';
    const CONTENT_FAQ = 'faq';
    const CONTENT_LINK = 'link';
    const CONTENT_VIDEO = 'video';

    /** Maximum number of FAQ items accepted from a single bulk import. */
    const FAQ_IMPORT_MAX_ITEMS = 500;

    /** @var KnowledgeService */
    private static $instance = null;

    public static function getInstance(): KnowledgeService
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * @return string[]
     */
    public function getTypes(): array
    {
        return [
            self::TYPE_PRODUCT,
            self::TYPE_POLICY,
            self::TYPE_SOP,
            self::TYPE_FAQ,
            self::TYPE_GENERAL,
        ];
    }

    /**
     * @return string[]
     */
    public function getStatuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_PUBLISHED,
            self::STATUS_ARCHIVED,
        ];
    }

    /**
     * @return string[]
     */
    public function getContentTypes(): array
    {
        return [
            self::CONTENT_HTML,
            self::CONTENT_FILE,
            self::CONTENT_FAQ,
            self::CONTENT_LINK,
            self::CONTENT_VIDEO,
        ];
    }

    // -------------------------------------------------------------------------
    // Items
    // -------------------------------------------------------------------------

    /**
     * Paginated, filterable item listing.
     *
     * $filters: search, type, status, category_id, tag_id, featured
     * $sort: title | type | status | category | published_at | created_at | updated_at
     *
     * @return array{rows: array, total: int}
     */
    public function listItems(array $filters = [], int $start = 0, int $limit = 20, string $sort = 'updated_at', string $dir = 'desc'): array
    {
        $where = ['1=1'];
        $search = isset($filters['search']) ? trim((string)$filters['search']) : '';

        if (!empty($filters['type'])) {
            $where[] = 'ki.type = ' . $this->q($filters['type']);
        }
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'expired') {
                // "expired" is not a stored status — match items with past expiry_date
                $where[] = $this->expiredCondition();
            } else {
                $where[] = 'ki.status = ' . $this->q($filters['status']);
            }
        }
        if (!empty($filters['public_only'])) {
            $where[] = $this->publicCondition();
        } elseif (($scope = $this->adminScope()) !== '') {
            $where[] = $scope;
        }
        if (($ownership = $this->ownershipFilterSql((string)($filters['scope'] ?? ''))) !== '') {
            $where[] = $ownership;
        }
        if (!empty($filters['category_id'])) {
            $where[] = 'ki.category_id = ' . $this->i($filters['category_id']);
        }
        if (isset($filters['featured']) && $filters['featured'] !== '' && $filters['featured'] !== null) {
            $where[] = 'ki.is_featured = ' . ((int)$filters['featured'] ? '1' : '0');
        }
        if (!empty($filters['tag_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM knowledge_item_tag kit WHERE kit.knowledge_item_id = ki.id AND kit.tag_id = ' . $this->i($filters['tag_id']) . ')';
        }
        if ($search !== '') {
            $like = $this->like($search);
            $where[] = '(ki.title LIKE ' . $like . ' OR ki.summary LIKE ' . $like . ' OR ki.slug LIKE ' . $like . ')';
        }

        $orderMap = [
            'title' => 'ki.title',
            'type' => 'ki.type',
            'status' => 'ki.status',
            'category' => 'category_name',
            'published_at' => 'ki.published_at',
            'created_at' => 'ki.created_at',
            'updated_at' => 'ki.updated_at',
        ];
        $sortColumn = isset($orderMap[$sort]) ? $orderMap[$sort] : 'ki.updated_at';
        $sortDir = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';

        $baseFrom = ' FROM knowledge_items ki '
            . ' LEFT JOIN knowledge_categories c ON c.id = ki.category_id '
            . ' WHERE ' . implode(' AND ', $where);

        $countRes = sql_query('SELECT COUNT(DISTINCT ki.id) AS total' . $baseFrom);
        $total = 0;
        if ($countRes && $row = sql_fetch_assoc($countRes)) {
            $total = (int)$row['total'];
        }
        unset($row);

        $query = 'SELECT DISTINCT ki.*, c.name AS category_name' . $baseFrom
            . ' ORDER BY ' . $sortColumn . ' ' . $sortDir . ', ki.id DESC '
            . sql_get_limit($limit, max(0, $start), true);

        $rows = [];
        $res = sql_query($query);
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = $this->normalizeItemRow($row);
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** An item the viewer may see in the admin backend (any status for their own knowledge). */
    public function getItem(int $id): ?array
    {
        $res = sql_query('SELECT ki.*, c.name AS category_name FROM knowledge_items ki '
            . 'LEFT JOIN knowledge_categories c ON c.id = ki.category_id '
            . 'WHERE ki.id = ' . $this->i($id) . $this->scopeAnd($this->adminScope()));
        if (!$res || !($row = sql_fetch_assoc($res))) {
            return null;
        }

        return $this->normalizeItemRow($row);
    }

    /** An item the viewer may change; null when it does not exist or belongs to someone else. */
    public function getWritableItem(int $id): ?array
    {
        $res = sql_query('SELECT ki.*, c.name AS category_name FROM knowledge_items ki '
            . 'LEFT JOIN knowledge_categories c ON c.id = ki.category_id '
            . 'WHERE ki.id = ' . $this->i($id) . $this->scopeAnd(KnowledgeTenantScope::writeSql('ki')));
        if (!$res || !($row = sql_fetch_assoc($res))) {
            return null;
        }

        return $this->normalizeItemRow($row);
    }

    public function getItemIdBySlug(string $slug): int
    {
        $res = sql_query('SELECT id FROM knowledge_items WHERE slug = ' . $this->q($slug));
        if ($res && $row = sql_fetch_assoc($res)) {
            return (int)$row['id'];
        }

        return 0;
    }

    /**
     * Full detail for admin/editing purposes.
     */
    public function getItemDetail(int $id): ?array
    {
        $item = $this->getItem($id);
        if ($item === null) {
            return null;
        }

        $item['tags'] = $this->getTagsForItem($id);
        $item['tag_ids'] = array_map(static function ($t) { return (int)$t['id']; }, $item['tags']);
        $item['contents'] = $this->getContents($id);
        $item['related'] = $this->getRelated($id, false);
        $item['related_ids'] = array_map(static function ($r) { return (int)$r['id']; }, $item['related']);
        $item['attachments'] = $this->getAttachmentsForItem($id);

        return $item;
    }

    /**
     * Detail of a single visible item; resolves by id or slug.
     * $adminView lifts draft/archived/expired restrictions.
     */
    public function getVisibleItem($idOrSlug, bool $adminView = false): ?array
    {
        if (is_numeric($idOrSlug)) {
            $condition = 'ki.id = ' . $this->i($idOrSlug);
        } else {
            $condition = 'ki.slug = ' . $this->q((string)$idOrSlug);
        }

        $query = 'SELECT ki.*, c.name AS category_name FROM knowledge_items ki '
            . 'LEFT JOIN knowledge_categories c ON c.id = ki.category_id '
            . 'WHERE ' . $condition . $this->visibilitySql(!$adminView);

        $res = sql_query($query);
        if (!$res || !($row = sql_fetch_assoc($res))) {
            return null;
        }

        $item = $this->normalizeItemRow($row);
        $item['tags'] = $this->getTagsForItem((int)$item['id']);
        $item['contents'] = $this->getContents((int)$item['id']);
        $item['attachments'] = $this->getAttachmentsForItem((int)$item['id']);
        $item['related'] = $this->getRelated((int)$item['id'], !$adminView);

        return $item;
    }

    /**
     * Public-visibility conditions WITHOUT a leading AND: only published items that have not expired, owned by
     * the viewer's tenant or global (see KnowledgeTenantScope). Every learner-facing read goes through here,
     * including the API and the Knowledge Assistant's retrieval.
     */
    public function publicCondition(string $alias = 'ki'): string
    {
        return $this->publishedCondition($alias) . $this->scopeAnd(KnowledgeTenantScope::publicSql($alias));
    }

    /** Published, not expired, in an active category (or none); no ownership rule. */
    public function publishedCondition(string $alias = 'ki'): string
    {
        $sql = $alias . ".status = '" . self::STATUS_PUBLISHED . "'"
            . ' AND (' . $alias . '.category_id IS NULL OR EXISTS ('
            . 'SELECT 1 FROM knowledge_categories kvc WHERE kvc.id = ' . $alias . ".category_id AND kvc.status = 'active'))";
        if (\Tangerine365\lib\Get::sett('knrepo_enforce_expiry', 'on') !== 'off') {
            $sql .= ' AND (' . $alias . '.expiry_date IS NULL OR ' . $alias . '.expiry_date >= ' . $this->todaySql() . ')';
        }

        return $sql;
    }

    /**
     * SQL fragment (with a leading AND, or '') enforcing student visibility when $public is true, otherwise
     * the admin backend's tenant rules.
     */
    public function visibilitySql(bool $public, string $alias = 'ki'): string
    {
        if (!$public) {
            return $this->scopeAnd($this->adminScope($alias));
        }

        return ' AND ' . $this->publicCondition($alias);
    }

    /** Tenant rule of the admin backend for $alias (no leading AND), '' when unrestricted. */
    public function adminScope(string $alias = 'ki'): string
    {
        return KnowledgeTenantScope::adminSql($alias, $this->publishedCondition($alias));
    }

    /**
     * The ownership filter of the admin listing and dashboard: 'global', 'tenant' (the base Super Admin: knowledge
     * owned by tenants; anyone else: their own) or '' for everything the viewer can see.
     */
    private function ownershipFilterSql(string $scope, string $alias = 'ki'): string
    {
        if (!KnowledgeTenantScope::isCloud() || !KnowledgeTenantScope::hasColumns()) {
            return '';
        }
        if ($scope === 'global') {
            return $alias . '.is_global = 1';
        }
        if ($scope === 'tenant') {
            return KnowledgeTenantScope::isPlatformAdmin() ? $alias . '.tenant_id IS NOT NULL' : $alias . '.is_global = 0';
        }

        return '';
    }

    private function scopeAnd(string $condition): string
    {
        return $condition === '' ? '' : ' AND ' . $condition;
    }

    /** " AND <column> IN (items the viewer may see in the admin backend)", or '' when unrestricted. */
    private function readableItemIn(string $column): string
    {
        $read = $this->adminScope('kr');

        return $read === '' ? '' : ' AND ' . $column . ' IN (SELECT kr.id FROM knowledge_items kr WHERE ' . $read . ')';
    }

    /** " AND <column> IN (items the viewer may change)", or '' when unrestricted. */
    private function writableItemIn(string $column): string
    {
        $write = KnowledgeTenantScope::writeSql('kw');

        return $write === '' ? '' : ' AND ' . $column . ' IN (SELECT kw.id FROM knowledge_items kw WHERE ' . $write . ')';
    }

    /**
     * Create or update a knowledge item.
     *
     * Expected keys: id (optional), title, slug, type, summary, status,
     * category_id, featured, expiry_date, user_id, is_global (optional: null/absent keeps the current scope).
     *
     * Ownership is never taken from the request: new items belong to the creator's tenant (or the platform),
     * and only the base Super Admin of a cloud installation may turn platform knowledge global or back.
     *
     * @return array{ok: bool, errors: string[], id: int}
     */
    public function saveItem(array $data): array
    {
        $errors = [];

        $id = isset($data['id']) ? (int)$data['id'] : 0;
        $existing = $id > 0 ? $this->getWritableItem($id) : null;
        if ($id > 0 && $existing === null) {
            return ['ok' => false, 'errors' => ['Knowledge item not found'], 'id' => 0];
        }
        if ($existing === null && KnowledgeTenantScope::active() && !KnowledgeTenantScope::hasColumns() && !KnowledgeTenantScope::isPlatformAdmin()) {
            return ['ok' => false, 'errors' => ['The Knowledge Repository plugin update must be applied before knowledge can be created.'], 'id' => 0];
        }

        $owner = $existing !== null ? KnowledgeTenantScope::ownerOf($existing) : KnowledgeTenantScope::newOwner(false);
        $requestedGlobal = isset($data['is_global']) ? (bool)$data['is_global'] : null;
        if ($requestedGlobal !== null && $requestedGlobal !== $owner['is_global']) {
            if (!KnowledgeTenantScope::canManageGlobal()) {
                return ['ok' => false, 'errors' => ['Only platform administrators can manage Global Knowledge.'], 'id' => $id];
            }
            if ($requestedGlobal && $owner['tenant_id'] !== null) {
                return ['ok' => false, 'errors' => ['Knowledge owned by a tenant cannot be made global. Create it as platform knowledge instead, so no tenant\'s private content is shared.'], 'id' => $id];
            }
            $owner['is_global'] = $requestedGlobal;
        }
        $title = trim((string)($data['title'] ?? ''));
        $type = (string)($data['type'] ?? self::TYPE_GENERAL);
        $status = (string)($data['status'] ?? self::STATUS_DRAFT);
        $summary = (string)($data['summary'] ?? '');
        $categoryId = (int)($data['category_id'] ?? 0);
        $featured = !empty($data['featured']) ? 1 : 0;
        $userId = (int)($data['user_id'] ?? 0);
        $slugInput = trim((string)($data['slug'] ?? ''));

        if ($title === '') {
            $errors[] = 'The title is required.';
        }
        if (!in_array($type, $this->getTypes(), true)) {
            $errors[] = 'Invalid knowledge type.';
        }
        if (!in_array($status, $this->getStatuses(), true)) {
            $errors[] = 'Invalid status.';
        }
        if ($categoryId > 0 && $this->getCategory($categoryId, $owner) === null) {
            $errors[] = $owner['is_global'] && $this->getCategory($categoryId) !== null
                ? 'Global knowledge can only use a global category.'
                : 'The selected category does not exist.';
        }
        if (in_array('Invalid knowledge type.', $errors, true)) {
            $type = self::TYPE_GENERAL;
        }
        if (in_array('Invalid status.', $errors, true)) {
            $status = self::STATUS_DRAFT;
        }
        if ($categoryId <= 0) {
            $categoryId = null;
        }

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'id' => $id];
        }

        $ownerColumns = KnowledgeTenantScope::hasColumns();

        $baseSlug = $slugInput !== '' ? $this->slugify($slugInput) : $this->slugify($title);
        if ($baseSlug === '') {
            $baseSlug = 'item-' . date('YmdHis');
        }
        $slug = $this->uniqueSlug('knowledge_items', $baseSlug, $id);

        $expiryDate = $this->dateOrNull($data['expiry_date'] ?? null);

        $publishedAt = null;
        if ($status === self::STATUS_PUBLISHED) {
            $currentPublished = is_array($existing) ? $existing['published_at'] : null;
            $publishedAt = !empty($currentPublished)
                ? $currentPublished
                : date('Y-m-d H:i:s');
        } elseif (is_array($existing)) {
            $publishedAt = $existing['published_at'];
        }

        $now = date('Y-m-d H:i:s');

        if ($existing === null) {
            $query = 'INSERT INTO knowledge_items '
                . '(' . ($ownerColumns ? 'tenant_id, is_global, ' : '') . 'title, slug, type, summary, status, category_id, is_featured, created_by, updated_by, published_at, expiry_date, created_at, updated_at) VALUES ('
                . ($ownerColumns ? ($owner['tenant_id'] === null ? 'NULL' : $this->i($owner['tenant_id'])) . ', ' . ($owner['is_global'] ? 1 : 0) . ', ' : '')
                . $this->q($title) . ', '
                . $this->q($slug) . ', '
                . $this->q($type) . ', '
                . $this->qn($summary) . ', '
                . $this->q($status) . ', '
                . ($categoryId === null ? 'NULL' : $this->i($categoryId)) . ', '
                . $featured . ', '
                . ($userId > 0 ? $this->i($userId) : 'NULL') . ', '
                . ($userId > 0 ? $this->i($userId) : 'NULL') . ', '
                . ($publishedAt !== null ? $this->q($publishedAt) : 'NULL') . ', '
                . ($expiryDate !== null ? $this->q($expiryDate) : 'NULL') . ', '
                . sql_get_current_date() . ', '
                . sql_get_current_date() . ')';

            if (!sql_query($query)) {
                return ['ok' => false, 'errors' => ['Operation failed.'], 'id' => 0];
            }
            $id = (int)sql_insert_id();
        } else {
            $query = 'UPDATE knowledge_items SET '
                . 'title = ' . $this->q($title) . ', '
                . 'slug = ' . $this->q($slug) . ', '
                . 'type = ' . $this->q($type) . ', '
                . 'summary = ' . $this->qn($summary) . ', '
                . 'status = ' . $this->q($status) . ', '
                . 'category_id = ' . ($categoryId === null ? 'NULL' : $this->i($categoryId)) . ', '
                . 'is_featured = ' . $featured . ', '
                . 'updated_by = ' . ($userId > 0 ? $this->i($userId) : 'NULL') . ', '
                . 'published_at = ' . ($publishedAt !== null ? $this->q($publishedAt) : 'NULL') . ', '
                . 'expiry_date = ' . ($expiryDate !== null ? $this->q($expiryDate) : 'NULL') . ', '
                . ($ownerColumns ? 'is_global = ' . ($owner['is_global'] ? 1 : 0) . ', ' : '')
                . 'updated_at = ' . sql_get_current_date() . ' '
                . 'WHERE id = ' . $this->i($id);

            if (!sql_query($query)) {
                return ['ok' => false, 'errors' => ['Operation failed.'], 'id' => $id];
            }
        }

        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    /**
     * Change status only (publish / unpublish to draft / archive).
     */
    public function setStatus(int $id, string $status): array
    {
        if (!in_array($status, $this->getStatuses(), true)) {
            return ['ok' => false];
        }

        $item = $this->getWritableItem($id);
        if ($item === null) {
            return ['ok' => false];
        }

        $publishedAt = $item['published_at'];
        if ($status === self::STATUS_PUBLISHED && empty($publishedAt)) {
            $publishedAt = date('Y-m-d H:i:s');
        }

        $query = 'UPDATE knowledge_items SET '
            . "status = '" . $status . "', "
            . 'published_at = ' . (!empty($publishedAt) ? $this->q($publishedAt) : 'NULL') . ', '
            . 'updated_at = ' . sql_get_current_date() . ' '
            . 'WHERE id = ' . $this->i($id);

        return ['ok' => (bool)sql_query($query)];
    }

    /**
     * Delete an item together with its contents, tags, relations,
     * attachments rows and analytics. Physical files are handled by the
     * caller through KnowledgeAttachmentManager before invoking this.
     */
    public function deleteItem(int $id): bool
    {
        $item = $this->getWritableItem($id);
        if ($item === null) {
            return false;
        }

        sql_start_transaction();
        $queries = [
            'DELETE FROM knowledge_faq_items WHERE content_id IN (SELECT id FROM knowledge_contents WHERE knowledge_item_id = ' . $this->i($id) . ')',
            'DELETE FROM knowledge_contents WHERE knowledge_item_id = ' . $this->i($id),
            'DELETE FROM knowledge_item_tag WHERE knowledge_item_id = ' . $this->i($id),
            'DELETE FROM knowledge_item_relations WHERE knowledge_item_id = ' . $this->i($id) . ' OR related_item_id = ' . $this->i($id),
            'DELETE FROM knowledge_attachments WHERE knowledge_item_id = ' . $this->i($id),
            'DELETE FROM knowledge_views WHERE knowledge_item_id = ' . $this->i($id),
            'DELETE FROM knowledge_items WHERE id = ' . $this->i($id),
        ];
        $lastQuery = count($queries) - 1;
        foreach ($queries as $index => $query) {
            if (!sql_query($query)) {
                sql_rollback();
                return false;
            }
            if ($index === $lastQuery && sql_affected_rows() < 1) {
                sql_rollback();
                return false;
            }
        }
        sql_commit();
        return true;
    }

    /**
     * Dashboard statistics (all live counts from the database), limited to what the viewer may see and to the
     * ownership filter of the listing ('global', 'tenant' or '' - see listItems()). Views count only the viewer
     * tenant's own readers, so usage of global knowledge is analysed per tenant without exposing other tenants.
     */
    public function getStats(string $scope = ''): array
    {
        $stats = [
            'total' => 0,
            'by_status' => [self::STATUS_DRAFT => 0, self::STATUS_PUBLISHED => 0, self::STATUS_ARCHIVED => 0],
            'by_type' => [],
            'expired' => 0,
            'views_total' => 0,
            'views_30d' => 0,
            'global_available' => 0,
        ];
        $itemWhere = 'WHERE 1=1' . $this->scopeAnd($this->adminScope()) . $this->scopeAnd($this->ownershipFilterSql($scope));

        $res = sql_query('SELECT ki.status, COUNT(*) AS total FROM knowledge_items ki ' . $itemWhere . ' GROUP BY ki.status');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $status = (string)$row['status'];
                $count = (int)$row['total'];
                if (isset($stats['by_status'][$status])) {
                    $stats['by_status'][$status] = $count;
                }
                $stats['total'] += $count;
            }
        }

        // Expired: items whose expiry_date is in the past (regardless of status)
        $res = sql_query('SELECT COUNT(*) AS total FROM knowledge_items ki ' . $itemWhere . ' AND ' . $this->expiredCondition());
        if ($res && $row = sql_fetch_assoc($res)) {
            $stats['expired'] = (int)$row['total'];
        }

        foreach ($this->getTypes() as $type) {
            $stats['by_type'][$type] = 0;
        }
        $res = sql_query('SELECT ki.type, COUNT(*) AS total FROM knowledge_items ki ' . $itemWhere . ' GROUP BY ki.type');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $type = (string)$row['type'];
                if (!isset($stats['by_type'][$type])) {
                    $stats['by_type'][$type] = 0;
                }
                $stats['by_type'][$type] += (int)$row['total'];
            }
        }

        $viewsFrom = 'FROM knowledge_views kv JOIN knowledge_items ki ON ki.id = kv.knowledge_item_id '
            . $itemWhere . " AND kv.action = 'view'" . $this->scopeAnd(KnowledgeTenantScope::viewsSql('kv'));
        $res = sql_query('SELECT COUNT(*) AS total ' . $viewsFrom);
        if ($res && $row = sql_fetch_assoc($res)) {
            $stats['views_total'] = (int)$row['total'];
        }

        // Views in last 30 days
        $res = sql_query('SELECT COUNT(*) AS total ' . $viewsFrom . ' AND kv.viewed_at >= ' . $this->q(date('Y-m-d H:i:s', strtotime('-30 days'))));
        if ($res && $row = sql_fetch_assoc($res)) {
            $stats['views_30d'] = (int)$row['total'];
        }

        // Published global knowledge a tenant can reference, reported apart from its own totals.
        if (KnowledgeTenantScope::isCloud() && KnowledgeTenantScope::hasColumns()) {
            $res = sql_query('SELECT COUNT(*) AS total FROM knowledge_items ki WHERE ki.is_global = 1 AND ' . $this->publishedCondition());
            if ($res && $row = sql_fetch_assoc($res)) {
                $stats['global_available'] = (int)$row['total'];
            }
        }

        return $stats;
    }

    // -------------------------------------------------------------------------
    // Content blocks
    // -------------------------------------------------------------------------

    /**
     * @return array[]
     */
    public function getContents(int $itemId): array
    {
        $rows = [];
        $res = sql_query('SELECT * FROM knowledge_contents WHERE knowledge_item_id = ' . $this->i($itemId) . ' ORDER BY sort_order ASC, id ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = $this->normalizeContentRow($row);
            }
        }

        return $this->attachFaqItems($rows);
    }

    /** A content block of an item the viewer may see in the admin backend. */
    public function getContent(int $contentId): ?array
    {
        $res = sql_query('SELECT kc.* FROM knowledge_contents kc JOIN knowledge_items ki ON ki.id = kc.knowledge_item_id '
            . 'WHERE kc.id = ' . $this->i($contentId) . $this->scopeAnd($this->adminScope()));
        if (!$res || !($row = sql_fetch_assoc($res))) {
            return null;
        }

        $rows = $this->attachFaqItems([$this->normalizeContentRow($row)]);

        return $rows[0];
    }

    /** A content block of an item the viewer may change. */
    public function getWritableContent(int $contentId): ?array
    {
        $content = $this->getContent($contentId);

        return $content !== null && $this->getWritableItem((int)$content['knowledge_item_id']) !== null ? $content : null;
    }

    /** @return array[] */
    public function getFaqItems(int $contentId): array
    {
        if ($this->getContent($contentId) === null) {
            return [];
        }
        $map = $this->getFaqItemsForContents([$contentId]);

        return $map[$contentId] ?? [];
    }

    /** Batch-load FAQ children, grouped by their parent content ID. */
    public function getFaqItemsForContents(array $contentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $contentIds))));
        if (!$ids) {
            return [];
        }
        $map = array_fill_keys($ids, []);
        $res = sql_query('SELECT id, content_id, question, answer, sort_order FROM knowledge_faq_items WHERE content_id IN ('
            . implode(',', $ids) . ') ORDER BY content_id ASC, sort_order ASC, id ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $map[(int)$row['content_id']][] = [
                    'id' => (int)$row['id'],
                    'content_id' => (int)$row['content_id'],
                    'question' => (string)$row['question'],
                    'answer' => (string)$row['answer'],
                    'sort_order' => (int)$row['sort_order'],
                ];
            }
        }

        return $map;
    }

    /**
     * Create/update a content block. HTML bodies are sanitized with
     * htmLawed safe mode (no scripts/event handlers/javascript URLs).
     *
     * @return array{ok: bool, errors: string[], id: int}
     */
    public function saveContent(array $data): array
    {
        $errors = [];

        $id = isset($data['id']) ? (int)$data['id'] : 0;
        $itemId = (int)($data['knowledge_item_id'] ?? 0);
        $contentType = (string)($data['content_type'] ?? self::CONTENT_HTML);
        $title = trim((string)($data['title'] ?? ''));

        if ($itemId <= 0 || $this->getWritableItem($itemId) === null) {
            $errors['knowledge_item_id'] = 'Knowledge item not found.';
        }
        if (!in_array($contentType, $this->getContentTypes(), true)) {
            $errors['content_type'] = 'Invalid content type.';
        }

        $content = (string)($data['content'] ?? '');
        $description = trim((string)($data['description'] ?? ''));
        $sourceType = $data['source_type'] ?? null;
        $sourceType = $sourceType === null ? null : trim((string)$sourceType);
        $faqItems = isset($data['faq_items']) && is_array($data['faq_items']) ? $data['faq_items'] : [];

        if (mb_strlen($description) > 500) {
            $errors['description'] = 'The description cannot exceed 500 characters.';
        }

        if ($id > 0 && $title === '') {
            $errors['title'] = 'Title is required.';
        }

        if (!isset($errors['content_type'])) {
            switch ($contentType) {
                case self::CONTENT_HTML:
                    $content = $this->sanitizeHtml($content);
                    if ($id > 0 && trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
                        $errors['content'] = 'Content is required.';
                    }
                    break;

                case self::CONTENT_FILE:
                    $content = $this->sanitizeHtml($content);
                    if ($id > 0 && empty($data['file_available'])) {
                        $errors['file'] = 'A file is required.';
                    }
                    break;

                case self::CONTENT_FAQ:
                    $content = $this->sanitizeHtml($content);
                    if ($id > 0) {
                        $faqItems = $this->validateFaqItems($faqItems, $errors);
                        if (!$faqItems) {
                            $errors['faq_items'] = 'At least one FAQ item is required.';
                        }
                    }
                    break;

                case self::CONTENT_LINK:
                    if ($id > 0) {
                        $rawUrl = trim($content);
                        if ($rawUrl === '') {
                            $errors['url'] = 'URL is required.';
                        } elseif (!preg_match('#^https?://#i', $rawUrl)) {
                            $errors['url'] = 'Only HTTP and HTTPS links are allowed.';
                        } elseif (filter_var($rawUrl, FILTER_VALIDATE_URL) === false) {
                            $errors['url'] = 'Please enter a valid URL.';
                        } else {
                            $content = $this->sanitizeUrl($rawUrl);
                        }
                    }
                    break;

                case self::CONTENT_VIDEO:
                    if ($id > 0) {
                        if (!in_array($sourceType, ['external', 'upload'], true)) {
                            $errors['source_type'] = 'Please select a video source.';
                        } elseif ($sourceType === 'external') {
                            $rawUrl = trim($content);
                            if ($rawUrl === '') {
                                $errors['video_url'] = 'Video URL is required.';
                            } elseif (!preg_match('#^https?://#i', $rawUrl) || filter_var($rawUrl, FILTER_VALIDATE_URL) === false) {
                                $errors['video_url'] = 'Please enter a valid video URL.';
                            } elseif ($this->videoEmbedUrl($rawUrl) === null) {
                                $errors['video_url'] = 'Only YouTube and Vimeo URLs are supported.';
                            } else {
                                $content = $this->sanitizeUrl($rawUrl);
                            }
                        } else {
                            $content = '';
                            if (empty($data['video_available'])) {
                                $errors['video_file'] = 'A video file is required.';
                            }
                        }
                    }
                    break;
            }
        }

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'id' => $id];
        }

        $now = sql_get_current_date();

        if ($id > 0) {
            $current = $this->getWritableContent($id);
            if ($current === null || $current['knowledge_item_id'] !== $itemId) {
                return ['ok' => false, 'errors' => ['id' => 'Content block not found.'], 'id' => $id];
            }

            $query = 'UPDATE knowledge_contents SET '
                . 'content_type = ' . $this->q($contentType) . ', '
                . 'title = ' . $this->qn($title) . ', '
                . 'description = ' . $this->qn($description) . ', '
                . 'source_type = ' . $this->qn($contentType === self::CONTENT_VIDEO ? $sourceType : null) . ', '
                . 'content = ' . $this->qn($content) . ', '
                . 'updated_at = ' . $now . ' '
                . 'WHERE id = ' . $this->i($id);

            if ($contentType === self::CONTENT_FAQ) {
                sql_start_transaction();
            }
            $ok = (bool)sql_query($query);
            if ($contentType === self::CONTENT_FAQ) {
                if ($ok) {
                    $ok = $this->saveFaqItems($id, $faqItems);
                }
                $ok ? sql_commit() : sql_rollback();
            }

            return [
                'ok' => $ok,
                'errors' => $ok ? [] : ['_global' => 'Unable to save this content block.'],
                'id' => $id,
            ];
        }

        $sortOrder = $this->nextSortOrder($itemId);

        $query = 'INSERT INTO knowledge_contents '
            . '(knowledge_item_id, content_type, title, description, source_type, content, sort_order, created_at, updated_at) VALUES ('
            . $this->i($itemId) . ', '
            . $this->q($contentType) . ', '
            . $this->qn($title) . ', '
            . $this->qn($description) . ', '
            . $this->qn($contentType === self::CONTENT_VIDEO ? $sourceType : null) . ', '
            . $this->qn($content) . ', '
            . $this->i($sortOrder) . ', '
            . $now . ', ' . $now . ')';

        if (!sql_query($query)) {
            return ['ok' => false, 'errors' => ['_global' => 'Unable to save this content block.'], 'id' => 0];
        }

        return ['ok' => true, 'errors' => [], 'id' => (int)sql_insert_id()];
    }

    public function deleteContent(int $contentId): bool
    {
        $content = $this->getWritableContent($contentId);
        if ($content === null) {
            return false;
        }

        sql_start_transaction();
        $childrenDeleted = $this->deleteFaqItemsByContentId($contentId);
        $parentDeleted = $childrenDeleted && (bool)sql_query('DELETE FROM knowledge_contents WHERE id = ' . $this->i($contentId));
        $parentDeleted ? sql_commit() : sql_rollback();

        return $parentDeleted;
    }

    public function saveFaqItems(int $contentId, array $items): bool
    {
        $content = $this->getWritableContent($contentId);
        if ($content === null || $content['content_type'] !== self::CONTENT_FAQ) {
            return false;
        }
        $existing = [];
        foreach ($this->getFaqItems($contentId) as $faqItem) {
            $existing[(int)$faqItem['id']] = true;
        }
        $kept = [];
        $now = sql_get_current_date();
        foreach (array_values($items) as $position => $item) {
            $faqId = (int)($item['id'] ?? 0);
            if ($faqId > 0 && isset($existing[$faqId])) {
                $query = 'UPDATE knowledge_faq_items SET question = ' . $this->q($item['question'])
                    . ', answer = ' . $this->q($item['answer']) . ', sort_order = ' . $this->i($position + 1)
                    . ', updated_at = ' . $now . ' WHERE id = ' . $this->i($faqId)
                    . ' AND content_id = ' . $this->i($contentId);
                $kept[$faqId] = true;
            } else {
                $query = 'INSERT INTO knowledge_faq_items (content_id, question, answer, sort_order, created_at, updated_at) VALUES ('
                    . $this->i($contentId) . ', ' . $this->q($item['question']) . ', ' . $this->q($item['answer']) . ', '
                    . $this->i($position + 1) . ', ' . $now . ', ' . $now . ')';
            }
            if (!sql_query($query)) {
                return false;
            }
        }
        foreach (array_diff_key($existing, $kept) as $faqId => $_unused) {
            if (!sql_query('DELETE FROM knowledge_faq_items WHERE id = ' . $this->i($faqId)
                . ' AND content_id = ' . $this->i($contentId))) {
                return false;
            }
        }

        return true;
    }

    public function deleteFaqItem(int $faqItemId): bool
    {
        $res = sql_query('SELECT content_id FROM knowledge_faq_items WHERE id = ' . $this->i($faqItemId));
        $row = $res ? sql_fetch_assoc($res) : null;
        if (!$row || $this->getWritableContent((int)$row['content_id']) === null) {
            return false;
        }

        return (bool)sql_query('DELETE FROM knowledge_faq_items WHERE id = ' . $this->i($faqItemId));
    }

    public function deleteFaqItemsByContentId(int $contentId): bool
    {
        return (bool)sql_query('DELETE FROM knowledge_faq_items WHERE content_id = ' . $this->i($contentId));
    }

    public function reorderFaqItems(int $contentId, array $ids): bool
    {
        if ($this->getWritableContent($contentId) === null) {
            return false;
        }
        foreach (array_values(array_unique(array_map('intval', $ids))) as $position => $id) {
            if (!sql_query('UPDATE knowledge_faq_items SET sort_order = ' . $this->i($position + 1)
                . ' WHERE id = ' . $this->i($id) . ' AND content_id = ' . $this->i($contentId))) {
                return false;
            }
        }

        return true;
    }

    public function countFaqItems(int $contentId): int
    {
        if ($this->getContent($contentId) === null) {
            return 0;
        }
        $res = sql_query('SELECT COUNT(*) AS faq_count FROM knowledge_faq_items WHERE content_id = ' . $this->i($contentId));

        return $res && ($row = sql_fetch_assoc($res)) ? (int)$row['faq_count'] : 0;
    }

    /**
     * Parse a CSV file (question, answer[, ...]) into FAQ items.
     * A leading header row (first cell "question", case-insensitive) is skipped.
     *
     * @return array{items: array, skipped: int, duplicates: int}
     */
    public function parseFaqCsv(string $raw): array
    {
        $raw = $this->normalizeImportText($raw);
        $items = [];
        $skipped = 0;

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $raw);
        rewind($handle);

        $rowIndex = 0;
        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            ++$rowIndex;
            if ($row === [null] || $row === false) {
                continue;
            }
            $question = trim((string)($row[0] ?? ''));
            $answerCell = (string)($row[1] ?? '');
            if ($rowIndex === 1 && mb_strtolower($question) === 'question') {
                continue;
            }
            $answer = $this->buildImportAnswerHtml(preg_split('/\R/', $answerCell) ?: []);
            if ($question === '' || $answer === '') {
                if ($question !== '' || $answerCell !== '') {
                    ++$skipped;
                }
                continue;
            }
            $items[] = ['question' => $question, 'answer' => $answer];
        }
        fclose($handle);

        return $this->finalizeFaqImport($items, $skipped);
    }

    /**
     * Parse free-form FAQ text into question/answer pairs.
     *
     * Recognises a line ending in "?" (optionally led by "12.", "12)" or "Q:")
     * as the start of a question; the following non-blank lines become its
     * answer until a blank line, a new question, or a banner divider (a line
     * of repeated "=", "-" or "_" characters — content between a matching
     * pair, such as a section heading, is dropped).
     *
     * @return array{items: array, skipped: int, duplicates: int}
     */
    public function parseFaqText(string $raw): array
    {
        $raw = $this->normalizeImportText($raw);
        $lines = explode("\n", $raw);

        $items = [];
        $skipped = 0;
        $inBanner = false;
        $current = null;

        $finish = function () use (&$current, &$items, &$skipped) {
            if ($current === null) {
                return;
            }
            $question = trim($current['question']);
            $answer = $this->buildImportAnswerHtml($current['answerLines']);
            if ($question !== '' && $answer !== '') {
                $items[] = ['question' => $question, 'answer' => $answer];
            } elseif ($question !== '') {
                ++$skipped;
            }
            $current = null;
        };

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if (preg_match('/^[=\-_]{5,}$/', $trimmed)) {
                $inBanner = !$inBanner;
                continue;
            }
            if ($inBanner) {
                continue;
            }
            if ($trimmed === '') {
                $finish();
                continue;
            }
            if (preg_match('/^(?:Q\s*[:.\-]\s*|\d+[.)]\s*)?(.+\?)$/i', $trimmed, $m)) {
                $finish();
                $current = ['question' => $m[1], 'answerLines' => []];
                continue;
            }
            if ($current !== null) {
                $current['answerLines'][] = $trimmed;
            }
        }
        $finish();

        return $this->finalizeFaqImport($items, $skipped);
    }

    private function normalizeImportText(string $raw): string
    {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        return preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    }

    /** Escape plain-text lines and join them into a single HTML answer. */
    private function buildImportAnswerHtml(array $lines): string
    {
        $lines = array_values(array_filter(array_map('trim', $lines), static function (string $line): bool {
            return $line !== '';
        }));
        if (!$lines) {
            return '';
        }

        return implode('<br>', array_map(static function (string $line): string {
            return htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
        }, $lines));
    }

    /** @return array{items: array, skipped: int, duplicates: int} */
    private function finalizeFaqImport(array $items, int $skipped): array
    {
        $seen = [];
        $deduped = [];
        $duplicates = 0;
        foreach ($items as $item) {
            $key = mb_strtolower(preg_replace('/\s+/', ' ', trim($item['question'])));
            if (isset($seen[$key])) {
                ++$duplicates;
                continue;
            }
            $seen[$key] = true;
            $deduped[] = $item;
        }
        $items = $deduped;

        if (count($items) > self::FAQ_IMPORT_MAX_ITEMS) {
            $skipped += count($items) - self::FAQ_IMPORT_MAX_ITEMS;
            $items = array_slice($items, 0, self::FAQ_IMPORT_MAX_ITEMS);
        }

        return ['items' => $items, 'skipped' => $skipped, 'duplicates' => $duplicates];
    }

    /**
     * Swap a block with its neighbour in sort order.
     */
    public function moveContent(int $contentId, string $direction): bool
    {
        $content = $this->getWritableContent($contentId);
        if ($content === null) {
            return false;
        }

        $res = sql_query('SELECT id, sort_order FROM knowledge_contents '
            . 'WHERE knowledge_item_id = ' . $this->i((int)$content['knowledge_item_id']) . ' '
            . 'ORDER BY sort_order ASC, id ASC');

        $blocks = [];
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $blocks[] = [(int)$row['id'], (int)$row['sort_order']];
            }
        }

        $index = null;
        foreach ($blocks as $k => $block) {
            if ($block[0] === $contentId) {
                $index = $k;
                break;
            }
        }
        if ($index === null) {
            return false;
        }

        $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if ($targetIndex < 0 || $targetIndex >= count($blocks)) {
            return true; // already at edge: nothing to do, still a success for UX
        }

        [$aId, ] = $blocks[$index];
        [, $bSort] = $blocks[$targetIndex];

        sql_query('UPDATE knowledge_contents SET sort_order = ' . $this->i($bSort) . ' WHERE id = ' . $this->i($aId));
        sql_query('UPDATE knowledge_contents SET sort_order = ' . $this->i($blocks[$index][1]) . ' WHERE id = ' . $this->i($blocks[$targetIndex][0]));

        return true;
    }

    private function nextSortOrder(int $itemId): int
    {
        $res = sql_query('SELECT MAX(sort_order) AS max_sort FROM knowledge_contents WHERE knowledge_item_id = ' . $this->i($itemId));
        if ($res && $row = sql_fetch_assoc($res)) {
            return (int)$row['max_sort'] + 1;
        }

        return 1;
    }

    private function normalizeContentRow(array $row): array
    {
        return [
            'id' => (int)$row['id'],
            'knowledge_item_id' => (int)$row['knowledge_item_id'],
            'content_type' => (string)$row['content_type'],
            'title' => (string)($row['title'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'source_type' => $row['source_type'] ?? null,
            'content' => (string)($row['content'] ?? ''),
            'sort_order' => (int)$row['sort_order'],
        ];
    }

    private function attachFaqItems(array $rows): array
    {
        $faqIds = [];
        foreach ($rows as $row) {
            if ($row['content_type'] === self::CONTENT_FAQ) {
                $faqIds[] = (int)$row['id'];
            }
        }
        $map = $this->getFaqItemsForContents($faqIds);
        foreach ($rows as &$row) {
            if ($row['content_type'] !== self::CONTENT_FAQ) {
                continue;
            }
            $items = $map[(int)$row['id']] ?? [];
            $row['faq_items'] = $items;
            $row['faq_count'] = count($items);
        }
        unset($row);

        return $rows;
    }

    private function validateFaqItems(array $items, array &$errors): array
    {
        $normalized = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $question = trim((string)($item['question'] ?? ''));
            $answer = $this->sanitizeHtml((string)($item['answer'] ?? ''));
            $answerText = html_entity_decode(strip_tags($answer), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $answerText = trim(str_replace("\xc2\xa0", ' ', $answerText));
            if ($question === '' && $answerText === '') {
                continue;
            }
            if ($question === '') {
                $errors['faq_items.' . $index . '.question'] = 'Question ' . ($index + 1) . ' is required.';
            }
            if ($answerText === '') {
                $errors['faq_items.' . $index . '.answer'] = 'Answer for question ' . ($index + 1) . ' is required.';
            }
            $normalized[] = [
                'id' => (int)($item['id'] ?? 0),
                'question' => $question,
                'answer' => $answer,
                'sort_order' => count($normalized) + 1,
            ];
        }

        return $normalized;
    }

    private function normalizeItemRow(array $row): array
    {
        $expiryDate = $row['expiry_date'] ?? null;
        $isExpired = false;
        if ($expiryDate !== null && $expiryDate !== '' && $expiryDate !== '0000-00-00 00:00:00' && $expiryDate !== '0000-00-00') {
            $isExpired = strtotime($expiryDate) < time();
        }

        return [
            'id' => (int)$row['id'],
            'title' => (string)$row['title'],
            'slug' => (string)$row['slug'],
            'type' => (string)$row['type'],
            'summary' => (string)($row['summary'] ?? ''),
            'status' => (string)$row['status'],
            'category_id' => $row['category_id'] !== null ? (int)$row['category_id'] : null,
            'category_name' => $row['category_name'] ?? '',
            'is_featured' => (int)$row['is_featured'] ? 1 : 0,
            'is_expired' => $isExpired ? 1 : 0,
            'created_by' => $row['created_by'] !== null ? (int)$row['created_by'] : null,
            'updated_by' => $row['updated_by'] !== null ? (int)$row['updated_by'] : null,
            'published_at' => $row['published_at'] ?? null,
            'expiry_date' => $expiryDate,
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ] + $this->ownership($row);
    }

    /** tenant_id / is_global of a row, and whether the viewer may change it (read-only global knowledge for tenants). */
    private function ownership(array $row): array
    {
        $owner = KnowledgeTenantScope::ownerOf($row);

        return [
            'tenant_id' => $owner['tenant_id'],
            'is_global' => $owner['is_global'] ? 1 : 0,
            'can_edit' => KnowledgeTenantScope::canWrite($row) ? 1 : 0,
        ];
    }

    // -------------------------------------------------------------------------
    // Search
    // -------------------------------------------------------------------------

    /**
     * Full search across title, summary, HTML content, FAQ questions and
     * answers, tags and attachment filenames. Weighted relevance ordering.
     *
     * @return array{rows: array, total: int}
     */
    public function search(string $term, array $filters = [], int $start = 0, int $limit = 20, bool $publicOnly = true): array
    {
        $term = trim($term);
        if ($term === '' && empty($filters['browse_all']) && empty($filters['tag_id']) && empty($filters['type']) && empty($filters['category_id']) && empty($filters['category_ids'])) {
            return ['rows' => [], 'total' => 0];
        }

        $where = [$publicOnly ? $this->publicCondition() : '1=1' . $this->scopeAnd($this->adminScope())];
        $requestedSort = (string)($filters['sort'] ?? 'relevance');
        $orderMap = [
            'updated' => 'ki.updated_at DESC, ki.id DESC',
            'newest' => 'ki.published_at DESC, ki.id DESC',
            'title' => 'ki.title ASC, ki.id ASC',
            'popular' => '(SELECT COUNT(*) FROM knowledge_views kvs WHERE kvs.knowledge_item_id = ki.id AND kvs.action = ' . $this->q('view') . ') DESC, ki.updated_at DESC, ki.id DESC',
        ];
        $order = $orderMap[$requestedSort] ?? 'ki.updated_at DESC, ki.id DESC';

        if (!empty($filters['type'])) {
            $where[] = 'ki.type = ' . $this->q($filters['type']);
        }
        if (!empty($filters['category_ids']) && is_array($filters['category_ids'])) {
            $categoryIds = array_values(array_filter(array_map('intval', $filters['category_ids']), static function (int $id): bool { return $id > 0; }));
            $where[] = $categoryIds ? 'ki.category_id IN (' . implode(',', $categoryIds) . ')' : '1=0';
        } elseif ((int)($filters['category_id'] ?? 0) > 0) {
            $where[] = 'ki.category_id = ' . $this->i((int)$filters['category_id']);
        }
        if ((int)($filters['tag_id'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM knowledge_item_tag kitf WHERE kitf.knowledge_item_id = ki.id AND kitf.tag_id = ' . $this->i((int)$filters['tag_id']) . ')';
        }

        if ($term !== '') {
            $like = $this->like($term);

            $where[] = '(ki.title LIKE ' . $like
                . ' OR ki.summary LIKE ' . $like
                . ' OR c.name LIKE ' . $like
                . ' OR EXISTS (SELECT 1 FROM knowledge_contents kc WHERE kc.knowledge_item_id = ki.id AND (kc.content LIKE ' . $like . ' OR kc.description LIKE ' . $like . ' OR kc.title LIKE ' . $like . '))'
                . ' OR EXISTS (SELECT 1 FROM knowledge_contents kfc JOIN knowledge_faq_items kfi ON kfi.content_id = kfc.id WHERE kfc.knowledge_item_id = ki.id AND (kfi.question LIKE ' . $like . ' OR kfi.answer LIKE ' . $like . '))'
                . ' OR EXISTS (SELECT 1 FROM knowledge_item_tag kit JOIN knowledge_tags kt ON kt.id = kit.tag_id WHERE kit.knowledge_item_id = ki.id AND (kt.name LIKE ' . $like . ' OR kt.slug LIKE ' . $like . '))'
                . ' OR EXISTS (SELECT 1 FROM knowledge_attachments ka WHERE ka.knowledge_item_id = ki.id AND ka.original_filename LIKE ' . $like . '))';

            $relevance = '(CASE WHEN ki.title LIKE ' . $like . ' THEN 3 ELSE 0 END'
                . ' + CASE WHEN ki.summary LIKE ' . $like . ' THEN 2 ELSE 0 END'
                . ' + CASE WHEN c.name LIKE ' . $like . ' THEN 2 ELSE 0 END'
                . ' + CASE WHEN EXISTS (SELECT 1 FROM knowledge_item_tag kitr JOIN knowledge_tags ktr ON ktr.id = kitr.tag_id WHERE kitr.knowledge_item_id = ki.id AND ktr.name LIKE ' . $like . ') THEN 2 ELSE 0 END'
                . ' + CASE WHEN EXISTS (SELECT 1 FROM knowledge_attachments kar WHERE kar.knowledge_item_id = ki.id AND kar.original_filename LIKE ' . $like . ') THEN 2 ELSE 0 END'
                . ' + CASE WHEN EXISTS (SELECT 1 FROM knowledge_contents kcr WHERE kcr.knowledge_item_id = ki.id AND (kcr.content LIKE ' . $like . ' OR kcr.description LIKE ' . $like . ')) THEN 1 ELSE 0 END'
                . ' + CASE WHEN EXISTS (SELECT 1 FROM knowledge_contents kfr JOIN knowledge_faq_items kfir ON kfir.content_id = kfr.id WHERE kfr.knowledge_item_id = ki.id AND (kfir.question LIKE ' . $like . ' OR kfir.answer LIKE ' . $like . ')) THEN 1 ELSE 0 END)';

            if ($requestedSort === 'relevance' || !isset($orderMap[$requestedSort])) {
                $order = $relevance . ' DESC, ki.updated_at DESC, ki.id DESC';
            }
        }

        $from = ' FROM knowledge_items ki '
            . 'LEFT JOIN knowledge_categories c ON c.id = ki.category_id '
            . 'WHERE ' . implode(' AND ', $where);

        $countRes = sql_query('SELECT COUNT(DISTINCT ki.id) AS total' . $from);
        $total = 0;
        if ($countRes && $row = sql_fetch_assoc($countRes)) {
            $total = (int)$row['total'];
        }
        unset($row);

        // Search uses EXISTS subqueries rather than one-to-many joins, so each item is already unique.
        $query = 'SELECT ki.*, c.name AS category_name' . $from
            . ' ORDER BY ' . $order . ' '
            . sql_get_limit($limit, max(0, $start), true);

        $rows = [];
        $res = sql_query($query);
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = $this->normalizeItemRow($row);
            }
        }

        return ['rows' => $this->withTags($rows), 'total' => $total];
    }

    // -------------------------------------------------------------------------
    // Categories
    // -------------------------------------------------------------------------

    /**
     * Hierarchically ordered flat tree: each row carries depth for UI padding.
     *
     * Limited to the categories the viewer sees (their own and the global ones), or, with $owner, to those a
     * record of that owner may use (see KnowledgeTenantScope::ownerReadSql()).
     *
     * @return array[]
     */
    public function getCategoryTree(?array $owner = null): array
    {
        $all = [];
        $res = sql_query('SELECT * FROM knowledge_categories c WHERE 1=1' . $this->scopeAnd($this->categoryScope($owner))
            . ' ORDER BY c.sort_order ASC, c.name ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $all[(int)$row['id']] = $this->normalizeCategoryRow($row) + ['children' => []];
            }
        }

        $roots = [];
        foreach ($all as $id => $cat) {
            if ($cat['parent_id'] !== null && isset($all[$cat['parent_id']])) {
                $all[$cat['parent_id']]['children'][] = $id;
            } else {
                $roots[] = $id;
            }
        }

        $tree = [];
        $append = function (array $ids, int $depth) use (&$append, &$tree, &$all): void {
            foreach ($ids as $id) {
                $cat = $all[$id];
                $children = $cat['children'];
                unset($cat['children']);
                $cat['depth'] = $depth;
                $tree[] = $cat;
                $append($children, $depth + 1);
            }
        };
        $append($roots, 0);

        return $tree;
    }

    public function getCategoryOptions(?array $owner = null): array
    {
        $options = [];
        foreach ($this->getCategoryTree($owner) as $cat) {
            $options[$cat['id']] = str_repeat('— ', $cat['depth']) . $cat['name']
                . (KnowledgeTenantScope::isCloud() && $cat['is_global'] ? ' (Global)' : '');
        }

        return $options;
    }

    /** A category the viewer sees, or with $owner one a record of that owner may use. */
    public function getCategory(int $id, ?array $owner = null): ?array
    {
        $res = sql_query('SELECT * FROM knowledge_categories c WHERE c.id = ' . $this->i($id) . $this->scopeAnd($this->categoryScope($owner)));
        if (!$res || !($row = sql_fetch_assoc($res))) {
            return null;
        }

        return $this->normalizeCategoryRow($row);
    }

    /** A category the viewer may change. */
    public function getWritableCategory(int $id): ?array
    {
        $res = sql_query('SELECT * FROM knowledge_categories c WHERE c.id = ' . $this->i($id) . $this->scopeAnd(KnowledgeTenantScope::categoryWriteSql('c')));
        if (!$res || !($row = sql_fetch_assoc($res))) {
            return null;
        }

        return $this->normalizeCategoryRow($row);
    }

    private function categoryScope(?array $owner): string
    {
        return $owner === null ? KnowledgeTenantScope::categoryReadSql('c') : KnowledgeTenantScope::ownerReadSql('c', $owner);
    }

    private function normalizeCategoryRow(array $row): array
    {
        $category = [
            'id' => (int)$row['id'],
            'parent_id' => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
            'name' => (string)$row['name'],
            'slug' => (string)$row['slug'],
            'description' => (string)($row['description'] ?? ''),
            'status' => (string)$row['status'],
            'sort_order' => (int)$row['sort_order'],
            'tenant_id' => isset($row['tenant_id']) && $row['tenant_id'] !== null ? (int)$row['tenant_id'] : null,
            'is_global' => !empty($row['is_global']) ? 1 : 0,
        ];
        $category['can_edit'] = KnowledgeTenantScope::canWrite($category) ? 1 : 0;

        return $category;
    }

    /** @return int[] */
    public function getCategoryDescendantIds(int $id, bool $activeOnly = true): array
    {
        $tree = $this->getCategoryTree();
        $children = [];
        $known = [];
        foreach ($tree as $category) {
            $categoryId = (int)$category['id'];
            $known[$categoryId] = !$activeOnly || $category['status'] === 'active';
            $parentId = (int)($category['parent_id'] ?? 0);
            $children[$parentId][] = $categoryId;
        }
        if (empty($known[$id])) {
            return [];
        }

        $ids = [];
        $append = function (int $categoryId) use (&$append, &$ids, $children, $known): void {
            if (empty($known[$categoryId])) {
                return;
            }
            $ids[] = $categoryId;
            foreach ($children[$categoryId] ?? [] as $childId) {
                $append((int)$childId);
            }
        };
        $append($id);

        return $ids;
    }

    /** @return array[] */
    public function getCategoryBreadcrumbs(int $id): array
    {
        $categories = [];
        foreach ($this->getCategoryTree() as $category) {
            $categories[(int)$category['id']] = $category;
        }

        $trail = [];
        $guard = 0;
        while (isset($categories[$id]) && $guard < 100) {
            array_unshift($trail, $categories[$id]);
            $id = (int)($categories[$id]['parent_id'] ?? 0);
            ++$guard;
        }

        return $trail;
    }

    /** @return array[] */
    public function getCategoryChildren(int $id): array
    {
        return array_values(array_filter($this->getCategoriesWithCounts(true), static function (array $category) use ($id): bool {
            return (int)($category['parent_id'] ?? 0) === $id;
        }));
    }

    /** Nested active category hierarchy for the LMS All Categories page. */
    public function getCategoryHierarchyWithCounts(): array
    {
        $categories = $this->getCategoriesWithCounts(true);
        $byParent = [];
        foreach ($categories as $category) {
            $byParent[(int)($category['parent_id'] ?? 0)][] = $category;
        }
        $build = function (int $parentId) use (&$build, $byParent): array {
            $rows = [];
            foreach ($byParent[$parentId] ?? [] as $category) {
                $category['children'] = $build((int)$category['id']);
                $rows[] = $category;
            }

            return $rows;
        };

        return $build(0);
    }

    /**
     * Create or update a category. New categories belong to the creator's tenant (or the platform); only the
     * base Super Admin of a cloud installation may make a platform category global (is_global) or undo it.
     *
     * @return array{ok: bool, errors: string[]}
     */
    public function saveCategory(array $data): array
    {
        $id = isset($data['id']) ? (int)$data['id'] : 0;
        $name = trim((string)($data['name'] ?? ''));
        $parentId = (int)($data['parent_id'] ?? 0);
        $description = (string)($data['description'] ?? '');
        $status = ($data['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $sortOrder = max(0, (int)($data['sort_order'] ?? 0));
        $slugInput = trim((string)($data['slug'] ?? ''));

        if ($name === '') {
            return ['ok' => false, 'errors' => ['Category name is required.']];
        }

        $existing = $id > 0 ? $this->getWritableCategory($id) : null;
        if ($id > 0 && $existing === null) {
            return ['ok' => false, 'errors' => ['Category not found.']];
        }
        if ($existing === null && KnowledgeTenantScope::active() && !KnowledgeTenantScope::hasColumns() && !KnowledgeTenantScope::isPlatformAdmin()) {
            return ['ok' => false, 'errors' => ['The Knowledge Repository plugin update must be applied before categories can be created.']];
        }
        $owner = $existing !== null ? KnowledgeTenantScope::ownerOf($existing) : KnowledgeTenantScope::newOwner(false);
        $requestedGlobal = isset($data['is_global']) ? (bool)$data['is_global'] : null;
        if ($requestedGlobal !== null && $requestedGlobal !== $owner['is_global']) {
            if (!KnowledgeTenantScope::canManageGlobal() || $owner['tenant_id'] !== null) {
                return ['ok' => false, 'errors' => ['Only platform administrators can manage global categories.']];
            }
            if (!$requestedGlobal && $id > 0 && $this->categoryUsedOutsidePlatform($id)) {
                return ['ok' => false, 'errors' => ['This category is used by tenant knowledge or global knowledge and must stay global.']];
            }
            $owner['is_global'] = $requestedGlobal;
        }

        if ($slugInput !== '') {
            $requestedSlug = $this->slugify($slugInput);
            $slugQuery = 'SELECT c.id FROM knowledge_categories c WHERE c.slug = ' . $this->q($requestedSlug)
                . ($id > 0 ? ' AND c.id != ' . $this->i($id) : '')
                . $this->scopeAnd(KnowledgeTenantScope::ownerReadSql('c', $owner));
            $slugResult = sql_query($slugQuery);
            if ($slugResult && sql_fetch_assoc($slugResult)) {
                return ['ok' => false, 'errors' => ['A category with this slug already exists.']];
            }
        }

        if ($parentId > 0) {
            if ($parentId === $id) {
                return ['ok' => false, 'errors' => ['A category cannot be its own parent.']];
            }
            $parent = $this->getCategory($parentId, $owner);
            // a category sits under a parent of the same owner (a tenant's under its own, a global under a global)
            if ($parent === null || ($parent['tenant_id'] !== $owner['tenant_id'] || (bool)$parent['is_global'] !== $owner['is_global'])) {
                return ['ok' => false, 'errors' => ['Invalid parent category.']];
            }
            // prevent cycles
            $walker = $parent;
            $guard = 0;
            while ($walker !== null && $walker['parent_id'] !== null && $guard < 100) {
                if ($walker['parent_id'] === $id) {
                    return ['ok' => false, 'errors' => ['A category cannot be moved beneath one of its subcategories.']];
                }
                $walker = $this->getCategory((int)$walker['parent_id']);
                ++$guard;
            }
        } else {
            $parentId = null;
        }

        $now = sql_get_current_date();
        // slugs stay unique across the installation: another tenant's slug is suffixed, never reported
        $slug = $this->uniqueSlug(
            'knowledge_categories',
            $this->slugify($slugInput !== '' ? $slugInput : $name),
            $id
        );
        $ownerColumns = KnowledgeTenantScope::hasColumns();

        if ($existing !== null) {
            $query = 'UPDATE knowledge_categories SET '
                . 'name = ' . $this->q($name) . ', '
                . 'slug = ' . $this->q($slug) . ', '
                . 'parent_id = ' . ($parentId === null ? 'NULL' : $this->i($parentId)) . ', '
                . 'description = ' . $this->qn($description) . ', '
                . 'status = ' . $this->q($status) . ', '
                . 'sort_order = ' . $this->i($sortOrder) . ', '
                . ($ownerColumns ? 'is_global = ' . ($owner['is_global'] ? 1 : 0) . ', ' : '')
                . 'updated_at = ' . $now . ' '
                . 'WHERE id = ' . $this->i($id);

            return ['ok' => (bool)sql_query($query), 'errors' => [], 'id' => $id];
        }

        $query = 'INSERT INTO knowledge_categories '
            . '(' . ($ownerColumns ? 'tenant_id, is_global, ' : '') . 'parent_id, name, slug, description, status, sort_order, created_at, updated_at) VALUES ('
            . ($ownerColumns ? ($owner['tenant_id'] === null ? 'NULL' : $this->i($owner['tenant_id'])) . ', ' . ($owner['is_global'] ? 1 : 0) . ', ' : '')
            . ($parentId === null ? 'NULL' : $this->i($parentId)) . ', '
            . $this->q($name) . ', '
            . $this->q($slug) . ', '
            . $this->qn($description) . ', '
            . $this->q($status) . ', '
            . $this->i($sortOrder) . ', ' . $now . ', ' . $now . ')';

        $ok = (bool)sql_query($query);

        return ['ok' => $ok, 'errors' => [], 'id' => $ok ? (int)sql_insert_id() : 0];
    }

    /** Whether tenant knowledge, global knowledge or tenant categories depend on this category being global. */
    private function categoryUsedOutsidePlatform(int $id): bool
    {
        $res = sql_query('SELECT '
            . '(SELECT COUNT(*) FROM knowledge_items ki WHERE ki.category_id = ' . $this->i($id) . ' AND (ki.tenant_id IS NOT NULL OR ki.is_global = 1)) AS items, '
            . '(SELECT COUNT(*) FROM knowledge_categories c WHERE c.parent_id = ' . $this->i($id) . ' AND (c.tenant_id IS NOT NULL OR c.is_global = 1)) AS children');
        $row = $res ? sql_fetch_assoc($res) : null;

        return !$row || (int)$row['items'] > 0 || (int)$row['children'] > 0;
    }

    public function deleteCategory(int $id): bool
    {
        $category = $this->getWritableCategory($id);
        if ($category === null) {
            return false;
        }

        $dependencies = $this->getCategoryDependencies($id);
        if ($dependencies['children'] > 0 || $dependencies['items'] > 0) {
            return false;
        }

        return (bool)sql_query('DELETE FROM knowledge_categories WHERE id = ' . $this->i($id));
    }

    /** @return array{children:int,items:int} */
    public function getCategoryDependencies(int $id): array
    {
        $counts = ['children' => 0, 'items' => 0];
        $res = sql_query('SELECT COUNT(*) AS total FROM knowledge_categories WHERE parent_id = ' . $this->i($id));
        if ($res && $row = sql_fetch_assoc($res)) {
            $counts['children'] = (int)$row['total'];
        }
        $res = sql_query('SELECT COUNT(*) AS total FROM knowledge_items WHERE category_id = ' . $this->i($id));
        if ($res && $row = sql_fetch_assoc($res)) {
            $counts['items'] = (int)$row['total'];
        }

        return $counts;
    }

    public function moveCategory(int $id, string $direction): bool
    {
        $category = $this->getWritableCategory($id);
        if ($category === null) {
            return false;
        }

        // only the viewer's own siblings take part: another tenant's ordering is never touched
        $siblings = [];
        $res = sql_query('SELECT c.id, c.sort_order FROM knowledge_categories c WHERE '
            . ($category['parent_id'] === null ? 'c.parent_id IS NULL' : 'c.parent_id = ' . $this->i((int)$category['parent_id']))
            . $this->scopeAnd(KnowledgeTenantScope::categoryWriteSql('c'))
            . ' ORDER BY c.sort_order ASC, c.name ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $siblings[] = [(int)$row['id'], (int)$row['sort_order']];
            }
        }

        $index = null;
        foreach ($siblings as $k => $sibling) {
            if ($sibling[0] === $id) {
                $index = $k;
                break;
            }
        }
        if ($index === null) {
            return false;
        }

        $target = $direction === 'up' ? $index - 1 : $index + 1;
        if ($target < 0 || $target >= count($siblings)) {
            return true;
        }

        sql_query('UPDATE knowledge_categories SET sort_order = ' . $this->i($siblings[$target][1]) . ' WHERE id = ' . $this->i($id));
        sql_query('UPDATE knowledge_categories SET sort_order = ' . $this->i($siblings[$index][1]) . ' WHERE id = ' . $this->i($siblings[$target][0]));

        return true;
    }

    /**
     * Category cards for the LMS home page, with live item counts.
     *
     * @return array[]
     */
    public function getCategoriesWithCounts(bool $publicOnly = true): array
    {
        $categories = [];
        foreach ($this->getCategoryTree() as $cat) {
            if (!$publicOnly || $cat['status'] === 'active') {
                $categories[$cat['id']] = $cat;
                $categories[$cat['id']]['count'] = 0;
            }
        }

        $query = 'SELECT category_id, COUNT(*) AS total FROM knowledge_items ki WHERE category_id IS NOT NULL'
            . $this->visibilitySql($publicOnly) . ' GROUP BY category_id';
        $res = sql_query($query);
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $catId = (int)$row['category_id'];
                if (isset($categories[$catId])) {
                    $categories[$catId]['count'] = (int)$row['total'];
                }
            }
        }

        $orderedIds = array_keys($categories);
        for ($index = count($orderedIds) - 1; $index >= 0; --$index) {
            $categoryId = $orderedIds[$index];
            $parentId = (int)($categories[$categoryId]['parent_id'] ?? 0);
            if ($parentId > 0 && isset($categories[$parentId])) {
                $categories[$parentId]['count'] += $categories[$categoryId]['count'];
            }
        }

        return array_values($categories);
    }

    // -------------------------------------------------------------------------
    // Tags
    // -------------------------------------------------------------------------

    /**
     * @return array[]
     */
    public function listTags(string $search = ''): array
    {
        $where = 'WHERE 1=1' . $this->scopeAnd($this->tagPool(KnowledgeTenantScope::tenantId()))
            . ($search !== '' ? ' AND (t.name LIKE ' . $this->like($search) . ' OR t.slug LIKE ' . $this->like($search) . ')' : '');

        $rows = [];
        $res = sql_query('SELECT t.id, t.name, t.slug, COUNT(DISTINCT kit.knowledge_item_id) AS usage_count '
            . 'FROM knowledge_tags t LEFT JOIN knowledge_item_tag kit ON kit.tag_id = t.id '
            . $where . ' GROUP BY t.id, t.name, t.slug ORDER BY t.name ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = [
                    'id' => (int)$row['id'],
                    'name' => (string)$row['name'],
                    'slug' => (string)$row['slug'],
                    'usage_count' => (int)$row['usage_count'],
                ];
            }
        }

        return $rows;
    }

    public function countKnowledgeItems(): int
    {
        $res = sql_query('SELECT COUNT(*) AS total FROM knowledge_items ki WHERE 1=1' . $this->scopeAnd($this->adminScope()));
        $row = $res ? sql_fetch_assoc($res) : false;

        return $row ? (int)$row['total'] : 0;
    }

    /**
     * Popular tags for the LMS/API, ordered by usage.
     *
     * @return array[]
     */
    public function getPopularTags(int $limit = 20): array
    {
        $rows = [];
        $res = sql_query('SELECT t.id, t.name, t.slug, COUNT(kit.knowledge_item_id) AS usage_count '
            . 'FROM knowledge_tags t '
            . 'JOIN knowledge_item_tag kit ON kit.tag_id = t.id '
            . 'JOIN knowledge_items ki ON ki.id = kit.knowledge_item_id'
            . $this->visibilitySql(true) . ' '
            . 'GROUP BY t.id, t.name, t.slug ORDER BY usage_count DESC, t.name ASC '
            . sql_get_limit($limit, 0, true));
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = [
                    'id' => (int)$row['id'],
                    'name' => (string)$row['name'],
                    'slug' => (string)$row['slug'],
                    'usage_count' => (int)$row['usage_count'],
                ];
            }
        }

        return $rows;
    }

    /**
     * Find-or-create a tag by name (duplicates prevented via slug) in the tag pool of $ownerTenantId (null: the
     * platform's pool, also used by global knowledge).
     */
    public function ensureTag(string $name, ?int $ownerTenantId): int
    {
        $name = trim($name);
        $slug = $this->slugify($name);
        if ($name === '' || $slug === '') {
            return 0;
        }

        $res = sql_query('SELECT t.id FROM knowledge_tags t WHERE t.slug = ' . $this->q($slug) . $this->scopeAnd($this->tagPool($ownerTenantId)));
        if ($res && $row = sql_fetch_assoc($res)) {
            return (int)$row['id'];
        }

        return $this->insertTag($name, $this->uniqueSlug('knowledge_tags', $slug, 0), $ownerTenantId);
    }

    private function insertTag(string $name, string $slug, ?int $ownerTenantId): int
    {
        $ownerColumns = KnowledgeTenantScope::hasColumns();
        $ok = sql_query('INSERT INTO knowledge_tags (' . ($ownerColumns ? 'tenant_id, ' : '') . 'name, slug, created_at, updated_at) VALUES ('
            . ($ownerColumns ? ($ownerTenantId === null ? 'NULL' : $this->i($ownerTenantId)) . ', ' : '')
            . $this->q($name) . ', ' . $this->q($slug) . ', ' . sql_get_current_date() . ', ' . sql_get_current_date() . ')');

        return $ok ? (int)sql_insert_id() : 0;
    }

    /** Tag pool condition on alias t: the pool of $ownerTenantId. */
    private function tagPool(?int $ownerTenantId): string
    {
        return KnowledgeTenantScope::tagPoolSql('t', $ownerTenantId);
    }

    /** Tags a learner may look up: their own pool or tags of knowledge they can see. */
    private function tagReadSql(): string
    {
        $pool = $this->tagPool(KnowledgeTenantScope::tenantId());

        return $pool === '' ? '' : '(' . $pool . ' OR EXISTS (SELECT 1 FROM knowledge_item_tag xt JOIN knowledge_items xi ON xi.id = xt.knowledge_item_id '
            . 'WHERE xt.tag_id = t.id AND ' . $this->publicCondition('xi') . '))';
    }

    /**
     * Replace the tag set of an item. Names are normalized; duplicates ignored.
     *
     * @param string[]|int[] $tags names or ids
     */
    public function syncItemTags(int $itemId, array $tags): void
    {
        $item = $this->getWritableItem($itemId);
        if ($item === null) {
            return;
        }
        // tags live in the pool of the item's owner: a tenant's own, or the platform's for platform/global knowledge
        $ownerTenantId = KnowledgeTenantScope::ownerOf($item)['tenant_id'];
        sql_query('DELETE FROM knowledge_item_tag WHERE knowledge_item_id = ' . $this->i($itemId));

        $seen = [];
        foreach ($tags as $tag) {
            if (is_int($tag) || ctype_digit((string)$tag)) {
                $tagId = (int)$tag;
                $res = sql_query('SELECT t.id FROM knowledge_tags t WHERE t.id = ' . $this->i($tagId) . $this->scopeAnd($this->tagPool($ownerTenantId)));
                if (!$res || !sql_fetch_assoc($res)) {
                    continue;
                }
            } else {
                $tagId = $this->ensureTag((string)$tag, $ownerTenantId);
            }
            if ($tagId <= 0 || isset($seen[$tagId])) {
                continue;
            }
            $seen[$tagId] = true;
            sql_query('INSERT INTO knowledge_item_tag (knowledge_item_id, tag_id) VALUES (' . $this->i($itemId) . ', ' . $this->i($tagId) . ')');
        }
    }

    /**
     * @return array[]
     */
    public function getTagsForItem(int $itemId): array
    {
        $rows = [];
        $res = sql_query('SELECT t.id, t.name, t.slug FROM knowledge_tags t '
            . 'JOIN knowledge_item_tag kit ON kit.tag_id = t.id '
            . 'WHERE kit.knowledge_item_id = ' . $this->i($itemId) . ' ORDER BY t.name ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = [
                    'id' => (int)$row['id'],
                    'name' => (string)$row['name'],
                    'slug' => (string)$row['slug'],
                ];
            }
        }

        return $rows;
    }

    /**
     * Batch-load tags for multiple items. Returns [item_id => [tag, ...]].
     */
    public function getTagsForItems(array $itemIds): array
    {
        if (empty($itemIds)) {
            return [];
        }

        $map = [];
        foreach ($itemIds as $id) {
            $map[(int)$id] = [];
        }

        $ids = array_keys($map);
        $csv = implode(',', array_map('intval', $ids));
        $res = sql_query('SELECT kit.knowledge_item_id, t.id, t.name, t.slug '
            . 'FROM knowledge_item_tag kit '
            . 'JOIN knowledge_tags t ON t.id = kit.tag_id '
            . 'WHERE kit.knowledge_item_id IN (' . $csv . ') '
            . 'ORDER BY t.name ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $itemId = (int)$row['knowledge_item_id'];
                if (isset($map[$itemId])) {
                    $map[$itemId][] = [
                        'id' => (int)$row['id'],
                        'name' => (string)$row['name'],
                        'slug' => (string)$row['slug'],
                    ];
                }
            }
        }

        return $map;
    }

    public function saveTag(int $id, string $name, string $slug = ''): array
    {
        $name = trim($name);
        $slug = trim($slug);
        $errors = [];
        if ($name === '') {
            $errors[] = 'Tag name is required.';
        } elseif (mb_strlen($name) > 100) {
            $errors[] = 'Tag name cannot exceed 100 characters.';
        }
        $slug = $this->slugify($slug !== '' ? $slug : $name);
        if ($slug === '') {
            $errors[] = 'Enter a valid tag name or slug.';
        } elseif (mb_strlen($slug) > 100) {
            $errors[] = 'Slug cannot exceed 100 characters.';
        }
        $slug = mb_substr($slug, 0, 100);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        if ($id > 0 && $this->getOwnTag($id) === null) {
            return ['ok' => false, 'errors' => ['Tag not found.']];
        }
        if ($id <= 0 && KnowledgeTenantScope::active() && !KnowledgeTenantScope::hasColumns()) {
            return ['ok' => false, 'errors' => ['The Knowledge Repository plugin update must be applied before tags can be created.']];
        }

        $res = sql_query('SELECT t.id FROM knowledge_tags t WHERE t.slug = ' . $this->q($slug) . ' AND t.id != ' . $this->i($id) . $this->scopeAnd($this->tagPool(KnowledgeTenantScope::tenantId())));
        if ($res && sql_fetch_assoc($res)) {
            return ['ok' => false, 'errors' => ['A tag with this slug already exists.']];
        }
        // slugs stay unique across the installation: another tenant's slug is suffixed, never reported
        $slug = $this->uniqueSlug('knowledge_tags', $slug, $id);

        if ($id > 0) {
            $ok = (bool)sql_query('UPDATE knowledge_tags SET name = ' . $this->q($name) . ', slug = ' . $this->q($slug)
                . ', updated_at = ' . sql_get_current_date() . ' WHERE id = ' . $this->i($id));
        } else {
            $id = $this->insertTag($name, $slug, KnowledgeTenantScope::tenantId());
            $ok = $id > 0;
        }

        return ['ok' => $ok, 'errors' => $ok ? [] : ['The tag could not be saved.'], 'id' => $id];
    }

    public function renameTag(int $id, string $newName): bool
    {
        return (bool)$this->saveTag($id, $newName)['ok'];
    }

    public function deleteTag(int $id): bool
    {
        if ($this->getOwnTag($id) === null) {
            return false;
        }
        sql_start_transaction();
        $associationsDeleted = (bool)sql_query('DELETE FROM knowledge_item_tag WHERE tag_id = ' . $this->i($id));
        $tagDeleted = $associationsDeleted && (bool)sql_query('DELETE FROM knowledge_tags WHERE id = ' . $this->i($id));
        if (!$tagDeleted) {
            sql_rollback();

            return false;
        }
        sql_commit();

        return true;
    }

    public function getTagBySlug(string $slug): ?array
    {
        $res = sql_query('SELECT t.id, t.name, t.slug FROM knowledge_tags t WHERE t.slug = ' . $this->q($slug) . $this->scopeAnd($this->tagReadSql()));
        if ($res && $row = sql_fetch_assoc($res)) {
            return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'slug' => (string)$row['slug']];
        }

        return null;
    }

    public function getTag(int $id): ?array
    {
        $res = sql_query('SELECT t.id, t.name, t.slug FROM knowledge_tags t WHERE t.id = ' . $this->i($id) . $this->scopeAnd($this->tagReadSql()));
        if ($res && $row = sql_fetch_assoc($res)) {
            return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'slug' => (string)$row['slug']];
        }

        return null;
    }

    /** A tag of the viewer's own pool (the ones they manage). */
    private function getOwnTag(int $id): ?array
    {
        $res = sql_query('SELECT t.id, t.name, t.slug FROM knowledge_tags t WHERE t.id = ' . $this->i($id) . $this->scopeAnd($this->tagPool(KnowledgeTenantScope::tenantId())));
        if ($res && $row = sql_fetch_assoc($res)) {
            return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'slug' => (string)$row['slug']];
        }

        return null;
    }

    // -------------------------------------------------------------------------
    // Related items
    // -------------------------------------------------------------------------

    /**
     * Replace all relations of an item. Self-relations and duplicates are
     * silently dropped; unknown target ids are validated first.
     *
     * @param int[] $relatedIds
     *
     * @return array{ok: bool, errors: string[]}
     */
    public function syncRelations(int $itemId, array $relatedIds): array
    {
        $item = $this->getWritableItem($itemId);
        if ($item === null) {
            return ['ok' => false, 'errors' => ['Knowledge item not found']];
        }
        $owner = KnowledgeTenantScope::ownerOf($item);

        $validated = [];
        $errors = [];
        foreach ($relatedIds as $relatedId) {
            $relatedId = (int)$relatedId;
            if ($relatedId <= 0) {
                continue;
            }
            if ($relatedId === $itemId) {
                $errors[] = 'A knowledge item cannot be related to itself';
                continue;
            }
            if (isset($validated[$relatedId])) {
                continue;
            }
            if (!$this->isRelatable($relatedId, $owner)) {
                $errors[] = $owner['is_global'] && $this->getItem($relatedId) !== null
                    ? 'Global knowledge can only be related to other global knowledge'
                    : 'One or more selected related items do not exist';
                continue;
            }
            $validated[$relatedId] = true;
        }

        $current = [];
        $res = sql_query('SELECT related_item_id FROM knowledge_item_relations WHERE knowledge_item_id = ' . $this->i($itemId));
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $current[(int)$row['related_item_id']] = true;
            }
        }

        foreach (array_keys($current) as $existingId) {
            if (!isset($validated[$existingId])) {
                sql_query('DELETE FROM knowledge_item_relations WHERE knowledge_item_id = ' . $this->i($itemId)
                    . ' AND related_item_id = ' . $this->i($existingId));
            }
        }

        foreach (array_keys($validated) as $newId) {
            if (!isset($current[$newId])) {
                sql_query('INSERT INTO knowledge_item_relations (knowledge_item_id, related_item_id, relation_type, created_at) VALUES ('
                    . $this->i($itemId) . ', ' . $this->i($newId) . ", 'related', " . sql_get_current_date() . ')');
            }
        }

        return ['ok' => empty($errors), 'errors' => array_values(array_unique($errors))];
    }

    /**
     * Whether an item of $owner may point at $relatedId: a tenant's knowledge at its own or published global
     * knowledge, global knowledge only at global knowledge, never at another tenant's.
     */
    private function isRelatable(int $relatedId, array $owner): bool
    {
        $res = sql_query('SELECT ki.id FROM knowledge_items ki WHERE ki.id = ' . $this->i($relatedId)
            . $this->scopeAnd(KnowledgeTenantScope::ownerReadSql('ki', $owner)) . $this->scopeAnd($this->adminScope()));

        return $res && sql_fetch_assoc($res);
    }

    /**
     * Related items, limited to what the viewer may see (stale links to knowledge that has since become
     * unavailable, such as unpublished global knowledge, are skipped).
     *
     * @return array[]
     */
    public function getRelated(int $itemId, bool $publicOnly = false): array
    {
        $rows = [];
        $res = sql_query('SELECT r2.id, r2.title, r2.type, r2.slug, r2.status, r2.expiry_date FROM knowledge_item_relations kr '
            . 'JOIN knowledge_items r2 ON r2.id = kr.related_item_id '
            . 'WHERE kr.knowledge_item_id = ' . $this->i($itemId)
            . $this->visibilitySql($publicOnly, 'r2') . ' '
            . 'ORDER BY r2.title ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = [
                    'id' => (int)$row['id'],
                    'title' => (string)$row['title'],
                    'type' => (string)$row['type'],
                    'slug' => (string)$row['slug'],
                    'status' => (string)$row['status'],
                ];
            }
        }

        return $rows;
    }

    // -------------------------------------------------------------------------
    // Attachments metadata (files handled by KnowledgeAttachmentManager)
    // -------------------------------------------------------------------------

    /**
     * @return array[]
     */
    public function getAttachmentsForItem(int $itemId, ?int $contentId = null): array
    {
        $where = 'knowledge_item_id = ' . $this->i($itemId) . $this->readableItemIn('knowledge_item_id');
        if ($contentId !== null) {
            $where .= ' AND content_id = ' . ($contentId > 0 ? $this->i($contentId) : 'NULL');
        }

        $rows = [];
        $res = sql_query('SELECT * FROM knowledge_attachments WHERE ' . $where . ' ORDER BY id ASC');
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = $this->normalizeAttachmentRow($row);
            }
        }

        return $rows;
    }

    public function getAttachmentsGroupedByContent(int $itemId): array
    {
        $grouped = ['item' => [], 'content' => []];
        foreach ($this->getAttachmentsForItem($itemId) as $attachment) {
            if ($attachment['content_id'] > 0) {
                $grouped['content'][$attachment['content_id']][] = $attachment;
            } else {
                $grouped['item'][] = $attachment;
            }
        }

        return $grouped;
    }

    /**
     * An attachment of an item the viewer may see in the admin backend. Learner-facing callers still check the
     * item with getVisibleItem() before streaming it.
     */
    public function getAttachment(int $id): ?array
    {
        $res = sql_query('SELECT * FROM knowledge_attachments WHERE id = ' . $this->i($id) . $this->readableItemIn('knowledge_item_id'));
        if (!$res || !($row = sql_fetch_assoc($res))) {
            return null;
        }

        return $this->normalizeAttachmentRow($row);
    }

    public function addAttachment(array $data): int
    {
        if ($this->getWritableItem((int)$data['knowledge_item_id']) === null) {
            return 0;
        }
        sql_query('INSERT INTO knowledge_attachments '
            . '(knowledge_item_id, content_id, original_filename, stored_filename, mime_type, file_size, storage_path, download_count, created_at) VALUES ('
            . $this->i((int)$data['knowledge_item_id']) . ', '
            . ((int)($data['content_id'] ?? 0) > 0 ? $this->i((int)$data['content_id']) : 'NULL') . ', '
            . $this->q((string)$data['original_filename']) . ', '
            . $this->q((string)$data['stored_filename']) . ', '
            . $this->q((string)($data['mime_type'] ?? '')) . ', '
            . $this->i((int)($data['file_size'] ?? 0)) . ', '
            . $this->q((string)($data['storage_path'] ?? '')) . ', '
            . '0, ' . sql_get_current_date() . ')');

        return (int)sql_insert_id();
    }

    public function deleteAttachment(int $id): ?array
    {
        $attachment = $this->getAttachment($id);
        if ($attachment === null || $this->getWritableItem((int)$attachment['knowledge_item_id']) === null) {
            return null;
        }

        sql_query('DELETE FROM knowledge_attachments WHERE id = ' . $this->i($id));

        return $attachment;
    }

    public function incrementDownloadCount(int $id): void
    {
        sql_query('UPDATE knowledge_attachments SET download_count = download_count + 1 WHERE id = ' . $this->i($id));
    }

    private function normalizeAttachmentRow(array $row): array
    {
        return $this->decorateAttachment([
            'id' => (int)$row['id'],
            'knowledge_item_id' => (int)$row['knowledge_item_id'],
            'content_id' => $row['content_id'] !== null ? (int)$row['content_id'] : 0,
            'original_filename' => (string)$row['original_filename'],
            'stored_filename' => (string)$row['stored_filename'],
            'mime_type' => (string)($row['mime_type'] ?? ''),
            'file_size' => (int)$row['file_size'],
            'storage_path' => (string)($row['storage_path'] ?? ''),
            'download_count' => (int)$row['download_count'],
            'created_at' => $row['created_at'] ?? null,
        ]);
    }

    /**
     * Add reusable presentation metadata for Knowledge Repository file cards.
     */
    public function decorateAttachment(array $attachment): array
    {
        $filename = (string)($attachment['original_filename'] ?? $attachment['stored_filename'] ?? '');
        $extension = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
        if ($extension === '') {
            $mime = strtolower((string)($attachment['mime_type'] ?? ''));
            $mimeExtensions = [
                'application/pdf' => 'pdf',
                'application/msword' => 'doc',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                'application/vnd.ms-excel' => 'xls',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
                'application/vnd.ms-powerpoint' => 'ppt',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
                'application/zip' => 'zip',
                'text/plain' => 'txt',
            ];
            $extension = $mimeExtensions[$mime] ?? '';
        }

        $groups = [
            'pdf' => ['pdf'],
            'word' => ['doc', 'docx'],
            'excel' => ['xls', 'xlsx', 'csv'],
            'powerpoint' => ['ppt', 'pptx'],
            'archive' => ['zip', 'rar', '7z'],
            'text' => ['txt'],
            'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            'video' => ['mp4', 'webm', 'mov', 'avi'],
            'audio' => ['mp3', 'wav', 'ogg'],
            'code' => ['php', 'js', 'json', 'xml', 'html', 'htm', 'css'],
        ];
        $icons = [
            'pdf' => 'file-text',
            'word' => 'file-text',
            'excel' => 'file-spreadsheet',
            'powerpoint' => 'presentation',
            'archive' => 'file-archive',
            'text' => 'file-text',
            'image' => 'file-image',
            'video' => 'file-video',
            'audio' => 'file-audio',
            'code' => 'file-code',
            'default' => 'file',
        ];

        $type = 'default';
        foreach ($groups as $group => $extensions) {
            if (in_array($extension, $extensions, true)) {
                $type = $group;
                break;
            }
        }
        if ($type === 'default') {
            $mime = strtolower((string)($attachment['mime_type'] ?? ''));
            if (strpos($mime, 'image/') === 0) {
                $type = 'image';
            } elseif (strpos($mime, 'video/') === 0) {
                $type = 'video';
            } elseif (strpos($mime, 'audio/') === 0) {
                $type = 'audio';
            }
        }

        $bytes = max(0, (int)($attachment['file_size'] ?? 0));
        if ($bytes >= 1048576) {
            $formattedSize = round($bytes / 1048576, 1) . ' MB';
        } elseif ($bytes >= 1024) {
            $formattedSize = round($bytes / 1024, 1) . ' KB';
        } else {
            $formattedSize = $bytes . ' B';
        }

        $attachment['extension'] = $extension !== '' ? strtoupper($extension) : 'FILE';
        $attachment['icon_type'] = $type;
        $attachment['icon'] = $icons[$type];
        $attachment['formatted_size'] = $formattedSize;

        return $attachment;
    }

    // -------------------------------------------------------------------------
    // Analytics
    // -------------------------------------------------------------------------

    /** Record a view/download with the reader's tenant, so usage of global knowledge can be analysed per tenant. */
    public function recordView(int $itemId, ?int $userId, string $platform = 'web', string $action = 'view'): void
    {
        $tenantId = KnowledgeTenantScope::hasColumns() ? KnowledgeTenantScope::tenantId() : null;
        sql_query('INSERT INTO knowledge_views (' . (KnowledgeTenantScope::hasColumns() ? 'tenant_id, ' : '') . 'knowledge_item_id, user_id, platform, action, viewed_at) VALUES ('
            . (KnowledgeTenantScope::hasColumns() ? ($tenantId === null ? 'NULL' : $this->i($tenantId)) . ', ' : '')
            . $this->i($itemId) . ', '
            . ($userId !== null && $userId > 0 ? $this->i($userId) : 'NULL') . ', '
            . $this->q(in_array($platform, ['web', 'mobile', 'api'], true) ? $platform : 'web') . ', '
            . $this->q(in_array($action, ['view', 'download'], true) ? $action : 'view') . ', '
            . sql_get_current_date() . ')');
    }

    public function countViews(int $itemId): int
    {
        $res = sql_query("SELECT COUNT(*) AS total FROM knowledge_views kv WHERE kv.knowledge_item_id = " . $this->i($itemId) . " AND kv.action = 'view'"
            . $this->scopeAnd(KnowledgeTenantScope::viewsSql('kv')));
        if ($res && $row = sql_fetch_assoc($res)) {
            return (int)$row['total'];
        }

        return 0;
    }

    /** Aggregate preview analytics without multiplying view and attachment rows. */
    public function getItemAnalytics(int $itemId): array
    {
        // A tenant counts its own readers only; the per-file download counters are installation-wide.
        $views = KnowledgeTenantScope::viewsSql('kv');
        $downloads = $views === ''
            ? '(SELECT COALESCE(SUM(download_count), 0) FROM knowledge_attachments WHERE knowledge_item_id = ' . $this->i($itemId) . ') AS downloads, '
            : '(SELECT COUNT(*) FROM knowledge_views kv WHERE kv.knowledge_item_id = ' . $this->i($itemId) . " AND kv.action = 'download' AND " . $views . ') AS downloads, ';
        $res = sql_query('SELECT '
            . '(SELECT COUNT(*) FROM knowledge_views kv WHERE kv.knowledge_item_id = ' . $this->i($itemId) . " AND kv.action = 'view'" . $this->scopeAnd($views) . ') AS views, '
            . $downloads
            . '(SELECT MAX(kv.viewed_at) FROM knowledge_views kv WHERE kv.knowledge_item_id = ' . $this->i($itemId) . " AND kv.action = 'view'" . $this->scopeAnd($views) . ') AS last_viewed');
        $row = $res ? sql_fetch_assoc($res) : null;

        return [
            'views' => (int)($row['views'] ?? 0),
            'downloads' => (int)($row['downloads'] ?? 0),
            'last_viewed' => $row['last_viewed'] ?? null,
        ];
    }

    /**
     * @return array[]
     */
    public function getMostViewed(int $limit = 5): array
    {
        return $this->topItemsByAction('view', $limit);
    }

    /**
     * @return array[]
     */
    public function getMostDownloaded(int $limit = 5): array
    {
        if (KnowledgeTenantScope::viewsSql('kv') !== '') {
            return $this->topItemsByAction('download', $limit);
        }
        $rows = [];
        $res = sql_query('SELECT ki.id, ki.title, ki.type, SUM(ka.download_count) AS total_downloads '
            . 'FROM knowledge_attachments ka '
            . 'JOIN knowledge_items ki ON ki.id = ka.knowledge_item_id '
            . 'WHERE 1=1' . $this->scopeAnd($this->adminScope()) . ' '
            . 'GROUP BY ki.id, ki.title, ki.type '
            . 'HAVING SUM(ka.download_count) > 0 '
            . 'ORDER BY total_downloads DESC, ki.title ASC '
            . sql_get_limit($limit, 0, true));
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = [
                    'id' => (int)$row['id'],
                    'title' => (string)$row['title'],
                    'type' => (string)$row['type'],
                    'total' => (int)$row['total_downloads'],
                ];
            }
        }

        return $rows;
    }

    /**
     * Featured and recent items for the LMS home page.
     *
     * @return array[]
     */
    public function getFeatured(int $limit = 6): array
    {
        return $this->publicList('ki.is_featured = 1', $limit, 'ki.published_at DESC, ki.id DESC');
    }

    /**
     * @return array[]
     */
    public function getRecent(int $limit = 8): array
    {
        return $this->publicList('1=1', $limit, 'ki.updated_at DESC, ki.id DESC');
    }

    /**
     * @return array[]
     */
    public function getPopular(int $limit = 6): array
    {
        $rows = [];
        $res = sql_query('SELECT ki.id, ki.title, ki.type, ki.slug, ki.summary, ki.updated_at, c.name AS category_name, COUNT(kv.id) AS views '
            . 'FROM knowledge_items ki '
            . 'JOIN knowledge_views kv ON kv.knowledge_item_id = ki.id AND kv.action = ' . "'view' " . $this->scopeAnd(KnowledgeTenantScope::viewsSql('kv')) . ' '
            . 'LEFT JOIN knowledge_categories c ON c.id = ki.category_id '
            . 'WHERE 1=1' . $this->visibilitySql(true) . ' '
            . 'GROUP BY ki.id, ki.title, ki.type, ki.slug, ki.summary, ki.updated_at, c.name '
            . 'ORDER BY views DESC, ki.id DESC '
            . sql_get_limit($limit, 0, true));
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = [
                    'id' => (int)$row['id'],
                    'title' => (string)$row['title'],
                    'type' => (string)$row['type'],
                    'slug' => (string)$row['slug'],
                    'summary' => (string)($row['summary'] ?? ''),
                    'category_name' => (string)($row['category_name'] ?? ''),
                    'updated_at' => $row['updated_at'] ?? null,
                    'views' => (int)$row['views'],
                ];
            }
        }

        return $this->withTags($rows);
    }

    private function topItemsByAction(string $action, int $limit): array
    {
        $rows = [];
        $res = sql_query('SELECT ki.id, ki.title, ki.type, COUNT(kv.id) AS total_views '
            . 'FROM knowledge_views kv '
            . 'JOIN knowledge_items ki ON ki.id = kv.knowledge_item_id '
            . "WHERE kv.action = '" . ($action === 'download' ? 'download' : 'view') . "'"
            . $this->scopeAnd(KnowledgeTenantScope::viewsSql('kv')) . $this->scopeAnd($this->adminScope()) . ' '
            . 'GROUP BY ki.id, ki.title, ki.type '
            . 'ORDER BY total_views DESC, ki.title ASC '
            . sql_get_limit($limit, 0, true));
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = [
                    'id' => (int)$row['id'],
                    'title' => (string)$row['title'],
                    'type' => (string)$row['type'],
                    'total' => (int)$row['total_views'],
                ];
            }
        }

        return $rows;
    }

    private function publicList(string $extraWhere, int $limit, string $orderBy): array
    {
        $rows = [];
        $res = sql_query('SELECT ki.*, c.name AS category_name FROM knowledge_items ki '
            . 'LEFT JOIN knowledge_categories c ON c.id = ki.category_id '
            . 'WHERE ' . $extraWhere . $this->visibilitySql(true) . ' '
            . 'ORDER BY ' . $orderBy . ' '
            . sql_get_limit($limit, 0, true));
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $rows[] = $this->normalizeItemRow($row);
            }
        }

        return $this->withTags($rows);
    }

    /** Batch-enrich listing rows without introducing per-card tag queries. */
    private function withTags(array $rows): array
    {
        if (!$rows) {
            return [];
        }

        $tags = $this->getTagsForItems(array_map(static function (array $row): int {
            return (int)$row['id'];
        }, $rows));
        foreach ($rows as &$row) {
            $row['tags'] = $tags[(int)$row['id']] ?? [];
        }
        unset($row);

        return $rows;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public function slugify(string $text): string
    {
        $text = strip_tags($text);
        if (function_exists('iconv')) {
            $translit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($translit !== false && $translit !== '') {
                $text = $translit;
            }
        }
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim((string)$text, '-');
        $text = preg_replace('/-+/', '-', $text);

        return mb_substr((string)$text, 0, 180);
    }

    /**
     * Ensure slug uniqueness inside $table, appending -2, -3... when needed.
     */
    public function uniqueSlug(string $table, string $slug, int $excludeId): string
    {
        $candidate = $slug !== '' ? $slug : 'item';
        $suffix = 1;

        while (true) {
            $query = 'SELECT id FROM ' . $table . ' WHERE slug = ' . $this->q($candidate)
                . ($excludeId > 0 ? ' AND id != ' . $this->i($excludeId) : '');
            $res = sql_query($query);
            if (!$res || !sql_fetch_assoc($res)) {
                break;
            }
            ++$suffix;
            $candidate = $slug . '-' . $suffix;
        }

        return $candidate;
    }

    /**
     * Sanitize rich HTML with the Composer-provided htmLawed wrapper: removes scripts, unsafe
     * event handlers and javascript URLs while keeping normal formatting
     * markup (and safe media embeds) intact.
     */
    public function sanitizeHtml(string $html): string
    {
        $html = str_replace("\0", '', $html);
        if ($html === '') {
            return '';
        }
        $html = (string)preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $html);

        $config = [
            'safe' => 1,
            'balance' => 1,
            'comment' => 1,
            'cdata' => 1,
            'elements' => '*-script',
            'deny_attribute' => 'on*',
        ];

        return (string)\Htmlawed::filter($html, $config);
    }

    /**
     * Allow only http(s)/mailto URLs; blocks javascript:, data:, vbscript: etc.
     */
    public function sanitizeUrl(string $url): string
    {
        $url = trim(str_replace(['"', "'"], '', strip_tags($url)));
        if ($url === '') {
            return '';
        }

        if (preg_match('#^(https?://|mailto:)#i', $url)) {
            return $url;
        }

        return '';
    }

    /**
     * Convert a youtube/vimeo URL into an embeddable URL when possible.
     */
    public function videoEmbedUrl(string $url): ?string
    {
        $url = $this->sanitizeUrl($url);
        if ($url === '') {
            return null;
        }

        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
        $path = (string)(parse_url($url, PHP_URL_PATH) ?: '');
        if ($host === 'youtu.be' || substr($host, -9) === '.youtu.be') {
            $videoId = explode('/', trim($path, '/'))[0] ?? '';
            return preg_match('/^[A-Za-z0-9_\-]{6,}$/', $videoId) ? 'https://www.youtube.com/embed/' . $videoId : null;
        }
        if ($host === 'youtube.com' || substr($host, -12) === '.youtube.com') {
            parse_str((string)(parse_url($url, PHP_URL_QUERY) ?: ''), $query);
            $videoId = (string)($query['v'] ?? '');
            if ($videoId === '' && preg_match('#^/(?:embed|shorts)/([A-Za-z0-9_\-]{6,})#', $path, $match)) {
                $videoId = $match[1];
            }
            return preg_match('/^[A-Za-z0-9_\-]{6,}$/', $videoId) ? 'https://www.youtube.com/embed/' . $videoId : null;
        }
        if ($host === 'vimeo.com' || substr($host, -10) === '.vimeo.com') {
            if (preg_match('#/(\d+)#', $path, $match)) {
                return 'https://player.vimeo.com/video/' . $match[1];
            }
        }

        return null;
    }

    // -------------------------------------------------------------------------
    // AJAX search helpers
    // -------------------------------------------------------------------------

    /**
     * Search tags by name prefix for the autocomplete dropdown.
     */
    public function searchTags(string $q, int $limit = 15): array
    {
        $like = $this->like($q);
        $limit = max(1, $limit);

        $sql = "SELECT t.id, t.name, t.slug,
                       COUNT(kt.knowledge_item_id) AS usage_count
                FROM knowledge_tags t
                LEFT JOIN knowledge_item_tag kt ON kt.tag_id = t.id
                WHERE t.name LIKE $like" . $this->scopeAnd($this->tagPool(KnowledgeTenantScope::tenantId())) . "
                GROUP BY t.id, t.name, t.slug
                ORDER BY usage_count DESC, t.name ASC"
                . \sql_get_limit($limit, 0, true);

        $rows = [];
        $res = \sql_query($sql);
        while ($row = \sql_fetch_assoc($res)) {
            $rows[] = [
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'slug' => $row['slug'],
                'count' => (int)$row['usage_count'],
            ];
        }

        return $rows;
    }

    /**
     * Search knowledge items by title for the related-items selector.
     */
    public function searchItems(string $q, int $excludeId = 0, int $limit = 15): array
    {
        $like = $this->like($q);
        $limit = max(1, $limit);
        $edited = $excludeId > 0 ? $this->getWritableItem($excludeId) : null;
        $owner = $edited !== null ? KnowledgeTenantScope::ownerOf($edited) : KnowledgeTenantScope::newOwner(false);
        $scope = $this->scopeAnd(KnowledgeTenantScope::ownerReadSql('i', $owner)) . $this->scopeAnd($this->adminScope('i'));

        $sql = "SELECT i.id, i.title, i.type, i.status,
                       COALESCE(c.name, '') AS category
                FROM knowledge_items i
                LEFT JOIN knowledge_categories c ON c.id = i.category_id
                WHERE i.title LIKE $like
                  AND i.status IN ('published','draft')
                  AND i.id != " . $this->i($excludeId) . $scope . "
                ORDER BY i.title ASC"
                . \sql_get_limit($limit, 0, true);

        $rows = [];
        $res = \sql_query($sql);
        while ($row = \sql_fetch_assoc($res)) {
            $rows[] = [
                'id' => (int)$row['id'],
                'title' => $row['title'],
                'type' => $row['type'],
                'category' => $row['category'],
            ];
        }

        return $rows;
    }

    /**
     * Reorder content blocks by updating sort_order.
     */
    public function reorderContents(array $ids): bool
    {
        if (empty($ids)) {
            return true;
        }

        foreach ($ids as $position => $id) {
            $sql = "UPDATE knowledge_contents SET sort_order = " . $this->i($position)
                 . " WHERE id = " . $this->i($id) . $this->writableItemIn('knowledge_item_id');
            \sql_query($sql);
        }

        return true;
    }

    /** Items whose expiry date has passed. MySQL may hold zero dates; MSSQL cannot compare a DATE with them. */
    private function expiredCondition(string $alias = 'ki'): string
    {
        $zeroDates = isMssql() ? '' : " AND $alias.expiry_date != '0000-00-00 00:00:00' AND $alias.expiry_date != '0000-00-00'";

        return "$alias.expiry_date IS NOT NULL$zeroDates AND $alias.expiry_date < NOW()";
    }

    private function todaySql(): string
    {
        return isMssql() ? "CONVERT(date, GETDATE())" : 'CURDATE()';
    }

    private function like(string $value): string
    {
        // MSSQL LIKE has no backslash escape (and the driver doubles backslashes); use bracket classes there.
        $escaped = isMssql()
            ? str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $value)
            : str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);

        return $this->q('%' . $escaped . '%');
    }

    private function q(string $value): string
    {
        // Input arrays are globally passed through addslashes() by FilterInput;
        // remove that layer before the driver-level escape.
        return "'" . sql_escape_string(stripslashes($value)) . "'";
    }

    /**
     * Quoted nullable string.
     */
    private function qn(?string $value): string
    {
        if ($value === null || $value === '') {
            return 'NULL';
        }

        return $this->q($value);
    }

    private function i($value): string
    {
        return (string)(int)$value;
    }

    private function dateOrNull($value): ?string
    {
        if ($value === null || trim((string)$value) === '') {
            return null;
        }

        $converted = \Format::pickerToDb((string)$value, 'date');
        if ($converted === null) {
            return null;
        }

        $dt = \DateTime::createFromFormat('Y-m-d', substr($converted, 0, 10));
        if ($dt === false) {
            return null;
        }

        return $dt->format('Y-m-d');
    }
}
