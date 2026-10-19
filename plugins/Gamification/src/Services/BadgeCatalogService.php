<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\RuleRepository;

/**
 * Admin management of the tenant's badge catalog: create / edit (with
 * optional artwork), enable / disable, delete-if-unused. A badge learners
 * have ever been awarded (or that an achievement uses) is never deleted -
 * disable it instead - so grant history always resolves. Every change is
 * audited. Artwork files are written before the transaction commits and
 * cleaned up if it fails; a replaced / removed file is deleted only after
 * the change is committed.
 */
final class BadgeCatalogService
{
    public const NAME_MAX = 100;
    public const DESCRIPTION_MAX = 255;
    public const XP_MAX = 100000;
    public const MAX_OBTAINABLE = 100;

    private Db $db;
    private BadgeRepository $badges;
    private RuleRepository $rules;
    private AuditLogRepository $audit;
    private BadgeArtworkStorage $artwork;
    /** @var array<int, list<string>>|null */
    private ?array $achievementLinks = null;

    public function __construct(Db $db, BadgeArtworkStorage $artwork)
    {
        $this->db = $db;
        $this->badges = new BadgeRepository($db);
        $this->rules = new RuleRepository($db);
        $this->audit = new AuditLogRepository($db);
        $this->artwork = $artwork;
    }

    public static function current(): self
    {
        $db = Db::current();
        return new self($db, BadgeArtworkStorage::forTenant($db->scope()->tenantId()));
    }

    public function artwork(): BadgeArtworkStorage
    {
        return $this->artwork;
    }

    /** Non-archived badges, newest first, with holder counts. */
    public function catalog(): array
    {
        return $this->badges->all();
    }

    public function find(int $id): ?array
    {
        return $this->badges->find($id);
    }

    public function stats(): array
    {
        return $this->badges->stats();
    }

    /** "Criteria (linked rule)" options: manual, or one of the tenant's real rules. */
    public function criteriaOptions(): array
    {
        $options = [['value' => 'manual', 'label' => 'Manual award only']];
        foreach ($this->rules->options() as $rule) {
            $options[] = ['value' => 'rule:' . $rule['id'], 'label' => 'Rule: ' . $rule['name']];
        }
        return $options;
    }

    /** @return array<int, list<string>> badge id => names of the active achievements that award it (read once per instance) */
    private function achievementLinks(): array
    {
        return $this->achievementLinks ??= (new AchievementRepository($this->db))->badgeLinks();
    }

    /** @return array<int, string> rule id => name */
    public function ruleNames(): array
    {
        return array_column($this->rules->options(), 'name', 'id');
    }

    /**
     * Human description of how a badge is earned (tiles, learner gallery):
     * the rule that awards it; otherwise the active achievement(s) that award
     * it ("Earned by unlocking ..."); otherwise an administrator's award.
     */
    public function criteriaText(array $badge, ?array $ruleNames = null): string
    {
        if ($badge['criteria_rule_id'] === null) {
            $names = $this->achievementLinks()[(int)$badge['id']] ?? [];
            if ($names !== []) {
                return 'Earned by unlocking "' . $names[0] . '"' . (count($names) > 1 ? ' (or ' . (count($names) - 1) . ' other achievement' . (count($names) > 2 ? 's' : '') . ')' : '');
            }
            return 'Awarded manually by an administrator';
        }
        $ruleNames ??= $this->ruleNames();
        return isset($ruleNames[$badge['criteria_rule_id']]) ? 'Earned via "' . $ruleNames[$badge['criteria_rule_id']] . '"' : 'Earned automatically';
    }

