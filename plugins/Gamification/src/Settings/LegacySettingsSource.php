<?php

namespace Plugin\Gamification\Settings;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Reads the values the plugin kept in core_setting before M3 (the six
 * LEGACY_CORE_KEYS), for the one-time copy into learning_gamification_settings.
 *
 * Only values whose owner is certain are returned:
 * - core_setting has a tenant_id column: rows with tenant_id = the current
 *   tenant (Cloud) or tenant_id IS NULL (Enterprise / main instance).
 * - core_setting has no tenant_id column: the rows are install-wide. They
 *   are attributed to the Enterprise / main-instance scope (tenant_id IS
 *   NULL) only. Cloud tenants get nothing (their defaults apply), because
 *   one install-wide value cannot be proven to belong to a given tenant.
 * - Two rows for the same setting in the same scope: ambiguous, skipped.
 * Values are returned raw; SettingsService validates them.
 */
final class LegacySettingsSource
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** @return array<string, string> setting key => raw legacy value */
    public function values(): array
    {
        $names = SqlValue::stringList(array_keys(SettingsSchema::LEGACY_CORE_KEYS));
        if ($this->db->columnExists('core_setting', 'tenant_id')) {
            $rows = $this->db->select('SELECT cs.param_name, cs.param_value FROM {core_setting} cs WHERE {tenant:cs} AND cs.param_name IN (:names)', ['names' => $names]);
        } elseif ($this->db->scope()->isEnterprise()) {
            $rows = $this->db->selectAcrossTenants('SELECT cs.param_name, cs.param_value FROM {core_setting} cs WHERE cs.param_name IN (:names)', ['names' => $names]);
        } else {
            return [];
        }
        $counts = array_count_values(array_map(static fn($r) => (string)$r['param_name'], $rows));
        $out = [];
        foreach ($rows as $row) {
            $name = (string)$row['param_name'];
            if ($counts[$name] === 1 && isset(SettingsSchema::LEGACY_CORE_KEYS[$name])) {
                $out[SettingsSchema::LEGACY_CORE_KEYS[$name]] = (string)($row['param_value'] ?? '');
            }
        }
        return $out;
    }
}
