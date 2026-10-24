<?php

namespace Plugin\CourseCreator\Blocks;

/**
 * The blocks a lesson is made of, as the editor sends them and as a draft keeps them. Whatever arrives is rebuilt from scratch: a block of a kind that
 * does not exist is dropped, each field of a known kind is cut to its size and checked against its list of allowed values, a piece of formatted text
 * goes through InlineHtml, a picture, video or file is only used when the draft really has it (by its key), and a video link is only kept as
 * "YouTube or Vimeo, and this identifier" (an address typed by an author is never put into a page). A half-made block (a question with one answer, a
 * button with no address) is kept, so that autosave does not take an author's work away; the renderer leaves it out of the lesson and problems() says
 * what is missing. Pure functions, no database.
 *
 *   each block: id, type, and the fields of its type (see TYPES)
 */
final class Blocks
{
    public const MAX_BLOCKS = 60;
    public const MAX_ITEMS = 12;
    public const MAX_TABS = 8;
    public const MAX_CARDS = 8;
    public const MAX_OPTIONS = 6;
    public const MAX_TEXT = 6000;
    public const MAX_BLANKS = 20;
    public const MAX_SORT = 10;
    public const MAX_PAIRS = 8;

    /** the kinds of block, each with its name as the editor shows it (English; the editor translates it) */
    public const TYPES = [
        'heading' => 'Heading', 'text' => 'Text', 'list' => 'List', 'quote' => 'Quote', 'divider' => 'Divider', 'callout' => 'Callout', 'button' => 'Button',
        'image' => 'Image', 'imagetext' => 'Image and text', 'video' => 'Video', 'file' => 'File to download',
        'columns' => 'Columns', 'accordion' => 'Accordion', 'tabs' => 'Tabs', 'flipcards' => 'Flip cards', 'steps' => 'Process steps', 'check' => 'Knowledge check',
        'blanks' => 'Fill in the blanks', 'sort' => 'Put in order', 'match' => 'Match pairs',
    ];

    public const TONES = ['info', 'tip', 'warning', 'success'];
    public const SIZES = ['full', 'wide', 'medium', 'small'];

    /**
     * @param mixed $raw   the blocks as sent (a list of arrays)
     * @param array $media the pictures, videos and files the draft has: ['image' => [keys], 'video' => [keys], 'file' => [keys]]
     *
     * @return array[] the blocks, made safe
     */
    public static function normalize($raw, array $media = []): array
    {
        $out = [];
        $ids = [];
        foreach (is_array($raw) ? array_values($raw) : [] as $block) {
            if (!is_array($block)) {
                continue;
            }
            $clean = self::block($block, $media);
            if ($clean === null) {
                continue;
            }
            // one id each: the editor and the tabs of a page rely on it
            while (isset($ids[$clean['id']])) {
                $clean['id'] = self::newId();
            }
            $ids[$clean['id']] = true;
            $out[] = $clean;
            if (count($out) >= self::MAX_BLOCKS) {
                break;
            }
        }

        return $out;
    }

    public static function newId(): string
    {
        return bin2hex(random_bytes(4));
    }

    public static function validId($id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{8}$/', $id) === 1;
    }

