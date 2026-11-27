<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Reads the HTML tables of a report and works out a summary and chart data from them, for the PDF export.
 * Works on the rendered table, so it covers every report and category.
 */
class ReportInsights
{
    const MAX_CATEGORIES = 12;
    const MAX_TILES = 3;
    const MAX_CHARTS = 2;

    /**
     * @return array|null rows (int), tiles [[label, value, hint]], charts [[title, labels, values]], or null when
     *                    the report has no table that can be summarised
     */
    public static function fromHtml($html)
    {
        $table = self::largestTable((string) $html);
        if ($table === null) {
            return null;
        }

        $columns = self::profile($table);
        $tiles = [[self::label('_REPORT_AN_ROWS', 'Rows'), (string) count($table['rows']), '']];

        $numeric = array_filter($columns, function ($c) { return $c['kind'] === 'num'; });
        usort($numeric, function ($a, $b) { return (int) $b['percent'] <=> (int) $a['percent']; });
        foreach (array_slice($numeric, 0, self::MAX_TILES) as $c) {
            $tiles[] = [
                $c['title'] . ' (' . self::label('_REPORT_AN_AVERAGE', 'average') . ')',
                self::round(array_sum($c['numbers']) / count($c['numbers'])) . ($c['percent'] ? '%' : ''),
                self::label('_REPORT_AN_MIN', 'min') . ' ' . self::round(min($c['numbers'])) . ' / '
                    . self::label('_REPORT_AN_MAX', 'max') . ' ' . self::round(max($c['numbers'])),
            ];
        }

        // categories first, then numeric histograms and top values
        $order = array_merge(
            array_filter($columns, function ($c) { return $c['kind'] === 'cat'; }),
            array_filter($columns, function ($c) { return $c['kind'] !== 'cat' && $c['kind'] !== 'none'; })
        );
        $charts = [];
        foreach ($order as $c) {
            if (count($charts) >= self::MAX_CHARTS) {
                break;
            }
            $chart = self::chartFor($c);
            if ($chart !== null) {
                $charts[] = $chart;
            }
        }

        return ['rows' => count($table['rows']), 'tiles' => $tiles, 'charts' => $charts];
    }

    protected static function label($key, $default)
    {
        return Lang::t($key, 'report', [], false, $default);
    }

    protected static function round($n)
    {
        return round($n, 1) + 0;
    }

