<?php

namespace Plugin\Gamification\Catalog;

/**
 * Controlled badge vocabularies: the Badge Catalog filters, the badge editor
 * and server-side validation all use these lists.
 */
final class BadgeOptions
{
    public const CATEGORIES = ['Onboarding', 'Learning', 'Engagement', 'Consistency', 'Special'];

    public const RARITIES = ['Common', 'Uncommon', 'Rare', 'Epic', 'Legendary'];

    /** Icon tile colour per rarity (the editor has no colour picker). */
    public const RARITY_TONES = ['Common' => 'slate', 'Uncommon' => 'green', 'Rare' => 'blue', 'Epic' => 'purple', 'Legendary' => 'yellow'];

    public static function tone(?string $rarity): string
    {
        return self::RARITY_TONES[$rarity] ?? 'blue';
    }

    public static function rarityRank(?string $rarity): int
    {
        $rank = array_search($rarity, self::RARITIES, true);
        return $rank === false ? 0 : $rank;
    }
}
