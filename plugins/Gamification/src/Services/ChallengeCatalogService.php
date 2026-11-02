<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Challenges\ChallengeState;
use Plugin\Gamification\Challenges\ChallengeTypes;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\ChallengeRepository;
use Plugin\Gamification\Repositories\RewardRepository;
use Plugin\Gamification\Rewards\RewardRequest;
use Plugin\Gamification\Rules\ConditionEvaluator;

/**
 * Admin side of challenges (Phase 5A): validation and persistence of the
 * Challenge Builder, enable / disable, end early. Tenant-scoped through Db;
 * every change is audited. Nothing here counts progress or pays a reward.
 *
 * Edit policy: once a learner takes part (a participant or a counted
 * event exists) the fields that define WHAT is counted and WHAT it pays are
 * locked - type, trigger, conditions, target, opt-in, reward, badge,
 * maximum winners, eligibility, start date - so existing progress is never
 * invalidated or silently reset. Title, description and icon stay
 * editable; the end date may move, but not into the past.
 *
 * Challenges are never deleted (the builder has no Delete): Disable hides
 * one and stops it counting; its participation and reward history stays.
 */
final class ChallengeCatalogService
{
    public const TITLE_MAX = 100;
    public const DESCRIPTION_MAX = 255;
    public const MAX_WINNERS = 100000;

    /** Builder fields that cannot change once a learner took part. */
    public const LOCKED_AFTER_PARTICIPATION = ['type', 'trigger', 'conditions', 'target', 'opt_in', 'xp', 'badge', 'gift', 'max_winners', 'eligibility', 'start_date'];

    private Db $db;
    private ChallengeRepository $challenges;
    private BadgeRepository $badges;
    private AuditLogRepository $audit;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    private \DateTimeZone $timezone;

