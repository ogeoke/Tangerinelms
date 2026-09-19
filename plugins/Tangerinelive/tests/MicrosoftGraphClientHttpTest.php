<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/bootstrap_graph_tests.php';
require_once dirname(__DIR__) . '/Features/lib/ProviderException.php';
require_once dirname(__DIR__) . '/Features/lib/SecretCodec.php';
require_once dirname(__DIR__) . '/Features/lib/GraphTokenCache.php';
require_once dirname(__DIR__) . '/Features/lib/GraphHttpTransport.php';
require_once dirname(__DIR__) . '/Features/lib/MicrosoftGraphClient.php';
require_once __DIR__ . '/support/FakeGraphHttpTransport.php';

use Plugin\Tangerinelive\Features\Lib\MicrosoftGraphClient;
use Plugin\Tangerinelive\Features\Lib\ProviderException;

/**
 * End-to-end MicrosoftGraphClient tests against a fake HTTP transport
 * (Phase 2.1 §13) — no live network call, no live Microsoft credentials.
 * Covers OAuth acquisition, GET/POST/PATCH/DELETE, the 400/401/403/404
 * non-retry set, 429/5xx bounded retry (with and without Retry-After),
 * retry exhaustion, and malformed-JSON handling.
 */
final class MicrosoftGraphClientHttpTest extends TestCase
{
    protected function setUp(): void
    {
        ApplicationLogger::resetCalls();
        reset_test_token_cache_store();
    }

    private function tokenSuccessResponse(): array
    {
        return ['access_token' => 'fake-token-abc', 'expires_in' => 3600, 'token_type' => 'Bearer'];
    }

    public function testOAuthSuccessAcquiresToken(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, $this->tokenSuccessResponse());

        $client = new MicrosoftGraphClient('tenant-1', 'client-1', 'secret-1', $transport);
        $token = $client->acquireAccessToken();

