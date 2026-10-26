<?php

namespace Plugin\Gamification\Rules;

/**
 * One rule condition: an allow-listed event field, an operator valid for
 * that field's type, and a value already normalised to the field's type
 * (see ConditionEvaluator::parse). Immutable.
 */
final class Condition
{
    public string $field;
    public string $operator;
    /** @var int|float|bool|string */
    public $value;

    public function __construct(string $field, string $operator, $value)
    {
        $this->field = $field;
        $this->operator = $operator;
        $this->value = $value;
    }

    public function toArray(): array
    {
        return ['field' => $this->field, 'operator' => $this->operator, 'value' => $this->value];
    }
}
