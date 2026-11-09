<?php

namespace Plugin\AdminInsights\Report;

/** A report as a CSV file for a spreadsheet. A cell that starts with =, +, - or @ is prefixed so the spreadsheet shows it as text, not as a formula. */
final class ResultCsv
{
    public static function render(array $result): string
    {
        $lines = [self::line($result['columns'])];
        foreach ($result['rows'] as $row) {
            $lines[] = self::line($row);
        }

        return "\xEF\xBB\xBF" . implode('', $lines);
    }

    public static function fileName(string $report, string $today): string
    {
        return 'insights-' . preg_replace('/[^a-z0-9_]/', '', strtolower($report)) . '-' . preg_replace('/[^0-9-]/', '', $today) . '.csv';
    }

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