    /**
     * Validates raw form input and returns clean values.
     *
     * @throws CatalogException 422 with per-field messages
     */
    public function validate(array $input): array
    {
        $errors = [];
        $text = static function ($v): ?string {
            if (!is_string($v) && !is_int($v)) {
                return null;
            }
            $v = trim((string)$v);
            return mb_check_encoding($v, 'UTF-8') ? $v : null;
        };
        $name = $text($input['name'] ?? null);
        if ($name === null || $name === '') {
            $errors['name'] = 'Badge name is required.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'Keep the name to ' . self::NAME_MAX . ' characters or fewer.';
        }
        $description = $text($input['description'] ?? null);
        if ($description === null || $description === '') {
            $errors['description'] = 'Describe how learners earn this badge.';
        } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Keep the description to ' . self::DESCRIPTION_MAX . ' characters or fewer.';
        }
        $icon = $text($input['icon'] ?? null);
        if ($icon === null || $icon === '' || strlen($icon) > 64 || !preg_match(LevelCatalogService::ICON_PATTERN, $icon)) {
            $errors['icon'] = 'Choose an icon from the list.';
        }
        $category = $text($input['category'] ?? null);
        if (!in_array($category, BadgeOptions::CATEGORIES, true)) {
            $errors['category'] = 'Select a category.';
        }
        $rarity = $text($input['rarity'] ?? null);
        if (!in_array($rarity, BadgeOptions::RARITIES, true)) {
            $errors['rarity'] = 'Select a rarity.';
        }
        $criteria = $text($input['criteria'] ?? null);
        $ruleId = null;
        if ($criteria !== 'manual') {
            if ($criteria !== null && preg_match('/^rule:(\d{1,10})$/', $criteria, $m) && $this->rules->find((int)$m[1]) !== null) {
                $ruleId = (int)$m[1];
            } else {
                $errors['criteria'] = 'Select how this badge is earned.';
            }
        }
        $xp = self::whole($input['xp_reward'] ?? null);
        if ($xp === null || $xp > self::XP_MAX) {
            $errors['xp_reward'] = 'Enter a whole number from 0 to ' . number_format(self::XP_MAX) . '.';
        }
        $max = self::whole($input['max_obtainable'] ?? null);
        if ($max === null || $max < 1 || $max > self::MAX_OBTAINABLE) {
            $errors['max_obtainable'] = 'Enter a whole number from 1 to ' . self::MAX_OBTAINABLE . '.';
        }
        if ($errors) {
            throw CatalogException::invalid($errors);
        }
        $active = $input['active'] ?? false;
        return [
            'name' => $name, 'description' => $description, 'icon' => $icon, 'category' => $category, 'rarity' => $rarity,
            'criteria_rule_id' => $ruleId, 'xp_reward' => $xp, 'max_obtainable' => $max,
            'active' => $active === true || in_array(is_string($active) ? strtolower($active) : $active, ['1', 'true', 'on', 1], true),
        ];
    }

    /**
     * @param array|null $upload an entry of $_FILES, or null for no artwork
     * @return int the new badge's id
     */
    public function create(array $input, ?array $upload, int $actorId): int
    {
        $values = $this->validate($input);
        if ($upload !== null) {
            $this->artwork->validate($upload);
        }
        $stored = null;
        try {
            return $this->db->transaction(function () use ($values, $upload, $actorId, &$stored): int {
                $id = $this->badges->insert($values, $actorId);
                if ($upload !== null) {
                    $stored = $this->artwork->store($upload, $id);
                    $this->badges->setImage($id, $stored);
                }
                $this->audit->record('badge.created', 'badge', (string)$id, $actorId, null, $values + ['image_path' => $stored]);
                return $id;
            });
        } catch (\Throwable $e) {
            $this->artwork->remove($stored);
            throw $e;
        }
    }

    /**
     * @param array|null $upload        new artwork (replaces the current one)
     * @param bool       $removeArtwork drop the current artwork (ignored with an upload)
     */
    public function update(int $id, array $input, ?array $upload, bool $removeArtwork, int $actorId): void
    {
        $values = $this->validate($input);
        if ($upload !== null) {
            $this->artwork->validate($upload);
        }
        $stored = null;
        $old = null;
        try {
            $this->db->transaction(function () use ($id, $values, $upload, $removeArtwork, $actorId, &$stored, &$old): void {
                $before = $this->badges->lock($id) ?? throw CatalogException::notFound('badge');
                $this->badges->update($id, $values, $actorId);
                $path = $before['image_path'];
                if ($upload !== null) {
                    $stored = $this->artwork->store($upload, $id);
                    [$old, $path] = [$before['image_path'], $stored];
                    $this->badges->setImage($id, $path);
                } elseif ($removeArtwork && $before['image_path'] !== null) {
                    [$old, $path] = [$before['image_path'], null];
                    $this->badges->setImage($id, null);
                }
                unset($before['earned_count']);
                $this->audit->record('badge.updated', 'badge', (string)$id, $actorId, $before, $values + ['image_path' => $path]);
            });
        } catch (\Throwable $e) {
            $this->artwork->remove($stored);
            throw $e;
        }
        $this->artwork->remove($old);
    }

    public function setActive(int $id, bool $active, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $active, $actorId): void {
            $before = $this->badges->lock($id) ?? throw CatalogException::notFound('badge');
            $this->badges->setActive($id, $active, $actorId);
            $this->audit->record($active ? 'badge.enabled' : 'badge.disabled', 'badge', (string)$id, $actorId, ['active' => $before['active']], ['active' => $active]);
        });
    }

    /** Deletes a badge nobody was ever awarded and no achievement uses. */
    public function delete(int $id, int $actorId): void
    {
        $image = null;
        $this->db->transaction(function () use ($id, $actorId, &$image): void {
            $badge = $this->badges->lock($id) ?? throw CatalogException::notFound('badge');
            if (($grants = $this->badges->grantCount($id)) > 0) {
                throw CatalogException::conflict('"' . $badge['name'] . '" has been awarded ' . $grants . ' time' . ($grants === 1 ? '' : 's') . ', so it can\'t be deleted. Disable it instead - learners keep the badges they earned.');
            }
            if (($ruleRefs = $this->badges->ruleReferences($id)) > 0) {
                throw CatalogException::conflict('"' . $badge['name'] . '" is awarded by ' . $ruleRefs . ' rule' . ($ruleRefs === 1 ? '' : 's') . ', so it can\'t be deleted. Remove it from ' . ($ruleRefs === 1 ? 'that rule' : 'those rules') . ' first, or disable it.');
            }
            if (($refs = $this->badges->achievementReferences($id)) > 0) {
                throw CatalogException::conflict('"' . $badge['name'] . '" is used by ' . $refs . ' achievement' . ($refs === 1 ? '' : 's') . ', so it can\'t be deleted. Remove it from ' . ($refs === 1 ? 'that achievement' : 'those achievements') . ' first, or disable it.');
            }
            $this->badges->delete($id);
            unset($badge['earned_count']);
            $this->audit->record('badge.deleted', 'badge', (string)$id, $actorId, $badge, null);
            $image = $badge['image_path'];
        });
        $this->artwork->remove($image);
    }

    private static function whole($value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        return is_string($value) && preg_match('/^\d{1,9}$/', trim($value)) ? (int)trim($value) : null;
    }
}
