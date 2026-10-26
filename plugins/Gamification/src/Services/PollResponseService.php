<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Integration\InlineDelivery;
use Plugin\Gamification\Polls\PollResults;
use Plugin\Gamification\Polls\PollState;
use Plugin\Gamification\Polls\PollTypes;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Repositories\PollRepository;

/**
 * The learner side of polls (Phase 5B): the Polls page view models and
 * voting. Everything a card shows - open or not, voted or not, the results
 * and whether they may be seen - is decided here from persisted state; the
 * browser only displays it.
 *
 * respond() runs ONE transaction holding the poll row lock (so a response
 * and an admin closing the poll are serialised): state re-checked (active
 * only), learner of this tenant, no earlier response, the answer validated
 * against the poll's own options / scale, the response + its options
 * stored, and poll.completed queued in the event outbox (occurrence
 * "response:<id>", the response time). A rollback leaves no event; a commit
 * always has one. A second submission - double click, replay, refresh,
 * concurrent request - finds the stored response and changes nothing.
 * Rewards are never paid here: the outbox delivers poll.completed to
 * RuleEngine and PollRewardService.
 *
 * Results are shown to learners only when the poll shows results, and then
 * only after the learner responded or once the poll is closed. Who voted
 * for what is never part of a learner view model.
 */
final class PollResponseService
{
    private Db $db;
    private PollRepository $polls;
    private LearnerRepository $learners;
    private TerminologyService $terms;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    private \DateTimeZone $timezone;
    /** @var callable(Db, list<int>): void */
    private $deliver;

    public function __construct(Db $db, TerminologyService $terms, ?callable $clock = null, ?\DateTimeZone $timezone = null, ?callable $deliver = null)
    {
        $this->db = $db;
        $this->polls = new PollRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->terms = $terms;
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
        $this->deliver = $deliver ?? InlineDelivery::production();
    }

    private function local(\DateTimeImmutable $at): string
    {
        return $at->setTimezone($this->timezone)->format('Y-m-d H:i:s');
    }

    /** @return array{polls: list<array>} the learner's polls (archived ones never) */
    public function board(int $userId): array
    {
        $now = $this->local(($this->clock)());
        $polls = $this->polls->all();
        $options = $this->polls->optionsOf(array_column($polls, 'id'));
        $mine = $this->polls->responsesOf($userId, array_column($polls, 'id'));
        $items = [];
        foreach ($polls as $p) {
            $items[] = $this->card($p, $options[$p['id']] ?? [], $mine[$p['id']] ?? null, $now);
        }
        return ['polls' => $items];
    }

    /**
     * Records the learner's response.
     *
     * @param array{options?: mixed, rating?: mixed} $answer option ids (choice polls) or the rating
     * @return array{status: string, card: array} status "recorded" or "already" (the earlier response stands)
     * @throws CatalogException 404 / 409 / 422
     */
    public function respond(int $pollId, int $userId, array $answer): array
    {
        $at = ($this->clock)();
        $local = $this->local($at);
        try {
            [$status, $queued] = $this->db->transaction(fn(): array => $this->record($pollId, $userId, $answer, $at, $local));
        } catch (DbException $e) {
            // A concurrent submission won the unique (poll, learner) race: its response stands.
            if ($this->polls->responseOf($pollId, $userId) === null) {
                throw $e;
            }
            [$status, $queued] = ['already', null];
        }
        // Delivered right away once committed; inside a caller's transaction the event worker delivers it.
        if ($queued !== null && !$this->db->inTransaction()) {
            ($this->deliver)($this->db, [$queued]);
        }
        $poll = $this->polls->find($pollId) ?? throw CatalogException::notFound('poll');
        return ['status' => $status, 'card' => $this->card($poll, $this->polls->options($pollId), $this->polls->responseOf($pollId, $userId), $local)];
    }

    /** @return array{0: string, 1: ?int} status, the queued outbox row */
    private function record(int $pollId, int $userId, array $answer, \DateTimeImmutable $at, string $local): array
    {
        $poll = $this->polls->lock($pollId);
        if ($poll === null || $poll['archived_at'] !== null) {
            throw CatalogException::notFound('poll');
        }
        $state = PollState::of($poll, $local);
        if ($state !== PollState::ACTIVE) {
            throw CatalogException::conflict($state === PollState::SCHEDULED ? 'This poll is not open yet.' : 'This poll is closed.');
        }
        if (!$this->learners->belongsToScope($userId)) {
            throw CatalogException::conflict('This poll is not open to you.');
        }
        if ($this->polls->responseOf($pollId, $userId) !== null) {
            return ['already', null];
        }
        [$rating, $optionIds] = $this->answer($poll, $this->polls->options($pollId), $answer);
        $responseId = $this->polls->addResponse($pollId, $userId, $rating, $optionIds, $local);
        $queued = (new OutboxRepository($this->db))->enqueue(
            NormalizedEvent::create(EventRegistry::POLL_COMPLETED, $userId, $at, ['poll_id' => $pollId, 'poll_type' => $poll['type']], 'response:' . $responseId),
            'gamification.poll',
            $at
        );
        return ['recorded', $queued];
    }