    public function __construct(Db $db, ?callable $clock = null, ?\DateTimeZone $timezone = null)
    {
        $this->db = $db;
        $this->challenges = new ChallengeRepository($db);
        $this->badges = new BadgeRepository($db);
        $this->audit = new AuditLogRepository($db);
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now');
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    public function catalog(): array
    {
        return $this->challenges->all();
    }

    public function find(int $id): ?array
    {
        return $this->challenges->find($id);
    }

    public function now(): string
    {
        return ChallengeState::local(($this->clock)(), $this->timezone);
    }

    public function hasHistory(int $id): bool
    {
        return $this->challenges->hasHistory($id);
    }

    /**
     * Validates Challenge Builder input: type, title, icon, description,
     * trigger, conditions (list or JSON list), target, xp, badge (id or
     * empty), max_winners, eligibility, opt_in, start_date, end_date (Y-m-d).
     *
     * @throws CatalogException 422 with per-field messages
     */
    public function validate(array $in): array
    {
        $errors = [];
        $text = static function ($v): ?string {
            if (!is_string($v) && !is_int($v)) {
                return null;
            }
            $v = trim((string)$v);
            return mb_check_encoding($v, 'UTF-8') ? $v : null;
        };
        $whole = static function ($v, int $min, int $max): ?int {
            $v = is_int($v) ? (string)$v : (is_string($v) ? trim($v) : '');
            return preg_match('/^\d{1,9}$/', $v) && (int)$v >= $min && (int)$v <= $max ? (int)$v : null;
        };
        $type = $text($in['type'] ?? null) ?? '';
        if (!ChallengeTypes::has($type)) {
            $errors['type'] = 'Select a challenge type.';
        }
        $title = $text($in['title'] ?? null);
        if ($title === null || $title === '') {
            $errors['title'] = 'Enter a challenge title.';
        } elseif (mb_strlen($title) > self::TITLE_MAX) {
            $errors['title'] = 'Keep the title to ' . self::TITLE_MAX . ' characters or fewer.';
        }
        $icon = $text($in['icon'] ?? null);
        if ($icon === null || $icon === '' || strlen($icon) > 64 || !preg_match(LevelCatalogService::ICON_PATTERN, $icon)) {
            $errors['icon'] = 'Choose an icon from the list.';
        }
        $description = $text($in['description'] ?? null);
        if ($description === null || $description === '') {
            $errors['description'] = 'Describe what learners need to do.';
        } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Keep the description to ' . self::DESCRIPTION_MAX . ' characters or fewer.';
        }

        $trigger = $text($in['trigger'] ?? null) ?? '';
        $conditions = [];
        if (!ChallengeTypes::isTrigger($trigger)) {
            $errors['trigger'] = 'Select the event that moves learner progress forward.';
        } elseif ($type === ChallengeTypes::SCORE && !in_array($trigger, ChallengeTypes::SCORE_TRIGGERS, true)) {
            $errors['trigger'] = 'A Score challenge counts a test: choose Test Completed or Test Passed.';
        } else {
            try {
                $conditions = ConditionEvaluator::parse($trigger, self::list($in['conditions'] ?? []));
            } catch (\InvalidArgumentException $e) {
                $errors['conditions'] = str_replace('A rule can', 'A challenge can', $e->getMessage());
            }
            if ($type === ChallengeTypes::SCORE && !isset($errors['conditions'])
                && array_filter($conditions, static fn($c) => $c->field === 'score' && in_array($c->operator, ChallengeTypes::SCORE_OPERATORS, true)) === []) {
                $errors['conditions'] = 'A Score challenge needs a score condition (Score is at least / greater than / equals).';
            }
        }

        $target = $whole($in['target'] ?? null, 1, ChallengeTypes::TARGET_MAX);
        if ($target === null) {
            $errors['target'] = 'Enter a whole number from 1 to ' . number_format(ChallengeTypes::TARGET_MAX) . '.';
        }
        $xp = $whole($in['xp'] ?? null, 0, RewardRequest::MAX_AMOUNT);
        if ($xp === null) {
            $errors['xp'] = 'Enter a whole number from 0 to ' . number_format(RewardRequest::MAX_AMOUNT) . '.';
        }
        $badgeId = null;
        $badgeRaw = $text($in['badge'] ?? '') ?? '';
        if ($badgeRaw !== '') {
            $badgeId = preg_match('/^\d{1,10}$/', $badgeRaw) ? (int)$badgeRaw : null;
            $badge = $badgeId === null ? null : $this->badges->find($badgeId);
            if ($badge === null || !$badge['active']) {
                $errors['badge'] = 'Choose an active badge from the list.';
            }
        }
        $giftId = null;
        $giftRaw = $text($in['gift'] ?? '') ?? '';
        if ($giftRaw !== '') {
            $giftId = preg_match('/^\d{1,10}$/', $giftRaw) ? (int)$giftRaw : null;
            $gift = $giftId === null ? null : (new RewardRepository($this->db))->find($giftId);
            if ($gift === null || $gift['archived_at'] !== null || !(int)$gift['is_active']) {
                $errors['gift'] = 'Choose an active reward from the catalogue.';
            }
        }
        $giftInstructions = $text($in['gift_instructions'] ?? '') ?? '';
        if (mb_strlen($giftInstructions) > 500) {
            $errors['gift_instructions'] = 'Use at most 500 characters.';
        }
        $maxWinners = $whole($in['max_winners'] ?? null, 0, self::MAX_WINNERS);
        if ($maxWinners === null) {
            $errors['max_winners'] = 'Enter 0 for unlimited winners, or the number of winners.';
        } elseif ($type === ChallengeTypes::FIRST && $maxWinners < 1) {
            $errors['max_winners'] = 'A First to Complete challenge needs a number of winners (1 or more).';
        }
        $eligibility = $text($in['eligibility'] ?? null) ?? '';
        if ($eligibility !== 'all') {
            $errors['eligibility'] = 'Select who can participate.';
        }
        $optIn = in_array($in['opt_in'] ?? '0', [true, 1, '1', 'true', 'on'], true);

        $start = self::date($in['start_date'] ?? null);
        $end = self::date($in['end_date'] ?? null);
        if ($start === null) {
            $errors['start_date'] = 'Choose a start date.';
        }
        if ($end === null) {
            $errors['end_date'] = 'Choose an end date.';
        } elseif ($start !== null && $end < $start) {
            $errors['end_date'] = 'The end date must be on or after the start date.';
        }
        if ($errors) {
            throw CatalogException::invalid($errors);
        }
        return [
            'type' => $type, 'title' => $title, 'icon' => $icon, 'description' => $description, 'trigger' => $trigger,
            'conditions' => $conditions, 'target' => $target, 'xp' => $xp, 'badge_id' => $badgeId, 'gift_id' => $giftId, 'gift_instructions' => $giftId !== null && $giftInstructions !== '' ? $giftInstructions : null, 'max_winners' => $maxWinners,
            'eligibility' => $eligibility, 'opt_in' => $optIn, 'start_date' => $start, 'end_date' => $end,
        ];
    }

