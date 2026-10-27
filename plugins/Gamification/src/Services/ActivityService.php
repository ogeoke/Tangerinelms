<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\ActivityRepository;
use Plugin\Gamification\Repositories\DatabaseClock;
use Plugin\Gamification\Repositories\LearnerRepository;

/**
 * Gamification activity history (M8a) for every surface that shows it:
 *   - the learner Activity page (page(): the signed-in learner's own rows,
 *     filtered, searched and paged in the database);
 *   - the Hub's Recent Activity (forLearner(): the same rows, latest first);
 *   - the admin Overview's recent activity (recent(): the tenant's latest
 *     rows with the learner's name - an anonymous poll's learner is never
 *     named there).
 * One normalized item per domain action (ActivityRepository); the
 * presentation (title, detail, icon, XP label, time) is decided here, so
 * the three surfaces agree. Item identity is "<kind>-<id>": deterministic,
 * unique, never a bare database id on screen.
 */
final class ActivityService
{
    public const PAGE_SIZE = 10;
    public const MAX_LIMIT = 500;
    /** Learner page categories: key => [label, kinds (null = all), XP rows only]. */
    public const FILTERS = [
        'all' => ['All', null, false],
        'xp' => ['XP', null, true],
        'badges' => ['Badges', ['badge', 'badge_revoked'], false],
        'achievements' => ['Achievements', ['achievement', 'achievement_revoked'], false],
        'levels' => ['Levels', ['level'], false],
        'challenges' => ['Challenges', ['challenge_joined', 'challenge'], false],
        'quizzes' => ['Quizzes', ['quiz'], false],
        'polls' => ['Polls', ['poll'], false],
    ];
    /** kind => [icon, tone] (learner page). */
    private const ICONS = [
        'xp' => ['zap', 'green'], 'xp_negative' => ['circle-minus', 'red'], 'badge' => ['medal', 'purple'], 'badge_revoked' => ['ban', 'slate'],
        'achievement' => ['trophy', 'orange'], 'achievement_revoked' => ['circle-x', 'slate'], 'level' => ['crown', 'yellow'],
        'challenge_joined' => ['flag', 'blue'], 'challenge' => ['flag', 'blue'], 'quiz' => ['circle-help', 'cyan'], 'poll' => ['chart-no-axes-column', 'violet'],
    ];
    /** kind => Overview event chip colour. */
    private const CHIPS = [
        'xp' => 'amber', 'badge' => 'blue', 'badge_revoked' => 'blue', 'achievement' => 'green', 'achievement_revoked' => 'green', 'level' => 'purple',
        'challenge_joined' => 'red', 'challenge' => 'red', 'quiz' => 'pink', 'poll' => 'cyan',
    ];

    private Db $db;
    private ActivityRepository $repo;
    private TerminologyService $terms;

    public function __construct(Db $db, TerminologyService $terms, ?ActivityRepository $repo = null)
    {
        $this->db = $db;
        $this->terms = $terms;
        $this->repo = $repo ?? new ActivityRepository($db);
    }

    /**
     * The learner Activity page: one learner's own activity (the caller
     * passes the signed-in user, never a request value). $query: filter (a
     * FILTERS key), q (searched in the item's name / description) and limit
     * (rows loaded: a multiple of PAGE_SIZE, raised by "Load more").
     */
    public function page(int $userId, array $query): array
    {
        $filter = is_string($query['filter'] ?? null) && isset(self::FILTERS[$query['filter']]) ? $query['filter'] : 'all';
        [, $kinds, $xpOnly] = self::FILTERS[$filter];
        $search = trim(mb_substr((string)($query['q'] ?? ''), 0, 100));
        $limit = is_numeric($query['limit'] ?? null) ? (int)$query['limit'] : self::PAGE_SIZE;
        $limit = max(self::PAGE_SIZE, min(self::MAX_LIMIT, (int)ceil($limit / self::PAGE_SIZE) * self::PAGE_SIZE));
        $total = $this->repo->count($userId, $kinds, $xpOnly, $search);
        $rows = $this->repo->page($userId, $kinds, $xpOnly, $search, $limit, 0);
        return [
            'filters' => array_replace(array_map(static fn(array $f): string => $f[0], self::FILTERS), ['xp' => $this->terms->xpPlural()]),
            'filter' => $filter,
            'search' => $search,
            'rows' => array_map(fn(array $r): array => $this->learnerItem($r), $rows),
            'total' => $total,
            'allTotal' => $filter === 'all' && $search === '' ? $total : $this->repo->count($userId, null, false, ''),
            'limit' => $limit,
            'nextLimit' => $total > $limit && $limit < self::MAX_LIMIT ? $limit + self::PAGE_SIZE : null,
        ];
    }

    /** The Hub's Recent Activity: the learner's latest $n items (kind, title, detail, at). */
    public function forLearner(int $userId, int $n): array
    {
        return array_map(function (array $r): array {
            $item = $this->learnerItem($r);
            return ['id' => $item['id'], 'kind' => $item['type'], 'title' => $item['title'], 'detail' => $item['detail'] . ($item['xp_label'] ? ' · ' . $item['xp_label'] : ''), 'at' => $item['local']];
        }, $this->repo->page($userId, null, false, '', $n, 0));
    }

