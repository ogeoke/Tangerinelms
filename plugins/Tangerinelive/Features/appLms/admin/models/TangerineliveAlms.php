<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _plugins_ . '/Tangerinelive/Features/lib/ProviderFactory.php';
require_once _plugins_ . '/Tangerinelive/Plugin.php';

use Tangerine365\lib\Get;
use Plugin\Tangerinelive\Features\Lib\ProviderConfigResolver;
use Plugin\Tangerinelive\Features\Lib\ProviderConfigStore;
use Plugin\Tangerinelive\Features\Lib\SecretCodec;
use Plugin\Tangerinelive\Features\Lib\ProviderFactory;

class TangerineliveAlms extends Model
{
    protected $db;

    /** @var string[] Provider keys this admin UI knows how to configure. */
    private const PROVIDERS = ['jitsimeet', 'zoom', 'msteams'];

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getConfig(): array
    {
        $config = [];
        $query = "SELECT param_name, param_value, value_type FROM %adm_setting WHERE pack = 'Tangerinelive'";
        $result = sql_query($query);

        if ($result && sql_num_rows($result) > 0) {
            while ($row = sql_fetch_assoc($result)) {
                $config[$row['param_name']] = $row;
            }
        }

        return $config;
    }

    /**
     * Permissions listed in Administrator Profiles (see AdminrulesAdm::createPerm).
     */
    public function getPerm()
    {
        return array_fill_keys(\Plugin\Tangerinelive\Plugin::ADMIN_PERMISSIONS, '');
    }

    public static function isKnownProvider(string $provider): bool
    {
        return in_array(strtolower(trim($provider)), self::PROVIDERS, true);
    }

    private function currentUserId(): int
    {
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        return $currentUser ? (int)$currentUser->getIdST() : 0;
    }

    public function getProviderConfigTenantId(): int
    {
        return ProviderConfigResolver::resolveTenantIdForAdmin($this->currentUserId());
    }

    // -----------------------------------------------------------------
    // Provider Overview (General Settings + per-provider status)
    // -----------------------------------------------------------------
    public function getOverviewData(): array
    {
        $defaultProvider = strtolower(trim((string)Get::sett('tangerinelive_default_provider', 'jitsimeet')));
        $allowTenantFallback = $this->isSettingEnabled('tangerinelive_allow_tenant_provider_fallback', 'off');

        $providers = [];
        foreach (self::PROVIDERS as $provider) {
            $status = $this->getProviderStatus($provider);
            $providers[$provider] = $status;
        }

        return [
            'default_provider' => $defaultProvider,
            'allow_tenant_provider_fallback' => $allowTenantFallback,
            'providers' => $providers,
        ];
    }

    public function getProviderStatus(string $provider): array
    {
        $provider = strtolower(trim($provider));

        if ($provider === 'jitsimeet') {
            return [
                'enabled' => $this->isSettingEnabled('tangerinelive_jitsimeet_enabled', 'on'),
                'configured' => true,
            ];
        }

        if ($provider === 'zoom') {
            $resolved = ProviderConfigResolver::resolve('zoom', $this->currentUserId());

            return [
                'enabled' => !empty($resolved['enabled']),
                'configured' => trim((string)($resolved['client_id'] ?? '')) !== ''
                    && trim((string)($resolved['client_secret'] ?? '')) !== '',
            ];
        }

        if ($provider === 'msteams') {
            $resolved = ProviderConfigResolver::resolve('msteams', $this->currentUserId());

            return [
                'enabled' => !empty($resolved['enabled']),
                'configured' => trim((string)($resolved['ms_tenant_id'] ?? '')) !== ''
                    && trim((string)($resolved['client_id'] ?? '')) !== ''
                    && trim((string)($resolved['client_secret'] ?? '')) !== '',
            ];
        }

        return ['enabled' => false, 'configured' => false];
    }

