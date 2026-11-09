<?php

namespace Plugin\KnowledgeAssistant\Course\Intent;

/** What a learner wants from the course help: fixed rules, no AI. Pure functions. */
final class CourseIntent
{
    public const ASK = 'ask';
    public const SUMMARY = 'summary';
    public const QUIZ = 'quiz';

    public static function classify(string $question): string
    {
        $q = mb_strtolower(trim($question));
        if (preg_match('/\b(quiz|test me|mcqs?|multiple[- ]choice|practi[sc]e (questions?|test|exam)|questions? (to|for) practi[sc]e|check my understanding)\b/u', $q)) {
            return self::QUIZ;
        }
        if (preg_match('/\b(summari[sz]e|summary|recap|overview|key (points|takeaways)|main (points|ideas)|tl;?dr)\b/u', $q)) {
            return self::SUMMARY;
        }

        return self::ASK;
    }

    /**
     * The id of the source whose title the learner named ("summarise the fire safety lesson"), or null.
     * The longest title found wins, so "Fire safety basics" beats "Fire".
     *
     * @param array $titles id => title
     */
    public static function namedSource(string $question, array $titles): ?int
    {
        $q = mb_strtolower($question);
        $best = null;
        $bestLength = 0;
        foreach ($titles as $id => $title) {
            $t = mb_strtolower(trim((string)$title));
            if (mb_strlen($t) >= 4 && mb_strpos($q, $t) !== false && mb_strlen($t) > $bestLength) {
                $best = (int)$id;
                $bestLength = mb_strlen($t);
            }
        }

        return $best;
    }
}
