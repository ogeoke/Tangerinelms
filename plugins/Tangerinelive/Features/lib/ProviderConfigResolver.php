<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Single centralized place that decides which provider configuration
 * (Zoom/Teams credentials) applies to a given request, so ZoomProvider and
 * TeamsProvider never need to know whether this is an Enterprise or a
 * multi-tenant Cloud install — they just receive a flat, resolved config
 * array back from resolve().
 *
 * Resolution order:
 *   1. A tenant can be resolved for $userId (cloud install only)
 *        -> that tenant's row in learning_tangerinelive_provider_config, if one exists.
 *   2. Cloud install, tenant resolved, but that tenant has NO row of its own:
 *        stops here as "not configured" UNLESS an admin has explicitly
 *        enabled tangerinelive_allow_tenant_provider_fallback — see the
 *        Security note below. This is the one branch that behaves
 *        differently for Cloud vs. Enterprise.
 *   3. The default/enterprise row (tenant_id = 0) in the same table, if one
 *      exists — always consulted on a non-cloud install (there is only one
 *      "tenant" there, so this is simply the config, not a cross-tenant
 *      fallback); on cloud only when step 2 allows it.
 *   4. The original global tangerinelive_zoom_* and tangerinelive_msteams_*
 *      settings (Get::sett), for full backward compatibility with installs
 *      that never touch the new provider-config table — this also covers
 *      Teams, since Phase 1 had already shipped (inert, unused)
 *      tangerinelive_msteams_* settings fields that are reused here rather
 *      than introducing a second, disconnected place to configure Teams.
 *      Same cloud-fallback gating as step 3.
 *
 * SECURITY (Phase 2.1 §8): on a cloud/multi-tenant install, a tenant with no
 * configuration of its own must NEVER silently inherit another tenant's (or
 * the platform operator's own default/legacy) Microsoft/Zoom credentials —
 * that would mean Tenant A's meetings get created under Tenant B's or the
 * platform's identity purely because Tenant A forgot to configure anything.
 * Credential inheritance on Cloud is only ever active when an admin has
 * explicitly turned on tangerinelive_allow_tenant_provider_fallback — it is
 * never an implicit convenience. Enterprise/non-cloud installs are
 * unaffected: there is only one tenant there, so falling through to the
 * default/legacy config is simply "the" configuration, not a cross-tenant
 * leak, and always applies regardless of this setting.
 *
 * isCloudInstance()/TenantContext are called ONLY here — providers and the
 * rest of the plugin never need to check tenancy themselves.
 */
final class ProviderConfigResolver
{
    public const PROVIDER_ZOOM = 'zoom';
    public const PROVIDER_MSTEAMS = 'msteams';

    public static function resolve(string $provider, ?int $userId = null): array
    {
        $provider = strtolower(trim($provider));
        $isCloud = isCloudInstance();
        $tenantId = self::resolveTenantId($userId, $isCloud);

        if ($tenantId > 0) {
            $row = ProviderConfigStore::find($tenantId, $provider);
            if ($row !== null) {
                return self::decodeRow($row, 'tenant');
            }

            // Cloud tenant with no config of its own. Do not fall through to the
            // default/legacy config unless an admin has explicitly opted in —
            // see the class doc comment's Security note.
            if (!self::isSettingEnabled('tangerinelive_allow_tenant_provider_fallback', 'off')) {
                return [
                    'enabled' => false,
                    'tenant_scope' => $tenantId,
                    'source' => 'unconfigured_tenant_fallback_disabled',
                ];
            }
        }

        $defaultRow = ProviderConfigStore::find(0, $provider);
        if ($defaultRow !== null) {
            return self::decodeRow($defaultRow, 'default');
        }

        return self::legacyFallback($provider);
    }

    private static function decodeRow(array $row, string $source): array
    {
        $configData = json_decode((string)($row['config_data'] ?? ''), true);
        $configData = is_array($configData) ? $configData : [];
        $secretData = SecretCodec::decrypt($row['secret_data'] ?? null);

        return array_merge($configData, $secretData, [
            'enabled' => !empty($row['enabled']),
            'tenant_scope' => (int)($row['tenant_id'] ?? 0),
            'source' => $source,
        ]);
    }

    /**
     * The tenant_id a new/updated config row should be saved under for the
     * given acting admin user: their own tenant on a cloud install, or the
     * default/enterprise sentinel (0) otherwise. A tenant-scoped admin can
     * therefore never write another tenant's row, and never needs a tenant
     * picker in the UI.
     */
    public static function resolveTenantIdForAdmin(int $adminUserId): int
    {
        return self::resolveTenantId($adminUserId, isCloudInstance());
    }

    private static function resolveTenantId(?int $userId, bool $isCloud): int
    {
        if ($userId === null || $userId <= 0 || !$isCloud) {
            return 0;
        }

        $tenantId = \TenantContext::getTenantIdForUser($userId);

        return $tenantId !== null ? (int)$tenantId : 0;
    }

    private static function legacyFallback(string $provider): array
    {
        if ($provider === self::PROVIDER_ZOOM) {
            return [
                'enabled' => self::isSettingEnabled('tangerinelive_zoom_enabled', 'on'),
                'tenant_scope' => 0,
                'source' => 'legacy',
                'account_id' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_zoom_account_id', '')),
                'client_id' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_zoom_client_id', '')),
                'client_secret' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_zoom_client_secret', '')),
                'sdk_key' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_zoom_sdk_key', '')),
                'sdk_secret' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_zoom_sdk_secret', '')),
            ];
        }

        if ($provider === self::PROVIDER_MSTEAMS) {
            // Phase 1 had already shipped tangerinelive_msteams_* global settings
            // fields (unused while Teams was disabled) — reused here as the
            // default/enterprise fallback, symmetric with Zoom above, rather than
            // introducing a second, disconnected place to configure Teams.
            return [
                'enabled' => self::isSettingEnabled('tangerinelive_msteams_enabled', 'off'),
                'tenant_scope' => 0,
                'source' => 'legacy',
                'ms_tenant_id' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_msteams_tenant_id', '')),
                'client_id' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_msteams_client_id', '')),
                'client_secret' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_msteams_client_secret', '')),
                'default_organizer' => trim((string)\FormaLms\lib\Get::sett('tangerinelive_msteams_default_organizer', '')),
            ];
        }

        // Any other/unknown provider has no legacy settings at all.
        return [
            'enabled' => false,
            'tenant_scope' => 0,
            'source' => 'unconfigured',
        ];
    }

    private static function isSettingEnabled(string $settingName, string $defaultValue): bool
    {
        $rawValue = strtolower(trim((string)\FormaLms\lib\Get::sett($settingName, $defaultValue)));

        return in_array($rawValue, ['1', 'on', 'true', 'yes'], true);
    }
}
