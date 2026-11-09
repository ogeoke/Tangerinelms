<?php

namespace Plugin\CourseCreator\Blocks;

/**
 * Turns the blocks of a lesson into the HTML of a course page (the LMS's own page object, and the SCORM export use the same HTML). Everything an author
 * typed was made safe by Blocks::normalize(); here it is escaped again where it is put into an attribute, and a picture, video or file address comes
 * from the caller (the draft's own files, copied into the LMS), never from the block. The page needs no script: an accordion is a details element,
 * tabs and flip cards use the checked state of a hidden input, and the knowledge check shows its answer in a details element. Pure function, no database.
 */
final class BlockRenderer
{
    /** the words the page itself says, in English; a caller may pass the site's own words for the same keys */
    public const LABELS = [
        'practice' => 'Practice question (not graded)',
        'show' => 'Show the answer',
        'correct' => 'Correct answer:',
        'correct_many' => 'Correct answers:',
        'flip' => 'Select a card to turn it over',
        'download' => 'Download',
        'step' => 'Step',
        'video_unsupported' => 'Your browser cannot play this video.',
        'file_next' => '(download it from the next item of the course)',
        'check' => 'Check',
        'retry' => 'Try again',
        'solution' => 'Show the answers',
        'result' => 'You got {n} of {total} right.',
        'all_right' => 'All right. Well done!',
        'choose' => 'Choose…',
        'move_up' => 'Move up',
        'move_down' => 'Move down',
        'right' => 'Right',
        'wrong' => 'Not right',
        'blank' => 'Blank {n}',
    ];

    /**
     * @param array[]       $blocks   the lesson's blocks, made safe
     * @param callable|null $mediaUrl fn(string $kind, string $key): ?string with kind image, video or file; null = no address (the block is left out)
     * @param string[]      $labels   words the page says, by key of LABELS
     * @param bool          $withCss  put the stylesheet at the top (once for each page)
     */
    public static function render(array $blocks, ?callable $mediaUrl = null, array $labels = [], bool $withCss = true): string
    {
        $labels = array_merge(self::LABELS, array_intersect_key(array_map('strval', $labels), self::LABELS));
        $mediaUrl = $mediaUrl ?: static function (string $kind, string $key): ?string {
            return null;
        };
        $html = '';
        foreach ($blocks as $b) {
            if (!is_array($b) || Blocks::missing($b) !== null) {
                continue;
            }
            $one = self::one($b, $mediaUrl, $labels);
            $html .= $one;
        }
        if ($html === '') {
            return '';
        }

        return ($withCss ? '<style>' . self::css() . '</style>' : '') . '<div class="cc-lesson">' . $html . '</div>';
    }

