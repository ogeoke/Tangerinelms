<?php

namespace Plugin\Gamification\Rewards;

/** A reward operation was refused (unknown learner or transaction, other tenant, overflow…). Nothing was written. */
final class RewardException extends \RuntimeException
{
}
