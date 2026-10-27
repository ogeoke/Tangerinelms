<?php

namespace Plugin\Gamification\Rewards;

/**
 * Outcome of a badge grant or an achievement unlock.
 *
 *   granted     a new grant / unlock was recorded (XP, if any, awarded)
 *   duplicate   this exact grant already happened (same grant identity);
 *               nothing was written - the original is reported
 *   limit       the learner has already been granted the badge
 *               max_obtainable times, revoked grants included (or already
 *               unlocked the achievement); nothing was written
 *   inactive    the badge / achievement is disabled; nothing was written
 */
final class GrantResult
{
    public const GRANTED = 'granted';
    public const DUPLICATE = 'duplicate';
    public const LIMIT = 'limit';
    public const INACTIVE = 'inactive';

    public string $status;
    public ?int $grantId;
    public ?int $sequence;
    public ?int $ledgerId;
    public int $xpAwarded;

    public function __construct(string $status, ?int $grantId = null, ?int $sequence = null, ?int $ledgerId = null, int $xpAwarded = 0)
    {
        $this->status = $status;
        $this->grantId = $grantId;
        $this->sequence = $sequence;
        $this->ledgerId = $ledgerId;
        $this->xpAwarded = $xpAwarded;
    }

    public function granted(): bool
    {
        return $this->status === self::GRANTED;
    }
}