    public function saveGeneralSettings(string $defaultProvider, bool $allowTenantFallback): array
    {
        $defaultProvider = strtolower(trim($defaultProvider));
        if (!self::isKnownProvider($defaultProvider)) {
            return ['success' => false, 'message' => 'Unknown provider.'];
        }

        $status = $this->getProviderStatus($defaultProvider);
        if (empty($status['enabled']) || empty($status['configured'])) {
            return [
                'success' => false,
                'message' => 'The default provider must be enabled and configured first. Configure and enable it, then set it as the default.',
            ];
        }

        $ok = $this->updateAdmSetting('tangerinelive_default_provider', $defaultProvider);
        $ok = $this->updateAdmSetting('tangerinelive_allow_tenant_provider_fallback', $allowTenantFallback ? 'on' : 'off') && $ok;

        return ['success' => $ok];
    }

    public function getJitsiConfig(): array
    {
        $appSecret = (string)Get::sett('tangerinelive_jitsimeet_app_secret', '');

        return [
            'enabled' => $this->isSettingEnabled('tangerinelive_jitsimeet_enabled', 'on'),
            'configured' => true,
            'config' => [
                'domain' => (string)Get::sett('tangerinelive_jitsimeet_domain', ''),
                'app_id' => (string)Get::sett('tangerinelive_jitsimeet_app_id', ''),
                'api_key_id' => (string)Get::sett('tangerinelive_jitsimeet_api_key_id', ''),
            ],
            'secret_fields_set' => [
                'app_secret' => trim($appSecret) !== '',
            ],
        ];
    }

    public function saveJitsiConfig(array $configData, array $secretData, bool $enabled): array
    {
        $existingSecret = (string)Get::sett('tangerinelive_jitsimeet_app_secret', '');
        $appSecret = trim((string)($secretData['app_secret'] ?? ''));
        if ($appSecret === '') {
            $appSecret = $existingSecret;
        }

        $ok = $this->updateAdmSetting('tangerinelive_jitsimeet_domain', trim((string)($configData['domain'] ?? '')));
        $ok = $this->updateAdmSetting('tangerinelive_jitsimeet_app_id', trim((string)($configData['app_id'] ?? ''))) && $ok;
        $ok = $this->updateAdmSetting('tangerinelive_jitsimeet_api_key_id', trim((string)($configData['api_key_id'] ?? ''))) && $ok;
        $ok = $this->updateAdmSetting('tangerinelive_jitsimeet_app_secret', $appSecret) && $ok;
        $ok = $this->updateAdmSetting('tangerinelive_jitsimeet_enabled', $enabled ? 'on' : 'off') && $ok;

        return ['success' => $ok];
    }

    public function getTenantProviderConfig(string $provider): array
    {
        $provider = strtolower(trim($provider));
        $tenantId = $this->getProviderConfigTenantId();
        $resolved = ProviderConfigResolver::resolve($provider, $this->currentUserId());
        $secretKeys = $this->secretKeysForProvider($provider);

        $config = [];
        $secretFieldsSet = [];
        foreach ($resolved as $key => $value) {
            if (in_array($key, ['enabled', 'tenant_scope', 'source'], true)) {
                continue;
            }
            if (in_array($key, $secretKeys, true)) {
                $secretFieldsSet[$key] = trim((string)$value) !== '';
            } else {
                $config[$key] = $value;
            }
        }

        $status = $this->getProviderStatus($provider);

        return [
            'enabled' => !empty($resolved['enabled']),
            'configured' => !empty($status['configured']),
            'tenant_id' => $tenantId,
            'config' => $config,
            'secret_fields_set' => $secretFieldsSet,
        ];
    }

    public function saveTenantProviderConfig(string $provider, array $configData, array $secretData, bool $enabled): array
    {
        $provider = strtolower(trim($provider));
        $tenantId = $this->getProviderConfigTenantId();

        $existingRow = ProviderConfigStore::find($tenantId, $provider);
        $existingValues = ProviderConfigResolver::resolve($provider, $this->currentUserId());

        foreach ($secretData as $key => $value) {
            if (trim((string)$value) === '' && isset($existingValues[$key])) {
                $secretData[$key] = $existingValues[$key];
            }
        }

        $userId = $this->currentUserId() ?: null;
        $saved = ProviderConfigStore::save($tenantId, $provider, $configData, $secretData, $enabled, $userId);

        if ($saved && $provider === 'msteams') {
            $this->invalidateTeamsTokenCache($configData, $existingRow);
        }

        return ['success' => $saved];
    }

