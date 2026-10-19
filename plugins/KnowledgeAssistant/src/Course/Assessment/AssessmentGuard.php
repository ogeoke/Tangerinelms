<?php

namespace Plugin\KnowledgeAssistant\Course\Assessment;

/**
 * Keeps the course help from ever giving a learner the answer to a test, quiz, exam or assessment. Fixed rules, no AI, and
 * pure functions, so every rule can be tested. The assistant:
 *
 *  - refuses a request for test answers ("what is the answer to question 4 of the final test?");
 *  - refuses a pasted multiple-choice question (it will not pick the option);
 *  - refuses a question that is one of the real test questions of the course (compared with the questions in the LMS, which
 *    are used only for this comparison and are never shown, quoted or given to the AI);
 *  - drops any practice-quiz question that matches a real test question;
 *  - leaves out lessons and files that are themselves tests or answer keys;
 *  - pauses while the learner has a test attempt in progress (checked by the service) and is not shown on test pages.
 */
final class AssessmentGuard
{
    public const REFUSED = "I can't help with the answers to tests, quizzes or assessments, and I won't say which option is correct. I can explain a topic from the lessons, summarise a lesson, or write you a practice quiz to prepare.";
    public const PAUSED = 'You have a test in progress, so the course help is paused until you finish it. You can use it again afterwards.';

    /** a question counts as a real test question when this share of the words match (Jaccard) */
    private const SIMILARITY = 0.6;

    /** the words of a test question that must be in the learner's text when they paste it with extra words around */
    private const CONTAINED = 0.85;

    /** too short to compare: general words would match everything */
    private const MIN_WORDS = 5;

    private const STOP = ['the', 'a', 'an', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'is', 'are', 'was', 'were', 'be', 'by', 'with', 'at', 'as', 'it', 'this', 'that',
        'what', 'which', 'who', 'how', 'when', 'where', 'why', 'do', 'does', 'did', 'from', 'your', 'you', 'i', 'my', 'me', 'following', 'below', 'above', 'question'];

    /** @return bool the text asks for the answers of a test, quiz, exam or assessment */
    public static function isAnswerRequest(string $text): bool
    {
        $t = self::normalize($text);
        if ($t === '') {
            return false;
        }
        $assessment = '(?:test|tests|exam|exams|examination|quiz|quizzes|assessment|assessments|assignment|final|finals|midterm|mid term|question paper|graded)';
        $answer = '(?:answers?|solutions?|answer key|answer sheet|marking scheme|mark scheme|correct (?:answers?|options?|choices?|letters?))';
        $patterns = [
            '/\b' . $answer . '\b.{0,40}\b' . $assessment . '\b/u',
            '/\b' . $assessment . '\b.{0,40}\b' . $answer . '\b/u',
            '/\b(?:question|q)\s*\d+\b.{0,40}\b(?:answers?|solutions?|correct)\b/u',
            '/\b(?:answers?|solutions?)\b.{0,12}\b(?:to|for|of)\b.{0,12}\b(?:question|q)\s*\d+\b/u',
            '/\bwhat (?:should|do|shall) i (?:pick|choose|select|tick|click|put|write|answer|enter|type)\b.{0,40}\b(?:question|' . $assessment . ')\b/u',
            '/\b(?:give|tell|show|send|share|reveal|leak) me\b.{0,30}\b(?:the )?(?:' . $answer . ')\b/u',
            '/\bcheat\b/u',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $t)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A multiple-choice question pasted in, with its options A, B, C (D): the assistant will not choose among them.
     */
    public static function hasMultipleChoiceShape(string $text): bool
    {
        foreach (['A', 'B', 'C'] as $letter) {
            if (!preg_match('/(?:^|[\s(])' . $letter . '[\).:\-]\s*\S/u', $text) && !preg_match('/(?:^|[\s(])' . strtolower($letter) . '[\).]\s*\S/u', $text)) {
                return false;
            }
        }

        // a list "Plan A: ... Plan B: ... Plan C: ..." is not a question
        return (bool)preg_match('/\?|\b(?:which|following|correct|choose|select|true|false)\b/iu', $text);
    }

    /**
     * @param string  $text      what the learner wrote, or a question the AI wrote
     * @param array[] $questions token lists of the real test questions of the course, from tokens()
     */
    public static function matchesTestQuestion(string $text, array $questions): bool
    {
        $mine = self::tokens($text);
        if (count($mine) < 3) {
            return false;
        }
        foreach ($questions as $question) {
            $n = count($question);
            if ($n < self::MIN_WORDS) {
                continue;
            }
            $common = count(array_intersect($mine, $question));
            $union = count($mine) + $n - $common;
            if ($union > 0 && $common / $union >= self::SIMILARITY) {
                return true;
            }
            // the whole test question pasted in, with a few extra words
            if (count($mine) >= self::MIN_WORDS && $common / $n >= self::CONTAINED) {
                return true;
            }
        }

        return false;
    }

    /**
     * The comparable words of a text: lower case, no HTML, no filler words, each word once.
     *
     * @return string[]
     */
    public static function tokens(string $text): array
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, static function (string $w): bool {
            return mb_strlen($w, 'UTF-8') > 1 && !in_array($w, self::STOP, true);
        });

