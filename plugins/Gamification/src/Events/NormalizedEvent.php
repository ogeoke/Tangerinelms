<?php

namespace Plugin\Gamification\Events;

/**
 * One Gamification domain event, framework-independent and immutable - what
 * RuleEngine consumes. Built by trusted server code only (M6: tests and
 * the dev harness; Phase 4: thin Tangerine365 listeners; later: the poll / quiz /
 * challenge services), never from browser input.
 *
 * Contents, all validated against EventRegistry:
 *   name        a trigger event of the registry ("course.completed")
 *   userId      the learner
 *   occurredAt  when it happened (period boundaries use it, not "now")
 *   fields      the event's typed fields only - unknown keys are refused,
 *               values are normalised to their type (identifier / integer
 *               -> int, decimal -> float, boolean -> bool, enum / string ->
 *               string) and strings like "10abc" are never coerced
 *   occurrence  the caller's part of the occurrence identity (attempt id,
 *               login session...), required / optional / refused per event
 *
 * There is no tenant here: the tenant always comes from the TenantScope of
 * the Db the RuleEngine runs with.
 *
 * actor (Streak Tracking S2) says who caused the event - the subject
 * learner, another user, the system or unknown (Actor). It is metadata set
 * by trusted server code with withActor(), defaults to unknown and is NOT
 * part of the identity: deduplication, receipts and rewards ignore it.
 *
 * completedAt (historical completion protection) is the trusted ORIGINAL
 * time of the reported activity - when the learner actually completed it,
 * from the persisted LMS record - as opposed to occurredAt, when it was
 * observed. Tangerine365 adapters set it with withCompletedAt(): the persisted
 * source time, or null when it cannot be established (unknown - never
 * fabricated). Events Gamification creates itself (quiz, poll, challenge)
 * happen when they are recorded, so it defaults to occurredAt. Like actor,
 * it is metadata, NOT part of the identity.
 *
 * Occurrence identity = name | userId | sourceRef | occurrence, where
 * sourceRef is "<source type>:<id>" (e.g. "test:44"). Delivering the same
 * occurrence twice yields the same identity, so rewards stay idempotent.
 */
final class NormalizedEvent
{
    /** Allowed occurrence characters: they end up in IdempotencyKey parts. */
    public const OCCURRENCE_PATTERN = '/^[A-Za-z0-9_.:\-\/]{1,120}$/';

    private string $name;
    private int $userId;
    private \DateTimeImmutable $occurredAt;
    private string $sourceType;
    private string $sourceRef;
    private string $occurrence;
    /** @var array<string, int|float|bool|string> */
    private array $fields;
    private ?Actor $actor = null;
    /** false: the event's own time is the completion time; true: $completedAt was set explicitly (null = unknown). */
    private bool $completionSet = false;
    private ?\DateTimeImmutable $completedAt = null;

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $fields the event's fields (see EventRegistry)
     * @throws InvalidEventException
     */
    public static function create(string $name, int $userId, \DateTimeImmutable $occurredAt, array $fields = [], string $occurrence = ''): self
    {
        if (!EventRegistry::has($name)) {
            throw new InvalidEventException('Unknown event "' . $name . '".');
        }
        if (!EventRegistry::isTrigger($name)) {
            throw new InvalidEventException('"' . $name . '" is not a rule event (manual adjustments go straight to RewardEngine).');
        }
        if ($userId <= 0) {
            throw new InvalidEventException('A learner id is required.');
        }
        $definitions = EventRegistry::fields($name);
        $unknown = array_diff(array_keys($fields), array_keys($definitions));
        if ($unknown !== []) {
            throw new InvalidEventException('Unknown field(s) for ' . $name . ': ' . implode(', ', array_map('strval', $unknown)) . '.');
        }
        $clean = [];
        foreach ($definitions as $key => $def) {
            if (!array_key_exists($key, $fields) || $fields[$key] === null) {
                if ($def['required']) {
                    throw new InvalidEventException('Field "' . $key . '" is required for ' . $name . '.');
                }
                continue;
            }
            $clean[$key] = self::normalise($key, $def, $fields[$key]);
        }
        $policy = EventRegistry::occurrencePolicy($name);
        if ($occurrence !== '' && !preg_match(self::OCCURRENCE_PATTERN, $occurrence)) {
            throw new InvalidEventException('The occurrence must be an identifier (letters, digits, _ . : - /, at most 120).');
        }
        if ($policy === 'required' && $occurrence === '') {
            throw new InvalidEventException('An occurrence identity is required for ' . $name . '.');
        }
        if ($policy === 'none' && $occurrence !== '') {
            throw new InvalidEventException($name . ' happens once per source; it takes no occurrence.');
        }
        [$sourceType, $sourceField] = EventRegistry::source($name);

        $e = new self();
        $e->name = $name;
        $e->userId = $userId;
        $e->occurredAt = $occurredAt;
        $e->sourceType = $sourceType;
        $e->sourceRef = $sourceField === null ? $sourceType : $sourceType . ':' . $clean[$sourceField];
        $e->occurrence = $occurrence;
        $e->fields = $clean;
        return $e;
    }

