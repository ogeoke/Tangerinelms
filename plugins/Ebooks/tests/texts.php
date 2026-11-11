<?php

/**
 * The texts of the Ebooks plugin in the LMS's Language management.
 *
 * Every text a person sees is written in the code in English, through Text::t('...') (PHP) or $t('...') in the screens (the texts of a script come from the page,
 * made with $t), and every message a service gives back is a plain English sentence made with Text::t. This tool finds them all and writes them, as English
 * keys, into translations/lang[english].xml (between two marker lines), which the Plugin Manager imports into the Language management when the plugin is
 * installed or updated. The menu entry, the permissions and the labels of the settings are written by hand in the same file, outside the markers.
 *
 *   php plugins/Ebooks/tests/texts.php            checks that the file is up to date and that no screen has a text outside a translation call (exit code 1 if not)
 *   php plugins/Ebooks/tests/texts.php --write    writes the file
 */

require_once __DIR__ . '/../src/Support/Text.php';

use Plugin\Ebooks\Support\Text;

$root = dirname(__DIR__);
$unquote = static function (string $s): string {
    return str_replace(["\\'", '\\\\'], ["'", '\\'], $s);
};

$found = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    $path = str_replace('\\', '/', (string)$file);
    if (substr($path, -4) !== '.php' || strpos($path, '/tests/') !== false || strpos($path, '/vendor/') !== false || strpos($path, '/db/') !== false) {
        continue;
    }
    $src = (string)file_get_contents($path);
    if (preg_match_all("/(?:\\bText::t|\\\$t)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $src, $m)) {
        foreach ($m[1] as $s) {
            $found[$unquote($s)] = true;
        }
    }
    // a text in double quotes would not be found: the plugin does not use them in translation calls
    if (preg_match("/(?:\\bText::t|\\\$t)\\(\\s*\"/", $src)) {
        $problems[] = substr($path, strlen($root) + 1) . ' has a translation call with a double-quoted text: use single quotes so that the tool finds it';
    }
}
$texts = array_keys($found);
sort($texts, SORT_STRING);

$cdata = static function (string $s): string {
    return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>';
};
$block = "            <!-- BEGIN GENERATED TEXTS: made by plugins/Ebooks/tests/texts.php, do not edit by hand -->\n            <module id=\"" . Text::MODULE . "\">\n";
foreach ($texts as $english) {
    $block .= '                <key id="' . Text::MODULE . '&amp;' . Text::key($english) . '" attributes="" save_date="2026-11-11 00:00:00">' . $cdata($english) . "</key>\n";
}
$block .= "            </module>\n            <!-- END GENERATED TEXTS -->\n";

$problems = $problems ?? [];
$write = in_array('--write', $argv ?? [], true);
$file = $root . '/translations/lang[english].xml';
$xml = (string)file_get_contents($file);
$pattern = '#[ ]*<!-- BEGIN GENERATED TEXTS.*?<!-- END GENERATED TEXTS -->\n#s';
$updated = preg_match($pattern, $xml)
    ? preg_replace_callback($pattern, static function () use ($block): string { return $block; }, $xml, 1)
    : preg_replace('#([ ]*</platform>)#', str_replace('\\', '\\\\', $block) . '$1', $xml, 1);
if ($updated !== $xml) {
    if ($write) {
        file_put_contents($file, $updated);
        echo 'written: translations/lang[english].xml (' . count($texts) . " texts)\n";
    } else {
        $problems[] = 'translations/lang[english].xml is out of date: run php plugins/Ebooks/tests/texts.php --write';
    }
} else {
    echo 'ok: translations/lang[english].xml (' . count($texts) . " texts)\n";
}
if (@simplexml_load_string($updated) === false) {
    $problems[] = 'translations/lang[english].xml is not valid XML';
}

// no screen has a text in plain HTML: what a person reads is in a translation call, so it can be translated
$views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/Features', FilesystemIterator::SKIP_DOTS));
foreach ($views as $f) {
    $path = str_replace('\\', '/', (string)$f);
    if (substr($path, -4) !== '.php' || strpos($path, '/views/') === false) {
        continue;
    }
    $src = (string)file_get_contents($path);
    $src = preg_replace('#<(script|style)\b.*?</\1>#s', '', $src);
    $src = preg_replace('#<\?(?:php|=).*?\?>#s', '', $src);
    $src = preg_replace('#<[^>]*>#s', ' ', $src);
    $src = preg_replace('#&[a-z]+;#i', ' ', $src);
    if (preg_match_all('#[A-Za-z]{3,}[^\n]{0,40}#', $src, $m)) {
        foreach ($m[0] as $bit) {
            $problems[] = substr($path, strlen($root) + 1) . ' has text outside a translation call: ' . trim($bit);
        }
    }
}

// every setting of the plugin has a label for the LMS's settings screen
$php = (string)file_get_contents($root . '/Plugin.php');
preg_match_all("/'(ebooks_[a-z_]+)' => \\[/", $php, $m);
foreach ($m[1] as $setting) {
    if (strpos($xml, 'id="ebooks&amp;_' . strtoupper($setting) . '"') === false) {
        $problems[] = "the setting $setting has no label in translations/lang[english].xml";
    }
}
// the key of a text is stable, and the same text always has the same key
if (Text::key('Add a book') !== Text::key('Add a book') || Text::key('Add a book') === Text::key('Add a bool')) {
    $problems[] = 'Text::key() is not stable';
}
foreach ($problems as $p) {
    echo "FAIL: $p\n";
}
if (!$problems) {
    echo "all texts of Ebooks are in the Language management file\n";
}
exit($problems ? 1 : 0);
