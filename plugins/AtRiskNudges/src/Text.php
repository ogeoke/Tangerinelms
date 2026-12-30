<?php

namespace Plugin\AtRiskNudges;

/** Every visible text goes through the AI features' Text, so it is translated in the LMS's Language management. */
final class Text
{
    public static function t(string $english, array $vars = []): string
    {
        // the fallback is for the rule tests, which run without the LMS
        return class_exists('Plugin\\KnowledgeAssistant\\Core\\Support\\Text')
            ? \Plugin\KnowledgeAssistant\Core\Support\Text::t($english, $vars, 'atrisknudges')
            : strtr($english, array_map('strval', $vars));
    }

    public static function h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
