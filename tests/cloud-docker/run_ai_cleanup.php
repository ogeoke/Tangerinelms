<?php
// The scheduled cleanup of the AI plugins on real databases: what is older than its days is deleted (and nothing else), the counters are tidied, a draft being
// made into a course is never touched, a failing step does not stop the others, and the real scheduler task runs it. INVENTED data only.
// Usage (DB_* set): php run_ai_cleanup.php
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Maintenance\Cleanup;

wipe();
foreach (['aicore_unanswered', 'aicore_usage', 'aicore_usage_month', 'aicore_user_day', 'aicore_rate_limits', 'knowledge_chat_feedback', 'knowledge_chat_messages', 'knowledge_chat_events', 'knowledge_chat_conversations', 'coursecreator_drafts'] as $t) { Seed::exec("DELETE FROM $t"); }
$W = world('m', null);
$u = $W['l1'];
$now = time();
$at = function (int $daysAgo) use ($now) { return date('Y-m-d H:i:s', $now - $daysAgo * 86400); };
$count = function (string $sql): int { return (int)array_values(Seed::all($sql)[0])[0]; };
$A = 'ai cleanup';
$GLOBALS['framework'] = ['knowledgeassistant_unanswered_days' => '30', 'knowledgeassistant_course_memory_days' => '30', 'knowledgeassistant_usage_keep_months' => '13', 'coursecreator_draft_days' => '180'];
$all = function (string $plugin) { return true; };

// the rows
foreach ([[40, null, 'old platform question'], [5, null, 'recent platform question'], [400, 3, 'very old tenant question'], [60, 3, 'tenant question, within the year']] as $i => [$ago, $tenant, $q]) {
    Seed::insert('aicore_unanswered', ['tenant_id' => $tenant, 'plugin' => 'courseassistant', 'course_id' => 1, 'question_key' => sha1($q), 'question' => $q, 'times' => 1, 'status' => 'open', 'draft_id' => null, 'first_seen' => $at($ago), 'last_seen' => $at($ago)]);
}
foreach ([[430, 'old call'], [20, 'recent call']] as [$ago, $plugin]) { Seed::insert('aicore_usage', ['tenant_id' => null, 'plugin' => $plugin, 'kind' => 'chat', 'tokens' => 5, 'created_at' => $at($ago)]); }
Seed::insert('aicore_usage_month', ['tenant_id' => 0, 'month_key' => date('Y-m'), 'tokens' => 5]);
foreach ([3, 0] as $ago) { Seed::insert('aicore_user_day', ['user_id' => $u, 'day_key' => date('Y-m-d', $now - $ago * 86400), 'tokens' => 100]); }
foreach ([[5, 'old'], [0, 'new']] as [$ago, $scope]) { Seed::insert('aicore_rate_limits', ['user_id' => $u, 'scope' => $scope, 'window_started_at' => $at($ago), 'request_count' => 3]); }
$thread = function (int $ago, string $title, bool $withMessage) use ($u, $at, $count) {
    Seed::insert('knowledge_chat_conversations', ['user_id' => $u, 'course_id' => 1, 'tenant_id' => null, 'title' => $title, 'created_at' => $at($ago), 'updated_at' => $at($ago)]);
    $id = $count('SELECT MAX(id) FROM knowledge_chat_conversations');
    if ($withMessage) { Seed::insert('knowledge_chat_messages', ['conversation_id' => $id, 'role' => 'user', 'message' => $title, 'status' => 'course', 'created_at' => $at($ago)]); }

    return $id;
};
$oldThread = $thread(40, 'old conversation', true);
$newThread = $thread(2, 'recent conversation', true);
$emptyThread = $thread(3, 'empty conversation', false);
$tmp = _files_ . '/appLms/coursecreator';   // where the Course Creator keeps the pictures of drafts
@mkdir($tmp, 0775, true);
foreach (glob($tmp . '/*') ?: [] as $d) { foreach (glob($d . '/*') ?: [] as $f) { @unlink($f); } @rmdir($d); }
$draft = function (int $ago, string $status) use ($at, $tmp, $u) {
    Seed::insert('coursecreator_drafts', ['tenant_id' => null, 'course_id' => 0, 'kind' => 'course', 'status' => $status, 'created_by' => $u, 'content_json' => '{"title":"x"}', 'sources_json' => '{"pasted":true}', 'created_at' => $at($ago), 'updated_at' => $at($ago)]);
    $id = (int)array_values(Seed::all('SELECT MAX(id) FROM coursecreator_drafts')[0])[0];
    @mkdir($tmp . '/' . $id, 0775, true);
    file_put_contents($tmp . '/' . $id . '/a1.jpg', 'x');

    return $id;
};
$oldDraft = $draft(200, 'draft'); $usedDraft = $draft(190, 'used'); $newDraft = $draft(10, 'draft'); $creating = $draft(300, 'creating');
@mkdir($tmp . '/99999', 0775, true); touch($tmp . '/99999', $now - 30 * 86400);         // a folder of a draft that is gone, a month old
@mkdir($tmp . '/99998', 0775, true);                                                      // the same, made just now
$result = (new Cleanup($all))->run();

