<?php

namespace Plugin\Gamification\Rules;

/**
 * Thrown inside a rule's transaction when none of its rewards could be
 * applied (badge disabled / at its limit, rewards already paid), so the
 * execution record is rolled back with it. Caught by RuleEngine and turned
 * into the rule's result; never escapes.
 */
final class RuleNotApplied extends \RuntimeException
{
    public string $status;
    public ?string $badge;

    public function __construct(string $status, string $reason, ?string $badge)
    {
        parent::__construct($reason);
        $this->status = $status;
        $this->badge = $badge;
    }
}
