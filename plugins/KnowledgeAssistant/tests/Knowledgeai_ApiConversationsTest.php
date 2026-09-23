<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/bootstrap_knowledgeai_api_tests.php';

/**
 * Fixture (see KnowledgeAiTestState::reset()): the authenticated caller is
 * always user 4242. Conversation 123 belongs to user 4242. Conversation 999
 * belongs to a DIFFERENT user (7000) and must be completely unreachable by
 * 4242 - this is the IDOR boundary these tests exist to pin down.
 *
 * List/get/delete are three separate routes (conversations, getconversation,
 * deleteconversation) rather than one method branching on HTTP verb, since
 * the LMS/mobile clients this API serves mostly only reliably send POST -
 * every route accepts either GET or POST identically.
 */
final class Knowledgeai_ApiConversationsTest extends TestCase
{
    protected function setUp(): void
    {
        KnowledgeAiTestState::reset();
    }

    private function list(string $method, array $params): array
    {
        $_SERVER['REQUEST_METHOD'] = $method;

        return knowledgeai_test_api()->call('conversations', $params);
    }

    private function get(string $method, array $params): array
    {
        $_SERVER['REQUEST_METHOD'] = $method;

        return knowledgeai_test_api()->call('getconversation', $params);
    }

    private function delete(string $method, array $params): array
    {
        $_SERVER['REQUEST_METHOD'] = $method;

        return knowledgeai_test_api()->call('deleteconversation', $params);
    }

    public function testListReturnsOnlyTheAuthenticatedUsersOwnConversations(): void
    {
        $result = $this->list('GET', ['page' => 1, 'per_page' => 20]);

        $this->assertTrue($result['success']);
        $ids = array_column($result['data']['items'], 'id');
        $this->assertSame([123], $ids, "Another user's conversation (999) must never appear in this list.");
        $this->assertSame(1, $result['data']['pagination']['total']);
    }

    public function testListAlsoWorksOverPostNotOnlyGet(): void
    {
        // The whole point of splitting these into named routes: mobile/LMS
        // clients here mostly only reliably send POST, so no route may
        // depend on GET specifically.
        $result = $this->list('POST', ['page' => 1, 'per_page' => 20]);

        $this->assertTrue($result['success']);
        $this->assertSame([123], array_column($result['data']['items'], 'id'));
    }

    public function testListItemShapeMatchesTheDocumentedContract(): void
    {
        $result = $this->list('GET', []);

        $this->assertSame(
            ['id', 'title', 'last_message', 'updated_at'],
            array_keys($result['data']['items'][0])
        );
        $this->assertSame('Employees are entitled to...', $result['data']['items'][0]['last_message']);
    }

    public function testListPaginationDefaultsAndCaps(): void
    {
        $result = $this->list('GET', ['per_page' => 999]);

        $this->assertSame(1, $result['data']['pagination']['page']);
        $this->assertLessThanOrEqual(50, $result['data']['pagination']['per_page'], 'per_page must be capped server-side');
    }

    public function testOwnerCanRetrieveTheirConversationWithMessagesInChronologicalOrder(): void
    {
        $result = $this->get('POST', ['conversation_id' => 123]);

        $this->assertTrue($result['success']);
        $this->assertSame(123, $result['data']['id']);
        $this->assertCount(2, $result['data']['messages']);
        $this->assertSame('user', $result['data']['messages'][0]['role']);
        $this->assertSame('assistant', $result['data']['messages'][1]['role']);
        $this->assertSame(
            ['id' => 25, 'title' => 'Employee Handbook', 'type' => 'PDF', 'section' => 'Leave', 'url' => 'index.php?r=lms/knowledgerepo/view&id=25'],
            $result['data']['messages'][1]['sources'][0]
        );
    }

    public function testConversationIdCanComeFromEitherThePathSegmentOrTheNamedParam(): void
    {
        $byPath = $this->get('GET', [0 => '123']);
        $byParam = $this->get('POST', ['conversation_id' => '123']);

        $this->assertTrue($byPath['success']);
        $this->assertTrue($byParam['success']);
        $this->assertSame($byPath['data']['id'], $byParam['data']['id']);
    }

    public function testAnotherUserCannotRetrieveThisConversationById(): void
    {
        // User 4242 (the authenticated caller) tries conversation 999, which belongs to user 7000.
        $result = $this->get('POST', ['conversation_id' => 999]);

        $this->assertFalse($result['success']);
        $this->assertSame('CONVERSATION_NOT_FOUND', $result['error']['code']);
    }

    public function testNonExistentConversationReturns404NotAServerError(): void
    {
        $result = $this->get('POST', ['conversation_id' => 4242424242]);

        $this->assertSame('CONVERSATION_NOT_FOUND', $result['error']['code']);
    }

    public function testGetWithoutAConversationIdIsRejected(): void
    {
        $result = $this->get('POST', []);

        $this->assertFalse($result['success']);
        $this->assertSame('INVALID_REQUEST', $result['error']['code']);
    }

    public function testOwnerCanDeleteTheirOwnConversation(): void
    {
        $result = $this->delete('POST', ['conversation_id' => 123]);

        $this->assertTrue($result['success']);
        $this->assertSame(123, $result['data']['conversation_id']);
        $this->assertNotNull(KnowledgeAiTestState::$conversations[123]['archived_at'], 'delete must reuse the plugin\'s archive-based "delete my chat" action.');
    }

    public function testAnotherUserCannotDeleteThisConversation(): void
    {
        $result = $this->delete('POST', ['conversation_id' => 999]);

        $this->assertFalse($result['success']);
        $this->assertSame('CONVERSATION_NOT_FOUND', $result['error']['code']);
        $this->assertNull(KnowledgeAiTestState::$conversations[999]['archived_at'], "Another user's conversation must be left untouched.");
    }

    public function testDeletingAnAlreadyDeletedConversationReturnsAConflictNotASuccess(): void
    {
        $this->delete('POST', ['conversation_id' => 123]);

        $result = $this->delete('POST', ['conversation_id' => 123]);

        $this->assertSame('CONVERSATION_CONFLICT', $result['error']['code']);
    }

    public function testDeletingANonExistentConversationReturns404(): void
    {
        $result = $this->delete('POST', ['conversation_id' => 4242424242]);

        $this->assertSame('CONVERSATION_NOT_FOUND', $result['error']['code']);
    }

    public function testDeleteWithoutAConversationIdIsRejected(): void
    {
        $result = $this->delete('POST', []);

        $this->assertFalse($result['success']);
        $this->assertSame('INVALID_REQUEST', $result['error']['code']);
    }
}
