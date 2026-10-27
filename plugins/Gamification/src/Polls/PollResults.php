<?php

namespace Plugin\Gamification\Polls;

/**
 * Poll results from database aggregates - one calculation for the admin
 * table, the admin results dialog and the learner card. The denominator is
 * always the number of RESPONDENTS (one response per learner):
 *
 *   single_choice    each option's share of the responses (sums to ~100%)
 *   multiple_choice  the share of respondents who chose the option; one
 *                    response may choose several, so shares can total over
 *                    100% (labelled as such on screen)
 *   rating_scale     the share of responses per score, highest score first,
 *                    and the average score (one decimal; null without
 *                    responses)
 *
 * Percentages are rounded to whole numbers; 0 respondents give 0%.
 */
final class PollResults
{
    /**
     * @param array<int, int> $counts option id => respondents (choice) or score => responses (rating)
     * @param list<array{id: int, label: string}> $options the poll's options in display order (choice polls)
     * @return array{type: string, rows: list<array{label: string, votes: int, pct: int, option_id?: int, score?: int}>, participants: int, average: ?float}
     */
    public static function of(array $poll, array $options, array $counts, int $participants): array
    {
        $pct = static fn(int $votes): int => $participants > 0 ? (int)round($votes * 100 / $participants) : 0;
        $rows = [];
        $average = null;
        if ($poll['type'] === PollTypes::RATING) {
            $sum = 0;
            for ($score = PollTypes::RATING_MAX; $score >= PollTypes::RATING_MIN; $score--) {
                $votes = (int)($counts[$score] ?? 0);
                $sum += $score * $votes;
                $rows[] = ['label' => $score . ($score === 1 ? ' star' : ' stars'), 'score' => $score, 'votes' => $votes, 'pct' => $pct($votes)];
            }
            $average = $participants > 0 ? round($sum / $participants, 1) : null;
        } else {
            foreach ($options as $o) {
                $votes = (int)($counts[$o['id']] ?? 0);
                $rows[] = ['label' => $o['label'], 'option_id' => $o['id'], 'votes' => $votes, 'pct' => $pct($votes)];
            }
        }
        return ['type' => $poll['type'], 'rows' => $rows, 'participants' => $participants, 'average' => $average];
    }
}
