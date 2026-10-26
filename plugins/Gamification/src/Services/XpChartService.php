<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LeaderboardRepository;

/**
 * The Overview's "XP awarded" chart (M8a), for its own period selector
 * (this week, last week, last 30 days, this month). Every bar is the same
 * figure as the Total XP Awarded KPI (LeaderboardRepository::awardedBetween:
 * the applied amount of award and manual award entries of the Db tenant;
 * deductions and reversals are not awards) over an LMS-local [from, to)
 * bucket - days start at local midnight, DST-aware, converted to the
 * ledger's database clock per bucket; a bucket still running ends a second
 * after now, as the KPI windows do. Days after today are 0.
 */
final class XpChartService
{
    private LeaderboardRepository $ledger;
    private TerminologyService $terms;
    private \DateTimeImmutable $now;

    public function __construct(Db $db, TerminologyService $terms, ?\DateTimeImmutable $now = null)
    {
        $this->ledger = new LeaderboardRepository($db);
        $this->terms = $terms;
        $this->now = $now ?? new \DateTimeImmutable('now');
    }

    /** @return array<string, array{label: string, title: string, unit_label: string, points: list<array{label: string, date: string, value: int}>}> */
    public function periods(): array
    {
        $points = $this->terms->xpPlural();
        $today = $this->now->setTime(0, 0);
        $monday = $today->modify('-' . ((int)$today->format('N') - 1) . ' days');
        $days = static function (\DateTimeImmutable $start, int $n, int $step): array {
            $out = [];
            for ($i = 0; $i < $n; $i++) {
                $out[] = [$start->modify('+' . ($i * $step) . ' days'), $start->modify('+' . (($i + 1) * $step) . ' days')];
            }
            return $out;
        };
        $first = $today->modify('first day of this month');
        $nextMonth = $first->modify('first day of next month');
        $weeks = [];
        for ($from = $first, $i = 1; $from < $nextMonth; $from = $from->modify('+7 days'), $i++) {
            $to = min($from->modify('+7 days'), $nextMonth);
            $weeks[] = [$from, $to, 'Week ' . $i];
        }
        $daily = fn(array $b): array => $this->point($b[0], $b[1], $b[0]->format('D'));
        $threeDay = fn(array $b): array => $this->point($b[0], $b[1], $b[0]->format('M j') . '-' . $b[1]->modify('-1 day')->format($b[0]->format('m') === $b[1]->modify('-1 day')->format('m') ? 'j' : 'M j'));
        return [
            'week' => ['label' => 'This week', 'title' => $points . ' awarded this week', 'unit_label' => $points . ' per day', 'points' => array_map($daily, $days($monday, 7, 1))],
            'last_week' => ['label' => 'Last week', 'title' => $points . ' awarded last week', 'unit_label' => $points . ' per day', 'points' => array_map($daily, $days($monday->modify('-7 days'), 7, 1))],
            '30_days' => ['label' => 'Last 30 days', 'title' => $points . ' awarded in the last 30 days', 'unit_label' => $points . ' per 3-day period', 'points' => array_map($threeDay, $days($today->modify('-29 days'), 10, 3))],
            'month' => ['label' => 'This month', 'title' => $points . ' awarded this month', 'unit_label' => $points . ' per week', 'points' => array_map(fn(array $w): array => $this->point($w[0], $w[1], $w[2]), $weeks)],
        ];
    }

    private function point(\DateTimeImmutable $from, \DateTimeImmutable $to, string $label): array
    {
        $end = $this->now->modify('+1 second');
        $value = $from >= $end ? 0 : $this->ledger->awardedBetween($from, min($to, $end));
        return ['label' => $label, 'date' => $from->format('Y-m-d'), 'value' => $value];
    }
}
