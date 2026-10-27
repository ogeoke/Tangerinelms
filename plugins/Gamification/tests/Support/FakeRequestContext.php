<?php

namespace Plugin\Gamification\Tests\Support;

use Plugin\Gamification\Infrastructure\RequestContext;

final class FakeRequestContext implements RequestContext
{
    public string $method = 'POST';
    public bool $authenticated = true;
    public ?int $userId = 42;
    /** @var string[] permissions the user holds */
    public array $permissions = ['view', 'manage'];
    public ?string $submittedToken = 'tok-123';
    public ?string $sessionToken = 'tok-123';
    public array $body = [];

    public function method(): string
    {
        return $this->method;
    }

    public function isAuthenticated(): bool
    {
        return $this->authenticated;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function hasPermission(string $token): bool
    {
        return in_array($token, $this->permissions, true);
    }

    public function submittedCsrfToken(): ?string
    {
        return $this->submittedToken;
    }

    public function sessionCsrfToken(): ?string
    {
        return $this->sessionToken;
    }

    public function body(): array
    {
        return $this->body;
    }
}