    private static function one(array $b, callable $url, array $labels): string
    {
        $e = static function ($s): string {
            return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        };
        $id = 'cc' . $b['id'];
        switch ($b['type']) {
            case 'heading':
                $h = '<h' . ($b['level'] === 3 ? '3' : '2') . ' class="cc-h">' . $e($b['text']) . '</h' . ($b['level'] === 3 ? '3' : '2') . '>';
                $pic = ($b['key'] ?? '') !== '' && in_array($b['side'] ?? '', ['left', 'right'], true) ? $url('image', $b['key']) : null;

                return $pic === null ? $h : '<div class="cc-headpic cc-side-' . $e($b['side']) . '"><div class="cc-hp-image"><img src="' . $e($pic) . '" alt="' . $e($b['alt'] ?? '') . '" loading="lazy"></div><div class="cc-hp-text">' . $h . '</div></div>';
            case 'text':
                return '<p class="cc-p">' . $b['html'] . '</p>';
            case 'list':
                $tag = $b['style'] === 'number' ? 'ol' : 'ul';

                return '<' . $tag . ' class="cc-list">' . implode('', array_map(static function ($i) { return '<li>' . $i . '</li>'; }, $b['items'])) . '</' . $tag . '>';
            case 'quote':
                return '<blockquote class="cc-quote"><p>' . $b['html'] . '</p>' . ($b['cite'] !== '' ? '<cite>' . $e($b['cite']) . '</cite>' : '') . '</blockquote>';
            case 'divider':
                return '<hr class="cc-divider">';
            case 'callout':
                return '<div class="cc-callout cc-' . $e($b['tone']) . '"><p>' . $b['html'] . '</p></div>';
            case 'button':
                return '<p class="cc-actions"><a class="cc-button" href="' . $e($b['url']) . '" target="_blank" rel="noopener noreferrer">' . $e($b['label']) . '</a></p>';
            case 'image':
                $src = $url('image', $b['key']);
                if ($src === null) {
                    return '';
                }

                return '<figure class="cc-figure cc-size-' . $e($b['size']) . '"><img src="' . $e($src) . '" alt="' . $e($b['alt']) . '" loading="lazy">' . ($b['caption'] !== '' ? '<figcaption>' . $e($b['caption']) . '</figcaption>' : '') . '</figure>';
            case 'imagetext':
                $src = $url('image', $b['key']);
                if ($src === null) {
                    return '';
                }

                return '<div class="cc-imagetext cc-side-' . $e($b['side']) . '"><div class="cc-it-image"><img src="' . $e($src) . '" alt="' . $e($b['alt']) . '" loading="lazy"></div><div class="cc-it-text"><p>' . $b['html'] . '</p></div></div>';
            case 'video':
                return self::video($b, $url, $labels);
            case 'file':
                $src = $url('file', $b['key']);
                if ($src === null) {
                    return '';
                }
                if ($src === '') {
                    // the file is a lesson of its own in the course (the LMS's own file object): say where it is
                    return '<p class="cc-actions cc-file-note">' . $e($b['name'] !== '' ? $b['name'] : 'file') . ' ' . $e($labels['file_next']) . '</p>';
                }

                return '<p class="cc-actions"><a class="cc-file" href="' . $e($src) . '" download>' . $e($labels['download']) . ': ' . $e($b['name'] !== '' ? $b['name'] : 'file') . '</a></p>';
            case 'columns':
                return '<div class="cc-columns cc-cols-' . (int)$b['count'] . '">' . implode('', array_map(static function ($c) { return '<div class="cc-col"><p>' . $c . '</p></div>'; }, $b['cols'])) . '</div>';
            case 'accordion':
                return '<div class="cc-accordion">' . implode('', array_map(static function ($i) use ($e) {
                    return '<details class="cc-item"><summary>' . $e($i['title'] !== '' ? $i['title'] : '…') . '</summary><div class="cc-item-body"><p>' . $i['html'] . '</p></div></details>';
                }, $b['items'])) . '</div>';
            case 'steps':
                $n = 0;

                return '<ol class="cc-steps">' . implode('', array_map(static function ($i) use ($e, &$n) {
                    ++$n;

                    return '<li><span class="cc-step-n">' . $n . '</span><div><strong>' . $e($i['title']) . '</strong><p>' . $i['html'] . '</p></div></li>';
                }, $b['items'])) . '</ol>';
            case 'tabs':
                $inputs = '';
                $labelsHtml = '';
                $panels = '';
                foreach ($b['items'] as $i => $item) {
                    $inputs .= '<input type="radio" name="' . $id . '" id="' . $id . '-' . ($i + 1) . '"' . ($i === 0 ? ' checked' : '') . '>';
                    $labelsHtml .= '<label for="' . $id . '-' . ($i + 1) . '">' . $e($item['title'] !== '' ? $item['title'] : '…') . '</label>';
                    $panels .= '<div class="cc-panel"><p>' . $item['html'] . '</p></div>';
                }

                return '<div class="cc-tabs">' . $inputs . '<div class="cc-tabbar">' . $labelsHtml . '</div><div class="cc-panels">' . $panels . '</div></div>';
            case 'flipcards':
                return '<div class="cc-flipcards" title="' . $e($labels['flip']) . '">' . implode('', array_map(static function ($c) {
                    return '<label class="cc-flip"><input type="checkbox"><span class="cc-flip-front">' . $c['front'] . '</span><span class="cc-flip-back">' . $c['back'] . '</span></label>';
                }, $b['cards'])) . '</div>';
            case 'check':
                $options = array_values(array_filter($b['options'], static function ($o) { return $o['text'] !== ''; }));
                $correct = array_values(array_filter($options, static function ($o) { return $o['correct']; }));
                $many = count($correct) > 1;
                $list = '';
                foreach ($options as $i => $o) {
                    $list .= '<li><label><input type="' . ($many ? 'checkbox' : 'radio') . '" name="' . $id . '"> <span>' . $e($o['text']) . '</span></label></li>';
                }

                return '<div class="cc-check"><p class="cc-check-tag">' . $e($labels['practice']) . '</p><p class="cc-q">' . $b['question'] . '</p><ul>' . $list . '</ul>'
                    . '<details class="cc-answer"><summary>' . $e($labels['show']) . '</summary><p><strong>' . $e($many ? $labels['correct_many'] : $labels['correct']) . '</strong> '
                    . $e(implode('; ', array_map(static function ($o) { return $o['text']; }, $correct))) . '</p>' . ($b['explanation'] !== '' ? '<p>' . $b['explanation'] . '</p>' : '') . '</details></div>';
            case 'blanks':
                return self::blanks($b, $labels);
            case 'sort':
                $items = array_values(array_filter($b['items'], static function ($i) { return $i !== ''; }));

                return '<div class="cc-act cc-sort" data-cc-activity="sort"' . self::actAttributes($labels) . '>' . ($b['title'] !== '' ? '<p class="cc-act-title">' . $e($b['title']) . '</p>' : '')
                    . '<ol class="cc-sort-list">' . implode('', array_map(static function ($i, $n) use ($e) { return '<li data-pos="' . ($n + 1) . '">' . $e($i) . '</li>'; }, $items, array_keys($items))) . '</ol></div>';
            case 'match':
                $pairs = array_values(array_filter($b['pairs'], static function ($p) { return $p['left'] !== '' && $p['right'] !== ''; }));
                $rights = array_values(array_unique(array_map(static function ($p) { return $p['right']; }, $pairs)));
                // the answers are listed in an order of their own, not the author's (the page shows the same order to everyone; the learner picks, nothing is dragged)
                usort($rights, static function ($a, $c) { return strcmp(md5($a), md5($c)); });
                $rows = '';
                foreach ($pairs as $n => $p) {
                    $rows .= '<tr><th scope="row">' . $e($p['left']) . '</th><td><select class="cc-pick" data-answer="' . $e($p['right']) . '" aria-label="' . $e($p['left']) . '"><option value="">' . $e($labels['choose']) . '</option>'
                        . implode('', array_map(static function ($r) use ($e) { return '<option>' . $e($r) . '</option>'; }, $rights)) . '</select></td></tr>';
                }

                return '<div class="cc-act cc-match" data-cc-activity="match"' . self::actAttributes($labels) . '>' . ($b['title'] !== '' ? '<p class="cc-act-title">' . $e($b['title']) . '</p>' : '')
                    . '<table class="cc-match-table"><tbody>' . $rows . '</tbody></table></div>';
        }

        return '';
    }

