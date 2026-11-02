<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Challenges\ChallengeState;
use Plugin\Gamification\Challenges\ChallengeTypes;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\ChallengeRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\RedemptionRepository;
use Plugin\Gamification\Repositories\RewardRepository;

/**
 * The learner side of challenges (Phase 5A): the Challenges page view models
 * (Active / Upcoming / Completed), Join, and the Hub's challenge cards - one
 * implementation for all of them. Everything a card shows (joined,
 * progress, completion, its button) is decided here from persisted state;
 * the browser only displays it. Progress and completion only ever come from
 * ChallengeEngine; a learner action can only join.
 *
 *   Active     running challenges: automatic ones (everyone takes part:
 *              View Progress) and opt-in ones (Join Challenge until joined,
 *              then View Progress); a challenge whose winner slots are taken
 *              shows View Details to learners who have not completed it
 *   Upcoming   scheduled challenges (View Details; joining opens with the
 *              challenge)
 *   Completed  challenges this learner completed, whatever happened to the
 *              challenge since
 * Disabled and ended challenges the learner did not complete are not
 * listed. Eligibility: every learner of the tenant ("All learners" is the
 * builder's only audience).
 */
final class ChallengeLearnerService
{
    public const PREVIEW_LIMIT = 3;

    private Db $db;
    private ChallengeRepository $challenges;
    private LearnerRepository $learners;
    private TerminologyService $terms;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    private \DateTimeZone $timezone;

    public function __construct(Db $db, TerminologyService $terms, ?callable $clock = null, ?\DateTimeZone $timezone = null)
    {
        $this->db = $db;
        $this->challenges = new ChallengeRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->terms = $terms;
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now');
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
    }

    /** The learner the cards are built for (set by board() / join()); 0 = none. */
    private int $viewer = 0;
    /** @var array<int, array>|null active catalogue rewards by id */
    private ?array $giftRewards = null;

    /** The challenge's catalogue gift as the learner may see it: the live reward while it is offered, or the learner's own award snapshot. */
    private function gift(array $c): ?array
    {
        if ($c['reward_id'] === null) {
            return null;
        }
        $this->giftRewards ??= array_column(array_filter((new RewardRepository($this->db))->all(), static fn($r) => (int)$r['is_active']), null, 'id');
        $award = $this->viewer > 0 ? (new RedemptionRepository($this->db))->awardFor($c['id'], $this->viewer) : null;
        $r = $this->giftRewards[$c['reward_id']] ?? null;
        if ($r === null && $award === null) {
            return null;
        }
        $name = $award !== null ? $award['snap_name'] : $r['name'];
        $image = $award !== null
            ? RewardImageRoute::award('lms', (int)$award['id'], $award['snap_image_hash'], $award['snap_image_path'] !== null)
            : RewardImageRoute::reward('lms', (int)$r['id'], $r['image_hash'], $r['image_path'] !== null);
        return [
            'name' => (string)$name,
            'description' => (string)($award !== null ? $award['snap_description'] : $r['description']),
            'image' => $image,
            'instructions' => $award !== null ? (string)$award['snap_instructions'] : (trim((string)($c['gift_instructions'] ?? '')) !== '' ? (string)$c['gift_instructions'] : (string)$r['instructions']),
            'rule' => $c['max_winners'] ? 'Only the first ' . number_format($c['max_winners']) . ' learner' . ($c['max_winners'] === 1 ? '' : 's') . ' to complete this challenge, while stock lasts.' : 'Every learner who completes this challenge, while stock lasts.',
            'qualify' => 'You qualify by completing the challenge; joining or starting it is not enough.',
            'status' => $award !== null ? RewardStatus::label((string)$award['status']) : null,
            'status_key' => $award['status'] ?? null,
        ];
    }

    private function now(): string
    {
        return ChallengeState::local(($this->clock)(), $this->timezone);
    }

