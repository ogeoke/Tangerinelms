<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/**
 * What the providers that talk plain JSON over HTTPS have in common: one chat request, the reading of its answer, the way a failed
 * call is explained, and the connection test. A provider only says how its own request and answer look.
 */
abstract class HttpProvider implements AiProviderInterface, StreamingProviderInterface
{
    /** a model that thinks before it answers counts that thinking against the same limit as the answer: leave room for it */
    protected const THINKING_ROOM = 2000;

    protected $apiKey;
    protected $model;

    public function __construct(string $apiKey, string $model)
    {
        $this->apiKey = trim($apiKey);
        $this->model = trim($model) ?: $this->defaultModel();
    }

    /** the name shown in the connection test */
    abstract protected function label(): string;

    abstract protected function defaultModel(): string;

    /**
     * @param array $messages  role / content pairs, as every AI plugin writes them
     * @param int   $maxTokens most tokens of answer wanted
     *
     * @return array [url, header lines, payload]
     */
    abstract protected function chatRequest(array $messages, int $maxTokens): array;

    /** @return array [the answer, the tokens used or null] */
    abstract protected function parseChat(array $decoded): array;

    /** @return array [the provider's error code, its message] */
    abstract protected function errorInfo(array $decoded): array;

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && $this->model !== '';
    }

    /** seconds an answer may take */
    protected function timeout(): int
    {
        return 45;
    }

    protected function testTimeout(): int
    {
        return 15;
    }

    /** extra settings for the network call (see Http::postJson) */
    protected function httpOptions(): array
    {
        return [];
    }

    /** what the connection test says when the provider is not configured */
    protected function notConfiguredMessage(): string
    {
        return 'Configure an API key and model before testing the connection.';
    }

    public function generateResponse(array $messages, array $options = []): AiResponse
    {
        if (!$this->isConfigured()) {
            throw new AiException('The AI provider is not configured.');
        }
        $wanted = max(100, min(4000, (int)($options['max_tokens'] ?? 700)));
        [$url, $headers, $payload] = $this->chatRequest($messages, $wanted + static::THINKING_ROOM);
        $decoded = $this->send($url, $headers, $payload, 10, $this->timeout());
        [$text, $tokens] = $this->parseChat($decoded);
        if (trim($text) === '') {
            throw new AiException($this->declined($decoded) ? 'The AI provider declined the request.' : 'The AI provider returned an empty response.');
        }

        return new AiResponse(trim($text), $tokens);
    }

    public function streamResponse(array $messages, array $options, callable $onDelta): AiResponse
    {
        if (!$this->isConfigured()) {
            throw new AiException('The AI provider is not configured.');
        }
        $wanted = max(100, min(4000, (int)($options['max_tokens'] ?? 700)));
        [$url, $headers, $payload] = $this->streamRequest($messages, $wanted + static::THINKING_ROOM);
        $this->resetStream();

        return StreamReader::read($url, $headers, $payload, 10, max($this->timeout(), 120), $this->httpOptions(), function (string $event, array $data): array {
            return $this->readStreamEvent($event, $data);
        }, $onDelta, $this->streamFilter());
    }

    /** @return array [url, header lines, payload] of the request for a streamed answer: the chat request, asked to stream */
    protected function streamRequest(array $messages, int $maxTokens): array
    {
        [$url, $headers, $payload] = $this->chatRequest($messages, $maxTokens);
        $payload['stream'] = true;

        return [$url, $headers, $payload];
    }

    /** @return array what one event of the stream says: see StreamReader::read */
    protected function readStreamEvent(string $event, array $data): array
    {
        return StreamReader::readOpenAiStyle($event, $data);
    }

    /** called before each streamed answer, for a provider that keeps count across the events of one */
    protected function resetStream(): void
    {
    }

    /** takes text out of the answer as it arrives (thinking written into the answer), or null */
    protected function streamFilter(): ?ThinkStripper
    {
        return null;
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return $this->testResult(false, 'configuration_missing', $this->notConfiguredMessage());
        }
        if (!function_exists('curl_init') && Http::$transport === null) {
            return $this->testResult(false, 'failed', 'The server HTTP client is unavailable.', ['error' => 'PHP cURL extension is unavailable.']);
        }
        [$url, $headers, $payload] = $this->chatRequest([['role' => 'system', 'content' => 'You are performing a connectivity test.'], ['role' => 'user', 'content' => 'Reply with OK.']], 256);
        $reply = Http::postJson($url, $headers, $payload, 5, $this->testTimeout(), $this->httpOptions());
        if ($reply['body'] === false || $reply['error'] !== '') {
            Http::logFailure('connection test', $url, $reply['status'], $reply['errno'], $reply['error']);
            return $this->testResult(false, 'failed', $reply['errno'] === 28 ? 'The provider did not respond before the request timed out.' : 'The application could not reach the AI provider.',
                ['http_status' => $reply['status'], 'curl_errno' => $reply['errno'], 'error' => $reply['error']]);
        }
        $decoded = json_decode((string)$reply['body'], true);
        $decoded = is_array($decoded) ? $decoded : [];
        if ($reply['status'] >= 200 && $reply['status'] < 300 && trim($this->parseChat($decoded)[0]) !== '') {
            return $this->testResult(true, 'connected', 'Connection successful.', ['http_status' => $reply['status']]);
        }
        [$code, $message] = $this->errorInfo($decoded);

        return $this->testResult(false, 'failed', self::explain($reply['status'], $code, $message), ['http_status' => $reply['status'], 'provider_code' => $code, 'error' => $message]);
    }

    /** @return array the decoded answer; throws when the provider cannot be reached or says no */
    protected function send(string $url, array $headers, array $payload, int $connectTimeout, int $timeout): array
    {
        $reply = Http::postJson($url, $headers, $payload, $connectTimeout, $timeout, $this->httpOptions());
        if ($reply['body'] === false || $reply['error'] !== '') {
            Http::logFailure('request', $url, $reply['status'], $reply['errno'], $reply['error']);

            throw new AiException('The AI provider could not be reached.');
        }
        $decoded = json_decode((string)$reply['body'], true);
        if ($reply['status'] < 200 || $reply['status'] >= 300 || !is_array($decoded)) {
            throw new AiException($reply['status'] === 429 ? 'The AI provider rate limit was reached.' : 'The AI provider returned an error.');
        }

        return $decoded;
    }

    /** true when the provider answered with nothing because it refused or blocked the request */
    protected function declined(array $decoded): bool
    {
        return false;
    }

    /** What to tell the administrator about a failed call, in plain words and without the provider's own text. */
    public static function explain(int $status, string $code, string $message): string
    {
        $both = strtolower($code . ' ' . $message);
        if ($status === 401 || $status === 403 || (strpos($both, 'api key') !== false && (strpos($both, 'not valid') !== false || strpos($both, 'invalid') !== false))) {
            return 'The API key was rejected by the provider.';
        }
        if (strpos($both, 'quota') !== false || strpos($both, 'billing') !== false || strpos($both, 'credit balance') !== false || strpos($both, 'exhausted') !== false || strpos($both, 'insufficient') !== false) {
            return 'The provider rejected the request because of quota or billing limits.';
        }
        if ($status === 429) {
            return 'The provider rate limit was reached.';
        }
        if ($status === 404 || strpos($both, 'model') !== false || strpos($both, 'deployment') !== false) {
            return 'The configured model is unavailable or inaccessible.';
        }
        if ($status === 503 || $status === 529) {
            return 'The provider is overloaded right now. Try again in a moment.';
        }

        return 'The AI provider returned an error.';
    }

    protected function testResult(bool $success, string $status, string $message, array $diagnostic = []): array
    {
        return ['success' => $success, 'status' => $status, 'provider' => $this->label(), 'model' => $this->model, 'message' => $message, 'diagnostic' => $diagnostic];
    }

    /**
     * Joins the system messages and folds the rest into turns that alternate between the user and the assistant, beginning with the
     * user: what Claude and Gemini both expect.
     *
     * @return array [the system text, list of ['role' => 'user'|'assistant', 'content' => string]]
     */
    protected static function turns(array $messages): array
    {
        $system = [];
        $turns = [];
        foreach ($messages as $message) {
            $content = trim((string)($message['content'] ?? ''));
            $role = (string)($message['role'] ?? 'user');
            if ($content === '') {
                continue;
            }
            if ($role === 'system') {
                $system[] = $content;
                continue;
            }
            $role = $role === 'assistant' ? 'assistant' : 'user';
            if ($turns && $turns[count($turns) - 1]['role'] === $role) {
                $turns[count($turns) - 1]['content'] .= "\n\n" . $content;
            } else {
                $turns[] = ['role' => $role, 'content' => $content];
            }
        }
        if (!$turns || $turns[0]['role'] !== 'user') {
            array_unshift($turns, ['role' => 'user', 'content' => $system ? 'Follow the instructions.' : 'Hello.']);
        }

        return [implode("\n\n", $system), $turns];
    }
}
