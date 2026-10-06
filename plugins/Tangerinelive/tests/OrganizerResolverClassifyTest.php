<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/bootstrap_graph_tests.php';
require_once dirname(__DIR__) . '/Features/lib/ProviderException.php';
require_once dirname(__DIR__) . '/Features/lib/OrganizerResolver.php';

use Plugin\Tangerinelive\Features\Lib\OrganizerResolver;
use Plugin\Tangerinelive\Features\Lib\ProviderException;

/**
 * Covers the exact bug Phase 2.1 §4 asked to fix: organizer resolution must
 * NOT treat every Graph error as "this instructor doesn't have an account".
 * classifyInstructorLookup(code, body) is the pure decision extracted from
 * checkInstructorOnGraph() — see OrganizerResolver.php — tested directly
 * here without a live Graph client, network mocking, or a Tangerine365
 * user/ACL dependency.
 */
final class OrganizerResolverClassifyTest extends TestCase
{
    protected function setUp(): void
    {
        OrganizerResolver::resetCacheForTesting();
    }

    public function testFoundInstructorReturnsTrue(): void
    {
        $this->assertTrue(OrganizerResolver::classifyInstructorLookup(200, ['id' => 'abc-123']));
    }

    public function testNotFoundInstructorReturnsFalse(): void
    {
        $this->assertFalse(OrganizerResolver::classifyInstructorLookup(404, null));
    }

    public function test200WithoutIdIsNotTreatedAsFound(): void
    {
        // A 200 with an empty/missing id would be a malformed response, not a
        // real match — must not be treated as "found" just because the status
        // code looks right.
        $this->expectException(ProviderException::class);
        OrganizerResolver::classifyInstructorLookup(200, ['id' => '']);
    }

    /**
     * The core fix: 401/403/429/5xx must throw, NOT be silently treated as
     * "instructor not found -> fall back to default organizer".
     *
     * @dataProvider infrastructureErrorProvider
     */
    public function testInfrastructureErrorsThrowRatherThanFallingBack(int $code): void
    {
        try {
            OrganizerResolver::classifyInstructorLookup($code, null);
            $this->fail('expected ProviderException for HTTP ' . $code);
        } catch (ProviderException $e) {
            $this->assertSame('msteams', $e->getProvider());
            $this->assertSame('organizer_resolve', $e->getOperation());
            $this->assertSame($code, $e->getHttpStatus());
        }
    }

    public function infrastructureErrorProvider(): array
    {
        return [
            '401 unauthorized' => [401],
            '403 forbidden' => [403],
            '429 rate limited' => [429],
            '500 internal error' => [500],
            '502 bad gateway' => [502],
            '503 unavailable' => [503],
        ];
    }

    public function testExceptionMessageDiffersByStatus(): void
    {
        $messages = [];
        foreach ([401, 403, 429, 500] as $code) {
            try {
                OrganizerResolver::classifyInstructorLookup($code, null);
            } catch (ProviderException $e) {
                $messages[$code] = $e->getMessage();
            }
        }

        // Each status should produce a distinct, status-appropriate message —
        // not one generic "something went wrong" for every case.
        $this->assertCount(4, array_unique($messages));
    }

    public function testInfrastructureErrorLogsASanitizedEvent(): void
    {
        ApplicationLogger::resetCalls();

        try {
            OrganizerResolver::classifyInstructorLookup(403, null);
        } catch (ProviderException $e) {
            // expected
        }

        $found = false;
        foreach (ApplicationLogger::$calls as $call) {
            if (($call['context']['event'] ?? '') === 'teams.organizer.resolve.failed') {
                $found = true;
                $this->assertSame(403, $call['context']['http_status']);
            }
        }
        $this->assertTrue($found);
    }

    /**
     * resolve() with creatorUserId = 0 never touches Tangerine365User/ACL (see
     * OrganizerResolver::getInstructorEmail()'s own early-return), so its
     * no-instructor-email fallback paths are testable without a live app —
     * this is genuine coverage of resolve()'s public behavior, not just
     * decide()/classifyInstructorLookup() in isolation.
     */
    public function testResolveWithNoCreatorFallsBackToDefaultOrganizer(): void
    {
        // $client is never called down this path (no instructor email to look up).
        $client = $this->createGraphClientThatMustNotBeCalled();

        $organizer = OrganizerResolver::resolve($client, ['default_organizer' => 'default@contoso.com'], 0);

        $this->assertSame('default@contoso.com', $organizer);
    }

    public function testResolveWithNoCreatorAndNoDefaultThrowsConfigurationError(): void
    {
        $client = $this->createGraphClientThatMustNotBeCalled();

        // A distinct ms_tenant_id from the other resolve() test above, so
        // OrganizerResolver's own in-process resolution cache (keyed by
        // "$creatorUserId:$ms_tenant_id") doesn't return that test's cached
        // organizer instead of genuinely re-resolving with this empty config.
        $this->expectException(ProviderException::class);
        OrganizerResolver::resolve($client, ['ms_tenant_id' => 'tenant-with-no-default'], 0);
    }

    private function createGraphClientThatMustNotBeCalled()
    {
        require_once dirname(__DIR__) . '/Features/lib/GraphHttpTransport.php';
        require_once dirname(__DIR__) . '/Features/lib/GraphTokenCache.php';
        require_once dirname(__DIR__) . '/Features/lib/SecretCodec.php';
        require_once dirname(__DIR__) . '/Features/lib/MicrosoftGraphClient.php';
        require_once __DIR__ . '/support/FakeGraphHttpTransport.php';

        // An empty queue: if resolve() ever calls Graph down this path, the
        // fake throws immediately, failing the test loudly instead of silently.
        $transport = new FakeGraphHttpTransport();

        return new \Plugin\Tangerinelive\Features\Lib\MicrosoftGraphClient('t', 'c', 's', $transport);
    }
}
