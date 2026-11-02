<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Challenges\ChallengeState;
use Plugin\Gamification\Challenges\ChallengeTypes;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\ChallengeRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\LmsSourceRepository;
use Plugin\Gamification\Rules\ConditionEvaluator;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * Admin Challenges page (Phase 5A) from the tenant's real challenges: the
 * table rows (with each row's Challenge Builder state and the fields locked
 * by participation), the summary cards, the builder definition (types, the
 * challenge triggers of the event registry with their condition fields,
 * the tenant's courses and active badges) and the participants of one
 * challenge. Statuses are derived (ChallengeState), never stored.
 */
final class ChallengePresenter
{
    public const PARTICIPANTS_LIMIT = 200;

    /** Field icon / tone in the builder, by condition field. */
    private const FIELD_STYLE = [
        'course_id' => ['book-open', 'blue', 'the course'], 'lo_id' => ['file-check', 'purple', 'the learning object'], 'lo_type' => ['shapes', 'amber', 'the object type'],
        'test_id' => ['clipboard-check', 'green', 'the test'], 'score' => ['percent', 'green', 'the score'], 'attempt' => ['repeat', 'slate', 'the attempt number'],
        'certificate_id' => ['award', 'yellow', 'the certificate'], 'competency_id' => ['graduation-cap', 'cyan', 'the competency'],
        'quiz_id' => ['circle-help', 'cyan', 'the quiz'], 'perfect' => ['star', 'pink', 'a perfect score'], 'passed' => ['badge-check', 'green', 'a pass'],
    ];

    private ChallengeCatalogService $service;
    private Db $db;
    private TerminologyService $terms;

    public function __construct(ChallengeCatalogService $service, Db $db, TerminologyService $terms)
    {
        $this->service = $service;
        $this->db = $db;
        $this->terms = $terms;
    }

    /** @return list<array> one view model per challenge, newest first */
    public function rows(): array
    {
        $now = $this->service->now();
        $badges = array_column((new BadgeRepository($this->db))->all(), 'name', 'id');
        $courses = array_column((new LmsSourceRepository($this->db))->courses(), 'name', 'id');
        $gifts = [];
        foreach ((new \Plugin\Gamification\Repositories\RewardRepository($this->db))->all(true) as $r) {
            $gifts[(int)$r['id']] = ['name' => $r['name'], 'image' => \Plugin\Gamification\Services\RewardImageRoute::reward('adm', (int)$r['id'], $r['image_hash'], $r['image_path'] !== null)];
        }
        $out = [];
        foreach ($this->service->catalog() as $c) {
            $type = ChallengeTypes::TYPES[$c['type']] ?? ['label' => $c['type'], 'icon' => 'flag', 'tone' => 'green'];
            $locked = $c['participants'] > 0 || $this->service->hasHistory($c['id']) ? ChallengeCatalogService::LOCKED_AFTER_PARTICIPATION : [];
            $out[] = [
                'id' => $c['id'],
                'title' => $c['title'],
                'description' => $c['description'],
                'icon' => $c['icon'],
                'tone' => $type['tone'],
                'type' => $type['label'],
                'requirement' => ChallengeTypes::requirement($c['type'], $c['trigger'], $c['target']) . $this->conditionsText($c, $courses),
                'reward_xp' => $c['reward_xp'],
                'reward_label' => '+' . $this->terms->formatXp($c['reward_xp']),
                'reward_badge' => $c['reward_badge_id'] !== null ? ($badges[$c['reward_badge_id']] ?? null) : null,
                'reward_gift' => $c['reward_id'] !== null ? ($gifts[$c['reward_id']] ?? null) : null,
                'max_winners' => $c['max_winners'],
                'winners_label' => $c['max_winners'] ? 'First ' . number_format($c['max_winners']) : 'Unlimited',
                'start_date' => substr((string)$c['start_at'], 0, 10),
                'end_date' => substr((string)$c['end_at'], 0, 10),
                'participants' => $c['participants'],
                'completed' => $c['completed'],
                'status' => ChallengeState::adminLabel(ChallengeState::of($c, $now)),
                'config' => [
                    'id' => $c['id'], 'type' => $c['type'], 'title' => $c['title'], 'icon' => $c['icon'], 'description' => $c['description'],
                    'trigger' => $c['trigger'], 'conditions' => $c['conditions'], 'target' => $c['target'], 'xp' => $c['reward_xp'],
                    'badge' => $c['reward_badge_id'] !== null ? (string)$c['reward_badge_id'] : '', 'gift' => $c['reward_id'] !== null ? (string)$c['reward_id'] : '', 'gift_instructions' => (string)($c['gift_instructions'] ?? ''), 'max_winners' => $c['max_winners'],
                    'eligibility' => $c['eligibility'], 'opt_in' => $c['opt_in'],
                    'start_date' => substr((string)$c['start_at'], 0, 10), 'end_date' => substr((string)$c['end_at'], 0, 10),
                    'locked' => $locked,
                ],
            ];
        }
        return $out;
    }

    /** The four summary cards: totals from persistence, nothing invented. */
    public function summary(array $rows): array
    {
        $total = count($rows);
        $active = count(array_filter($rows, static fn($r) => $r['status'] === 'Active'));
        $totals = (new ChallengeRepository($this->db))->totals();
        $rate = $totals['participations'] ? (int)round($totals['completions'] * 100 / $totals['participations']) : null;
        return [
            ['key' => 'total_challenges', 'value' => (string)$total, 'label' => 'Total challenges', 'context' => 'All statuses', 'icon' => 'trophy', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'active_challenges', 'value' => (string)$active, 'label' => 'Active challenges', 'context' => $total ? (int)round($active / $total * 100) . '% of all challenges' : 'None yet', 'icon' => 'circle-play', 'tone' => 'green', 'value_first' => true],
            ['key' => 'total_participants', 'value' => number_format($totals['learners']), 'label' => 'Total participants', 'context' => 'Unique learners', 'icon' => 'users', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'completion_rate', 'value' => $rate === null ? '—' : $rate . '%', 'label' => 'Challenge completion rate', 'context' => number_format($totals['completions']) . ' of ' . number_format($totals['participations']) . ' participations', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => true],
        ];
    }

    public static function typeLabels(): array
    {
        return array_values(array_map(static fn($t) => $t['label'], ChallengeTypes::TYPES));
    }

    public static function statusLabels(): array
    {
        return ['Active', 'Scheduled', 'Completed', 'Disabled'];
    }

    /** Everything the Challenge Builder offers, from the event registry and the tenant's data. */
    public function builder(): array
    {
        $events = [];
        $fields = [];
        $courseOptions = array_map(static fn($c) => ['value' => (string)$c['id'], 'label' => $c['name']], (new LmsSourceRepository($this->db))->courses());
        $sources = ['courses' => $courseOptions];
        foreach (ChallengeTypes::TRIGGERS as $code) {
            if (!EventRegistry::isTrigger($code)) {
                continue;
            }
            $def = EventRegistry::definition($code);
            $phrase = $def['phrase'];
            $keys = [];
            foreach (EventRegistry::conditionFields($code) as $key => $f) {
                $keys[] = $key;
                if (isset($fields[$key])) {
                    continue;
                }
                [$icon, $tone, $noun] = self::FIELD_STYLE[$key] ?? ['sliders-horizontal', 'slate', 'the ' . strtolower($f['label'])];
                $field = ['label' => $f['label'], 'icon' => $icon, 'tone' => $tone, 'noun' => $noun, 'operators' => EventRegistry::OPERATORS[$f['type']]];
                if ($key === 'course_id') {
                    $field += ['type' => 'select', 'source' => 'courses', 'placeholder' => 'Select a course…', 'label' => 'Course'];
                } elseif ($f['type'] === EventRegistry::ENUM) {
                    $sources[$key] = array_map(static fn($v, $l) => ['value' => (string)$v, 'label' => (string)$l], array_keys($f['options']), array_values($f['options']));
                    $field += ['type' => 'select', 'source' => $key, 'placeholder' => 'Select…'];
                } elseif ($f['type'] === EventRegistry::BOOLEAN) {
                    // Quiz events' perfect / passed flags (Phase 5C): Yes / No, as in the Rule Builder.
                    $sources[$key] = [['value' => 'true', 'label' => 'Yes'], ['value' => 'false', 'label' => 'No']];
                    $field += ['type' => 'select', 'source' => $key, 'placeholder' => 'Select…'];
                } else {
                    $field += ['type' => 'number', 'min' => $f['min'] ?? ($f['type'] === EventRegistry::IDENTIFIER ? 1 : 0)];
                    if (isset($f['max'])) {
                        $field['max'] = $f['max'];
                    }
                    if (isset($f['unit'])) {
                        $field['unit'] = $f['unit'];
                    }
                }
                $fields[$key] = $field;
            }
            $events[] = [
                'code' => $code, 'label' => $def['label'], 'icon' => $def['icon'],
                'summary' => 'The challenge will track progress whenever ' . $phrase . '.',
                'action' => ucfirst(preg_replace('/^a learner /', 'learner ', $phrase)),
                'step' => ucfirst($phrase) . '.',
                'fields' => $keys,
                'units' => ChallengeTypes::unitNoun(ChallengeTypes::MILESTONE, $code, 2),
            ];
        }
        $badges = [];
        foreach ((new BadgeRepository($this->db))->all() as $b) {
            if ($b['active']) {
                $badges[] = ['id' => (string)$b['id'], 'name' => $b['name'], 'icon' => $b['icon'] ?: 'award', 'tone' => 'purple', 'description' => (string)$b['description'], 'category' => (string)($b['category'] ?? ''), 'rarity' => (string)($b['rarity'] ?? '')];
            }
        }
        $gifts = [];
        foreach ((new \Plugin\Gamification\Repositories\RewardRepository($this->db))->all() as $r) {
            if ((int)$r['is_active']) {
                $gifts[] = ['id' => (string)$r['id'], 'name' => $r['name'], 'image' => \Plugin\Gamification\Services\RewardImageRoute::reward('adm', (int)$r['id'], $r['image_hash'], $r['image_path'] !== null)];
            }
        }
        $types = [];
        foreach (ChallengeTypes::TYPES as $code => $t) {
            $types[] = ['value' => $code, 'label' => $t['label'], 'icon' => $t['icon'], 'help' => $t['help'], 'target_label' => $t['target'], 'triggers' => $code === ChallengeTypes::SCORE ? ChallengeTypes::SCORE_TRIGGERS : ChallengeTypes::TRIGGERS];
        }
        $today = substr($this->service->now(), 0, 10);
        return [
            'point_label' => $this->terms->xpPlural(),
            'today' => $today,
            'description_max' => ChallengeCatalogService::DESCRIPTION_MAX,
            'target_max' => ChallengeTypes::TARGET_MAX,
            'types' => $types,
            'events' => $events,
            'fields' => $fields,
            'operators' => EventRegistry::OPERATOR_LABELS,
            'sources' => $sources,
            'badges' => $badges,
            'gifts' => $gifts,
            'eligibility' => [['value' => 'all', 'label' => 'All learners', 'icon' => 'users', 'help' => 'All active learners can participate.']],
            'defaults' => [
                'type' => ChallengeTypes::FIRST, 'title' => '', 'icon' => 'trophy', 'description' => '',
                'trigger' => EventRegistry::DEFAULT_RULE_EVENT, 'conditions' => [], 'target' => 1,
                'xp' => 500, 'badge' => '', 'gift' => '', 'gift_instructions' => '', 'max_winners' => 1, 'eligibility' => 'all', 'opt_in' => false,
                'start_date' => $today, 'end_date' => (new \DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d'),
                'locked' => [],
            ],
        ];
    }

    /** One challenge's participants for the admin dialog (completed first, by rank). */
    public function participants(int $challengeId): ?array
    {
        $repo = new ChallengeRepository($this->db);
        $c = $repo->find($challengeId);
        if ($c === null) {
            return null;
        }
        $rows = $repo->participantsOf($challengeId, self::PARTICIPANTS_LIMIT);
        $profiles = (new LearnerRepository($this->db))->profiles(array_map(static fn($r) => $r['user_id'], $rows));
        $unit = ChallengeTypes::unitNoun($c['type'], $c['trigger'], $c['target']);
        $ended = ChallengeState::of($c, $this->service->now()) === ChallengeState::ENDED;
        return [
            'title' => $c['title'],
            'total' => $c['participants'],
            'shown' => count($rows),
            'rows' => array_map(static function (array $r) use ($profiles, $c, $unit, $ended): array {
                $name = $profiles[$r['user_id']]['name'] ?? ('User #' . $r['user_id']);
                $outcome = self::outcome($c, $r, $ended, $unit);
                $result = [$outcome['tone'], $outcome['status'] === 'In progress' ? 'In progress · ' . $outcome['progress'] : $outcome['status']];
                $initials = implode('', array_map(static fn($p) => mb_strtoupper(mb_substr($p, 0, 1)), array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2)));
                return ['name' => $name, 'initials' => $initials !== '' ? $initials : '?', 'department' => $profiles[$r['user_id']]['username'] ?? '', 'status' => $result[0], 'result' => $result[1]];
            }, $rows),
        ];
    }

    /**
     * The canonical outcome of one participation - shared by the admin
     * participants dialog and the Challenge Participation report (M9B2):
     *   completed       "Winner #<rank>" (a challenge with winner slots; the
     *                   persisted winner_rank) or "Completed"
     *   not completed   "Did not finish" once the challenge has ended
     *                   (ChallengeState::ENDED), otherwise "In progress"
     * progress: "<progress> / <target> <unit>" from the persisted progress.
     *
     * @param array{max_winners: int, target: int} $challenge
     * @param array{completed_at: ?string, winner_rank: ?int, progress: int} $participant
     * @return array{tone: string, status: string, progress: string}
     */
    public static function outcome(array $challenge, array $participant, bool $ended, string $unit): array
    {
        $progress = $participant['progress'] . ' / ' . $challenge['target'] . ' ' . $unit;
        if ($participant['completed_at'] !== null) {
            return ['tone' => 'completed', 'status' => $challenge['max_winners'] > 0 ? 'Winner #' . $participant['winner_rank'] : 'Completed', 'progress' => $progress];
        }
        return $ended ? ['tone' => 'disabled', 'status' => 'Did not finish', 'progress' => $progress] : ['tone' => 'scheduled', 'status' => 'In progress', 'progress' => $progress];
    }

    private function conditionsText(array $c, array $courses): string
    {
        try {
            $conditions = ConditionEvaluator::fromStored($c['trigger'], $c['conditions']);
        } catch (\InvalidArgumentException $e) {
            return '';
        }
        if ($conditions === []) {
            return '';
        }
        $fields = EventRegistry::fields($c['trigger']);
        $symbols = ['equals' => '=', 'not_equals' => '≠', 'gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤'];
        return ' · ' . implode(' and ', array_map(static function ($x) use ($fields, $symbols, $courses) {
            $label = $x->field === 'course_id' ? 'Course' : ($fields[$x->field]['label'] ?? $x->field);
            $value = $x->field === 'course_id' && isset($courses[$x->value]) ? $courses[$x->value] : (isset($fields[$x->field]['options'][$x->value]) ? $fields[$x->field]['options'][$x->value] : (string)$x->value);
            return $label . ' ' . ($symbols[$x->operator] ?? $x->operator) . ' ' . $value . (($fields[$x->field]['unit'] ?? '') === '%' ? '%' : '');
        }, $conditions));
    }
}
