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

    public function printSelectBox($name, $selectedValue = null): string
    {
        $select = "<select name=\"option[$name]\" id=\"$name\" class=\"form-control\">\n";

        $options = [
            'on' => 'On',
            'off' => 'Off'
        ];

        foreach ($options as $value => $label) {
            $isSelected = ($selectedValue === $value) ? 'selected' : '';
            $select .= "<option value=\"$value\" $isSelected>$label</option>\n";
        }

        $select .= "</select>";

        return $select;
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
        $currentUser = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = $currentUser ? (int)$currentUser->getIdST() : 0;

        return ProviderConfigResolver::resolveTenantIdForAdmin($userId);
    }

    /**
     * Returns this admin's tenant-scoped row for $provider, decrypted, with
     * secret values replaced by a boolean has_secret flag rather than the
     * real value — the raw secret is never sent to this admin model's
     * caller for display purposes.
     */
    public function getTenantProviderConfig(string $provider): array
    {
        $tenantId = $this->getProviderConfigTenantId();
        $row = ProviderConfigStore::find($tenantId, $provider);

        if ($row === null) {
            return ['enabled' => false, 'tenant_id' => $tenantId, 'config' => [], 'secret_fields_set' => []];
        }

        $configData = json_decode((string)($row['config_data'] ?? ''), true);
        $configData = is_array($configData) ? $configData : [];
        $secretData = SecretCodec::decrypt($row['secret_data'] ?? null);

        $secretFieldsSet = [];
        foreach ($secretData as $key => $value) {
            $secretFieldsSet[$key] = trim((string)$value) !== '';
        }

        return [
            'enabled' => !empty($row['enabled']),
            'tenant_id' => $tenantId,
            'config' => $configData,
            'secret_fields_set' => $secretFieldsSet,
        ];
    }

    /**
     * Saves this admin's tenant-scoped row for $provider. Any key in
     * $secretData whose submitted value is blank is treated as "leave
     * unchanged" and is backfilled from the currently-stored secret (the
     * admin UI submits blanks for secret fields showing the masked
     * placeholder, never the real value) — this is what prevents saving the
     * form from silently erasing an already-configured secret.
     */
    public function saveTenantProviderConfig(string $provider, array $configData, array $secretData, bool $enabled): bool
    {
        $tenantId = $this->getProviderConfigTenantId();

        $existing = ProviderConfigStore::find($tenantId, $provider);
        $existingSecrets = $existing !== null ? SecretCodec::decrypt($existing['secret_data'] ?? null) : [];

        foreach ($secretData as $key => $value) {
            if (trim((string)$value) === '' && isset($existingSecrets[$key])) {
                $secretData[$key] = $existingSecrets[$key];
            }
        }

        $currentUser = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = $currentUser ? (int)$currentUser->getIdST() : null;

        $saved = ProviderConfigStore::save($tenantId, $provider, $configData, $secretData, $enabled, $userId);

        if ($saved && $provider === 'msteams') {
            $this->invalidateTeamsTokenCache($configData, $existing);
        }

        return $saved;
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

    /**
     * Runs "Test Connection" against the config currently in the admin form
     * (not necessarily saved yet) — $configData/$secretData are merged with
     * the caller's blank-means-unchanged secret handling already applied
     * (see saveTenantProviderConfig's comment), then a real provider
     * instance is built directly (bypassing ProviderFactory/resolver, since
     * we're testing draft values, not resolving what's persisted) and its
     * testConnection() is called.
     */
    public function testProviderConnection(string $provider, array $configData, array $secretData, bool $enabled): array
    {
        // Same blank-means-unchanged backfill as saveTenantProviderConfig(), so
        // testing right after loading the masked form (without re-entering an
        // already-saved secret) still exercises the real stored value.
        $tenantId = $this->getProviderConfigTenantId();
        $existing = ProviderConfigStore::find($tenantId, $provider);
        $existingSecrets = $existing !== null ? SecretCodec::decrypt($existing['secret_data'] ?? null) : [];
        foreach ($secretData as $key => $value) {
            if (trim((string)$value) === '' && isset($existingSecrets[$key])) {
                $secretData[$key] = $existingSecrets[$key];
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

}
