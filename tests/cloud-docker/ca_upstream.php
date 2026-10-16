<?php
// A stand-in for a model server (OpenAI-style, no streaming) that answers the Course Assistant's prompts by what they ask for. It counts the calls
// it gets (so a test can see that a refused request never reached it) and fails when the model name is "fail".
$body = json_decode(file_get_contents('php://input'), true) ?: [];
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/v1/chat/completions') { http_response_code(404); echo '{}'; return; }
file_put_contents(sys_get_temp_dir() . '/ca_upstream.log', json_encode(['model' => $body['model'] ?? '', 'system' => substr((string)($body['messages'][0]['content'] ?? ''), 0, 80), 'roles' => implode(',', array_column($body['messages'] ?? [], 'role')),
    'text' => implode(' | ', array_map(function ($m) { return substr((string)$m['content'], 0, 400); }, array_slice($body['messages'] ?? [], 1)))]) . "\n", FILE_APPEND);
if (($body['model'] ?? '') === 'fail') { http_response_code(500); echo json_encode(['error' => ['message' => 'secret upstream detail sk-LEAK']]); return; }
$system = (string)($body['messages'][0]['content'] ?? '');
if (strpos($system, 'You write practice quizzes') !== false) {
    $questions = [];
    for ($i = 1; $i <= 5; $i++) { $questions[] = ['question' => "Where do staff gather in situation $i?", 'options' => ['The car park', 'The roof', 'The canteen', 'The lift'], 'answer' => 0, 'explanation' => 'The warden counts everyone in the car park.']; }
    $text = json_encode(['questions' => $questions]);
} elseif (strpos($system, 'Summarise the course material') !== false) {
    $text = "- Staff gather in the car park.\n- The warden counts everyone.\nIt matters because it keeps people safe.";
} else {
    $text = 'Everyone goes to the assembly point in the car park, where the fire warden counts them.';
}
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => $text]]], 'usage' => ['total_tokens' => 55]]);
