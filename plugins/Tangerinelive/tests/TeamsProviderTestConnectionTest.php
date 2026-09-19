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

use Plugin\Tangerinelive\Features\Lib\TeamsProvider;

/**
 * TeamsProvider::testConnection() status vocabulary (Phase 2.1 §5): must
 * distinguish connected / configuration_missing / authentication_failed /
 * organizer_not_found / application_access_policy_missing_or_insufficient_permissions
 * / rate_limited / graph_unavailable — never collapse them all into
 * "connected" or a single generic failure.
 */
final class TeamsProviderTestConnectionTest extends TestCase
{
    protected function setUp(): void
    {
        ApplicationLogger::resetCalls();
        reset_test_token_cache_store();
    }

    private function baseConfig(): array
    {
        return [
            'enabled' => true,
            'ms_tenant_id' => 'tenant-1',
            'client_id' => 'client-1',
            'client_secret' => 'secret-1',
        ];
    }

    public function testConfigurationMissingWhenNotConfigured(): void
    {
        $provider = new TeamsProvider([], new FakeGraphHttpTransport());
        $result = $provider->testConnection();

        $this->assertSame('configuration_missing', $result['status']);
    }

    public function testAuthenticationFailedOnBadCredentials(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(401, ['error' => 'invalid_client']);

        $provider = new TeamsProvider($this->baseConfig(), $transport);
        $result = $provider->testConnection();

        $this->assertSame('authentication_failed', $result['status']);
    }

    public function testConnectedWithNoDefaultOrganizerConfigured(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);

        $provider = new TeamsProvider($this->baseConfig(), $transport); // no default_organizer
        $result = $provider->testConnection();

        $this->assertSame('connected', $result['status']);
    }

    public function testOrganizerNotFoundWhenDefaultOrganizerDoes404(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);
        $transport->queueJsonResponse(404, ['error' => ['code' => 'ResourceNotFound']]);

        $config = $this->baseConfig();
        $config['default_organizer'] = 'ghost@contoso.com';
        $provider = new TeamsProvider($config, $transport);
        $result = $provider->testConnection();

        $this->assertSame('organizer_not_found', $result['status']);
    }

    public function testApplicationAccessPolicyStatusWhenOnlineMeetingsIs403(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);
        $transport->queueJsonResponse(200, ['id' => 'org-1', 'userPrincipalName' => 'organizer@contoso.com']);
        $transport->queueJsonResponse(403, ['error' => ['code' => 'Forbidden']]);

        $config = $this->baseConfig();
        $config['default_organizer'] = 'organizer@contoso.com';
        $provider = new TeamsProvider($config, $transport);
        $result = $provider->testConnection();

        $this->assertSame('application_access_policy_missing_or_insufficient_permissions', $result['status']);
    }

    public function testRateLimitedStatusOn429(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);
        // 429 without Retry-After still resolves quickly here since testConnection()
        // maps status codes directly rather than retrying (retries are request()'s
        // job — a single Graph call inside testConnection() surfaces 429 as-is).
        $transport->queueJsonResponse(429, ['error' => 'rate_limited'], ['retry-after' => '0']);
        $transport->queueJsonResponse(429, ['error' => 'rate_limited'], ['retry-after' => '0']);
        $transport->queueJsonResponse(429, ['error' => 'rate_limited'], ['retry-after' => '0']);

        $config = $this->baseConfig();
        $config['default_organizer'] = 'organizer@contoso.com';
        $provider = new TeamsProvider($config, $transport);
        $result = $provider->testConnection();

        $this->assertSame('rate_limited', $result['status']);
    }

    public function testGraphUnavailableStatusOn5xx(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);
        $transport->queueJsonResponse(503, ['error' => 'unavailable'], ['retry-after' => '0']);
        $transport->queueJsonResponse(503, ['error' => 'unavailable'], ['retry-after' => '0']);
        $transport->queueJsonResponse(503, ['error' => 'unavailable'], ['retry-after' => '0']);

        $config = $this->baseConfig();
        $config['default_organizer'] = 'organizer@contoso.com';
        $provider = new TeamsProvider($config, $transport);
        $result = $provider->testConnection();

        $this->assertSame('graph_unavailable', $result['status']);
    }

    public function testConnectedWhenOrganizerAndPermissionsAllCheckOut(): void
    {
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);
        $transport->queueJsonResponse(200, ['id' => 'org-1', 'userPrincipalName' => 'organizer@contoso.com']);
        $transport->queueJsonResponse(200, ['value' => []]);

        $config = $this->baseConfig();
        $config['default_organizer'] = 'organizer@contoso.com';
        $provider = new TeamsProvider($config, $transport);
        $result = $provider->testConnection();

        $this->assertSame('connected', $result['status']);
    }

    public function testNeverReturnsConnectedOnOAuthSuccessAloneWhenOrganizerCheckFails(): void
    {
        // Regression guard for the exact behavior Phase 2.1 §5 called out:
        // "do not report Connected merely because OAuth token acquisition worked".
        $transport = new FakeGraphHttpTransport();
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);
        $transport->queueJsonResponse(404, ['error' => ['code' => 'ResourceNotFound']]);

        $config = $this->baseConfig();
        $config['default_organizer'] = 'ghost@contoso.com';
        $provider = new TeamsProvider($config, $transport);
        $result = $provider->testConnection();

        $this->assertNotSame('connected', $result['status']);
    }
}
