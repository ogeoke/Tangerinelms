<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * Streak Tracking S5: the freshness marker of a tenant's cached streak
 * summaries (user_state current_streak / longest_streak /
 * last_activity_date) - an internal row of the tenant's settings
 * (setting_key "_streak_summaries", like "_legacy_migrated"), never shown or
 * posted as a setting. JSON:
 *
 *   mode      the qualifying-activity mode the summaries reflect (or are
 *             being rebuilt for)
 *   state     current | rebuilding
 *   token     changes on every new rebuild request (a later mode change
 *             supersedes a running rebuild)
 *   cursor    the rebuild's keyset position (StreakRebuildService)
 *   total     learners to rebuild when it was requested (progress)
 *   done      learners rebuilt so far; failed: learners that failed in
 *             the last pass (the next pass retries them)
 *   since     when the state began (UTC)
 *   reconcile (S6) a pending streak-achievement reconciliation: token,
 *             cursor (keyset by user id), done, unlocked
 *   reconciled (S6) true once a reconciliation completed for these
 *             summaries; absent / false on a marker that never had one
 *             (a rebuild just completed, or a tenant from before S6)
 *
 * Every change is a compare-and-set on the stored text, so concurrent
 * workers, a CLI rebuild and a settings save never overwrite each other's
 * newer state.
 */
final class StreakSummaryStateRepository
{
    public const KEY = '_streak_summaries';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** The stored text, or null when the tenant has no marker yet. */
    public function raw(): ?string
    {
        $value = $this->db->scalar('SELECT setting_value FROM {settings} WHERE {tenant} AND setting_key = :k', ['k' => self::KEY]);
        return $value === null || $value === false ? null : (string)$value;
    }

    public static function decode(?string $raw): ?array
    {
        if ($raw === null) {
            return null;
        }
        $state = json_decode($raw, true);
        return is_array($state) && isset($state['mode'], $state['state']) && is_string($state['mode']) && in_array($state['state'], ['current', 'rebuilding'], true) ? $state : null;
    }

    public static function encode(array $state): string
    {
        return (string)json_encode($state, JSON_UNESCAPED_SLASHES);
    }

    /**
     * Replaces the marker only if it is still $expected (null = no row yet).
     * Returns whether this call won.
     */
    public function compareAndSet(?string $expected, array $state): bool
    {
        $new = self::encode($state);
        if ($expected === null) {
            try {
                $this->db->insert('settings', ['setting_key' => SqlValue::string(self::KEY, 64), 'setting_value' => SqlValue::string($new), 'updated_at' => SqlValue::dateTime(new \DateTimeImmutable('now'))]);
                return true;
            } catch (DbException $e) {
                return false; // created concurrently
            }
        }
        return $this->db->execute(
            'UPDATE {settings} SET setting_value = :v, updated_at = :at WHERE {tenant} AND setting_key = :k AND setting_value = :old',
            ['v' => SqlValue::string($new), 'at' => SqlValue::dateTime(new \DateTimeImmutable('now')), 'k' => self::KEY, 'old' => SqlValue::string($expected)]
        ) === 1;
    }

    /** Writes the marker whatever it holds (a settings save: the newest request always wins). */
    public function replace(array $state): void
    {
        for ($i = 0; $i < 5; $i++) {
            if ($this->compareAndSet($this->raw(), $state)) {
                return;
            }
        }
        throw new \RuntimeException('The streak summary state could not be updated.');
    }

    /**
     * Maintenance (the event worker, across tenants): every tenant with
     * settings, its qualifying-activity setting and its marker text.
     *
     * @return list<array{tenant: ?int, mode: ?string, marker: ?string}>
     */
    public function allTenants(): array
    {
        $out = [];
        foreach ($this->db->selectAcrossTenants('SELECT st.tenant_id AS t, st.setting_key AS k, st.setting_value AS v FROM {settings} st WHERE st.setting_key IN (:keys) ORDER BY st.tenant_id', ['keys' => SqlValue::stringList(['streak_qualifying_activity', self::KEY], 64)]) as $r) {
            $tenant = $r['t'] === null ? 'enterprise' : 't' . (int)$r['t'];
            $out[$tenant] ??= ['tenant' => $r['t'] === null ? null : (int)$r['t'], 'mode' => null, 'marker' => null];
            $out[$tenant][$r['k'] === self::KEY ? 'marker' : 'mode'] = $r['v'] === null ? null : (string)$r['v'];
        }
        return array_values($out);
    }
}
