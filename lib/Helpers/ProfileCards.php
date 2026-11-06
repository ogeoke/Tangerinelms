<?php

namespace Tangerine365\lib\Helpers;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * The building blocks of the profile page: stat tiles, cards, label/value rows, chips and level dots.
 *
 * Every text goes through e(), and only the HTML a caller passes as "valueHtml" or "bodyHtml" is trusted (it must be built
 * with these functions). Colours come from the theme variables (--color-primary, --theme-*), so the page follows the
 * brand colour and the light/dark skin. Icons are lucide icons (data-lucide), drawn by the page's icon script.
 */
final class ProfileCards
{
    public static function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /** One <style> block for the whole page (print it once, before the first card). */
    public static function styles(): string
    {
        return <<<'CSS'
<style>
.pf-tab{display:flex;flex-direction:column;gap:1rem}
.pf-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:1rem}
.pf-stat,.pf-card{border:1px solid var(--theme-border,#e5e7eb);border-radius:.75rem;background:var(--theme-surface,#fff);box-shadow:0 1px 3px var(--theme-shadow,rgba(0,0,0,.08))}
.pf-stat{display:flex;align-items:center;gap:.9rem;padding:.95rem 1.1rem}
.pf-stat-icon{flex:0 0 2.6rem;width:2.6rem;height:2.6rem;border-radius:.7rem;display:flex;align-items:center;justify-content:center;color:var(--color-primary,#2e5a27);background:rgba(46,90,39,.12);background:color-mix(in srgb,var(--color-primary,#2e5a27) 13%,transparent)}
.pf-stat-icon i,.pf-stat-icon svg{width:1.3rem;height:1.3rem}
.pf-stat-value{font-size:1.2rem;font-weight:700;line-height:1.15;color:var(--theme-heading,#212529)}
.pf-stat-label{margin-top:.15rem;font-size:.74rem;letter-spacing:.04em;text-transform:uppercase;color:var(--theme-text-muted,#6b7280)}
.pf-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr));gap:1rem;align-items:start}
.pf-card{overflow:hidden}
.pf-card-head{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;padding:.85rem 1.25rem;border-bottom:1px solid var(--theme-border,#e5e7eb)}
.pf-card-title{display:flex;align-items:center;gap:.6rem;margin:0;font-size:1.05rem;font-weight:600;color:var(--theme-heading,#212529)}
.pf-card-title i,.pf-card-title svg{width:1.2rem;height:1.2rem;color:var(--color-primary,#2e5a27)}
.pf-card-sub{margin-left:.35rem;font-size:.8rem;font-weight:400;color:var(--theme-text-muted,#6b7280)}
.pf-card-actions{display:flex;gap:.5rem;flex-wrap:wrap}
.pf-card-body{padding:.35rem 1.25rem 1rem}
.pf-row{display:grid;grid-template-columns:minmax(110px,36%) 1fr;gap:.75rem;align-items:start;padding:.6rem 0;border-bottom:1px dashed var(--theme-border,#e5e7eb)}
.pf-row:last-child{border-bottom:0}
.pf-label{display:flex;align-items:center;gap:.5rem;font-size:.88rem;color:var(--theme-text-muted,#6b7280)}
.pf-label i,.pf-label svg{flex:0 0 1rem;width:1rem;height:1rem}
.pf-value{min-width:0;word-break:break-word;color:var(--theme-text,#323338)}
.pf-muted{color:var(--theme-text-muted,#6b7280)}
.pf-chips{display:flex;flex-wrap:wrap;gap:.4rem}
.pf-chip{display:inline-flex;align-items:center;gap:.35rem;padding:.2rem .7rem;border-radius:999px;font-size:.82rem;line-height:1.4;color:var(--theme-text,#323338);background:var(--theme-surface-muted,#f5f6f8);border:1px solid var(--theme-border,#e5e7eb)}
.pf-chip i,.pf-chip svg{width:.85rem;height:.85rem}
.pf-chip--accent{color:var(--color-primary,#2e5a27);border-color:rgba(46,90,39,.35);border-color:color-mix(in srgb,var(--color-primary,#2e5a27) 35%,transparent);background:rgba(46,90,39,.1);background:color-mix(in srgb,var(--color-primary,#2e5a27) 11%,transparent)}
.pf-dots{display:inline-flex;gap:2px;vertical-align:middle}
.pf-dot{width:.42rem;height:.42rem;border-radius:50%;background:var(--theme-border,#d1d5db)}
.pf-dot.on{background:var(--color-primary,#2e5a27)}
.pf-split{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:1.5rem}
@media (max-width:900px){.pf-split{grid-template-columns:1fr}}
.pf-level{padding:.6rem 0;border-bottom:1px dashed var(--theme-border,#e5e7eb)}
.pf-level:last-child{border-bottom:0}
.pf-level-name{display:flex;align-items:center;gap:.5rem;margin-bottom:.45rem;font-size:.82rem;font-weight:600;color:var(--theme-text-muted,#6b7280)}
.pf-panel{padding:1rem;border-radius:.65rem;background:var(--theme-surface-muted,#f5f6f8);border:1px solid var(--theme-border,#e5e7eb)}
.pf-panel + .pf-panel{margin-top:.75rem}
.pf-panel-title{display:flex;align-items:center;gap:.5rem;margin:0 0 .6rem;font-size:.9rem;font-weight:600;color:var(--theme-heading,#212529)}
.pf-panel-title i,.pf-panel-title svg{width:1rem;height:1rem;color:var(--color-primary,#2e5a27)}
.pf-bar{height:.55rem;border-radius:999px;overflow:hidden;background:var(--theme-surface-muted,#eef0f3);border:1px solid var(--theme-border,#e5e7eb)}
.pf-bar>span{display:block;height:100%;border-radius:999px;background:var(--color-primary,#2e5a27)}
.pf-foot{display:flex;justify-content:flex-end;padding-top:.5rem;font-size:.82rem}
.pf-empty{display:flex;align-items:center;gap:.6rem;padding:1rem 0;color:var(--theme-text-muted,#6b7280)}
.pf-hero{overflow:hidden}
.pf-banner{height:4.25rem;background:var(--color-primary,#2e5a27)}
.pf-hero-main{display:flex;align-items:flex-end;gap:1.1rem;flex-wrap:wrap;padding:0 1.25rem .85rem;margin-top:-2.3rem}
.pf-hero-main .profile-avatar-wrapper{background:var(--theme-surface,#fff);border:3px solid var(--theme-surface,#fff);box-shadow:0 0 0 1px var(--theme-border,#e5e7eb)}
.pf-hero-name{flex:1;min-width:200px;padding-bottom:.2rem}
.pf-hero-name h2{margin:0;font-size:1.4rem;font-weight:600;line-height:1.25;color:var(--theme-heading,#212529)}
.pf-hero-dept{display:flex;align-items:center;gap:.45rem;margin-top:.2rem;color:var(--theme-text-muted,#6b7280)}
.pf-hero-dept i,.pf-hero-dept svg{width:1rem;height:1rem;color:var(--color-primary,#2e5a27)}
.pf-hero-actions{padding-bottom:.2rem}
.pf-hero-actions .profile-actions{margin:0}
.pf-fields{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.9rem 1.25rem;padding:.85rem 0 .3rem}
@media (max-width:900px){.pf-fields{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:560px){.pf-fields{grid-template-columns:minmax(0,1fr)}}
.pf-field{min-width:0}
.pf-field-label{margin-bottom:.15rem;font-size:.74rem;letter-spacing:.04em;text-transform:uppercase;color:var(--theme-text-muted,#6b7280)}
.pf-field-value{word-break:break-word;color:var(--theme-text,#323338)}
.pf-span-2{grid-column:span 2}
@media (max-width:560px){.pf-span-2{grid-column:auto}}
.pf-stat-bar{margin-top:.35rem}
.pf-skills{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,260px),1fr));gap:.5rem;padding:.7rem 0 .4rem}
.pf-skill{display:flex;align-items:center;justify-content:space-between;gap:.6rem;padding:.5rem .8rem;border:1px solid var(--theme-border,#e5e7eb);border-radius:.6rem}
.pf-skill--dev{border-color:var(--theme-warning,#b7791f);border-color:color-mix(in srgb,var(--theme-warning,#b7791f) 55%,transparent)}
.pf-skill-name{font-weight:500;color:var(--theme-heading,#212529)}
.pf-skill-level{margin-left:.4rem;font-size:.76rem;color:var(--theme-text-muted,#6b7280)}
.pf-skill-dev{display:inline-flex;align-items:center;gap:.2rem;margin-left:.4rem;font-size:.74rem;color:var(--theme-warning,#b7791f)}
.pf-skill-dev i,.pf-skill-dev svg{width:.8rem;height:.8rem}
.pf-dots.dev .pf-dot.on{background:var(--theme-warning,#b7791f)}
</style>
CSS;
    }

    /** A tile: icon, big value, small label. */
    public static function stat(string $icon, $value, string $label, string $extraHtml = ''): string
    {
        return '<div class="pf-stat"><span class="pf-stat-icon"><i data-lucide="' . self::e($icon) . '"></i></span>'
            . '<div><div class="pf-stat-value">' . self::e($value) . '</div><div class="pf-stat-label">' . self::e($label) . '</div>' . $extraHtml . '</div></div>';
    }

    /**
     * A field of a fields grid: small label above its value. $valueHtml must already be safe (text(), chips() ...).
     * $wide takes two columns on a wide screen.
     */
    public static function field(string $label, string $valueHtml, bool $wide = false): string
    {
        return '<div class="pf-field' . ($wide ? ' pf-span-2' : '') . '"><div class="pf-field-label">' . self::e($label) . '</div>'
            . '<div class="pf-field-value">' . $valueHtml . '</div></div>';
    }

    /** A grid of fields (built with field()). */
    public static function fields(string $fieldsHtml): string
    {
        return '<div class="pf-fields">' . $fieldsHtml . '</div>';
    }

    /** One skill: its name, level (text and dots) and a mark when the learner wants to develop it. */
    public static function skill(string $name, string $levelLabel, int $dots, bool $develop = false): string
    {
        return '<div class="pf-skill' . ($develop ? ' pf-skill--dev' : '') . '"><span><span class="pf-skill-name">' . self::e($name) . '</span>'
            . '<span class="pf-skill-level">' . self::e($levelLabel) . '</span>'
            . ($develop ? '<span class="pf-skill-dev" title="You want to develop this skill"><i data-lucide="trending-up"></i>developing</span>' : '')
            . '</span>' . self::dots($dots, 5, $develop) . '</div>';
    }

    /**
     * A card with a title, optional actions (buttons, already built) and a body (already built).
     */
    public static function card(string $icon, string $title, string $bodyHtml, string $actionsHtml = '', string $subtitle = ''): string
    {
        return '<section class="pf-card"><header class="pf-card-head"><h3 class="pf-card-title"><i data-lucide="' . self::e($icon) . '"></i>'
            . '<span>' . self::e($title) . '</span>' . ($subtitle !== '' ? '<span class="pf-card-sub">' . self::e($subtitle) . '</span>' : '') . '</h3>'
            . ($actionsHtml !== '' ? '<div class="pf-card-actions">' . $actionsHtml . '</div>' : '')
            . '</header><div class="pf-card-body">' . $bodyHtml . '</div></section>';
    }

    /** A label with an icon and its value. $valueHtml must already be safe (built with text(), chips() ...). */
    public static function row(string $icon, string $label, string $valueHtml): string
    {
        return '<div class="pf-row"><div class="pf-label"><i data-lucide="' . self::e($icon) . '"></i><span>' . self::e($label) . '</span></div>'
            . '<div class="pf-value">' . $valueHtml . '</div></div>';
    }

    /** Escaped text, or a muted dash when there is nothing to show. */
    public static function text($value): string
    {
        $value = trim((string) $value);

        return $value === '' ? '<span class="pf-muted">&mdash;</span>' : self::e($value);
    }

    /** A value that the viewer is not allowed to see. */
    public static function hidden(): string
    {
        return '<span class="pf-muted"><i data-lucide="lock" style="width:.9rem;height:.9rem"></i> Hidden</span>';
    }

    /**
     * Chips for a list of texts (escaped); a muted dash when the list is empty.
     *
     * @param string[] $items
     * @param string   $variant '' or 'accent'
     */
    public static function chips(array $items, string $variant = ''): string
    {
        $items = array_values(array_filter(array_map(function ($i) {
            return trim((string) $i);
        }, $items), function ($i) {
            return $i !== '';
        }));
        if (empty($items)) {
            return '<span class="pf-muted">&mdash;</span>';
        }
        $class = 'pf-chip' . ($variant === 'accent' ? ' pf-chip--accent' : '');
        $html = '<span class="pf-chips">';
        foreach ($items as $item) {
            $html .= '<span class="' . $class . '">' . self::e($item) . '</span>';
        }

        return $html . '</span>';
    }

    /**
     * "a, b; c" => ['a', 'b', 'c']: trimmed, no empty entries, no repeats (case-insensitive).
     *
     * @return string[]
     */
    public static function splitList($text, string $separators = ',;'): array
    {
        $parts = preg_split('/[' . preg_quote($separators, '/') . ']+/u', (string) $text) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '' && !isset($out[mb_strtolower($part)])) {
                $out[mb_strtolower($part)] = $part; // the first spelling wins
            }
        }

        return array_values($out);
    }

    /** Level dots, e.g. 3 of 5 filled. */
    public static function dots(int $filled, int $total = 5, bool $developing = false): string
    {
        $filled = max(0, min($total, $filled));
        $html = '<span class="pf-dots' . ($developing ? ' dev' : '') . '" aria-hidden="true">';
        for ($i = 1; $i <= $total; ++$i) {
            $html .= '<span class="pf-dot' . ($i <= $filled ? ' on' : '') . '"></span>';
        }

        return $html . '</span>';
    }

    /** A progress bar, 0-100. */
    public static function bar($percent): string
    {
        $percent = max(0, min(100, (float) $percent));

        return '<div class="pf-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . round($percent) . '"><span style="width:' . round($percent, 1) . '%"></span></div>';
    }
}