    /** @return array|null the block made safe, or null when its kind is not known */
    public static function block(array $b, array $media = []): ?array
    {
        $type = is_string($b['type'] ?? null) ? $b['type'] : '';
        if (!isset(self::TYPES[$type])) {
            return null;
        }
        $out = ['id' => self::validId($b['id'] ?? null) ? $b['id'] : self::newId(), 'type' => $type];
        $has = static function (string $kind, $key) use ($media): bool {
            return is_string($key) && in_array($key, $media[$kind] ?? [], true);
        };
        switch ($type) {
            case 'heading':
                $out['text'] = self::line($b['text'] ?? '', 160);
                $out['level'] = (int)($b['level'] ?? 2) === 3 ? 3 : 2;
                // a heading may have a picture beside it, on the left or on the right; a heading without one has none of these fields
                if (in_array($b['side'] ?? '', ['left', 'right'], true) && $has('image', $b['key'] ?? null)) {
                    $out['side'] = $b['side'];
                    $out['key'] = $b['key'];
                    $out['alt'] = self::line($b['alt'] ?? '', 200);
                }
                break;
            case 'text':
                $out['html'] = InlineHtml::clean($b['html'] ?? '', self::MAX_TEXT);
                break;
            case 'list':
                $out['style'] = ($b['style'] ?? '') === 'number' ? 'number' : 'bullet';
                $out['items'] = self::htmlList($b['items'] ?? [], 20, 400);
                break;
            case 'quote':
                $out['html'] = InlineHtml::clean($b['html'] ?? '', 800);
                $out['cite'] = self::line($b['cite'] ?? '', 120);
                break;
            case 'divider':
                break;
            case 'callout':
                $out['tone'] = in_array($b['tone'] ?? '', self::TONES, true) ? $b['tone'] : 'info';
                $out['html'] = InlineHtml::clean($b['html'] ?? '', 1500);
                break;
            case 'button':
                $out['label'] = self::line($b['label'] ?? '', 60);
                $out['url'] = InlineHtml::url($b['url'] ?? '') ?? '';
                break;
            case 'image':
                $out['key'] = $has('image', $b['key'] ?? null) ? $b['key'] : '';
                $out['alt'] = self::line($b['alt'] ?? '', 200);
                $out['caption'] = self::line($b['caption'] ?? '', 200);
                $out['size'] = in_array($b['size'] ?? '', self::SIZES, true) ? $b['size'] : 'full';
                break;
            case 'imagetext':
                $out['key'] = $has('image', $b['key'] ?? null) ? $b['key'] : '';
                $out['alt'] = self::line($b['alt'] ?? '', 200);
                $out['side'] = in_array($b['side'] ?? '', ['left', 'right', 'center'], true) ? $b['side'] : 'left';
                $out['html'] = InlineHtml::clean($b['html'] ?? '', 2500);
                break;
            case 'video':
                $out += self::video($b, $has);
                $out['title'] = self::line($b['title'] ?? '', 120);
                $out['caption'] = self::line($b['caption'] ?? '', 200);
                break;
            case 'file':
                $out['key'] = $has('file', $b['key'] ?? null) ? $b['key'] : '';
                $out['name'] = self::line($b['name'] ?? '', 80);
                break;
            case 'columns':
                $count = (int)($b['count'] ?? 2) === 3 ? 3 : 2;
                $cols = array_values(is_array($b['cols'] ?? null) ? $b['cols'] : []);
                $out['count'] = $count;
                $out['cols'] = [];
                for ($i = 0; $i < $count; ++$i) {
                    $out['cols'][] = InlineHtml::clean($cols[$i] ?? '', 1500);
                }
                break;
            case 'accordion':
            case 'steps':
                $out['items'] = self::titled($b['items'] ?? [], self::MAX_ITEMS, 1500);
                break;
            case 'tabs':
                $out['items'] = self::titled($b['items'] ?? [], self::MAX_TABS, 2500);
                break;
            case 'flipcards':
                $out['cards'] = [];
                foreach (array_slice(self::arrays($b['cards'] ?? []), 0, self::MAX_CARDS) as $card) {
                    $out['cards'][] = ['front' => InlineHtml::clean($card['front'] ?? '', 300), 'back' => InlineHtml::clean($card['back'] ?? '', 600)];
                }
                break;
            case 'check':
                $out['question'] = InlineHtml::clean($b['question'] ?? '', 600);
                $out['options'] = [];
                foreach (array_slice(self::arrays($b['options'] ?? []), 0, self::MAX_OPTIONS) as $option) {
                    $out['options'][] = ['text' => self::line($option['text'] ?? '', 200), 'correct' => !empty($option['correct']) && $option['correct'] !== 'false' && $option['correct'] !== '0'];
                }
                $out['explanation'] = InlineHtml::clean($b['explanation'] ?? '', 1000);
                break;
            case 'blanks':
                $out['title'] = self::line($b['title'] ?? '', 160);
                $out['text'] = self::lines($b['text'] ?? '', 1500);
                $out['choose'] = !empty($b['choose']) && $b['choose'] !== 'false' && $b['choose'] !== '0';
                break;
            case 'sort':
                $out['title'] = self::line($b['title'] ?? '', 160);
                $out['items'] = [];
                foreach (array_slice(array_values(is_array($b['items'] ?? null) ? $b['items'] : []), 0, self::MAX_SORT) as $item) {
                    $out['items'][] = self::line($item, 200);
                }
                break;
            case 'match':
                $out['title'] = self::line($b['title'] ?? '', 160);
                $out['pairs'] = [];
                foreach (array_slice(self::arrays($b['pairs'] ?? []), 0, self::MAX_PAIRS) as $pair) {
                    $out['pairs'][] = ['left' => self::line($pair['left'] ?? '', 120), 'right' => self::line($pair['right'] ?? '', 120)];
                }
                break;
        }

        return $out;
    }

