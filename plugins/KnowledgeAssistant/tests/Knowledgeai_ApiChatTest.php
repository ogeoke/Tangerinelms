<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/bootstrap_knowledgeai_api_tests.php';

/**
 * Knowledge_ai_API::chat() is a thin adapter over KnowledgeChatService::ask()
 * (the same orchestrator the web widget's /ask action calls). These tests
 * check the adapter's own responsibilities: identity never comes from the
 * client, validation/error shapes are correct, and the response is mapped
 * from whatever ask() actually returns rather than fabricated fields.
 */
final class Knowledgeai_ApiChatTest extends TestCase
{
    protected function setUp(): void
    {
        KnowledgeAiTestState::reset();
    }

    public function testAuthenticatedUserCanAskAQuestion(): void
    {
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'What is the leave policy?']);

        $this->assertTrue($result['success']);
        $this->assertSame(555, $result['data']['conversation_id']);
        $this->assertSame(456, $result['data']['message_id']);
        $this->assertSame('assistant', $result['data']['role']);
        $this->assertSame('Employees are entitled to 20 days.', $result['data']['message']);
        $this->assertSame('2026-09-19T16:30:00+01:00', $result['data']['created_at']);
        $this->assertSame('high', $result['data']['confidence']);
        $this->assertSame(['What about sick leave?'], $result['data']['follow_ups']);
    }

    public function testServerIdentityIsUsedNeverAClientSuppliedUserId(): void
    {
        KnowledgeAiTestState::$currentUserId = 4242;
        $api = knowledgeai_test_api();

        // A malicious/careless client tries to impersonate another user.
        $api->call('chat', ['message' => 'hi', 'user_id' => 99999999, 'idst' => 1]);

        $this->assertSame(4242, KnowledgeAiTestState::$lastAskUserId, 'The API must pass the token-resolved user id to the service, ignoring any client-supplied identity field.');
    }

    public function testConversationIdIsForwardedWhenProvided(): void
    {
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'follow up question', 'conversation_id' => 123]);

        $this->assertSame(123, KnowledgeAiTestState::$lastAskConversationId);
        $this->assertSame(123, $result['data']['conversation_id']);
    }

    public function testConversationIdIsOptionalAndCreatesANewOne(): void
    {
        $api = knowledgeai_test_api();

        $api->call('chat', ['message' => 'first question, no conversation yet']);

        $this->assertNull(KnowledgeAiTestState::$lastAskConversationId);
    }

    public function testNonNumericOrZeroConversationIdIsTreatedAsNone(): void
    {
        $api = knowledgeai_test_api();

        $api->call('chat', ['message' => 'hi', 'conversation_id' => '0']);
        $this->assertNull(KnowledgeAiTestState::$lastAskConversationId);

        $api->call('chat', ['message' => 'hi', 'conversation_id' => 'DROP TABLE conversations']);
        $this->assertNull(KnowledgeAiTestState::$lastAskConversationId);
    }

    public function testEmptyMessageIsRejectedWithoutCallingTheService(): void
    {
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => '   ']);

        $this->assertSame('EMPTY_MESSAGE', $result['error']['code']);
        $this->assertNull(KnowledgeAiTestState::$lastAskUserId, 'An empty message must be rejected before the service is ever invoked.');
    }

    public function testMissingMessageKeyIsRejected(): void
    {
        $api = knowledgeai_test_api();

        $result = $api->call('chat', []);

        $this->assertFalse($result['success']);
        $this->assertSame('EMPTY_MESSAGE', $result['error']['code']);
    }

    public function testOversizedMessageRejectedByServiceMapsTo422(): void
    {
        KnowledgeAiTestState::$chatBehavior = 'invalid';
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => str_repeat('a', 3000)]);

        $this->assertSame('INVALID_MESSAGE', $result['error']['code']);
    }

    public function testAppLevelRateLimitMapsTo429(): void
    {
        KnowledgeAiTestState::$chatBehavior = 'rate_limited';
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'hi']);

        $this->assertSame('RATE_LIMITED', $result['error']['code']);
    }

    public function testAssistantNotConfiguredMapsTo503(): void
    {
        KnowledgeAiTestState::$chatBehavior = 'not_configured';
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'hi']);

        $this->assertSame('AI_PROVIDER_UNAVAILABLE', $result['error']['code']);
    }

    public function testAiProviderUnreachableMapsTo503NotAGenericConflict(): void
    {
        KnowledgeAiTestState::$chatBehavior = 'provider_down';
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'hi']);

        $this->assertSame('AI_PROVIDER_UNAVAILABLE', $result['error']['code']);
    }

    public function testAiProviderRateLimitIsDistinguishedFromGenericProviderFailure(): void
    {
        KnowledgeAiTestState::$chatBehavior = 'provider_rate_limited';
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'hi']);

        $this->assertSame('RATE_LIMITED', $result['error']['code']);
    }

    public function testSourcesAreMappedToTheSafeMobileShapeOnly(): void
    {
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'hi']);

        $this->assertSame(
            [['id' => 25, 'title' => 'Employee Handbook', 'type' => 'PDF', 'section' => 'Leave', 'url' => 'index.php?r=lms/knowledgerepo/view&id=25']],
            $result['data']['sources']
        );
        $this->assertArrayNotHasKey('score', $result['data']['sources'][0], 'internal relevance score should not be exposed to mobile clients');
    }

    public function testErrorResponsesNeverLeakImplementationDetails(): void
    {
        KnowledgeAiTestState::$chatBehavior = 'provider_down';
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'hi']);

        $payload = json_encode($result);
        foreach (['sk-', 'api_key', 'Traceback', '.php on line', 'SELECT ', 'mysqli', 'Stack trace'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $payload, "Error response leaked \"$forbidden\"");
        }
    }
}
