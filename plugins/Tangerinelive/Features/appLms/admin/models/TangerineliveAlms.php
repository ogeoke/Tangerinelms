<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _plugins_ . '/Tangerinelive/Features/lib/ProviderFactory.php';

use FormaLms\lib\Get;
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
        $this->db = \FormaLms\db\DbConn::getInstance();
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

    public function getPerm()
    {
        return [
            "view" => "standard/view.png",
            "add" => "",
            "mod" => "",
            "del" => "",
        ];
    }

    public static function isKnownProvider(string $provider): bool
    {
        return in_array(strtolower(trim($provider)), self::PROVIDERS, true);
    }

    private function currentUserId(): int
    {
        $currentUser = \FormaLms\lib\FormaUser::getCurrentUser();

        return $currentUser ? (int)$currentUser->getIdST() : 0;
    }

    /**
     * The tenant_id scope this admin's provider-config changes apply to: a
     * cloud tenant admin gets their own tenant's row; anyone else (including
     * a superadmin, and every admin on a non-cloud install) gets the
     * default/enterprise row (0). There is no tenant picker anywhere in this
     * UI — this is what makes it impossible for an admin to edit another
     * tenant's provider configuration from this page.
     */
    public function getProviderConfigTenantId(): int
    {
        return ProviderConfigResolver::resolveTenantIdForAdmin($this->currentUserId());
    }

    // -----------------------------------------------------------------
    // Provider Overview (General Settings + per-provider status)
    // -----------------------------------------------------------------

    /**
     * Everything the overview page needs: the Default Provider selection,
     * the cloud-only tenant-fallback toggle, and — for each provider — its
     * live enabled/configured status, computed the exact same way the LMS
     * side decides whether a provider may actually be used for a meeting
     * (TangerineliveLms::isProviderEnabled()/ProviderConfigResolver), so the
     * overview never shows a status the runtime would disagree with. No
     * external HTTP calls are made here — "configured" is a purely local
     * check of which required fields are non-empty.
     */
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

    /**
     * enabled/configured for a single provider, matching
     * TangerineliveLms::isProviderEnabled()'s definition of each field
     * exactly (same required-fields lists) so the admin overview and the
     * meeting-creation form can never disagree about what "configured"
     * means.
     */
    public function getProviderStatus(string $provider): array
    {
        $provider = strtolower(trim($provider));

        if ($provider === 'jitsimeet') {
            return [
                'enabled' => $this->isSettingEnabled('tangerinelive_jitsimeet_enabled', 'on'),
                // Jitsi has no required credentials — the public meet.jit.si
                // server is a valid configuration on its own (App ID/API
                // Key/Secret are optional, JWT-auth-only extras).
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

    /**
     * Saves ONLY the Default Provider + tenant-fallback toggle — a targeted
     * update of exactly those two %adm_setting keys (never touches any
     * provider's own configuration). Rejects (returns an error string)
     * rather than silently accepting a default provider that is not
     * currently enabled + configured — Section 31: don't let the UI apply
     * an obviously-broken default. TangerineliveLms::getDefaultProvider()
     * already has its own runtime fallback for any default that becomes
     * invalid later (e.g. an admin disables it afterwards); this is the
     * proactive save-time check on top of that.
     *
     * @return array{success: bool, message?: string}
     */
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

    // -----------------------------------------------------------------
    // Jitsi (legacy global settings only — Jitsi was never brought into
    // the tenant-scoped provider_config table, and this redesign doesn't
    // change that; it has no secrets requiring tenant isolation).
    // -----------------------------------------------------------------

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

    /**
     * Targeted update of exactly Jitsi's 5 %adm_setting keys. Deliberately
     * does NOT go through SettingAdm::saveElement() (the old single-page
     * settings.php used that) — saveElement() persists an entire regroup in
     * one pass, reading every field's checkbox/enum state from $_POST, so a
     * submission containing only Jitsi's fields would read Zoom's and
     * Teams's "enabled" checkboxes as absent and silently turn them off.
     * Updating only these 5 rows directly is what makes "saving Jitsi must
     * not modify Zoom/Teams" actually true.
     */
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

    // -----------------------------------------------------------------
    // Zoom / Microsoft Teams — tenant-aware provider_config table, used
    // identically for Enterprise (tenant_id 0), a cloud superadmin (tenant_id
    // 0), and a cloud tenant admin (their own tenant_id) — the SAME
    // experience the redesign asks for, per ProviderConfigResolver's own
    // resolution order: its tenant_id=0 row already takes priority over the
    // legacy tangerinelive_zoom_*/tangerinelive_msteams_* settings once one
    // exists, so Enterprise belongs on this same path, not a separate one.
    // -----------------------------------------------------------------

    /**
     * Returns this admin's tenant-scoped view of $provider for display:
     * config values (non-secret) plus secret_fields_set booleans (never
     * real secret values) and a configured flag. Reads through
     * ProviderConfigResolver::resolve() (not ProviderConfigStore directly)
     * so what the admin sees always matches what would actually be used to
     * create a meeting right now — including the one-time legacy-settings
     * fallback for a tenant_id=0 row that doesn't exist yet, which is what
     * carries an existing Enterprise install's old Zoom/Teams credentials
     * forward into the new table the first time this page is saved.
     */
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

    /**
     * Saves this admin's tenant-scoped row for $provider only — never loops
     * over other providers, so saving Zoom cannot touch Teams and vice
     * versa. Any key in $secretData whose submitted value is blank is
     * treated as "leave unchanged" and backfilled from whatever
     * ProviderConfigResolver::resolve() currently returns for that key
     * (the tenant/default row if one exists, otherwise the legacy global
     * setting) — this is what prevents saving the form from silently
     * erasing an already-configured secret, and is also what performs the
     * one-time legacy-to-new-table migration described above.
     */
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

    /**
     * Credential rotation (Phase 2.1 §6): a cached Graph token is keyed only
     * by (ms_tenant_id, client_id) — not the secret — so if an admin rotates
     * just the client secret, the old still-valid token would otherwise keep
     * being reused (from cache) until it naturally expires, even though it
     * was obtained under the now-superseded secret. Forgetting the cache
     * entry on every save means the very next Graph call (e.g. an
     * immediate Test Connection) always authenticates fresh, using whatever
     * credentials were just saved. Also forgets the OLD (tenant_id,
     * client_id) pair's entry if either actually changed, so no orphaned
     * cache row lingers under a superseded identity.
     */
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

    /**
     * Runs "Test Connection" against the config currently in the admin form
     * (not necessarily saved yet). Blank secret fields are backfilled from
     * ProviderConfigResolver::resolve() (tenant/default row, or legacy
     * settings as a last resort) — the same source of truth used for
     * display and for save's blank-preserve — so testing right after
     * loading the masked form still exercises the real stored value.
     */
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