    /**
     * Validates an answer against THIS poll only.
     *
     * @return array{0: ?int, 1: list<int>} rating, option ids (ascending)
     * @throws CatalogException 422
     */
    private function answer(array $poll, array $options, array $answer): array
    {
        $ints = static function ($v): ?array {
            if ($v === null || $v === '') {
                return [];
            }
            $list = is_array($v) ? array_values($v) : [$v];
            $out = [];
            foreach ($list as $x) {
                if (is_int($x) && $x > 0) {
                    $out[] = $x;
                } elseif (is_string($x) && preg_match('/^[1-9]\d{0,9}$/', $x)) {
                    $out[] = (int)$x;
                } else {
                    return null;
                }
            }
            return $out;
        };
        $picked = $ints($answer['options'] ?? null);
        $rating = $answer['rating'] ?? null;
        if ($poll['type'] === PollTypes::RATING) {
            if ($picked === null || $picked !== []) {
                throw CatalogException::invalid(['answer' => 'A rating poll takes a rating, not options.']);
            }
            $value = is_int($rating) ? $rating : (is_string($rating) && preg_match('/^\d$/', $rating) ? (int)$rating : null);
            if ($value === null || $value < PollTypes::RATING_MIN || $value > PollTypes::RATING_MAX) {
                throw CatalogException::invalid(['answer' => 'Choose a rating from ' . PollTypes::RATING_MIN . ' to ' . PollTypes::RATING_MAX . '.']);
            }
            return [$value, []];
        }
        if ($rating !== null && $rating !== '') {
            throw CatalogException::invalid(['answer' => 'This poll takes options, not a rating.']);
        }
        if ($picked === null || $picked === []) {
            throw CatalogException::invalid(['answer' => $poll['type'] === PollTypes::SINGLE ? 'Select one option.' : 'Select at least one option.']);
        }
        if (count(array_unique($picked)) !== count($picked)) {
            throw CatalogException::invalid(['answer' => 'An option was submitted twice.']);
        }
        $valid = array_column($options, 'id');
        if (array_diff($picked, $valid) !== []) {
            throw CatalogException::invalid(['answer' => 'That option is not part of this poll.']);
        }
        if ($poll['type'] === PollTypes::SINGLE && count($picked) !== 1) {
            throw CatalogException::invalid(['answer' => 'Select exactly one option.']);
        }
        $max = $poll['max_selections'] ?? count($valid);
        if (count($picked) > $max) {
            throw CatalogException::invalid(['answer' => 'Select up to ' . $max . ' options.']);
        }
        sort($picked);
        return [null, $picked];
    }

    /** One card's view model (the learner's own vote, and results only when they may be seen). */
    private function card(array $p, array $options, ?array $mine, string $now): array
    {
        $state = PollState::learnerState(PollState::of($p, $now));
        $type = $p['type'];
        $date = static fn(?string $d): string => $d ? date('j M Y', strtotime(substr($d, 0, 10))) : '';
        $voted = $mine !== null;
        $myVote = $voted ? ($type === PollTypes::RATING ? $mine['rating'] : $mine['option_ids']) : null;
        $visible = $p['show_results'] && $state !== 'upcoming' && ($voted || $state === 'closed');
        $results = null;
        if ($visible) {
            $counts = $type === PollTypes::RATING ? $this->polls->ratingCounts($p['id']) : $this->polls->optionCounts($p['id']);
            $results = PollResults::of($p, $options, $counts, $p['responses']);
        }
        $icons = PollTypes::TYPES[$type] ?? PollTypes::TYPES[PollTypes::SINGLE];
        return [
            'id' => $p['id'],
            'question' => $p['question'],
            'description' => $p['description'],
            'type' => $type,
            'type_label' => PollTypes::label($type),
            'icon' => $state === 'closed' ? 'chart-pie' : $icons['icon'],
            'tone' => $state === 'closed' ? 'violet' : $icons['tone'],
            'state' => $state,
            'xp_reward' => $p['xp_reward'],
            'reward_label' => '+' . $this->terms->formatXp($p['xp_reward']),
            'start_date' => substr((string)$p['start_at'], 0, 10),
            'end_date' => substr((string)$p['end_at'], 0, 10),
            'date_label' => ['active' => 'Closes ', 'upcoming' => 'Opens ', 'closed' => 'Closed '][$state]
                . $date($state === 'upcoming' ? $p['start_at'] : ($p['closed_at'] ?? $p['end_at'])),
            'participants' => $p['responses'],
            'anonymous' => $p['anonymous'],
            'show_results' => $p['show_results'],
            'options' => PollTypes::isChoice($type) ? array_map(static fn($o) => ['id' => $o['id'], 'label' => $o['label']], $options) : [],
            'max_selections' => $type === PollTypes::MULTIPLE ? $p['max_selections'] : null,
            'hint' => PollTypes::hint($type, $p['max_selections']),
            'rating' => $type === PollTypes::RATING ? ['min' => PollTypes::RATING_MIN, 'max' => PollTypes::RATING_MAX, 'low_label' => $p['low_label'], 'high_label' => $p['high_label']] : null,
            'my_vote' => $myVote,
            'results' => $results,
        ];
    }
}
