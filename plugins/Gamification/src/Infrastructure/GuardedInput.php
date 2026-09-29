<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * Validated access to the body of a guarded request. Each accessor either
 * returns a value of the declared type or throws a GuardException (422)
 * naming the field; values are never coerced silently.
 *
 * Fields that must come from trusted server context - the tenant and the
 * acting user - cannot be read from input at all.
 */
final class GuardedInput
{
    private const SERVER_OWNED = ['tenant_id', 'tenant', 'created_by', 'updated_by', 'actor_id', 'user_tenant'];

    private array $body;

    public function __construct(array $body)
    {
        $this->body = $body;
    }

    /**
     * The whole body, for a form mapper that applies its own allow-list
     * (e.g. SettingsForm, which rejects every field it does not know -
     * tenant_id included).
     */
    public function raw(): array
    {
        return $this->body;
    }

    public function has(string $key): bool
    {
        return array_key_exists($this->key($key), $this->body);
    }

    public function int(string $key, ?int $min = null, ?int $max = null): int
    {
        $raw = $this->required($key);
        if (is_string($raw)) {
            $raw = trim($raw);
        }
        try {
            $value = SqlValue::int($raw)->value;
        } catch (\InvalidArgumentException $e) {
            throw $this->invalid($key, 'Must be a whole number.');
        }
        if (($min !== null && $value < $min) || ($max !== null && $value > $max)) {
            throw $this->invalid($key, 'Must be between ' . ($min ?? '…') . ' and ' . ($max ?? '…') . '.');
        }
        return $value;
    }

    public function optionalInt(string $key, ?int $min = null, ?int $max = null): ?int
    {
        return $this->isBlank($key) ? null : $this->int($key, $min, $max);
    }

    /** A trimmed string of at most $maxLength characters (empty only when $allowEmpty). */
    public function string(string $key, int $maxLength, bool $allowEmpty = false): string
    {
        $raw = $this->required($key);
        if (!is_string($raw)) {
            throw $this->invalid($key, 'Must be text.');
        }
        $value = trim($raw);
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw $this->invalid($key, 'Contains invalid characters.');
        }
        if ($value === '' && !$allowEmpty) {
            throw $this->invalid($key, 'Is required.');
        }
        if (SqlValue::lengthUnits($value) > $maxLength) {
            throw $this->invalid($key, 'Must be at most ' . $maxLength . ' characters.');
        }
        return $value;
    }

    public function optionalString(string $key, int $maxLength): ?string
    {
        return $this->isBlank($key) ? null : $this->string($key, $maxLength);
    }

    /** Checkbox-style boolean: "1"/"true"/"on" or "0"/"false"/"off"/"" (a missing field is false). */
    public function bool(string $key): bool
    {
        if (!$this->has($key)) {
            return false;
        }
        $raw = $this->body[$this->key($key)];
        if (is_bool($raw)) {
            return $raw;
        }
        $normalised = is_string($raw) ? strtolower(trim($raw)) : null;
        if (in_array($normalised, ['1', 'true', 'on', 'yes'], true)) {
            return true;
        }
        if (in_array($normalised, ['0', 'false', 'off', 'no', ''], true)) {
            return false;
        }
        throw $this->invalid($key, 'Must be yes or no.');
    }

    /** One of $allowed (exact match). */
    public function enum(string $key, array $allowed): string
    {
        $value = $this->string($key, 64);
        if (!in_array($value, $allowed, true)) {
            throw $this->invalid($key, 'Is not a valid choice.');
        }
        return $value;
    }

    /** A "YYYY-MM-DD" date. */
    public function date(string $key): string
    {
        $value = $this->string($key, 10);
        try {
            return SqlValue::date($value)->value;
        } catch (\InvalidArgumentException $e) {
            throw $this->invalid($key, 'Must be a valid date.');
        }
    }

    public function optionalDate(string $key): ?string
    {
        return $this->isBlank($key) ? null : $this->date($key);
    }

    /** @return int[] a list of whole numbers (e.g. selected ids); empty when missing. */
    public function intList(string $key, int $maxItems = 500): array
    {
        if (!$this->has($key)) {
            return [];
        }
        $raw = $this->body[$this->key($key)];
        if (!is_array($raw) || count($raw) > $maxItems) {
            throw $this->invalid($key, 'Must be a list of at most ' . $maxItems . ' items.');
        }
        try {
            return array_values(array_unique(array_map(static fn($v) => SqlValue::int(is_string($v) ? trim($v) : $v)->value, $raw)));
        } catch (\InvalidArgumentException $e) {
            throw $this->invalid($key, 'Must contain whole numbers only.');
        }
    }

    private function key(string $key): string
    {
        if (in_array(strtolower($key), self::SERVER_OWNED, true)) {
            throw new \LogicException('"' . $key . '" comes from the server context and cannot be read from request input.');
        }
        return $key;
    }

    private function required(string $key)
    {
        if (!$this->has($key)) {
            throw $this->invalid($key, 'Is required.');
        }
        return $this->body[$key];
    }

    private function isBlank(string $key): bool
    {
        return !$this->has($key) || (is_string($this->body[$key]) && trim($this->body[$key]) === '');
    }

    private function invalid(string $key, string $message): GuardException
    {
        return new GuardException('Please check the highlighted fields.', GuardException::INVALID, [$key => $message]);
    }
}
