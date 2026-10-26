<?php

namespace Plugin\Gamification\Rules;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;

/**
 * Server-side rule conditions against a NormalizedEvent.
 *
 * - Fields: only the event's condition fields from EventRegistry; anything
 *   else (arbitrary metadata, other events' fields) is refused when a rule
 *   is saved.
 * - Operators: only those EventRegistry::OPERATORS allows for the field's
 *   type (numbers: = != > >= < <=; identifiers / enums / text: = !=;
 *   booleans: =).
 * - Values are parsed to the field's type when the rule is saved ("80" ->
 *   80.0 for a decimal score; "10abc", "", " 5", "1e3", "0x1A" are refused),
 *   and compared type-strictly at runtime - no PHP loose comparison
 *   ("0" == false, "10abc" == 10 cannot happen).
 * - Several conditions combine with AND (the Rule Builder's only mode).
 * - A condition on a field the event does not carry is false.
 */
final class ConditionEvaluator
{
    /**
     * Parses and validates raw builder conditions for an event.
     *
     * @param array $raw list of ['field' => ..., 'operator' => ..., 'value' => ...]
     * @return Condition[]
     * @throws \InvalidArgumentException with a message naming the condition
     */
    public static function parse(string $event, array $raw): array
    {
        $fields = EventRegistry::conditionFields($event);
        if (count($raw) > 10) {
            throw new \InvalidArgumentException('A rule can have at most 10 conditions.');
        }
        $out = [];
        foreach (array_values($raw) as $i => $c) {
            $n = 'Condition ' . ($i + 1);
            if (!is_array($c)) {
                throw new \InvalidArgumentException($n . ' is invalid.');
            }
            $field = $c['field'] ?? null;
            if (!is_string($field) || !isset($fields[$field])) {
                throw new \InvalidArgumentException($n . ': this event has no field "' . (is_string($field) ? $field : '?') . '".');
            }
            $def = $fields[$field];
            $operator = $c['operator'] ?? null;
            if (!is_string($operator) || !in_array($operator, EventRegistry::OPERATORS[$def['type']], true)) {
                throw new \InvalidArgumentException($n . ': that operator cannot be used with ' . $def['label'] . '.');
            }
            $out[] = new Condition($field, $operator, self::value($n, $def, $c['value'] ?? null));
        }
        return $out;
    }

    /** Stored (typed JSON) conditions back to objects, re-validated against the current registry. */
    public static function fromStored(string $event, array $stored): array
    {
        return self::parse($event, $stored);
    }

    /**
     * Whether every condition holds for the event (AND).
     *
     * @param Condition[] $conditions
     * @return array{0: bool, 1: ?string} matched, and why not
     */
    public static function evaluate(array $conditions, NormalizedEvent $event): array
    {
        $fields = EventRegistry::conditionFields($event->name());
        foreach ($conditions as $c) {
            if (!isset($fields[$c->field])) {
                return [false, 'condition on a field this event does not have (' . $c->field . ')'];
            }
            if (!$event->has($c->field)) {
                return [false, 'the event has no ' . $c->field];
            }
            if (!self::holds($fields[$c->field]['type'], $c->operator, $event->field($c->field), $c->value)) {
                return [false, 'condition not met: ' . $c->field . ' ' . $c->operator . ' ' . json_encode($c->value)];
            }
        }
        return [true, null];
    }

    /** Type-strict comparison of an event value with a condition value of the same type. */
    public static function holds(string $type, string $operator, $actual, $expected): bool
    {
        switch ($type) {
            case EventRegistry::INTEGER:
            case EventRegistry::IDENTIFIER:
                if (!is_int($actual) || !is_int($expected)) {
                    return false;
                }
                $cmp = $actual <=> $expected;
                break;
            case EventRegistry::DECIMAL:
                if (!is_float($actual) && !is_int($actual)) {
                    return false;
                }
                if (!is_float($expected) && !is_int($expected)) {
                    return false;
                }
                $cmp = round((float)$actual, 6) <=> round((float)$expected, 6);
                break;
            case EventRegistry::BOOLEAN:
                if (!is_bool($actual) || !is_bool($expected)) {
                    return false;
                }
                $cmp = $actual === $expected ? 0 : 1;
                break;
            case EventRegistry::ENUM:
            case EventRegistry::STRING:
                if (!is_string($actual) || !is_string($expected)) {
                    return false;
                }
                $cmp = $actual === $expected ? 0 : 1;
                break;
            default:
                return false;
        }
        switch ($operator) {
            case 'equals':
                return $cmp === 0;
            case 'not_equals':
                return $cmp !== 0;
            case 'gt':
                return $cmp > 0;
            case 'gte':
                return $cmp >= 0;
            case 'lt':
                return $cmp < 0;
            case 'lte':
                return $cmp <= 0;
        }
        return false;
    }

    /** @return int|float|bool|string */
    private static function value(string $n, array $def, $raw)
    {
        $bad = static fn(string $what) => new \InvalidArgumentException($n . ': ' . $what . '.');
        if (is_int($raw) || is_float($raw)) {
            $raw = json_encode($raw);
        }
        if (is_bool($raw)) {
            $raw = $raw ? 'true' : 'false';
        }
        if (!is_string($raw)) {
            throw $bad('enter a value');
        }
        switch ($def['type']) {
            case EventRegistry::INTEGER:
            case EventRegistry::IDENTIFIER:
                if (!preg_match('/^-?\d{1,10}$/', $raw)) {
                    throw $bad('enter a whole number');
                }
                $v = (int)$raw;
                if ($def['type'] === EventRegistry::IDENTIFIER && $v <= 0) {
                    throw $bad('enter a positive id');
                }
                break;
            case EventRegistry::DECIMAL:
                if (!preg_match('/^-?\d{1,10}(\.\d{1,6})?$/', $raw)) {
                    throw $bad('enter a number');
                }
                $v = (float)$raw;
                break;
            case EventRegistry::BOOLEAN:
                if (!in_array($raw, ['true', 'false'], true)) {
                    throw $bad('choose yes or no');
                }
                return $raw === 'true';
            case EventRegistry::ENUM:
                if (!isset($def['options'][$raw])) {
                    throw $bad('choose one of the listed values');
                }
                return $raw;
            case EventRegistry::STRING:
                if ($raw === '' || mb_strlen($raw) > 191 || !mb_check_encoding($raw, 'UTF-8')) {
                    throw $bad('enter text of at most 191 characters');
                }
                return $raw;
            default:
                throw new \LogicException('Unhandled field type.');
        }
        if (isset($def['min']) && $v < $def['min']) {
            throw $bad('enter at least ' . $def['min']);
        }
        if (isset($def['max']) && $v > $def['max']) {
            throw $bad('enter at most ' . $def['max']);
        }
        return $v;
    }
}
