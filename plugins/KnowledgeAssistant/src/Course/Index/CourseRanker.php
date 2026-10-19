<?php

namespace Plugin\KnowledgeAssistant\Course\Index;

/** Scores course pieces against a question by keywords. Pure functions, no database. */
final class CourseRanker
{
    /** a piece scoring below this does not answer the question (about two matching words) */
    public const MIN_SCORE = 5.0;

    private const STOP = ['a', 'an', 'and', 'are', 'about', 'can', 'do', 'does', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'me', 'my', 'of', 'on', 'the', 'this', 'that', 'to', 'what', 'where', 'when', 'why', 'with', 'course', 'lesson', 'explain', 'tell'];

    /** @return string[] */
    public static function terms(string $question): array
    {
        $parts = preg_split('/[^\pL\pN+#.-]+/u', mb_strtolower($question), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_filter($parts, static function (string $t): bool {
            return mb_strlen($t) > 2 && !in_array($t, self::STOP, true);
        }))), 0, 12);
    }

    public static function keywordScore(array $terms, string $title, string $content): float
    {
        $title = mb_strtolower($title);
        $content = mb_strtolower($content);
        $score = 0.0;
        foreach ($terms as $term) {
            if (mb_strpos($title, $term) !== false) {
                $score += 4;
            }
            $hits = mb_substr_count($content, $term);
            if ($hits > 0) {
                $score += 2 + min(2, $hits - 1);
            }
        }

        return $score;
    }

    /**
     * @param array $scored rows with score
     *
     * @return array the best rows first, only those that reach MIN_SCORE, at most $limit
     */
    public static function best(array $scored, int $limit): array
    {
        $scored = array_values(array_filter($scored, static function (array $row): bool {
            return (float)$row['score'] >= self::MIN_SCORE;
        }));
        usort($scored, static function (array $a, array $b): int {
            return (float)$b['score'] <=> (float)$a['score'];
        });

        return array_slice($scored, 0, max(1, $limit));
    }
}
