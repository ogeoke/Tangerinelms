<?php

namespace Plugin\Gamification\Services;

/**
 * Page URLs of the protected reward image routes (never a storage path).
 * ?v= is the image's content hash, so a replaced image is fetched fresh while
 * an unchanged one is cached privately by the browser.
 */
final class RewardImageRoute
{
    public static function reward(string $area, int $rewardId, ?string $hash, bool $hasImage = true): ?string
    {
        return $hasImage ? self::url($area, 'reward=' . $rewardId, $hash) : null;
    }

    /** The snapshot image of the caller's own redemption. */
    public static function redemption(string $area, int $id, ?string $hash, bool $hasImage = true): ?string
    {
        return $hasImage ? self::url($area, 'redemption=' . $id, $hash) : null;
    }

    public static function award(string $area, int $id, ?string $hash, bool $hasImage = true): ?string
    {
        return $hasImage ? self::url($area, 'award=' . $id, $hash) : null;
    }

    private static function url(string $area, string $subject, ?string $hash): string
    {
        return 'index.php?r=' . ($area === 'adm' ? 'adm' : 'lms') . '/gamification/rewardimage&' . $subject . ($hash !== null && preg_match('/^[0-9a-f]{16}$/', $hash) ? '&v=' . $hash : '');
    }
}
