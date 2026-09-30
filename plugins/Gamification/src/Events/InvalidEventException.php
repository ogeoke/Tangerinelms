<?php

namespace Plugin\Gamification\Events;

/** A NormalizedEvent could not be built: unknown event, missing identity or a badly typed field. */
final class InvalidEventException extends \InvalidArgumentException
{
}
