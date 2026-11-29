<?php

namespace Plugin\Gamification\Events;

/**
 * THE normalized Gamification event vocabulary - the single authority for
 * event names, what identifies an occurrence, which typed fields an event
 * carries, which of them rules may test, and (for documentation of the
 * future listeners) which Tangerine365 event is the source. NormalizedEvent,
 * rule validation, the ConditionEvaluator and the Rule Builder's event /
 * field / operator options all read it; nothing else lists events.
 *
 * Per event:
 *   source      [type, field]: the entity the event is about; sourceRef is
 *               "<type>:<field value>" (user.login: the fixed ref "login")
 *   occurrence  'required' | 'optional' | 'none': the caller-supplied part
 *               of the occurrence identity that makes a repeat distinct
 *               (a test attempt id, a login session id, ...)
 *   trigger     selectable as a rule trigger
 *   emitter     who will create it: the Tangerine365 event a Phase 4 listener
 *               maps, or the plugin service that will emit it
 *   fields      name => [type, label, required, condition (usable in rule
 *               conditions), extra (min / max / options)]
 */
final class EventRegistry
{
    public const INTEGER = 'integer';
    public const DECIMAL = 'decimal';
    public const BOOLEAN = 'boolean';
    public const ENUM = 'enum';
    public const IDENTIFIER = 'identifier';
    public const STRING = 'string';

    /** The event a new rule starts on in the Rule Builder. */
    public const DEFAULT_RULE_EVENT = 'course.completed';
    /** Emitted by ChallengeEngine when a learner completes a challenge (Phase 5A). */
    public const CHALLENGE_COMPLETED = 'challenge.completed';
    /** Emitted by PollResponseService when a learner's response is stored (Phase 5B). */
    public const POLL_COMPLETED = 'poll.completed';
    /** Emitted by QuizAttemptService for every scored attempt, and for a passing one (Phase 5C). */
    public const QUIZ_COMPLETED = 'quiz.completed';
    public const QUIZ_PASSED = 'quiz.passed';

    /** Condition operators allowed per field type (only what the Rule Builder offers). */
    public const OPERATORS = [
        self::INTEGER => ['equals', 'not_equals', 'gt', 'gte', 'lt', 'lte'],
        self::DECIMAL => ['equals', 'not_equals', 'gt', 'gte', 'lt', 'lte'],
        self::BOOLEAN => ['equals'],
        self::ENUM => ['equals', 'not_equals'],
        self::IDENTIFIER => ['equals', 'not_equals'],
        self::STRING => ['equals', 'not_equals'],
    ];

    public const OPERATOR_LABELS = [
        'equals' => ['label' => 'equals', 'phrase' => 'is'],
        'not_equals' => ['label' => 'does not equal', 'phrase' => 'is not'],
        'gt' => ['label' => 'greater than', 'phrase' => 'is greater than'],
        'gte' => ['label' => 'greater than or equal', 'phrase' => 'is at least'],
        'lt' => ['label' => 'less than', 'phrase' => 'is less than'],
        'lte' => ['label' => 'less than or equal', 'phrase' => 'is at most'],
    ];

    /** Tangerine365 learning object types (learning_organization.objectType). */
    private const LO_TYPES = ['scormorg' => 'SCORM package', 'tincan' => 'xAPI / TinCan', 'test' => 'Test', 'poll' => 'Survey', 'item' => 'File', 'htmlpage' => 'HTML page', 'link' => 'Link', 'video' => 'Video', 'pdf' => 'PDF', 'faq' => 'FAQ', 'glossary' => 'Glossary'];

    private const POLL_TYPES = ['single_choice' => 'Single choice', 'multiple_choice' => 'Multiple answers', 'rating_scale' => 'Rating scale'];

    private const COURSE = ['course_id' => [self::IDENTIFIER, 'Course ID', true, true, []]];

