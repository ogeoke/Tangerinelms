<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * A request was refused by RequestGuard. $status is the HTTP status the
 * controller should answer with; $errors holds per-field validation errors
 * (422 only). Messages are safe to show to the user.
 */
class GuardException extends \RuntimeException
{
    public const UNAUTHENTICATED = 401;
    public const FORBIDDEN = 403;
    public const METHOD_NOT_ALLOWED = 405;
    public const CSRF = 419;
    public const INVALID = 422;

    /** @var array<string, string> */
    private array $errors;

    public function __construct(string $message, int $status, array $errors = [])
    {
        parent::__construct($message, $status);
        $this->errors = $errors;
    }

    public function status(): int
    {
        return $this->getCode();
    }

    /** @return array<string, string> field => message */
    public function errors(): array
    {
        return $this->errors;
    }

    /** JSON-ready error payload for the admin UI. */
    public function toArray(): array
    {
        return ['ok' => false, 'error' => $this->getMessage()] + ($this->errors ? ['fields' => $this->errors] : []);
    }
}
