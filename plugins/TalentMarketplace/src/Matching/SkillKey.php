<?php

namespace Plugin\TalentMarketplace\Matching;

/** The name an employee typed for a skill, made comparable: "  Power  BI " and "power bi" are the same skill. */
final class SkillKey
{
    public const MAX = 150;

    /** the skill levels of the CV import, as a share of "fully meets": novice 20% ... expert 100% */
    public const LEVELS = ['novice' => 0.2, 'beginner' => 0.4, 'intermediate' => 0.6, 'advanced' => 0.8, 'expert' => 1.0];

    public static function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name), 'UTF-8');
        $name = preg_replace('/[^\p{L}\p{N}\s+#.\/&-]+/u', ' ', $name);
        $name = trim((string)preg_replace('/\s+/u', ' ', (string)$name));

        return mb_substr($name, 0, self::MAX, 'UTF-8');
    }

    /** 0 to 1; an unknown level counts as intermediate, as the CV import does */
    public static function levelFraction(string $level): float
    {
        return self::LEVELS[mb_strtolower(trim($level), 'UTF-8')] ?? self::LEVELS['intermediate'];
    }
}
