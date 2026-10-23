<?php
// A stand-in for a model server (OpenAI-style, no streaming) that answers the FAQ prompt of the Course Creator: question 1 is covered by the lesson
// "Evacuation", every other question is not. It logs what it was sent so a test can see that nothing about the learners went with it.
$body = json_decode(file_get_contents('php://input'), true) ?: [];
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/v1/chat/completions') { http_response_code(404); echo '{}'; return; }
file_put_contents(sys_get_temp_dir() . '/faq_upstream.log', json_encode($body) . "\n", FILE_APPEND);
$prompt = (string)($body['messages'][0]['content'] ?? '');
preg_match_all('/^(\d+)\. /m', $prompt, $m);
$items = [];
foreach ($m[1] as $n) {
    $items[] = (int)$n === 1 ? ['n' => 1, 'question' => 'Where is the assembly point?', 'covered' => true, 'answer' => 'Everyone goes to the assembly point in the car park and the warden counts them there.', 'lessons' => ['Evacuation']]
        : ['n' => (int)$n, 'question' => 'Question ' . $n, 'covered' => false, 'answer' => '', 'lessons' => []];
}
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => json_encode(['faqs' => $items])]]], 'usage' => ['total_tokens' => 40]]);
