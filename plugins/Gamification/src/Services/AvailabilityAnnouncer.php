<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\NotificationRepository;

/**
 * "New" announcements: a challenge, poll, quiz or achievement the learner can
 * take part in / earn becomes a queued notification (kind new_challenge,
 * new_poll, new_quiz, new_achievement) that NotificationService delivers as a
 * toast on the learner's next page, like any reward.
 *
 * Shown once, never per page: a learner gets at most one row per item
 * (kind + item id), and a row is delivered once (claimed with shown_at).
 *
 * No fan-out at publish time: this runs lazily for the signed-in learner
 * (NotificationService::deliver(announce: true), throttled by the caller), so
 * it uses exactly what the learner's own boards show as open:
 *   challenge    active section, not completed
 *   poll         open and not answered
 *   quiz         open, not passed, attempts left
 *   achievement  active and not unlocked (or revoked)
 *
 * The learner's first pass records everything already open as known without
 * a toast (baseline marker), so enabling this never floods anyone with the
 * existing catalogue; only items that open afterwards are announced.
 * At most MAX_PER_PASS toasts are queued per pass; the rest follow on the
 * next pass.
 */
final class AvailabilityAnnouncer
{
    public const MAX_PER_PASS = 3;
    public const BASELINE = 'new_baseline';
    public const KINDS = ['new_challenge', 'new_poll', 'new_quiz', 'new_achievement'];

    private Db $db;
    private TerminologyService $terms;
    private NotificationRepository $repository;

    public function __construct(Db $db, TerminologyService $terms)
    {
        $this->db = $db;
        $this->terms = $terms;
        $this->repository = new NotificationRepository($db);
    }

    /** Queues the learner's new announcements; returns how many toasts were queued. */
    public function announce(int $userId, array $settings, \DateTimeImmutable $at): int
    {
        $open = $this->open($userId, $settings);
        $known = $this->repository->announced($userId, array_merge(self::KINDS, [self::BASELINE]));
        $first = !isset($known[self::BASELINE]);
        if ($first) {
            $this->repository->record($userId, self::BASELINE, [], $at, true);
        }
        $queued = 0;
        foreach ($open as $item) {
            if (isset($known[$item['kind']][$item['ref']])) {
                continue;
            }
            if (!$first && $queued >= self::MAX_PER_PASS) {
                break;
            }
            $silent = $first;
            $id = $this->repository->record($userId, $item['kind'], ['ref' => $item['ref'], 'name' => $item['name'], 'xp' => $item['xp'], 'icon' => $item['icon']], $at, $silent);
            // Two tabs racing: the lowest row of the item wins, the other is claimed unseen.
            if (!$silent && $this->repository->firstRowOf($userId, $item['kind'], $item['ref']) !== $id) {
                $this->repository->claim($userId, $id, $at, true);
                continue;
            }
            $queued += $silent ? 0 : 1;
        }
        return $queued;
    }

    /** @return list<array{kind: string, ref: int, name: string, xp: int, icon: string}> */
    private function open(int $userId, array $s): array
    {
        $out = [];
        if ($s['module_challenges']) {
            foreach ((new ChallengeLearnerService($this->db, $this->terms))->board($userId)['sections']['active'] as $c) {
                $out[] = ['kind' => 'new_challenge', 'ref' => (int)$c['id'], 'name' => (string)$c['title'], 'xp' => (int)$c['reward_xp'], 'icon' => (string)$c['icon']];
            }
        }
        if ($s['module_polls']) {
            foreach ((new PollResponseService($this->db, $this->terms))->board($userId)['polls'] as $p) {
                if ($p['state'] === 'active' && $p['my_vote'] === null) {
                    $out[] = ['kind' => 'new_poll', 'ref' => (int)$p['id'], 'name' => (string)$p['question'], 'xp' => (int)$p['xp_reward'], 'icon' => ''];
                }
            }
        }
        if ($s['module_quizzes']) {
            foreach ((new QuizAttemptService($this->db, $this->terms))->board($userId)['quizzes'] as $q) {
                if ($q['state'] === 'available') {
                    $out[] = ['kind' => 'new_quiz', 'ref' => (int)$q['id'], 'name' => (string)$q['title'], 'xp' => 0, 'icon' => ''];
                }
            }
        }
        if ($s['module_achievements']) {
            $repo = new AchievementRepository($this->db);
            $mine = $repo->rowsForLearner($userId);
            foreach ($repo->all() as $a) {
                $row = $mine[$a['id']] ?? null;
                if ($a['active'] && ($row === null || ($row['unlocked_at'] === null && empty($row['revoked'])))) {
                    $out[] = ['kind' => 'new_achievement', 'ref' => (int)$a['id'], 'name' => (string)$a['name'], 'xp' => (int)$a['xp_reward'], 'icon' => (string)$a['icon']];
                }
            }
        }
        return $out;
    }
}
