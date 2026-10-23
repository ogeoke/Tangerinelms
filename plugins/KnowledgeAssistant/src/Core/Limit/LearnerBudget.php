<?php

namespace Plugin\KnowledgeAssistant\Core\Limit;

use Plugin\KnowledgeAssistant\Core\Usage\RunningTotal;

/**
 * How many tokens one learner may use per day, whatever they ask: a few long questions cost as much as many short ones, so counting questions
 * alone does not protect the bill. While a plugin answers for a learner (actAs) every AI call of that answer is counted against the learner
 * and stopped once the day's budget is used. Counts only; never what was asked.
 */
final class LearnerBudget
{
    public const MESSAGE = 'You have used your AI help for today. Please come back tomorrow.';

    /** @var int|null the learner the AI calls are made for, null = not for a learner */
    private static $user;
    /** @var int the learner's tokens per day, 0 = no limit */
    private static $limit = 0;

    /** the AI calls made until release() are the learner's */
    public static function actAs(int $userId, int $dailyTokens): void
    {
        self::$user = $userId > 0 ? $userId : null;
        self::$limit = max(0, $dailyTokens);
    }

    public static function release(): void
    {
        self::$user = null;
        self::$limit = 0;
    }

    public static function user(): ?int
    {
        return self::$user;
    }

    /** @throws LearnerBudgetException when the learner has used the day's budget */
    public static function assertWithin(): void
    {
        if (self::$user !== null && self::$limit > 0 && self::used(self::$user) >= self::$limit) {
            throw new LearnerBudgetException(self::MESSAGE);
        }
    }

    public static function used(int $userId, ?int $now = null): int
    {
        return (int)self::totals()->get(self::key($userId, $now));
    }

    public static function add(int $userId, int $tokens, ?int $now = null): void
    {
        if ($userId > 0 && $tokens > 0) {
            self::totals()->add(self::key($userId, $now), $tokens);
        }
    }

    /** removes the totals of days gone by (the day's total is only needed on that day) */
    public static function forgetBefore(int $keepDays = 2): int
    {
        $cut = date('Y-m-d', strtotime('-' . max(1, $keepDays) . ' days'));
        sql_query("DELETE FROM aicore_user_day WHERE day_key < '" . $cut . "'");

        return (int)sql_affected_rows();
    }

    private static function key(int $userId, ?int $now): array
    {
        return ['user_id' => $userId, 'day_key' => date('Y-m-d', $now ?? time())];
    }

    private static function totals(): RunningTotal
    {
        return new RunningTotal('aicore_user_day', ['user_id', 'day_key']);
    }
}
