<?php

namespace Plugin\CourseCreator\Scorm\Package;

/**
 * The start page of one lesson of a package. The page is made from fixed templates: the only things that vary are values this
 * class escapes (the title, file names it was given in a safe form) and HTML that the converters produced from escaped text.
 * No script comes from an uploaded file. The page includes ../shared/scorm-runtime.js, which talks to the LMS.
 */
final class ScoPage
{
    public const MODE_MEDIA = 'media';
    public const MODE_PAGES = 'pages';
    public const MODE_SCROLL = 'scroll';
    public const MODE_CONFIRM = 'confirm';
    public const MODE_GLANCE = 'glance';

    private const LABELS = [
        'progress' => 'Watched {percent}%',
        'done' => 'Completed',
        'page' => '{n} of {total}',
        'scroll' => 'Scroll to the end to complete this lesson',
        'wait' => 'Please read the document ({s})',
        'finish' => 'I have finished reading',
        'previous' => 'Previous',
        'next' => 'Next',
        'start' => 'Start course',
        'exit' => 'Exit course',
        'lessons' => 'Lessons',
        'resume' => 'Resume course',
        'restart' => 'Start again',
        'locked' => 'Finish this lesson to unlock the next one',
    ];

    private const MIME = [
        'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'wav' => 'audio/wav', 'aac' => 'audio/aac',
    ];

    /**
     * @param array $item  title; mode; for media: video (bool), media (file name under media/); for pages: pages (list of
     *                     [html] or [image] entries); for scroll: html; for confirm: pdf (file name under media/); for glance: image
     * @param array $options version ("1.2" or "2004"), threshold (percent), minSeconds
     */
    public static function render(array $item, array $options): string
    {
        $config = [
            'mode' => $item['mode'],
            'version' => $options['version'] === '2004' ? '2004' : '1.2',
            'threshold' => (int)($options['threshold'] ?? 100),
            'minSeconds' => (int)($options['minSeconds'] ?? 0),
            'activityPass' => 80,
            // the next lesson stays locked until this one is completed (the LMS keeps the menu in step with prerequisites in the manifest)
            'lock' => !empty($options['lock']),
            // cover = the first page (its button says Start course); outro = the last page
            'role' => in_array($item['role'] ?? '', ['cover', 'outro'], true) ? $item['role'] : '',
            'labels' => self::LABELS,
        ];
        $title = self::e($item['title']);
        $body = self::body($item);

        return "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n"
            . "<title>{$title}</title>\n<link rel=\"stylesheet\" href=\"../shared/sco.css\">\n</head>\n<body class=\"mode-" . self::e($item['mode']) . "\">\n"
            . "<header class=\"sco-head\"><h1>{$title}</h1></header>\n<main class=\"sco-main\">\n{$body}\n</main>\n"
            . "<footer class=\"sco-foot\" id=\"sco-progress\"><div class=\"sco-track\"><div id=\"sco-bar\"></div></div><span id=\"sco-status\" role=\"status\" aria-live=\"polite\" aria-atomic=\"true\"></span></footer>\n"
            . '<script type="application/json" id="sco-config">' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . "</script>\n"
            . (strpos($body, 'data-cc-activity') !== false ? "<script src=\"../shared/cc-activities.js\"></script>\n" : '')
            . "<script src=\"../shared/scorm-runtime.js\"></script>\n</body>\n</html>\n";
    }

    private static function body(array $item): string
    {
        switch ($item['mode']) {
            case self::MODE_MEDIA:
                $name = self::e($item['media']);
                $mime = self::MIME[strtolower((string)pathinfo($item['media'], PATHINFO_EXTENSION))] ?? 'application/octet-stream';
                $tag = !empty($item['video']) ? 'video' : 'audio';

                return "<{$tag} id=\"sco-media\" class=\"sco-{$tag}\" controls preload=\"metadata\" playsinline controlsList=\"nodownload\"><source src=\"media/{$name}\" type=\"{$mime}\">Your browser cannot play this file.</{$tag}>";
            case self::MODE_PAGES:
                $html = '<nav class="sco-nav"><button type="button" id="sco-prev">&lsaquo; Previous</button><span id="sco-counter"></span><button type="button" id="sco-next">Next &rsaquo;</button></nav>';
                foreach ($item['pages'] as $i => $page) {
                    $html .= '<section class="sco-page" style="display:none">';
                    if (isset($page['image'])) {
                        $html .= '<img class="sco-fit" src="' . self::e($page['image']) . '" alt="Page ' . ($i + 1) . '">';
                    } else {
                        $html .= '<h2>' . self::e($page['title']) . '</h2>' . $page['html'];
                    }
                    $html .= '</section>';
                }

                return $html;
            case self::MODE_SCROLL:
                // the cover opens with the title of the course, before its description and objectives
                $cover = ($item['role'] ?? '') === 'cover' && (string)($item['cover'] ?? '') !== ''
                    ? '<div class="sco-cover"><p class="sco-kicker">Course</p><p class="sco-cover-title">' . self::e((string)$item['cover']) . '</p></div>' : '';

                return '<article class="sco-doc">' . $cover . $item['html'] . '</article><div id="sco-end"></div>';
            case self::MODE_CONFIRM:
                $name = self::e($item['media']);

                return '<object class="sco-pdf" data="media/' . $name . '" type="application/pdf"><p>Your browser cannot show this PDF here.</p></object>'
                    . '<p class="sco-open"><a href="media/' . $name . '" target="_blank" rel="noopener">Open the PDF in a new window</a></p>'
                    . '<p><button type="button" id="sco-finish"></button></p>';
            case self::MODE_GLANCE:
                return '<img class="sco-fit" src="media/' . self::e($item['media']) . '" alt="' . self::e($item['title']) . '">';
        }

        return '';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
