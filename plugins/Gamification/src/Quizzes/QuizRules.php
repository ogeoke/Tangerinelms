<?php

namespace Plugin\Gamification\Quizzes;

/**
 * The limits of the approved Quiz Builder (Phase 5C), shared by server-side
 * validation and the builder's data-* attributes. One question type exists:
 * single choice ("single", the schema's default) - 2 to 4 options, exactly
 * one of them correct. Every question is worth one point (the builder sets
 * no weights; quiz_questions.points stays 1), so the maximum score is the
 * number of questions.
 */
final class QuizRules
{
    public const TYPE_SINGLE = 'single';

    public const TITLE_MAX = 255;
    public const DESCRIPTION_MAX = 500;
    public const QUESTIONS_MIN = 2;
    public const QUESTIONS_MAX = 10;
    public const PROMPT_MAX = 255;
    public const OPTIONS_MIN = 2;
    public const OPTIONS_MAX = 4;
    public const OPTION_MAX = 120;
    public const PASS_MIN = 1;
    public const PASS_MAX = 100;
    public const ATTEMPTS_MAX = 100;
    public const TIME_MAX_MINUTES = 180;
    public const POINTS = 1;
}
