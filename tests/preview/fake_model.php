<?php
// A stand-in AI so the preview works with no key and no cost. It writes a short canned answer, word by word, and is labelled as a demo.
$body = json_decode(file_get_contents('php://input'), true) ?: [];
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/v1/chat/completions') { http_response_code(404); echo '{}'; return; }
$all = ''; foreach (($body['messages'] ?? []) as $m) { $all .= ' ' . (is_array($m['content'] ?? '') ? json_encode($m['content']) : ($m['content'] ?? '')); }
$last = ''; foreach (($body['messages'] ?? []) as $m) { if (($m['role'] ?? '') === 'user') { $last = (string)$m['content']; } }
if (stripos($all, 'practice quizzes') !== false) {
    $text = json_encode(['questions' => [
        ['question' => 'Where does photosynthesis happen?', 'options' => ['In the chloroplasts', 'In the roots', 'In the bones', 'In the clouds'], 'answer' => 0, 'explanation' => 'The chloroplasts hold the chlorophyll.'],
        ['question' => 'What does the plant release as a by-product?', 'options' => ['Oxygen', 'Iron', 'Salt', 'Smoke'], 'answer' => 0, 'explanation' => 'Oxygen is released.'],
        ['question' => 'Where does cellular respiration happen?', 'options' => ['In the mitochondria', 'In the leaves only', 'In the sun', 'In the soil'], 'answer' => 0, 'explanation' => 'Mitochondria release the energy.']]]);
} elseif (stripos($last . $all, 'refund') !== false) {
    $text = "[Demo answer, no real AI connected] You can get a refund within 14 days of purchase. Ask support and the money is returned to the original payment method. After 14 days a purchase is not eligible.";
} elseif (stripos($last . $all, 'password') !== false) {
    $text = "[Demo answer, no real AI connected] Choose Forgot password on the sign-in page. A link is emailed to you and works for one hour. If nothing arrives, check your spam folder and contact support.";
} elseif (stripos($all, 'summar') !== false) {
    $text = "[Demo summary, no real AI connected] This course covers how plants make food from light (photosynthesis, in the chloroplasts, releasing oxygen), how cells release energy from food (cellular respiration, in the mitochondria), and how water moves around the planet in the water cycle.";
} elseif (stripos($last . $all, 'photosynth') !== false || stripos($last . $all, 'plant') !== false) {
    $text = "[Demo answer, no real AI connected] Photosynthesis is how plants make food from light, water and carbon dioxide. It happens in the chloroplasts and releases oxygen.";
} else {
    $text = "[Demo answer, no real AI connected] This is a stand-in reply so you can see how the assistant behaves. Connect a real provider on the start page to get real answers from your own material.";
}
if (empty($body['stream'])) { header('Content-Type: application/json'); echo json_encode(['choices' => [['message' => ['content' => $text]]], 'usage' => ['total_tokens' => 40]]); return; }
ignore_user_abort(true);
header('Content-Type: text/event-stream'); header('Cache-Control: no-cache');
while (ob_get_level() > 0) { ob_end_flush(); }
foreach (preg_split('/(?<=\s)/', $text) as $w) {
    echo 'data: ' . json_encode(['choices' => [['delta' => ['content' => $w]]]]) . "\n\n"; flush();
    if (connection_aborted()) { return; }
    usleep(80000);
}
echo 'data: ' . json_encode(['choices' => [], 'usage' => ['total_tokens' => 40]]) . "\n\n"; echo "data: [DONE]\n\n"; flush();
