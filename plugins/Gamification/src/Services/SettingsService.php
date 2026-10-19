<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\SettingsRepository;
use Plugin\Gamification\Settings\LegacySettingsSource;
use Plugin\Gamification\Settings\SettingsSchema;

/**
 * Typed, validated Gamification settings for the Db's tenant.
 *
 * First use per tenant (initialise()) is idempotent and safe to race:
 *   1. once per tenant, copy customised legacy core_setting values that can
 *      be attributed to this tenant (LegacySettingsSource) - into missing
 *      rows, or over rows that were only ever seeded (updated_at IS NULL);
 *      a value an admin saved is never overwritten;
 *   2. insert every missing key with its SettingsSchema default.
 *
 * Reads are cached for the rest of the request, per tenant (the cache key
 * is the tenant id, or "enterprise" for NULL; the two never share an entry).
 * save() clears that tenant's entry.
 */
final class SettingsService
{
    /** @var array<string, array<string, bool|string|int>> request-local cache, per tenant */
    private static array $cache = [];

    private Db $db;
    private SettingsRepository $repository;

    public function __construct(Db $db)
    {
        $this->db = $db;
        $this->repository = new SettingsRepository($db);
    }

    /** Settings of the current LMS request's tenant. */
    public static function current(): self
    {
        return new self(Db::current());
    }

    /** @return array<string, bool|string|int> every setting, typed */
    public function all(): array
    {
        $cacheKey = $this->cacheKey();
        if (!isset(self::$cache[$cacheKey])) {
            $stored = $this->initialise();
            $values = [];
            foreach (SettingsSchema::keys() as $key) {
                $values[$key] = SettingsSchema::fromStored($key, $stored[$key] ?? null);
            }
            self::$cache[$cacheKey] = $values;
        }
        return self::$cache[$cacheKey];
    }

    /** @return bool|string|int */
    public function get(string $key)
    {
        if (!SettingsSchema::has($key)) {
            throw new \InvalidArgumentException('Unknown Gamification setting "' . $key . '".');
        }
        return $this->all()[$key];
    }

    /**
     * One setting read from storage now, bypassing the request cache (the
     * default when not stored yet). For long-running workers that must act on
     * the setting as it is at this moment - e.g. the streak qualifying mode
     * and module switch when deciding a streak achievement (Streak Tracking S6).
     *
     * @return bool|string|int
     */
    public function fresh(string $key)
    {
        if (!SettingsSchema::has($key)) {
            throw new \InvalidArgumentException('Unknown Gamification setting "' . $key . '".');
        }
        return SettingsSchema::fromStored($key, $this->repository->get($key));
    }

    public function isEnabled(): bool
    {
        return (bool)$this->get('enabled');
    }

    /**
     * Validates and saves settings for this tenant, audited. Only keys in
     * $values change; every value is validated first (nothing is written if
     * any is invalid).
     *
     * @param array<string, mixed> $values typed values keyed by setting key
     * @return array<string, bool|string|int> all settings after the save
     * @throws SettingsValidationException
     */
    public function save(array $values, ?int $actorId): array
    {
        $errors = [];
        $clean = [];
        foreach ($values as $key => $value) {
            if (!SettingsSchema::has((string)$key)) {
                $errors[(string)$key] = 'Unknown setting.';
                continue;
            }
            try {
                $clean[$key] = SettingsSchema::validate($key, $value);
            } catch (\InvalidArgumentException $e) {
                $errors[$key] = $e->getMessage();
            }
        }
        if ($errors) {
            throw new SettingsValidationException($errors);
        }
        $before = $this->all();
        $changed = array_filter($clean, static fn($v, $k) => $before[$k] !== $v, ARRAY_FILTER_USE_BOTH);
        if ($changed) {
            $stored = [];
            foreach ($changed as $key => $value) {
                $stored[$key] = SettingsSchema::toStored($key, $value);
            }
            $this->db->transaction(function () use ($stored, $changed, $before, $actorId): void {
                $this->repository->setMany($stored, $actorId);
                if (isset($changed['streak_qualifying_activity'])) {
                    // Streak Tracking S5: the cached summaries are stale for the new mode until rebuilt (StreakSummaryStatus).
                    // Its completion also reconciles the streak achievements (S6).
                    (new StreakSummaryStatus($this->db))->request((string)$changed['streak_qualifying_activity']);
                } elseif (($changed['module_streaks'] ?? null) === true) {
                    // S6: Streaks switched back on - achievements earned while it was off are reconciled by the worker.
                    (new StreakSummaryStatus($this->db))->requestReconcile();
                }
                (new AuditLogRepository($this->db))->record(
                    'settings.update', 'settings', null, $actorId,
                    array_intersect_key($before, $changed), $changed
                );
            });
        }
        unset(self::$cache[$this->cacheKey()]);
        return $this->all();
    }

    /**
     * Ensures this tenant has a row for every setting (migrating legacy
     * values once). Returns the stored values.
     *
     * @return array<string, string>
     */
    public function initialise(): array
    {
        $rows = $this->repository->rows();
        $missing = array_diff(SettingsSchema::keys(), array_keys($rows));
        $needsMigration = !isset($rows[SettingsSchema::LEGACY_MIGRATED]);
        if (!$missing && !$needsMigration) {
            return array_map(static fn($r) => $r['value'], $rows);
        }
        $this->db->transaction(function () use ($rows, $needsMigration): void {
            if ($needsMigration) {
                foreach ($this->legacyValues() as $key => $raw) {
                    try {
                        $value = SettingsSchema::toStored($key, SettingsSchema::validate($key, SettingsSchema::parse($key, $raw)));
                    } catch (\InvalidArgumentException $e) {
                        continue; // an invalid legacy value is ignored; the default applies
                    }
                    if (!isset($rows[$key])) {
                        $this->repository->insertIfMissing($key, $value);
                    } elseif ($rows[$key]['updated_at'] === null && $rows[$key]['value'] !== $value) {
                        $this->repository->replaceSeeded($key, $value);
                    }
                }
                $this->repository->insertIfMissing(SettingsSchema::LEGACY_MIGRATED, gmdate('Y-m-d H:i:s'));
            }
            $fresh = !isset($rows['streak_qualifying_activity']);
            foreach (SettingsSchema::storedDefaults() as $key => $default) {
                $this->repository->insertIfMissing($key, $default);
            }
            if ($fresh) {
                // Streak Tracking S5: a tenant's first settings - no streak history to rebuild yet, so its
                // summaries are current for the initial mode (a migrated legacy mode differs and is rebuilt).
                $mode = (string)($this->repository->get('streak_qualifying_activity') ?? 'course_progress');
                (new \Plugin\Gamification\Repositories\StreakSummaryStateRepository($this->db))->compareAndSet(null, StreakSummaryStatus::marker($mode, 'current'));
            }
        });
        return $this->repository->getAll();
    }

    /** Clears the request cache (tests, or after out-of-band changes). */
    public static function flushCache(): void
    {
        self::$cache = [];
    }

    /** @return array<string, string> */
    private function legacyValues(): array
    {
        try {
            return (new LegacySettingsSource($this->db))->values();
        } catch (DbException $e) {
            // No readable core_setting: nothing to migrate, defaults apply.
            error_log('[Gamification] Legacy settings could not be read: ' . $e->getMessage());
            return [];
        }
    }

    private function cacheKey(): string
    {
        $tenant = $this->db->scope()->tenantId();
        return $tenant === null ? 'enterprise' : 't' . $tenant;
    }
}
