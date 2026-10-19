<?php
// The AI providers end to end on the real databases: the real ProviderFactory, usage counting, embedding storage, the Knowledge
// Assistant's indexer and search by meaning. Only the network is faked (Http::$transport), so no real key or provider is involved.
// Usage (DB_* set): php run_ai_providers.php
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
use Plugin\KnowledgeAssistant\Core\Ai\Http;
use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;
use Plugin\KnowledgeAssistant\Indexing\KnowledgeChatEmbeddingIndexer;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;
use Plugin\KnowledgeAssistant\Retrieval\SemanticKnowledgeRetriever;

wipe();
$GLOBALS['framework'] = ['visuItem' => 25];

// ---- the fake network: concepts instead of a real model, so "how do I get my money back" is close to "refund"
$concepts = ['password' => 0, 'reset' => 0, 'login' => 0, 'forgot' => 0, 'refund' => 1, 'money' => 1, 'back' => 1, 'certificate' => 2, 'download' => 2];
$vector = function (string $text, int $size) use ($concepts): array {
    $v = array_fill(0, max(8, $size), 0.0);
    foreach (preg_split('/[^a-z]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
        if (isset($concepts[$word])) {
            $v[$concepts[$word]] += 1.0;
        }
    }

    return $v;
};
EndpointGuard::$resolver = function (string $host): array { return ['api.mistral.ai' => ['104.18.2.2'], 'api.groq.com' => ['104.18.1.1'], 'localhost' => ['127.0.0.1']][$host] ?? []; };
$GLOBALS['net'] = [];
Http::$transport = function (string $url, array $headers, string $body) use ($vector): array {
    $b = json_decode($body, true);
    $host = parse_url($url, PHP_URL_HOST);
    $GLOBALS['net'][] = ['host' => $host, 'url' => $url, 'headers' => $headers, 'body' => $body];
    $ok = function (array $data) { return ['status' => 200, 'body' => json_encode($data), 'errno' => 0, 'error' => '']; };
    if ($host === 'api.anthropic.com') {
        return $ok(['content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => 'Claude answer']], 'usage' => ['input_tokens' => 30, 'output_tokens' => 12], 'stop_reason' => 'end_turn']);
    }
    if ($host === 'generativelanguage.googleapis.com') {
        if (strpos($url, ':batchEmbedContents') !== false) {
            return $ok(['embeddings' => array_map(function ($r) use ($vector) { return ['values' => $vector($r['content']['parts'][0]['text'], $r['outputDimensionality'])]; }, $b['requests'])]);
        }

        return $ok(['candidates' => [['content' => ['parts' => [['text' => 'Gemini answer']]], 'finishReason' => 'STOP']], 'usageMetadata' => ['totalTokenCount' => 77]]);
    }
    if (substr((string)$host, -17) === '.openai.azure.com') {
        if (strpos($url, '/embeddings') !== false) {
            $d = [];
            foreach ($b['input'] as $i => $t) {
                $d[] = ['index' => $i, 'embedding' => $vector($t, $b['dimensions'] ?? 1536)];
            }

            return $ok(['data' => $d]);
        }

        return $ok(['choices' => [['message' => ['content' => 'Azure answer'], 'finish_reason' => 'stop']], 'usage' => ['total_tokens' => 61]]);
    }

    if (in_array($host, ['api.mistral.ai', 'api.groq.com', 'localhost'], true)) {
        if (strpos($url, '/embeddings') !== false) {
            return $ok(['data' => array_map(function ($t, $i) use ($vector) { return ['index' => $i, 'embedding' => $vector($t, 8)]; }, $b['input'], array_keys($b['input']))]);
        }
        $usage = $host === 'api.mistral.ai' ? ['total_tokens' => 55] : ($host === 'api.groq.com' ? ['prompt_tokens' => 10, 'completion_tokens' => 5] : []);

        return $ok(['choices' => [['message' => ['content' => '<think>hmm</think>' . $host . ' answer']]], 'usage' => $usage]);
    }

    return ['status' => 0, 'body' => false, 'errno' => 6, 'error' => 'unexpected host ' . $host];
};

// ---- the invented knowledge: two published items, indexed in chunks
$chunks = new KnowledgeChatChunkRepository();
$seedKnowledge = function () use ($chunks) {
    foreach (['knowledge_chat_chunks', 'knowledge_items', 'aicore_embeddings', 'aicore_usage'] as $t) {
        Seed::exec("DELETE FROM $t");
    }
    $refund = Seed::insert('knowledge_items', ['slug' => 'refund-' . mt_rand(), 'title' => 'Refund policy', 'type' => 'article', 'status' => 'published', 'is_featured' => 0]);
    $pass = Seed::insert('knowledge_items', ['slug' => 'pass-' . mt_rand(), 'title' => 'Password help', 'type' => 'article', 'status' => 'published', 'is_featured' => 0]);
    $chunks->replaceItem($refund, [['chunk_type' => 'body', 'title' => 'Refund policy', 'content' => 'You get your money back as a refund within 14 days.', 'sort_order' => 0]]);
    $chunks->replaceItem($pass, [['chunk_type' => 'body', 'title' => 'Password help', 'content' => 'Forgot your password? Reset it on the login page.', 'sort_order' => 0]]);

    return [$refund, $pass];
};

$scenarios = [
    'Gemini (chat and embeddings, one key)' => ['settings' => ['knowledgeassistant_provider' => 'gemini', 'knowledgeassistant_api_key' => 'gem-key'], 'tokens' => 77, 'embeddings' => 'gemini-embedding-001', 'hosts' => ['generativelanguage.googleapis.com'], 'keys' => ['gem-key' => 'generativelanguage.googleapis.com']],
    'Azure OpenAI (chat and embeddings)' => ['settings' => ['knowledgeassistant_provider' => 'azure_openai', 'knowledgeassistant_api_key' => 'az-key', 'knowledgeassistant_model' => 'chat-dep', 'knowledgeassistant_azure_endpoint' => 'https://res.openai.azure.com'], 'tokens' => 61, 'embeddings' => 'text-embedding-3-small', 'hosts' => ['res.openai.azure.com'], 'keys' => ['az-key' => 'res.openai.azure.com']],
    'Claude chat + Gemini embeddings' => ['settings' => ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'claude-key', 'knowledgeassistant_embedding_provider' => 'gemini', 'knowledgeassistant_embedding_api_key' => 'gem-key'], 'tokens' => 42, 'embeddings' => 'gemini-embedding-001', 'hosts' => ['api.anthropic.com', 'generativelanguage.googleapis.com'], 'keys' => ['claude-key' => 'api.anthropic.com', 'gem-key' => 'generativelanguage.googleapis.com']],
    'Claude chat + Azure embeddings' => ['settings' => ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'claude-key', 'knowledgeassistant_embedding_provider' => 'azure_openai', 'knowledgeassistant_embedding_api_key' => 'az-key', 'knowledgeassistant_azure_endpoint' => 'https://res.openai.azure.com', 'knowledgeassistant_embedding_model' => 'text-embedding-3-small'], 'tokens' => 42, 'embeddings' => 'text-embedding-3-small', 'hosts' => ['api.anthropic.com', 'res.openai.azure.com'], 'keys' => ['claude-key' => 'api.anthropic.com', 'az-key' => 'res.openai.azure.com']],
    'Claude alone (no embeddings)' => ['settings' => ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'claude-key'], 'tokens' => 42, 'embeddings' => null, 'hosts' => ['api.anthropic.com'], 'keys' => ['claude-key' => 'api.anthropic.com']],
    'Mistral (hosted, OpenAI-compatible, chat and embeddings)' => ['settings' => ['knowledgeassistant_provider' => 'mistral', 'knowledgeassistant_api_key' => 'mis-key', 'knowledgeassistant_model' => 'mistral-small-latest'], 'tokens' => 55, 'embeddings' => 'mistral-embed', 'hosts' => ['api.mistral.ai'], 'keys' => ['mis-key' => 'api.mistral.ai']],
    'Ollama (local model, no key, private address allowed)' => ['settings' => ['knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => 'llama3.1', 'knowledgeassistant_allow_private_endpoints' => 'on'], 'tokens' => 7, 'embeddings' => 'nomic-embed-text', 'hosts' => ['localhost'], 'keys' => []],
    'Groq chat + local Ollama embeddings' => ['settings' => ['knowledgeassistant_provider' => 'groq', 'knowledgeassistant_api_key' => 'gsk-key', 'knowledgeassistant_model' => 'llama-3.3-70b', 'knowledgeassistant_embedding_provider' => 'ollama', 'knowledgeassistant_allow_private_endpoints' => 'on'], 'tokens' => 15, 'embeddings' => 'nomic-embed-text', 'hosts' => ['api.groq.com', 'localhost'], 'keys' => ['gsk-key' => 'api.groq.com']],
    'Groq alone (the service has no embeddings)' => ['settings' => ['knowledgeassistant_provider' => 'groq', 'knowledgeassistant_api_key' => 'gsk-key', 'knowledgeassistant_model' => 'llama-3.3-70b'], 'tokens' => 15, 'embeddings' => null, 'hosts' => ['api.groq.com'], 'keys' => ['gsk-key' => 'api.groq.com']],
    'Ollama with private addresses NOT allowed' => ['settings' => ['knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => 'llama3.1'], 'refused' => true, 'hosts' => [], 'keys' => []],
];
$secrets = ['gem-key', 'claude-key', 'az-key'];

foreach (['main site' => null, 'tenant 1' => 1] as $siteLabel => $tenant) {
    foreach ($scenarios as $name => $sc) {
        $area = "providers / $siteLabel / $name";
        set_tenant($tenant);
        set_user(5001, ADMIN_GROUP_USER);
        $GLOBALS['framework'] = ['visuItem' => 25] + $sc['settings'];
        [$refund, $pass] = $seedKnowledge();
        $GLOBALS['net'] = [];
        if (!empty($sc['refused'])) {
            check($area, 'refused: not configured, no network call, nothing found, nothing breaks', function () use ($seedKnowledge) {
                $p = (new ProviderFactory('knowledgeassistant'))->create();
                $t = $p->testConnection();
                $r = (new KnowledgeChatEmbeddingIndexer())->embedMissing(5.0);
                $found = (new SemanticKnowledgeRetriever())->search('refund', 5001, 3);

                return !$p->isConfigured() && $t['status'] === 'configuration_missing' && $r['status'] === 'not_configured' && $found === [] && $GLOBALS['net'] === [] ? true : json_encode([$p->isConfigured(), $t['status'], $r['status'], count($GLOBALS['net'])]);
            });
            continue;
        }

        check($area, 'chat answer, tokens counted for this site', function () use ($sc, $tenant) {
            $p = (new ProviderFactory('knowledgeassistant'))->create();
            if (!$p->isConfigured()) {
                return 'not configured';
            }
            $r = $p->generateResponse([['role' => 'system', 'content' => 'Be brief.'], ['role' => 'user', 'content' => 'Hi']], ['max_tokens' => 300]);
            $rows = Seed::all("SELECT tenant_id, tokens, kind, plugin FROM aicore_usage WHERE kind = 'chat'");
            $mine = (new UsageMeter())->monthTokens();

            return ($r->tokenUsage === null || $r->tokenUsage === $sc["tokens"]) && count($rows) === 1 && (int)$rows[0]['tokens'] === $sc['tokens'] && $rows[0]['plugin'] === 'knowledgeassistant'
                && ($tenant === null ? $rows[0]['tenant_id'] === null : (int)$rows[0]['tenant_id'] === $tenant) && $mine === $sc['tokens'] ? true : json_encode([$r->tokenUsage, $rows, $mine]);
        });
        check($area, 'connection test succeeds and shows no key', function () {
            $t = (new ProviderFactory('knowledgeassistant'))->create()->testConnection();

            return $t['success'] === true && strpos(json_encode($t), 'key') === false || $t['success'] === true && !preg_match('/(gem|claude|az)-key/', json_encode($t)) ? true : json_encode($t);
        });
        $indexer = new KnowledgeChatEmbeddingIndexer();
        if ($sc['embeddings'] === null) {
            check($area, 'no embeddings: the indexer says not configured, search finds nothing and breaks nothing', function () use ($indexer, $refund) {
                $before = count($GLOBALS['net']);
                $r = $indexer->embedMissing(5.0);
                $found = (new SemanticKnowledgeRetriever())->search('how do I get my money back', 5001, 3);

                return $r['status'] === 'not_configured' && $found === [] && count($GLOBALS['net']) === $before ? true : json_encode([$r['status'], count($found), count($GLOBALS['net']) - $before]);
            });
            continue;
        }
        check($area, 'the indexer embeds both chunks and stores them under the right model and size', function () use ($indexer, $sc) {
            $r = $indexer->embedMissing(10.0);
            $rows = Seed::all('SELECT model, dimensions FROM aicore_embeddings');

            return $r['status'] === 'ok' && $r['embedded'] === 2 && $r['pending'] === 0 && count($rows) === 2 && $rows[0]['model'] === $sc['embeddings'] && (int)$rows[0]['dimensions'] === 256 ? true : json_encode([$r, $rows]);
        });
        check($area, 'search by meaning finds the refund policy for "how do I get my money back"', function () use ($refund, $pass) {
            $found = (new SemanticKnowledgeRetriever())->search('how do I get my money back', 5001, 3);
            $ids = array_column($found, 'knowledge_item_id');

            return $ids && $ids[0] === $refund && !in_array($pass, $ids, true) ? true : json_encode($ids);
        });
        check($area, 'search by meaning finds the password help for "I forgot my login"', function () use ($refund, $pass) {
            $found = (new SemanticKnowledgeRetriever())->search('I forgot my login', 5001, 3);
            $ids = array_column($found, 'knowledge_item_id');

            return $ids && $ids[0] === $pass && !in_array($refund, $ids, true) ? true : json_encode($ids);
        });
        check($area, 'every call went to the right host with the right key, and no key went to another host', function () use ($sc) {
            $hosts = array_unique(array_column($GLOBALS['net'], 'host'));
            sort($hosts);
            $want = $sc['hosts'];
            sort($want);
            if ($hosts !== $want) {
                return 'hosts ' . json_encode($hosts) . ' want ' . json_encode($want);
            }
            foreach ($GLOBALS['net'] as $call) {
                $text = implode(' ', $call['headers']) . $call['url'] . $call['body'];
                foreach (['gem-key', 'claude-key', 'az-key', 'mis-key', 'gsk-key'] as $secret) {
                    $allowed = $sc['keys'][$secret] ?? null;
                    if (strpos($text, $secret) !== false && $call['host'] !== $allowed) {
                        return "the key $secret was sent to " . $call['host'];
                    }
                }
                if (strpos($call['url'], '-key') !== false) {
                    return 'a key is in an address: ' . $call['url'];
                }
            }

            return true;
        });
    }
}
// switching the embeddings model leaves the old vectors alone and builds new ones next to them (the index is rebuilt, nothing breaks)
check('providers / switch', 'switching the embeddings provider rebuilds the vectors under the new model', function () use ($seedKnowledge) {
    set_tenant(null);
    $GLOBALS['framework'] = ['visuItem' => 25, 'knowledgeassistant_provider' => 'gemini', 'knowledgeassistant_api_key' => 'gem-key'];
    $seedKnowledge();
    $indexer = new KnowledgeChatEmbeddingIndexer();
    $a = $indexer->embedMissing(10.0);
    $GLOBALS['framework'] = ['visuItem' => 25, 'knowledgeassistant_provider' => 'azure_openai', 'knowledgeassistant_api_key' => 'az-key', 'knowledgeassistant_model' => 'chat-dep', 'knowledgeassistant_azure_endpoint' => 'https://res.openai.azure.com'];
    $b = $indexer->embedMissing(10.0);
    $models = array_column(Seed::all('SELECT DISTINCT model FROM aicore_embeddings'), 'model');
    sort($models);

    return $a['embedded'] === 2 && $b['embedded'] === 2 && $b['pending'] === 0 && $models === ['gemini-embedding-001', 'text-embedding-3-small'] ? true : json_encode([$a['embedded'], $b['embedded'], $b['pending'], $models]);
});
Http::$transport = null;
EndpointGuard::$resolver = null;
finish(__DIR__ . '/out/providers_' . getDatabaseDriver() . '.json');