    private function secretKeysForProvider(string $provider): array
    {
        if ($provider === 'zoom') {
            return ['client_secret', 'sdk_secret'];
        }

        if ($provider === 'msteams') {
            return ['client_secret'];
        }

        return [];
    }

    private function invalidateTeamsTokenCache(array $newConfigData, ?array $existingRow): void
    {
        $newTenantId = trim((string)($newConfigData['ms_tenant_id'] ?? ''));
        $newClientId = trim((string)($newConfigData['client_id'] ?? ''));
        if ($newTenantId !== '' && $newClientId !== '') {
            \Plugin\Tangerinelive\Features\Lib\GraphTokenCache::forget(
                \Plugin\Tangerinelive\Features\Lib\MicrosoftGraphClient::buildCacheKey($newTenantId, $newClientId)
            );
        }

        if ($existingRow === null) {
            return;
        }

        $oldConfigData = json_decode((string)($existingRow['config_data'] ?? ''), true);
        $oldConfigData = is_array($oldConfigData) ? $oldConfigData : [];
        $oldTenantId = trim((string)($oldConfigData['ms_tenant_id'] ?? ''));
        $oldClientId = trim((string)($oldConfigData['client_id'] ?? ''));

        if ($oldTenantId !== '' && $oldClientId !== '' && ($oldTenantId !== $newTenantId || $oldClientId !== $newClientId)) {
            \Plugin\Tangerinelive\Features\Lib\GraphTokenCache::forget(
                \Plugin\Tangerinelive\Features\Lib\MicrosoftGraphClient::buildCacheKey($oldTenantId, $oldClientId)
            );
        }
    }

    // -----------------------------------------------------------------
    // Test Connection
    // -----------------------------------------------------------------
    public function testProviderConnection(string $provider, array $configData, array $secretData, bool $enabled): array
    {
        $provider = strtolower(trim($provider));

        if ($provider === 'jitsimeet') {
            // No secrets and no tenant scope to resolve — Jitsi's domain is
            // submitted directly, there's nothing to backfill.
            $jitsiProvider = new \Plugin\Tangerinelive\Features\Lib\JitsiProvider();
            $draftDomain = trim((string)($configData['domain'] ?? ''));

            return $jitsiProvider->testConnection($draftDomain !== '' ? $draftDomain : null);
        }

        $existingValues = ProviderConfigResolver::resolve($provider, $this->currentUserId());
        foreach ($secretData as $key => $value) {
            if (trim((string)$value) === '' && isset($existingValues[$key])) {
                $secretData[$key] = $existingValues[$key];
            }
        }

        $resolved = array_merge($configData, $secretData, ['enabled' => $enabled]);

        if ($provider === 'zoom') {
            $zoomProvider = new \Plugin\Tangerinelive\Features\Lib\ZoomProvider($resolved);

            return $zoomProvider->testConnection();
        }

        if ($provider === 'msteams') {
            $teamsProvider = new \Plugin\Tangerinelive\Features\Lib\TeamsProvider($resolved);

            return $teamsProvider->testConnection();
        }

        return ['status' => 'error', 'message' => 'Unknown provider.'];
    }

    private function isSettingEnabled(string $settingName, string $defaultValue = 'off'): bool
    {
        $rawValue = strtolower(trim((string)Get::sett($settingName, $defaultValue)));

        return in_array($rawValue, ['1', 'on', 'true', 'yes'], true);
    }

    private function updateAdmSetting(string $key, string $value): bool
    {
        $query = "UPDATE %adm_setting SET param_value = '" . sanitizeData($value) . "' WHERE param_name = '" . sanitizeData($key) . "' AND pack = 'Tangerinelive'";

        return (bool)sql_query($query);
    }
}
