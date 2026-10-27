<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * The default-configuration marker of the Db's tenant: the internal settings
 * row `_defaults_seed` (same pattern as `_streak_summaries`). Values:
 *
 *   pending                 defaults are owed (fresh install / new tenant)
 *   pending:<n>             owed, <n> failed attempts so far (n < 5)
 *   seeding:<token>         claimed by a runner - only ever visible inside
 *                           that runner's open transaction
 *   done:<version>:<utc>    the default configuration was created
 *   skipped:populated:<utc> the scope already held data: nothing was created
 *   failed:<n>:<utc>        <n> attempts failed: no automatic retry
 *
 * Seeding is authorised ONLY by a pending value. A missing row authorises
 * nothing. Every change is a compare-and-set on the stored value.
 */
final class DefaultsMarkerRepository
{
    public const KEY = '_defaults_seed';
    public const PENDING = 'pending';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** The stored value, or null when the scope has no marker. */
    public function get(): ?string
    {
        $value = $this->db->scalar('SELECT setting_value FROM {settings} WHERE {tenant} AND setting_key = :k', ['k' => self::KEY]);
        return $value === null || $value === false ? null : (string)$value;
    }

    /**
     * Creates the marker as pending if the scope has none. A plain INSERT
     * (no transaction of its own): inside a caller's open transaction it
     * commits or rolls back with it. Returns whether this call created it.
     */
    public function createPending(): bool
    {
        if ($this->get() !== null) {
            return false;
        }
        try {
            $this->db->insert('settings', ['setting_key' => SqlValue::string(self::KEY, 64), 'setting_value' => SqlValue::string(self::PENDING, 64)]);
            return true;
        } catch (DbException $e) {
            if ($this->get() !== null) {
                return false; // created concurrently (unique tenant + key)
            }
            throw $e;
        }
    }

    /**
     * Creates the marker with $value if the scope has none (the explicit
     * --allow-activity initialisation claims it this way, inside its own
     * transaction, so the row never exists outside it as "pending"). Returns
     * false if a marker exists, including one created concurrently.
     */
    public function insertIfAbsent(string $value): bool
    {
        if ($this->get() !== null) {
            return false;
        }
        try {
            $this->db->insert('settings', ['setting_key' => SqlValue::string(self::KEY, 64), 'setting_value' => SqlValue::string($value, 64)]);
            return true;
        } catch (DbException $e) {
            if ($this->get() !== null) {
                return false; // created concurrently (unique tenant + key)
            }
            throw $e;
        }
    }

    /** Replaces the value only if it is still $expected. Returns whether this call won. */
    public function compareAndSet(string $expected, string $new): bool
    {
        return $this->db->execute(
            'UPDATE {settings} SET setting_value = :new, updated_at = :at WHERE {tenant} AND setting_key = :k AND setting_value = :old',
            ['new' => SqlValue::string($new, 64), 'at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'k' => self::KEY, 'old' => SqlValue::string($expected, 64)]
        ) === 1;
    }

    /**
     * Maintenance (the event worker, across tenants): the scopes whose marker
     * is pending. Each is then processed in its own tenant scope.
     *
     * @return list<array{tenant: ?int, value: string}>
     */
    public function pendingScopes(): array
    {
        $out = [];
        foreach ($this->db->selectAcrossTenants('SELECT st.tenant_id AS t, st.setting_value AS v FROM {settings} st WHERE st.setting_key = :k ORDER BY st.tenant_id', ['k' => self::KEY]) as $r) {
            $value = (string)$r['v'];
            if (self::isPending($value)) {
                $out[] = ['tenant' => $r['t'] === null ? null : (int)$r['t'], 'value' => $value];
            }
        }
        return $out;
    }

    /** pending or pending:<n>. */
    public static function isPending(?string $value): bool
    {
        return $value !== null && ($value === self::PENDING || preg_match('/^pending:[1-9]\d{0,2}$/', $value) === 1);
    }

    /** Failed attempts recorded in a pending / failed value. */
    public static function attempts(?string $value): int
    {
        return $value !== null && preg_match('/^(?:pending|failed):(\d{1,3})/', $value, $m) ? (int)$m[1] : 0;
    }

    /** The marker's state word: none, pending, seeding, done, skipped, failed (or unknown). */
    public static function state(?string $value): string
    {
        if ($value === null) {
            return 'none';
        }
        $word = explode(':', $value, 2)[0];
        return in_array($word, ['pending', 'seeding', 'done', 'skipped', 'failed'], true) ? $word : 'unknown';
    }
}
