<?php

namespace Plugin\Gamification\Install;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Repositories\DefaultsMarkerRepository;

/**
 * Tangerine365's core.tenant.created (TenantHelper::createTenant(), the admin UI and
 * the REST API) fires INSIDE core's tenant-creation transaction, right before
 * its commit. This listener only marks the new tenant's default
 * configuration as owed: one plain INSERT of its `_defaults_seed = pending`
 * row on the shared LMS connection - no transaction of its own, no seeding -
 * so the marker commits or rolls back with the tenant. The event worker then
 * creates the defaults in the tenant's own scope (DefaultsBootstrap).
 *
 * Nothing is written for a tenant id that is not positive, before the
 * Gamification schema is ready, or for a tenant that already has any
 * Gamification row. It never throws into tenant creation.
 */
final class TenantDefaultsListener
{
    /** @param array|\ArrayAccess $event ['tenantId' => int] */
    public static function onTenantCreated($event, ?Db $lms = null): bool
    {
        try {
            $tenantId = is_array($event) || $event instanceof \ArrayAccess ? ($event['tenantId'] ?? null) : null;
            $tenantId = is_int($tenantId) || (is_string($tenantId) && preg_match('/^[1-9]\d{0,9}$/', $tenantId)) ? (int)$tenantId : 0;
            if ($tenantId <= 0 || $tenantId > 2147483647) {
                return false;
            }
            if ($lms === null) {
                if (!SchemaGuard::readyForLms()) {
                    return false; // not installed / not up to date: nothing to mark
                }
                $lms = Db::system();
            }
            $lms = $lms->withScope(TenantScope::forTenant($tenantId));
            $seeder = new DefaultDataSeeder($lms);
            $held = $seeder->populated(array_merge(DefaultDataSeeder::POPULATED_TABLES, DefaultDataSeeder::STRICT_TABLES, ['settings']));
            if ($held !== [] || (int)$lms->scalar('SELECT COUNT(*) AS n FROM {levels} WHERE {tenant}') > 0) {
                error_log('[Gamification] New tenant ' . $tenantId . ' already has Gamification data; its default configuration is not created automatically.');
                return false;
            }
            return (new DefaultsMarkerRepository($lms))->createPending();
        } catch (\Throwable $e) {
            error_log('[Gamification] Could not mark the default configuration for a new tenant: ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300));
            return false;
        }
    }
}