    /** New challenges are enabled; they open on their start date. @return int the challenge id */
    public function create(array $input, int $actorId): int
    {
        $v = $this->validate($input);
        if ($v['end_date'] < substr($this->now(), 0, 10)) {
            throw CatalogException::invalid(['end_date' => 'The end date has already passed.']);
        }
        return $this->db->transaction(function () use ($v, $actorId): int {
            $id = $this->challenges->insert($v, $actorId);
            $this->audit->record('challenge.created', 'challenge', (string)$id, $actorId, null, self::auditShape($v));
            return $id;
        });
    }

    public function update(int $id, array $input, int $actorId): void
    {
        $v = $this->validate($input);
        $this->db->transaction(function () use ($id, $v, $actorId): void {
            $before = $this->challenges->lock($id) ?? throw CatalogException::notFound('challenge');
            if ($this->challenges->hasHistory($id)) {
                $changed = array_values(array_filter(self::LOCKED_AFTER_PARTICIPATION, static fn($f) => self::field($v, $f) !== self::stored($before, $f)));
                if ($changed !== []) {
                    throw CatalogException::invalid(array_fill_keys($changed, 'Learners are already taking part, so this can no longer be changed.'));
                }
                if ($v['end_date'] !== substr((string)$before['end_at'], 0, 10) && $v['end_date'] < substr($this->now(), 0, 10)) {
                    throw CatalogException::invalid(['end_date' => 'Learners are taking part: the end date cannot move into the past.']);
                }
            }
            $this->challenges->update($id, $v, $actorId);
            $this->audit->record('challenge.updated', 'challenge', (string)$id, $actorId, self::storedShape($before), self::auditShape($v));
        });
    }

    public function setEnabled(int $id, bool $enabled, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $enabled, $actorId): void {
            $before = $this->challenges->lock($id) ?? throw CatalogException::notFound('challenge');
            $this->challenges->setStatus($id, $enabled ? 'active' : 'disabled', $actorId);
            $this->audit->record($enabled ? 'challenge.enabled' : 'challenge.disabled', 'challenge', (string)$id, $actorId, ['status' => $before['status']], ['status' => $enabled ? 'active' : 'disabled']);
        });
    }

    /** Ends a running challenge now: completions so far stand, nothing more counts. */
    public function endEarly(int $id, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $actorId): void {
            $before = $this->challenges->lock($id) ?? throw CatalogException::notFound('challenge');
            $now = $this->now();
            if (ChallengeState::of($before, $now, $this->challenges->completedCount($id)) !== ChallengeState::ACTIVE) {
                throw CatalogException::conflict('Only a running challenge can be ended early.');
            }
            $this->challenges->end($id, $now, $actorId);
            $this->audit->record('challenge.ended', 'challenge', (string)$id, $actorId, ['ended_at' => null], ['ended_at' => $now]);
        });
    }

    private static function field(array $v, string $f)
    {
        switch ($f) {
            case 'conditions':
                return json_encode(array_map(static fn($c) => $c->toArray(), $v['conditions']));
            case 'badge':
                return $v['badge_id'];
            case 'gift':
                return $v['gift_id'];
            default:
                return $v[$f];
        }
    }

    private static function stored(array $c, string $f)
    {
        switch ($f) {
            case 'trigger':
                return $c['trigger'];
            case 'conditions':
                return json_encode(array_map(static fn($x) => $x->toArray(), ConditionEvaluator::fromStored($c['trigger'], $c['conditions'])));
            case 'xp':
                return $c['reward_xp'];
            case 'badge':
                return $c['reward_badge_id'];
            case 'gift':
                return $c['reward_id'];
            case 'start_date':
                return substr((string)$c['start_at'], 0, 10);
            default:
                return $c[$f];
        }
    }

    private static function auditShape(array $v): array
    {
        return ['conditions' => array_map(static fn($c) => $c->toArray(), $v['conditions'])] + $v;
    }

    private static function storedShape(array $c): array
    {
        return array_intersect_key($c, array_flip(['title', 'type', 'trigger', 'conditions', 'target', 'opt_in', 'max_winners', 'start_at', 'end_at', 'reward_xp', 'reward_badge_id', 'reward_id', 'eligibility', 'status']));
    }

    /** A list from an array or a JSON string (the builder posts JSON). */
    private static function list($value): array
    {
        if (is_string($value)) {
            $value = trim($value) === '' ? [] : json_decode($value, true);
        }
        return is_array($value) ? array_values($value) : ['invalid'];
    }

    private static function date($value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value && (int)$d->format('Y') >= 2000 ? $value : null;
    }
}
