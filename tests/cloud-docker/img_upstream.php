<?php
// A stand-in for a picture service (OpenAI-style /v1/images/generations), for php -S. It logs the request body (without any key) and answers with a
// small real PNG. The prompt decides the behaviour: "REFUSE" gives a content policy refusal, "BROKEN" gives bytes that are not a picture.
$body = json_decode(file_get_contents('php://input'), true) ?: [];
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/v1/images/generations') { http_response_code(404); echo '{}'; return; }
file_put_contents(sys_get_temp_dir() . '/img_upstream.log', json_encode($body) . "\n", FILE_APPEND);
header('Content-Type: application/json');
$prompt = (string)($body['prompt'] ?? '');
if (strpos($prompt, 'SLOW') !== false) { usleep(1200000); }
if (strpos($prompt, 'REFUSE') !== false) { http_response_code(400); echo json_encode(['error' => ['code' => 'moderation_blocked', 'message' => 'Rejected by the safety system.']]); return; }
if (strpos($prompt, 'BROKEN') !== false) { echo json_encode(['data' => [['b64_json' => base64_encode('not a picture at all')]]]); return; }
$im = imagecreatetruecolor(640, 400);
imagefill($im, 0, 0, imagecolorallocate($im, 30, 140, 90));
imagestring($im, 5, 20, 20, 'AI', imagecolorallocate($im, 255, 255, 255));
ob_start(); imagepng($im); $png = ob_get_clean();
echo json_encode(['data' => [['b64_json' => base64_encode($png)]], 'usage' => ['total_tokens' => 777]]);
