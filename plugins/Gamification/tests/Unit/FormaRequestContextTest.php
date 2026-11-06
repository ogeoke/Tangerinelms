<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\Tangerine365RequestContext;

/**
 * The plugin's request boundary against Forma's ACTUAL input escaping:
 * lib/lib.filterinput.php FilterInput::sanitize() (boot step
 * "filteringInput") runs addslashes() on every POST scalar. The values a
 * handler receives must be exactly what the browser sent - restored once,
 * genuine backslashes kept - and nothing may be stripped when Forma did not
 * escape the request.
 */
final class Tangerine365RequestContextTest extends TestCase
{
    /** Values an admin or learner may legitimately type. */
    private const SENT = [
        'apostrophe' => "John's Poll",
        'quotes' => 'The "Best" Course',
        'backslash' => 'C:\\Training\\Course',
        'json' => '{"operator":"equals","value":"John\'s \\"Course\\""}',
        'ampersand' => 'Learning & Development',
        'unicode' => 'Ẹ̀kọ́ & Training',
        'trailing backslash' => 'path\\',
        'double backslash' => 'a\\\\b',
        'nested' => ['options' => ['12', "O'Neil"], 'deep' => ['x' => 'C:\\a"b\'c']],
    ];

    /** Forma's real FilterInput, as it runs for a god admin (tool "none": addslashes only). */
    private static function formaEscape(array $post): array
    {
        $file = dirname(__DIR__, 4) . '/lib/lib.filterinput.php';
        if (!is_file($file)) {
            self::markTestSkipped('Forma core (lib/lib.filterinput.php) is not available next to the plugin.');
        }
        if (!defined('IN_TANGERINE365')) {
            define('IN_TANGERINE365', true);
        }
        require_once $file;
        $saved = [$_GET, $_POST, $_COOKIE, $_SERVER];
        try {
            $_GET = [];
            $_COOKIE = [];
            $_POST = $post;
            $filter = new \FilterInput();
            $filter->tool = 'none';
            $filter->sanitize();
            return $_POST;
        } finally {
            [$_GET, $_POST, $_COOKIE, $_SERVER] = $saved;
        }
    }

    public function testFormasEscapingIsReversedExactlyOnce(): void
    {
        $escaped = self::formaEscape(self::SENT);
        $this->assertSame("John\\'s Poll", $escaped['apostrophe'], 'the contract: Forma adds slashes');
        $this->assertSame('C:\\\\Training\\\\Course', $escaped['backslash'], 'a typed backslash is escaped to two');
        $this->assertSame(self::SENT, Tangerine365RequestContext::fromForma($escaped, true), 'every value restored exactly as typed');
        $restored = Tangerine365RequestContext::fromForma($escaped, true);
        $this->assertSame(['operator' => 'equals', 'value' => 'John\'s "Course"'], json_decode($restored['json'], true), 'JSON from a builder decodes');
        $this->assertSame('C:\\Training\\Course', $restored['backslash'], 'genuine backslashes survive');
        $this->assertSame('Ẹ̀kọ́ & Training', $restored['unicode']);
    }

    public function testNothingIsStrippedWhenFormaDidNotEscape(): void
    {
        $this->assertSame(self::SENT, Tangerine365RequestContext::fromForma(self::SENT, false), 'an unescaped request keeps every backslash');
        $this->assertFalse(Tangerine365RequestContext::formaEscapedInput(), 'outside a Forma request (no Boot log), nothing is assumed escaped');
    }
}
