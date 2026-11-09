<?php

namespace Plugin\CourseCreator\Draft;

/**
 * Turns a draft into a file the author can keep or import elsewhere. Pure functions, no database.
 */
final class DraftExporter
{
    /** CSV of questions: question, options A-D, correct letter, explanation. Cells that a spreadsheet would run as a formula are made safe. */
    public static function questionsCsv(array $questions): string
    {
        if (self::typed($questions)) {
            $out = "\xEF\xBB\xBF" . self::line(['Question', 'Kind', 'Option A', 'Option B', 'Option C', 'Option D', 'Option E', 'Option F', 'Correct', 'Explanation']);
            foreach (array_map([self::class, 'plain'], $questions) as $q) {
                $options = array_pad($q['type'] === 'match' ? array_map(static function ($a, $b) { return $a . ' = ' . $b; }, $q['options'], $q['matches'] ?? []) : $q['options'], 6, '');
                $out .= self::line(array_merge([$q['question'], $q['type']], $options, [implode(',', array_map(static function ($n) { return chr(65 + (int)$n); }, $q['correct'])), $q['explanation']]));
            }

            return $out;
        }
        $out = "\xEF\xBB\xBF" . self::line(['Question', 'Option A', 'Option B', 'Option C', 'Option D', 'Correct', 'Explanation']);
        foreach ($questions as $q) {
            $out .= self::line(array_merge([$q['question']], $q['options'], [chr(65 + (int)$q['answer']), $q['explanation'] ?? '']));
        }

        return $out;
    }

    /** Plain text of questions for reading or pasting; the correct option is marked with an asterisk. */
    public static function questionsText(array $questions): string
    {
        if (self::typed($questions)) {
            $out = '';
            foreach (array_map([self::class, 'plain'], $questions) as $i => $q) {
                $out .= ($i + 1) . '. ' . $q['question'] . '  [' . $q['type'] . "]\n";
                foreach ($q['options'] as $k => $option) {
                    $out .= $q['type'] === 'match'
                        ? '   ' . $option . ' = ' . ($q['matches'][$k] ?? '') . "\n"
                        : '   ' . chr(65 + $k) . ') ' . $option . (in_array($k, $q['correct'], true) ? '  *' : '') . "\n";
                }
                if ($q['type'] === 'truefalse') {
                    $out .= '   ' . ($q['correct'] === [0] ? 'True' : 'False') . "  *\n";
                }
                if ($q['explanation'] !== '') {
                    $out .= '   Why: ' . $q['explanation'] . "\n";
                }
                $out .= "\n";
            }

            return rtrim($out) . "\n";
        }
        $out = '';
        foreach ($questions as $i => $q) {
            $out .= ($i + 1) . '. ' . $q['question'] . "\n";
            foreach ($q['options'] as $k => $option) {
                $out .= '   ' . chr(65 + $k) . ') ' . $option . ((int)$q['answer'] === $k ? '  *' : '') . "\n";
            }
            if (($q['explanation'] ?? '') !== '') {
                $out .= '   Why: ' . $q['explanation'] . "\n";
            }
            $out .= "\n";
        }

        return rtrim($out) . "\n";
    }

    /** true when the questions are those of the test builder (with a kind), not the older four-option ones */
    private static function typed(array $questions): bool
    {
        return $questions !== [] && isset(reset($questions)['type']);
    }

    /** a question of the test builder with its formatted text as plain text */
    private static function plain(array $q): array
    {
        $text = static function ($html): string {
            return \Plugin\CourseCreator\Blocks\InlineHtml::text((string)$html);
        };

        return ['type' => (string)($q['type'] ?? 'single'), 'question' => $text($q['question'] ?? ''), 'options' => array_map($text, array_values((array)($q['options'] ?? []))), 'correct' => array_values((array)($q['correct'] ?? [])), 'explanation' => $text($q['explanation'] ?? '')] + (isset($q['matches']) ? ['matches' => array_map($text, array_values((array)$q['matches']))] : []);
    }

    /** Plain text of an FAQ draft: the answers that can be used, then the questions the material does not answer. */
    public static function faqsText(array $faqs): string
    {
        $out = '';
        $open = [];
        foreach ($faqs as $faq) {
            if (!$faq['covered']) {
                $open[] = $faq;
                continue;
            }
            $out .= 'Q: ' . $faq['question'] . "\n" . 'A: ' . $faq['answer'] . "\n" . ($faq['lessons'] ? '   From: ' . implode(', ', $faq['lessons']) . "\n" : '') . "\n";
        }
        if ($open) {
            $out .= "NOT ANSWERED BY THE COURSE MATERIAL (a person has to answer these):\n";
            foreach ($open as $faq) {
                $out .= '- ' . $faq['question'] . ' (asked ' . (int)$faq['times'] . ' time' . ((int)$faq['times'] === 1 ? '' : 's') . ")\n";
            }
        }

        return rtrim($out) . "\n";
    }

    public static function outlineText(array $draft): string
    {
        $out = "DESCRIPTION\n" . $draft['description'] . "\n\nLEARNING OBJECTIVES\n";
        foreach ($draft['objectives'] as $objective) {
            $out .= '- ' . $objective . "\n";
        }
        $out .= "\nOUTLINE\n";
        foreach ($draft['outline'] as $i => $module) {
            $out .= ($i + 1) . '. ' . $module['title'] . "\n";
            foreach ($module['points'] as $point) {
                $out .= '   - ' . $point . "\n";
            }
        }

        return $out;
    }

    /** The whole course draft as plain text: title, description, objectives, then each module with its lessons in full. */
    public static function courseText(array $draft): string
    {
        $out = strtoupper((string)$draft['title']) . "

" . $draft['description'] . "

LEARNING OBJECTIVES
";
        foreach ($draft['objectives'] as $objective) {
            $out .= '- ' . $objective . "
";
        }
        foreach ($draft['modules'] as $i => $module) {
            $out .= "

MODULE " . ($i + 1) . ': ' . $module['title'] . "
";
            foreach ($module['lessons'] as $j => $lesson) {
                $out .= "
" . ($i + 1) . '.' . ($j + 1) . ' ' . $lesson['title'] . "
" . ($lesson['body'] !== '' ? $lesson['body'] : '(not written yet)') . "
";
            }
        }

        return $out;
    }

    /** A cell that starts like a formula is prefixed with an apostrophe so a spreadsheet shows it as text. */
    public static function safeCell(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return preg_match('/^[=+\-@\t]/', $value) ? "'" . $value : $value;
    }

    private static function line(array $cells): string
    {
        return implode(',', array_map(static function ($cell): string {
            return '"' . str_replace('"', '""', self::safeCell((string)$cell)) . '"';
        }, $cells)) . "\r\n";
    }
}