    private const DEFINITIONS = [
        'user.login' => [
            'label' => 'User Login', 'icon' => 'log-in', 'category' => 'Login',
            'description' => 'Triggered when a learner signs in to the LMS.', 'phrase' => 'a learner signs in',
            'source' => ['login', null], 'occurrence' => 'required', 'trigger' => true,
            'occurrence_help' => 'The sign-in (Tangerine365 has no login id; the adapter uses core_user.lastenter, "login:<YmdHis>").',
            'emitter' => 'Tangerine365: core.user.logged_in (lib.authenticationmanager.php)',
            'fields' => [],
        ],
        'course.enrolled' => [
            'label' => 'Course Enrolled', 'icon' => 'user-plus', 'category' => 'Enrollment',
            'description' => 'Triggered when a learner is enrolled in a course.', 'phrase' => 'a learner is enrolled in a course',
            'source' => ['course', 'course_id'], 'occurrence' => 'optional', 'trigger' => true,
            'occurrence_help' => 'The enrolment date ("enrolled:<YmdHis>"): a re-enrolment after removal is a new occurrence.',
            'emitter' => 'Tangerine365: lms.course_user.created (lib.subscribe.php)',
            'fields' => self::COURSE,
        ],
        'course.completed' => [
            'label' => 'Course Completed', 'icon' => 'book-open', 'category' => 'Course',
            'description' => 'Triggered when a learner completes a course.', 'phrase' => 'a learner completes a course',
            'source' => ['course', 'course_id'], 'occurrence' => 'optional', 'trigger' => true,
            'occurrence_help' => 'The persisted completion date ("completed:<YmdHis>"; empty when Tangerine365 stored none).',
            'emitter' => 'Tangerine365: lms.course_user.updated setting status 2 = completed (lib.stats.php, lib.subscribe.php)',
            'fields' => self::COURSE,
        ],
        'lo.completed' => [
            'label' => 'Learning Object Completed', 'icon' => 'file-check', 'category' => 'Course',
            'description' => 'Triggered when a learner completes a learning object inside a course.', 'phrase' => 'a learner completes a learning object',
            'source' => ['lo', 'lo_id'], 'occurrence' => 'optional', 'trigger' => true,
            'occurrence_help' => 'The LO tracking row ("track:<idTrack>"), one per learner and learning object.',
            'emitter' => 'Tangerine365: lms.lo_user.updated with a completed / passed status (class.module/track.object.php)',
            'fields' => [
                'lo_id' => [self::IDENTIFIER, 'Learning object ID', true, true, []],
                'course_id' => [self::IDENTIFIER, 'Course ID', true, true, []],
                'lo_type' => [self::ENUM, 'Object type', false, true, ['options' => self::LO_TYPES]],
            ],
        ],
        'test.completed' => [
            'label' => 'Test Completed', 'icon' => 'clipboard-check', 'category' => 'Test / Quiz',
            'description' => 'Triggered when a learner finishes a course test, whether they pass or not.', 'phrase' => 'a learner completes a test',
            'source' => ['test', 'test_id'], 'occurrence' => 'required', 'trigger' => true,
            'occurrence_help' => 'The test attempt ("track:<idTrack>:attempt:<n>").',
            'emitter' => 'Tangerine365: lms.test.complete (modules/test/do.test.php)',
            'fields' => [
                'test_id' => [self::IDENTIFIER, 'Test ID', true, true, []],
                'course_id' => [self::IDENTIFIER, 'Course ID', false, true, []],
                'score' => [self::DECIMAL, 'Score (%)', false, true, ['min' => 0, 'max' => 100, 'unit' => '%']],
                'attempt' => [self::INTEGER, 'Attempt number', false, true, ['min' => 1]],
            ],
        ],
        'test.passed' => [
            'label' => 'Test Passed', 'icon' => 'badge-check', 'category' => 'Test / Quiz',
            'description' => 'Triggered when a learner passes a course test.', 'phrase' => 'a learner passes a test',
            'source' => ['test', 'test_id'], 'occurrence' => 'required', 'trigger' => true,
            'occurrence_help' => 'The test attempt ("track:<idTrack>:attempt:<n>").',
            'emitter' => 'Tangerine365: lms.test.complete when the saved attempt passed (score_status passed, or valid with score >= the pass mark)',
            'fields' => [
                'test_id' => [self::IDENTIFIER, 'Test ID', true, true, []],
                'course_id' => [self::IDENTIFIER, 'Course ID', false, true, []],
                'score' => [self::DECIMAL, 'Score (%)', false, true, ['min' => 0, 'max' => 100, 'unit' => '%']],
                'attempt' => [self::INTEGER, 'Attempt number', false, true, ['min' => 1]],
            ],
        ],
        'certificate.earned' => [
            'label' => 'Certificate Earned', 'icon' => 'award', 'category' => 'Certificate',
            'description' => 'Triggered when a learner is issued a certificate.', 'phrase' => 'a learner earns a certificate',
            'source' => ['certificate', 'certificate_id'], 'occurrence' => 'optional', 'trigger' => true,
            'occurrence_help' => 'The course ("course:<id>") or course path association ("association:<id>") it was issued for.',
            'emitter' => 'Tangerine365: lms.certificate_user.assigned (lib.certificate.php)',
            'fields' => [
                'certificate_id' => [self::IDENTIFIER, 'Certificate ID', true, true, []],
                'course_id' => [self::IDENTIFIER, 'Course ID', false, true, []],
            ],
        ],
        'competency.earned' => [
            'label' => 'Competency Earned', 'icon' => 'graduation-cap', 'category' => 'Other',
            'description' => 'Triggered when a competency is assigned to a learner.', 'phrase' => 'a learner earns a competency',
            'source' => ['competency', 'competency_id'], 'occurrence' => 'none', 'trigger' => true,
            'emitter' => 'Tangerine365: core.competence_user.assigned (CompetencesAdm.php; one call lists several users)',
            'fields' => ['competency_id' => [self::IDENTIFIER, 'Competency ID', true, true, []]],
        ],
        'poll.completed' => [
            'label' => 'Poll Completed', 'icon' => 'vote', 'category' => 'Other',
            'description' => 'Triggered when a learner answers a Gamification poll.', 'phrase' => 'a learner answers a poll',
            'source' => ['poll', 'poll_id'], 'occurrence' => 'required', 'trigger' => true,
            'occurrence_help' => 'The stored response ("response:<id>"): one per learner and poll.',
            'emitter' => 'Plugin: PollResponseService, in the transaction that stores the response (Phase 5B)',
            'fields' => [
                'poll_id' => [self::IDENTIFIER, 'Poll ID', true, true, []],
                'poll_type' => [self::ENUM, 'Poll type', true, true, ['options' => self::POLL_TYPES]],
            ],
        ],
        'quiz.completed' => [
            'label' => 'Quiz Completed', 'icon' => 'list-checks', 'category' => 'Test / Quiz',
            'description' => 'Triggered when a learner finishes a Gamification quiz attempt.', 'phrase' => 'a learner completes a quiz',
            'source' => ['quiz', 'quiz_id'], 'occurrence' => 'required', 'trigger' => true,
            'occurrence_help' => 'The stored attempt ("attempt:<id>"): one per scored attempt.',
            'emitter' => 'Plugin: QuizAttemptService, in the transaction that stores the scored attempt (Phase 5C)',
            'fields' => [
                'quiz_id' => [self::IDENTIFIER, 'Quiz ID', true, true, []],
                'score' => [self::DECIMAL, 'Score (%)', true, true, ['min' => 0, 'max' => 100, 'unit' => '%']],
                'attempt' => [self::INTEGER, 'Attempt number', true, true, ['min' => 1]],
                'perfect' => [self::BOOLEAN, 'Perfect score', true, true, []],
                'passed' => [self::BOOLEAN, 'Passed', true, true, []],
            ],
        ],
        'quiz.passed' => [
            'label' => 'Quiz Passed', 'icon' => 'target', 'category' => 'Test / Quiz',
            'description' => 'Triggered when a learner passes a Gamification quiz.', 'phrase' => 'a learner passes a quiz',
            'source' => ['quiz', 'quiz_id'], 'occurrence' => 'required', 'trigger' => true,
            'occurrence_help' => 'The stored passing attempt ("attempt:<id>"), the same occurrence as its quiz.completed.',
            'emitter' => 'Plugin: QuizAttemptService, with quiz.completed, when the server score reaches the pass score (Phase 5C)',
            'fields' => [
                'quiz_id' => [self::IDENTIFIER, 'Quiz ID', true, true, []],
                'score' => [self::DECIMAL, 'Score (%)', true, true, ['min' => 0, 'max' => 100, 'unit' => '%']],
                'attempt' => [self::INTEGER, 'Attempt number', true, true, ['min' => 1]],
                'perfect' => [self::BOOLEAN, 'Perfect score', true, true, []],
            ],
        ],
        'challenge.completed' => [
            'label' => 'Challenge Completed', 'icon' => 'flag', 'category' => 'Other',
            'description' => 'Triggered when a learner completes a challenge.', 'phrase' => 'a learner completes a challenge',
            'source' => ['challenge', 'challenge_id'], 'occurrence' => 'none', 'trigger' => true,
            'emitter' => 'Plugin: ChallengeEngine, once per learner and challenge when the challenge is completed (Phase 5A)',
            'fields' => ['challenge_id' => [self::IDENTIFIER, 'Challenge ID', true, true, []]],
        ],
        'manual.adjustment' => [
            'label' => 'Manual Adjustment', 'icon' => 'hand', 'category' => 'Other',
            'description' => 'An administrator\'s manual XP adjustment (RewardEngine manual requests, not a rule trigger).', 'phrase' => 'an administrator adjusts XP',
            'source' => ['manual', null], 'occurrence' => 'none', 'trigger' => false,
            'emitter' => 'Plugin: RewardEngine manual award / deduction (never a normalized event)',
            'fields' => [],
        ],
    ];

