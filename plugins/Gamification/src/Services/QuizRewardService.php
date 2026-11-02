<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\EventSubscriber;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\QuizRepository;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * Pays a quiz's own reward - the Quiz Builder's pass reward, perfect-score
 * bonus and optional badge - when a passing attempt's quiz.passed is
 * delivered by the event outbox, after the rules on quiz.passed have run.
 * Through RewardEngine and BadgeService only, never from a controller.
 *
 * The approved product pays a quiz out ONCE per learner ("a quiz pays out
 * once - for the learner's passing attempt"): the deterministic identities
 *   pass reward    quiz.passed | learner | quiz:<id>
 *   perfect bonus  quiz.passed | learner | quiz:<id> | perfect
 *   badge          badge grant  | learner | quiz:<id>
 * carry no attempt, so a redelivered, retried or crashed-and-recovered
 * delivery - and any later passing attempt - pays nothing more. quiz.completed
 * pays no intrinsic reward (a failed attempt earns nothing); rules on
 * quiz.completed / quiz.passed decide anything beyond that with their own
 * frequency.
 *
 * Only a passing attempt stored in the quiz domain is paid: the event's
 * attempt must exist in this tenant, for this learner and this quiz, and be
 * passed (perfect for the bonus) - by the server's score, whatever the
 * event's fields say.
 */
final class QuizRewardService implements EventSubscriber
{
    private Db $db;
    private QuizRepository $quizzes;
    private RewardEngine $rewards;

    public function __construct(Db $db, ?RewardEngine $rewards = null)
    {
        $this->db = $db;
        $this->quizzes = new QuizRepository($db);
        $this->rewards = $rewards ?? new RewardEngine($db);
    }

    public function onEvent(NormalizedEvent $event): array
    {
        if ($event->name() !== EventRegistry::QUIZ_PASSED || !preg_match('/^attempt:(\d{1,10})$/', $event->occurrence(), $m)) {
            return [];
        }
        $quizId = (int)$event->field('quiz_id');
        $attempt = $this->quizzes->attempt((int)$m[1]);
        if ($attempt === null || $attempt['quiz_id'] !== $quizId || $attempt['user_id'] !== $event->userId() || !$attempt['passed']) {
            return []; // not a passing attempt recorded in this tenant's quiz domain
        }
        $quiz = $this->quizzes->find($quizId);
        if ($quiz === null) {
            return [];
        }
        $ref = 'quiz:' . $quizId;
        $title = mb_substr($quiz['title'], 0, 150);
        if ($quiz['xp_reward'] > 0) {
            $this->rewards->award(
                RewardRequest::automaticAward($event->userId(), $quiz['xp_reward'], IdempotencyKey::forEvent(EventRegistry::QUIZ_PASSED, $event->userId(), 'quiz', $ref), 'Quiz passed: ' . $title)
                    ->withOccurredAt($event->occurredAt())
            );
        }
        if ($attempt['perfect'] && $quiz['perfect_bonus'] > 0) {
            $this->rewards->award(
                RewardRequest::automaticAward($event->userId(), $quiz['perfect_bonus'], IdempotencyKey::forEvent(EventRegistry::QUIZ_PASSED, $event->userId(), 'quiz', $ref, null, 'perfect'), 'Perfect score: ' . $title)
                    ->withOccurredAt($event->occurredAt())
            );
        }
        if ($quiz['badge_id'] !== null) {
            (new BadgeService($this->db, $this->rewards))->grantAutomatic($event->userId(), $quiz['badge_id'], 'quiz', $ref);
        }
        return [];
    }
}