    /** the words an activity says (its buttons and its result), as attributes: the page needs no script block for them */
    private static function actAttributes(array $labels): string
    {
        $out = '';
        foreach (['check', 'retry', 'solution', 'result', 'all_right', 'move_up', 'move_down', 'right', 'wrong', 'choose'] as $key) {
            $out .= ' data-l-' . str_replace('_', '-', $key) . '="' . htmlspecialchars($labels[$key], ENT_QUOTES, 'UTF-8') . '"';
        }

        return $out;
    }

    /** a text with blanks: each blank is a field (typed, or chosen from the answers) that carries its accepted answers; the Check button comes from the page's script */
    private static function blanks(array $b, array $labels): string
    {
        $e = static function ($s): string {
            return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        };
        $pieces = Blocks::blankPieces($b['text']);
        $bank = [];
        foreach ($pieces as $p) {
            if (isset($p['answers'])) {
                $bank[$p['answers'][0]] = true;
            }
        }
        $bank = array_keys($bank);
        usort($bank, static function ($a, $c) { return strcmp(md5($a), md5($c)); });
        $n = 0;
        $html = '';
        foreach ($pieces as $p) {
            if (isset($p['text'])) {
                $html .= $e($p['text']);
                continue;
            }
            ++$n;
            $label = str_replace('{n}', (string)$n, $labels['blank']);
            if ($b['choose']) {
                $html .= '<select class="cc-blank" data-answers="' . $e(implode('|', $p['answers'])) . '" aria-label="' . $e($label) . '"><option value="">' . $e($labels['choose']) . '</option>'
                    . implode('', array_map(static function ($w) use ($e) { return '<option>' . $e($w) . '</option>'; }, $bank)) . '</select>';
            } else {
                $width = max(4, min(30, max(array_map('mb_strlen', $p['answers'])) + 2));
                $html .= '<input type="text" class="cc-blank" data-answers="' . $e(implode('|', $p['answers'])) . '" size="' . $width . '" autocomplete="off" autocapitalize="off" spellcheck="false" aria-label="' . $e($label) . '">';
            }
        }

        return '<div class="cc-act cc-blanks" data-cc-activity="blanks"' . self::actAttributes($labels) . '>' . ($b['title'] !== '' ? '<p class="cc-act-title">' . $e($b['title']) . '</p>' : '')
            . '<p class="cc-act-text">' . str_replace("\n\n", '</p><p class="cc-act-text">', str_replace("\n", '<br>', $html)) . '</p></div>';
    }

