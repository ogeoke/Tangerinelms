<?php
// Invented data for the preview: one learner, a few articles, one course with three lessons.
require __DIR__ . '/../cloud-docker/harness.php';
wipe();
foreach (['knowledge_chat_messages', 'knowledge_chat_conversations', 'knowledge_chat_chunks', 'knowledge_items', 'aicore_usage', 'aicore_rate_limits', 'knowledge_chat_rate_limits', 'knowledge_chat_events',
    'courseassistant_chunks', 'courseassistant_index', 'courseassistant_events', 'learning_organization', 'learning_htmlpage'] as $t) {
    Seed::exec("DELETE FROM $t");
}
$W = world('m', null);
$articles = [
    ['Refund policy', 'Refunds', 'You can get a full refund within 14 days of purchase. Ask support for the refund and the money is returned to the original payment method. After 14 days a purchase is not eligible.'],
    ['Resetting your password', 'Passwords', 'To reset your password choose "Forgot password" on the sign-in page. A link is emailed to you and works for one hour. If no email arrives, check the spam folder and then contact support.'],
    ['Certificates', 'Certificates', 'A certificate is issued when you finish all lessons and pass the final test. You can download it from My Certificates. Certificates do not expire.'],
];
foreach ($articles as $i => [$title, $q, $text]) {
    $item = Seed::insert('knowledge_items', ['slug' => 'article-' . $i, 'title' => $title, 'type' => 'article', 'status' => 'published', 'is_featured' => 0]);
    (new Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository())->replaceItem($item, [
        ['chunk_type' => 'body', 'title' => $title, 'content' => $text, 'sort_order' => 0], ['chunk_type' => 'faq', 'title' => $q . '?', 'content' => $text, 'sort_order' => 1]]);
}
$lessons = [
    ['Photosynthesis', '<p>Photosynthesis is how plants make food from light, water and carbon dioxide. It happens in the chloroplasts, which contain the green pigment chlorophyll. The plant releases oxygen as a by-product.</p>'],
    ['Cellular respiration', '<p>Cellular respiration releases energy from food. It happens in the mitochondria and uses oxygen. It produces carbon dioxide and water, and the energy is stored as ATP.</p>'],
    ['The water cycle', '<p>Water evaporates from oceans and lakes, rises, condenses into clouds and falls as rain or snow. The water then runs into rivers and returns to the sea.</p>'],
];
foreach ($lessons as $i => [$title, $html]) {
    $page = ins('learning_htmlpage', ['title' => $title, 'textof' => $html, 'author' => 1], null);
    ins('learning_organization', ['idParent' => 0, 'path' => sprintf('/%03d', $i + 1), 'lev' => 1, 'title' => $title, 'objectType' => 'htmlpage', 'idResource' => $page, 'idCourse' => $W['rh'], 'visible' => 1, 'access' => ''], null);
}
file_put_contents('/tmp/preview-ids.json', json_encode(['user' => $W['R'], 'course' => $W['rh']]));
echo "Demo data ready.\n";
