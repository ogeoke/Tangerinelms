<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\ChallengeRepository;
use Plugin\Gamification\Repositories\LeaderboardRepository;
use Plugin\Gamification\Repositories\PollRepository;
use Plugin\Gamification\Repositories\QuizRepository;
use Plugin\Gamification\Challenges\ChallengeState;

/**
 * Real Overview KPIs: badges awarded, achievements unlocked, challenge
 * completions, poll responses (Phase 5B), scored quiz attempts (Phase
 * 5C) and total XP awarded (M7: the applied amount of the ledger's award
 * entries, automatic and manual; deductions and reversals are not awards)
 * in each page period (the Overview's 7d / 30d / 90d / year
 * filter), with the change against the period just before it. A trend is
 * null when the previous period had nothing to compare with (no invented
 * percentages). Revoked grants are not counted. Active challenges is a
 * count of right now (the same in every period, no trend): a challenge's
 * history of being active is not recorded.
 */
final class OverviewMetrics
{
    private BadgeRepository $badges;
    private AchievementRepository $achievements;
    private ChallengeRepository $challenges;
    private PollRepository $polls;
    private QuizRepository $quizzes;
    private LeaderboardRepository $ledger;
    private \DateTimeImmutable $now;

    public function __construct(Db $db, ?\DateTimeImmutable $now = null)
    {
        $this->badges = new BadgeRepository($db);
        $this->achievements = new AchievementRepository($db);
        $this->challenges = new ChallengeRepository($db);
        $this->polls = new PollRepository($db);
        $this->quizzes = new QuizRepository($db);
        $this->ledger = new LeaderboardRepository($db);
        $this->now = $now ?? new \DateTimeImmutable('now');
    }

    /** @return array<string, array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: \DateTimeImmutable, 3: \DateTimeImmutable}> period => [from, to, previous from, previous to] */
    public function windows(): array
    {
        // Windows are [from, to): the current one ends a second after now so
        // a grant made this very second (timestamps have 1 s precision) counts.
        $now = $this->now->modify('+1 second');
        $out = [];
        foreach (['7d' => 7, '30d' => 30, '90d' => 90] as $key => $days) {
            $from = $now->modify('-' . $days . ' days');
            $out[$key] = [$from, $now, $from->modify('-' . $days . ' days'), $from];
        }
        $jan1 = $now->setDate((int)$now->format('Y'), 1, 1)->setTime(0, 0);
        $out['year'] = [$jan1, $now, $jan1->modify('-1 year'), $now->modify('-1 year')];
        return $out;
    }

    /** @return array{badges_awarded: array, achievements_unlocked: array, challenge_completions: array, poll_participation: array, quiz_participation: array, total_xp_awarded: array, active_challenges: array} each ['values' => period => n, 'trends' => period => ?int] */
    public function kpis(): array
    {
        $counts = [
            'badges_awarded' => [$this->badges, 'awardedBetween'],
            'achievements_unlocked' => [$this->achievements, 'unlockedBetween'],
            'challenge_completions' => [$this->challenges, 'completionsBetween'],
            'poll_participation' => [$this->polls, 'responsesBetween'],
            'quiz_participation' => [$this->quizzes, 'attemptsBetween'],
            'total_xp_awarded' => [$this->ledger, 'awardedBetween'],
        ];
        $out = array_fill_keys(array_keys($counts), ['values' => [], 'trends' => []]);
        $local = $this->now->format('Y-m-d H:i:s');
        $active = 0;
        foreach ($this->challenges->all() as $c) {
            $active += ChallengeState::of($c, $local) === ChallengeState::ACTIVE ? 1 : 0;
        }
        foreach ($this->windows() as $period => [$from, $to, $prevFrom, $prevTo]) {
            $out['active_challenges']['values'][$period] = $active;
            $out['active_challenges']['trends'][$period] = null;
            $out['active_challenges']['note'] = 'Running now';
            foreach ($counts as $key => $count) {
                $current = $count($from, $to);
                $previous = $count($prevFrom, $prevTo);
                $out[$key]['values'][$period] = $current;
                $out[$key]['trends'][$period] = $previous > 0 ? (int)round(($current - $previous) * 100 / $previous) : null;
            }
        }
        return $out;
    }
}
