<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * The LMS's record of which Cloud tenants exist - what a command-line
 * tenant option is checked against (TenantScope::forCommandLine).
 * Production code uses Tangerine365TenantRegistry; tests supply a fake.
 */
interface TenantRegistry
{
    /** Cloud (multi-tenant) instance, per the LMS's APP_INSTANCE convention. */
    public function isCloudInstance(): bool;

    /** A provisioned Cloud tenant with this id exists. */
    public function exists(int $tenantId): bool;
}
