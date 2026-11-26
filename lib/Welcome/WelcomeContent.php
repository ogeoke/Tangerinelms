<?php

namespace Tangerine365\lib\Welcome;

/**
 * Learner Welcome tab content (core_welcome_content): fixed fields the learner template lays out itself, one row per
 * tenant (NULL = main platform) and language. While a scope has no row the Welcome tab keeps showing the "home"
 * web page (learning_webpages.in_home), so installs change only once an admin saves the Welcome Page form.
 */
final class WelcomeContent
{
    public const FIELDS = ['heading', 'greeting', 'body', 'image', 'signoff', 'button1_label', 'button1_url', 'button2_label', 'button2_url'];

    private const TABLE = 'core_welcome_content';
    private const IMAGE_DIR = 'common/welcome/';
    // body is limited rich text: the layout belongs to the template, not to the author
    private const BODY_TAGS = 'p,br,strong,b,em,i,u,ul,ol,li,a[href|target]';

    /** The saved row for the current tenant and this language, or null when the scope has none. */
    public static function find(string $langCode): ?array
    {
        $row = sql_fetch_assoc(sql_query('SELECT * FROM ' . self::TABLE . ' WHERE ' . self::scope($langCode)));

        return $row ?: null;
    }

    /** What the learner sees: this language's row, else the default language's, else null (use the web page). */
    public static function forLearner(): ?array
    {
        $row = self::find(\Lang::get()) ?? self::find(\Lang::getDefault());
        if ($row === null) {
            return null;
        }
        $row['image_url'] = self::imageUrl($row['image']);

        return $row;
    }

    /** Inserts or updates the current tenant's row for this language. $data holds FIELDS, already validated. */
    public static function save(string $langCode, array $data): bool
    {
        $data['body'] = self::cleanBody((string) ($data['body'] ?? ''));
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = sql_encodeStringForDB((string) ($data[$field] ?? ''));
        }

        if (self::find($langCode) !== null) {
            $set = implode(', ', array_map(static fn ($f, $v) => "$f = $v", array_keys($values), $values));

            return (bool) sql_query('UPDATE ' . self::TABLE . " SET $set, updated_at = GETDATE() WHERE " . self::scope($langCode));
        }

        $tenantId = self::tenantId();
        $values['tenant_id'] = $tenantId ? (string) $tenantId : 'NULL';
        $values['lang_code'] = sql_encodeStringForDB($langCode);

