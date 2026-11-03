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

use Plugin\Tangerinelive\Features\Lib\ProviderException;
use Plugin\Tangerinelive\Features\Lib\TeamsProvider;

/**
 * TeamsProvider::createMeeting() end-to-end against a fake Graph transport
 * (Phase 2.1 §15), via the injectable-transport seam added to TeamsProvider
 * alongside MicrosoftGraphClient's (§12) — without it, TeamsProvider always
 * built a real cURL-backed client with no way to intercept it.
 *
 * creator_id is always 0 in these tests, so organizer resolution takes the
 * "no instructor email -> default_organizer" path
 * (OrganizerResolver::getInstructorEmail(0) short-circuits without touching
 * Tangerine365User/ACL — see OrganizerResolverClassifyTest.php's coverage of that
 * decision in isolation). This is real production behavior for any meeting
 * whose creator has no LMS email on file, not a test-only shortcut.
 */
final class TeamsProviderCreateTest extends TestCase
{
    protected function setUp(): void
    {
        ApplicationLogger::resetCalls();
        reset_test_token_cache_store();
        \Plugin\Tangerinelive\Features\Lib\OrganizerResolver::resetCacheForTesting();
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

    public function testCreateSendsCorrectRequestBodyAndMapsResponse(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(201, [
            'id' => 'MSpkYzE3NjctYmZiMi04Zd',
            'joinWebUrl' => 'https://teams.microsoft.com/l/meetup-join/19%3ameeting_x%40thread.v2/0',
            'subject' => 'Weekly Standup',
        ]);

        $provider = new TeamsProvider($this->config(), $transport);
        $result = $provider->createMeeting([
            'creator_id' => 0,
            'title' => 'Weekly Standup',
            'start_time' => '2026-01-15 14:00:00',
            'end_time' => '2026-01-15 15:00:00',
        ]);

        $this->assertSame('organizer@contoso.com::MSpkYzE3NjctYmZiMi04Zd', $result['provider_meeting_id']);
        $this->assertSame('organizer@contoso.com', $result['provider_uuid']);
        $this->assertSame('https://teams.microsoft.com/l/meetup-join/19%3ameeting_x%40thread.v2/0', $result['join_url']);

        // auth call, then the create POST
        $createCall = $transport->calls[1];
        $this->assertSame('POST', $createCall['method']);
        $this->assertContains('/users/organizer%40contoso.com/onlineMeetings', $createCall['url']);

        $sentBody = json_decode($createCall['body'], true);
        $this->assertSame('Weekly Standup', $sentBody['subject']);
        $this->assertSame('2026-01-15T14:00:00Z', $sentBody['startDateTime']);
        $this->assertSame('2026-01-15T15:00:00Z', $sentBody['endDateTime']);
        // Only the 3 documented fields — nothing fabricated/extra sent to Graph.
        $this->assertSame(['subject', 'startDateTime', 'endDateTime'], array_keys($sentBody));
    }

    public function testCreateWithoutEndTimeFailsRatherThanFabricatingOne(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        // No create call queued — if createMeeting() tried to call Graph
        // without an end time, the fake would throw "no queued response".

        $provider = new TeamsProvider($this->config(), $transport);

        $this->expectException(ProviderException::class);
        $provider->createMeeting([
            'creator_id' => 0,
            'title' => 'No End Time',
            'start_time' => '2026-01-15 14:00:00',
            'end_time' => '',
        ]);
    }

    public function testCreateGraph400IsSurfacedAsProviderException(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(400, ['error' => ['code' => 'InvalidSubject', 'message' => 'Subject too long.']]);

        $provider = new TeamsProvider($this->config(), $transport);

        try {
            $provider->createMeeting([
                'creator_id' => 0,
                'title' => 'Bad',
                'start_time' => '2026-01-15 14:00:00',
                'end_time' => '2026-01-15 15:00:00',
            ]);
            $this->fail('expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(400, $e->getHttpStatus());
            $this->assertContains('InvalidSubject', $e->getMessage());
        }
    }

    public function testCreateMissingJoinWebUrlInResponseThrows(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(201, ['id' => 'abc']); // missing joinWebUrl — malformed

        $provider = new TeamsProvider($this->config(), $transport);

        $this->expectException(ProviderException::class);
        $provider->createMeeting([
            'creator_id' => 0,
            'title' => 'X',
            'start_time' => '2026-01-15 14:00:00',
            'end_time' => '2026-01-15 15:00:00',
        ]);
    }

    public function testCreateWithoutConfigurationThrowsBeforeAnyGraphCall(): void
    {
        $transport = new FakeGraphHttpTransport(); // empty queue — any call fails loudly

        $provider = new TeamsProvider([], $transport);

        $this->expectException(ProviderException::class);
        $provider->createMeeting(['creator_id' => 0, 'title' => 'X', 'start_time' => 'x', 'end_time' => 'x']);
    }

    public function testCreateWithNoOrganizerResolvableThrowsConfigurationError(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        // no default_organizer configured, creator_id=0 -> no instructor email either

        $config = $this->config();
        unset($config['default_organizer']);
        $provider = new TeamsProvider($config, $transport);

        $this->expectException(ProviderException::class);
        $provider->createMeeting([
            'creator_id' => 0,
            'title' => 'X',
            'start_time' => '2026-01-15 14:00:00',
            'end_time' => '2026-01-15 15:00:00',
        ]);
    }

    public function testTimezoneIsAlwaysConvertedToUtcZFormat(): void
    {
        $transport = new FakeGraphHttpTransport();
        $this->queueAuth($transport);
        $transport->queueJsonResponse(201, ['id' => 'abc', 'joinWebUrl' => 'https://teams.microsoft.com/x']);

        $provider = new TeamsProvider($this->config(), $transport);
        // TangerineLive stores all datetimes as UTC already (Phase 1 established
        // this convention) — a plain "Y-m-d H:i:s" string with no offset is
        // interpreted as UTC and must come out with a literal "Z" suffix, not a
        // numeric offset or local time.
        $provider->createMeeting([
            'creator_id' => 0,
            'title' => 'X',
            'start_time' => '2026-06-01 09:30:00',
            'end_time' => '2026-06-01 10:30:00',
        ]);

        $sentBody = json_decode($transport->calls[1]['body'], true);
        $this->assertSame('2026-06-01T09:30:00Z', $sentBody['startDateTime']);
        $this->assertSame('2026-06-01T10:30:00Z', $sentBody['endDateTime']);
    }
}