    /** @return array{sections: array{active: list<array>, upcoming: list<array>, completed: list<array>}, previewLimit: int} */
    public function board(int $userId): array
    {
        $this->viewer = $userId;
        $now = $this->now();
        $mine = $this->challenges->participationOf($userId);
        $badges = array_column((new BadgeRepository($this->db))->all(), 'name', 'id');
        $sections = ['active' => [], 'upcoming' => [], 'completed' => []];
        foreach ($this->challenges->all() as $c) {
            $card = $this->card($c, $mine[$c['id']] ?? null, $now, $badges);
            if ($card !== null) {
                $sections[$card['section']][] = $card;
            }
        }
        usort($sections['active'], static fn($a, $b) => [$a['end_date'], $a['id']] <=> [$b['end_date'], $b['id']]);
        usort($sections['upcoming'], static fn($a, $b) => [$a['start_date'], $a['id']] <=> [$b['start_date'], $b['id']]);
        usort($sections['completed'], static fn($a, $b) => [$b['completed_at'], $b['id']] <=> [$a['completed_at'], $a['id']]);
        return ['sections' => $sections, 'previewLimit' => self::PREVIEW_LIMIT];
    }

    /**
     * Joins an opt-in challenge: enabled, running, a winner slot left, the
     * learner eligible. Joining twice is the same participation.
     *
     * @return array the learner's card after joining
     * @throws CatalogException 404 / 409
     */
    public function join(int $challengeId, int $userId): array
    {
        $now = $this->now();
        $this->db->transaction(function () use ($challengeId, $userId, $now): void {
            $c = $this->challenges->lock($challengeId) ?? throw CatalogException::notFound('challenge');
            $state = ChallengeState::of($c, $now, $this->challenges->completedCount($challengeId));
            if ($state === ChallengeState::DISABLED) {
                throw CatalogException::notFound('challenge');
            }
            if ($state !== ChallengeState::ACTIVE) {
                throw CatalogException::conflict([ChallengeState::SCHEDULED => 'This challenge has not started yet.', ChallengeState::ENDED => 'This challenge has ended.', ChallengeState::CLOSED => 'All winner places of this challenge are taken.'][$state]);
            }
            if (!$c['opt_in']) {
                throw CatalogException::conflict('You take part in this challenge automatically.');
            }
            if ($c['eligibility'] !== 'all' || !$this->learners->belongsToScope($userId)) {
                throw CatalogException::conflict('This challenge is not open to you.');
            }
            if ($this->challenges->participant($challengeId, $userId) === null) {
                $this->challenges->addParticipant($challengeId, $userId, $now);
                (new AuditLogRepository($this->db))->record('challenge.joined', 'challenge', (string)$challengeId, $userId, null, ['joined_at' => $now], null, $userId);
            }
        });
        $this->viewer = $userId;
        $c = $this->challenges->find($challengeId);
        $badges = array_column((new BadgeRepository($this->db))->all(), 'name', 'id');
        return $this->card($c, $this->challenges->participant($challengeId, $userId), $now, $badges) ?? throw CatalogException::notFound('challenge');
    }

    /**
     * The Hub's challenge cards: the one to resume (joined / automatic,
     * running, not completed, soonest end), and the featured one (that, or
     * else the first running challenge to join). false = module off is the
     * caller's business; null = nothing to show.
     *
     * @return array{resume: ?array, featured: ?array}
     */
    public function hub(int $userId): array
    {
        $active = $this->board($userId)['sections']['active'];
        $resume = null;
        foreach ($active as $card) {
            if ($card['action'] === 'progress') {
                $resume = $card;
                break;
            }
        }
        $featured = $resume;
        foreach ($resume === null ? $active : [] as $card) {
            if ($card['action'] === 'join') {
                $featured = $card;
                break;
            }
        }
        return ['resume' => $resume, 'featured' => $featured];
    }