        return (bool) sql_query('INSERT INTO ' . self::TABLE . ' (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', $values) . ')');
    }

    /** Strips the body down to paragraphs, emphasis, lists and links. */
    public static function cleanBody(string $html): string
    {
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', self::BODY_TAGS);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('AutoFormat.RemoveEmpty', true);
        $config->set('Cache.DefinitionImpl', null);

        return trim((new \HTMLPurifier($config))->purify($html));
    }

    /** A button link: a site-relative path or an http(s) URL; anything else (javascript:, data:) is refused. */
    public static function validUrl(string $url): bool
    {
        return $url === '' || preg_match('#^(https?://|/|index\.php|\.\./|\?)#i', $url) === 1;
    }

    /**
     * Stores an uploaded image under files/common/welcome/ and returns its path relative to files/,
     * or an error message (string starting with "Error:") when it is not an image or could not be stored.
     */
    public static function storeImage(array $file, string $langCode): string
    {
        require_once _base_ . '/lib/lib.upload.php';
        if (($rejection = \Validator::imageUploadRejection($file['tmp_name'], $file['name'])) !== null) {
            return "Error: the file is not an accepted image ($rejection).";
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        // a new name on every upload, so browsers never show the previous image
        $name = 'welcome_' . (self::tenantId() ?: 'main') . '_' . preg_replace('/[^a-z0-9]/i', '', $langCode) . '_' . time() . '.' . $ext;

        sl_open_fileoperations();
        if (!fsMethod() && !is_dir(_files_ . '/' . self::IMAGE_DIR)) {
            mkdir(_files_ . '/' . self::IMAGE_DIR, 0775, true);
        }
        $result = \UploadStrategyFactory::getStrategy()->upload($file['tmp_name'], '/' . self::IMAGE_DIR . $name);
        sl_close_fileoperations();

        return !empty($result['success']) ? self::IMAGE_DIR . $name : 'Error: the image could not be saved.';
    }

    /** Public URL of an image stored relative to files/, or '' when it is missing. */
    public static function imageUrl(string $image): string
    {
        if ($image === '' || str_contains($image, '..')) {
            return '';
        }
        if (fsMethod()) {
            return \Tangerine365\lib\Get::cfg('fsfilepath') . '/' . $image;
        }
        if (!is_file(_files_ . '/' . $image)) {
            return '';
        }

        return \Tangerine365\lib\Get::rel_path('base') . '/' . _folder_files_ . '/' . implode('/', array_map('rawurlencode', explode('/', $image)));
    }

    /**
     * Prefill for a scope with no saved row: the current home web page split into the fields. Its first heading
     * becomes the heading, a short opening line ending in a comma the greeting, its first local image the image
     * (when the file exists here) and the rest the body. The admin reviews it before saving.
     */
    public static function importFromWebpage(string $langCode): array
    {
        $data = array_fill_keys(self::FIELDS, '');
        $page = sql_fetch_assoc(sql_query("SELECT title, description FROM %lms_webpages WHERE publish = 1 AND in_home = 1 AND language = '"
            . sanitizeData($langCode) . "'" . getTenantQuery('%lms_webpages')));
        if (!$page) {
            return $data;
        }
        $data['heading'] = trim(strip_tags((string) $page['title']));

        $doc = new \DOMDocument();
        if (trim((string) $page['description']) === '' || !@$doc->loadHTML('<?xml encoding="utf-8"?><div>' . $page['description'] . '</div>')) {
            return $data;
        }
        $xpath = new \DOMXPath($doc);

        $img = $xpath->query('//img')->item(0);
        if ($img) {
            $src = rawurldecode(strtok((string) $img->getAttribute('src'), '?'));
            if (($pos = strpos($src, '/' . _folder_files_ . '/')) !== false) {
                $relative = substr($src, $pos + strlen(_folder_files_) + 2);
                if (!str_contains($relative, '..') && is_file(_files_ . '/' . $relative)) {
                    $data['image'] = $relative;
                }
            }
        }
        // editors write either <p> per paragraph or one <p> broken up with <br>s: read both as lines, blank line = new paragraph
        $lines = [['html' => '', 'text' => '', 'bold' => '', 'href' => '', 'linktext' => '']];
        self::collectLines($doc->getElementsByTagName('div')->item(0), [], $lines);
        $blocks = [[]];
        foreach ($lines as $line) {
            $line['text'] = trim(preg_replace('/\s+/u', ' ', $line['text']));
            if ($line['text'] === '') {
                $blocks[] = [];
            } else {
                $line['bold'] = trim(preg_replace('/\s+/u', ' ', $line['bold']));
                $blocks[count($blocks) - 1][] = $line;
            }
        }
        $blocks = array_values(array_filter($blocks));
        $first = static function () use (&$blocks): ?array {
            return $blocks[0][0] ?? null;
        };
        $shiftFirst = static function () use (&$blocks): void {
            array_shift($blocks[0]);
            $blocks = array_values(array_filter($blocks));
        };

        // an opening line that is all bold is the visible heading; a short line ending in a comma after it, the greeting
        if (($line = $first()) && mb_strlen($line['text']) <= 120 && $line['bold'] === $line['text']) {
            $data['heading'] = $line['text'];
            $shiftFirst();
        }
        if (($line = $first()) && mb_strlen($line['text']) <= 80 && str_ends_with($line['text'], ',')) {
            $data['greeting'] = $line['text'];
            $shiftFirst();
        }
        // a closing line that is only a link ("Start Learning →") is the first button; then a short closing line
        // ("Welcome aboard!") is the sign-off, as long as some message is left before it
        $popLast = static function () use (&$blocks): void {
            array_pop($blocks[count($blocks) - 1]);
            $blocks = array_values(array_filter($blocks));
        };
        $last = $blocks ? end($blocks[count($blocks) - 1]) : null;
        if ($last && $last['href'] !== '' && trim(preg_replace('/\s+/u', ' ', $last['linktext'])) === $last['text']
            && mb_strlen($last['text']) <= 100 && self::validUrl($last['href'])) {
            $data['button1_label'] = $last['text'];
            // a link into the LMS saved with another install's address keeps only its page part
            $data['button1_url'] = preg_replace('#^.*?/appLms/(index\.php\?.*)$#i', '$1', $last['href']);
            $popLast();
        }
        $lineCount = array_sum(array_map('count', $blocks));
        $last = $blocks ? end($blocks[count($blocks) - 1]) : null;
        if ($last && $lineCount > 1 && mb_strlen($last['text']) <= 80) {
            $data['signoff'] = $last['text'];
            $popLast();
        }

        $html = '';
        foreach (array_filter($blocks) as $block) {
            $html .= '<p>' . implode('<br>', array_map(static fn ($l) => trim($l['html']), $block)) . '</p>';
        }
        $data['body'] = self::cleanBody($html);

        return $data;
    }

    /**
     * Flattens an HTML tree into lines: <br> and block elements end a line; bold, italic, underline and links are
     * kept on the text they wrap ('html'), and 'bold' collects the text that is inside bold so a heading can be told.
     */
    private static function collectLines(\DOMNode $node, array $wrap, array &$lines): void
    {
        $inline = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u'];
        $blocks = ['p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'table', 'tr', 'blockquote'];
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $text = $child->textContent;
                $html = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
                foreach (array_reverse(array_filter($wrap, 'is_int', ARRAY_FILTER_USE_KEY)) as $tag) {
                    $html = "<$tag>$html</$tag>";
                }
                $href = $wrap['a'] ?? null;
                $current = &$lines[count($lines) - 1];
                $current['html'] .= $href !== null ? '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $html . '</a>' : $html;
                $current['text'] .= $text;
                $current['bold'] .= in_array('strong', $wrap, true) ? $text : '';
                if ($href !== null) {
                    $current['href'] = $href;
                    $current['linktext'] .= $text;
                }
                unset($current);
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if ($tag === 'br') {
                $lines[] = ['html' => '', 'text' => '', 'bold' => '', 'href' => '', 'linktext' => ''];
            } elseif (in_array($tag, $blocks, true)) {
                $lines[] = ['html' => '', 'text' => '', 'bold' => '', 'href' => '', 'linktext' => ''];
                self::collectLines($child, $wrap, $lines);
                $lines[] = ['html' => '', 'text' => '', 'bold' => '', 'href' => '', 'linktext' => ''];
            } elseif (isset($inline[$tag])) {
                self::collectLines($child, array_merge($wrap, [$inline[$tag]]), $lines);
            } elseif ($tag === 'a' && $child->getAttribute('href') !== '') {
                self::collectLines($child, $wrap + ['a' => $child->getAttribute('href')], $lines);
            } elseif (!in_array($tag, ['script', 'style'], true)) {
                self::collectLines($child, $wrap, $lines);
            }
        }
    }

    private static function scope(string $langCode): string
    {
        $tenantId = self::tenantId();

        return "lang_code = '" . sanitizeData($langCode) . "' AND " . ($tenantId ? "tenant_id = $tenantId" : 'tenant_id IS NULL');
    }

    /** The tenant the content belongs to; null on the main platform (same rule as getTenantQuery()). */
    private static function tenantId(): ?int
    {
        if (!isCloudInstance() || !isTenantInstance()) {
            return null;
        }

        return (int) getCurrentTenantId() ?: null;
    }
}
