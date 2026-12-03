<?php

namespace Plugin\Ebooks\Service;

use Plugin\Ebooks\Support\Text;

/**
 * Reads an EPUB (a zip of web pages) on the server, so the browser gets only safe, plain pages: the chapters in reading order, the table of contents, the
 * pictures and the cover. Nothing of the book is run: scripts, styles, frames, forms, SVG and every attribute except a picture's source and a link's address
 * are dropped, and a link inside the book is not followed. Every path is checked against the zip, never against the disk.
 */
final class EpubReader
{
    public const MAX_CHAPTERS = 3000;
    private const MAX_CHAPTER_BYTES = 5242880;
    private const MAX_IMAGE_BYTES = 8388608;
    private const IMAGES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    private const ALLOWED = ['p', 'br', 'div', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 'sub', 'sup', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'a', 'img', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'figure', 'figcaption', 'hr', 'section', 'article', 'small', 'cite', 'dl', 'dt', 'dd'];
    private const DROP = ['script', 'style', 'link', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'audio', 'video', 'canvas', 'base', 'meta', 'template', 'head', 'title'];

    private $zip;
    private $opfDir = '';
    private $manifest = [];
    private $spine = [];
    private $meta = [];
    private $coverId = '';
    private $tocFile = '';

    private function __construct(\ZipArchive $zip)
    {
        $this->zip = $zip;
    }

    /** @return self|null null when the file is not a usable EPUB */
    public static function open(string $path): ?self
    {
        if (!class_exists('ZipArchive') || !is_file($path)) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }
        $reader = new self($zip);

