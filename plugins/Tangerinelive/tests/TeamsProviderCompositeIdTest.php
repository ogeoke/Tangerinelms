<?php

use PHPUnit\Framework\TestCase;

if (!defined('IN_TANGERINE365')) {
    define('IN_TANGERINE365', true);
}

require_once dirname(__DIR__) . '/Features/lib/ProviderInterface.php';
require_once dirname(__DIR__) . '/Features/lib/ProviderException.php';
require_once dirname(__DIR__) . '/Features/lib/TeamsProvider.php';

use Plugin\Tangerinelive\Features\Lib\TeamsProvider;

/**
 * TeamsProvider::isRealMeetingId() is the sole thing standing between "call
 * Microsoft Graph" and "this is Phase 1's legacy fabricated data" — see
 * Phase 2 §18. These cases are the exact ones that matter: a real composite
 * id, the known legacy "teams-xxxxxxxxxxxx" shape, and edge cases (empty,
 * malformed) that must never be sent to Graph.
 */
final class TeamsProviderCompositeIdTest extends TestCase
{
    /** @dataProvider idProvider */
    public function testIsRealMeetingId(string $id, bool $expected): void
    {
        $this->assertSame($expected, TeamsProvider::isRealMeetingId($id));
    }

    public function idProvider(): array
    {
        return [
            'real graph composite id' => ['organizer@contoso.com::MSpkYzE3NjctYmZiMi04ZdFpHRTNaR1F6WGhyZWFkLnYy', true],
            'real composite id with graph object id organizer' => ['8716745d-77a9-4be3-afff-009e4b81658e::MSpkYzE3NjctYmZiMi04Zd', true],
            'legacy fabricated id (phase 1)' => ['teams-a1b2c3d4e5f6', false],
            'empty id' => ['', false],
            'whitespace only' => ['   ', false],
            'missing separator entirely' => ['organizer@contoso.comMSpkYzE3', false],
            'separator with empty organizer' => ['::MSpkYzE3NjctYmZiMi04Zd', false],
            'separator with empty graph id' => ['organizer@contoso.com::', false],
            'only separator' => ['::', false],
            'arbitrary unrelated string' => ['not-a-teams-id-at-all', false],
        ];
    }
}