    /** Who caused the event (unknown unless trusted code attached one). */
    public function actor(): Actor
    {
        return $this->actor ?? Actor::unknown();
    }

    /** The same event caused by $actor (a copy; the identity is unchanged). */
    public function withActor(Actor $actor): self
    {
        $copy = clone $this;
        $copy->actor = $actor;
        return $copy;
    }

    /**
     * When the reported activity was originally completed: the time trusted
     * code set with withCompletedAt() (null = could not be established), else
     * the event's own occurrence time.
     */
    public function completedAt(): ?\DateTimeImmutable
    {
        return $this->completionSet ? $this->completedAt : $this->occurredAt;
    }

    /** The same event with its original completion time (a copy; the identity is unchanged). null = unknown. */
    public function withCompletedAt(?\DateTimeImmutable $completedAt): self
    {
        $copy = clone $this;
        $copy->completionSet = true;
        $copy->completedAt = $completedAt;
        return $copy;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function sourceType(): string
    {
        return $this->sourceType;
    }

    /** "<source type>:<id>", e.g. "course:55" (user.login: "login"). */
    public function sourceRef(): string
    {
        return $this->sourceRef;
    }

    public function occurrence(): string
    {
        return $this->occurrence;
    }

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->fields);
    }

    /** A typed field value, or null when the event does not carry it. */
    public function field(string $field)
    {
        return $this->fields[$field] ?? null;
    }

    /** @return array<string, int|float|bool|string> */
    public function fields(): array
    {
        return $this->fields;
    }

    public function courseId(): ?int
    {
        return isset($this->fields['course_id']) ? (int)$this->fields['course_id'] : null;
    }

    /** Stable occurrence identity: the same occurrence always yields the same string. */
    public function identity(): string
    {
        return implode('|', [$this->name, $this->userId, $this->sourceRef, $this->occurrence]);
    }

    /** Bounded, JSON-safe summary for the event log (typed fields + identity parts). */
    public function logPayload(): array
    {
        $completed = $this->completedAt();
        return ['source' => $this->sourceRef, 'occurrence' => $this->occurrence, 'fields' => $this->fields, 'occurred_at' => $this->occurredAt->format(DATE_ATOM),
            'completed_at' => $completed === null ? null : $completed->format(DATE_ATOM)];
    }

    /** @return int|float|bool|string */
    private static function normalise(string $key, array $def, $value)
    {
        $bad = static fn(string $why) => new InvalidEventException('Field "' . $key . '" ' . $why . '.');
        switch ($def['type']) {
            case EventRegistry::IDENTIFIER:
            case EventRegistry::INTEGER:
                if (is_string($value) && preg_match('/^-?\d{1,10}$/', $value)) {
                    $value = (int)$value;
                }
                if (!is_int($value)) {
                    throw $bad('must be a whole number');
                }
                if ($def['type'] === EventRegistry::IDENTIFIER && $value <= 0) {
                    throw $bad('must be a positive id');
                }
                break;
            case EventRegistry::DECIMAL:
                if (is_string($value) && preg_match('/^-?\d{1,10}(\.\d{1,6})?$/', $value)) {
                    $value = (float)$value;
                }
                if (is_int($value)) {
                    $value = (float)$value;
                }
                if (!is_float($value) || !is_finite($value)) {
                    throw $bad('must be a number');
                }
                break;
            case EventRegistry::BOOLEAN:
                if (!is_bool($value)) {
                    throw $bad('must be true or false');
                }
                return $value;
            case EventRegistry::ENUM:
                if (!is_string($value) || !isset($def['options'][$value])) {
                    throw $bad('is not one of the allowed values');
                }
                return $value;
            case EventRegistry::STRING:
                if (!is_string($value) || $value === '' || mb_strlen($value) > 191 || !mb_check_encoding($value, 'UTF-8')) {
                    throw $bad('must be text of at most 191 characters');
                }
                return $value;
            default:
                throw new \LogicException('Unhandled field type.');
        }
        if ((isset($def['min']) && $value < $def['min']) || (isset($def['max']) && $value > $def['max'])) {
            throw $bad('is out of range');
        }
        return $value;
    }
}
