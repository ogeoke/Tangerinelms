<?php
// Tenant isolation and Global Knowledge, against a real database through the LMS's own MySQL/MSSQL drivers.
//
//   KR_TEST_DB_TYPE=mysqli|mssql KR_TEST_DB_HOST=... KR_TEST_DB_USER=... KR_TEST_DB_PASS=... \
//       php plugins/KnowledgeRepository/tests/tenant_isolation.php
//
// Creates and finally drops a throwaway database (kr_tenant_test). It builds the 1.1.0 schema, applies the plugin's
// update.sql twice and install.sql once (the upgrade must be idempotent), runs the ownership migration, then checks
// what each kind of user can see and change through KnowledgeService - the layer the admin backend, the LMS, the
// REST API and the Knowledge Assistant all go through - and what the assistant retrieves. See docs/MULTITENANCY.md.

namespace {

define('IN_TANGERINE365', true);
define('_base_', dirname(__DIR__, 3));
define('_plugins_', _base_ . '/plugins');
define('_files_', sys_get_temp_dir() . '/kr_tenant_test_files');
define('ADMIN_GROUP_GODADMIN', '/framework/level/godadmin');
define('ADMIN_GROUP_ADMIN', '/framework/level/admin');

$type = getenv('KR_TEST_DB_TYPE') ?: '';
if (!in_array($type, ['mysqli', 'mssql'], true)) {
    exit("Set KR_TEST_DB_TYPE (mysqli|mssql), KR_TEST_DB_HOST, KR_TEST_DB_USER and KR_TEST_DB_PASS to run.\n");
}
const KR_TEST_DB = 'kr_tenant_test';

// ---- the environment the code asks about ------------------------------------------------------------
$GLOBALS['env'] = ['cloud' => true, 'user' => 0, 'db_type' => $type];
// users: idst => [tenant, level]
$GLOBALS['users'] = [
    1 => [null, ADMIN_GROUP_GODADMIN],   // base Super Admin
    2 => [null, ADMIN_GROUP_ADMIN],      // platform admin (not super)
    11 => [10, ADMIN_GROUP_GODADMIN],    // tenant A admin (tenant admins are god admins with a tenant)
    12 => [10, '/framework/level/user'], // tenant A learner
    21 => [20, ADMIN_GROUP_GODADMIN],    // tenant B admin
    22 => [20, '/framework/level/user'], // tenant B learner
];
function as_user(int $idst): void { $GLOBALS['env']['user'] = $idst; }
function isCloudInstance() { return $GLOBALS['env']['cloud']; }
function getDatabaseDriver() { return $GLOBALS['env']['db_type']; }
function isMssql() { return $GLOBALS['env']['db_type'] === 'mssql'; }
function logError($query, $exception = null)
{
    $GLOBALS['sql_errors'][] = ($exception ? $exception->getMessage() : '') . "\n  " . $query;
    if (getenv('KR_TEST_DEBUG')) {
        echo 'SQL error: ' . end($GLOBALS['sql_errors']) . "\n";
    }
}

class TenantContext
{
    public static function getTenantIdForUser(int $userId): ?int { return isCloudInstance() ? ($GLOBALS['users'][$userId][0] ?? null) : null; }
    public static function getTenantByOrgId(int $orgId): ?array { return in_array($orgId, [10, 20], true) ? ['orgId' => $orgId, 'tenant_id' => $orgId] : null; }
}
class Events { public static function trigger($event, $data = []) { return $data; } }
class Htmlawed { public static function filter($html, $config) { return $html; } }
class Format { public static function pickerToDb($value, $type) { return $value; } }

// ---- the database, through the LMS drivers ----------------------------------------------------------
function db() { return $GLOBALS['krdb']; }
function sql_query($query, $conn = false) { $r = db()->query($query); if ($r === false && getenv('KR_TEST_DEBUG')) { echo "SQL failed: $query\n"; } return $r; }
function sql_fetch_assoc($res) { return db()->fetch_assoc($res); }
function sql_fetch_row($res) { return db()->fetch_row($res); }
function sql_num_rows($res) { return db()->num_rows($res); }
function sql_insert_id($conn = false) { return db()->insert_id(); }
function sql_affected_rows($link = null) { return db()->affected_rows(); }
function sql_escape_string($value) { return db()->escape_string($value); }
function sql_start_transaction() { db()->start_transaction(); }
function sql_commit() { db()->commit(); }
function sql_rollback() { db()->rollback(); }
function sql_error() { return end($GLOBALS['sql_errors']) ?: ''; }
// copies of db/DbHelper.php (which reaches the connection through the session-bound DbConn::getInstance())
function sql_get_current_date(): string { return isMssql() ? 'GETDATE()' : 'NOW()'; }
function sql_get_limit($limit, $offset = 0, $pagination = false): string
{
    if (isMssql()) {
        return $offset === 0 && !$pagination ? " TOP $limit" : " OFFSET $offset ROWS FETCH NEXT $limit ROWS ONLY";
    }

    return $offset === 0 && !$pagination ? " LIMIT $limit" : " LIMIT $limit OFFSET $offset";
}
function sql_column_exists($tableName, $columnName): bool
{
    $res = sql_query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE " . (isMssql() ? 'TABLE_CATALOG' : 'TABLE_SCHEMA')
        . " = '" . KR_TEST_DB . "' AND TABLE_NAME = '" . $tableName . "' AND COLUMN_NAME = '" . $columnName . "'");
    $row = $res ? sql_fetch_assoc($res) : null;

