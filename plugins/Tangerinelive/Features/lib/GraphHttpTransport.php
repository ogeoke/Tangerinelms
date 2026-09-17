<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * The HTTP transport boundary MicrosoftGraphClient sends requests through.
 * Exists solely so Graph's HTTP behavior can be tested deterministically
 * (Phase 2.1 §12) without a live network call — production code always uses
 * CurlGraphHttpTransport (the default when MicrosoftGraphClient isn't given
 * one explicitly); tests inject a fake implementation instead. Deliberately
 * a one-method interface, not a framework: MicrosoftGraphClient still owns
 * all Graph-specific behavior (auth, retries, error mapping).
 */
interface GraphHttpTransport
{
    /**
     * Sends one HTTP request. Returns null only on a network-level failure
     * (no HTTP response received at all) — any real HTTP response, including
     * 4xx/5xx, must be returned as a result array, never null.
     *
     * @param array<int, string> $headers raw header lines, e.g. "Authorization: Bearer xyz"
     * @return array{body: ?string, code: int, headers: array<string, string>}|null
     *         'headers' keys are lower-cased header names.
     */
    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutSeconds): ?array;
}