    /**
     * The admin Overview's recent activity: the tenant's latest $n items
     * with the learner's display name. An anonymous poll's learner is shown
     * as "Anonymous" (plan §23: identity stays out of what admins browse).
     */
    public function recent(int $n): array
    {
        $rows = $this->repo->recent($n);
        $names = (new LearnerRepository($this->db))->profiles(array_column($rows, 'user_id'));
        $colors = ['purple', 'blue', 'green', 'amber', 'pink', 'cyan', 'violet'];
        return array_map(function (array $r) use ($names, $colors): array {
            $anonymous = $r['kind'] === 'poll' && $r['tag'] === 'anonymous';
            $name = $anonymous ? 'Anonymous' : ($names[$r['user_id']]['name'] ?? 'Unknown learner');
            [$title, $detail] = $this->describe($r, false);
            $at = $this->localTime($r);
            return [
                'id' => $r['kind'] . '-' . $r['ref'],
                'event' => $title, 'event_color' => self::CHIPS[$r['kind']] ?? 'slate',
                'learner' => $name, 'initials' => $anonymous ? '?' : self::initials($name), 'avatar_color' => $anonymous ? 'slate' : $colors[$r['user_id'] % count($colors)],
                'context' => $detail,
                'result' => $r['xp'] !== 0 ? $this->terms->formatSigned($r['xp']) : self::outcome($r),
                'result_tone' => $r['xp'] < 0 || in_array($r['kind'], ['badge_revoked', 'achievement_revoked'], true) || ($r['kind'] === 'xp' && $r['tag'] === 'reversal') ? 'reversed' : ($r['xp'] > 0 ? 'positive' : 'neutral'),
                'when' => $at->format('j M Y H:i'),
            ];
        }, $rows);
    }

    /** One learner-page item (the view's row shape). */
    private function learnerItem(array $r): array
    {
        [$title, $detail] = $this->describe($r, true);
        $at = $this->localTime($r);
        $kind = $r['kind'] === 'xp' && $r['xp'] < 0 ? 'xp_negative' : $r['kind'];
        [$icon, $tone] = self::ICONS[$kind] ?? ['sparkles', 'slate'];
        return [
            'id' => $r['kind'] . '-' . $r['ref'],
            'type' => self::category($r['kind']),
            'icon' => $icon, 'tone' => $tone,
            'title' => $title, 'detail' => $detail,
            'xp_label' => $r['xp'] !== 0 ? $this->terms->formatSigned($r['xp']) : null,
            'xp_negative' => $r['xp'] < 0,
            'iso' => $at->format('c'), 'date_label' => $at->format('M j, Y'), 'time_label' => $at->format('g:i A'),
            'local' => $at->format('Y-m-d H:i:s'),
        ];
    }

    /** The category a kind belongs to (the Hub's icon key; the learner page's row type). */
    private static function category(string $kind): string
    {
        return ['badge_revoked' => 'badge', 'achievement_revoked' => 'achievement', 'challenge_joined' => 'challenge'][$kind] ?? $kind;
    }

    /** @return array{0: string, 1: string} title, detail ($own: worded for the learner) */
    private function describe(array $r, bool $own): array
    {
        $points = $this->terms->xpPlural();
        switch ($r['kind']) {
            case 'badge':
                return ['Badge earned', $r['subject']];
            case 'badge_revoked':
                return ['Badge revoked', $r['subject']];
            case 'achievement':
                return ['Achievement unlocked', $r['subject']];
            case 'achievement_revoked':
                return ['Achievement revoked', $r['subject']];
            case 'level':
                $level = json_decode($r['subject'], true);
                $label = is_array($level) && isset($level['level_number']) ? 'Level ' . (int)$level['level_number'] . (isset($level['name']) && $level['name'] !== '' ? ' — ' . $level['name'] : '') : 'a new level';
                return ['Level up!', ($own ? 'You reached ' : 'Reached ') . $label];
            case 'challenge_joined':
                return ['Joined a challenge', $r['subject']];
            case 'challenge':
                return ['Challenge completed', $r['subject']];
            case 'quiz':
                return [$r['tag'] === 'passed' ? 'Quiz passed' : 'Quiz completed', $r['subject'] . ' (' . $r['num'] . '%)'];
            case 'poll':
                return ['Poll answered', $r['subject']];
        }
        // xp: ledger rows not attached to an item above.
        switch ($r['tag']) {
            case 'reversal':
                return ['Reward reversed', 'A previous reward was reversed'];
            case 'manual_award':
                return [$points . ' awarded', $r['subject'] !== '' ? $r['subject'] : 'Awarded by an administrator'];
            case 'manual_deduction':
            case 'deduction':
                return [$points . ' deducted', $r['subject'] !== '' ? $r['subject'] : 'Deducted by an administrator'];
        }
        $event = $r['tag2'] !== '' && EventRegistry::has($r['tag2']) ? (string)(EventRegistry::definition($r['tag2'])['label'] ?? '') : '';
        return [$event !== '' ? $event : $points . ' earned', $r['subject'] !== '' ? $r['subject'] : $points . ' earned'];
    }

    private static function outcome(array $r): string
    {
        return [
            'badge' => 'Badge granted', 'badge_revoked' => 'Badge revoked', 'achievement' => 'Unlocked', 'achievement_revoked' => 'Revoked',
            'level' => 'Level reached', 'challenge_joined' => 'Joined', 'challenge' => 'Completed', 'quiz' => $r['tag'] === 'passed' ? 'Passed' : 'Completed', 'poll' => 'Answered',
        ][$r['kind']] ?? 'Recorded';
    }

    /** The item's time on the LMS-local clock. */
    private function localTime(array $r): \DateTimeImmutable
    {
        return $r['clock'] === 'db' ? $this->repo->clock()->fromDatabase($r['at']) : DatabaseClock::fromLocal($r['at']);
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr((string)end($parts), 0, 1) : '';
        return mb_strtoupper($first . $last) ?: '?';
    }
}