    public static function has(string $name): bool
    {
        return isset(self::DEFINITIONS[$name]);
    }

    /** @return string[] every normalized event name */
    public static function names(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    /** @return string[] events a rule may trigger on */
    public static function triggerNames(): array
    {
        return array_keys(array_filter(self::DEFINITIONS, static fn($d) => $d['trigger']));
    }

    public static function isTrigger(string $name): bool
    {
        return (self::DEFINITIONS[$name]['trigger'] ?? false) === true;
    }

    /** @throws \InvalidArgumentException for an unknown event */
    public static function definition(string $name): array
    {
        if (!isset(self::DEFINITIONS[$name])) {
            throw new \InvalidArgumentException('Unknown event "' . $name . '".');
        }
        return self::DEFINITIONS[$name];
    }

    /**
     * Field definitions of an event, normalised:
     * name => ['type', 'label', 'required', 'condition', 'min'?, 'max'?, 'unit'?, 'options'?]
     */
    public static function fields(string $name): array
    {
        $out = [];
        foreach (self::definition($name)['fields'] as $key => [$type, $label, $required, $condition, $extra]) {
            $out[$key] = ['type' => $type, 'label' => $label, 'required' => $required, 'condition' => $condition] + $extra;
        }
        return $out;
    }

    /** Fields a rule condition may test for this event. */
    public static function conditionFields(string $name): array
    {
        return array_filter(self::fields($name), static fn($f) => $f['condition']);
    }

    /** @return array{0: string, 1: ?string} source type and the field holding its id */
    public static function source(string $name): array
    {
        return self::definition($name)['source'];
    }

    public static function occurrencePolicy(string $name): string
    {
        return self::definition($name)['occurrence'];
    }

    /**
     * The Rule Builder's definition data: events (with their condition
     * fields and valid operators per field) and operator labels - built
     * from this registry only.
     */
    public static function builderEvents(): array
    {
        $events = [];
        foreach (self::triggerNames() as $name) {
            $d = self::DEFINITIONS[$name];
            $fields = [];
            foreach (self::conditionFields($name) as $key => $f) {
                $fields[] = [
                    'key' => $key, 'label' => $f['label'], 'type' => $f['type'], 'operators' => self::OPERATORS[$f['type']],
                    'min' => $f['min'] ?? null, 'max' => $f['max'] ?? null, 'unit' => $f['unit'] ?? null,
                    'options' => isset($f['options']) ? array_map(static fn($v, $l) => ['value' => $v, 'label' => $l], array_keys($f['options']), $f['options']) : null,
                ];
            }
            $events[] = ['code' => $name, 'label' => $d['label'], 'icon' => $d['icon'], 'description' => $d['description'], 'phrase' => $d['phrase'], 'fields' => $fields];
        }
        return $events;
    }

    /** Documentation rows: event => Tangerine365 / plugin emitter (for the plan and admins). */
    public static function emitters(): array
    {
        return array_map(static fn($d) => $d['emitter'], self::DEFINITIONS);
    }
}
