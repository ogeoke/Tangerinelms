<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Settings\SettingsSchema;

/**
 * Stored settings of the Db's tenant (learning_gamification_settings).
 * Values are strings in their stored form (see SettingsSchema); typing and
 * validation belong to SettingsService. Every call is tenant-scoped through
 * Db: Cloud tenant_id = <tenant>, Enterprise tenant_id IS NULL.
 */
final class SettingsRepository
{
    private const MAX_VALUE = 4000;

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    public function get(string $key): ?string
    {
        $this->assertKey($key);
        $value = $this->db->scalar('SELECT setting_value FROM {settings} WHERE {tenant} AND setting_key = :k', ['k' => $key]);
        return $value === null ? null : (string)$value;
    }

    public function exists(string $key): bool
    {
        $this->assertKey($key);
        return (int)$this->db->scalar('SELECT COUNT(*) FROM {settings} WHERE {tenant} AND setting_key = :k', ['k' => $key]) > 0;
    }

    /** @return array<string, string> key => stored value, for this tenant */
    public function getAll(): array
    {
        $out = [];
        foreach ($this->rows() as $key => $row) {
            $out[$key] = $row['value'];
        }
        return $out;
    }

    /**
     * Stored rows with their provenance. updated_at is NULL for values that
     * were seeded (SQL or default seeding) and never saved by an admin.
     *
     * @return array<string, array{value: string, updated_at: ?string}>
     */
    public function rows(): array
    {
        $out = [];
        foreach ($this->db->select('SELECT setting_key, setting_value, updated_at FROM {settings} WHERE {tenant} ORDER BY setting_key') as $row) {
            $out[(string)$row['setting_key']] = ['value' => (string)($row['setting_value'] ?? ''), 'updated_at' => $row['updated_at'] !== null ? (string)$row['updated_at'] : null];
        }
        return $out;
    }

    /** Creates or replaces a value, recording who changed it. */
    public function set(string $key, string $value, ?int $actorId): void
    {
        $this->setMany([$key => $value], $actorId);
    }

    /**
     * Creates or replaces several values in one transaction.
     *
     * @param array<string, string> $values
     */
    public function setMany(array $values, ?int $actorId): void
    {
        foreach ($values as $key => $value) {
            $this->assertKey((string)$key);
        }
        $this->db->transaction(function () use ($values, $actorId): void {
            $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
            foreach ($values as $key => $value) {
                $set = ['setting_value' => $this->value($value), 'updated_at' => $now, 'updated_by' => SqlValue::nullableInt($actorId)];
                if ($this->exists((string)$key)) {
                    $this->db->update('settings', $set, 'setting_key = :k', ['k' => (string)$key]);
                } elseif (!$this->insert((string)$key, $set)) {
                    // Created concurrently: this write still wins.
                    $this->db->update('settings', $set, 'setting_key = :k', ['k' => (string)$key]);
                }
            }
        });
    }

    /**
     * Inserts a system value (default or migrated) only if the key has no
     * row yet; returns whether this call created it. updated_at stays NULL:
     * nobody has saved it. Safe to race - a concurrent insert of the same
     * key is detected through the unique (tenant, key) index.
     */
    public function insertIfMissing(string $key, string $value): bool
    {
        $this->assertKey($key);
        if ($this->exists($key)) {
            return false;
        }
        return $this->insert($key, ['setting_value' => $this->value($value)]);
    }

    /**
     * Replaces a value that was seeded and never saved by an admin
     * (updated_at IS NULL). An admin's value is never touched. Returns
     * whether a row changed.
     */
    public function replaceSeeded(string $key, string $value): bool
    {
        $this->assertKey($key);
        return $this->db->execute(
            'UPDATE {settings} SET setting_value = :v, updated_at = :at WHERE {tenant} AND setting_key = :k AND updated_at IS NULL',
            ['v' => $this->value($value), 'at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'k' => $key]
        ) > 0;
    }

    /** @param array<string, mixed> $columns */
    private function insert(string $key, array $columns): bool
    {
        try {
            $this->db->insert('settings', ['setting_key' => SqlValue::string($key, 64)] + $columns);
            return true;
        } catch (DbException $e) {
            // Tangerine365's MSSQL driver does not expose error codes, so a unique
            // violation is recognised by the row now existing.
            if ($this->exists($key)) {
                return false;
            }
            throw $e;
        }
    }

    private function value(string $value): SqlValue
    {
        return SqlValue::string($value, self::MAX_VALUE);
    }

    private function assertKey(string $key): void
    {
        if (!SettingsSchema::has($key) && !SettingsSchema::isInternal($key)) {
            throw new \InvalidArgumentException('Unknown Gamification setting "' . $key . '".');
        }
    }
}
