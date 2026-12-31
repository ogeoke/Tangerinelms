<?php

namespace Plugin\KnowledgeAssistant\Learner;

/**
 * Tells whether a question is about the learner's own learning ("what is due this week?", "how far am I in
 * my courses?") and about what. Pure and rule based, so it is predictable and free: the AI is only used to word
 * the answer, never to decide whether to look at the learner's data.
 *
 * Questions about how things work or what the rules are ("how do I get a certificate?", "what is the
 * certificate policy?") stay with the Knowledge Repository.
 */
final class LearnerQuestionMatcher
{
    public const OVERDUE = 'overdue';
    public const DUE = 'due';
    public const PROGRESS = 'progress';
    public const COURSES = 'courses';
    public const CERTIFICATES = 'certificates';
    public const NEXT = 'next';
    public const COMPLETED = 'completed';
    public const OPEN = 'open';
    public const SCORES = 'scores';

    /** @var array topic => patterns, first match wins; the order matters */
    private const PATTERNS = [
        self::OVERDUE => [
            '/\b(am i|are my|is my|do i have|have i got|what|which|show|list|any)\b.*\b(overdue|late|behind|past due|missed)\b/u',
            '/\b(overdue|past due)\b.*\b(my|i)\b/u',
        ],
        self::DUE => [
            '/\b(what|which|show|list|any|do i have|have i got|when)\b.*\b(due|deadlines?|expir\w*|upcoming|closing|end dates?)\b/u',
            '/\b(due|deadlines?)\b.*\b(this|next|today|tomorrow|soon|week|month)\b/u',
            '/^when (is|are|does|do) my\b.*\b(due|end|expire|finish)\b/u',
            '/\bwhat do i (need|have) to (finish|complete|do)\b/u',
        ],
        self::OPEN => [
            '/\b(courses?|trainings?|classes|modules)\b.*\b(not (yet )?(been )?(completed|complete|finished|done|started)|haven\'t (completed|finished|done|started)|incomplete|uncompleted|unfinished|outstanding|pending|remaining|left|yet to|still)\b/u',
            '/\b(incomplete|uncompleted|unfinished|outstanding|pending|remaining)\b.*\b(courses?|trainings?|classes|modules)\b/u',
            '/\bwhat (have i|do i) (not (completed|finished|done)|still (need|have) to (do|finish|complete))\b/u',
        ],
        self::SCORES => [
            '/\bmy (test |quiz |exam )?(scores?|marks|grades?|results?)\b/u',
            '/\b(what|which|how much) did i (score|get)\b/u',
            '/\bdid i pass\b/u',
        ],
        self::CERTIFICATES => [
            '/\b(what|which|show|list|how many|do i have|have i (earned|got|received)|any)\b.*\b(my )?(certificates?|certifications?)\b/u',
            '/\bmy (certificates?|certifications?)\b/u',
            '/^when (does|do|will) my (certificate|certification)\b/u',
        ],
        self::COMPLETED => [
            '/\b(what|which|how many|list|show)\b.*\bcourses?\b.*\b(have|did) i (completed?|finished?|passed|done)\b/u',
            '/\b(what|which|show|list|how many)\b.*\bi (have )?(completed|finished|passed)\b/u',
            '/\bmy (completed|finished) (courses|training)\b/u',
        ],
        self::NEXT => [
            '/\bwhat (should|can|do|shall) i (do|study|take|start|work on|learn|continue|begin|focus on)( next| first| now| today)?\b/u',
            '/\bwhat(\'s| is) next( for me)?\b/u',
            '/^(continue|resume) (my )?(learning|course|training|studies|where i left off)\b/u',
            '/\bwhere (did i (stop|leave off|get to)|should i (start|begin))\b/u',
            '/\bwhat (course|training) should i (do|take|start|continue)\b/u',
        ],
        self::PROGRESS => [
            '/\bhow (far|am i doing|am i getting on|is my (progress|learning|training))\b/u',
            '/\b(what|show|tell me|check)\b.*\bmy (progress|status|results?)\b/u',
            '/\bmy (progress|learning status|training status)\b/u',
            '/\b(am i|how much have i) (on track|done|completed)\b/u',
            '/\bwhere am i (in|with|on)\b/u',
        ],
        self::COURSES => [
            '/\b(what|which|show|list|how many)\b.*\bmy (current |active |open |assigned |enrolled )?(courses|training|trainings|learning|enrolments?|enrollments?|classes)\b/u',
            '/\bwhat (courses?|training|classes) (am i|do i have|are assigned|have i been)\b/u',
            '/\bwhat am i (enrolled|taking|studying|learning|registered)\b/u',
            '/\b(am i|have i been) (enrolled|assigned|registered)\b/u',
        ],
    ];

    /** words that mean the question is about rules or how to do something, not about the learner's own data */
    private const KNOWLEDGE_WORDS = '/\b(policy|policies|rules?|process|procedure|requirements?|eligib\w*|allowed|how long (does|do|is)|cost|price|fee|reset|password|login|log in|account|profile|upload|download|install|contact|support|help desk|helpdesk)\b/u';

    /**
     * @return string|null one of the topic constants, or null when the question is not about the learner's own learning
     */
    public static function match(string $question): ?string
    {
        $text = self::normalize($question);
        if ($text === '') {
            return null;
        }
        // "what is due this week?" and "which courses are overdue?" have no "my" but can only mean the learner's own
        $plainDue = (bool)preg_match('/^((what|what\'s|whats) (is |are )?|which (courses?|training|trainings|classes) (is |are )?|(any|anything) (courses? |training )?(is |are )?)(due|overdue)(\s+(this|next|today|tomorrow|soon|now|for me|in|within|by|on|right now|at the moment)\b.*)?$/u', $text);
        if (!$plainDue && !preg_match('/\b(my|i|me|i\'m|i\'ve|am i|do i|have i)\b/u', $text)) {
            return null;
        }
        // "how do I ...", "how can I ...", "where can I find ...": instructions and navigation
        if (preg_match('/^(how (do|can|should|would|to) (i|we)|how to|can i|could i|may i|where (can|do|could) i (find|see|get|access)|why|is it possible)\b/u', $text)) {
            return null;
        }
        if (preg_match(self::KNOWLEDGE_WORDS, $text)) {
            return null;
        }
        foreach (self::PATTERNS as $topic => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $text)) {
                    return $topic;
                }
            }
        }

        return null;
    }

    public static function normalize(string $question): string
    {
        $text = mb_strtolower(trim($question), 'UTF-8');
        $text = str_replace(["\u{2019}", "\u{2018}", '`'], "'", $text);
        $text = (string)preg_replace('/[^\pL\pN%\'\s]+/u', ' ', $text);

        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}
