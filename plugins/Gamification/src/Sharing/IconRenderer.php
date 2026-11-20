<?php

namespace Plugin\Gamification\Sharing;

/**
 * Draws a badge's Lucide icon into a GD image - the server has no SVG library, so the icon's shapes
 * (data/lucide-icon-shapes.json, from tools/build-icon-shapes.js) are drawn here: Lucide's own look, 2-unit round
 * strokes on a 24x24 grid, and dots filled. Drawn 4x larger and scaled down, which smooths the edges.
 *
 * Covers what Lucide uses: path (M L H V C S Q T A Z, absolute and relative), rect (rounded), circle, ellipse, line,
 * polyline, polygon.
 */
final class IconRenderer
{
    private const SUPERSAMPLE = 4;
    private const STROKE = 2.0;

    private static ?array $icons = null;

    /** Whether there is an icon by this name (the icon picker's name, e.g. 'book-check'). */
    public static function has(string $name): bool
    {
        return self::shapes($name) !== null;
    }

    /** Draws the icon centred at ($cx, $cy) in a $size square in this colour; false when the icon is unknown. */
    public static function draw($img, string $name, int $cx, int $cy, int $size, array $rgb): bool
    {
        $shapes = self::shapes($name);
        if ($shapes === null) {
            return false;
        }
        $px = $size * self::SUPERSAMPLE;
        $scale = $px / 24;
        $layer = imagecreatetruecolor($px, $px);
        imagealphablending($layer, false);
        imagesavealpha($layer, true);
        imagefilledrectangle($layer, 0, 0, $px, $px, imagecolorallocatealpha($layer, $rgb[0], $rgb[1], $rgb[2], 127));
        $ink = imagecolorallocatealpha($layer, $rgb[0], $rgb[1], $rgb[2], 0);
        $width = self::STROKE * $scale;

        foreach ($shapes as [$tag, $a]) {
            if ($tag === 'circle' && ($a['fill'] ?? 'none') !== 'none') {
                $d = (int)round(2 * ((float)$a['r'] * $scale + $width / 2));
                imagefilledellipse($layer, (int)round((float)$a['cx'] * $scale), (int)round((float)$a['cy'] * $scale), $d, $d, $ink);
                continue;
            }
            foreach (self::outline($tag, $a) as [$points, $closed]) {
                self::stroke($layer, $points, $closed, $scale, $width, $ink);
            }
        }

        imagealphablending($img, true);
        imagecopyresampled($img, $layer, $cx - intdiv($size, 2), $cy - intdiv($size, 2), 0, 0, $size, $size, $px, $px);
        return true;
    }

    private static function shapes(string $name): ?array
    {
        if (self::$icons === null) {
            $json = @file_get_contents(dirname(__DIR__, 2) . '/data/lucide-icon-shapes.json');
            self::$icons = $json === false ? [] : (json_decode($json, true)['icons'] ?? []);
        }
        $shapes = self::$icons[str_replace('-', '', strtolower(trim($name)))] ?? null;
        return $shapes ?: null;
    }

    /** A round-capped, round-joined line through the points: a band per segment and a disc at every point. */
    private static function stroke($layer, array $points, bool $closed, float $scale, float $width, int $ink): void
    {
        if ($closed && $points) {
            $points[] = $points[0];
        }
        $half = $width / 2;
        $disc = (int)round($width);
        $prev = null;
        foreach ($points as [$x, $y]) {
            $x *= $scale;
            $y *= $scale;
            imagefilledellipse($layer, (int)round($x), (int)round($y), $disc, $disc, $ink);
            if ($prev !== null) {
                [$px, $py] = $prev;
                $len = hypot($x - $px, $y - $py);
                if ($len > 0.01) {
                    $nx = -($y - $py) / $len * $half;
                    $ny = ($x - $px) / $len * $half;
                    imagefilledpolygon($layer, array_map('intval', array_map('round', [
                        $px + $nx, $py + $ny, $x + $nx, $y + $ny, $x - $nx, $y - $ny, $px - $nx, $py - $ny,
                    ])), $ink);
                }
            }
            $prev = [$x, $y];
        }
    }

