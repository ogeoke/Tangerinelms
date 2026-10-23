<?php
// Usage: php plugins/CourseCreator/tests/blocks.php
// The lesson blocks of the Course Creator's editor: the safe formatted text, the rebuilding of what an editor sends, and the HTML of a lesson page.
// No database, no browser, no AI provider.

define('IN_FORMA', 1);
spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\CourseCreator\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

use Plugin\CourseCreator\Blocks\BlockRenderer;
use Plugin\CourseCreator\Blocks\Blocks;
use Plugin\CourseCreator\Blocks\InlineHtml;

$passed = 0;
$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        ++$passed;
    } else {
        ++$failed;
        echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

$K1 = '0123456789abcdef';   // a picture key the draft has
$K2 = 'fedcba9876543210';   // a video key
$K3 = 'aaaaaaaaaaaaaaaa';   // a file key
$media = ['image' => [$K1], 'video' => [$K2], 'file' => [$K3]];

// --- safe formatted text
check('inline: plain text is kept and escaped', InlineHtml::clean('a < b & "c"') === 'a &lt; b &amp; &quot;c&quot;');
check('inline: bold, italic, underline are kept', InlineHtml::clean('<b>x</b> <i>y</i> <u>z</u> <strong>w</strong><em>v</em>') === '<strong>x</strong> <em>y</em> <u>z</u> <strong>w</strong><em>v</em>');
check('inline: a script is dropped with its content', strpos(InlineHtml::clean('hi<script>alert(1)</script>there'), 'alert') === false && strpos(InlineHtml::clean('hi<script>alert(1)</script>there'), '<script') === false);
check('inline: a style, an iframe and an svg are dropped with their content', InlineHtml::clean('a<style>p{}</style>b<iframe src="x">frame</iframe>c<svg><text>t</text></svg>d') === 'abcd');
check('inline: event attributes are never kept', strpos(InlineHtml::clean('<b onclick="x()" style="color:red">t</b>'), 'onclick') === false && InlineHtml::clean('<b onclick="x()" style="color:red">t</b>') === '<strong>t</strong>');
check('inline: other tags are unwrapped, their text kept', InlineHtml::clean('<h1>Big</h1><span class="x">word</span><img src=x onerror=alert(1)>') === '<br>Big<br>word' || InlineHtml::clean('<h1>Big</h1><span class="x">word</span><img src=x onerror=alert(1)>') === 'Big<br>word', InlineHtml::clean('<h1>Big</h1><span class="x">word</span><img src=x onerror=alert(1)>'));
check('inline: an http link is kept with a safe target and rel', InlineHtml::clean('<a href="https://example.com/a?b=1&c=2" onclick="x()">go</a>') === '<a href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">go</a>');
foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,<b>x</b>', 'vbscript:x', '//evil.com', '/relative', 'https://', 'ftp://x.com/f', "java\tscript:alert(1)"] as $bad) {
    check('inline: a link to "' . str_replace("\t", '\\t', $bad) . '" is not kept', strpos(InlineHtml::clean('<a href="' . $bad . '">go</a>'), '<a') === false, InlineHtml::clean('<a href="' . $bad . '">go</a>'));
}
check('inline: mailto and tel links are kept', strpos(InlineHtml::clean('<a href="mailto:a@b.com">m</a>'), 'href="mailto:a@b.com"') !== false && strpos(InlineHtml::clean('<a href="tel:+441234">t</a>'), 'href="tel:+441234"') !== false);
check('inline: a link with no text is dropped', InlineHtml::clean('<a href="https://x.com"></a>ok') === 'ok');
check('inline: lines made by the browser (one div each) become breaks, none at the ends', InlineHtml::clean('one<div>two</div><div>three</div>') === 'one<br>two<br>three', InlineHtml::clean('one<div>two</div><div>three</div>'));
check('inline: an empty line between two lines is one blank line', InlineHtml::clean('a<div><br></div><div>b</div>') === 'a<br><br>b', InlineHtml::clean('a<div><br></div><div>b</div>'));
check('inline: breaks at the ends are removed', InlineHtml::clean('<br><br>text<br>') === 'text');
check('inline: the length is cut to the number of characters of text, not of tags', mb_strlen(InlineHtml::text(InlineHtml::clean(str_repeat('<b>é</b>', 50), 10))) === 10);
check('inline: a huge input is cut, not slow', strlen(InlineHtml::clean(str_repeat('<b>x</b>', 200000), 100)) < 2000);
check('inline: control characters are removed', InlineHtml::clean("a\x07b\x00c") === 'abc');
check('inline: not a string is empty', InlineHtml::clean(['x']) === '' && InlineHtml::clean(null) === '');
check('inline: broken html does not break it', InlineHtml::clean('<b>open <i>nested</b> text</i><<>>') !== null);
check('inline: text() gives plain words', InlineHtml::text('<strong>a</strong> &amp; b<br>c') === 'a & b c');
check('inline: url() accepts http, https, mailto, tel and nothing else', InlineHtml::url('http://a.com') === 'http://a.com' && InlineHtml::url('javascript:x') === null && InlineHtml::url('https://a.com/with space') === null && InlineHtml::url(str_repeat('a', 600)) === null);

