<?php
// A PRETEND AI service for the demo site. It speaks the same OpenAI-style format the AI plugins already use, so they run for real, but nothing is sent to any AI
// company and no key is needed. It does not understand anything: it answers from the course text it is handed with simple word matching, and fills in
// templates for plans, lessons, quizzes and pictures. Good enough to see every screen work; not a measure of what a real model would write.
// Run: php -S 127.0.0.1:18090 demo/ai_server.php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = json_decode(file_get_contents('php://input'), true) ?: [];

if ($path === '/v1/images/generations') {
    $prompt = (string)($body['prompt'] ?? '');
    $w = 1024; $h = 576;
    $im = imagecreatetruecolor($w, $h);
    $seed = crc32($prompt);
    $c1 = [60 + ($seed & 63), 110 + (($seed >> 6) & 63), 100 + (($seed >> 12) & 63)];
    for ($y = 0; $y < $h; $y++) {
        $t = $y / $h;
        $col = imagecolorallocate($im, (int)($c1[0] + 60 * $t), (int)($c1[1] + 40 * $t), (int)($c1[2] + 20 * $t));
        imageline($im, 0, $y, $w, $y, $col);
    }
    $white = imagecolorallocate($im, 255, 255, 255);
    imagefilledellipse($im, (int)($w * 0.7), (int)($h * 0.4), 260, 260, imagecolorallocatealpha($im, 255, 255, 255, 100));
    imagestring($im, 5, 24, 24, 'Demo picture (pretend AI)', $white);
    $words = explode(' ', wordwrap(substr(preg_replace('/\s+/', ' ', $prompt), 0, 220), 70, "\n", true));
    foreach (explode("\n", implode(' ', $words)) as $i => $line) { imagestring($im, 4, 24, 60 + $i * 18, $line, $white); }
    ob_start(); imagepng($im); $png = ob_get_clean();
    header('Content-Type: application/json');
    echo json_encode(['data' => [['b64_json' => base64_encode($png)]], 'usage' => ['total_tokens' => 1000]]);
    return;
}
if ($path !== '/v1/chat/completions') { http_response_code(404); echo '{}'; return; }

$messages = $body['messages'] ?? [];
$system = (string)($messages[0]['content'] ?? '');
$user = '';
foreach (array_reverse($messages) as $m) { if (($m['role'] ?? '') === 'user') { $user = (string)$m['content']; break; } }

function sentences(string $text): array
{
    $out = [];
    foreach (preg_split('/\n+/', $text) as $line) {
        $line = trim(preg_replace('/^(#+\s*|-\s*)/', '', trim($line)));
        if ($line === '' || mb_strlen($line) < 25) { continue; }
        foreach (preg_split('/(?<=[.!?])\s+/', $line) as $s) { if (mb_strlen($s) >= 25) { $out[] = trim($s); } }
    }
    return $out;
}
function material(string $system): array
{   // [lesson title => text]
    $at = strpos($system, 'COURSE MATERIAL:');
    $text = $at === false ? $system : substr($system, $at + 16);
    $lessons = [];
    foreach (preg_split('/^### /m', $text) as $block) {
        $block = trim($block);
        if ($block === '') { continue; }
        $nl = strpos($block, "\n");
        $lessons[$nl === false ? $block : trim(substr($block, 0, $nl))] = $nl === false ? '' : trim(substr($block, $nl));
    }
    return $lessons;
}
function words(string $s): array
{
    $stop = ['what', 'when', 'where', 'which', 'who', 'how', 'does', 'this', 'that', 'with', 'from', 'about', 'there', 'their', 'have', 'should', 'would', 'could', 'into', 'your', 'the', 'and', 'for', 'are', 'you', 'can', 'tell', 'please'];
    $w = array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY));
    return array_values(array_filter($w, function ($x) use ($stop) { return mb_strlen($x) >= 4 && !in_array($x, $stop, true); }));
}
function best(string $question, array $lessons, int $take = 2): array
{
    $q = words($question);
    $scored = [];
    foreach ($lessons as $title => $text) {
        foreach (sentences($text) as $i => $s) {
            $sw = words($s . ' ' . $title);
            $score = count(array_intersect($q, $sw));
            if ($score > 0) { $scored[] = [$score, $title, $i, $s]; }
        }
    }
    usort($scored, function ($a, $b) { return $b[0] <=> $a[0] ?: $a[2] <=> $b[2]; });
    return array_slice($scored, 0, $take);
}
function quiz(array $lessons, int $count): array
{
    $all = [];
    foreach ($lessons as $title => $text) { foreach (sentences($text) as $s) { $all[] = [$title, $s]; } }
    $questions = [];
    for ($i = 0; $i < count($all) && count($questions) < $count; $i++) {
        [$title, $s] = $all[$i];
        $others = array_values(array_filter($all, function ($x) use ($s) { return $x[1] !== $s; }));
        $wrong = [];
        for ($k = 0; $k < 3 && $others; $k++) { $o = $others[($i * 3 + $k * 5) % count($others)][1]; $wrong[] = mb_substr($o, 0, 90); }
        while (count($wrong) < 3) { $wrong[] = 'None of the lessons say this'; }
        $answer = $i % 4;
        $options = $wrong;
        array_splice($options, $answer, 0, [mb_substr($s, 0, 90)]);
        $questions[] = ['question' => 'Which statement is taught in the lesson "' . $title . '"?', 'options' => array_slice($options, 0, 4), 'answer' => $answer, 'explanation' => 'It comes from the lesson "' . $title . '".'];
    }
    return $questions;
}
function titleCase(string $s): string { return ucwords(trim(preg_replace('/\s+/', ' ', $s))); }