    private static function video(array $b, callable $url, array $labels): string
    {
        $e = static function ($s): string {
            return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        };
        $caption = $b['caption'] !== '' ? '<figcaption>' . $e($b['caption']) . '</figcaption>' : '';
        if ($b['source'] === 'upload') {
            $src = $url('video', $b['key']);
            if ($src === null) {
                return '';
            }

            return '<figure class="cc-figure cc-video"><video controls preload="metadata" playsinline src="' . $e($src) . '">' . $e($labels['video_unsupported']) . '</video>' . $caption . '</figure>';
        }
        $title = $b['title'] !== '' ? $b['title'] : 'Video';
        if ($b['provider'] === 'youtube') {
            $src = 'https://www.youtube-nocookie.com/embed/' . $b['vid'];
        } elseif ($b['provider'] === 'vimeo') {
            $src = 'https://player.vimeo.com/video/' . $b['vid'];
        } else {
            return '';
        }

        return '<figure class="cc-figure cc-video"><div class="cc-embed"><iframe src="' . $e($src) . '" title="' . $e($title) . '" loading="lazy" allowfullscreen allow="encrypted-media; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>' . $caption . '</figure>';
    }

    /** the stylesheet of a lesson page (no script is needed for any block; the three activities are filled in by assets/cc-activities.js, and are plain fields without it) */
    public static function css(): string
    {
        // the file of the plugin is the one source of the look of a lesson (the page of a lesson and the LMS both use it); the stylesheet below is only a fallback
        $css = @file_get_contents(dirname(__DIR__, 2) . '/assets/cc-lesson.css');

        return is_string($css) && $css !== '' ? $css : self::builtInCss();
    }