// --- video links
$links = [
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ' => ['youtube', 'dQw4w9WgXcQ'],
    'https://youtube.com/watch?v=dQw4w9WgXcQ&t=10s' => ['youtube', 'dQw4w9WgXcQ'],
    'https://youtu.be/dQw4w9WgXcQ?si=abc' => ['youtube', 'dQw4w9WgXcQ'],
    'https://www.youtube.com/embed/dQw4w9WgXcQ' => ['youtube', 'dQw4w9WgXcQ'],
    'https://www.youtube.com/shorts/dQw4w9WgXcQ' => ['youtube', 'dQw4w9WgXcQ'],
    'https://m.youtube.com/watch?v=dQw4w9WgXcQ' => ['youtube', 'dQw4w9WgXcQ'],
    'www.youtube.com/watch?v=dQw4w9WgXcQ' => ['youtube', 'dQw4w9WgXcQ'],
    'https://vimeo.com/123456789' => ['vimeo', '123456789'],
    'https://player.vimeo.com/video/123456789?h=abc' => ['vimeo', '123456789'],
    'https://vimeo.com/channels/staffpicks/123456789' => ['vimeo', '123456789'],
];
foreach ($links as $url => [$provider, $id]) {
    $r = Blocks::videoLink($url);
    check("video link: $url", $r === ['provider' => $provider, 'vid' => $id], json_encode($r));
}
foreach (['https://evilyoutube.com/watch?v=dQw4w9WgXcQ', 'https://notvimeo.com/123456789', 'https://evil.youtube.com/watch?v=dQw4w9WgXcQ', 'https://evil.com/?v=dQw4w9WgXcQ', 'https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ', 'https://evil.com/youtube.com/watch?v=dQw4w9WgXcQ', 'javascript:alert(1)', 'https://www.youtube.com/watch?v=short', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ"onload="x', 'https://vimeo.com/abc', '', 'https://www.youtube.com/', 'ftp://youtube.com/watch?v=dQw4w9WgXcQ'] as $bad) {
    check("video link refused: $bad", Blocks::videoLink($bad) === null, json_encode(Blocks::videoLink($bad)));
}

// --- rebuilding what an editor sends
check('normalize: not a list is empty', Blocks::normalize('x') === [] && Blocks::normalize(null) === [] && Blocks::normalize([1, 'a', null]) === []);
check('normalize: a block of a kind that does not exist is dropped', Blocks::normalize([['type' => 'script', 'html' => 'x'], ['type' => 'text', 'html' => 'ok']]) !== [] && count(Blocks::normalize([['type' => 'script'], ['type' => 'text', 'html' => 'ok']])) === 1);
$n = Blocks::normalize([['type' => 'text', 'html' => 'a'], ['type' => 'text', 'html' => 'b', 'id' => 'zzzz'], ['type' => 'heading', 'text' => 'H']]);
check('normalize: each block gets a valid id', Blocks::validId($n[0]['id']) && Blocks::validId($n[1]['id']) && Blocks::validId($n[2]['id']));
$dup = Blocks::normalize([['type' => 'divider', 'id' => 'abcdef01'], ['type' => 'divider', 'id' => 'abcdef01']]);
check('normalize: ids are unique', $dup[0]['id'] !== $dup[1]['id']);
check('normalize: at most 60 blocks', count(Blocks::normalize(array_fill(0, 100, ['type' => 'divider']))) === Blocks::MAX_BLOCKS);
$h = Blocks::normalize([['type' => 'heading', 'text' => str_repeat('x', 500) . "\n<b>tag</b>", 'level' => 9]])[0];
check('normalize: a heading is one line of at most 160 characters, level 2 unless 3', mb_strlen($h['text']) === 160 && $h['level'] === 2 && strpos($h['text'], "\n") === false);
check('normalize: heading level 3 is kept', Blocks::normalize([['type' => 'heading', 'text' => 'a', 'level' => 3]])[0]['level'] === 3);
check('normalize: heading text is stored as text (escaped when shown)', Blocks::normalize([['type' => 'heading', 'text' => '<script>x</script>']])[0]['text'] === '<script>x</script>');
check('normalize: text goes through the safe formatter', Blocks::normalize([['type' => 'text', 'html' => 'a<script>x</script><b onclick=1>b</b>']])[0]['html'] === 'a<strong>b</strong>');
$l = Blocks::normalize([['type' => 'list', 'style' => 'zzz', 'items' => ['one', '', '<b>two</b>', ['x'], '   ']]])[0];
check('normalize: a list drops empty items and defaults to bullets', $l['style'] === 'bullet' && $l['items'] === ['one', '<strong>two</strong>']);
check('normalize: a numbered list is kept', Blocks::normalize([['type' => 'list', 'style' => 'number', 'items' => ['a']]])[0]['style'] === 'number');
check('normalize: a list has at most 20 items', count(Blocks::normalize([['type' => 'list', 'items' => array_fill(0, 40, 'x')]])[0]['items']) === 20);
check('normalize: a callout tone is one of four', Blocks::normalize([['type' => 'callout', 'tone' => 'evil"', 'html' => 'a']])[0]['tone'] === 'info' && Blocks::normalize([['type' => 'callout', 'tone' => 'warning', 'html' => 'a']])[0]['tone'] === 'warning');
$bt = Blocks::normalize([['type' => 'button', 'label' => 'Go', 'url' => 'javascript:alert(1)']])[0];
check('normalize: a button with a bad address keeps no address', $bt['url'] === '' && Blocks::missing($bt) !== null);
check('normalize: a button with an https address is complete', Blocks::missing(Blocks::normalize([['type' => 'button', 'label' => 'Go', 'url' => 'https://a.com']])[0]) === null);
$img = Blocks::normalize([['type' => 'image', 'key' => $K1, 'alt' => 'A cat', 'caption' => 'Cap', 'size' => 'huge']], $media)[0];
check('normalize: an image the draft has is kept; a size not in the list is full', $img['key'] === $K1 && $img['size'] === 'full' && $img['alt'] === 'A cat');
check('normalize: an image the draft does not have is not kept', Blocks::normalize([['type' => 'image', 'key' => 'bbbbbbbbbbbbbbbb']], $media)[0]['key'] === '' && Blocks::normalize([['type' => 'image', 'key' => '../../etc/passwd']], $media)[0]['key'] === '');
check('normalize: without a media list no key is trusted', Blocks::normalize([['type' => 'image', 'key' => $K1]])[0]['key'] === '');
check('normalize: a video key must be a video of the draft, not a picture', Blocks::normalize([['type' => 'video', 'source' => 'upload', 'key' => $K1]], $media)[0]['key'] === '' && Blocks::normalize([['type' => 'video', 'source' => 'upload', 'key' => $K2]], $media)[0]['key'] === $K2);
$v = Blocks::normalize([['type' => 'video', 'source' => 'link', 'url' => 'https://youtu.be/dQw4w9WgXcQ']])[0];
check('normalize: a video link is kept only as provider and identifier', $v['provider'] === 'youtube' && $v['vid'] === 'dQw4w9WgXcQ' && !isset($v['url']));
$v = Blocks::normalize([['type' => 'video', 'source' => 'link', 'url' => 'https://evil.com/x']])[0];
check('normalize: a video link to another site is not kept', $v['provider'] === '' && $v['vid'] === '' && Blocks::missing($v) !== null);
$v = Blocks::normalize([['type' => 'video', 'source' => 'link', 'provider' => 'youtube', 'vid' => 'dQw4w9WgXcQ']])[0];
check('normalize: a stored video (provider and identifier) survives a second normalize', $v['provider'] === 'youtube' && $v['vid'] === 'dQw4w9WgXcQ');
$v = Blocks::normalize([['type' => 'video', 'source' => 'link', 'provider' => 'youtube', 'vid' => 'x"><script>']])[0];
check('normalize: a bad stored identifier is not kept', $v['vid'] === '');
check('normalize: a file key must be a file of the draft', Blocks::normalize([['type' => 'file', 'key' => $K3, 'name' => 'a.pdf']], $media)[0]['key'] === $K3 && Blocks::normalize([['type' => 'file', 'key' => $K1]], $media)[0]['key'] === '');
$c = Blocks::normalize([['type' => 'columns', 'count' => 3, 'cols' => ['a', '<b>b</b>']]])[0];
check('normalize: columns have as many cells as their count', $c['count'] === 3 && $c['cols'] === ['a', '<strong>b</strong>', ''] && Blocks::normalize([['type' => 'columns', 'count' => 7, 'cols' => ['a', 'b', 'c', 'd']]])[0]['cols'] === ['a', 'b']);
$a = Blocks::normalize([['type' => 'accordion', 'items' => array_merge([['title' => '<b>T</b>', 'html' => 'x<script>y</script>'], 'junk'], array_fill(0, 30, ['title' => 'n', 'html' => 'n']))]])[0];
check('normalize: an accordion has at most 12 items, titles are text and bodies are safe', count($a['items']) === 12 && $a['items'][0]['title'] === '<b>T</b>' && $a['items'][0]['html'] === 'x');
check('normalize: tabs have at most 8 items', count(Blocks::normalize([['type' => 'tabs', 'items' => array_fill(0, 20, ['title' => 'n', 'html' => 'n'])]])[0]['items']) === 8);
check('normalize: flip cards have at most 8 cards', count(Blocks::normalize([['type' => 'flipcards', 'cards' => array_fill(0, 20, ['front' => 'f', 'back' => 'b'])]])[0]['cards']) === 8);
$q = Blocks::normalize([['type' => 'check', 'question' => 'Q?', 'options' => [['text' => 'A', 'correct' => '1'], ['text' => 'B', 'correct' => 'false'], ['text' => 'C'], ['text' => 'D', 'correct' => '0'], ['text' => 'E'], ['text' => 'F'], ['text' => 'G']], 'explanation' => 'Because']])[0];
check('normalize: a check has at most 6 answers; "false" and "0" are not correct', count($q['options']) === 6 && $q['options'][0]['correct'] === true && $q['options'][1]['correct'] === false && $q['options'][3]['correct'] === false);
$halfQ = Blocks::normalize([['type' => 'check', 'question' => 'Q?', 'options' => [['text' => 'only', 'correct' => true]]]])[0];
check('normalize: a half-made question is kept (autosave must not lose it) but is not complete', count($halfQ['options']) === 1 && Blocks::missing($halfQ) !== null);
check('normalize: a block that is half made is kept', count(Blocks::normalize([['type' => 'text', 'html' => ''], ['type' => 'image'], ['type' => 'video']])) === 3);
$twice = [['id' => 'b0000001', 'type' => 'text', 'html' => 'a<b>b</b> <a href="https://x.com">l</a>'], ['id' => 'b0000002', 'type' => 'image', 'key' => $K1, 'alt' => 'x'], ['id' => 'b0000003', 'type' => 'video', 'source' => 'link', 'url' => 'https://youtu.be/dQw4w9WgXcQ'],
    ['id' => 'b0000004', 'type' => 'tabs', 'items' => [['title' => 'a', 'html' => 'b<br>c']]], ['id' => 'b0000005', 'type' => 'check', 'question' => 'q', 'options' => [['text' => 'a', 'correct' => true], ['text' => 'b']], 'explanation' => 'e']];
check('normalize: normalizing twice changes nothing', Blocks::normalize(Blocks::normalize($twice, $media), $media) === Blocks::normalize($twice, $media));

// --- what is missing, what is used, plain text
$set = Blocks::normalize([
    ['type' => 'text', 'html' => 'Hello', 'id' => 'aaaaaaa1'], ['type' => 'text', 'html' => '', 'id' => 'aaaaaaa2'], ['type' => 'image', 'id' => 'aaaaaaa3'],
    ['type' => 'image', 'key' => $K1, 'id' => 'aaaaaaa4'], ['type' => 'imagetext', 'key' => $K1, 'html' => 'beside', 'id' => 'aaaaaaa5'], ['type' => 'video', 'source' => 'upload', 'key' => $K2, 'id' => 'aaaaaaa6'],
    ['type' => 'file', 'key' => $K3, 'name' => 'f.pdf', 'id' => 'aaaaaaa7'], ['type' => 'video', 'source' => 'link', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'id' => 'aaaaaaa8'],
], $media);
check('problems: lists the blocks that are not complete, with a reason', array_column(Blocks::problems($set), 0) === ['aaaaaaa2', 'aaaaaaa3'], json_encode(Blocks::problems($set)));
$used = Blocks::usedMedia($set);
check('usedMedia: the keys the blocks use, by kind', $used['image'] === [$K1] && $used['video'] === [$K2] && $used['file'] === [$K3], json_encode($used));
$plain = Blocks::plainText(Blocks::normalize([['type' => 'heading', 'text' => 'Fire'], ['type' => 'text', 'html' => 'Use the <b>exit</b>.'], ['type' => 'list', 'items' => ['a', 'b']], ['type' => 'accordion', 'items' => [['title' => 'T', 'html' => 'body']]], ['type' => 'check', 'question' => 'Q?', 'options' => [['text' => 'yes', 'correct' => true], ['text' => 'no']]], ['type' => 'text', 'html' => '']]));
check('plainText: the lesson as text for the AI and the search', strpos($plain, '## Fire') === 0 && strpos($plain, 'Use the exit.') !== false && strpos($plain, '- a') !== false && strpos($plain, '### T') !== false && strpos($plain, 'yes (correct)') !== false, $plain);
$fromText = Blocks::fromText("## Heading\n\nA paragraph with **bold** text.\n\n- one\n- two\n");
check('fromText: an older plain lesson becomes a heading, a text block and a list', array_column($fromText, 'type') === ['heading', 'text', 'list'] && $fromText[0]['text'] === 'Heading' && strpos($fromText[1]['html'], '<strong>bold</strong>') !== false && $fromText[2]['items'] === ['one', 'two'], json_encode(array_column($fromText, 'type')));
check('fromText: nothing is nothing', Blocks::fromText('') === []);

// --- the page
$url = static function (string $kind, string $key) use ($K1, $K2, $K3): ?string {
    return ['image' => '/files/img-' . $K1 . '.jpg', 'video' => '/files/vid-' . $K2 . '.mp4', 'file' => '/files/f-' . $K3 . '.pdf'][$kind] ?? null;
};
$all = Blocks::normalize([
    ['type' => 'heading', 'text' => 'A <b>"title"</b>', 'level' => 2], ['type' => 'text', 'html' => 'Para <b>bold</b>'], ['type' => 'list', 'style' => 'number', 'items' => ['a', 'b']], ['type' => 'quote', 'html' => 'quoted', 'cite' => 'Someone "famous"'],
    ['type' => 'divider'], ['type' => 'callout', 'tone' => 'tip', 'html' => 'Tip text'], ['type' => 'button', 'label' => 'Open "it"', 'url' => 'https://example.com/?a=1&b=2'],
    ['type' => 'image', 'key' => $K1, 'alt' => 'Alt "q"', 'caption' => 'Cap'], ['type' => 'imagetext', 'key' => $K1, 'alt' => 'x', 'side' => 'right', 'html' => 'Beside'],
    ['type' => 'video', 'source' => 'upload', 'key' => $K2, 'caption' => 'Vid cap'], ['type' => 'video', 'source' => 'link', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Tour'], ['type' => 'video', 'source' => 'link', 'url' => 'https://vimeo.com/123456789'],
    ['type' => 'file', 'key' => $K3, 'name' => 'Guide.pdf'], ['type' => 'columns', 'count' => 2, 'cols' => ['left', 'right']],
    ['type' => 'accordion', 'items' => [['title' => 'One', 'html' => 'first'], ['title' => 'Two', 'html' => 'second']]], ['type' => 'steps', 'items' => [['title' => 'S1', 'html' => 'do'], ['title' => 'S2', 'html' => 'then']]],
    ['type' => 'tabs', 'items' => [['title' => 'T1', 'html' => 'p1'], ['title' => 'T2', 'html' => 'p2'], ['title' => 'T3', 'html' => 'p3']]], ['type' => 'flipcards', 'cards' => [['front' => 'F1', 'back' => 'B1'], ['front' => 'F2', 'back' => 'B2']]],
    ['type' => 'check', 'question' => 'Pick?', 'options' => [['text' => 'Right', 'correct' => true], ['text' => 'Wrong']], 'explanation' => 'Why'],
], $media);
$page = BlockRenderer::render($all, $url);
check('page: it starts with the stylesheet and one wrapper', strpos($page, '<style>') === 0 && strpos($page, '<div class="cc-lesson">') !== false && substr($page, -6) === '</div>');
check('page: no script and no event attribute anywhere', stripos($page, '<script') === false && !preg_match('/\son[a-z]+\s*=/i', $page));
check('page: the heading is escaped', strpos($page, '<h2 class="cc-h">A &lt;b&gt;&quot;title&quot;&lt;/b&gt;</h2>') !== false);
check('page: text, list, quote, divider, callout', strpos($page, '<p class="cc-p">Para <strong>bold</strong></p>') !== false && strpos($page, '<ol class="cc-list"><li>a</li><li>b</li></ol>') !== false && strpos($page, '<cite>Someone &quot;famous&quot;</cite>') !== false && strpos($page, '<hr class="cc-divider">') !== false && strpos($page, 'cc-callout cc-tip') !== false);
check('page: the button link is escaped and safe', strpos($page, 'href="https://example.com/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">Open &quot;it&quot;</a>') !== false);
check('page: the image comes from the callback, with its alt escaped', strpos($page, '<img src="/files/img-' . $K1 . '.jpg" alt="Alt &quot;q&quot;"') !== false && strpos($page, '<figcaption>Cap</figcaption>') !== false);
check('page: the picture beside text keeps its side', strpos($page, 'cc-imagetext cc-side-right') !== false);
check('page: an uploaded video is a video element with controls', strpos($page, '<video controls preload="metadata" playsinline src="/files/vid-' . $K2 . '.mp4">') !== false);
check('page: a YouTube link is the privacy-friendly embed address, built from the identifier', strpos($page, 'src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"') !== false && strpos($page, 'title="Tour"') !== false);
check('page: a Vimeo link is the Vimeo player address', strpos($page, 'src="https://player.vimeo.com/video/123456789"') !== false);
check('page: the file is a download link with the name', strpos($page, 'download>Download: Guide.pdf</a>') !== false);
check('page: columns, accordion, steps', strpos($page, 'cc-columns cc-cols-2') !== false && substr_count($page, '<details class="cc-item">') === 2 && substr_count($page, 'class="cc-step-n"') === 2);
check('page: tabs are radio inputs of one group, each with a label that points at it', preg_match('/<input type="radio" name="cc([a-f0-9]{8})" id="cc\1-1" checked>.*<input type="radio" name="cc\1" id="cc\1-2">.*<input type="radio" name="cc\1" id="cc\1-3">/s', $page) === 1 && substr_count($page, '<label for="cc') === 3);
check('page: flip cards are checkboxes with a front and a back', substr_count($page, '<label class="cc-flip"><input type="checkbox">') === 2 && strpos($page, 'cc-flip-back">B2</span>') !== false);
check('page: the check shows its question, its answers and the answer in a details element', strpos($page, 'Practice question (not graded)') !== false && strpos($page, '<input type="radio" name="cc') !== false && strpos($page, '<details class="cc-answer"><summary>Show the answer</summary><p><strong>Correct answer:</strong> Right</p><p>Why</p>') !== false);
check('page: the stylesheet has the rules for eight tabs', substr_count(BlockRenderer::css(), ':checked~.cc-panels>.cc-panel:nth-child(') === Blocks::MAX_TABS);
check('page: a block that is not complete is left out', BlockRenderer::render(Blocks::normalize([['type' => 'text', 'html' => ''], ['type' => 'image']]), $url) === '');
$noAddress = BlockRenderer::render(Blocks::normalize([['type' => 'image', 'key' => $K1], ['type' => 'text', 'html' => 'kept']], $media), null, [], false);
check('page: a picture with no address from the callback is left out, the rest stays', strpos($noAddress, '<figure') === false && strpos($noAddress, 'kept') !== false, $noAddress);
check('page: the stylesheet file of the plugin is the stylesheet of the renderer (if not: php -r to rewrite assets/cc-lesson.css from BlockRenderer::css())', is_file(__DIR__ . '/../assets/cc-lesson.css') && file_get_contents(__DIR__ . '/../assets/cc-lesson.css') === BlockRenderer::css());
check('page: without the stylesheet when asked', strpos(BlockRenderer::render($all, $url, [], false), '<style>') === false);
check('page: the words of the page can be given by the site', strpos(BlockRenderer::render($all, $url, ['show' => 'Mostra la risposta', 'junk' => 'x']), '<summary>Mostra la risposta</summary>') !== false);
check('page: two checks on one page have different groups', count(array_unique(array_filter(array_map(static function ($b) { return $b['id']; }, Blocks::normalize([['type' => 'check', 'question' => 'a', 'options' => [['text' => 'x', 'correct' => true], ['text' => 'y']]], ['type' => 'check', 'question' => 'b', 'options' => [['text' => 'x', 'correct' => true], ['text' => 'y']]]]))))) === 2);

// a block that carries an attack in every field: nothing of it may reach the page as markup
$evil = '"><script>alert(1)</script><img src=x onerror=alert(1)>';
$attack = Blocks::normalize([
    ['type' => 'heading', 'text' => $evil], ['type' => 'text', 'html' => $evil], ['type' => 'list', 'items' => [$evil]], ['type' => 'quote', 'html' => $evil, 'cite' => $evil], ['type' => 'callout', 'html' => $evil, 'tone' => $evil],
    ['type' => 'button', 'label' => $evil, 'url' => 'https://a.com/' . $evil], ['type' => 'image', 'key' => $K1, 'alt' => $evil, 'caption' => $evil, 'size' => $evil], ['type' => 'imagetext', 'key' => $K1, 'alt' => $evil, 'html' => $evil, 'side' => $evil],
    ['type' => 'video', 'source' => 'upload', 'key' => $K2, 'caption' => $evil], ['type' => 'video', 'source' => 'link', 'provider' => $evil, 'vid' => $evil, 'title' => $evil], ['type' => 'file', 'key' => $K3, 'name' => $evil],
    ['type' => 'columns', 'count' => $evil, 'cols' => [$evil, $evil]], ['type' => 'accordion', 'items' => [['title' => $evil, 'html' => $evil]]], ['type' => 'steps', 'items' => [['title' => $evil, 'html' => $evil]]],
    ['type' => 'tabs', 'items' => [['title' => $evil, 'html' => $evil]]], ['type' => 'flipcards', 'cards' => [['front' => $evil, 'back' => $evil]]], ['type' => 'check', 'question' => $evil, 'options' => [['text' => $evil, 'correct' => true], ['text' => $evil]], 'explanation' => $evil],
    ['type' => 'text', 'html' => '<a href="javascript:alert(1)">x</a><a href="https://ok.com/" onmouseover="alert(1)">y</a>', 'id' => '"><script>'],
], $media);
$attackPage = BlockRenderer::render($attack, $url);
$attackBody = preg_replace('#<style>.*?</style>#s', '', $attackPage);
check('attack: no script element in the page', stripos($attackBody, '<script') === false);
check('attack: no javascript: address in the page', stripos($attackBody, 'javascript:') === false, substr($attackBody, max(0, (int)stripos($attackBody, 'javascript:') - 80), 160));
check('attack: no tag that is not one of ours', preg_match_all('/<([a-z][a-z0-9]*)/i', $attackBody, $m) && count(array_diff(array_unique(array_map('strtolower', $m[1])), ['div', 'h2', 'h3', 'p', 'ul', 'ol', 'li', 'blockquote', 'cite', 'hr', 'a', 'figure', 'img', 'figcaption', 'video', 'iframe', 'span', 'strong', 'em', 'u', 'br', 'details', 'summary', 'input', 'label', 'b'])) === 0, json_encode(array_unique($m[1] ?? [])));
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">' . $attackPage);
$badAttrs = [];
$allowedAttrs = ['class', 'href', 'target', 'rel', 'src', 'alt', 'loading', 'title', 'for', 'id', 'name', 'type', 'checked', 'controls', 'preload', 'playsinline', 'allowfullscreen', 'allow', 'referrerpolicy', 'download'];
foreach ($dom->getElementsByTagName('*') as $el) {
    foreach ($el->attributes as $attr) {
        if (!in_array($attr->name, $allowedAttrs, true)) {
            $badAttrs[] = $el->nodeName . '@' . $attr->name;
        }
    }
}
check('attack: every attribute of every element is one we make, so there is no event attribute and nothing broke out of a quote', $badAttrs === [], implode(',', $badAttrs));
check('attack: every link and source in the page is http, https, mailto, tel or one of our files', (function () use ($dom) {
    foreach (['a' => 'href', 'img' => 'src', 'video' => 'src', 'iframe' => 'src'] as $tag => $attr) {
        foreach ($dom->getElementsByTagName($tag) as $el) {
            if (!preg_match('#^(https?://|mailto:|tel:|/files/)#i', $el->getAttribute($attr))) {
                return false;
            }
        }
    }

    return true;
})());

echo $failed === 0 ? "all block checks passed ($passed)\n" : "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
