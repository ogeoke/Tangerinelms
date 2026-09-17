<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Raw CRUD access to learning_tangerinelive_provider_config. tenant_id = 0 is
 * the sentinel for the default/enterprise row (see ProviderConfigResolver for
 * the resolution order that uses this store).
 *
 * This class only reads/writes rows; it never decides *which* row applies to
 * a given request — that decision belongs to ProviderConfigResolver, kept
 * separate so callers of the resolver never need to know this table exists.
 */
final class ProviderConfigStore
{
    private const TABLE = 'learning_tangerinelive_provider_config';

    public static function find(int $tenantId, string $provider): ?array
    {
        $provider = strtolower(trim($provider));
        if ($provider === '') {
            return null;
        }

        $query = 'SELECT * FROM ' . self::TABLE
            . ' WHERE tenant_id = ' . max(0, $tenantId)
            . ' AND provider = ' . self::sqlValue($provider);

        $result = sql_query($query);
        if (!$result) {
            return null;
        }

        $row = sql_fetch_assoc($result);

        return $row ?: null;
    }

    /**
     * Upserts the config row for (tenantId, provider). $configData and
     * $secretData are plain associative arrays; $secretData is encrypted via
     * SecretCodec before it touches the database and is never returned
     * decrypted by this class — callers needing the decrypted secrets should
     * go through ProviderConfigResolver, not this store, to avoid scattering
     * decryption call sites.
     */
    public static function save(int $tenantId, string $provider, array $configData, array $secretData, bool $enabled, ?int $updatedBy = null): bool
    {
        $provider = strtolower(trim($provider));
        if ($provider === '') {
            return false;
        }

        $tenantId = max(0, $tenantId);
        $existing = self::find($tenantId, $provider);

        $configJson = json_encode($configData);
        if ($configJson === false) {
            $configJson = '{}';
        }
        $secretEncrypted = SecretCodec::encrypt($secretData);

        if ($existing === null) {
            $query = 'INSERT INTO ' . self::TABLE
                . ' (tenant_id, provider, config_data, secret_data, enabled, updated_by)'
                . ' VALUES ('
                . $tenantId . ', '
                . self::sqlValue($provider) . ', '
                . self::sqlValue($configJson) . ', '
                . self::sqlValue($secretEncrypted) . ', '
                . ($enabled ? 1 : 0) . ', '
                . ($updatedBy !== null ? (int)$updatedBy : 'NULL')
                . ')';

            return (bool)sql_query($query);
        }

        $query = 'UPDATE ' . self::TABLE . ' SET '
            . 'config_data = ' . self::sqlValue($configJson) . ', '
            . 'secret_data = ' . self::sqlValue($secretEncrypted) . ', '
            . 'enabled = ' . ($enabled ? 1 : 0) . ', '
            . 'updated_by = ' . ($updatedBy !== null ? (int)$updatedBy : 'NULL')
            . ' WHERE tenant_id = ' . $tenantId . ' AND provider = ' . self::sqlValue($provider);

        return (bool)sql_query($query);
    }

    private static function sqlValue($value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }

        $value = (string)$value;

        return "'" . sanitizeData($value) . "'";
    }
}
