<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Quizzes\QuizState;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\QuizRepository;
use Plugin\Gamification\Services\QuizCatalogService;

/**
 * View models of the admin Quizzes page (Phase 5C): one row per quiz with
 * what Edit / Duplicate load (including the answer key - this page is
 * admin-only), its status label and its real results (database aggregates:
 * participants and the average score of scored attempts), the summary cards
 * and the badge choices of the builder.
 */
final class QuizPresenter
{
    private QuizCatalogService $service;
    private QuizRepository $quizzes;
    private Db $db;

    public function __construct(QuizCatalogService $service, Db $db)
    {
        $this->service = $service;
        $this->quizzes = new QuizRepository($db);
        $this->db = $db;
    }

    /** @return list<array> newest first */
    public function rows(): array
    {
        $now = $this->service->now();
        $quizzes = $this->service->catalog();
        $ids = array_column($quizzes, 'id');
        $questions = $this->quizzes->questionsOf($ids, true);
        $stats = $this->quizzes->stats($ids);
        $badges = array_column((new BadgeRepository($this->db))->all(), 'name', 'id');
        $out = [];
        foreach ($quizzes as $q) {
            $s = $stats[$q['id']] ?? ['participants' => 0, 'attempts' => 0, 'average' => null];
            $out[] = [
                'id' => $q['id'],
                'title' => $q['title'],
                'description' => $q['description'],
                'question_count' => $q['question_count'],
                'questions' => QuizCatalogService::builderQuestions($questions[$q['id']] ?? []),
                'pass_score' => $q['pass_score'],
                'attempts_allowed' => $q['attempts_allowed'],
                'time_limit' => $q['time_limit'],
                'xp_reward' => $q['xp_reward'],
                'perfect_bonus' => $q['perfect_bonus'],
                'participants' => $s['participants'],
                'attempts' => $s['attempts'],
                'average_score' => $s['average'] === null ? null : (int)round($s['average']),
                'status' => QuizState::adminLabel(QuizState::of($q, $now)),
                'created_at' => substr((string)$q['created_at'], 0, 10),
                'start_date' => substr((string)$q['start_at'], 0, 10),
                'end_date' => substr((string)$q['end_at'], 0, 10),
                'category' => null,
                'badge' => $q['badge_id'] === null ? '' : (string)$q['badge_id'],
                'badge_name' => $q['badge_id'] === null ? '' : (string)($badges[$q['badge_id']] ?? ''),
                'leaderboard' => $q['leaderboard'],
                'locked' => $q['attempts'] > 0 ? QuizCatalogService::LOCKED_AFTER_ATTEMPTS : [],
            ];
        }
        return $out;
    }

    /** The four summary cards above the catalog (same layout as before, real values). */
    public function summary(array $rows): array
    {
        $total = count($rows);
        $active = count(array_filter($rows, static fn($r) => $r['status'] === 'Active'));
        $totals = $this->quizzes->totals();
        return [
            ['key' => 'total_quizzes', 'value' => (string)$total, 'label' => 'Total quizzes', 'context' => 'All gamification quizzes', 'icon' => 'trophy', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'active_quizzes', 'value' => (string)$active, 'label' => 'Active quizzes', 'context' => ($total ? (int)round($active / $total * 100) : 0) . '% of all quizzes', 'icon' => 'circle-play', 'tone' => 'green', 'value_first' => true],
            ['key' => 'total_participants', 'value' => number_format($totals['participants']), 'label' => 'Total participants', 'context' => 'Unique learners', 'icon' => 'users', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'average_score', 'value' => $totals['average'] === null ? '—' : (int)round($totals['average']) . '%', 'label' => 'Average score', 'context' => 'Across all quizzes', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => true],
        ];
    }

    /** The builder's badge choices: the tenant's active badges. @return list<array{id: string, name: string}> */
    public function badges(): array
    {
        $out = [];
        foreach ((new BadgeRepository($this->db))->all() as $b) {
            if ($b['active']) {
                $out[] = ['id' => (string)$b['id'], 'name' => $b['name']];
            }
        }
        return $out;
    }

    /** Toolbar option lists for the Quizzes page (values are internal codes). */
    public static function filters(): array
    {
        return [
            'periods' => ['' => 'All time', 'last_7' => 'Last 7 days', 'last_30' => 'Last 30 days', 'last_90' => 'Last 90 days', 'this_year' => 'This year'],
            'sorts' => ['newest' => 'Newest', 'oldest' => 'Oldest', 'name' => 'Name', 'participants' => 'Participants', 'score' => 'Average score'],
        ];
    }
}