    return $row && $row['COLUMN_NAME'] === $columnName;
}
/** PluginmanagerAdm::importSqlFile() */
function import_sql(string $content): bool
{
    $ok = true;
    $content = preg_replace('/--(.*)[^$]/', '', $content);
    foreach (preg_split("/;([\s]*)[\n\r]/", $content) as $sql) {
        if (trim($sql) !== '' && !sql_query(trim($sql))) {
            $ok = false;
        }
    }

    return $ok;
}

// ---- checks -----------------------------------------------------------------------------------------
$GLOBALS['passed'] = 0;
$GLOBALS['failed'] = [];
function check($condition, string $label): void
{
    if ($condition) {
        ++$GLOBALS['passed'];
    } else {
        $GLOBALS['failed'][] = $label;
        echo "FAIL: $label\n";
    }
}
function ids(array $rows): array { $ids = array_map(static function ($r) { return (int)($r['id'] ?? $r['knowledge_item_id']); }, $rows); sort($ids); return array_values(array_unique($ids)); }
function scalar(string $sql) { $r = sql_query($sql); $row = $r ? sql_fetch_assoc($r) : null; return $row ? reset($row) : null; }

}

namespace Tangerine365\lib {
    class Get
    {
        public static function cfg($name, $default = null) { return $name === 'db_type' ? $GLOBALS['env']['db_type'] : $default; }
        public static function sett($name, $default = null) { return $default; }
        public static function rel_path($name) { return ''; }
    }
    class Tangerine365User
    {
        private $idst;
        public function __construct(int $idst) { $this->idst = $idst; }
        public static function getCurrentUser() { return new self((int)$GLOBALS['env']['user']); }
        public function getIdSt() { return $this->idst; }
        public function getTenantId(): ?int { return \TenantContext::getTenantIdForUser($this->idst); }
        public function isTenantUser(): bool { return $this->getTenantId() !== null; }
        public function isSuperAdmin() { return ($GLOBALS['users'][$this->idst][1] ?? '') === ADMIN_GROUP_GODADMIN; }
    }
    class Forma
    {
        public static function getAclManager()
        {
            return new class() {
                public function getUserLevelId($idst) { return $GLOBALS['users'][(int)$idst][1] ?? false; }
            };
        }
    }
}

namespace {

use Plugin\KnowledgeRepository\KnowledgeService;
use Plugin\KnowledgeRepository\KnowledgeTenantMigration;
use Plugin\KnowledgeRepository\KnowledgeTenantScope;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\KnowledgeRepository\\';
    if (strpos($class, $prefix) === 0) {
        require_once _plugins_ . '/KnowledgeRepository/src/' . substr($class, strlen($prefix)) . '.php';
    }
});
// DbConn.php includes DbHelper.php, whose sql_* helpers reach the connection through the session; load the class
// alone and keep the helpers above, which talk to the test connection directly.
eval('?>' . str_replace("require_once 'DbHelper.php';", '', file_get_contents(_base_ . '/db/DbConn.php')));
require_once _base_ . '/db/drivers/Mysqli.php';
require_once _base_ . '/db/drivers/Mssql.php';
$GLOBALS['sql_errors'] = [];

