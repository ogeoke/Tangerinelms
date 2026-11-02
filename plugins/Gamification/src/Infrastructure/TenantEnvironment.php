<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * The LMS runtime facts TenantScope decides from. Production code uses
 * Tangerine365TenantEnvironment; tests supply a fake.
 */
interface TenantEnvironment
{
    /** Cloud (multi-tenant) instance, per the LMS's APP_INSTANCE convention. */
    public function isCloudInstance(): bool;

    /** A logged-in, non-anonymous user is present. */
    public function isAuthenticated(): bool;

    /** Tenant of the logged-in user, loaded from core_user.tenant_id (null = not a tenant user). */
    public function userTenantId(): ?int;

    /** Tenant of the current request context (session / cookie / SSO / subdomain), or null. */
    public function contextTenantId(): ?int;
}
