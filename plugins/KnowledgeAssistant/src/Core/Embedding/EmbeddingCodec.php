<?php

namespace Plugin\KnowledgeAssistant\Core\Embedding;

/**
 * Stores an embedding (a list of numbers that stands for the meaning of a text) as a short text, and compares two of them.
 * A vector is kept as base64 of 32-bit floats: 256 numbers take about 1.4 KB, against about 5 KB as JSON, and read back
 * much faster. Pure functions, no database.
 */
final class EmbeddingCodec
{
    /**
     * @param float[] $vector
     */
    public static function pack(array $vector): string
    {
        return base64_encode(pack('g*', ...array_map('floatval', array_values($vector))));
    }

    /**
     * @return float[] empty when the text is not a stored vector
     */
    public static function unpack(string $data): array
    {
        $binary = base64_decode($data, true);
        if ($binary === false || $binary === '' || strlen($binary) % 4 !== 0) {
            return [];
        }

        return array_values(unpack('g*', $binary));
    }

    /**
     * Cosine similarity: 1 = same meaning, about 0 = unrelated. 0 for vectors that cannot be compared.
     *
     * @param float[] $a
     * @param float[] $b
     */
    public static function cosine(array $a, array $b): float
    {
        $n = count($a);
        if ($n === 0 || $n !== count($b)) {
            return 0.0;
        }
        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;
        for ($i = 0; $i < $n; ++$i) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }
        if ($na <= 0.0 || $nb <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($na) * sqrt($nb));
    }
}