$reply = 'OK.';
if (strpos($system, 'You are the course assistant. Answer') === 0) {
    $hits = best($user, material($system), 2);
    $reply = $hits ? implode(' ', array_column($hits, 3)) : 'The course material does not cover that.';
} elseif (strpos($system, 'Summarise the course material') !== false) {
    $items = [];
    foreach (material($system) as $title => $text) { $s = sentences($text); if ($s) { $items[] = '- ' . $title . ': ' . $s[0]; } }
    $reply = "Main ideas:\n" . implode("\n", array_slice($items, 0, 6)) . "\n\nWhy it matters: these are the habits that keep people safe and the organisation compliant.";
} elseif (strpos($system, 'You write practice quizzes') === 0 || strpos($system, 'write test questions') !== false) {
    preg_match('/exactly (\d+)/', $system, $m);
    $made = quiz(material($system) ?: ['Course' => $system], (int)($m[1] ?? 5));
    // the test builder asks for kinds of question by name: the pretend AI mixes them, like a real one would
    if (strpos($system, '"type":"multiple"') !== false || strpos($system, '"type":"truefalse"') !== false) {
        foreach ($made as $i => $q) {
            if ($i % 3 === 1 && strpos($system, '"type":"multiple"') !== false) {
                $second = ($q['answer'] + 1) % 4;
                $made[$i] = ['type' => 'multiple', 'question' => 'Which of these statements are taught? Choose all that apply.', 'options' => $q['options'], 'answers' => [$q['answer'], $second], 'explanation' => $q['explanation']];
            } elseif ($i % 3 === 2 && strpos($system, '"type":"truefalse"') !== false) {
                $made[$i] = ['type' => 'truefalse', 'question' => $q['options'][$q['answer']], 'answer' => true, 'explanation' => $q['explanation']];
            } else {
                $made[$i]['type'] = 'single';
            }
        }
    }
    $reply = json_encode(['questions' => $made]);
} elseif (strpos($system, 'ready-made reports') !== false || strpos($system, 'ready-made report') !== false) {
    $q = mb_strtolower($user);
    $report = 'none'; $days = null; $period = null;
    $course = preg_match('/\b(?:in|on|for|with|of)\s+(?:the\s+)?((?:fire safety|data protection(?: basics)?|welcome to the team))/i', $user, $cm) ? $cm[1] : null;
    if (preg_match('/never (?:logged|signed)/', $q)) { $report = 'never_logged_in'; }
    elseif (preg_match('/(not|n\'t) (?:logged|signed)|inactive|dormant/', $q)) { $report = 'inactive'; }
    elseif (preg_match('/overdue|late|past (?:their|the) due/', $q)) { $report = 'overdue'; }
    elseif (preg_match('/due (?:soon|in|within)|coming up|deadline/', $q)) { $report = 'due_soon'; }
    elseif (preg_match('/not started|never started|haven.t started|enrolled but/', $q)) { $report = 'not_started'; }
    elseif (preg_match('/expir|renew|retake/', $q)) { $report = 'expiring'; }
    elseif (preg_match('/completion rate|percentage|lowest completion/', $q)) { $report = 'completion_rate'; }
    elseif (preg_match('/enrol/', $q)) { $report = 'enrolments'; }
    elseif (preg_match('/complet|finished/', $q)) { $report = 'completions'; }
    if (preg_match('/(\d+)\s*days?/', $q, $dm)) { $days = (int)$dm[1]; }
    if (preg_match('/last month/', $q)) { $period = 'last_month'; } elseif (preg_match('/this month/', $q)) { $period = 'this_month'; } elseif (preg_match('/this year/', $q)) { $period = 'this_year'; } elseif (preg_match('/last (?:7 days|week)/', $q)) { $period = 'last_7_days'; }
    $reply = json_encode(['report' => $report, 'course' => $course, 'days' => $days, 'period' => $period]);
} elseif (strpos($system, 'plan an e-learning course') !== false) {
    preg_match('/exactly (\d+) modules and (\d+) lessons/', $system, $m);
    $modules = max(1, (int)($m[1] ?? 2)); $per = max(1, (int)($m[2] ?? 2));
    $brief = trim(preg_replace("/^The author's description of the course:\s*/u", '', $user));
    $words = array_values(array_filter(preg_split('/\s+/', preg_replace('/[^\p{L}\p{N} ]+/u', '', $brief))));
    while ($words && in_array(strtolower($words[0]), ['a', 'an', 'the', 'short', 'quick', 'new', 'course', 'on', 'about', 'for', 'to', 'in', 'of', 'intro', 'introduction'], true)) { array_shift($words); }
    $topic = titleCase(implode(' ', array_slice($words, 0, 6)));
    $names = ['Foundations', 'In practice', 'Going further', 'Review'];
    $mods = [];
    for ($i = 0; $i < $modules; $i++) {
        $ls = [];
        for ($j = 1; $j <= $per; $j++) { $ls[] = ['title' => $names[$i % 4] . ' ' . $j . ': ' . $topic, 'summary' => 'A short lesson on part ' . $j . ' of ' . strtolower($names[$i % 4]) . '.']; }
        $mods[] = ['title' => $names[$i % 4], 'lessons' => $ls];
    }
    $reply = json_encode(['title' => $topic ?: 'New course', 'description' => "This course is made by the pretend AI of the demo site. It follows your description: " . substr($brief, 0, 200) . "\n\nIt is for people who are new to the subject.", 'objectives' => ['Explain the main ideas of ' . $topic, 'Identify the common mistakes', 'Apply the steps in daily work'], 'modules' => $mods]);
} elseif (strpos($system, 'You write one lesson') === 0) {
    preg_match('/lesson called "([^"]+)"/', $system, $m);
    $t = $m[1] ?? 'This lesson';
    preg_match('/It should teach: ([^\n]*?)(?: Write between|$)/', $system, $s);
    $reply = "## Why it matters\n" . $t . " is a topic every learner meets sooner or later. " . ($s[1] ?? '') . " This text was written by the pretend AI of the demo site, so it only shows how a lesson looks once it is made.\n\n## The main steps\n- Start with the goal: say what you want to achieve.\n- Break it into small steps and do one at a time.\n- Check your work against the goal before you move on.\n\n## An example\nImagine a new colleague asks you about " . strtolower($t) . ". Walk them through the three steps above, one by one, and ask them to repeat each step back to you. People remember what they say aloud.\n\n## Common mistakes\n- Skipping the goal and starting with the details.\n- Doing too much at once.\n- Not checking the result.\n\n## Key points\n- Know the goal.\n- Work in small steps.\n- Check the result.";
} elseif (strpos($system, 'help a course author describe a course') !== false) {
    $lessons = material($system);
    $first = [];
    foreach ($lessons as $t => $x) { $s = sentences($x); if ($s) { $first[] = $s[0]; } }
    $reply = json_encode(['description' => implode(' ', array_slice($first, 0, 3)), 'objectives' => ['Explain the main ideas of the course', 'Identify the key rules', 'Apply them in daily work'], 'outline' => [['title' => 'Main points', 'points' => array_slice($first, 0, 4)]]]);
} elseif (strpos($system, 'write FAQ answers') !== false) {
    $lessons = material($system);
    preg_match_all('/^(\d+)\. (.+)$/m', $system . "\n" . $user, $qs, PREG_SET_ORDER);
    $items = [];
    foreach ($qs as $q) {
        $hit = best($q[2], $lessons, 1);
        $items[] = $hit ? ['n' => (int)$q[1], 'question' => $q[2], 'covered' => true, 'answer' => $hit[0][3], 'lessons' => [$hit[0][1]]] : ['n' => (int)$q[1], 'question' => $q[2], 'covered' => false, 'answer' => '', 'lessons' => []];
    }
    $reply = json_encode(['faqs' => $items]);
}

$tokens = (int)ceil((strlen($system) + strlen($user) + strlen($reply)) / 4);
if (empty($body['stream'])) {
    header('Content-Type: application/json');
    echo json_encode(['choices' => [['message' => ['content' => $reply]]], 'usage' => ['total_tokens' => $tokens]]);
    return;
}
ignore_user_abort(true);
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
while (ob_get_level() > 0) { ob_end_flush(); }
$send = function (array $data) { echo 'data: ' . json_encode($data) . "\n\n"; flush(); return !connection_aborted(); };
foreach (preg_split('/(?<=\s)/', $reply) as $piece) {
    if ($piece === '') { continue; }
    if (!$send(['choices' => [['delta' => ['content' => $piece]]]])) { return; }
    usleep(25000);
}
$send(['choices' => [], 'usage' => ['total_tokens' => $tokens]]);
echo "data: [DONE]\n\n";
flush();
