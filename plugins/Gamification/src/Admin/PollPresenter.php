<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Polls\PollResults;
use Plugin\Gamification\Polls\PollState;
use Plugin\Gamification\Polls\PollTypes;
use Plugin\Gamification\Repositories\PollRepository;
use Plugin\Gamification\Services\PollCatalogService;

/**
 * View models of the admin Polls page (Phase 5B): one row per poll with
 * what Edit loads, its status label and its real results (database
 * aggregates). Results never name respondents: the admin page shows totals
 * only, anonymous or not.
 */
final class PollPresenter
{
    private PollCatalogService $service;
    private PollRepository $polls;

    public function __construct(PollCatalogService $service, Db $db)
    {
        $this->service = $service;
        $this->polls = new PollRepository($db);
    }

    /** @return list<array> newest start first */
    public function rows(): array
    {
        $now = $this->service->now();
        $polls = $this->service->catalog();
        $options = $this->polls->optionsOf(array_column($polls, 'id'));
        $out = [];
        foreach ($polls as $p) {
            $opts = $options[$p['id']] ?? [];
            $counts = $p['type'] === PollTypes::RATING ? $this->polls->ratingCounts($p['id']) : $this->polls->optionCounts($p['id']);
            $results = PollResults::of($p, $opts, $counts, $p['responses']);
            $out[] = [
                'id' => $p['id'],
                'question' => $p['question'],
                'description' => $p['description'],
                'type' => $p['type'],
                'type_label' => PollTypes::label($p['type']),
                'status' => PollState::adminLabel(PollState::of($p, $now)),
                'xp_reward' => $p['xp_reward'],
                'start_date' => substr((string)$p['start_at'], 0, 10),
                'end_date' => substr((string)$p['end_at'], 0, 10),
                'anonymous' => $p['anonymous'],
                'show_results' => $p['show_results'],
                'max_selections' => $p['max_selections'],
                'options' => array_map(static fn($o) => ['label' => $o['label']], $opts),
                'rating' => $p['type'] === PollTypes::RATING ? ['min' => PollTypes::RATING_MIN, 'max' => PollTypes::RATING_MAX, 'low_label' => $p['low_label'], 'high_label' => $p['high_label']] : null,
                'votes' => $p['responses'],
                'results' => array_map(static fn($r) => ['label' => $r['label'], 'votes' => $r['votes'], 'pct' => $r['pct']], $results['rows']),
                'average' => $results['average'],
                'locked' => $p['responses'] > 0 ? PollCatalogService::LOCKED_AFTER_RESPONSES : [],
            ];
        }
        return $out;
    }

    public static function statuses(): array
    {
        return ['Active', 'Completed', 'Closed', 'Scheduled'];
    }

    /** Toolbar option lists for the Polls page (values are internal codes). */
    public static function filters(): array
    {
        return [
            'periods' => ['' => 'All time', 'active_now' => 'Active now', 'last_30' => 'Last 30 days', 'last_90' => 'Last 90 days', 'this_year' => 'This year'],
            'sorts' => ['newest' => 'Newest', 'oldest' => 'Oldest', 'votes' => 'Most responses', 'reward' => 'Highest reward', 'status' => 'Status'],
        ];
    }
}