    /**
     * The shape as lines through points on the 24x24 grid: a list of [points, closed].
     * @return list<array{0: list<array{0: float, 1: float}>, 1: bool}>
     */
    private static function outline(string $tag, array $a): array
    {
        $n = static fn(string $k): float => (float)($a[$k] ?? 0);
        switch ($tag) {
            case 'path':
                return self::path((string)($a['d'] ?? ''));
            case 'line':
                return [[[[$n('x1'), $n('y1')], [$n('x2'), $n('y2')]], false]];
            case 'polyline':
            case 'polygon':
                preg_match_all('/-?(?:\d*\.\d+|\d+)(?:e-?\d+)?/i', (string)($a['points'] ?? ''), $m);
                $points = array_chunk(array_map('floatval', $m[0]), 2);
                return [[array_filter($points, static fn($p) => count($p) === 2), $tag === 'polygon']];
            case 'circle':
                return [[self::ellipse($n('cx'), $n('cy'), $n('r'), $n('r')), true]];
            case 'ellipse':
                return [[self::ellipse($n('cx'), $n('cy'), $n('rx'), $n('ry')), true]];
            case 'rect':
                $x = $n('x');
                $y = $n('y');
                $w = $n('width');
                $h = $n('height');
                $rx = min(isset($a['rx']) ? $n('rx') : $n('ry'), $w / 2);
                $ry = min(isset($a['ry']) ? $n('ry') : $rx, $h / 2);
                if ($rx <= 0) {
                    return [[[[$x, $y], [$x + $w, $y], [$x + $w, $y + $h], [$x, $y + $h]], true]];
                }
                return self::path("M" . ($x + $rx) . " $y H" . ($x + $w - $rx) . " A$rx $ry 0 0 1 " . ($x + $w) . " " . ($y + $ry)
                    . " V" . ($y + $h - $ry) . " A$rx $ry 0 0 1 " . ($x + $w - $rx) . " " . ($y + $h)
                    . " H" . ($x + $rx) . " A$rx $ry 0 0 1 $x " . ($y + $h - $ry)
                    . " V" . ($y + $ry) . " A$rx $ry 0 0 1 " . ($x + $rx) . " $y Z");
        }
        return [];
    }

    private static function ellipse(float $cx, float $cy, float $rx, float $ry): array
    {
        $steps = max(16, (int)ceil(max($rx, $ry) * 8));
        $points = [];
        for ($i = 0; $i < $steps; $i++) {
            $t = 2 * M_PI * $i / $steps;
            $points[] = [$cx + $rx * cos($t), $cy + $ry * sin($t)];
        }
        return $points;
    }

    /** An SVG path's subpaths as points, curves and arcs cut into short straight pieces. */
    private static function path(string $d): array
    {
        preg_match_all('/[MmLlHhVvCcSsQqTtAaZz]|[-+]?(?:\d*\.\d+|\d+\.?)(?:[eE][-+]?\d+)?/', $d, $m);
        $tokens = $m[0];
        $i = 0;
        $count = count($tokens);
        $num = static function () use (&$i, &$tokens): float {
            return (float)$tokens[$i++];
        };
        // arc flags may run together with what follows ("0 012 2"): take one digit of the token
        $flag = static function () use (&$i, &$tokens): int {
            $t = $tokens[$i];
            if (strlen($t) > 1 && ($t[0] === '0' || $t[0] === '1')) {
                $tokens[$i] = substr($t, 1);
                return (int)$t[0];
            }
            $i++;
            return (int)$t;
        };

        $subpaths = [];
        $points = [];
        $x = $y = $sx = $sy = 0.0;
        $cmd = '';
        $ctrl = null; // the last control point, for S and T
        $close = static function (bool $closed) use (&$points, &$subpaths): void {
            if (count($points) > 1) {
                $subpaths[] = [$points, $closed];
            }
            $points = [];
        };

        while ($i < $count) {
            if (ctype_alpha($tokens[$i])) {
                $cmd = $tokens[$i++];
            } elseif ($cmd === '') {
                break;
            }
            $rel = ctype_lower($cmd);
            $ox = $rel ? $x : 0.0;
            $oy = $rel ? $y : 0.0;
            $up = strtoupper($cmd);
            if ($up === 'Z') {
                $close(true);
                $x = $sx;
                $y = $sy;
                $points = [[$x, $y]]; // what follows a Z without an M starts here
                $ctrl = null;
                continue;
            }
            if ($i >= $count || ctype_alpha($tokens[$i])) {
                break;
            }
            switch ($up) {
                case 'M':
                    $close(false);
                    $x = $ox + $num();
                    $y = $oy + $num();
                    $sx = $x;
                    $sy = $y;
                    $points = [[$x, $y]];
                    $cmd = $rel ? 'l' : 'L'; // more pairs after M are lines
                    $ctrl = null;
                    break;
                case 'L':
                    $x = $ox + $num();
                    $y = $oy + $num();
                    $points[] = [$x, $y];
                    $ctrl = null;
                    break;
                case 'H':
                    $x = $ox + $num();
                    $points[] = [$x, $y];
                    $ctrl = null;
                    break;
                case 'V':
                    $y = $oy + $num();
                    $points[] = [$x, $y];
                    $ctrl = null;
                    break;
                case 'C':
                case 'S':
                    if ($up === 'C') {
                        $c1 = [$ox + $num(), $oy + $num()];
                    } else {
                        $c1 = $ctrl && in_array($ctrl[2], ['C', 'S'], true) ? [2 * $x - $ctrl[0], 2 * $y - $ctrl[1]] : [$x, $y];
                    }
                    $c2 = [$ox + $num(), $oy + $num()];
                    $end = [$ox + $num(), $oy + $num()];
                    for ($k = 1; $k <= 12; $k++) {
                        $t = $k / 12;
                        $u = 1 - $t;
                        $points[] = [
                            $u ** 3 * $x + 3 * $u * $u * $t * $c1[0] + 3 * $u * $t * $t * $c2[0] + $t ** 3 * $end[0],
                            $u ** 3 * $y + 3 * $u * $u * $t * $c1[1] + 3 * $u * $t * $t * $c2[1] + $t ** 3 * $end[1],
                        ];
                    }
                    $ctrl = [$c2[0], $c2[1], $up];
                    [$x, $y] = $end;
                    break;
                case 'Q':
                case 'T':
                    if ($up === 'Q') {
                        $c = [$ox + $num(), $oy + $num()];
                    } else {
                        $c = $ctrl && in_array($ctrl[2], ['Q', 'T'], true) ? [2 * $x - $ctrl[0], 2 * $y - $ctrl[1]] : [$x, $y];
                    }
                    $end = [$ox + $num(), $oy + $num()];
                    for ($k = 1; $k <= 10; $k++) {
                        $t = $k / 10;
                        $u = 1 - $t;
                        $points[] = [$u * $u * $x + 2 * $u * $t * $c[0] + $t * $t * $end[0], $u * $u * $y + 2 * $u * $t * $c[1] + $t * $t * $end[1]];
                    }
                    $ctrl = [$c[0], $c[1], $up];
                    [$x, $y] = $end;
                    break;
                case 'A':
                    $rx = abs($num());
                    $ry = abs($num());
                    $rot = $num();
                    $large = $flag();
                    $sweep = $flag();
                    $end = [$ox + $num(), $oy + $num()];
                    foreach (self::arc($x, $y, $rx, $ry, $rot, $large, $sweep, $end[0], $end[1]) as $p) {
                        $points[] = $p;
                    }
                    [$x, $y] = $end;
                    $ctrl = null;
                    break;
                default:
                    $i++; // unknown: skip
            }
        }
        $close(false);
        return $subpaths;
    }

