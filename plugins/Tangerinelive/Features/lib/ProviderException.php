<?php

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Thrown by video conference providers (Jitsi/Zoom/Teams) when a create/update/delete
 * operation cannot be completed. Carries enough context (provider, operation, HTTP status)
 * for callers to log/diagnose without needing to inspect provider-specific internals.
 *
 * The exception message is intended to be safe to log and, where appropriate, to show to
 * end users - never put credentials or raw provider payloads into the message.
 */
final class ProviderException extends \RuntimeException
{
    private string $provider;
    private string $operation;
    private ?int $httpStatus;

    public function __construct(string $provider, string $operation, ?int $httpStatus, string $message, ?\Throwable $previous = null)
    {
        $this->provider = $provider;
        $this->operation = $operation;
        $this->httpStatus = $httpStatus;
        parent::__construct($message, 0, $previous);
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getOperation(): string
    {
        return $this->operation;
    }

    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }
}