        return $reader->load() ? $reader : null;
    }

    public function close(): void
    {
        @$this->zip->close();
    }

    private function load(): bool
    {
        $container = $this->read('META-INF/container.xml', 65536);
        if ($container === null) {
            return false;
        }
        $xml = $this->xml($container);
        if ($xml === null) {
            return false;
        }
        $root = $xml->xpath("//*[local-name()='rootfile']/@full-path");
        $opfPath = $root ? self::normalize((string)$root[0]) : '';
        if ($opfPath === '' || ($opf = $this->read($opfPath, 2097152)) === null) {
            return false;
        }
        $package = $this->xml($opf);
        if ($package === null) {
            return false;
        }
        $this->opfDir = strpos($opfPath, '/') !== false ? substr($opfPath, 0, strrpos($opfPath, '/')) : '';
        foreach ($package->xpath("//*[local-name()='manifest']/*[local-name()='item']") ?: [] as $item) {
            $id = (string)$item['id'];
            if ($id === '') {
                continue;
            }
            $this->manifest[$id] = ['href' => $this->resolve($this->opfDir, rawurldecode((string)$item['href'])), 'type' => (string)$item['media-type'], 'props' => (string)$item['properties']];
        }
        foreach ($package->xpath("//*[local-name()='spine']/*[local-name()='itemref']/@idref") ?: [] as $idref) {
            $id = (string)$idref;
            if (isset($this->manifest[$id]) && preg_match('#(xhtml|html)#i', $this->manifest[$id]['type']) && count($this->spine) < self::MAX_CHAPTERS) {
                $this->spine[] = $id;
            }
        }
        foreach ($package->xpath("//*[local-name()='metadata']/*[local-name()='meta'][@name='cover']/@content") ?: [] as $c) {
            $this->coverId = (string)$c;
        }
        foreach (['title', 'creator'] as $name) {
            $v = $package->xpath("//*[local-name()='metadata']/*[local-name()='" . $name . "']");
            $this->meta[$name] = $v ? trim((string)$v[0]) : '';
        }
        $spineToc = $package->xpath("//*[local-name()='spine']/@toc");
        $this->tocFile = $spineToc && isset($this->manifest[(string)$spineToc[0]]) ? $this->manifest[(string)$spineToc[0]]['href'] : '';

        return (bool)$this->spine;
    }

    public function chapters(): int
    {
        return count($this->spine);
    }

    public function title(): string
    {
        return (string)($this->meta['title'] ?? '');
    }

    public function author(): string
    {
        return (string)($this->meta['creator'] ?? '');
    }

    /** @return array[] [['index' => 1-based chapter number, 'title' => string]] one for each chapter */
    public function toc(): array
    {
        $titles = [];
        $byHref = [];
        foreach ($this->spine as $i => $id) {
            $byHref[$this->manifest[$id]['href']] = $i;
        }
        // the navigation document (EPUB 3)
        foreach ($this->manifest as $item) {
            if (strpos($item['props'], 'nav') !== false && ($html = $this->read($item['href'], self::MAX_CHAPTER_BYTES)) !== null) {
                $doc = $this->dom($html);
                $xp = new \DOMXPath($doc);
                foreach ($xp->query("//*[local-name()='nav']//*[local-name()='a']") as $a) {
                    $href = $this->resolve(strpos($item['href'], '/') !== false ? substr($item['href'], 0, strrpos($item['href'], '/')) : '', rawurldecode(preg_replace('/#.*$/', '', (string)$a->getAttribute('href'))));
                    if (isset($byHref[$href]) && !isset($titles[$byHref[$href]])) {
                        $titles[$byHref[$href]] = trim(preg_replace('/\s+/', ' ', $a->textContent));
                    }
                }
                break;
            }
        }
        // the NCX file (EPUB 2)
        if (!$titles && $this->tocFile !== '' && ($ncx = $this->read($this->tocFile, self::MAX_CHAPTER_BYTES)) !== null && ($x = $this->xml($ncx)) !== null) {
            $dir = strpos($this->tocFile, '/') !== false ? substr($this->tocFile, 0, strrpos($this->tocFile, '/')) : '';
            foreach ($x->xpath("//*[local-name()='navPoint']") ?: [] as $point) {
                $label = $point->xpath("*[local-name()='navLabel']/*[local-name()='text']");
                $src = $point->xpath("*[local-name()='content']/@src");
                if ($label && $src) {
                    $href = $this->resolve($dir, rawurldecode(preg_replace('/#.*$/', '', (string)$src[0])));
                    if (isset($byHref[$href]) && !isset($titles[$byHref[$href]])) {
                        $titles[$byHref[$href]] = trim((string)$label[0]);
                    }
                }
            }
        }
        $out = [];
        foreach ($this->spine as $i => $id) {
            $title = $titles[$i] ?? '';
            $out[] = ['index' => $i + 1, 'title' => $title !== '' ? mb_substr($title, 0, 150) : Text::t('Part {n}', ['{n}' => $i + 1])];
        }

        return $out;
    }

    /**
     * One chapter as safe HTML. $assetUrl turns a path inside the book into the address the browser asks the picture from.
     *
     * @param int $index 1-based
     */
    public function chapter(int $index, callable $assetUrl): ?string
    {
        if ($index < 1 || $index > count($this->spine)) {
            return null;
        }
        $item = $this->manifest[$this->spine[$index - 1]];
        $html = $this->read($item['href'], self::MAX_CHAPTER_BYTES);
        if ($html === null) {
            return null;
        }
        $dir = strpos($item['href'], '/') !== false ? substr($item['href'], 0, strrpos($item['href'], '/')) : '';
        $doc = $this->dom($html);
        $body = $doc->getElementsByTagName('body')->item(0);
        if ($body === null) {
            return '';
        }
        $this->clean($body, $dir, $assetUrl);
        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    /** @return array|null ['mime' => string, 'data' => string] a picture of the book, by its path inside the book */
    public function asset(string $path): ?array
    {
        $path = self::normalize($path);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($path === '' || !isset(self::IMAGES[$ext])) {
            return null;
        }
        $data = $this->read($path, self::MAX_IMAGE_BYTES);

        return $data === null ? null : ['mime' => self::IMAGES[$ext], 'data' => $data];
    }

    /** @return array|null ['ext' => string, 'data' => string] the cover the book names, when it is a usable picture */
    public function cover(): ?array
    {
        $href = '';
        if ($this->coverId !== '' && isset($this->manifest[$this->coverId])) {
            $href = $this->manifest[$this->coverId]['href'];
        }
        if ($href === '') {
            foreach ($this->manifest as $item) {
                if (strpos($item['props'], 'cover-image') !== false) {
                    $href = $item['href'];
                    break;
                }
            }
        }
        $asset = $href !== '' ? $this->asset($href) : null;

        return $asset === null ? null : ['ext' => strtolower(pathinfo($href, PATHINFO_EXTENSION)), 'data' => $asset['data']];
    }

    // ---- the page, made safe ---------------------------------------------------------------------------

    private function clean(\DOMNode $node, string $dir, callable $assetUrl): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $node->removeChild($child);
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            $name = strtolower($child->nodeName);
            if (in_array($name, self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }
            $this->clean($child, $dir, $assetUrl);
            if (!in_array($name, self::ALLOWED, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            $src = $name === 'img' ? trim((string)$child->getAttribute('src')) : '';
            $alt = $name === 'img' ? (string)$child->getAttribute('alt') : '';
            $href = $name === 'a' ? trim((string)$child->getAttribute('href')) : '';
            $span = [];
            foreach (['colspan', 'rowspan'] as $a) {
                if (($name === 'td' || $name === 'th') && preg_match('/^\d{1,3}$/', (string)$child->getAttribute($a))) {
                    $span[$a] = (string)$child->getAttribute($a);
                }
            }
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttribute($attribute->name);
            }
            foreach ($span as $a => $v) {
                $child->setAttribute($a, $v);
            }
            if ($name === 'img') {
                $path = $this->resolve($dir, rawurldecode(preg_replace('/[?#].*$/', '', $src)));
                if ($src === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $src) || $this->asset($path) === null) {
                    $node->removeChild($child);
                    continue;
                }
                $child->setAttribute('src', (string)$assetUrl($path));
                $child->setAttribute('alt', mb_substr($alt, 0, 200));
                $child->setAttribute('loading', 'lazy');
            } elseif ($name === 'a') {
                if (preg_match('#^https?://#i', $href)) {
                    $child->setAttribute('href', $href);
                    $child->setAttribute('target', '_blank');
                    $child->setAttribute('rel', 'noopener noreferrer');
                } else {
                    // a link inside the book is not followed: the words stay
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                }
            }
        }
    }

    // ---- the zip ---------------------------------------------------------------------------------------

    /** a file of the zip as text, or null when it is not there or is bigger than $max bytes */
    private function read(string $path, int $max): ?string
    {
        $path = self::normalize($path);
        if ($path === '') {
            return null;
        }
        $stat = $this->zip->statName($path);
        if ($stat === false || $stat['size'] > $max) {
            return null;
        }
        $data = $this->zip->getFromName($path);

        return $data === false ? null : $data;
    }

    /** a path inside the zip: no leading slash, no "." or ".." parts; '' when it tries to leave the zip */
    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        if (strpos($path, "\0") !== false) {
            return '';
        }
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if (!$parts) {
                    return '';
                }
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    private function resolve(string $dir, string $href): string
    {
        return self::normalize(($dir !== '' ? $dir . '/' : '') . $href);
    }

    private function xml(string $text): ?\SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($text, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml === false ? null : $xml;
    }

    private function dom(string $html): \DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $doc;
    }
}
