<?php

namespace Plugin\Gamification\Polls;

/**
 * The poll vocabulary (Phase 5B): the three types of the approved Poll
 * Builder and their limits. One question per poll (the builder edits one).
 *
 *   single_choice    exactly one of the poll's options
 *   multiple_choice  one or more distinct options; at most max_selections
 *                    when it is set (2 .. number of options), else any
 *                    number up to the number of options
 *   rating_scale     one whole number from 1 to 5 (the builder's fixed
 *                    1-5 star scale), with optional end labels; no options
 */
final class PollTypes
{
    public const SINGLE = 'single_choice';
    public const MULTIPLE = 'multiple_choice';
    public const RATING = 'rating_scale';

    /** code => admin / learner label, icon, tone, learner hint */
    public const TYPES = [
        self::SINGLE => ['label' => 'Single choice', 'icon' => 'circle-dot', 'tone' => 'blue', 'hint' => 'Select one option.'],
        self::MULTIPLE => ['label' => 'Multiple answers', 'icon' => 'list-checks', 'tone' => 'green', 'hint' => 'Select all that apply.'],
        self::RATING => ['label' => 'Rating scale', 'icon' => 'star', 'tone' => 'amber', 'hint' => 'Rate from 1 to 5.'],
    ];

    public const RATING_MIN = 1;
    public const RATING_MAX = 5;
    public const OPTIONS_MIN = 2;
    public const OPTIONS_MAX = 6;
    public const OPTION_MAX_LENGTH = 100;
    public const QUESTION_MAX = 255;
    public const DESCRIPTION_MAX = 500;
    public const LABEL_MAX = 40;

    public static function has(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function label(string $type): string
    {
        return self::TYPES[$type]['label'] ?? $type;
    }

    public static function isChoice(string $type): bool
    {
        return $type === self::SINGLE || $type === self::MULTIPLE;
    }

    /** The learner hint: "Select one option.", "Select up to 2.", "Rate from 1 to 5." */
    public static function hint(string $type, ?int $maxSelections): string
    {
        if ($type === self::MULTIPLE && $maxSelections) {
            return 'Select up to ' . $maxSelections . '.';
        }
        return self::TYPES[$type]['hint'] ?? '';
    }
}
