<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\LevelRepository;
use Plugin\Gamification\Repositories\LevelProjectionRepository;

/**
 * Admin management of the tenant's level ladder.
 *
 * Invariants, enforced here and (thresholds, numbers) by unique indexes:
 *   - thresholds (min_xp) are whole numbers >= 0 and unique per tenant;
 *   - the ladder is ordered by threshold and level_number is always the
 *     1-based position by threshold, so the number can never contradict
 *     the order ("Move up / down" swaps two neighbours' thresholds);
 *   - there is always an active starting level at 0 (every learner starts
 *     there): it cannot be deactivated, moved off 0 or deleted.
 *
 * Every change runs in one transaction that locks the ladder, renumbers it
 * and re-projects every learner's level from their current balance
 * (LevelProjectionRepository::reprojectLevels) - XP balances and the ledger are
 * never touched. Every change is audited.
 */
final class LevelCatalogService
{
    public const NAME_MAX = 100;
    public const DESCRIPTION_MAX = 255;
    public const MIN_XP_MAX = 1000000000;
    public const MAX_LEVELS = 100;
    public const ICON_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /** Tones given to new levels in turn (the form has no colour picker). */
    public const TONES = ['slate', 'blue', 'purple', 'orange', 'yellow', 'green', 'cyan', 'pink'];

    /** The default ladder: the Enterprise SQL seed, and what a new Cloud tenant starts with. */
    public const DEFAULT_LADDER = [
        ['name' => 'Beginner', 'description' => 'Just getting started.', 'min_xp' => 0, 'icon' => 'sprout', 'tone' => 'slate'],
        ['name' => 'Explorer', 'description' => 'Building momentum across courses.', 'min_xp' => 500, 'icon' => 'compass', 'tone' => 'blue'],
        ['name' => 'Achiever', 'description' => 'Consistently finishing what you start.', 'min_xp' => 1500, 'icon' => 'target', 'tone' => 'purple'],
        ['name' => 'Expert', 'description' => 'Deep, demonstrated mastery.', 'min_xp' => 3500, 'icon' => 'award', 'tone' => 'orange'],
        ['name' => 'Master', 'description' => 'The top of the learning curve.', 'min_xp' => 7500, 'icon' => 'crown', 'tone' => 'yellow'],
    ];

    private Db $db;
    private LevelRepository $levels;
    private LevelProjectionRepository $projection;
    private AuditLogRepository $audit;

    public function __construct(Db $db)
    {
        $this->db = $db;
        $this->levels = new LevelRepository($db);
        $this->projection = new LevelProjectionRepository($db);
        $this->audit = new AuditLogRepository($db);
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    /** Every level (active or not), ordered by threshold. */
    public function ladder(): array
    {
        return $this->levels->all();
    }

    public function find(int $id): ?array
    {
        return $this->levels->find($id);
    }

    /**
     * Gives a tenant without any level the default ladder (Cloud tenants are
     * not seeded by SQL). Safe to race: the unique indexes let one seed win.
     */
    public function ensureDefaults(): void
    {
        if ($this->levels->count() > 0) {
            return;
        }
        try {
            $this->db->transaction(function (): void {
                foreach (self::DEFAULT_LADDER as $i => $level) {
                    $this->levels->insert($level + ['active' => true], $i + 1, null);
                }
            });
        } catch (DbException $e) {
            if ($this->levels->count() === 0) {
                throw $e;
            }
        }
    }

    /**
     * Validates admin input (raw strings from the form) and returns clean
     * values. Field keys match the form's input names.
     *
     * @throws CatalogException 422 with per-field messages
     */
    public static function validate(array $input): array
    {
        $errors = [];
        $name = self::text($input['name'] ?? null);
        if ($name === null || $name === '') {
            $errors['name'] = 'Level name is required.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'Keep the name to ' . self::NAME_MAX . ' characters or fewer.';
        }
        $description = self::text($input['description'] ?? '');
        if ($description === null) {
            $errors['description'] = 'The description contains invalid characters.';
        } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Keep the description to ' . self::DESCRIPTION_MAX . ' characters or fewer.';
        }
        $minXp = self::wholeNumber($input['min_xp'] ?? null);
        if ($minXp === null || $minXp > self::MIN_XP_MAX) {
            $errors['min_xp'] = 'Enter a whole number of 0 or more.';
        }
        $icon = self::text($input['icon'] ?? null);
        if ($icon === null || $icon === '' || strlen($icon) > 64 || !preg_match(self::ICON_PATTERN, $icon)) {
            $errors['icon'] = 'Choose an icon from the list.';
        }
        $active = $input['active'] ?? false;
        $active = $active === true || in_array(is_string($active) ? strtolower($active) : $active, ['1', 'true', 'on', 1], true);
        if ($errors) {
            throw CatalogException::invalid($errors);
        }
        return ['name' => $name, 'description' => $description === '' ? null : $description, 'min_xp' => $minXp, 'icon' => $icon, 'active' => $active];
    }

