<?php
// A stand-in for a local model server (OpenAI-style, with streaming), for php -S. The model name picks the behaviour:
//   fast: three pieces, 300 ms apart   slow: 40 pieces, 100 ms apart   breaks: two pieces, then an error   (anything else = fast)
// It logs how far it got, so a test can see whether it was cut off when the reader went away.
$log = sys_get_temp_dir() . '/stream_upstream.log';
$body = json_decode(file_get_contents('php://input'), true) ?: [];
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/v1/chat/completions') { http_response_code(404); echo '{}'; return; }
$model = (string)($body['model'] ?? 'fast');
if (empty($body['stream'])) {
    header('Content-Type: application/json');
    echo json_encode(['choices' => [['message' => ['content' => $model === 'slow' ? implode(' ', array_map(function ($i) { return "word$i"; }, range(1, 40))) : 'Whole answer about the refund policy.']]], 'usage' => ['total_tokens' => 12]]);
    return;
}
ignore_user_abort(true);
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
while (ob_get_level() > 0) { ob_end_flush(); }
$send = function (array $data) { echo 'data: ' . json_encode($data) . "\n\n"; flush(); return !connection_aborted(); };
if ($model === 'slow') { $pieces = array_map(function ($i) { return "word$i "; }, range(1, 40)); $pause = 100000; }
elseif ($model === 'breaks') { $pieces = ['The refund policy ', 'says ']; $pause = 100000; }
else { $pieces = ['The refund policy ', 'allows money back ', 'within 14 days.']; $pause = 300000; }
$sent = 0;
foreach ($pieces as $piece) {
    if (!$send(['choices' => [['delta' => ['content' => $piece]]]])) { file_put_contents($log, "$model aborted after $sent\n", FILE_APPEND); return; }
    ++$sent;
    usleep($pause);
}
if ($model === 'breaks') { $send(['error' => ['message' => 'server overloaded']]); file_put_contents($log, "$model error sent\n", FILE_APPEND); return; }
$send(['choices' => [], 'usage' => ['total_tokens' => 30]]);
echo "data: [DONE]\n\n"; flush();
file_put_contents($log, "$model completed $sent\n", FILE_APPEND);