    /** the stylesheet written in the code: used only when assets/cc-lesson.css cannot be read */
    private static function builtInCss(): string
    {
        $tabs = '';
        for ($i = 1; $i <= Blocks::MAX_TABS; ++$i) {
            $tabs .= ".cc-lesson .cc-tabs>input:nth-of-type($i):checked~.cc-panels>.cc-panel:nth-child($i){display:block}"
                . ".cc-lesson .cc-tabs>input:nth-of-type($i):checked~.cc-tabbar>label:nth-child($i){background:var(--cc-accent);color:#fff;border-color:var(--cc-accent)}"
                . ".cc-lesson .cc-tabs>input:nth-of-type($i):focus-visible~.cc-tabbar>label:nth-child($i){outline:3px solid var(--cc-focus);outline-offset:2px}";
        }

        return '.cc-lesson{--cc-accent:var(--color-primary,#1f6f3d);--cc-line:#d9e1dc;--cc-soft:#f3f7f4;--cc-ink:#1f2a24;--cc-focus:#1b5fcf;max-width:860px;margin:0 auto;color:var(--cc-ink);line-height:1.65;font-size:17px}'
            . '.cc-lesson *{box-sizing:border-box}'
            . '.cc-lesson .cc-h{margin:1.6em 0 .5em;line-height:1.25}.cc-lesson h2.cc-h{font-size:1.6em}.cc-lesson h3.cc-h{font-size:1.25em}'
            . '.cc-lesson .cc-p,.cc-lesson .cc-list{margin:0 0 1.1em}.cc-lesson .cc-list li{margin:.25em 0}'
            . '.cc-lesson .cc-quote{margin:1.4em 0;padding:.4em 1.2em;border-left:5px solid var(--cc-accent);font-size:1.15em;font-style:italic;background:var(--cc-soft);border-radius:0 8px 8px 0}.cc-lesson .cc-quote cite{display:block;font-size:.85em;font-style:normal;opacity:.75;margin-bottom:.6em}'
            . '.cc-lesson .cc-divider{border:0;border-top:2px solid var(--cc-line);margin:2em 0}'
            . '.cc-lesson .cc-callout{margin:1.4em 0;padding:.9em 1.2em;border-radius:10px;border-left:6px solid #2d6cdf;background:#eaf1fd}.cc-lesson .cc-callout p{margin:0}'
            . '.cc-lesson .cc-tip{border-color:#1f8a4c;background:#e6f5ec}.cc-lesson .cc-warning{border-color:#d98a00;background:#fff3dc}.cc-lesson .cc-success{border-color:#1f8a4c;background:#e1f6e8}'
            . '.cc-lesson .cc-actions{margin:1.2em 0}.cc-lesson .cc-button,.cc-lesson .cc-file{display:inline-block;padding:.65em 1.3em;border-radius:8px;background:var(--cc-accent);color:#fff!important;text-decoration:none;font-weight:600}.cc-lesson .cc-file{background:var(--cc-soft);color:var(--cc-ink)!important;border:1px solid var(--cc-line)}'
            . '.cc-lesson .cc-figure{margin:1.4em auto}.cc-lesson .cc-figure img,.cc-lesson .cc-figure video{display:block;width:100%;height:auto;border-radius:10px}.cc-lesson .cc-figure figcaption{margin-top:.5em;font-size:.88em;opacity:.8;text-align:center}'
            . '.cc-lesson .cc-size-wide{max-width:100%}.cc-lesson .cc-size-medium{max-width:70%}.cc-lesson .cc-size-small{max-width:40%}'
            . '.cc-lesson .cc-embed{position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:10px;background:#000}.cc-lesson .cc-embed iframe{position:absolute;inset:0;width:100%;height:100%;border:0}'
            . '.cc-lesson .cc-imagetext{display:flex;gap:1.4em;align-items:center;margin:1.4em 0}.cc-lesson .cc-imagetext.cc-side-right{flex-direction:row-reverse}.cc-lesson .cc-it-image{flex:0 0 42%}.cc-lesson .cc-it-image img{display:block;width:100%;height:auto;border-radius:10px}.cc-lesson .cc-it-text{flex:1}.cc-lesson .cc-it-text p{margin:0}'
            . '.cc-lesson .cc-headpic{display:flex;gap:1.4em;align-items:center;margin:1.6em 0 .6em}.cc-lesson .cc-headpic.cc-side-right{flex-direction:row-reverse}.cc-lesson .cc-hp-image{flex:0 0 26%}.cc-lesson .cc-hp-image img{display:block;width:100%;height:auto;border-radius:10px}.cc-lesson .cc-hp-text{flex:1}.cc-lesson .cc-hp-text .cc-h{margin:0}'
            . '@media (max-width:640px){.cc-lesson .cc-headpic,.cc-lesson .cc-headpic.cc-side-right{flex-direction:column;align-items:flex-start}.cc-lesson .cc-hp-image{flex:none;width:100%}}'
            . '.cc-lesson .cc-imagetext.cc-side-center{flex-direction:column;align-items:stretch}.cc-lesson .cc-imagetext.cc-side-center .cc-it-image{flex:none;width:min(100%,560px);align-self:center}.cc-lesson .cc-imagetext.cc-side-center .cc-it-text{width:100%}'
            . '.cc-lesson .cc-columns{display:grid;gap:1.4em;margin:1.4em 0}.cc-lesson .cc-cols-2{grid-template-columns:repeat(2,1fr)}.cc-lesson .cc-cols-3{grid-template-columns:repeat(3,1fr)}.cc-lesson .cc-col p{margin:0}'
            . '.cc-lesson .cc-accordion{margin:1.4em 0;border:1px solid var(--cc-line);border-radius:10px;overflow:hidden}.cc-lesson .cc-item+.cc-item{border-top:1px solid var(--cc-line)}.cc-lesson .cc-item summary{cursor:pointer;padding:.9em 1.2em;font-weight:600;background:var(--cc-soft);list-style:none}.cc-lesson .cc-item summary::-webkit-details-marker{display:none}.cc-lesson .cc-item summary::after{content:"+";float:right;font-weight:400}.cc-lesson .cc-item[open] summary::after{content:"−"}.cc-lesson .cc-item-body{padding:.4em 1.2em 1em}.cc-lesson .cc-item-body p{margin:.5em 0 0}'
            . '.cc-lesson .cc-steps{list-style:none;margin:1.4em 0;padding:0;counter-reset:none}.cc-lesson .cc-steps li{display:flex;gap:1em;padding:0 0 1.2em;position:relative}.cc-lesson .cc-steps li:not(:last-child)::before{content:"";position:absolute;left:1.05em;top:2.3em;bottom:0;border-left:2px solid var(--cc-line)}.cc-lesson .cc-step-n{flex:0 0 2.2em;height:2.2em;border-radius:50%;background:var(--cc-accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700}.cc-lesson .cc-steps p{margin:.2em 0 0}'
            . '.cc-lesson .cc-tabs{margin:1.4em 0}.cc-lesson .cc-tabs>input{position:absolute;opacity:0;width:1px;height:1px}.cc-lesson .cc-tabbar{display:flex;flex-wrap:wrap;gap:.4em;margin-bottom:.6em}.cc-lesson .cc-tabbar label{cursor:pointer;padding:.5em 1.1em;border:1px solid var(--cc-line);border-radius:999px;background:#fff;font-weight:600}.cc-lesson .cc-panel{display:none;padding:1em 1.2em;border:1px solid var(--cc-line);border-radius:10px;background:var(--cc-soft)}.cc-lesson .cc-panel p{margin:0}'
            . $tabs
            . '.cc-lesson .cc-flipcards{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:1em;margin:1.4em 0}.cc-lesson .cc-flip{display:block;position:relative;min-height:130px;padding:1.1em;border:1px solid var(--cc-line);border-radius:12px;background:var(--cc-soft);cursor:pointer;font-weight:600;text-align:center}.cc-lesson .cc-flip input{position:absolute;opacity:0;width:1px;height:1px}.cc-lesson .cc-flip-back{display:none;font-weight:400}.cc-lesson .cc-flip input:checked~.cc-flip-front{display:none}.cc-lesson .cc-flip input:checked~.cc-flip-back{display:block}.cc-lesson .cc-flip:has(input:checked){background:var(--cc-accent);color:#fff;border-color:var(--cc-accent)}.cc-lesson .cc-flip:has(input:focus-visible){outline:3px solid var(--cc-focus);outline-offset:2px}'
            . '.cc-lesson .cc-check{margin:1.6em 0;padding:1.1em 1.3em;border:1px solid var(--cc-line);border-radius:12px;background:#fff}.cc-lesson .cc-check-tag{margin:0 0 .4em;font-size:.8em;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--cc-accent)}.cc-lesson .cc-q{margin:0 0 .6em;font-weight:600}.cc-lesson .cc-check ul{list-style:none;margin:0 0 .8em;padding:0}.cc-lesson .cc-check li{margin:.35em 0}.cc-lesson .cc-check label{cursor:pointer}.cc-lesson .cc-answer summary{cursor:pointer;font-weight:600;color:var(--cc-accent)}.cc-lesson .cc-answer p{margin:.5em 0 0}'
            . '.cc-lesson .cc-act{margin:1.6em 0;padding:1.1em 1.3em;border:1px solid var(--cc-line);border-radius:12px;background:#fff}.cc-lesson .cc-act-title{margin:0 0 .6em;font-weight:600}.cc-lesson .cc-act-text{margin:.4em 0;line-height:2.1}'
            . '.cc-lesson .cc-blank{font:inherit;color:inherit;padding:.15em .45em;margin:0 .15em;border:0;border-bottom:2px solid var(--cc-accent);border-radius:4px 4px 0 0;background:var(--cc-soft);max-width:100%}.cc-lesson select.cc-blank{padding-right:.2em}'
            . '.cc-lesson .cc-blank.is-right,.cc-lesson .cc-pick.is-right{border-color:#1b7f3b;background:#e6f4ea}.cc-lesson .cc-blank.is-wrong,.cc-lesson .cc-pick.is-wrong{border-color:#b3261e;background:#fdecea}'
            . '.cc-lesson .cc-sort-list{list-style:none;margin:0;padding:0;counter-reset:cc-sort}.cc-lesson .cc-sort-list li{display:flex;align-items:center;gap:.7em;margin:.45em 0;padding:.65em .9em;border:1px solid var(--cc-line);border-radius:10px;background:var(--cc-soft);counter-increment:cc-sort}'
            . '.cc-lesson .cc-sort-list li::before{content:counter(cc-sort);flex:0 0 1.9em;height:1.9em;border-radius:50%;background:var(--cc-accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.9em}'
            . '.cc-lesson .cc-sort-list li.is-right{border-color:#1b7f3b;background:#e6f4ea}.cc-lesson .cc-sort-list li.is-wrong{border-color:#b3261e;background:#fdecea}.cc-lesson .cc-sort-text{flex:1 1 auto}'
            . '.cc-lesson .cc-move{flex:0 0 auto;min-width:2.2em;min-height:2.2em;padding:0;border:1px solid var(--cc-line);border-radius:8px;background:#fff;color:var(--cc-ink);font:inherit;cursor:pointer}.cc-lesson .cc-move:disabled{opacity:.35;cursor:default}'
            . '.cc-lesson .cc-match-table{width:100%;border-collapse:collapse}.cc-lesson .cc-match-table th{width:45%;padding:.5em .8em .5em 0;text-align:left;font-weight:600;vertical-align:middle}.cc-lesson .cc-match-table td{padding:.35em 0}.cc-lesson .cc-pick{width:100%;font:inherit;padding:.5em .6em;border:2px solid var(--cc-line);border-radius:8px;background:#fff;color:inherit}'
            . '.cc-lesson .cc-act-bar{display:flex;flex-wrap:wrap;align-items:center;gap:.7em;margin-top:1em}.cc-lesson .cc-act-btn{padding:.55em 1.2em;border-radius:8px;border:1px solid var(--cc-accent);background:var(--cc-accent);color:#fff;font:inherit;font-weight:600;cursor:pointer}.cc-lesson .cc-act-btn.is-quiet{background:#fff;color:var(--cc-accent)}'
            . '.cc-lesson .cc-act-btn:focus-visible,.cc-lesson .cc-move:focus-visible,.cc-lesson .cc-blank:focus-visible,.cc-lesson .cc-pick:focus-visible{outline:3px solid var(--cc-focus);outline-offset:2px}.cc-lesson .cc-act-result{margin:0;font-weight:600}.cc-lesson .cc-act-result.is-done{color:#1b7f3b}'
            . '@media (max-width:640px){.cc-lesson .cc-imagetext,.cc-lesson .cc-imagetext.cc-side-right{flex-direction:column}.cc-lesson .cc-it-image{flex:none;width:100%}.cc-lesson .cc-cols-2,.cc-lesson .cc-cols-3{grid-template-columns:1fr}.cc-lesson .cc-size-medium,.cc-lesson .cc-size-small{max-width:100%}}';
    }
}
