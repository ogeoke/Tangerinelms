<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/bootstrap_knowledgeai_api_tests.php';

/**
 * Rename / archived list / restore routes (renameconversation,
 * archivedconversations, restoreconversation). Same fixture as
 * Knowledgeai_ApiConversationsTest: the caller is user 4242, who owns
 * conversation 123; conversation 999 belongs to user 7000 and must stay
 * unreachable.
 */
final class Knowledgeai_ApiConversationManagementTest extends TestCase
{
    protected function setUp(): void
    {
        KnowledgeAiTestState::reset();
    }

    private function route(string $name, array $params): array
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        return knowledgeai_test_api()->call($name, $params);
    }

    // ------------------------------------------------------------------ rename

    public function testOwnerCanRenameTheirConversation(): void
    {
        $result = $this->route('renameconversation', ['conversation_id' => 123, 'title' => '  Leave policy  ']);

        $this->assertTrue($result['success']);
        $this->assertSame(['conversation_id' => 123, 'title' => 'Leave policy'], $result['data']);
        $this->assertSame('Leave policy', KnowledgeAiTestState::$conversations[123]['title']);
    }

    public function testRenameAcceptsTheConversationIdAsAPathSegment(): void
    {
        $result = $this->route('renameconversation', [0 => '123', 'title' => 'Renamed']);

        $this->assertTrue($result['success']);
        $this->assertSame('Renamed', KnowledgeAiTestState::$conversations[123]['title']);
    }

    public function testRenameRejectsAnEmptyTitle(): void
    {
        $result = $this->route('renameconversation', ['conversation_id' => 123, 'title' => '   ']);

        $this->assertFalse($result['success']);
        $this->assertSame('INVALID_TITLE', $result['error']['code']);
        $this->assertSame('Leave policy questions', KnowledgeAiTestState::$conversations[123]['title']);
    }

    public function testRenameRejectsATitleOverTheServiceLimit(): void
    {
        $result = $this->route('renameconversation', ['conversation_id' => 123, 'title' => str_repeat('a', 151)]);

        $this->assertSame('INVALID_TITLE', $result['error']['code']);
    }

    public function testAnotherUserCannotRenameThisConversation(): void
    {
        $result = $this->route('renameconversation', ['conversation_id' => 999, 'title' => 'Hijacked']);

        $this->assertSame('CONVERSATION_NOT_FOUND', $result['error']['code']);
        $this->assertSame("Another user's chat", KnowledgeAiTestState::$conversations[999]['title']);
    }

    public function testRenameWithoutAConversationIdIsRejected(): void
    {
        $result = $this->route('renameconversation', ['title' => 'Renamed']);

        $this->assertSame('INVALID_REQUEST', $result['error']['code']);
    }

    // ------------------------------------------------------------------ archived list

    public function testArchivedListReturnsOnlyTheUsersOwnArchivedConversations(): void
    {
        KnowledgeAiTestState::$conversations[123]['archived_at'] = '2026-09-19 17:00:00';
        KnowledgeAiTestState::$conversations[999]['archived_at'] = '2026-09-19 17:00:00';

        $result = $this->route('archivedconversations', []);

        $this->assertTrue($result['success']);
        $this->assertSame([123], array_column($result['data']['items'], 'id'));
        $this->assertSame(1, $result['data']['pagination']['total']);
        $this->assertSame(['id', 'title', 'last_message', 'updated_at'], array_keys($result['data']['items'][0]));
    }

    public function testArchivedListExcludesActiveConversations(): void
    {
        $result = $this->route('archivedconversations', []);

        $this->assertTrue($result['success']);
        $this->assertSame([], $result['data']['items']);
        $this->assertSame(0, $result['data']['pagination']['total']);
    }

    public function testArchivedListCapsPerPage(): void
    {
        $result = $this->route('archivedconversations', ['per_page' => 999]);

        $this->assertLessThanOrEqual(50, $result['data']['pagination']['per_page']);
    }

    public function testActiveListStillExcludesArchivedConversations(): void
    {
        KnowledgeAiTestState::$conversations[123]['archived_at'] = '2026-09-19 17:00:00';

        $result = $this->route('conversations', []);

        $this->assertSame([], $result['data']['items']);
    }

    // ------------------------------------------------------------------ restore

    public function testOwnerCanRestoreAnArchivedConversation(): void
    {
        $this->route('deleteconversation', ['conversation_id' => 123]);

        $result = $this->route('restoreconversation', ['conversation_id' => 123]);

        $this->assertTrue($result['success']);
        $this->assertSame(123, $result['data']['conversation_id']);
        $this->assertNull(KnowledgeAiTestState::$conversations[123]['archived_at']);
    }

    public function testRestoringAConversationThatIsNotArchivedIsAConflict(): void
    {
        $result = $this->route('restoreconversation', ['conversation_id' => 123]);

        $this->assertSame('CONVERSATION_CONFLICT', $result['error']['code']);
    }

    public function testAnotherUserCannotRestoreThisConversation(): void
    {
        KnowledgeAiTestState::$conversations[999]['archived_at'] = '2026-09-19 17:00:00';

        $result = $this->route('restoreconversation', ['conversation_id' => 999]);

        $this->assertSame('CONVERSATION_NOT_FOUND', $result['error']['code']);
        $this->assertNotNull(KnowledgeAiTestState::$conversations[999]['archived_at']);
    }

    public function testRestoreWithoutAConversationIdIsRejected(): void
    {
        $result = $this->route('restoreconversation', []);

        $this->assertSame('INVALID_REQUEST', $result['error']['code']);
    }

    // ------------------------------------------------------------------ gating

    public function testEveryNewRouteReturns403WhenUserLacksPermission(): void
    {
        KnowledgeAiTestState::$permission = false;

        foreach (['renameconversation' => ['conversation_id' => 123, 'title' => 'x'], 'archivedconversations' => [], 'restoreconversation' => ['conversation_id' => 123]] as $name => $params) {
            $result = $this->route($name, $params);
            $this->assertSame('ASSISTANT_UNAVAILABLE', $result['error']['code'], $name);
        }
        $this->assertSame('Leave policy questions', KnowledgeAiTestState::$conversations[123]['title']);
    }
}