    /** One card's view model, or null when the learner does not see this challenge. */
    private function card(array $c, ?array $p, string $now, array $badges): ?array
    {
        $state = ChallengeState::of($c, $now);
        $completed = $p !== null && $p['completed_at'] !== null;
        if ($completed) {
            $section = 'completed';
        } elseif ($state === ChallengeState::ACTIVE || $state === ChallengeState::CLOSED) {
            $section = 'active';
        } elseif ($state === ChallengeState::SCHEDULED) {
            $section = 'upcoming';
        } else {
            return null; // disabled, or ended without completing it
        }
        $joined = $p !== null || (!$c['opt_in'] && $section === 'active');
        if ($section === 'active') {
            $action = $state === ChallengeState::CLOSED ? 'details' : ($joined ? 'progress' : 'join');
        } else {
            $action = 'details';
        }
        $target = $c['target'];
        $current = $completed ? $target : min($target, $p['progress'] ?? 0);
        if (!$completed && $p !== null && $c['type'] === ChallengeTypes::STREAK && $p['last_progress_at'] !== null) {
            // A streak whose last active day is before yesterday is broken: the current run is 0.
            $yesterday = (new \DateTimeImmutable(substr($now, 0, 10)))->modify('-1 day')->format('Y-m-d');
            if (substr($p['last_progress_at'], 0, 10) < $yesterday) {
                $current = 0;
            }
        }
        $percent = (int)floor($current * 100 / $target);
        $type = ChallengeTypes::TYPES[$c['type']] ?? ['label' => $c['type'], 'icon' => 'flag', 'tone' => 'green'];
        $unit = ChallengeTypes::unitNoun($c['type'], $c['trigger'], $target);
        $date = static fn(?string $d): ?string => $d ? date('M j, Y', strtotime(substr($d, 0, 10))) : null;
        $startDate = substr((string)$c['start_at'], 0, 10);
        $endDate = substr((string)$c['end_at'], 0, 10);
        $participants = $c['participants'];
        return [
            'id' => $c['id'],
            'title' => $c['title'],
            'description' => $c['description'],
            'type' => $type['label'],
            'icon' => $c['icon'] !== '' ? $c['icon'] : $type['icon'],
            'tone' => $type['tone'],
            'section' => $section,
            'status_label' => ['active' => 'Active', 'upcoming' => 'Upcoming', 'completed' => 'Completed'][$section],
            'joined' => $joined,
            'opt_in' => $c['opt_in'],
            'current' => $current,
            'target' => $target,
            'percent' => $percent,
            'progress_label' => $current . ' / ' . $target . ' ' . $unit,
            'goal_label' => ChallengeTypes::requirement($c['type'], $c['trigger'], $target),
            'reward_xp' => $c['reward_xp'],
            'reward_label' => '+' . $this->terms->formatXp($c['reward_xp']),
            'reward_badge' => $c['reward_badge_id'] !== null ? ($badges[$c['reward_badge_id']] ?? null) : null,
            'reward_gift' => $this->gift($c),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'completed_at' => $p['completed_at'] ?? null,
            'window_label' => $date($startDate) . ' – ' . $date($endDate),
            'date_label' => $section === 'active' ? 'Ends ' . $date($endDate) : ($section === 'upcoming' ? 'Starts ' . $date($startDate) : 'Completed ' . $date($p['completed_at'])),
            'completed_label' => $date($p['completed_at'] ?? null),
            'participants' => $participants,
            'participants_label' => $participants ? number_format($participants) . ($c['opt_in'] ? ' joined' : ' taking part') : ($c['opt_in'] ? 'No one has joined yet' : 'No one has started yet'),
            'eligibility' => null,
            'winner' => null,
            'closed' => $state === ChallengeState::CLOSED,
            'action' => $action,
            'action_label' => ['join' => 'Join Challenge', 'progress' => 'View Progress', 'details' => 'View Details'][$action],
        ];
    }
}
