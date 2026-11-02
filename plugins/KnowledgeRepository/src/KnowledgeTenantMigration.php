<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2024 (Tangerine365)
 * https://www.tangerine365.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\KnowledgeRepository;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Gives knowledge created before tenant ownership existed (1.2.0) an owner, only where the data proves it.
 *
 *  - an item belongs to the tenant of the user who created it; when the last editor belongs to a different
 *    tenant the item is ambiguous and stays with the platform (reported); an item with no known tenant creator
 *    stays with the platform. Nothing ever becomes global knowledge.
 *  - a category used only by one tenant's items becomes that tenant's; a category used by several owners (it
 *    was shared by everyone before) becomes a global category, with its parents, so every tenant keeps it;
 *    unused categories stay with the platform.
 *  - a tag used only by one tenant's items becomes that tenant's; shared tags stay in the platform pool and are
 *    copied into a tenant's own pool the next time one of its items is saved.
 *  - recorded views get the reader's tenant.
 *  - links between items of different owners are kept but no longer shown (reported), so an item assigned to
 *    the right tenant later gets them back.
 *
 * Safe to run again: it only touches rows that still have the pre-1.2.0 shape (no owner). Runs on the plugin
 * update and from tools/tenant_ownership.php, which also assigns items explicitly.
 */
final class KnowledgeTenantMigration
{
    /** @return array report; with $apply false nothing is changed */
    public static function run(bool $apply = true): array
    {
        $report = ['applied' => $apply, 'skipped' => null, 'items_assigned' => [], 'items_ambiguous' => [], 'items_platform' => [],
            'categories_assigned' => [], 'categories_global' => [], 'tags_assigned' => [], 'views_assigned' => 0, 'cross_owner_links' => 0];
        if (!KnowledgeTenantScope::hasColumns()) {
            $report['skipped'] = 'The tenant columns are missing: run the plugin update first.';

            return $report;
        }
        if (!sql_column_exists('core_user', 'tenant_id')) {
            $report['skipped'] = 'Users have no tenant on this installation: all knowledge stays with the platform.';

            return $report;
        }

        return KnowledgeTenantScope::system(static function () use ($apply, $report): array {
            self::items($apply, $report);
            self::categories($apply, $report);
            self::tags($apply, $report);
            self::views($apply, $report);
            $report['cross_owner_links'] = self::count('SELECT COUNT(*) AS total FROM knowledge_item_relations r '
                . 'JOIN knowledge_items s ON s.id = r.knowledge_item_id JOIN knowledge_items t ON t.id = r.related_item_id '
                . 'WHERE t.is_global = 0 AND ((s.tenant_id IS NULL AND t.tenant_id IS NOT NULL) OR (s.tenant_id IS NOT NULL AND t.tenant_id IS NULL) '
                . 'OR s.tenant_id <> t.tenant_id OR (s.is_global = 1 AND t.is_global = 0))');

            return $report;
        });
    }

    /** Assign an item explicitly (administrator decision for an ambiguous item). Returns false when it cannot. */
    public static function assignItem(int $itemId, int $tenantId): bool
    {
        if ($itemId <= 0 || $tenantId <= 0 || !KnowledgeTenantScope::hasColumns() || \TenantContext::getTenantByOrgId($tenantId) === null) {
            return false;
        }

        // global knowledge is never moved into a tenant
        return (bool)sql_query('UPDATE knowledge_items SET tenant_id = ' . $tenantId . ' WHERE id = ' . $itemId . ' AND is_global = 0')
            && sql_affected_rows() > 0;
    }

