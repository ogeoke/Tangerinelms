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
use Plugin\Tangerinelive\Features\Lib\ProviderException;
use Plugin\Tangerinelive\Features\Lib\TeamsProvider;

/** TeamsProvider::updateMeeting() end-to-end against a fake transport (Phase 2.1 §16). */
final class TeamsProviderUpdateTest extends TestCase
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
            'default_organizer' => 'organizer@contoso.com',
        ];
    }

    private function queueAuth(FakeGraphHttpTransport $transport): void
    {
        $transport->queueJsonResponse(200, ['access_token' => 'tok', 'expires_in' => 3600]);
    }

    public function testTitleOnlyChangeSendsOnlySubject(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(200, [
            'id' => 'MSpkYzE3NjctYmZiMi04Zd',
            'joinWebUrl' => 'https://teams.microsoft.com/x',
            'subject' => 'New Title',
        ]);

        $provider = new TeamsProvider($this->config(), $transport);
        $result = $provider->updateMeeting(self::EXISTING_ID, ['title' => 'New Title']);

        $patchCall = $transport->calls[1];
        $this->assertSame('PATCH', $patchCall['method']);
        $this->assertContains('/users/organizer%40contoso.com/onlineMeetings/MSpkYzE3NjctYmZiMi04Zd', $patchCall['url']);

        $sentBody = json_decode($patchCall['body'], true);
        $this->assertSame(['subject' => 'New Title'], $sentBody);
        $this->assertSame(self::EXISTING_ID, $result['provider_meeting_id']);
    }

    public function testTimeChangeSendsStartAndEndTogether(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(200, ['id' => 'MSpkYzE3NjctYmZiMi04Zd', 'joinWebUrl' => 'https://teams.microsoft.com/x']);

        $provider = new TeamsProvider($this->config(), $transport);
        $provider->updateMeeting(self::EXISTING_ID, [
            'start_time' => '2026-02-01 10:00:00',
            'end_time' => '2026-02-01 11:00:00',
        ]);

        $sentBody = json_decode($transport->calls[1]['body'], true);
        $this->assertSame('2026-02-01T10:00:00Z', $sentBody['startDateTime']);
        $this->assertSame('2026-02-01T11:00:00Z', $sentBody['endDateTime']);
    }

    public function testOnlyStartTimeSuppliedSendsNeitherRatherThanGuessingEnd(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(200, ['id' => 'MSpkYzE3NjctYmZiMi04Zd', 'joinWebUrl' => 'https://teams.microsoft.com/x']);

        $provider = new TeamsProvider($this->config(), $transport);
        // Only start_time present, end_time absent entirely — Graph requires
        // both together, so neither should be sent (never fabricate the
        // missing end time — Phase 2.1 §15/§16).
        $provider->updateMeeting(self::EXISTING_ID, ['start_time' => '2026-02-01 10:00:00']);

        $sentBody = json_decode($transport->calls[1]['body'], true);
        $this->assertArrayNotHasKey('startDateTime', $sentBody);
        $this->assertArrayNotHasKey('endDateTime', $sentBody);
    }

    public function testOrganizerIsNotReResolvedForAnExistingMeeting(): void
    {
        // Graph forbids changing the organizer after creation — the existing
        // composite id's organizer must be reused verbatim, never re-derived
        // via OrganizerResolver (which would hit Graph again unnecessarily
        // and could theoretically pick a different organizer).
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(200, ['id' => 'MSpkYzE3NjctYmZiMi04Zd', 'joinWebUrl' => 'https://teams.microsoft.com/x']);

        // No default_organizer and creator_id=0: if updateMeeting() tried to
        // re-resolve an organizer, this would throw before ever reaching Graph.
        $config = $this->config();
        unset($config['default_organizer']);
        $provider = new TeamsProvider($config, $transport);

        $result = $provider->updateMeeting(self::EXISTING_ID, ['title' => 'Still Works']);

        $this->assertSame('organizer@contoso.com', $result['provider_uuid']);
        // Exactly 2 calls: auth + PATCH. No extra /users/{organizer} lookup call.
        $this->assertCount(2, $transport->calls);
    }

    public function testGraph404IsSurfacedAsProviderException(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(404, ['error' => ['code' => 'ResourceNotFound', 'message' => 'not found']]);

        $provider = new TeamsProvider($this->config(), $transport);

        try {
            $provider->updateMeeting(self::EXISTING_ID, ['title' => 'X']);
            $this->fail('expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(404, $e->getHttpStatus());
        }
    }

    public function testGraph403IsSurfacedAsProviderException(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(403, ['error' => ['code' => 'Forbidden', 'message' => 'denied']]);

        $provider = new TeamsProvider($this->config(), $transport);

        try {
            $provider->updateMeeting(self::EXISTING_ID, ['title' => 'X']);
            $this->fail('expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(403, $e->getHttpStatus());
        }
    }

    public function testLegacyFabricatedMeetingIsRejectedNotSilentlyRecreated(): void
    {
        // Phase 2.1 §21: editing a legacy row must NOT silently create a real
        // Teams meeting as a side effect. The fake transport has an empty
        // queue, so if updateMeeting() tried calling Graph at all (e.g. the
        // old auto-create-on-edit behavior), this would throw "no queued
        // response" instead of the expected, intentional ProviderException.
        $transport = new FakeGraphHttpTransport();

        $provider = new TeamsProvider($this->config(), $transport);

        try {
            $provider->updateMeeting('teams-a1b2c3d4e5f6', ['title' => 'X']);
            $this->fail('expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame('update', $e->getOperation());
            $this->assertContains('before Microsoft Teams integration was enabled', $e->getMessage());
        }

        $this->assertCount(0, $transport->calls, 'a legacy fabricated id must never trigger a Graph call');
    }

    public function testEmptyIdIsAlsoRejectedNotSilentlyRecreated(): void
    {
        $transport = new FakeGraphHttpTransport();
        $provider = new TeamsProvider($this->config(), $transport);

        $this->expectException(ProviderException::class);
        $provider->updateMeeting('', ['title' => 'X']);
    }
}
