<?php

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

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