    /** Points along an SVG arc (endpoint form, SVG spec F.6.5), not including the start. */
    private static function arc(float $x1, float $y1, float $rx, float $ry, float $deg, int $large, int $sweep, float $x2, float $y2): array
    {
        if ($rx < 1e-9 || $ry < 1e-9 || ($x1 === $x2 && $y1 === $y2)) {
            return [[$x2, $y2]];
        }
        $phi = deg2rad($deg);
        $cos = cos($phi);
        $sin = sin($phi);
        $dx = ($x1 - $x2) / 2;
        $dy = ($y1 - $y2) / 2;
        $x1p = $cos * $dx + $sin * $dy;
        $y1p = -$sin * $dx + $cos * $dy;
        $lambda = ($x1p * $x1p) / ($rx * $rx) + ($y1p * $y1p) / ($ry * $ry);
        if ($lambda > 1) {
            $rx *= sqrt($lambda);
            $ry *= sqrt($lambda);
        }
        $num = $rx * $rx * $ry * $ry - $rx * $rx * $y1p * $y1p - $ry * $ry * $x1p * $x1p;
        $den = $rx * $rx * $y1p * $y1p + $ry * $ry * $x1p * $x1p;
        $coef = ($large === $sweep ? -1 : 1) * sqrt(max(0, $num / $den));
        $cxp = $coef * $rx * $y1p / $ry;
        $cyp = -$coef * $ry * $x1p / $rx;
        $cx = $cos * $cxp - $sin * $cyp + ($x1 + $x2) / 2;
        $cy = $sin * $cxp + $cos * $cyp + ($y1 + $y2) / 2;
        $angle = static fn(float $ux, float $uy, float $vx, float $vy): float => atan2($ux * $vy - $uy * $vx, $ux * $vx + $uy * $vy);
        $start = $angle(1, 0, ($x1p - $cxp) / $rx, ($y1p - $cyp) / $ry);
        $delta = $angle(($x1p - $cxp) / $rx, ($y1p - $cyp) / $ry, (-$x1p - $cxp) / $rx, (-$y1p - $cyp) / $ry);
        if (!$sweep && $delta > 0) {
            $delta -= 2 * M_PI;
        } elseif ($sweep && $delta < 0) {
            $delta += 2 * M_PI;
        }
        $steps = max(4, (int)ceil(abs($delta) / (M_PI / 16)));
        $points = [];
        for ($k = 1; $k <= $steps; $k++) {
            $t = $start + $delta * $k / $steps;
            $px = $rx * cos($t);
            $py = $ry * sin($t);
            $points[] = [$cos * $px - $sin * $py + $cx, $sin * $px + $cos * $py + $cy];
        }
        $points[count($points) - 1] = [$x2, $y2];
        return $points;
    }
}
