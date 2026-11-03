<?php
// Tenant isolation of the Knowledge Assistant's admin analytics, against a real database through the LMS's own
// MySQL/MSSQL drivers (same harness as plugins/KnowledgeRepository/tests/tenant_isolation.php).
//
//   KR_TEST_DB_TYPE=mysqli|mssql KR_TEST_DB_HOST=... KR_TEST_DB_USER=... KR_TEST_DB_PASS=... \
//       php plugins/KnowledgeAssistant/tests/tenant_isolation.php
//
// Creates and finally drops a throwaway database (ka_tenant_test). It builds the 1.4.0 knowledge-gap table, applies
// update.sql twice and install.sql once (the upgrade must be idempotent), then checks what a tenant admin, the base
// Super Admin and an Enterprise installation see in the conversations, the dashboard and the knowledge gaps.
// Not a PHPUnit test (the file name keeps it out of the suite).

namespace {

define('IN_TANGERINE365', true);
define('_base_', dirname(__DIR__, 3));
define('_plugins_', _base_ . '/plugins');
define('ADMIN_GROUP_GODADMIN', '/framework/level/godadmin');
define('ADMIN_GROUP_ADMIN', '/framework/level/admin');

$type = getenv('KR_TEST_DB_TYPE') ?: '';
if (!in_array($type, ['mysqli', 'mssql'], true)) {
    exit("Set KR_TEST_DB_TYPE (mysqli|mssql), KR_TEST_DB_HOST, KR_TEST_DB_USER and KR_TEST_DB_PASS to run.\n");
}
const KA_TEST_DB = 'ka_tenant_test';

// ---- the environment the code asks about ------------------------------------------------------------
$GLOBALS['env'] = ['cloud' => true, 'user' => 0, 'db_type' => $type];
// users: idst => [tenant, level]
$GLOBALS['users'] = [
    1 => [null, ADMIN_GROUP_GODADMIN],   // base Super Admin
    2 => [null, ADMIN_GROUP_ADMIN],      // platform admin (not super)
    11 => [10, ADMIN_GROUP_GODADMIN],    // tenant A admin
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
}
class Events { public static function trigger($event, $data = []) { return $data; } }

// ---- the database, through the LMS drivers ----------------------------------------------------------
function db() { return $GLOBALS['kadb']; }
function sql_query($query, $conn = false) { $r = db()->query($query); if ($r === false && getenv('KR_TEST_DEBUG')) { echo "SQL failed: $query\n"; } return $r; }
function sql_fetch_assoc($res) { return db()->fetch_assoc($res); }
function sql_insert_id($conn = false) { return db()->insert_id(); }
function sql_affected_rows($link = null) { return db()->affected_rows(); }
function sql_escape_string($value) { return db()->escape_string($value); }
function sql_start_transaction() { db()->start_transaction(); }
function sql_commit() { db()->commit(); }
function sql_rollback() { db()->rollback(); }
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
        . " = '" . KA_TEST_DB . "' AND TABLE_NAME = '" . $tableName . "' AND COLUMN_NAME = '" . $columnName . "'");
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
function ids(array $rows): array { $ids = array_map(static function ($r) { return (int)$r['id']; }, $rows); sort($ids); return $ids; }
function scalar(string $sql) { $r = sql_query($sql); $row = $r ? sql_fetch_assoc($r) : null; return $row ? reset($row) : null; }

}