$host = getenv('KR_TEST_DB_HOST');
$user = getenv('KR_TEST_DB_USER');
$pass = getenv('KR_TEST_DB_PASS');
$server = \Tangerine365\db\DbConn::getConnection($type, $host, $user, $pass, null);
$GLOBALS['krdb'] = $server;
sql_query(isMssql() ? "IF DB_ID('" . KR_TEST_DB . "') IS NOT NULL DROP DATABASE " . KR_TEST_DB : 'DROP DATABASE IF EXISTS ' . KR_TEST_DB);
if (!sql_query('CREATE DATABASE ' . KR_TEST_DB)) {
    exit("Could not create the test database:\n" . implode("\n", $GLOBALS['sql_errors']) . "\n");
}
$GLOBALS['krdb'] = \Tangerine365\db\DbConn::getConnection($type, $host, $user, $pass, KR_TEST_DB);

try {
    $dir = _plugins_ . '/KnowledgeRepository/db/' . $type;
    $install = file_get_contents($dir . '/install.sql');
    $marker = strpos($install, '-- Knowledge Repository 1.2.0');
    // ---------------------------------------------------------------- 1.1.0 schema and legacy data
    check(import_sql(substr($install, 0, $marker)), '1.1.0 schema created');
    sql_query('CREATE TABLE core_user (idst INT NOT NULL PRIMARY KEY, tenant_id INT NULL)');
    foreach ($GLOBALS['users'] as $idst => [$tenant]) {
        sql_query('INSERT INTO core_user (idst, tenant_id) VALUES (' . $idst . ', ' . ($tenant ?? 'NULL') . ')');
    }
    $now = sql_get_current_date();
    $legacyItem = static function (string $slug, ?int $createdBy, ?int $updatedBy, ?int $category, string $status = 'published') use ($now): int {
        sql_query("INSERT INTO knowledge_items (title, slug, type, summary, status, category_id, is_featured, created_by, updated_by, published_at, created_at, updated_at) VALUES ('"
            . ucfirst(str_replace('-', ' ', $slug)) . "', '$slug', 'general', 'Summary of $slug', '$status', " . ($category ?? 'NULL') . ', 0, '
            . ($createdBy ?? 'NULL') . ', ' . ($updatedBy ?? 'NULL') . ", $now, $now, $now)");

        return (int)scalar("SELECT id FROM knowledge_items WHERE slug = '$slug'");
    };
    $legacyCategory = static function (string $slug, ?int $parent = null) use ($now): int {
        sql_query("INSERT INTO knowledge_categories (parent_id, name, slug, status, sort_order, created_at) VALUES (" . ($parent ?? 'NULL') . ", '" . ucfirst($slug) . "', '$slug', 'active', 0, $now)");

        return (int)scalar("SELECT id FROM knowledge_categories WHERE slug = '$slug'");
    };
    $catParent = $legacyCategory('legacy-parent');
    $catShared = $legacyCategory('legacy-shared', $catParent);
    $catOnlyA = $legacyCategory('legacy-only-a');
    $catUnused = $legacyCategory('legacy-unused');
    $legacyA = $legacyItem('legacy-a-handbook', 11, 11, $catOnlyA);
    $legacyA2 = $legacyItem('legacy-a-shared-cat', 12, null, $catShared);
    $legacyB = $legacyItem('legacy-b-secret-plan', 21, 1, $catShared);
    $legacyPlatform = $legacyItem('legacy-platform-guide', 1, 1, null);
    $legacyUnknown = $legacyItem('legacy-unknown-author', null, null, null);
    $legacyAmbiguous = $legacyItem('legacy-ambiguous', 11, 21, null);
    sql_query("INSERT INTO knowledge_tags (name, slug, created_at) VALUES ('onlya', 'onlya', $now)");
    sql_query("INSERT INTO knowledge_tags (name, slug, created_at) VALUES ('sharedtag', 'sharedtag', $now)");
    $tagOnlyA = (int)scalar("SELECT id FROM knowledge_tags WHERE slug = 'onlya'");
    $tagShared = (int)scalar("SELECT id FROM knowledge_tags WHERE slug = 'sharedtag'");
    foreach ([[$legacyA, $tagOnlyA], [$legacyA, $tagShared], [$legacyB, $tagShared]] as [$item, $tag]) {
        sql_query("INSERT INTO knowledge_item_tag (knowledge_item_id, tag_id) VALUES ($item, $tag)");
    }
    sql_query("INSERT INTO knowledge_item_relations (knowledge_item_id, related_item_id, relation_type, created_at) VALUES ($legacyA, $legacyB, 'related', $now)");
    sql_query("INSERT INTO knowledge_views (knowledge_item_id, user_id, platform, action, viewed_at) VALUES ($legacyA, 12, 'web', 'view', $now)");

    // ---------------------------------------------------------------- upgrade
    $update = file_get_contents($dir . '/update.sql');
    check(import_sql($update), 'update.sql applies to a 1.1.0 database');
    check(import_sql($update), 'update.sql applies again (idempotent)');
    check(import_sql($install), 'install.sql applies to existing tables (idempotent)');
    check(KnowledgeTenantScope::hasColumns(), 'tenant columns exist after the upgrade');
    check((int)scalar('SELECT COUNT(*) FROM knowledge_items WHERE is_global = 1') === 0, 'no existing knowledge became global');
    check((int)scalar('SELECT COUNT(*) FROM knowledge_items') === 6, 'existing knowledge preserved');

    $dry = KnowledgeTenantMigration::run(false);
    check((int)scalar('SELECT COUNT(*) FROM knowledge_items WHERE tenant_id IS NOT NULL') === 0, 'migration dry run changes nothing');
    check(ids($dry['items_assigned']) === [$legacyA, $legacyA2, $legacyB], 'dry run reports the items it would assign');
    $report = KnowledgeTenantMigration::run(true);
    check((int)scalar("SELECT tenant_id FROM knowledge_items WHERE id = $legacyA") === 10, 'item created by a tenant A user belongs to tenant A');
    check((int)scalar("SELECT tenant_id FROM knowledge_items WHERE id = $legacyB") === 20, 'item created in tenant B and edited by platform staff belongs to tenant B');
    check(scalar("SELECT tenant_id FROM knowledge_items WHERE id = $legacyPlatform") === null, 'item created by platform staff stays with the platform');
    check(scalar("SELECT tenant_id FROM knowledge_items WHERE id = $legacyUnknown") === null, 'item with no known author stays with the platform');
    check(scalar("SELECT tenant_id FROM knowledge_items WHERE id = $legacyAmbiguous") === null && ids($report['items_ambiguous']) === [$legacyAmbiguous], 'ambiguous item is reported and not assigned');
    check((int)scalar("SELECT tenant_id FROM knowledge_categories WHERE id = $catOnlyA") === 10, 'category used only by tenant A belongs to tenant A');
    check((int)scalar("SELECT is_global FROM knowledge_categories WHERE id = $catShared") === 1 && (int)scalar("SELECT is_global FROM knowledge_categories WHERE id = $catParent") === 1, 'category shared by several tenants becomes global with its parent');
    check(scalar("SELECT tenant_id FROM knowledge_categories WHERE id = $catUnused") === null && (int)scalar("SELECT is_global FROM knowledge_categories WHERE id = $catUnused") === 0, 'unused category stays platform-private');
    check((int)scalar("SELECT tenant_id FROM knowledge_tags WHERE id = $tagOnlyA") === 10 && scalar("SELECT tenant_id FROM knowledge_tags WHERE id = $tagShared") === null, 'tags: exclusive one assigned, shared one kept in the platform pool');
    check((int)scalar('SELECT tenant_id FROM knowledge_views') === 10, 'recorded views get the reader\'s tenant');
    check($report['cross_owner_links'] === 1, 'cross-tenant related links are reported');
    KnowledgeTenantMigration::run(true);
    check((int)scalar('SELECT COUNT(*) FROM knowledge_items WHERE tenant_id IS NOT NULL') === 3, 'migration is safe to run again');
    check(KnowledgeTenantMigration::assignItem($legacyAmbiguous, 10) && (int)scalar("SELECT tenant_id FROM knowledge_items WHERE id = $legacyAmbiguous") === 10, 'administrator can assign an ambiguous item explicitly');

    $kr = KnowledgeService::getInstance();

    // ---------------------------------------------------------------- tenant A sees only its own
    as_user(11);
    $listA = ids($kr->listItems([], 0, 100)['rows']);
    check(in_array($legacyA, $listA, true) && !in_array($legacyB, $listA, true) && !in_array($legacyPlatform, $listA, true), 'tenant A admin lists its own knowledge only');
    check($kr->getItem($legacyB) === null && $kr->getItemDetail($legacyB) === null, 'tenant A cannot open tenant B knowledge by id');
    check($kr->getVisibleItem('legacy-b-secret-plan') === null, 'tenant A cannot open tenant B knowledge by slug');
    check(ids($kr->getRelated($legacyA)) === [], 'legacy link to tenant B knowledge is not shown');
    check($kr->search('secret', [], 0, 20, true)['total'] === 0 && $kr->search('secret', [], 0, 20, false)['total'] === 0, 'search does not leak tenant B knowledge');
    $save = $kr->saveItem(['id' => $legacyB, 'title' => 'Hijacked', 'type' => 'general', 'status' => 'draft', 'user_id' => 11]);
    check(!$save['ok'] && scalar("SELECT title FROM knowledge_items WHERE id = $legacyB") === 'Legacy b secret plan', 'tenant A cannot edit tenant B knowledge');
    check(empty($kr->setStatus($legacyB, 'archived')['ok']), 'tenant A cannot archive tenant B knowledge');
    check(!$kr->deleteItem($legacyB) && (int)scalar("SELECT COUNT(*) FROM knowledge_items WHERE id = $legacyB") === 1, 'tenant A cannot delete tenant B knowledge');
    $blockB = $kr->saveContent(['knowledge_item_id' => $legacyB, 'content_type' => 'html', 'title' => 'x']);
    check(!$blockB['ok'], 'tenant A cannot add content to tenant B knowledge');

    $created = $kr->saveItem(['title' => 'A onboarding', 'type' => 'sop', 'status' => 'published', 'user_id' => 11]);
    check($created['ok'] && (int)scalar('SELECT tenant_id FROM knowledge_items WHERE id = ' . $created['id']) === 10, 'new knowledge belongs to the creator\'s tenant');
    $itemA = (int)$created['id'];
    $forged = $kr->saveItem(['title' => 'Forged global', 'type' => 'general', 'status' => 'published', 'user_id' => 11, 'is_global' => true]);
    check(!$forged['ok'] && (int)scalar("SELECT COUNT(*) FROM knowledge_items WHERE title = 'Forged global'") === 0, 'tenant cannot create global knowledge with a forged request');
    $forged = $kr->saveItem(['id' => $itemA, 'title' => 'A onboarding', 'type' => 'sop', 'status' => 'published', 'user_id' => 11, 'is_global' => true]);
    check(!$forged['ok'] && (int)scalar("SELECT is_global FROM knowledge_items WHERE id = $itemA") === 0, 'tenant cannot make its knowledge global with a forged request');
    $blockA = $kr->saveContent(['knowledge_item_id' => $itemA, 'content_type' => 'faq', 'title' => 'FAQ']);
    check($blockA['ok'], 'tenant A adds content to its own knowledge');
    $kr->saveContent(['id' => $blockA['id'], 'knowledge_item_id' => $itemA, 'content_type' => 'faq', 'title' => 'FAQ', 'faq_items' => [['question' => 'How do I onboard?', 'answer' => 'Read the onboarding handbook.']]]);

    // ---------------------------------------------------------------- tags and categories
    $tagIdA = $kr->ensureTag('Payroll', 10);
    as_user(21);
    $tagIdB = $kr->ensureTag('Payroll', 20);
    check($tagIdA > 0 && $tagIdB > 0 && $tagIdA !== $tagIdB, 'tenants get separate tags with the same name');
    check(!in_array($tagIdA, ids($kr->listTags()), true) && !in_array($tagOnlyA, ids($kr->listTags()), true), 'tenant B does not list tenant A tags');
    check(!$kr->deleteTag($tagIdA) && $kr->searchTags('Payr') !== [] && ids($kr->searchTags('Payr')) === [$tagIdB], 'tenant B cannot delete tenant A tags and only finds its own');
    check(empty($kr->saveTag($tagIdA, 'Renamed')['ok']), 'tenant B cannot rename tenant A tags');
    check($kr->getCategory($catOnlyA) === null, 'tenant B cannot see tenant A categories');
    check(empty($kr->saveCategory(['id' => $catShared, 'name' => 'Changed'])['ok']), 'tenant B cannot edit a global category');
    $catB = $kr->saveCategory(['name' => 'B operations']);
    check(!empty($catB['ok']) && (int)scalar('SELECT tenant_id FROM knowledge_categories WHERE id = ' . $catB['id']) === 20, 'new category belongs to the creator\'s tenant');
    as_user(11);
    check($kr->getCategory((int)$catB['id']) === null, 'tenant A cannot see tenant B categories');
    $badCat = $kr->saveItem(['id' => $itemA, 'title' => 'A onboarding', 'type' => 'sop', 'status' => 'published', 'category_id' => $catB['id'], 'user_id' => 11]);
    check(!$badCat['ok'], 'tenant A cannot file knowledge under a tenant B category');
    $kr->syncItemTags($itemA, ['Payroll', (string)$tagIdB]);
    check(ids($kr->getTagsForItem($itemA)) === [$tagIdA], 'tags are taken from the owner\'s pool, another tenant\'s tag ids are ignored');

    // ---------------------------------------------------------------- Global Knowledge
    as_user(1);
    $global = $kr->saveItem(['title' => 'Global security policy', 'type' => 'policy', 'status' => 'draft', 'category_id' => $catShared, 'user_id' => 1, 'is_global' => true]);
    check($global['ok'] && (int)scalar('SELECT is_global FROM knowledge_items WHERE id = ' . $global['id']) === 1 && scalar('SELECT tenant_id FROM knowledge_items WHERE id = ' . $global['id']) === null, 'super admin creates global knowledge');
    $globalId = (int)$global['id'];
    $badGlobal = $kr->saveItem(['title' => 'Global in private category', 'type' => 'policy', 'status' => 'draft', 'category_id' => $catUnused, 'user_id' => 1, 'is_global' => true]);
    check(!$badGlobal['ok'], 'global knowledge must use a global category');
    $convert = $kr->saveItem(['id' => $legacyA, 'title' => 'Legacy a handbook', 'type' => 'general', 'status' => 'published', 'user_id' => 1, 'is_global' => true]);
    check(!$convert['ok'] && (int)scalar("SELECT is_global FROM knowledge_items WHERE id = $legacyA") === 0, 'tenant-owned knowledge cannot be turned global (no tenant content exposed)');
    check(!empty($kr->syncRelations($globalId, [$legacyA])['errors']) && $kr->getRelated($globalId) === [], 'global knowledge cannot reference tenant knowledge');
    check(ids($kr->listItems(['scope' => 'global'], 0, 100)['rows']) === [$globalId], 'super admin filters Global Knowledge');
    check(!in_array($globalId, ids($kr->listItems(['scope' => 'tenant'], 0, 100)['rows']), true) && in_array($legacyB, ids($kr->listItems(['scope' => 'tenant'], 0, 100)['rows']), true), 'super admin filters Tenant Knowledge');
    $globalBlock = $kr->saveContent(['knowledge_item_id' => $globalId, 'content_type' => 'html', 'title' => 'Body']);
    $kr->saveContent(['id' => $globalBlock['id'], 'knowledge_item_id' => $globalId, 'content_type' => 'html', 'title' => 'Body', 'content' => '<p>Rotate passwords every 90 days.</p>']);
    $globalAttachment = $kr->addAttachment(['knowledge_item_id' => $globalId, 'original_filename' => 'policy.pdf', 'stored_filename' => 'kr_x_policy.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'storage_path' => '/appLms/knowledgerepo/' . $globalId]);
    $privateAttachmentB = $kr->addAttachment(['knowledge_item_id' => $legacyB, 'original_filename' => 'secret.pdf', 'stored_filename' => 'kr_y_secret.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'storage_path' => '/appLms/knowledgerepo/' . $legacyB]);
    check($globalAttachment > 0 && $privateAttachmentB > 0, 'super admin manages attachments');

    as_user(11);
    check($kr->getItem($globalId) === null && !in_array($globalId, ids($kr->listItems([], 0, 100)['rows']), true), 'draft global knowledge is hidden from tenants');
    as_user(1);
    check(!empty($kr->setStatus($globalId, 'published')['ok']), 'super admin publishes global knowledge');

    foreach ([11 => 'tenant A', 21 => 'tenant B'] as $viewer => $label) {
        as_user($viewer);
        check($kr->getVisibleItem($globalId) !== null && in_array($globalId, ids($kr->search('security', [], 0, 20, true)['rows']), true), "$label sees published global knowledge");
        $read = $kr->getItem($globalId);
        check($read !== null && $read['is_global'] === 1 && $read['can_edit'] === 0, "$label gets global knowledge read-only");
        check($kr->getWritableItem($globalId) === null, "$label cannot write global knowledge");
        $edit = $kr->saveItem(['id' => $globalId, 'title' => 'Tenant edit', 'type' => 'policy', 'status' => 'published', 'user_id' => $viewer]);
        check(!$edit['ok'] && scalar("SELECT title FROM knowledge_items WHERE id = $globalId") === 'Global security policy', "$label cannot edit global knowledge");
        check(empty($kr->setStatus($globalId, 'archived')['ok']) && !$kr->deleteItem($globalId), "$label cannot archive or delete global knowledge");
        $unglobal = $kr->saveItem(['id' => $globalId, 'title' => 'Global security policy', 'type' => 'policy', 'status' => 'published', 'user_id' => $viewer, 'is_global' => false]);
        check(!$unglobal['ok'] && (int)scalar("SELECT is_global FROM knowledge_items WHERE id = $globalId") === 1, "$label cannot remove the global designation");
        check(!$kr->saveContent(['id' => $globalBlock['id'], 'knowledge_item_id' => $globalId, 'content_type' => 'html', 'title' => 'Body', 'content' => '<p>Changed</p>'])['ok'] && !$kr->deleteContent($globalBlock['id']), "$label cannot change global content blocks");
        check($kr->deleteAttachment($globalAttachment) === null && $kr->addAttachment(['knowledge_item_id' => $globalId, 'original_filename' => 'x', 'stored_filename' => 'x', 'storage_path' => 'x']) === 0, "$label cannot change global attachments");
        $kr->syncItemTags($globalId, ['tenant-tag']);
        check(ids($kr->getTagsForItem($globalId)) === [], "$label cannot change global tags");
        check($kr->getAttachment($globalAttachment) !== null, "$label can download global attachments");
    }
    as_user(11);
    check($kr->getAttachment($privateAttachmentB) === null && $kr->getAttachmentsForItem($legacyB) === [], 'tenant A cannot reach tenant B attachments by id');
    check($kr->deleteAttachment($privateAttachmentB) === null, 'tenant A cannot delete tenant B attachments');
    $rel = $kr->syncRelations($itemA, [$legacyB, $globalId]);
    check(!$rel['ok'] && ids($kr->getRelated($itemA)) === [$globalId], 'tenant knowledge may reference global knowledge but never another tenant\'s');
    check(ids($kr->searchItems('Legacy', $itemA)) !== [] && !in_array($legacyB, ids($kr->searchItems('', $itemA)), true), 'related-item picker offers only the tenant\'s own and global knowledge');
    $statsA = $kr->getStats('tenant');
    check($statsA['total'] === 4 && $statsA['global_available'] === 1, 'tenant dashboard counts its own knowledge and reports global apart');
    check($kr->getStats('global')['total'] === 1, 'tenant dashboard global filter');

    // ---------------------------------------------------------------- views per tenant
    as_user(12);
    $kr->recordView($globalId, 12);
    as_user(22);
    $kr->recordView($globalId, 22);
    $kr->recordView($globalId, 22);
    as_user(11);
    check($kr->getItemAnalytics($globalId)['views'] === 1, 'tenant A sees only its own readers of global knowledge');
    as_user(1);
    check($kr->getItemAnalytics($globalId)['views'] === 3, 'super admin sees platform-wide usage');

    // ---------------------------------------------------------------- expired / archived global
    as_user(1);
    $expired = $kr->saveItem(['title' => 'Expired global notice', 'type' => 'general', 'status' => 'published', 'user_id' => 1, 'is_global' => true, 'expiry_date' => '2020-01-01']);
    $archived = $kr->saveItem(['title' => 'Archived global notice', 'type' => 'general', 'status' => 'archived', 'user_id' => 1, 'is_global' => true]);
    as_user(12);
    check($kr->getVisibleItem((int)$expired['id']) === null && $kr->getVisibleItem((int)$archived['id']) === null, 'expired and archived global knowledge hidden from tenant users');
    as_user(11);
    check($kr->getItem((int)$archived['id']) === null, 'archived global knowledge hidden from tenant admins');

    // ---------------------------------------------------------------- Knowledge Assistant retrieval
    require_once _plugins_ . '/KnowledgeAssistant/src/Retrieval/KnowledgeRetrieverInterface.php';
    require_once _plugins_ . '/KnowledgeAssistant/src/Retrieval/DatabaseKnowledgeRetriever.php';
    $chunksDdl = isMssql()
        ? 'CREATE TABLE knowledge_chat_chunks (id INT IDENTITY(1,1) PRIMARY KEY, knowledge_item_id INT NOT NULL, content_id INT NULL, faq_item_id INT NULL, attachment_id INT NULL, chunk_type NVARCHAR(32) NOT NULL, title NVARCHAR(255) NOT NULL, content NVARCHAR(MAX) NOT NULL, content_hash NVARCHAR(64) NOT NULL, metadata_json NVARCHAR(MAX) NULL, sort_order INT NOT NULL DEFAULT 0)'
        : 'CREATE TABLE knowledge_chat_chunks (id INT AUTO_INCREMENT PRIMARY KEY, knowledge_item_id INT NOT NULL, content_id INT NULL, faq_item_id INT NULL, attachment_id INT NULL, chunk_type VARCHAR(32) NOT NULL, title VARCHAR(255) NOT NULL, content LONGTEXT NOT NULL, content_hash CHAR(64) NOT NULL, metadata_json LONGTEXT NULL, sort_order INT NOT NULL DEFAULT 0)';
    sql_query($chunksDdl);
    $draftGlobal = $kr->saveItem(['title' => 'Draft global password memo', 'type' => 'general', 'status' => 'draft', 'user_id' => 1, 'is_global' => true]);
    foreach ([$itemA => 'A password reset steps', $legacyB => 'B password vault location', $globalId => 'Global password rotation', (int)$draftGlobal['id'] => 'Draft password memo'] as $item => $text) {
        sql_query("INSERT INTO knowledge_chat_chunks (knowledge_item_id, chunk_type, title, content, content_hash, metadata_json, sort_order) VALUES ($item, 'item_summary', '$text', '$text', 'h', '{}', 0)");
    }
    as_user(0); // the retriever takes the asking user explicitly (session user irrelevant, e.g. REST)
    $retriever = new \Plugin\KnowledgeAssistant\Retrieval\DatabaseKnowledgeRetriever();
    check(ids($retriever->search('password', 12)) === [$itemA, $globalId], 'assistant retrieves tenant A and published global knowledge for a tenant A learner');
    check(ids($retriever->search('password', 22)) === [$legacyB, $globalId], 'assistant never retrieves another tenant\'s or draft knowledge');

    // ---------------------------------------------------------------- REST: identity from the token user
    as_user(0);
    $restRows = KnowledgeTenantScope::asUser(22, static function () use ($kr) { return ids($kr->listItems(['public_only' => 1], 0, 100)['rows']); });
    check(in_array($legacyB, $restRows, true) && !in_array($itemA, $restRows, true) && in_array($globalId, $restRows, true), 'REST requests are scoped to the token user\'s tenant');

    // ---------------------------------------------------------------- Enterprise (not cloud): unchanged behaviour
    $GLOBALS['env']['cloud'] = false;
    as_user(11);
    check(in_array($legacyB, ids($kr->listItems([], 0, 100)['rows']), true) && $kr->getWritableItem($legacyB) !== null, 'enterprise: single repository, every admin sees and edits everything');
    check(!KnowledgeTenantScope::canManageGlobal(), 'enterprise: no Global Knowledge controls');
    $ent = $kr->saveItem(['title' => 'Enterprise item', 'type' => 'general', 'status' => 'published', 'user_id' => 11]);
    check($ent['ok'] && scalar('SELECT tenant_id FROM knowledge_items WHERE id = ' . $ent['id']) === null, 'enterprise: knowledge is created without a tenant');
    check(!$kr->saveItem(['title' => 'Enterprise global', 'type' => 'general', 'status' => 'draft', 'user_id' => 1, 'is_global' => true])['ok'], 'enterprise: global designation refused');
    check($kr->search('Enterprise', [], 0, 20, true)['total'] === 1, 'enterprise: search works');
} catch (\Throwable $e) {
    check(false, 'unexpected ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
} finally {
    $GLOBALS['krdb'] = $server;
    if (isMssql()) {
        sql_query('USE master');
        sql_query('ALTER DATABASE ' . KR_TEST_DB . ' SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
    }
    sql_query('DROP DATABASE ' . KR_TEST_DB);
}

printf("%s: %d passed, %d failed\n", $type, $GLOBALS['passed'], count($GLOBALS['failed']));
if ($GLOBALS['failed'] && getenv('KR_TEST_DEBUG')) {
    echo implode("\n", array_slice($GLOBALS['sql_errors'], 0, 20)), "\n";
}
exit($GLOBALS['failed'] ? 1 : 0);
}
