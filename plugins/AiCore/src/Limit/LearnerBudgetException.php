<?php

namespace Plugin\AiCore\Limit;

/** a learner has used the AI tokens allowed per day; the message is safe to show to them */
class LearnerBudgetException extends \RuntimeException
{
}
