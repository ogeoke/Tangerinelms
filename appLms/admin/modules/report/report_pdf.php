<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Prints the HTML of a report (ReportTablePrinter, html type) to a landscape A4 PDF with TCPDF.
 */
class ReportPdf
{
    // TCPDF renders large tables slowly and with a lot of memory: bigger reports are not printed
    const MAX_HTML_BYTES = 3145728;

    /**
     * @param bool $summary tiles and charts worked out from the table, above it
     *
     * @return string|false PDF content, false when the report is too large to print
     */
    public static function fromHtml($html, $title = 'Report', $summary = true)
    {
        $html = (string) $html;
        if (strlen($html) > self::MAX_HTML_BYTES) {
            return false;
        }

        require_once _lms_ . '/admin/modules/report/report_insights.php';
        $insights = $summary ? ReportInsights::fromHtml($html) : null;

        // TCPDF understands a subset of HTML: keep the tables, drop page head, styles, scripts and images
        $html = preg_replace(['#<head\b.*?</head>#is', '#<style\b.*?</style>#is', '#<script\b.*?</script>#is', '#<img\b[^>]*>#i'], '', $html);
        // TCPDF draws <caption> as an extra column: print it as a heading above the table
        $html = preg_replace('#(<table\b[^>]*>)\s*<caption>(.*?)</caption>#is', '<h4>$2</h4>$1', $html);
        $html = preg_replace('#<table\b#i', '<table border="0.3" cellpadding="3"', $html);

        $css = '<style>'
            . 'th { background-color: ' . self::primaryColor() . '; color: #ffffff; font-weight: bold; text-align: center; }'
            . 'caption { font-size: 11pt; font-weight: bold; }'
            . 'td { font-size: 7pt; }'
            . '</style>';

        $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Tangerine365');
        $pdf->SetTitle($title);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->SetFont('dejavusans', '', 7);
        $pdf->AddPage();
        // the report HTML carries its own title (ReportTablePrinter::$title): only add one when it does not
        if (stripos($html, htmlspecialchars($title, ENT_QUOTES, 'UTF-8')) === false) {
            $pdf->writeHTML('<h2>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>', true, false, true, false, '');
        }
        // the report's title and dates first, then the summary, then the tables
        // (a table caption was turned into an <h4> above its table: it stays with the table)
        $split = preg_match('#<h4>(?:(?!</h4>).)*</h4>\s*<table|<table#is', $html, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : false;
        if ($insights !== null && $split !== false) {
            $pdf->writeHTML($css . substr($html, 0, $split), true, false, true, false, '');
            self::drawInsights($pdf, $insights);
            $html = substr($html, $split);
        } elseif ($insights !== null) {
            self::drawInsights($pdf, $insights);
        }
        $pdf->writeHTML($css . $html, true, false, true, false, '');

        return $pdf->Output('', 'S');
    }

    /**
     * Summary tiles and bar charts above the report tables.
     */
    protected static function drawInsights(TCPDF $pdf, array $insights)
    {
        $primary = self::rgb(self::primaryColor());
        $palette = ['#2563eb', '#f59e0b', '#10b981', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899', '#84cc16', '#64748b'];
        $width = $pdf->getPageWidth() - 20;
        $x0 = 10;
        $y = $pdf->GetY() + 1;

        // tiles
        $tiles = array_slice($insights['tiles'], 0, 4);
        $gap = 4;
        $tileWidth = ($width - $gap * (count($tiles) - 1)) / max(1, count($tiles));
        foreach ($tiles as $i => [$label, $value, $hint]) {
            $x = $x0 + $i * ($tileWidth + $gap);
            $pdf->SetDrawColor(227, 232, 239);
            $pdf->RoundedRect($x, $y, $tileWidth, 17, 1.5, '1111', 'D');
            $pdf->SetTextColor($primary[0], $primary[1], $primary[2]);
            $pdf->SetFont('dejavusans', 'B', 14);
            $pdf->SetXY($x + 2, $y + 1);
            $pdf->Cell($tileWidth - 4, 7, $value, 0, 0, 'L');
            $pdf->SetTextColor(90, 100, 115);
            $pdf->SetFont('dejavusans', '', 7);
            $pdf->SetXY($x + 2, $y + 8);
            $pdf->Cell($tileWidth - 4, 4, self::clip($pdf, $label, $tileWidth - 4), 0, 0, 'L');
            if ($hint !== '') {
                $pdf->SetFont('dejavusans', '', 6);
                $pdf->SetXY($x + 2, $y + 12);
                $pdf->Cell($tileWidth - 4, 3.5, self::clip($pdf, $hint, $tileWidth - 4), 0, 0, 'L');
            }
        }
        $y += 17 + 5;

        // charts: horizontal bars, side by side
        $charts = array_slice($insights['charts'], 0, 2);
        $chartWidth = ($width - $gap) / max(1, count($charts));
        $bottom = $y;
        foreach ($charts as $i => $chart) {
            $x = $x0 + $i * ($chartWidth + $gap);
            $labels = array_slice($chart['labels'], 0, 8);
            $values = array_slice($chart['values'], 0, 8);
            $max = max(1, max($values));
            $labelWidth = 42;
            $barArea = $chartWidth - $labelWidth - 14;

            $pdf->SetFont('dejavusans', 'B', 8);
            $pdf->SetTextColor(40, 50, 65);
            $pdf->SetXY($x, $y);
            $pdf->Cell($chartWidth, 5, self::clip($pdf, $chart['title'], $chartWidth), 0, 0, 'L');
            $by = $y + 6.5;
            foreach ($labels as $k => $label) {
                $pdf->SetFont('dejavusans', '', 7);
                $pdf->SetTextColor(70, 80, 95);
                $pdf->SetXY($x, $by);
                $pdf->Cell($labelWidth - 2, 4.5, self::clip($pdf, $label, $labelWidth - 2), 0, 0, 'R');
                $rgb = self::rgb($palette[$k % count($palette)]);
                $pdf->SetFillColor($rgb[0], $rgb[1], $rgb[2]);
                $barLength = max(0.6, $barArea * $values[$k] / $max);
                $pdf->Rect($x + $labelWidth, $by + 0.7, $barLength, 3.2, 'F');
                $pdf->SetXY($x + $labelWidth + $barLength + 1, $by);
                $pdf->Cell(12, 4.5, (string) $values[$k], 0, 0, 'L');
                $by += 5;
            }
            $bottom = max($bottom, $by);
        }

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('dejavusans', '', 7);
        $pdf->SetY($bottom + 3);
    }

    /**
     * Shortens a text with an ellipsis so it fits the width.
     */
    protected static function clip(TCPDF $pdf, $text, $width)
    {
        $text = (string) $text;
        if ($pdf->GetStringWidth($text) <= $width - 1) {
            return $text;
        }
        while (mb_strlen($text) > 1 && $pdf->GetStringWidth($text . '...') > $width - 1) {
            $text = mb_substr($text, 0, -1);
        }

        return $text . '...';
    }

    protected static function rgb($hex)
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** the theme's primary colour as #rrggbb (rgba() or hex in the settings), the HTML export's red when none is set */
    protected static function primaryColor()
    {
        $css = class_exists('Layout') && method_exists('Layout', 'cssvariables') ? (string) Layout::cssvariables(false) : '';
        if (preg_match('/--color-primary\s*:\s*rgba?\((\d+),\s*(\d+),\s*(\d+)/', $css, $m)) {
            return sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]);
        }
        if (preg_match('/--color-primary\s*:\s*(#[0-9a-f]{6})\b/i', $css, $m)) {
            return strtolower($m[1]);
        }

        return '#cd373c';
    }
}
