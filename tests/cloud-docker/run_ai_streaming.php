<?php
// Streamed answers through the real services on the real databases: the Knowledge Assistant and the Course Assistant. Only the network is
// faked. Usage (DB_* set): php run_ai_streaming.php
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
use Plugin\KnowledgeAssistant\Core\Ai\Http;
use Plugin\KnowledgeAssistant\Course\Service\CourseAssistantService;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;

wipe();
foreach (['knowledge_chat_messages', 'knowledge_chat_conversations', 'knowledge_chat_chunks', 'knowledge_items', 'aicore_usage', 'aicore_rate_limits', 'knowledge_chat_rate_limits', 'knowledge_chat_events', 'knowledge_course_chunks',
    'knowledge_course_index', 'knowledge_course_events', 'learning_organization', 'learning_htmlpage'] as $t) {
    Seed::exec("DELETE FROM $t");
}
$WORLDS = ['main site' => world('m', null), 'tenant 1' => world('a', 1)];
$W = $WORLDS['main site'];
$user = $W['R'];
$item = Seed::insert('knowledge_items', ['slug' => 'refund-' . mt_rand(), 'title' => 'Refund policy', 'type' => 'article', 'status' => 'published', 'is_featured' => 0]);
(new KnowledgeChatChunkRepository())->replaceItem($item, [['chunk_type' => 'body', 'title' => 'Refund policy', 'content' => 'The refund policy: you get your money back as a refund within 14 days of purchase.', 'sort_order' => 0],
    ['chunk_type' => 'faq', 'title' => 'How do I get a refund?', 'content' => 'Ask for a refund within 14 days and the money is returned.', 'sort_order' => 1]]);
// a course the learner is enrolled in (rh), with one readable lesson
foreach ([['m', null, 'main site'], ['a', 1, 'tenant 1']] as [$p, $tn, $label]) {
    $page = ins('learning_htmlpage', ['title' => 'Photosynthesis', 'textof' => '<p>Photosynthesis is how plants make food from light, water and carbon dioxide. It happens in the chloroplasts.</p>', 'author' => 1], $tn);
    ins('learning_organization', ['idParent' => 0, 'path' => '/001', 'lev' => 1, 'title' => 'Photosynthesis', 'objectType' => 'htmlpage', 'idResource' => $page, 'idCourse' => $WORLDS[$label]['rh'], 'visible' => 1, 'access' => ''], $tn);
}

