<?php

namespace Plugin\Gamification\Install;

/**
 * Thrown inside the explicit initialisation's transaction when the scope is
 * not eligible after all (DefaultDataSeeder::activityBlockers()): the
 * transaction rolls back, so nothing - not even the marker claim - remains.
 */
final class DefaultsRefusedException extends \RuntimeException
{
    /** @var string[] */
    public array $blockers;

    /** @param string[] $blockers */
    public function __construct(array $blockers)
    {
        parent::__construct('The scope is not eligible: ' . implode('; ', $blockers));
        $this->blockers = $blockers;
    }
}
