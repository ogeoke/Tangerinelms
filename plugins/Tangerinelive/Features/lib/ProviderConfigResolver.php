<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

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
                'account_id' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_zoom_account_id', '')),
                'client_id' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_zoom_client_id', '')),
                'client_secret' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_zoom_client_secret', '')),
                'sdk_key' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_zoom_sdk_key', '')),
                'sdk_secret' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_zoom_sdk_secret', '')),
            ];
        }

        if ($provider === self::PROVIDER_MSTEAMS) {
            return [
                'enabled' => self::isSettingEnabled('tangerinelive_msteams_enabled', 'off'),
                'tenant_scope' => 0,
                'source' => 'legacy',
                'ms_tenant_id' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_msteams_tenant_id', '')),
                'client_id' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_msteams_client_id', '')),
                'client_secret' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_msteams_client_secret', '')),
                'default_organizer' => trim((string)\Tangerine365\lib\Get::sett('tangerinelive_msteams_default_organizer', '')),
            ];
        }

        return [
            'enabled' => false,
            'tenant_scope' => 0,
            'source' => 'unconfigured',
        ];
    }

    private static function isSettingEnabled(string $settingName, string $defaultValue): bool
    {
        $rawValue = strtolower(trim((string)\Tangerine365\lib\Get::sett($settingName, $defaultValue)));

        return in_array($rawValue, ['1', 'on', 'true', 'yes'], true);
    }
}