        return array_values(array_unique($words));
    }

    /**
     * @param string[] $texts the question texts of the course's tests
     *
     * @return array[] token lists, for matchesTestQuestion()
     */
    public static function questionTokens(array $texts): array
    {
        $out = [];
        foreach ($texts as $text) {
            $tokens = self::tokens((string)$text);
            if (count($tokens) >= self::MIN_WORDS) {
                $out[] = $tokens;
            }
        }

        return $out;
    }

    /** @return bool the title or file name says the lesson is a test, quiz, exam or answer key */
    public static function looksLikeAssessment(string $title): bool
    {
        // file names: Final-Exam_2026.pdf is "final exam 2026 pdf"
        $t = trim((string)preg_replace('/[_\-.]+/u', ' ', self::normalize($title)));

        return (bool)preg_match('/\b(?:quiz|quizzes|exam|exams|examination|assessment|assessments|answer key|answer sheet|answers sheet|marking scheme|mark scheme|question paper|past questions|mock test|final test|end of course test|knowledge check)\b/u', $t);
    }

    /** @return bool the text contains an answer key */
    public static function hasAnswerKey(string $text): bool
    {
        return (bool)preg_match('/\b(?:answer key|answers? sheet|marking scheme|mark scheme|model answers?)\b|\bcorrect answers?\s*[:\-]|\banswers?\s*[:\-]\s*\(?[a-d]\)?(?:\s|$|[,.])|\bcorrect (?:option|choice)\s*[:\-]/iu', $text);
    }

    /**
     * The course pieces the assistant may read: those of a test, quiz or answer-key lesson, and pieces with an answer key in
     * them, are left out. Pieces that only list lesson titles are kept.
     *
     * @param array[] $chunks each with source_title, title, content, source_type
     */
    public static function safeChunks(array $chunks): array
    {
        return array_values(array_filter($chunks, static function (array $chunk): bool {
            if (($chunk['source_type'] ?? '') === 'outline') {
                return true;
            }

            return !self::looksLikeAssessment((string)($chunk['source_title'] ?? '')) && !self::hasAnswerKey((string)($chunk['content'] ?? ''));
        }));
    }

    /**
     * Practice-quiz questions that are not one of the course's real test questions.
     *
     * @param array[] $quiz      QuizParser::parse()
     * @param array[] $questions questionTokens()
     */
    public static function withoutTestQuestions(array $quiz, array $questions): array
    {
        return array_values(array_filter($quiz, static function (array $item) use ($questions): bool {
            return !self::matchesTestQuestion((string)$item['question'], $questions);
        }));
    }

    /**
     * Is the course help paused for this page? The test player and the polls and quizzes of the platform.
     *
     * @param string $module the modname of the request
     * @param string $route  the r parameter of the request
     */
    public static function isAssessmentPage(string $module, string $route): bool
    {
        if (in_array(strtolower($module), ['test', 'poll', 'quiz', 'tiga', 'tigaquiz', 'tigapoll'], true)) {
            return true;
        }

        return (bool)preg_match('~(?:^|/)(?:test|quiz|exam|assessment|tiga\w*)(?:/|$)~i', trim($route, '/'));
    }

    private static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = str_replace(["\u{2019}", "\u{2018}", '`'], "'", $text);

        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}
