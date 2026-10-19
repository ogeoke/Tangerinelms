<?php
// JSON kept in text columns by the AI plugins comes back as it went in: line breaks, tabs, quotes, backslashes, tags, accents. Before the fix the
// repositories took slashes off the JSON (line breaks became the letter n, a quote broke the document) and the MSSQL driver doubled backslashes.
// INVENTED data only. Usage (DB_* set): php run_json_roundtrip.php
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Support\JsonColumn;
use Plugin\KnowledgeAssistant\Course\Index\CourseIndexRepository;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatEventRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;

wipe();
foreach (['knowledge_chat_messages', 'knowledge_chat_conversations', 'knowledge_chat_chunks', 'knowledge_items', 'knowledge_chat_events', 'coursecreator_drafts', 'knowledge_course_chunks', 'knowledge_course_index'] as $t) { Seed::exec("DELETE FROM $t"); }
$W = world('m', null);
set_tenant(null);
set_user($W['god'], ADMIN_GROUP_GODADMIN);
$nasty = ['line one' . "\n" . 'line two' . "\r\n" . 'line three', "tab\there", 'a "quoted" word', "it's", 'back\\slash and C:\\temp\\new', '<b>tag</b> & R&D', "two\n\nparagraphs", 'Café — naïve 中文', '\\n is not a newline', "ends with a backslash \\"];
$data = ['title' => 'T', 'texts' => $nasty, 'nested' => ['x' => ['y' => $nasty[0]]], 'n' => 5, 'flag' => true];
$A = 'json round trip';

check($A, 'Course Creator drafts: saved, read back, changed and read back again, exactly', function () use ($data, $nasty, $W) {
    $repo = new DraftRepository();
    $id = $repo->save($W['c1'], 'questions', $W['god'], $data, ['pasted' => false, 'note' => $nasty[0]]);
    $back = $repo->find($id);
    if ($back['content'] !== $data || $back['sources']['note'] !== $nasty[0]) { return 'after save: ' . json_encode($back['content'] === $data ? $back['sources'] : array_diff_key($back['content'], $data)); }
    $data2 = $data;
    $data2['texts'][] = 'added "later"' . "\n" . 'with a break';
    $repo->updateContent($id, $data2);

    return $repo->find($id)['content'] === $data2 ? true : 'after update';
});
check($A, 'Course Assistant: the summary of the course index', function () use ($data, $W) {
    $repo = new CourseIndexRepository();
    $repo->replace($W['c1'], null, 'sig', $data, []);
    $state = $repo->state($W['c1']);

    return $state && $state['summary'] === $data ? true : json_encode($state);
});
check($A, 'Knowledge Assistant: the sources of an answer', function () use ($data, $W) {
    $conv = (new KnowledgeChatConversationRepository())->create($W['god'], 'c');
    $repo = new KnowledgeChatMessageRepository();
    $repo->add($conv, 'assistant', 'answer', [$data], 10, 'answered');
    $rows = $repo->list($conv);

    return count($rows) === 1 && $rows[0]['sources'] === [$data] ? true : json_encode($rows[0]['sources'] ?? null);
});
check($A, 'Knowledge Assistant: the details of a recorded event', function () use ($data, $W) {
    (new KnowledgeChatEventRepository())->recordMaintenance('index', $W['god'], $data);
    $row = Seed::all("SELECT details_json FROM knowledge_chat_events WHERE event_type = 'index'")[0];

    return JsonColumn::decode($row['details_json']) === $data ? true : json_encode($row);
});
check($A, 'Knowledge Assistant: the metadata of a chunk of knowledge', function () use ($data) {
    $item = Seed::insert('knowledge_items', ['slug' => 'rt-' . mt_rand(), 'title' => 'T', 'type' => 'article', 'status' => 'published', 'is_featured' => 0]);
    (new KnowledgeChatChunkRepository())->replaceItem($item, [['chunk_type' => 'body', 'title' => 'T', 'content' => 'text', 'sort_order' => 0, 'metadata' => $data]]);
    $row = Seed::all('SELECT metadata_json FROM knowledge_chat_chunks WHERE knowledge_item_id = ' . $item)[0];

    return JsonColumn::decode($row['metadata_json']) === $data ? true : json_encode($row);
});
check($A, 'a text that was saved by the old code (slashes already taken off) still reads, as well as it can', function () {
    $stored = Seed::mssql() ? '{"a":"line onenline two"}' : '{"a":"line onenline two"}';

    return JsonColumn::decode($stored) === ['a' => 'line onenline two'] && JsonColumn::decode('not json') === [] && JsonColumn::decode('') === [] && JsonColumn::decode(null) === [] ? true : 'unreadable';
});
finish(__DIR__ . '/out/json_roundtrip_' . getDatabaseDriver() . '.json');
