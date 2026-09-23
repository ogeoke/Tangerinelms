<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/bootstrap_graph_tests.php';
require_once dirname(__DIR__) . '/Features/lib/ProviderInterface.php';
require_once dirname(__DIR__) . '/Features/lib/ProviderException.php';
require_once dirname(__DIR__) . '/Features/lib/SecretCodec.php';
require_once dirname(__DIR__) . '/Features/lib/GraphTokenCache.php';
require_once dirname(__DIR__) . '/Features/lib/GraphHttpTransport.php';
require_once dirname(__DIR__) . '/Features/lib/MicrosoftGraphClient.php';
require_once dirname(__DIR__) . '/Features/lib/OrganizerResolver.php';
require_once dirname(__DIR__) . '/Features/lib/TeamsProvider.php';
require_once __DIR__ . '/support/FakeGraphHttpTransport.php';

use Plugin\Tangerinelive\Features\Lib\OrganizerResolver;
use Plugin\Tangerinelive\Features\Lib\TeamsProvider;

/** TeamsProvider::deleteMeeting() end-to-end against a fake transport (Phase 2.1 §17). */
final class TeamsProviderDeleteTest extends TestCase
{
    private const EXISTING_ID = 'organizer@contoso.com::MSpkYzE3NjctYmZiMi04Zd';

    protected function setUp(): void
    {
        ApplicationLogger::resetCalls();
        reset_test_token_cache_store();
        OrganizerResolver::resetCacheForTesting();
    }

    private function config(): array
    {
        return [
            'enabled' => true,
            'ms_tenant_id' => 'tenant-1',
            'client_id' => 'client-1',
            'client_secret' => 'secret-1',
        ];
    }

    private function queueAuth(FakeGraphHttpTransport $transport): void
    {
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);
    }

    public function test204IsSuccess(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueResponse(204, null);

        $provider = new TeamsProvider($this->config(), $transport);
        $result = $provider->deleteMeeting(self::EXISTING_ID);

        $this->assertTrue($result);
        $deleteCall = $transport->calls[1];
        $this->assertSame('DELETE', $deleteCall['method']);
        $this->assertContains('/users/organizer%40contoso.com/onlineMeetings/MSpkYzE3NjctYmZiMi04Zd', $deleteCall['url']);
    }

    public function test404IsTreatedAsAlreadyDeleted(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(404, ['error' => ['code' => 'ResourceNotFound']]);

        $provider = new TeamsProvider($this->config(), $transport);

        $this->assertTrue($provider->deleteMeeting(self::EXISTING_ID));
    }

    public function test403IsFailure(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(403, ['error' => ['code' => 'Forbidden']]);

        $provider = new TeamsProvider($this->config(), $transport);

        $this->assertFalse($provider->deleteMeeting(self::EXISTING_ID));
    }

    public function test500ExhaustsRetriesAndFails(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(500, ['error' => ['code' => 'InternalError']], ['retry-after' => '0']);
        $transport->queueJsonResponse(500, ['error' => ['code' => 'InternalError']], ['retry-after' => '0']);
        $transport->queueJsonResponse(500, ['error' => ['code' => 'InternalError']], ['retry-after' => '0']);

        $provider = new TeamsProvider($this->config(), $transport);

        $this->assertFalse($provider->deleteMeeting(self::EXISTING_ID));
    }

    public function test500ThenSuccessOnRetry(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(500, ['error' => ['code' => 'InternalError']], ['retry-after' => '0']);
        $transport->queueResponse(204, null);

        $provider = new TeamsProvider($this->config(), $transport);

        $this->assertTrue($provider->deleteMeeting(self::EXISTING_ID));
    }

    public function testLegacyFabricatedIdNeverCallsGraph(): void
    {
        $transport = new FakeGraphHttpTransport(); // empty queue

        $provider = new TeamsProvider($this->config(), $transport);
        $result = $provider->deleteMeeting('teams-a1b2c3d4e5f6');

        $this->assertTrue($result, 'a legacy row with nothing real on Graph should be treated as successfully deleted locally');
        $this->assertCount(0, $transport->calls, 'never send a legacy fabricated id to Microsoft Graph');
    }

    public function testEmptyIdReturnsFalseAndNeverCallsGraph(): void
    {
        $transport = new FakeGraphHttpTransport();

        $provider = new TeamsProvider($this->config(), $transport);

        $this->assertFalse($provider->deleteMeeting(''));
        $this->assertCount(0, $transport->calls);
    }

    public function testUnconfiguredReturnsFalseWithoutCallingGraph(): void
    {
        $transport = new FakeGraphHttpTransport();

        $provider = new TeamsProvider([], $transport);

        $this->assertFalse($provider->deleteMeeting(self::EXISTING_ID));
        $this->assertCount(0, $transport->calls);
    }
}
