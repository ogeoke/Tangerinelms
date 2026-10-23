<?php

namespace Plugin\CourseCreator\Draft;

/**
 * Checks the course description, learning objectives and outline the AI wrote. Pure functions, no database.
 */
final class OutlineParser
{
    public const MAX_DESCRIPTION = 1500;

    /**
     * @return array|null description (text), objectives (3 to 8 strings), outline (modules: title, points), or null when the text
     *                    has no usable description
     */
    public static function parse(string $text): ?array
    {
        $json = self::extractJson($text);
        $data = $json === null ? null : json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }
        $description = self::clean($data['description'] ?? '');
        if (mb_strlen($description) < 40) {
            return null;
        }
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            $description = rtrim(mb_substr($description, 0, self::MAX_DESCRIPTION), " ,;:") . '...';
        }
        $objectives = [];
        foreach (is_array($data['objectives'] ?? null) ? $data['objectives'] : [] as $objective) {
            $objective = self::clean(is_array($objective) ? '' : $objective);
            if ($objective !== '' && !in_array($objective, $objectives, true)) {
                $objectives[] = $objective;
            }
            if (count($objectives) >= 8) {
                break;
            }
        }
        $outline = [];
        foreach (is_array($data['outline'] ?? null) ? $data['outline'] : [] as $module) {
            if (!is_array($module)) {
                continue;
            }
            $title = self::clean($module['title'] ?? '');
            if ($title === '') {
                continue;
            }
            $points = [];
            foreach (is_array($module['points'] ?? null) ? $module['points'] : [] as $point) {
                $point = self::clean(is_array($point) ? '' : $point);
                if ($point !== '') {
                    $points[] = $point;
                }
                if (count($points) >= 8) {
                    break;
                }
            }
            $outline[] = ['title' => $title, 'points' => $points];
            if (count($outline) >= 12) {
                break;
            }
        }
        if (count($objectives) < 3) {
            return null;
        }

        return ['description' => $description, 'objectives' => $objectives, 'outline' => $outline];
    }

    /** The description as the HTML the course description field holds: escaped paragraphs, then the objectives as a list. */
    public static function descriptionHtml(array $draft, bool $withObjectives = true): string
    {
        $html = '';
        foreach (preg_split('/\n\s*\n/', (string)$draft['description']) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $html .= '<p>' . htmlspecialchars(trim($paragraph), ENT_QUOTES, 'UTF-8') . '</p>';
            }
        }
        if ($withObjectives && !empty($draft['objectives'])) {
            $html .= '<p>' . 'After this course you will be able to:' . '</p><ul>';
            foreach ($draft['objectives'] as $objective) {
                $html .= '<li>' . htmlspecialchars($objective, ENT_QUOTES, 'UTF-8') . '</li>';
            }
            $html .= '</ul>';
        }

        return $html;
    }

    private static function extractJson(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.*?)```/is', $text, $m)) {
            $text = trim($m[1]);
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        return $start !== false && $end !== false && $end > $start ? substr($text, $start, $end - $start + 1) : null;
    }

    private static function clean($value): string
    {
        return is_scalar($value) ? trim((string)preg_replace('/[ \t]+/', ' ', strip_tags((string)$value))) : '';
    }
}