// ---- the fake network: streamed answers, and the ordinary one for a quiz
$GLOBALS['calls'] = ['stream' => 0, 'plain' => 0];
$sse = function (array $events): string { $s = ''; foreach ($events as $e) { $s .= ($e[0] !== '' ? 'event: ' . $e[0] . "\n" : '') . 'data: ' . (is_string($e[1]) ? $e[1] : json_encode($e[1])) . "\n\n"; } return $s; };
$mode = ['kind' => 'gemini', 'fail' => false];
$GLOBALS['mode'] = &$mode;
Http::$streamTransport = function (string $url, array $headers, string $body, int $c, int $t, array $options, callable $onChunk) use ($sse, &$mode): array {
    ++$GLOBALS['calls']['stream'];
    $pieces = ['The refund policy ', 'allows money back ', 'within 14 days.'];
    if ($mode['kind'] === 'gemini') {
        $events = array_map(function ($p, $i) { return ['', ['candidates' => [['content' => ['parts' => [['text' => $p]]]]], 'usageMetadata' => ['totalTokenCount' => 10 * ($i + 1)]]]; }, $pieces, array_keys($pieces));
    } elseif ($mode['kind'] === 'claude') {
        $events = [['message_start', ['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 20]]]]];
        foreach ($pieces as $p) { $events[] = ['content_block_delta', ['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => $p]]]; }
        $events[] = ['message_delta', ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => ['output_tokens' => 12]]];
        $events[] = ['message_stop', ['type' => 'message_stop']];
    } else { // a local model that writes its thinking into the answer
        $events = [['', ['choices' => [['delta' => ['content' => '<think>consider the question']]]]], ['', ['choices' => [['delta' => ['content' => '</think>' . $pieces[0]]]]]], ['', ['choices' => [['delta' => ['content' => $pieces[1]]]]]], ['', ['choices' => [['delta' => ['content' => $pieces[2]]]]]], ['', '[DONE]']];
    }
    if ($mode['fail']) {
        $events = array_slice($events, 0, $mode['kind'] === 'claude' ? 3 : 2);
        $events[] = $mode['kind'] === 'claude' ? ['error', ['type' => 'error', 'error' => ['message' => 'Overloaded']]] : ['', ['error' => ['message' => 'overloaded']]];
    }
    foreach (str_split($sse($events), 23) as $piece) {
        if ($onChunk($piece) === false) { return ['status' => 200, 'errno' => 0, 'error' => '', 'body' => '', 'aborted' => true]; }
    }

    return ['status' => 200, 'errno' => 0, 'error' => '', 'body' => '', 'aborted' => false];
};
$plainTransport = function (string $url, array $headers, string $body, int $c, int $t, array $options = []) use (&$mode): array {
    ++$GLOBALS['calls']['plain'];
    $quiz = json_encode(['questions' => [['question' => 'Where does photosynthesis happen?', 'options' => ['Chloroplasts', 'Roots', 'Bones', 'Clouds'], 'answer' => 0, 'explanation' => 'In the chloroplasts.']]]);

    return ['status' => 200, 'body' => json_encode(['candidates' => [['content' => ['parts' => [['text' => $quiz]]], 'finishReason' => 'STOP']], 'usageMetadata' => ['totalTokenCount' => 33]]), 'errno' => 0, 'error' => ''];
};
$GLOBALS['plainTransport'] = $plainTransport;
Http::$transport = $plainTransport;
EndpointGuard::$resolver = function (string $h): array { return $h === 'gpu-box' ? ['192.168.1.50'] : []; };
$settingsFor = ['gemini' => ['knowledgeassistant_provider' => 'gemini', 'knowledgeassistant_api_key' => 'gem-key'], 'claude' => ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'claude-key'],
    'local' => ['knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => 'qwen3', 'knowledgeassistant_compatible_base_url' => 'http://gpu-box:11434/v1', 'knowledgeassistant_allow_private_endpoints' => 'on']];
$configure = function (string $kind, bool $fail = false) use (&$mode, $settingsFor) {
    $mode = ['kind' => $kind, 'fail' => $fail];
    $GLOBALS['framework'] = ['visuItem' => 25, 'knowledgeassistant_semantic_enabled' => 'off'] + $settingsFor[$kind];
};
$reset = function () { foreach (['knowledge_chat_messages', 'knowledge_chat_conversations', 'aicore_usage', 'knowledge_chat_rate_limits', 'aicore_rate_limits', 'knowledge_chat_events'] as $t) { Seed::exec("DELETE FROM $t"); } $GLOBALS['calls'] = ['stream' => 0, 'plain' => 0]; };
$tokensOf = ['gemini' => 30, 'claude' => 32];

foreach (['main site' => null, 'tenant 1' => 1] as $siteLabel => $tenant) {
    $W = $WORLDS[$siteLabel];
    $user = $W['R'];
    set_tenant($tenant);
    set_user($user, ADMIN_GROUP_USER);
    foreach (['gemini', 'claude', 'local'] as $kind) {
        $area = "streaming / $siteLabel / Knowledge Assistant / $kind";
        check($area, 'pieces add up to the saved answer; counted once; sources and question kept', function () use ($kind, $configure, $reset, $user, $tenant, $tokensOf) {
            $configure($kind);
            $reset();
            $deltas = [];
            $out = (new KnowledgeChatService())->ask($user, 'Tell me about the refund policy', null, function (string $d) use (&$deltas) { $deltas[] = $d; });
            $rows = Seed::all("SELECT role, message, status FROM knowledge_chat_messages ORDER BY id");
            $usage = Seed::all("SELECT tenant_id, tokens, kind FROM aicore_usage");
            $joined = trim(implode('', $deltas));
            if (count($deltas) < 3) { return 'pieces: ' . count($deltas) . ' ' . json_encode($deltas); }
            if ($joined !== 'The refund policy allows money back within 14 days.' || $out['answer'] !== $joined) { return json_encode([$joined, $out['answer']]); }
            if (count($rows) !== 2 || $rows[0]['role'] !== 'user' || $rows[1]['message'] !== $joined || $rows[1]['status'] !== 'answered') { return json_encode($rows); }
            if (count($usage) !== 1 || ($tenant === null ? $usage[0]['tenant_id'] !== null : (int)$usage[0]['tenant_id'] !== $tenant)) { return json_encode($usage); }
            if (isset($tokensOf[$kind]) && (int)$usage[0]['tokens'] !== $tokensOf[$kind]) { return 'tokens ' . $usage[0]['tokens']; }

            return !empty($out['sources']) && $GLOBALS['calls']['plain'] === 0 ? true : 'sources ' . count($out['sources']) . ', plain calls ' . $GLOBALS['calls']['plain'];
        });
        check($area, 'without a piece callback the answer is whole, as before (no streaming call)', function () use ($kind, $configure, $reset, $user) {
            $configure($kind);
            $reset();
            Http::$transport = function (string $url, array $headers, string $body, int $c, int $t, array $options = []) use ($kind): array {
                ++$GLOBALS['calls']['plain'];
                $text = 'The refund policy allows money back within 14 days.';
                $json = $kind === 'gemini' ? ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]] : ($kind === 'claude' ? ['content' => [['type' => 'text', 'text' => $text]]] : ['choices' => [['message' => ['content' => '<think>x</think>' . $text]]]]);

                return ['status' => 200, 'body' => json_encode($json), 'errno' => 0, 'error' => ''];
            };
            $out = (new KnowledgeChatService())->ask($user, 'Tell me about the refund policy');
            Http::$transport = $GLOBALS['plainTransport'];

            return $out['answer'] === 'The refund policy allows money back within 14 days.' && $GLOBALS['calls']['stream'] === 0 && $GLOBALS['calls']['plain'] === 1 ? true : json_encode([$out['answer'], $GLOBALS['calls']]);
        });
    }
    // stopping, failing, the learner's own answer, and an answer that is not written by the AI
    check("streaming / $siteLabel / Knowledge Assistant", 'the reader goes away after the first piece: the part written is saved as stopped, with no follow-ups', function () use ($configure, $reset, $user) {
        $configure('gemini');
        $reset();
        $out = (new KnowledgeChatService())->ask($user, 'Tell me about the refund policy', null, function (string $d) { return false; });
        $rows = Seed::all("SELECT message, status FROM knowledge_chat_messages WHERE role = 'assistant'");

        return $out['answer'] === 'The refund policy' && count($rows) === 1 && $rows[0]['status'] === 'stopped' && $rows[0]['message'] === 'The refund policy' && $out['follow_ups'] === [] && Seed::all('SELECT tokens FROM aicore_usage') ? true : json_encode([$out['answer'], $rows]);
    });
    check("streaming / $siteLabel / Knowledge Assistant", 'the model fails in the middle: an error, no half answer saved, the question kept, the part written counted', function () use ($configure, $reset, $user) {
        $configure('gemini', true);
        $reset();
        $threw = null;
        try {
            (new KnowledgeChatService())->ask($user, 'Tell me about the refund policy', null, function (string $d) { });
        } catch (\Throwable $e) {
            $threw = $e->getMessage();
        }
        $rows = Seed::all("SELECT role FROM knowledge_chat_messages");

        return $threw !== null && array_column($rows, 'role') === ['user'] && count(Seed::all('SELECT tokens FROM aicore_usage')) === 1 ? true : json_encode([$threw, $rows]);
    });
    check("streaming / $siteLabel / Knowledge Assistant", 'a greeting is answered whole: no pieces, no AI call', function () use ($configure, $reset, $user) {
        $configure('gemini');
        $reset();
        $deltas = [];
        $out = (new KnowledgeChatService())->ask($user, 'hello', null, function (string $d) use (&$deltas) { $deltas[] = $d; });

        return $deltas === [] && $out['answer'] !== '' && $GLOBALS['calls']['stream'] === 0 && $GLOBALS['calls']['plain'] === 0 ? true : json_encode([$deltas, $GLOBALS['calls']]);
    });
    check("streaming / $siteLabel / Knowledge Assistant", 'a learner question is streamed, and if the model fails the plain answer from the learner\'s own data is kept', function () use ($configure, $reset, $user) {
        $configure('gemini', true);
        $reset();
        $deltas = [];
        $out = (new KnowledgeChatService())->ask($user, 'What courses am I enrolled in?', null, function (string $d) use (&$deltas) { $deltas[] = $d; });
        $row = Seed::all("SELECT message, status FROM knowledge_chat_messages WHERE role = 'assistant'");

        return $out['type'] === 'learner' && $out['answer'] !== '' && count($row) === 1 && $row[0]['message'] === $out['answer'] && strpos($out['answer'], 'refund policy') === false ? true : json_encode([$out['type'], $out['answer'], $row]);
    });

    // ---- Course Assistant
    $area = "streaming / $siteLabel / Course Assistant";
    $course = $W['rh'];
    foreach ([['ask', 'What is photosynthesis?', 'auto'], ['summary', '', 'summary']] as [$label, $question, $modeName]) {
        check($area, "$label: the answer is streamed in pieces and returned whole, with its lesson as the source", function () use ($configure, $reset, $user, $course, $question, $modeName) {
            $configure('gemini');
            $reset();
            $deltas = [];
            $out = (new CourseAssistantService())->ask($user, $course, $question, $modeName, function (string $d) use (&$deltas) { $deltas[] = $d; });

            return count($deltas) >= 3 && trim(implode('', $deltas)) === $out['answer'] && $out['sources'] && $out['sources'][0]['title'] === 'Photosynthesis' && Seed::all('SELECT tokens FROM aicore_usage') ? true : json_encode([count($deltas), $out['answer'], $out['sources']]);
        });
    }
    check($area, 'a quiz is never streamed: it comes whole, parsed, from an ordinary call', function () use ($configure, $reset, $user, $course) {
        $configure('gemini');
        $reset();
        $deltas = [];
        $out = (new CourseAssistantService())->ask($user, $course, '', 'quiz', function (string $d) use (&$deltas) { $deltas[] = $d; });

        return $deltas === [] && count($out['quiz']) === 1 && count($out['quiz'][0]['options']) === 4 && $GLOBALS['calls']['stream'] === 0 && $GLOBALS['calls']['plain'] === 1 ? true : json_encode([$deltas, $out['quiz'], $GLOBALS['calls']]);
    });
    check($area, 'a request for the answer to a test is refused whole: no pieces, no AI call', function () use ($configure, $reset, $user, $course) {
        $configure('gemini');
        $reset();
        $deltas = [];
        $out = (new CourseAssistantService())->ask($user, $course, 'Which option is correct: a) Roots b) Chloroplasts c) Bones?', 'auto', function (string $d) use (&$deltas) { $deltas[] = $d; });

        return $out['mode'] === 'refused' && $deltas === [] && $GLOBALS['calls']['stream'] + $GLOBALS['calls']['plain'] === 0 ? true : json_encode([$out['mode'], $deltas, $GLOBALS['calls']]);
    });
    check($area, 'a course the learner is not in: an error before anything is streamed', function () use ($configure, $reset, $user, $W) {
        $configure('gemini');
        $reset();
        $deltas = [];
        $threw = null;
        try {
            (new CourseAssistantService())->ask($user, $W['c3'], 'What is photosynthesis?', 'auto', function (string $d) use (&$deltas) { $deltas[] = $d; });
        } catch (\Throwable $e) {
            $threw = get_class($e);
        }

        return $threw !== null && $deltas === [] && $GLOBALS['calls']['stream'] === 0 ? true : json_encode([$threw, $deltas]);
    });
    check($area, 'the reader goes away: the part written is returned', function () use ($configure, $reset, $user, $course) {
        $configure('gemini');
        $reset();
        $out = (new CourseAssistantService())->ask($user, $course, 'What is photosynthesis?', 'auto', function (string $d) { return false; });

        return $out['answer'] === 'The refund policy' ? true : $out['answer'];
    });
}
Http::$streamTransport = null;
Http::$transport = null;
EndpointGuard::$resolver = null;
finish(__DIR__ . '/out/ai_streaming_' . getDatabaseDriver() . '.json');
