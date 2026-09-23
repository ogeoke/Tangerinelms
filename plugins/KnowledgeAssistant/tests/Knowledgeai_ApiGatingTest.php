<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/bootstrap_knowledgeai_api_tests.php';

/**
 * Covers the two independent gates every Knowledge_ai_API route must pass
 * before touching any business logic:
 *   1. The plugin (and its KnowledgeRepository dependency) must be active -
 *      exactly like the existing /api/knowledge endpoint already requires
 *      for KnowledgeRepository (Knowledge_API::call()/checkAuthentication()).
 *   2. Even with the plugin active, the assistant may be turned off
 *      (Settings::enabled()) or the caller may lack the 'view' permission
 *      the web widget itself is gated on (checkPerm('view', true, 'knowledgeassistant')).
 *
 * /config never requires (2) to succeed - it's a capability probe, so it
 * always answers with enabled:false rather than erroring, letting a mobile
 * client hide the feature gracefully.
 */
final class Knowledgeai_ApiGatingTest extends TestCase
{
    protected function setUp(): void
    {
        KnowledgeAiTestState::reset();
    }

    public function testCallReturns404WhenPluginInactive(): void
    {
        KnowledgeAiTestState::$pluginActive = false;
        $api = knowledgeai_test_api();

        $result = $api->call('config', []);

        $this->assertFalse($result['success']);
        $this->assertSame('PLUGIN_UNAVAILABLE', $result['error']['code']);
    }

    public function testCheckAuthenticationReturns404WhenPluginInactive(): void
    {
        KnowledgeAiTestState::$pluginActive = false;
        $api = knowledgeai_test_api();

        $result = $api->checkAuthentication('any-token', 0, 0, 'knowledge-ai');

        $this->assertFalse($result['success']);
        $this->assertSame('PLUGIN_UNAVAILABLE', $result['error']['code']);
    }

    public function testPluginInactiveNeverReachesBusinessLogicEvenForChat(): void
    {
        KnowledgeAiTestState::$pluginActive = false;
        $api = knowledgeai_test_api();

        $api->call('chat', ['message' => 'hello']);

        $this->assertNull(KnowledgeAiTestState::$lastAskUserId, 'KnowledgeChatService::ask() must never be reached when the plugin is inactive.');
    }

    public function testConfigReportsDisabledWithoutErroringWhenFeatureToggledOff(): void
    {
        KnowledgeAiTestState::$settingsEnabled = false;
        $api = knowledgeai_test_api();

        $result = $api->call('config', []);

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['enabled']);
    }

    public function testConfigReportsDisabledWhenUserLacksViewPermission(): void
    {
        KnowledgeAiTestState::$permission = false;
        $api = knowledgeai_test_api();

        $result = $api->call('config', []);

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['enabled']);
    }

    public function testConfigNeverExposesProviderSecretsOrPrompts(): void
    {
        $api = knowledgeai_test_api();

        $result = $api->call('config', []);

        $data = $result['data'];
        foreach (['api_key', 'apiKey', 'provider', 'system_prompt', 'model', 'db', 'database', 'embedding'] as $forbiddenKey) {
            $this->assertArrayNotHasKey($forbiddenKey, $data, "config() must not expose \"$forbiddenKey\"");
        }
        $this->assertSame(
            ['enabled', 'assistant_name', 'welcome_message', 'supports_streaming', 'supports_conversations', 'max_message_length'],
            array_keys($data)
        );
    }

    public function testConfigAdvertisesTheServiceLayerRealMessageLimitNotAnAspirationalOne(): void
    {
        // KnowledgeChatService::ask() itself rejects questions over 2000 chars;
        // advertising a larger number to mobile would just produce confusing
        // 422s after the client thought it was within budget.
        $api = knowledgeai_test_api();

        $result = $api->call('config', []);

        $this->assertSame(2000, $result['data']['max_message_length']);
        $this->assertFalse($result['data']['supports_streaming']);
    }

    public function testChatReturns403WhenFeatureDisabled(): void
    {
        KnowledgeAiTestState::$settingsEnabled = false;
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'hello']);

        $this->assertFalse($result['success']);
        $this->assertSame('ASSISTANT_UNAVAILABLE', $result['error']['code']);
    }

    public function testChatReturns403WhenUserLacksPermission(): void
    {
        KnowledgeAiTestState::$permission = false;
        $api = knowledgeai_test_api();

        $result = $api->call('chat', ['message' => 'hello']);

        $this->assertSame('ASSISTANT_UNAVAILABLE', $result['error']['code']);
    }

    public function testConversationsListReturns403WhenFeatureDisabled(): void
    {
        KnowledgeAiTestState::$settingsEnabled = false;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $api = knowledgeai_test_api();

        $result = $api->call('conversations', []);

        $this->assertSame('ASSISTANT_UNAVAILABLE', $result['error']['code']);
    }
}
