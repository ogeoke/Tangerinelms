<?php

namespace Plugin\KnowledgeAssistant\Core\Usage;

use Plugin\KnowledgeAssistant\Core\Support\Settings;

/**
 * An estimate of what tokens cost in money, from prices the platform's super administrator types in (per million tokens, for text, pictures and
 * embeddings, each different). It is an estimate: the provider's invoice decides. Nothing is shown until at least one price is set.
 */
final class CostEstimator
{
    public const KINDS = ['chat' => 'text', 'image' => 'pictures', 'embedding' => 'embeddings'];

    /** @return array [kind => price per million tokens] only for the prices that are set */
    public static function prices(): array
    {
        $out = [];
        foreach (array_keys(self::KINDS) as $kind) {
            $price = Settings::price($kind);
            if ($price !== null) {
                $out[$kind] = $price;
            }
        }

        return $out;
    }

    /**
     * @param array $tokensByKind [kind => tokens]
     * @param array $prices       [kind => price per million tokens]
     *
     * @return float|null the estimate of the kinds that have a price (the others count as nothing), or null when no price is set at all
     */
    public static function estimate(array $tokensByKind, array $prices): ?float
    {
        if (!$prices) {
            return null;
        }
        $total = 0.0;
        foreach ($tokensByKind as $kind => $tokens) {
            if (isset($prices[$kind])) {
                $total += (int)$tokens * $prices[$kind] / 1000000;
            }
        }

        return round($total, 4);
    }

    public static function format(?float $amount, string $currency): string
    {
        if ($amount === null) {
            return '';
        }

        return '≈ ' . $currency . number_format($amount, $amount < 1 && $amount > 0 ? 3 : 2, '.', ',');
    }
}