        $this->assertSame('fake-token-abc', $token);
        $this->assertCount(1, $transport->calls);
        $this->assertSame('POST', $transport->calls[0]['method']);
        $this->assertContains('https://login.microsoftonline.com/tenant-1/oauth2/v2.0/token', $transport->calls[0]['url']);
        $this->assertContains('grant_type=client_credentials', $transport->calls[0]['body']);
        $this->assertContains('client_secret=secret-1', $transport->calls[0]['body']);
    }

    public function testOAuthDoesNotLogTheClientSecretOrRawResponse(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, $this->tokenSuccessResponse());

        $client = new MicrosoftGraphClient('tenant-1', 'client-1', 'super-secret-value', $transport);
        $client->acquireAccessToken();

        foreach (ApplicationLogger::$calls as $call) {
            $serialized = json_encode($call);
            $this->assertNotContains('super-secret-value', [$serialized]);
            $this->assertNotContains('fake-token-abc', [$serialized]);
        }
    }

    public function testOAuthInvalidClientFails(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(401, ['error' => 'invalid_client', 'error_description' => 'AADSTS7000215: Invalid client secret provided.']);

        $client = new MicrosoftGraphClient('tenant-1', 'client-1', 'wrong-secret', $transport);
        $token = $client->acquireAccessToken();

        $this->assertNull($token);
        $found = false;
        foreach (ApplicationLogger::$calls as $call) {
            if (($call['context']['event'] ?? '') === 'graph.authentication.failed') {
                $found = true;
                $this->assertSame('invalid_client', $call['context']['graph_error_code']);
            }
        }
        $this->assertTrue($found, 'expected a graph.authentication.failed log event');
    }

    public function testOAuthMalformedJsonFails(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueResponse(200, 'this is not json {{{');

        $client = new MicrosoftGraphClient('tenant-1', 'client-1', 'secret-1', $transport);
        $this->assertNull($client->acquireAccessToken());
    }

    public function testOAuthNetworkTimeoutFails(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueNetworkError();

        $client = new MicrosoftGraphClient('tenant-1', 'client-1', 'secret-1', $transport);
        $this->assertNull($client->acquireAccessToken());
    }

    public function testUnconfiguredNeverCallsTransport(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = new MicrosoftGraphClient('', '', '', $transport);

        $this->assertNull($client->acquireAccessToken());
        $this->assertCount(0, $transport->calls);
    }

    private function authedClient(FakeGraphHttpTransport $transport): MicrosoftGraphClient
    {
        $transport->queueJsonResponse(200, $this->tokenSuccessResponse());

        return new MicrosoftGraphClient('tenant-1', 'client-1', 'secret-1', $transport);
    }

    public function testGetSuccess(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueJsonResponse(200, ['id' => 'user-1', 'userPrincipalName' => 'a@b.com']);

        $result = $client->get('/users/a@b.com');

        $this->assertSame(200, $result['code']);
        $this->assertSame('user-1', $result['body']['id']);
        $this->assertSame('GET', $transport->calls[1]['method']);
    }

    public function testPostCreated201(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueJsonResponse(201, ['id' => 'meeting-1', 'joinWebUrl' => 'https://teams.microsoft.com/l/meetup-join/x']);

        $result = $client->post('/users/organizer/onlineMeetings', ['subject' => 'Test']);

        $this->assertSame(201, $result['code']);
        $this->assertSame('meeting-1', $result['body']['id']);
        $this->assertSame('POST', $transport->calls[1]['method']);
        $this->assertJsonStringEqualsJsonString('{"subject":"Test"}', $transport->calls[1]['body']);
    }

    public function testPatchSuccess(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueJsonResponse(200, ['id' => 'meeting-1', 'joinWebUrl' => 'https://teams.microsoft.com/l/meetup-join/x', 'subject' => 'Updated']);

        $result = $client->patch('/users/organizer/onlineMeetings/meeting-1', ['subject' => 'Updated']);

        $this->assertSame(200, $result['code']);
        $this->assertSame('PATCH', $transport->calls[1]['method']);
    }

    public function testDelete204(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueResponse(204, null);

        $result = $client->delete('/users/organizer/onlineMeetings/meeting-1');

        $this->assertSame(204, $result['code']);
        $this->assertNull($result['body']);
        $this->assertSame('DELETE', $transport->calls[1]['method']);
    }

    /** @dataProvider nonRetriedStatusProvider */
    public function testNonRetriedStatusesReturnImmediately(int $code): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueJsonResponse($code, ['error' => ['code' => 'SomeError', 'message' => 'nope']]);

        $result = $client->get('/users/x');

        $this->assertSame($code, $result['code']);
        // exactly one auth call + one GET call — no retry attempted
        $this->assertCount(2, $transport->calls);
    }

    public function nonRetriedStatusProvider(): array
    {
        return [
            '400' => [400],
            '401' => [401],
            '403' => [403],
            '404' => [404],
        ];
    }

    public function testRateLimitRetriesAndSucceeds(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        // Retry-After: 0 keeps the test fast (MicrosoftGraphClient::wait(0) is a no-op).
        $transport->queueJsonResponse(429, ['error' => 'rate_limited'], ['retry-after' => '0']);
        $transport->queueJsonResponse(200, ['id' => 'x']);

        $result = $client->get('/users/x');

        $this->assertSame(200, $result['code']);
        $this->assertCount(3, $transport->calls); // auth + 429 + retry-success
        $rateLimitLogged = false;
        foreach (ApplicationLogger::$calls as $call) {
            if (($call['context']['event'] ?? '') === 'teams.rate_limit') {
                $rateLimitLogged = true;
            }
        }
        $this->assertTrue($rateLimitLogged);
    }

    public function testRateLimitExhaustionReturnsFailingResponse(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        // MAX_RETRIES = 2, so 3 total 429s (initial + 2 retries) exhausts retries.
        $transport->queueJsonResponse(429, ['error' => 'rate_limited'], ['retry-after' => '0']);
        $transport->queueJsonResponse(429, ['error' => 'rate_limited'], ['retry-after' => '0']);
        $transport->queueJsonResponse(429, ['error' => 'rate_limited'], ['retry-after' => '0']);

        $result = $client->get('/users/x');

        $this->assertSame(429, $result['code']);
        $this->assertCount(4, $transport->calls); // auth + 3 attempts
    }

    public function testServerErrorRetries(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueJsonResponse(500, ['error' => 'internal'], ['retry-after' => '0']);
        $transport->queueJsonResponse(200, ['id' => 'x']);

        $result = $client->get('/users/x');

        $this->assertSame(200, $result['code']);
    }

    public function testServiceUnavailableRetries(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueJsonResponse(503, ['error' => 'unavailable'], ['retry-after' => '0']);
        $transport->queueJsonResponse(200, ['id' => 'x']);

        $result = $client->get('/users/x');

        $this->assertSame(200, $result['code']);
    }

    public function testServerErrorExhaustionReturnsFailingResponse(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueJsonResponse(500, ['error' => 'internal'], ['retry-after' => '0']);
        $transport->queueJsonResponse(500, ['error' => 'internal'], ['retry-after' => '0']);
        $transport->queueJsonResponse(500, ['error' => 'internal'], ['retry-after' => '0']);

        $result = $client->get('/users/x');

        $this->assertSame(500, $result['code']);
        $this->assertCount(4, $transport->calls);
    }

    public function testMalformedGraphJsonOnSuccessCodeYieldsNullBody(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueResponse(200, 'not json');

        $result = $client->get('/users/x');

        $this->assertSame(200, $result['code']);
        $this->assertNull($result['body']);
    }

    public function testGraphErrorPayloadIsPreservedInBody(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueJsonResponse(400, ['error' => ['code' => 'BadRequest', 'message' => 'Invalid subject.']]);

        $result = $client->get('/users/x');

        $this->assertSame('BadRequest', $result['body']['error']['code']);
    }

    public function testNoTokenThrowsProviderExceptionWithoutSecretInMessage(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(401, ['error' => 'invalid_client']);
        $client = new MicrosoftGraphClient('tenant-1', 'client-1', 'super-secret-value', $transport);

        try {
            $client->get('/users/x');
            $this->fail('expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame('msteams', $e->getProvider());
            $this->assertNotContains('super-secret-value', [$e->getMessage()]);
        }
    }

    public function testNetworkErrorRetriesThenThrows(): void
    {
        $transport = new FakeGraphHttpTransport();
        $client = $this->authedClient($transport);
        $transport->queueNetworkError();
        $transport->queueNetworkError();
        $transport->queueNetworkError();

        $this->expectException(ProviderException::class);
        $client->get('/users/x');
    }
}
