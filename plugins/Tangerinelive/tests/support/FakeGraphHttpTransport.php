<?php

use Plugin\Tangerinelive\Features\Lib\GraphHttpTransport;

/**
 * Deterministic GraphHttpTransport for tests (Phase 2.1 §12/§13): queue up
 * canned responses with queueResponse()/queueNetworkError(), then pass an
 * instance to MicrosoftGraphClient's constructor. Records every call in
 * $calls for assertions on the exact method/url/headers/body sent.
 */
final class FakeGraphHttpTransport implements GraphHttpTransport
{
    /** @var array<int, array|null> */
    private $queue = [];

    /** @var array<int, array{method: string, url: string, headers: array, body: ?string, timeoutSeconds: int}> */
    public $calls = [];

    public function queueResponse(int $code, ?string $body, array $headers = []): self
    {
        $this->queue[] = [
            'body' => $body,
            'code' => $code,
            'headers' => $headers,
        ];

        return $this;
    }

    public function queueJsonResponse(int $code, array $body, array $headers = []): self
    {
        return $this->queueResponse($code, json_encode($body), $headers);
    }

    public function queueNetworkError(): self
    {
        $this->queue[] = null;

        return $this;
    }

    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutSeconds): ?array
    {
        $this->calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'timeoutSeconds' => $timeoutSeconds,
        ];

        if (empty($this->queue)) {
            throw new \RuntimeException('FakeGraphHttpTransport: no queued response left for call #' . count($this->calls) . ' (' . $method . ' ' . $url . ')');
        }

        return array_shift($this->queue);
    }

    public function remainingQueueLength(): int
    {
        return count($this->queue);
    }
}
