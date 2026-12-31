<?php

namespace Plugin\KnowledgeAssistant\Learner;

use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Support\Text;
use Plugin\KnowledgeAssistant\Course\Assessment\AssessmentGuard;
use Plugin\KnowledgeAssistant\Course\Assessment\AssessmentRepository;

/**
 * Keeps the assistant (the chat outside a course) from helping anyone with a test, quiz, exam or assessment. Fixed
 * rules, no AI, checked before anything else reads the question:
 *
 *  - nothing is answered while the learner has a test attempt in progress;
 *  - a request for answers or for help with a question, and a pasted multiple-choice question, are refused;
 *  - a question that is one of the real test questions of the learner's courses is refused.
 */
final class StudyGuard
{
    public const IN_PROGRESS = 'test_in_progress';
    public const HELP_REQUEST = 'answer_request';
    public const TEST_QUESTION = 'test_question';

    /** @var AssessmentRepository */
    private $assessments;

    public function __construct(?AssessmentRepository $assessments = null)
    {
        $this->assessments = $assessments ?: new AssessmentRepository();
    }

    /** @return array|null reason and message when the question must not be answered */
    public function check(int $userId, string $question): ?array
    {
        $hours = Settings::int('test_pause_hours', 4, 0, 48);
        if ($hours > 0 && $this->assessments->anyAttemptInProgress($userId, $hours)) {
            return ['reason' => self::IN_PROGRESS, 'message' => Text::t('You have a test in progress, so I cannot help until you finish it. Ask me again afterwards.', [], 'knowledgeassistant')];
        }
        if (self::asksForTestHelp($question)) {
            return ['reason' => self::HELP_REQUEST, 'message' => self::refusal()];
        }
        if (AssessmentGuard::matchesTestQuestion($question, AssessmentGuard::questionTokens($this->assessments->testQuestionsOfLearner($userId)))) {
            return ['reason' => self::TEST_QUESTION, 'message' => self::refusal()];
        }

        return null;
    }

    public static function refusal(): string
    {
        return Text::t('I cannot help with tests, quizzes or exams, or with any question in them. I can tell you which courses are waiting, your deadlines, progress and results, or help you use the platform.', [], 'knowledgeassistant');
    }

    public static function asksForTestHelp(string $question): bool
    {
        if (AssessmentGuard::isAnswerRequest($question) || AssessmentGuard::hasMultipleChoiceShape($question)) {
            return true;
        }
        $t = LearnerQuestionMatcher::normalize($question);
        $work = '(?:test|exam|quiz|assessment|assignment)s?';

        return (bool)preg_match('/\b(?:help|assist)( me)?( to)?( (with|in|on|do|take|pass|answer|solve|complete|write))+( (my|the|this|a|an))?( \w+)? ' . $work . '\b/u', $t)
            || (bool)preg_match('/\b(?:answer|solve|do|take|write)\b( (my|this|the|these|that))( \w+)? (?:' . $work . '|questions?)( for me)?$/u', $t)
            || (bool)preg_match('/\b(what|which) is the (correct|right) (answer|option|choice)\b/u', $t);
    }
}