    private static function items(bool $apply, array &$report): void
    {
        $res = sql_query('SELECT ki.id, ki.title, cu.tenant_id AS creator_tenant, uu.tenant_id AS editor_tenant FROM knowledge_items ki '
            . 'LEFT JOIN core_user cu ON cu.idst = ki.created_by LEFT JOIN core_user uu ON uu.idst = ki.updated_by '
            . 'WHERE ki.tenant_id IS NULL AND ki.is_global = 0 ORDER BY ki.id');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $id = (int)$row['id'];
            $creator = (int)($row['creator_tenant'] ?? 0);
            $editor = (int)($row['editor_tenant'] ?? 0);
            $entry = ['id' => $id, 'title' => (string)$row['title']];
            if ($creator <= 0) {
                $report['items_platform'][] = $entry;
            } elseif ($editor > 0 && $editor !== $creator) {
                $report['items_ambiguous'][] = $entry + ['creator_tenant' => $creator, 'editor_tenant' => $editor];
            } else {
                $report['items_assigned'][] = $entry + ['tenant_id' => $creator];
                if ($apply) {
                    sql_query('UPDATE knowledge_items SET tenant_id = ' . $creator . ' WHERE id = ' . $id . ' AND tenant_id IS NULL AND is_global = 0');
                }
            }
        }
    }

    private static function categories(bool $apply, array &$report): void
    {
        $owners = self::owners('SELECT DISTINCT ki.category_id AS record_id, ki.tenant_id, ki.is_global FROM knowledge_items ki '
            . 'JOIN knowledge_categories c ON c.id = ki.category_id WHERE c.tenant_id IS NULL AND c.is_global = 0', $apply, $report);
        $parents = [];
        $res = sql_query('SELECT id, parent_id, name FROM knowledge_categories');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $parents[(int)$row['id']] = ['parent' => (int)$row['parent_id'], 'name' => (string)$row['name']];
        }
        foreach ($owners as $categoryId => $set) {
            $name = $parents[$categoryId]['name'] ?? '';
            if (count($set) === 1 && is_int(key($set))) {
                $tenant = (int)key($set);
                $report['categories_assigned'][] = ['id' => $categoryId, 'name' => $name, 'tenant_id' => $tenant];
                if ($apply) {
                    sql_query('UPDATE knowledge_categories SET tenant_id = ' . $tenant . ' WHERE id = ' . $categoryId . ' AND tenant_id IS NULL AND is_global = 0');
                }
                continue;
            }
            if (count($set) === 1) {
                continue; // platform only
            }
            // shared by several owners: keep it for everyone, parents included
            for ($id = $categoryId, $guard = 0; $id > 0 && isset($parents[$id]) && $guard < 100; $id = $parents[$id]['parent'], ++$guard) {
                $report['categories_global'][$id] = ['id' => $id, 'name' => $parents[$id]['name']];
                if ($apply) {
                    sql_query('UPDATE knowledge_categories SET is_global = 1 WHERE id = ' . $id . ' AND tenant_id IS NULL');
                }
            }
        }
        $report['categories_global'] = array_values($report['categories_global']);
    }

    private static function tags(bool $apply, array &$report): void
    {
        $owners = self::owners('SELECT DISTINCT kit.tag_id AS record_id, ki.tenant_id, ki.is_global FROM knowledge_item_tag kit '
            . 'JOIN knowledge_items ki ON ki.id = kit.knowledge_item_id JOIN knowledge_tags t ON t.id = kit.tag_id WHERE t.tenant_id IS NULL', $apply, $report);
        foreach ($owners as $tagId => $set) {
            if (count($set) === 1 && is_int(key($set))) {
                $tenant = (int)key($set);
                $report['tags_assigned'][] = ['id' => $tagId, 'tenant_id' => $tenant];
                if ($apply) {
                    sql_query('UPDATE knowledge_tags SET tenant_id = ' . $tenant . ' WHERE id = ' . $tagId . ' AND tenant_id IS NULL');
                }
            }
        }
    }

    private static function views(bool $apply, array &$report): void
    {
        $where = 'WHERE kv.tenant_id IS NULL AND EXISTS (SELECT 1 FROM core_user cu WHERE cu.idst = kv.user_id AND cu.tenant_id > 0)';
        $report['views_assigned'] = self::count('SELECT COUNT(*) AS total FROM knowledge_views kv ' . $where);
        if ($apply && $report['views_assigned'] > 0) {
            sql_query('UPDATE knowledge_views SET tenant_id = (SELECT cu.tenant_id FROM core_user cu WHERE cu.idst = knowledge_views.user_id) '
                . 'WHERE tenant_id IS NULL AND EXISTS (SELECT 1 FROM core_user cu WHERE cu.idst = knowledge_views.user_id AND cu.tenant_id > 0)');
        }
    }

    /**
     * Owners of the items using each record: [record_id => [tenant_id|'platform' => true]]. In a dry run, items
     * that would be assigned count with their future tenant.
     */
    private static function owners(string $sql, bool $apply, array $report): array
    {
        $pending = [];
        if (!$apply) {
            foreach ($report['items_assigned'] as $item) {
                $pending[$item['id']] = $item['tenant_id'];
            }
            $sql = str_replace('SELECT DISTINCT ', 'SELECT DISTINCT ki.id AS item_id, ', $sql);
        }
        $owners = [];
        $res = sql_query($sql);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $tenant = (int)($row['tenant_id'] ?? 0);
            if ($tenant <= 0 && isset($row['item_id'], $pending[(int)$row['item_id']])) {
                $tenant = $pending[(int)$row['item_id']];
            }
            $owners[(int)$row['record_id']][$tenant > 0 ? $tenant : (!empty($row['is_global']) ? 'global' : 'platform')] = true;
        }

        return $owners;
    }

    private static function count(string $sql): int
    {
        $res = sql_query($sql);
        $row = $res ? sql_fetch_assoc($res) : null;

        return (int)($row['total'] ?? 0);
    }
}