namespace Tangerine365\lib {
    class Get
    {
        public static function cfg($name, $default = null) { return $name === 'db_type' ? $GLOBALS['env']['db_type'] : $default; }
        public static function sett($name, $default = null) { return $default; }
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

use Plugin\KnowledgeAssistant\Analytics\KnowledgeAssistantDashboardService;
use Plugin\KnowledgeAssistant\Analytics\KnowledgeUnansweredQuestionService;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatConversationService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeUnansweredQuestionRepository;

spl_autoload_register(static function (string $class): void {
    foreach (['Plugin\\KnowledgeRepository\\' => 'KnowledgeRepository', 'Plugin\\KnowledgeAssistant\\' => 'KnowledgeAssistant'] as $prefix => $plugin) {
        if (strpos($class, $prefix) === 0) {
            require_once _plugins_ . '/' . $plugin . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        }
    }
});
eval('?>' . str_replace("require_once 'DbHelper.php';", '', file_get_contents(_base_ . '/db/DbConn.php')));
require_once _base_ . '/db/drivers/Mysqli.php';
require_once _base_ . '/db/drivers/Mssql.php';
$GLOBALS['sql_errors'] = [];

$host = getenv('KR_TEST_DB_HOST');
$user = getenv('KR_TEST_DB_USER');
$pass = getenv('KR_TEST_DB_PASS');
$server = \Tangerine365\db\DbConn::getConnection($type, $host, $user, $pass, null);
$GLOBALS['kadb'] = $server;
sql_query(isMssql() ? "IF DB_ID('" . KA_TEST_DB . "') IS NOT NULL DROP DATABASE " . KA_TEST_DB : 'DROP DATABASE IF EXISTS ' . KA_TEST_DB);
if (!sql_query('CREATE DATABASE ' . KA_TEST_DB)) {
    exit("Could not create the test database:\n" . implode("\n", $GLOBALS['sql_errors']) . "\n");
}
$GLOBALS['kadb'] = \Tangerine365\db\DbConn::getConnection($type, $host, $user, $pass, KA_TEST_DB);

try {
    // ---------------------------------------------------------------- schema: KR 1.2.0, KA 1.4.0 gaps table
    check(import_sql(file_get_contents(_plugins_ . '/KnowledgeRepository/db/' . $type . '/install.sql')), 'Knowledge Repository schema created');
    $dir = _plugins_ . '/KnowledgeAssistant/db/' . $type;
    $install = file_get_contents($dir . '/install.sql');
    $update = file_get_contents($dir . '/update.sql');
    check(import_sql($install), 'assistant schema created');
    sql_query('DROP TABLE knowledge_chat_unanswered');
    check(import_sql(substr($update, 0, strpos($update, '-- 1.5.0'))), '1.4.0 knowledge-gap table created');
    sql_query('CREATE TABLE core_user (idst INT NOT NULL PRIMARY KEY, userid VARCHAR(255) NULL, firstname VARCHAR(255) NULL, lastname VARCHAR(255) NULL, tenant_id INT NULL)');
    foreach ($GLOBALS['users'] as $idst => [$tenant]) {
        sql_query('INSERT INTO core_user (idst, userid, tenant_id) VALUES (' . $idst . ", '/u$idst', " . ($tenant ?? 'NULL') . ')');
    }
    $now = sql_get_current_date();
    sql_query("INSERT INTO knowledge_chat_unanswered (normalized_question, sample_question, occurrence_count, last_confidence_level, first_seen_at, last_seen_at, status, created_at, updated_at) VALUES ('legacy gap', 'Legacy gap?', 4, 'none', $now, $now, 'open', $now, $now)");

    // ---------------------------------------------------------------- upgrade
    check(import_sql($update), 'update.sql applies to a 1.4.0 database');
    check(import_sql($update), 'update.sql applies again (idempotent)');
    check(import_sql($install), 'install.sql applies to existing tables (idempotent)');
    check(sql_column_exists('knowledge_chat_unanswered', 'tenant_id'), 'knowledge gaps have a tenant column');
    check((int)scalar("SELECT tenant_id FROM knowledge_chat_unanswered WHERE normalized_question = 'legacy gap'") === 0, 'gaps recorded before the upgrade belong to the main site');
    $gapInsert = static function (int $tenant, string $question) use ($now) {
        return sql_query("INSERT INTO knowledge_chat_unanswered (tenant_id, normalized_question, sample_question, occurrence_count, last_confidence_level, first_seen_at, last_seen_at, status, created_at, updated_at) VALUES ($tenant, '$question', '$question', 1, 'none', $now, $now, 'open', $now, $now)");
    };
    check($gapInsert(99, 'unique probe') && !$gapInsert(99, 'unique probe') && $gapInsert(98, 'unique probe'), 'a question is unique per tenant, not per installation');
    sql_query("DELETE FROM knowledge_chat_unanswered WHERE normalized_question = 'unique probe'");

    // ---------------------------------------------------------------- knowledge and assistant activity
    $item = static function (string $title, ?int $tenant, int $global) use ($now): int {
        sql_query("INSERT INTO knowledge_items (title, slug, type, status, is_featured, tenant_id, is_global, published_at, created_at, updated_at) VALUES ('$title', '"
            . strtolower(str_replace(' ', '-', $title)) . "', 'general', 'published', 0, " . ($tenant ?? 'NULL') . ", $global, $now, $now, $now)");
        $id = (int)scalar("SELECT id FROM knowledge_items WHERE title = '$title'");
        sql_query("INSERT INTO knowledge_chat_chunks (knowledge_item_id, chunk_type, title, content, content_hash, sort_order, updated_at) VALUES ($id, 'item_summary', '$title', '$title', 'h', 0, $now)");

        return $id;
    };
    $itemA = $item('A VPN guide', 10, 0);
    $itemB = $item('B secret VPN vault', 20, 0);
    $itemGlobal = $item('Global VPN policy', null, 1);

    $conversation = static function (int $userId, int $itemId, string $title, int $rating, string $confidence) use ($now): int {
        sql_query("INSERT INTO knowledge_chat_conversations (user_id, title, created_at, updated_at) VALUES ($userId, 'Chat of $userId', $now, $now)");
        $id = (int)scalar("SELECT MAX(id) FROM knowledge_chat_conversations WHERE user_id = $userId");
        sql_query("INSERT INTO knowledge_chat_messages (conversation_id, role, message, status, created_at) VALUES ($id, 'user', 'vpn?', 'answered', $now)");
        $sources = sql_escape_string(json_encode([['id' => $itemId, 'title' => $title]]));
        sql_query("INSERT INTO knowledge_chat_messages (conversation_id, role, message, sources_json, status, created_at) VALUES ($id, 'assistant', 'answer', '$sources', 'answered', $now)");
        $answer = (int)scalar("SELECT MAX(id) FROM knowledge_chat_messages WHERE conversation_id = $id");
        sql_query("INSERT INTO knowledge_chat_feedback (message_id, user_id, rating, created_at) VALUES ($answer, $userId, $rating, $now)");
        sql_query("INSERT INTO knowledge_chat_events (event_type, user_id, conversation_id, details_json, created_at) VALUES ('answered', $userId, $id, '{\"confidence\":{\"level\":\"$confidence\"}}', $now)");

        return $id;
    };
    $convA = $conversation(12, $itemA, 'A VPN guide', 1, 'high');
    $convB = $conversation(22, $itemB, 'B secret VPN vault', -1, 'medium');
    sql_query("INSERT INTO knowledge_chat_events (event_type, user_id, details_json, created_at) VALUES ('provider_error', 22, '{}', $now)");

    $gaps = new KnowledgeUnansweredQuestionService();
    $gaps->record(12, 'How do I reach the VPN?', ['level' => 'none'], [['knowledge_item_id' => $itemA, 'score' => 1.5]]);
    $gaps->record(12, 'How do I reach the VPN?', ['level' => 'low'], [['knowledge_item_id' => $itemA, 'score' => 2.5]]);
    $gaps->record(22, 'How do I reach the VPN?', ['level' => 'none'], [['knowledge_item_id' => $itemB, 'score' => 1.0]]);
    $gapA = (int)scalar("SELECT id FROM knowledge_chat_unanswered WHERE tenant_id = 10");
    $gapB = (int)scalar("SELECT id FROM knowledge_chat_unanswered WHERE tenant_id = 20");
    check($gapA > 0 && $gapB > 0 && (int)scalar("SELECT occurrence_count FROM knowledge_chat_unanswered WHERE id = $gapA") === 2, 'the same question is counted per tenant');
    sql_query("UPDATE knowledge_chat_unanswered SET resolved_knowledge_item_id = $itemB, status = 'reviewing' WHERE id = $gapB");
    // a stale link in tenant A's gap to tenant B's knowledge (e.g. the item changed owner)
    $gapInsert(10, 'stale link');
    sql_query("UPDATE knowledge_chat_unanswered SET best_match_item_id = $itemB, resolved_knowledge_item_id = $itemB WHERE normalized_question = 'stale link'");
    $gapStale = (int)scalar("SELECT id FROM knowledge_chat_unanswered WHERE normalized_question = 'stale link'");

    $repo = new KnowledgeChatConversationRepository();
    $service = new KnowledgeChatConversationService();
    $unanswered = new KnowledgeUnansweredQuestionRepository();
    $dashboard = new KnowledgeAssistantDashboardService();

    // ---------------------------------------------------------------- tenant A admin
    as_user(11);
    check(ids($repo->listForAdministration()) === [$convA], 'tenant A admin lists only its users\' conversations');
    check($repo->find($convB) === null && $repo->find($convA) !== null, 'tenant A admin cannot open tenant B conversations');
    check(!$service->archiveAsAdmin($convB, 11) && scalar("SELECT archived_at FROM knowledge_chat_conversations WHERE id = $convB") === null, 'tenant A admin cannot archive tenant B conversations');
    sql_query("UPDATE knowledge_chat_conversations SET archived_at = $now WHERE id = $convB");
    check(!$service->restoreAsAdmin($convB) && scalar("SELECT archived_at FROM knowledge_chat_conversations WHERE id = $convB") !== null, 'tenant A admin cannot restore tenant B conversations');
    sql_query("UPDATE knowledge_chat_conversations SET archived_at = NULL WHERE id = $convB");
    check(!$service->permanentlyDeleteAsAdmin($convB) && (int)scalar("SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id = $convB") === 2, 'tenant A admin cannot delete tenant B conversations');

    $dashA = $dashboard->getDashboard();
    check($dashA['summary']['conversations'] === 1 && $dashA['summary']['questions'] === 1 && $dashA['quality']['answers'] === 1, 'tenant A dashboard counts only its conversations and questions');
    check($dashA['quality']['helpful'] === 1 && $dashA['quality']['not_helpful'] === 0, 'tenant A dashboard counts only its feedback');
    check($dashA['summary']['provider_errors'] === 0 && $dashA['confidence'] === ['high' => 1, 'medium' => 0, 'low' => 0, 'none' => 0], 'tenant A dashboard counts only its events');
    check(array_column($dashA['most_used'], 'id') === [$itemA], 'tenant A dashboard lists only knowledge its users were given');
    check($dashA['summary']['unanswered'] === 2 && count($dashA['gaps']) === 2 && array_sum(array_column($dashA['usage'], 'count')) === 1, 'tenant A dashboard shows only its gaps and usage');
    check($dashA['index']['indexed_items'] === 2 && $dashA['index']['repository_items'] === 2 && $dashA['index']['status'] === 'Healthy', 'tenant A index health covers its own and global knowledge');

    $listA = $unanswered->getPaginatedUnansweredQuestions([], 1, 50);
    check(ids($listA['items']) === [$gapA, $gapStale] && $listA['total'] === 2, 'tenant A admin lists only its tenant\'s gaps');
    $titles = array_column($listA['items'], null, 'id');
    check($titles[$gapA]['best_match_title'] === 'A VPN guide', 'own knowledge is named on a gap');
    check($titles[$gapStale]['best_match_title'] === null && $titles[$gapStale]['resolved_knowledge_title'] === null, 'another tenant\'s knowledge is never named on a gap');
    check($unanswered->find($gapB) === null && $gaps->getCreateContext($gapB) === null, 'tenant A admin cannot open tenant B gaps');
    check(!$unanswered->updateStatus($gapB, 'ignored') && scalar("SELECT status FROM knowledge_chat_unanswered WHERE id = $gapB") === 'reviewing', 'tenant A admin cannot change tenant B gaps');
    check(!$gaps->linkCreatedKnowledge($gapB, $itemA, 'published', 11), 'tenant A admin cannot link knowledge to tenant B gaps');
    check($unanswered->updateStatus($gapA, 'reviewing'), 'tenant A admin manages its own gaps');

    // ---------------------------------------------------------------- tenant B admin
    as_user(21);
    check(ids($repo->listForAdministration()) === [$convB] && $repo->find($convA) === null, 'tenant B admin sees only its users\' conversations');
    $listB = $unanswered->getPaginatedUnansweredQuestions([], 1, 50);
    check(ids($listB['items']) === [$gapB] && $listB['items'][0]['resolved_knowledge_title'] === 'B secret VPN vault', 'tenant B admin sees its gaps with its own knowledge');
    check($dashboard->getDashboard()['summary']['provider_errors'] === 1, 'tenant B dashboard counts its provider errors');

    // ---------------------------------------------------------------- platform admin (main site, not super)
    as_user(2);
    check($repo->listForAdministration() === [] && $unanswered->countUnansweredQuestions() === 1, 'platform admin sees main-site activity only');

    // ---------------------------------------------------------------- base Super Admin
    as_user(1);
    check(ids($repo->listForAdministration()) === [$convA, $convB] && $repo->find($convB) !== null, 'super admin sees every conversation');
    $dashAll = $dashboard->getDashboard();
    check($dashAll['summary']['conversations'] === 2 && $dashAll['summary']['questions'] === 2 && $dashAll['summary']['unanswered'] === 4 && $dashAll['summary']['provider_errors'] === 1, 'super admin dashboard counts every tenant');
    check($dashAll['quality']['helpful'] === 1 && $dashAll['quality']['not_helpful'] === 1, 'super admin dashboard counts all feedback');
    check($dashAll['index']['indexed_items'] === 3 && $dashAll['index']['repository_items'] === 3 && $dashAll['index']['status'] === 'Healthy', 'super admin index health covers every tenant');
    check($unanswered->countUnansweredQuestions() === 4 && $unanswered->find($gapB) !== null, 'super admin sees every gap');
    check($service->permanentlyDeleteAsAdmin($convB) && (int)scalar("SELECT COUNT(*) FROM knowledge_chat_conversations WHERE id = $convB") === 0, 'super admin deletes any conversation');

    // ---------------------------------------------------------------- Enterprise (not cloud): unchanged behaviour
    $GLOBALS['env']['cloud'] = false;
    as_user(11);
    check(ids($repo->listForAdministration()) === [$convA] && $unanswered->countUnansweredQuestions() === 4, 'enterprise: every admin sees everything');
    $gaps->record(12, 'Enterprise question', ['level' => 'none'], []);
    check((int)scalar("SELECT tenant_id FROM knowledge_chat_unanswered WHERE normalized_question = 'enterprise question'") === 0, 'enterprise: gaps are recorded without a tenant');
    check($dashboard->getDashboard()['summary']['unanswered'] === 5, 'enterprise: dashboard counts everything');
} catch (\Throwable $e) {
    check(false, 'unexpected ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
} finally {
    $GLOBALS['kadb'] = $server;
    if (isMssql()) {
        sql_query('USE master');
        sql_query('ALTER DATABASE ' . KA_TEST_DB . ' SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
    }
    sql_query('DROP DATABASE ' . KA_TEST_DB);
}

printf("%s: %d passed, %d failed\n", $type, $GLOBALS['passed'], count($GLOBALS['failed']));
if ($GLOBALS['failed'] && getenv('KR_TEST_DEBUG')) {
    echo implode("\n", array_slice($GLOBALS['sql_errors'], 0, 20)), "\n";
}
exit($GLOBALS['failed'] ? 1 : 0);
}
