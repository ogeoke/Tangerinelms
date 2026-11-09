<?php

namespace Plugin\KnowledgeAssistant\Core\Embedding;

/**
 * Joins the keyword matches and the meaning matches into one ranked list.
 *
 * The keyword score is on the scale the confidence rules already use (about 26 and over = a strong match). The
 * similarity of a meaning match is turned into the same scale, so the same confidence rules, thresholds and "I could
 * not find it" wording keep working. A chunk found both ways adds the two scores, so agreement ranks first.
 */
final class HybridRanker
{
    /** the score of a perfect meaning match, a little above the "high" confidence threshold */
    public const MAX_SEMANTIC_SCORE = 30.0;

    /**
     * @param float $cosine  similarity of the question and the chunk
     * @param float $floor   similarity at and below which the chunk is not a match at all
     * @param float $ceiling similarity at and above which it is a full match
     */
    public static function semanticScore(float $cosine, float $floor, float $ceiling): float
    {
        if ($ceiling <= $floor) {
            return 0.0;
        }

        return round(max(0.0, min(1.0, ($cosine - $floor) / ($ceiling - $floor))) * self::MAX_SEMANTIC_SCORE, 2);
    }

    /**
     * @param array $keyword  rows with score (keyword matches)
     * @param array $semantic rows with score (meaning matches, already on the same scale)
     *
     * @return array the rows, best first, at most $limit; a row found both ways keeps the keyword row's fields and the summed score
     */
    public static function fuse(array $keyword, array $semantic, int $limit): array
    {
        $merged = [];
        foreach ($keyword as $row) {
            $merged[self::key($row)] = $row;
        }
        foreach ($semantic as $row) {
            $key = self::key($row);
            if (isset($merged[$key])) {
                $merged[$key]['score'] = (float)$merged[$key]['score'] + (float)$row['score'];
                $merged[$key]['cosine'] = $row['cosine'] ?? null;
                continue;
            }
            $merged[$key] = $row;
        }
        $rows = array_values($merged);
        usort($rows, static function (array $a, array $b): int {
            return (float)$b['score'] <=> (float)$a['score'];
        });

        return array_slice($rows, 0, max(1, $limit));
    }

    private static function key(array $row): string
    {
        return implode('|', [(int)($row['knowledge_item_id'] ?? 0), (int)($row['content_id'] ?? 0), (int)($row['faq_item_id'] ?? 0), (int)($row['attachment_id'] ?? 0), (string)($row['chunk_type'] ?? ''), (string)($row['title'] ?? '')]);
    }
}