    /**
     * @return array|null head (list of titles), rows (list of lists of text)
     */
    protected static function largestTable($html)
    {
        if (trim($html) === '') {
            return null;
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $best = null;
        foreach ($doc->getElementsByTagName('table') as $table) {
            $head = null;
            $labels = []; // column => label of a group cell over that one column only
            $groups = []; // column => label of the closest group cell over it
            $rows = [];
            foreach ($table->getElementsByTagName('tr') as $tr) {
                if ($tr->parentNode && $tr->parentNode->nodeName === 'tfoot') {
                    continue; // the totals row is not data
                }
                $cells = [];
                $spans = [];
                $hasTh = false;
                foreach ($tr->childNodes as $cell) {
                    if (!in_array($cell->nodeName, ['th', 'td'], true)) {
                        continue;
                    }
                    $hasTh = $hasTh || $cell->nodeName === 'th';
                    $cells[] = trim(preg_replace('/\s+/u', ' ', $cell->textContent));
                    $spans[] = max(1, (int) $cell->getAttribute('colspan'));
                }
                if ($hasTh && $head === null) {
                    if (max($spans ?: [1]) > 1) {
                        // a group row ("Users", "Courses" over several columns): the row below names the columns;
                        // a group cell over one column only is that column's name when the row below leaves it blank
                        $col = 0;
                        foreach ($cells as $k => $text) {
                            if ($spans[$k] === 1 && $text !== '') {
                                $labels[$col] = $text;
                            }
                            for ($i = 0; $i < $spans[$k]; ++$i) {
                                if ($text !== '') {
                                    $groups[$col + $i] = $text;
                                }
                            }
                            $col += $spans[$k];
                        }
                        continue;
                    }
                    $head = [];
                    foreach ($cells as $k => $text) {
                        $head[] = $text !== '' ? $text : ($labels[$k] ?? '');
                    }
                    // a name under several groups ("Perc." under Enrolled and under Completed) takes its group's name
                    $counts = array_count_values($head);
                    foreach ($head as $k => $name) {
                        if ($name !== '' && $counts[$name] > 1 && isset($groups[$k]) && $groups[$k] !== $name) {
                            $head[$k] = $groups[$k] . ' - ' . $name;
                        }
                    }
                } elseif ($head !== null && !$hasTh && count($cells) === count($head)) {
                    $rows[] = $cells;
                }
            }
            if ($head !== null && count($rows) >= 2 && ($best === null || count($rows) > count($best['rows']))) {
                $best = ['head' => $head, 'rows' => $rows];
            }
        }

        return $best;
    }

    protected static function profile(array $table)
    {
        $columns = [];
        foreach ($table['head'] as $j => $title) {
            $counts = [];
            $numbers = [];
            $nonEmpty = 0;
            $percent = false;
            foreach ($table['rows'] as $row) {
                $text = $row[$j];
                if ($text === '' || self::isPlaceholder($text)) {
                    continue; // an empty cell or a "-" is no value: it must not turn a numeric column into text
                }
                ++$nonEmpty;
                $n = self::toNumber($text);
                if ($n !== null) {
                    $numbers[] = $n;
                    $percent = $percent || strpos($text, '%') !== false;
                }
                $counts[$text] = ($counts[$text] ?? 0) + 1;
            }
            $distinct = count($counts);
            if ($nonEmpty && count($numbers) >= $nonEmpty * 0.8) {
                $kind = 'num';
            } elseif ($distinct >= 1 && $distinct <= self::MAX_CATEGORIES && $distinct < $nonEmpty) {
                $kind = 'cat';
            } elseif ($nonEmpty && $distinct < $nonEmpty) {
                $kind = 'top';
            } else {
                $kind = 'none';
            }
            $columns[] = [
                'title' => $title !== '' ? $title : '#' . ($j + 1),
                'kind' => $kind, 'counts' => $counts, 'numbers' => $numbers, 'percent' => $percent,
            ];
        }

        return $columns;
    }

    /** cells that mean "no value" (same rule as report_analytics.js) */
    protected static function isPlaceholder($text)
    {
        return (bool) preg_match('/^(-|\x{2013}|\x{2014}|n\/?a|n\.d\.?|none|null)$/iu', trim($text));
    }

    /** "45", "45 %", "1,234.5", "12,5" => number, anything else => null */
    protected static function toNumber($text)
    {
        $s = trim(str_replace("\xC2\xA0", ' ', $text));
        if (!preg_match('/^(-?\d+(?:[.,]\d+)?|-?\d{1,3}(?:,\d{3})+(?:\.\d+)?)\s*%?$/', $s, $m)) {
            return null;
        }
        $n = $m[1];
        $n = preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $n) ? str_replace(',', '', $n) : str_replace(',', '.', $n);

        return (float) $n;
    }

    /**
     * @return array|null title, labels, values
     */
    protected static function chartFor(array $c)
    {
        if ($c['kind'] === 'cat' || $c['kind'] === 'top') {
            if (count($c['counts']) < 2) {
                return null; // one value in every row: a single bar says nothing
            }
            arsort($c['counts']);
            $top = array_slice($c['counts'], 0, $c['kind'] === 'cat' ? self::MAX_CATEGORIES : 10, true);

            return ['title' => $c['title'], 'labels' => array_map('strval', array_keys($top)), 'values' => array_values($top)];
        }
        if ($c['kind'] !== 'num') {
            return null;
        }

        $nums = $c['numbers'];
        $min = min($nums);
        $max = max($nums);
        if ($min == $max) {
            return null; // the same number in every row
        }
        $bins = 6;
        $whole = count(array_filter($nums, function ($n) { return $n == floor($n); })) === count($nums);
        $labels = [];
        $values = [];
        if ($whole && $max - $min < $bins) {
            $bins = (int) ($max - $min) + 1;
            for ($i = 0; $i < $bins; ++$i) {
                $labels[] = (string) ($min + $i);
                $values[] = 0;
            }
            foreach ($nums as $n) {
                ++$values[(int) ($n - $min)];
            }
        } else {
            $size = ($max - $min) / $bins;
            for ($i = 0; $i < $bins; ++$i) {
                $labels[] = self::round($min + $i * $size) . ' - ' . self::round($min + ($i + 1) * $size);
                $values[] = 0;
            }
            foreach ($nums as $n) {
                ++$values[min($bins - 1, (int) floor(($n - $min) / $size))];
            }
        }

        return ['title' => $c['title'], 'labels' => $labels, 'values' => $values];
    }
}