    /** @return int the new level's id */
    public function create(array $input, int $actorId): int
    {
        $values = self::validate($input);
        return $this->mutate(function (array $ladder) use ($values, $actorId): int {
            if (count($ladder) >= self::MAX_LEVELS) {
                throw CatalogException::conflict('A ladder can have at most ' . self::MAX_LEVELS . ' levels.');
            }
            $this->requireFreeThreshold($ladder, $values['min_xp'], null);
            if ($ladder === [] && $values['min_xp'] !== 0) {
                throw CatalogException::invalid(['min_xp' => 'The first level starts at 0.']);
            }
            if ($values['min_xp'] === 0 && !$values['active']) {
                throw CatalogException::invalid(['min_xp' => 'The starting level (0) must be active.']);
            }
            $values['tone'] = self::TONES[count($ladder) % count(self::TONES)];
            $maxNumber = array_reduce($ladder, static fn($m, $l) => max($m, $l['level_number']), 0);
            $id = $this->levels->insert($values, $maxNumber + 1, $actorId);
            $this->audit->record('level.created', 'level', (string)$id, $actorId, null, $values);
            return $id;
        });
    }

    public function update(int $id, array $input, int $actorId): void
    {
        $values = self::validate($input);
        $this->mutate(function (array $ladder) use ($id, $values, $actorId): void {
            $before = $this->inLadder($ladder, $id);
            if ($before['min_xp'] === 0 && $values['min_xp'] !== 0) {
                throw CatalogException::invalid(['min_xp' => 'The starting level always begins at 0. Every learner starts here.']);
            }
            if ($before['min_xp'] === 0 && !$values['active']) {
                throw CatalogException::invalid(['active' => 'The starting level can\'t be disabled. Every learner starts here.']);
            }
            $this->requireFreeThreshold($ladder, $values['min_xp'], $id);
            $this->levels->update($id, $values, $actorId);
            $this->audit->record('level.updated', 'level', (string)$id, $actorId, $before, $values);
        });
    }

    public function setActive(int $id, bool $active, int $actorId): void
    {
        $this->mutate(function (array $ladder) use ($id, $active, $actorId): void {
            $before = $this->inLadder($ladder, $id);
            if (!$active && $before['min_xp'] === 0) {
                throw CatalogException::conflict('The starting level can\'t be disabled. Every learner starts here.');
            }
            $this->levels->setActive($id, $active, $actorId);
            $this->audit->record($active ? 'level.enabled' : 'level.disabled', 'level', (string)$id, $actorId, ['active' => $before['active']], ['active' => $active]);
        });
    }

