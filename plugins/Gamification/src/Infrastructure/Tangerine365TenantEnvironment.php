<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * TenantEnvironment backed by the LMS's own tenant mechanism: TenantContext
 * (multitenancy/TenantContext.php) and the current Tangerine365User, whose tenant id
 * Tangerine365User loads from core_user.tenant_id at sign-in. No second tenant
 * detection system is introduced.
 */
final class Tangerine365TenantEnvironment implements TenantEnvironment
{
    public function isCloudInstance(): bool
    {
        return \TenantContext::isCloudInstance();
    }

    public function isAuthenticated(): bool
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        return $user !== null && $user->isLoggedIn() && !$user->isAnonymous();
    }

    public function userTenantId(): ?int
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if ($user === null) {
            return null;
        }
        $tenantId = $user->getTenantId();
        return $tenantId ? (int)$tenantId : null;
    }

    public function contextTenantId(): ?int
    {
        $tenantId = \TenantContext::id();
        return $tenantId ? (int)$tenantId : null;
    }
}