check($A, 'unanswered questions: past the days (platform) and past a year (tenant) are deleted, the others stay', function () use ($count) {
    $left = array_column(Seed::all('SELECT question FROM aicore_unanswered ORDER BY id'), 'question');

    return $left === ['recent platform question', 'tenant question, within the year'] ? true : json_encode($left);
});
check($A, 'usage: calls older than the months kept are deleted, the recent call and the monthly total stay', function () use ($count) {
    return $count("SELECT COUNT(*) FROM aicore_usage WHERE plugin = 'old call'") === 0 && $count("SELECT COUNT(*) FROM aicore_usage WHERE plugin = 'recent call'") === 1 && $count('SELECT SUM(tokens) FROM aicore_usage_month') === 5 ? true : 'wrong';
});
check($A, 'the learner\'s day totals older than two days and the old rate limit windows are deleted, today\'s stay', function () use ($count, $u) {
    return $count('SELECT COUNT(*) FROM aicore_user_day WHERE user_id = ' . $u) === 1 && $count("SELECT COUNT(*) FROM aicore_rate_limits WHERE scope = 'old'") === 0 && $count("SELECT COUNT(*) FROM aicore_rate_limits WHERE scope = 'new'") === 1 ? true : 'wrong';
});
check($A, 'conversations: messages past the days are deleted with their conversation, an empty old conversation goes, the recent one stays', function () use ($count, $oldThread, $newThread, $emptyThread) {
    $threads = array_map('intval', array_column(Seed::all('SELECT id FROM knowledge_chat_conversations'), 'id'));

    return $count('SELECT COUNT(*) FROM knowledge_chat_messages') === 1 && in_array($newThread, $threads, true) && !in_array($oldThread, $threads, true) && !in_array($emptyThread, $threads, true) ? true : json_encode([$threads, $oldThread, $newThread, $emptyThread]);
});
check($A, 'the result counts what was done and names no content', function () use ($result) {
    $line = Cleanup::summary($result);

    return $result['problems'] === [] && $result['steps']['unanswered_questions'] === 2 && $result['steps']['usage_detail'] === 1 && $result['steps']['KnowledgeAssistant']['messages'] === 1 && $result['steps']['CourseCreator']['drafts'] === 2
        && strpos($line, 'old platform') === false && strpos($line, 'unanswered_questions: 2') !== false ? true : json_encode([$result, $line]);
});
check($A, 'Course Creator drafts: old ones (and used ones) go with their pictures, a recent one stays, one being turned into a course is never touched, and only old orphan folders go', function () use ($oldDraft, $usedDraft, $newDraft, $creating, $tmp, $result) {
    $left = array_map('intval', array_column(Seed::all('SELECT id FROM coursecreator_drafts'), 'id'));
    sort($left);
    $expect = [$newDraft, $creating]; sort($expect);

    return $left === $expect && !is_dir($tmp . '/' . $oldDraft) && !is_dir($tmp . '/' . $usedDraft) && is_file($tmp . '/' . $newDraft . '/a1.jpg') && is_file($tmp . '/' . $creating . '/a1.jpg') && !is_dir($tmp . '/99999') && is_dir($tmp . '/99998')
        && $result['steps']['CourseCreator'] === ['drafts' => 2, 'picture_folders' => 1] ? true : json_encode([$left, $expect, $result['steps']['CourseCreator']]);
});
check($A, 'with the days set to 0 nothing is deleted by age (drafts kept for ever, usage kept for ever)', function () use ($count, $at) {
    $GLOBALS['framework']['coursecreator_draft_days'] = '0'; $GLOBALS['framework']['knowledgeassistant_usage_keep_months'] = '0';
    Seed::insert('aicore_usage', ['tenant_id' => null, 'plugin' => 'ancient call', 'kind' => 'chat', 'tokens' => 5, 'created_at' => $at(900)]);
    Seed::insert('coursecreator_drafts', ['tenant_id' => null, 'course_id' => 0, 'kind' => 'course', 'status' => 'draft', 'created_by' => 1, 'content_json' => '{}', 'sources_json' => '{}', 'created_at' => $at(900), 'updated_at' => $at(900)]);
    $before = $count('SELECT COUNT(*) FROM coursecreator_drafts');
    (new Cleanup(function ($p) { return true; }))->run();
        $ok = $count("SELECT COUNT(*) FROM aicore_usage WHERE plugin = 'ancient call'") === 1 && $count('SELECT COUNT(*) FROM coursecreator_drafts') === $before;
    $GLOBALS['framework']['coursecreator_draft_days'] = '180'; $GLOBALS['framework']['knowledgeassistant_usage_keep_months'] = '13';

    return $ok ? true : 'something was deleted';
});
check($A, 'a plugin that is not active is not run, and a step that fails is reported without stopping the others', function () use ($count) {
    Seed::insert('knowledge_chat_conversations', ['user_id' => 1, 'course_id' => 1, 'tenant_id' => null, 'title' => 'stale', 'created_at' => date('Y-m-d H:i:s', time() - 99 * 86400), 'updated_at' => date('Y-m-d H:i:s', time() - 99 * 86400)]);
    $r = (new Cleanup(function ($p) { return $p === 'CourseCreator'; }))->run();
    $stillThere = $count("SELECT COUNT(*) FROM knowledge_chat_conversations WHERE title = 'stale'") === 1;
    Seed::insert('aicore_unanswered', ['tenant_id' => null, 'plugin' => 'x', 'course_id' => 1, 'question_key' => sha1('z'), 'question' => 'z', 'times' => 1, 'status' => 'open', 'draft_id' => null, 'first_seen' => date('Y-m-d H:i:s', time() - 99 * 86400), 'last_seen' => date('Y-m-d H:i:s', time() - 99 * 86400)]);
    $r2 = (new Cleanup(function ($p) { if ($p === 'KnowledgeAssistant') { throw new RuntimeException('the plugin manager is down'); } return false; }))->run();
    $goneAnyway = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE plugin = 'x'") === 0;

    return isset($r['steps']['CourseCreator']) && !isset($r['steps']['KnowledgeAssistant']) && $stillThere && $r2['problems'] === ['KnowledgeAssistant' => 'the plugin manager is down'] && $goneAnyway && !isset($r2['steps']['CourseCreator']) ? true : json_encode([$r, $stillThere, $r2, $goneAnyway]);
});
check($A, 'the real scheduler task (AI Maintenance Task) runs the cleanup when AiCore is active and says so in its message; it does nothing when AiCore is not active', function () use ($count, $at) {
    require_once _base_ . '/scheduler/TaskInterface.php';
    require_once _base_ . '/scheduler/AbstractTask.php';
    require_once _base_ . '/scheduler/Tasks/AiMaintenanceTask.php';
    foreach (['task_runs' => Seed::mssql() ? "IF OBJECT_ID('task_runs','U') IS NULL CREATE TABLE task_runs (task_name NVARCHAR(255) NOT NULL PRIMARY KEY, last_run DATETIME NULL)" : 'CREATE TABLE IF NOT EXISTS task_runs (task_name VARCHAR(255) NOT NULL PRIMARY KEY, last_run DATETIME NULL)',
        'core_scheduler_tasks' => Seed::mssql() ? "IF OBJECT_ID('core_scheduler_tasks','U') IS NULL CREATE TABLE core_scheduler_tasks (id INT IDENTITY(1,1) PRIMARY KEY, task_name NVARCHAR(255) NOT NULL, enabled TINYINT DEFAULT 1, interval_minutes INT NULL, description NVARCHAR(MAX) NULL, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME DEFAULT GETDATE())" : 'CREATE TABLE IF NOT EXISTS core_scheduler_tasks (id INT AUTO_INCREMENT PRIMARY KEY, task_name VARCHAR(255) NOT NULL UNIQUE, enabled TINYINT DEFAULT 1, interval_minutes INT NULL, description LONGTEXT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)'] as $sql) { Seed::exec($sql); }
    Seed::exec("DELETE FROM core_scheduler_tasks WHERE task_name = 'AI Maintenance Task'");
    Seed::exec("DELETE FROM core_plugin WHERE name = 'KnowledgeAssistant'");
    Seed::insert('core_scheduler_tasks', ['task_name' => 'AI Maintenance Task', 'enabled' => 1, 'interval_minutes' => 1440]);
    Seed::insert('aicore_unanswered', ['tenant_id' => null, 'plugin' => 'x', 'course_id' => 1, 'question_key' => sha1('t'), 'question' => 't', 'times' => 1, 'status' => 'open', 'draft_id' => null, 'first_seen' => $at(99), 'last_seen' => $at(99)]);
    // the plugin manager keeps its list of active plugins for the rest of the request: forget it between the two runs
    $forget = function () { $p = new ReflectionProperty(PluginManager::class, 'plugin_list'); $p->setAccessible(true); $p->setValue(null, []); require_once _adm_ . '/models/PluginmanagerAdm.php'; $q = new ReflectionProperty(PluginmanagerAdm::class, 'plugins_active'); $q->setAccessible(true); $q->setValue(null, null); };
    $forget();
    $task = new AiMaintenanceTask();
    $off = $task->run();
    $stillThere = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE plugin = 'x'") === 1;
    Seed::insert('core_plugin', ['name' => 'KnowledgeAssistant', 'title' => 'KnowledgeAssistant', 'category' => 'knowledge', 'version' => '1.0.0', 'author' => 'test', 'link' => '', 'priority' => 100, 'description' => '', 'regroup' => 0, 'active' => 1, 'core' => 0]);
    $forget();
    $on = (new AiMaintenanceTask())->run();
    Seed::exec("DELETE FROM core_plugin WHERE name = 'KnowledgeAssistant'");
    $gone = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE plugin = 'x'") === 0;

    return $off['success'] === true && strpos($off['message'], 'not active') !== false && $stillThere && $on['success'] === true && strpos($on['message'], 'unanswered_questions: 1') !== false && $gone && $task->getName() === 'AI Maintenance Task' && $task->isEnabled() ? true : json_encode([$off, $stillThere, $on, $gone]);
});
finish(__DIR__ . '/out/ai_cleanup_' . getDatabaseDriver() . '.json');
