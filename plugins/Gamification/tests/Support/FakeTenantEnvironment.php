<?php

namespace Plugin\Gamification\Tests\Support;

use Plugin\Gamification\Infrastructure\TenantEnvironment;

final class FakeTenantEnvironment implements TenantEnvironment
{
    public bool $cloud;
    public bool $authenticated;
    public ?int $userTenant;
    public ?int $contextTenant;

    public function __construct(bool $cloud, bool $authenticated = true, ?int $userTenant = null, ?int $contextTenant = null)
    {
        $this->cloud = $cloud;
        $this->authenticated = $authenticated;
        $this->userTenant = $userTenant;
        $this->contextTenant = $contextTenant;
    }

    public function isCloudInstance(): bool
    {
        return $this->cloud;
    }

    public function isAuthenticated(): bool
    {
        return $this->authenticated;
    }

    public function userTenantId(): ?int
    {
        return $this->userTenant;
    }

    public function contextTenantId(): ?int
    {
        return $this->contextTenant;
    }
}