    /**
     * A text with blanks, cut into pieces. A blank is the answer between asterisks, "*Paris*"; several accepted answers are separated by a slash, "*colour/color*";
     * a literal asterisk is written "\*". At most MAX_BLANKS blanks are read; text after the last one is kept as text.
     *
     * @return array[] pieces: ['text' => string] or ['answers' => string[]] (the first answer is the one shown as the right one)
     */
    public static function blankPieces(string $text): array
    {
        $out = [];
        $at = 0;
        $blanks = 0;
        $literal = static function (string $t): string {
            return str_replace('\\*', '*', $t);
        };
        if (preg_match_all('/(?<!\\\\)\*(?=\S)([^*\n]{1,120}?)(?<=\S)\*/u', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $answers = array_values(array_filter(array_map('trim', explode('/', $hit[1][0])), static function ($a) { return $a !== ''; }));
                if (!$answers || $blanks >= self::MAX_BLANKS) {
                    continue;
                }
                $before = substr($text, $at, $hit[0][1] - $at);
                if ($before !== '') {
                    $out[] = ['text' => $literal($before)];
                }
                $out[] = ['answers' => array_slice($answers, 0, 5)];
                $at = $hit[0][1] + strlen($hit[0][0]);
                ++$blanks;
            }
        }
        $rest = substr($text, $at);
        if ($rest !== '') {
            $out[] = ['text' => $literal($rest)];
        }

        return $out;
    }

    /** the number of blanks in a text with blanks */
    public static function countBlanks(string $text): int
    {
        return count(array_filter(self::blankPieces($text), static function ($p) { return isset($p['answers']); }));
    }

    /** What each block still needs before it shows in the lesson: a list of [block id, short reason in English]. */
    public static function problems(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            $why = self::missing($b);
            if ($why !== null) {
                $out[] = [$b['id'], $why];
            }
        }