    /**
     * Moves a level one rung up or down: it swaps thresholds with its
     * neighbour, so the order (and the numbers) follow the thresholds.
     */
    public function move(int $id, string $direction, int $actorId): void
    {
        if (!in_array($direction, ['up', 'down'], true)) {
            throw CatalogException::invalid(['direction' => 'Move up or down.']);
        }
        $this->mutate(function (array $ladder) use ($id, $direction, $actorId): void {
            $level = $this->inLadder($ladder, $id);
            $index = array_search($id, array_column($ladder, 'id'), true);
            $other = $ladder[$direction === 'up' ? $index - 1 : $index + 1] ?? null;
            if ($other === null) {
                throw CatalogException::conflict($direction === 'up' ? 'This is already the first level.' : 'This is already the last level.');
            }
            $newBase = $level['min_xp'] === 0 ? $other : ($other['min_xp'] === 0 ? $level : null);
            if ($newBase !== null && !$newBase['active']) {
                throw CatalogException::conflict('A disabled level can\'t become the starting level. Enable it first.');
            }
            // Swap through a temporary threshold so the unique index never sees a duplicate.
            $this->levels->setThreshold($level['id'], -1, $actorId);
            $this->levels->setThreshold($other['id'], $level['min_xp'], $actorId);
            $this->levels->setThreshold($level['id'], $other['min_xp'], $actorId);
            $this->audit->record('level.moved', 'level', (string)$id, $actorId, ['min_xp' => $level['min_xp']], ['min_xp' => $other['min_xp'], 'swapped_with' => $other['id']]);
        });
    }

    /**
     * Deletes a level when it is safe: not the starting level, and not the
     * target of an achievement. Learners on it are re-projected first (the
     * level is a projection of the balance; no history references it).
     */
    public function delete(int $id, int $actorId): void
    {
        $this->mutate(function (array $ladder) use ($id, $actorId): void {
            $level = $this->inLadder($ladder, $id);
            if ($level['min_xp'] === 0) {
                throw CatalogException::conflict('The starting level can\'t be deleted. Every learner starts here.');
            }
            if (($refs = $this->levels->achievementReferences($id)) > 0) {
                throw CatalogException::conflict('This level is the target of ' . $refs . ' achievement' . ($refs === 1 ? '' : 's') . ', so it can\'t be deleted. Disable it instead.');
            }
            $remaining = array_values(array_filter($this->levels->activeLadder(), static fn($l) => $l['id'] !== $id));
            $this->projection->reprojectLevels($remaining);
            $this->levels->delete($id);
            $this->audit->record('level.deleted', 'level', (string)$id, $actorId, $level, null);
        });
    }

    // ------------------------------------------------------------------ internals

    /**
     * Runs a ladder change in one transaction: lock the ladder, apply, check
     * the starting-level invariant, renumber by threshold, re-project levels.
     */
    private function mutate(callable $change)
    {
        return $this->db->transaction(function () use ($change) {
            $result = $change($this->levels->lockLadder());
            $this->levels->renumber();
            $active = $this->levels->activeLadder();
            if ($active === [] || $active[0]['min_xp'] !== 0) {
                throw CatalogException::conflict('The ladder needs an active starting level at 0.');
            }
            $this->projection->reprojectLevels($active);
            return $result;
        });
    }

    private function inLadder(array $ladder, int $id): array
    {
        foreach ($ladder as $level) {
            if ($level['id'] === $id) {
                return $level;
            }
        }
        throw CatalogException::notFound('level');
    }

    private function requireFreeThreshold(array $ladder, int $minXp, ?int $exceptId): void
    {
        foreach ($ladder as $level) {
            if ($level['min_xp'] === $minXp && $level['id'] !== $exceptId) {
                throw CatalogException::invalid(['min_xp' => 'Level ' . $level['level_number'] . ' (' . $level['name'] . ') already starts at ' . number_format($minXp) . '. Each level needs its own threshold.']);
            }
        }
    }

    private static function text($value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = trim((string)$value);
        return mb_check_encoding($value, 'UTF-8') ? $value : null;
    }

    private static function wholeNumber($value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (!is_string($value) || !preg_match('/^\d{1,10}$/', trim($value))) {
            return null;
        }
        return (int)trim($value);
    }
}
