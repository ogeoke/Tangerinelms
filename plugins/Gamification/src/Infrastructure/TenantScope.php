<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * The single authority for which tenant Gamification reads and writes.
 *
 *   Cloud tenant   tenant_id = <tenant id>
 *   Enterprise     tenant_id IS NULL   (also the Cloud main instance, as in
 *                                       core getTenantQuery())
 *
 * Enterprise is always NULL, never 0. The scope comes only from trusted LMS
 * runtime context (TenantEnvironment) or from trusted server code
 * (forTenant()); nothing in this class reads request input.
 *
 * On Cloud the logged-in user's own tenant (core_user.tenant_id) decides.
 * The request's tenant context (session / cookie / SSO / subdomain) must
 * agree with it: core TenantContext::resolve() also trusts a tenant_data
 * cookie, so a mismatch is treated as tampering and fails closed rather
 * than letting the request switch tenants.
 */
final class TenantScope
{
    private ?int $tenantId;

    private static ?TenantScope $current = null;

    private function __construct(?int $tenantId)
    {
        $this->tenantId = $tenantId;
    }

    /** Scope of the current LMS request (resolved once per request). */
    public static function current(): self
    {
        return self::$current ??= self::fromEnvironment(new Tangerine365TenantEnvironment());
    }

    /**
     * Resolves the scope from the LMS runtime.
     *
     * @throws TenantScopeException when the tenant cannot be determined safely
     */
    public static function fromEnvironment(TenantEnvironment $env): self
    {
        if (!$env->isCloudInstance()) {
            return new self(null);
        }
        if (!$env->isAuthenticated()) {
            throw new TenantScopeException('Gamification needs a signed-in user to determine the tenant.');
        }
        $userTenant = $env->userTenantId();
        $contextTenant = $env->contextTenantId();
        if ($userTenant !== null) {
            if ($contextTenant !== null && $contextTenant !== $userTenant) {
                throw new TenantScopeException('The request tenant does not match the signed-in user\'s tenant.');
            }
            return new self($userTenant);
        }
        // A main-instance (non-tenant) user: main-instance rows only. Such a
        // user acting inside a tenant context is not supported (fail closed).
        if ($contextTenant !== null) {
            throw new TenantScopeException('A non-tenant user cannot act inside a tenant context.');
        }
        return new self(null);
    }

    /**
     * A scope chosen by trusted server code (scheduler tasks, event listeners
     * that already know the learner's tenant, tests). Never pass request input.
     * null = Enterprise / main instance.
     */
    public static function forTenant(?int $tenantId): self
    {
        if ($tenantId !== null && $tenantId <= 0) {
            throw new \InvalidArgumentException('Tenant ids are positive; Enterprise is null, never 0.');
        }
        return new self($tenantId);
    }

    /**
     * The scope an operator names on the command line (maintenance tools:
     * "enterprise" or a Cloud tenant id). Command-line only - the operator
     * already has the server - and still checked against the LMS: a tenant
     * id is accepted only on a Cloud instance and only for a tenant the LMS
     * has provisioned (TenantRegistry); Enterprise / main instance is always
     * "enterprise" (NULL), never 0. Never pass request input.
     *
     * @throws TenantScopeException when the option names no tenant of this LMS
     */
    public static function forCommandLine(string $option, TenantRegistry $registry): self
    {
        if ($option === 'enterprise') {
            return new self(null);
        }
        if (!preg_match('/^[1-9][0-9]{0,9}$/', $option) || (int)$option > 2147483647) {
            throw new TenantScopeException('A tenant is "enterprise" or a positive tenant id.');
        }
        if (!$registry->isCloudInstance()) {
            throw new TenantScopeException('This LMS is not a Cloud instance: only --tenant=enterprise exists.');
        }
        if (!$registry->exists((int)$option)) {
            throw new TenantScopeException('No Cloud tenant ' . $option . ' exists in this LMS.');
        }
        return new self((int)$option);
    }

    /** The tenant id, or null for Enterprise / main instance. */
    public function tenantId(): ?int
    {
        return $this->tenantId;
    }

    public function isEnterprise(): bool
    {
        return $this->tenantId === null;
    }

    /**
     * SQL predicate restricting a table (optionally aliased) to this tenant:
     * "tenant_id IS NULL" or "tenant_id = 7".
     */
    public function predicate(string $alias = ''): string
    {
        $column = ($alias !== '' ? Db::identifier($alias) . '.' : '') . 'tenant_id';
        return $this->tenantId === null ? $column . ' IS NULL' : $column . ' = ' . $this->tenantId;
    }

    /** The value to store in tenant_id on INSERT. */
    public function insertValue(): ?int
    {
        return $this->tenantId;
    }

    /** Whether a loaded row (with a tenant_id key) belongs to this tenant. */
    public function owns(array $row): bool
    {
        if (!array_key_exists('tenant_id', $row)) {
            return false;
        }
        $rowTenant = $row['tenant_id'];
        if ($this->tenantId === null) {
            return $rowTenant === null;
        }
        return $rowTenant !== null && (int)$rowTenant === $this->tenantId && (string)$rowTenant === (string)(int)$rowTenant;
    }

    /** @throws TenantScopeException when the row belongs to another tenant (or has no tenant_id) */
    public function assertOwns(array $row, string $what = 'record'): void
    {
        if (!$this->owns($row)) {
            throw new TenantScopeException('The ' . $what . ' does not belong to the current tenant.');
        }
    }

    /** Test/diagnostic hook: forget the cached request scope. */
    public static function reset(): void
    {
        self::$current = null;
    }
}