        return $out;
    }

    /** @return string|null why a block is left out of the lesson (null when it is complete) */
    public static function missing(array $b): ?string
    {
        switch ($b['type'] ?? '') {
            case 'heading':
                return ($b['text'] ?? '') === '' ? 'It has no text.' : null;
            case 'text':
            case 'callout':
            case 'quote':
                return InlineHtml::text((string)($b['html'] ?? '')) === '' ? 'It has no text.' : null;
            case 'list':
                return empty($b['items']) ? 'It has no items.' : null;
            case 'button':
                return ($b['label'] ?? '') === '' || ($b['url'] ?? '') === '' ? 'It needs a label and an address (http or https).' : null;
            case 'image':
                return ($b['key'] ?? '') === '' ? 'No picture has been added.' : null;
            case 'imagetext':
                return ($b['key'] ?? '') === '' ? 'No picture has been added.' : null;
            case 'video':
                return ($b['source'] ?? '') === 'upload' ? (($b['key'] ?? '') === '' ? 'No video has been uploaded.' : null) : (($b['vid'] ?? '') === '' || ($b['provider'] ?? '') === '' ? 'Paste a YouTube or Vimeo link.' : null);
            case 'file':
                return ($b['key'] ?? '') === '' ? 'No file has been added.' : null;
            case 'columns':
                return InlineHtml::text(implode(' ', $b['cols'] ?? [])) === '' ? 'It has no text.' : null;
            case 'accordion':
            case 'steps':
            case 'tabs':
                return empty($b['items']) ? 'It has no items.' : null;
            case 'flipcards':
                return empty($b['cards']) ? 'It has no cards.' : null;
            case 'check':
                $correct = 0;
                $texts = 0;
                foreach ($b['options'] ?? [] as $o) {
                    $texts += $o['text'] !== '' ? 1 : 0;
                    $correct += $o['text'] !== '' && $o['correct'] ? 1 : 0;
                }
                if (InlineHtml::text((string)($b['question'] ?? '')) === '') {
                    return 'It has no question.';
                }

                return $texts < 2 || $correct < 1 ? 'It needs at least two answers, one of them correct.' : null;
            case 'blanks':
                return self::countBlanks((string)($b['text'] ?? '')) < 1 ? 'Mark at least one blank with asterisks, like *this*.' : null;
            case 'sort':
                return count(array_filter($b['items'] ?? [], static function ($i) { return $i !== ''; })) < 2 ? 'Add at least two steps.' : null;
            case 'match':
                return count(array_filter($b['pairs'] ?? [], static function ($p) { return $p['left'] !== '' && $p['right'] !== ''; })) < 2 ? 'Add at least two pairs, each with both sides.' : null;
        }

        return null;
    }

    /** The keys of the pictures, videos and files the blocks use: ['image' => [...], 'video' => [...], 'file' => [...]]. */
    public static function usedMedia(array $blocks): array
    {
        $used = ['image' => [], 'video' => [], 'file' => []];
        foreach ($blocks as $b) {
            $key = (string)($b['key'] ?? '');
            if ($key === '') {
                continue;
            }
            if (in_array($b['type'], ['image', 'imagetext', 'heading'], true)) {
                $used['image'][] = $key;
            } elseif ($b['type'] === 'video' && ($b['source'] ?? '') === 'upload') {
                $used['video'][] = $key;
            } elseif ($b['type'] === 'file') {
                $used['file'][] = $key;
            }
        }

        return array_map('array_values', array_map('array_unique', $used));
    }

    /** The lesson as plain text (for the text search, the practice test and the course help that read lessons). */
    public static function plainText(array $blocks): string
    {
        $parts = [];
        foreach ($blocks as $b) {
            if (self::missing($b) !== null) {
                continue;
            }
            switch ($b['type']) {
                case 'heading':
                    $parts[] = '## ' . $b['text'];
                    break;
                case 'text':
                case 'callout':
                case 'quote':
                    $parts[] = InlineHtml::text($b['html']);
                    break;
                case 'imagetext':
                    $parts[] = InlineHtml::text($b['html']);
                    break;
                case 'list':
                    $parts[] = implode("\n", array_map(static function ($i) { return '- ' . InlineHtml::text($i); }, $b['items']));
                    break;
                case 'columns':
                    $parts[] = InlineHtml::text(implode(' ', $b['cols']));
                    break;
                case 'accordion':
                case 'steps':
                case 'tabs':
                    foreach ($b['items'] as $item) {
                        $parts[] = '### ' . $item['title'] . "\n" . InlineHtml::text($item['html']);
                    }
                    break;
                case 'flipcards':
                    foreach ($b['cards'] as $card) {
                        $parts[] = InlineHtml::text($card['front']) . ': ' . InlineHtml::text($card['back']);
                    }
                    break;
                case 'blanks':
                    $parts[] = trim(($b['title'] !== '' ? $b['title'] . "\n" : '') . implode('', array_map(static function ($p) { return $p['text'] ?? $p['answers'][0]; }, self::blankPieces($b['text']))));
                    break;
                case 'sort':
                    $parts[] = trim(($b['title'] !== '' ? $b['title'] . "\n" : '') . implode("\n", array_map(static function ($i, $n) { return ($n + 1) . '. ' . $i; }, array_filter($b['items'], static function ($i) { return $i !== ''; }), array_keys(array_filter($b['items'], static function ($i) { return $i !== ''; })))));
                    break;
                case 'match':
                    $parts[] = trim(($b['title'] !== '' ? $b['title'] . "\n" : '') . implode("\n", array_map(static function ($p) { return $p['left'] . ' - ' . $p['right']; }, array_filter($b['pairs'], static function ($p) { return $p['left'] !== '' && $p['right'] !== ''; }))));
                    break;
                case 'check':
                    $parts[] = InlineHtml::text($b['question']) . "\n" . implode("\n", array_map(static function ($o) { return '- ' . $o['text'] . ($o['correct'] ? ' (correct)' : ''); }, array_filter($b['options'], static function ($o) { return $o['text'] !== ''; })));
                    break;
            }
        }

        return implode("\n\n", array_filter($parts, static function ($p) { return trim((string)$p) !== ''; }));
    }

    /** The blocks of a lesson written as plain text (what the AI wrote, or an older draft): headings, lists and paragraphs. */
    public static function fromText(string $text): array
    {
        $blocks = [];
        foreach (\Plugin\CourseCreator\Draft\LessonHtml::blocks($text) as $html) {
            if (strpos($html, '<h3>') === 0) {
                $blocks[] = ['id' => self::newId(), 'type' => 'heading', 'text' => InlineHtml::text($html), 'level' => 2];
            } elseif (strpos($html, '<ul>') === 0) {
                preg_match_all('#<li>(.*?)</li>#s', $html, $m);
                $blocks[] = ['id' => self::newId(), 'type' => 'list', 'style' => 'bullet', 'items' => array_map(static function ($i) { return InlineHtml::clean($i, 400); }, $m[1])];
            } else {
                $blocks[] = ['id' => self::newId(), 'type' => 'text', 'html' => InlineHtml::clean(substr($html, 3, -4), self::MAX_TEXT)];
            }
        }

        return self::normalize($blocks);
    }

    /** a video: a file the draft has, or a YouTube / Vimeo link kept as provider and identifier only */
    private static function video(array $b, callable $has): array
    {
        if (($b['source'] ?? '') === 'upload') {
            return ['source' => 'upload', 'key' => $has('video', $b['key'] ?? null) ? $b['key'] : ''];
        }
        $link = self::videoLink((string)($b['url'] ?? ''));
        if ($link === null && is_string($b['provider'] ?? null) && is_string($b['vid'] ?? null)) {
            $link = self::videoId($b['provider'], $b['vid']);
        }

        return ['source' => 'link', 'provider' => $link['provider'] ?? '', 'vid' => $link['vid'] ?? ''];
    }

    /** @return array|null ['provider' => youtube|vimeo, 'vid' => the video's identifier] from what an author pasted */
    public static function videoLink(string $url): ?array
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 300 || preg_match('/[\x00-\x20"<>\\\\]/', $url)) {
            return null;
        }
        if (!preg_match('#^(?:https?://)?(?:www\.|m\.)?(youtube\.com|youtube-nocookie\.com|youtu\.be|vimeo\.com|player\.vimeo\.com)(/[^?\#]*)?(\?[^\#]*)?#i', $url, $m)) {
            return null;
        }
        $host = strtolower($m[1]);
        $path = $m[2] ?? '';
        $query = $m[3] ?? '';
        if ($host === 'youtu.be') {
            return self::videoId('youtube', trim($path, '/'));
        }
        if ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
            if (preg_match('#^/(?:embed|shorts|live|v)/([^/]+)#', $path, $p)) {
                return self::videoId('youtube', $p[1]);
            }
            parse_str(ltrim($query, '?'), $q);

            return self::videoId('youtube', (string)($q['v'] ?? ''));
        }
        if (preg_match('#^/(?:video/)?(\d{6,12})(?:/|$)#', $path, $p) || preg_match('#/(?:channels/[^/]+|groups/[^/]+/videos)/(\d{6,12})#', $path, $p)) {
            return self::videoId('vimeo', $p[1]);
        }

        return null;
    }

    private static function videoId(string $provider, string $id): ?array
    {
        if ($provider === 'youtube' && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            return ['provider' => 'youtube', 'vid' => $id];
        }
        if ($provider === 'vimeo' && preg_match('/^\d{6,12}$/', $id)) {
            return ['provider' => 'vimeo', 'vid' => $id];
        }

        return null;
    }

    private static function line($text, int $max): string
    {
        $text = is_string($text) || is_numeric($text) ? (string)$text : '';
        $text = (string)preg_replace('/[^\P{C}]/u', ' ', $text);
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max) : $text;
    }

    /** a text of several lines: each line cleaned like a line, empty lines kept as one break, cut to its size */
    private static function lines($text, int $max): string
    {
        $text = is_string($text) ? str_replace(["\r\n", "\r"], "\n", $text) : '';
        $out = [];
        foreach (explode("\n", $text) as $line) {
            $out[] = (string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[^\P{C}]/u', ' ', $line));
        }
        $joined = trim((string)preg_replace("/\n{3,}/", "\n\n", implode("\n", array_map('trim', $out))));

        return mb_strlen($joined) > $max ? mb_substr($joined, 0, $max) : $joined;
    }

    /** @return array[] the entries of a list that are arrays (anything else is not an entry) */
    private static function arrays($list): array
    {
        return array_values(array_filter(is_array($list) ? $list : [], 'is_array'));
    }

    /** @return string[] */
    private static function htmlList($items, int $maxItems, int $maxChars): array
    {
        $out = [];
        foreach (array_slice(array_values(array_filter(is_array($items) ? $items : [], 'is_string')), 0, $maxItems) as $item) {
            $html = InlineHtml::clean($item, $maxChars);
            if ($html !== '') {
                $out[] = $html;
            }
        }

        return $out;
    }

    /** @return array[] each: title, html */
    private static function titled($items, int $maxItems, int $maxChars): array
    {
        $out = [];
        foreach (array_slice(self::arrays($items), 0, $maxItems) as $item) {
            $out[] = ['title' => self::line($item['title'] ?? '', 120), 'html' => InlineHtml::clean($item['html'] ?? '', $maxChars)];
        }

        return $out;
    }
}
