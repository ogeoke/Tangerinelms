<?php

use PHPUnit\Framework\TestCase;

if (!defined('IN_TANGERINE365')) {
    define('IN_TANGERINE365', true);
}

require_once dirname(__DIR__) . '/Features/lib/MicrosoftGraphClient.php';

use Plugin\Tangerinelive\Features\Lib\MicrosoftGraphClient;

/**
 * MicrosoftGraphClient::parseRetryAfter() decides how long the bounded-retry
 * loop (Phase 2 §11) waits after a 429/5xx response. Retry-After is defined
 * by RFC 9110 as either an integer number of seconds or an HTTP-date — both
 * forms, plus absent/malformed headers, are covered here without needing a
 * live Graph call.
 */
final class MicrosoftGraphClientRetryAfterTest extends TestCase
{
    public function testAbsentHeaderReturnsNull(): void
    {
        $this->assertNull(MicrosoftGraphClient::parseRetryAfter([]));
    }

    public function testIntegerSecondsForm(): void
    {
        $this->assertSame(30, MicrosoftGraphClient::parseRetryAfter(['retry-after' => '30']));
    }

    public function testZeroSecondsForm(): void
    {
        $this->assertSame(0, MicrosoftGraphClient::parseRetryAfter(['retry-after' => '0']));
    }

    public function testEmptyValueReturnsNull(): void
    {
        $this->assertNull(MicrosoftGraphClient::parseRetryAfter(['retry-after' => '   ']));
    }

    public function testHttpDateFormIsParsedToSecondsFromNow(): void
    {
        $future = gmdate('D, d M Y H:i:s', time() + 120) . ' GMT';
        $result = MicrosoftGraphClient::parseRetryAfter(['retry-after' => $future]);

        $this->assertNotNull($result);
        // Allow a couple seconds of slack for test execution time.
        $this->assertGreaterThanOrEqual(115, $result);
        $this->assertLessThanOrEqual(120, $result);
    }

    public function testUnparseableDateReturnsNull(): void
    {
        $this->assertNull(MicrosoftGraphClient::parseRetryAfter(['retry-after' => 'not-a-date-or-a-number']));
    }

    public function testPastDateClampsToZeroNotNegative(): void
    {
        $past = gmdate('D, d M Y H:i:s', time() - 3600) . ' GMT';
        $this->assertSame(0, MicrosoftGraphClient::parseRetryAfter(['retry-after' => $past]));
    }
}
