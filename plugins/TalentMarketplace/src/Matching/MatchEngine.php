<?php

namespace Plugin\TalentMarketplace\Matching;

/**
 * The match between an employee and a vacancy, as a range, because missing information must not count against anyone.
 *
 *   confirmed  what is known: unknown requirements earn nothing
 *   potential  what it could be: unknown requirements earn the "unknown" credit (50% by default), because the employee may well have them
 *
 * Required items weigh 2 and preferred ones 1. Pure: no database.
 */
final class MatchEngine
{
    public const WEIGHT_REQUIRED = 2.0;
    public const WEIGHT_PREFERRED = 1.0;
    /** a requirement that is only partly met never earns the full credit */
    public const PARTIAL_CAP = 0.9;

    /** ranking weights: confirmed match, room to grow, career interest, urgency */
    public const RANK = ['confirmed' => 0.6, 'headroom' => 0.1, 'interest' => 0.2, 'urgency' => 0.1];

    /**
     * @param array $resolved the output of EvidenceResolver::resolve()
     *
     * @return array confirmed (0..100|null), potential (0..100|null), counts, total
     */
    public static function evaluate(array $resolved, float $selfWeight, float $unknownWeight, float $selfThreshold = 0.6): array
    {
        $counts = [EvidenceResolver::MET_VERIFIED => 0, EvidenceResolver::MET_SELF => 0, EvidenceResolver::GAP => 0, EvidenceResolver::UNKNOWN => 0];
        $weights = 0.0;
        $low = 0.0;
        $high = 0.0;
        foreach ($resolved as $row) {
            $w = $row['importance'] === 'preferred' ? self::WEIGHT_PREFERRED : self::WEIGHT_REQUIRED;
            $weights += $w;
            ++$counts[$row['status']];
            switch ($row['status']) {
                case EvidenceResolver::MET_VERIFIED:
                    $credit = 1.0;
                    $unknown = 0.0;
                    break;
                case EvidenceResolver::MET_SELF:
                    $credit = $selfWeight;
                    $unknown = 0.0;
                    break;
                case EvidenceResolver::GAP:
                    $credit = self::gapCredit($row, $selfWeight, $selfThreshold);
                    $unknown = 0.0;
                    break;
                default:
                    $credit = 0.0;
                    $unknown = $unknownWeight;
            }
            $low += $w * $credit;
            $high += $w * ($credit + $unknown);
        }
        if ($weights <= 0) {
            return ['confirmed' => null, 'potential' => null, 'counts' => $counts, 'total' => 0];
        }

        return [
            'confirmed' => (int)round(100 * $low / $weights),
            'potential' => (int)round(100 * min($high, $weights) / $weights),
            'counts' => $counts,
            'total' => count($resolved),
        ];
    }

    private static function gapCredit(array $row, float $selfWeight, float $selfThreshold): float
    {
        if ($row['evidence'] === 'verified' && $row['reason'] === 'score_too_low' && $row['need']) {
            return min(self::PARTIAL_CAP, max(0.0, (float)$row['have'] / (float)$row['need']));
        }
        if ($row['evidence'] === 'self') {
            $share = $selfThreshold > 0 ? (float)$row['have'] / $selfThreshold : 0.0;

            return $selfWeight * min(self::PARTIAL_CAP, max(0.0, $share));
        }

        return 0.0;   // expired
    }

    /**
     * The order of the suggestions. Never hides a vacancy: it only decides what comes first.
     *
     * @param array $match    the output of evaluate()
     * @param float $interest 0..1, see InterestMatcher
     * @param float $urgency  0..1, 1 when the deadline is close
     */
    public static function rank(array $match, float $interest, float $urgency = 0.0): float
    {
        $low = ($match['confirmed'] ?? 0) / 100;
        $high = ($match['potential'] ?? 0) / 100;

        return self::RANK['confirmed'] * $low + self::RANK['headroom'] * max(0.0, $high - $low) + self::RANK['interest'] * $interest + self::RANK['urgency'] * $urgency;
    }
}
