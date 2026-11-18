<?php echo getContentHeader('Knowledge Assistant Conversations', [['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => 'Conversations', 'url' => '#']], 'Manage archived and active assistant conversations.', []); ?>
<?php $active = 'conversations'; include __DIR__ . '/_tabs.php'; ?>
<div class="ka-card ka-admin-conversations" data-authentic-request="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>" data-archive-url="index.php?r=adm/knowledgeassistant/archiveconversation" data-restore-url="index.php?r=adm/knowledgeassistant/restoreconversation" data-delete-url="index.php?r=adm/knowledgeassistant/permanentlydeleteconversation">
    <div class="ka-admin-status" role="status"></div>
    <div class="ka-table-wrap"><table class="ka-table">
        <thead><tr><th>Conversation</th><th>User</th><th>Created</th><th>Updated</th><th>Status</th><th>Messages</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($conversations as $conversation): ?>
            <tr data-conversation-id="<?= (int)$conversation['id'] ?>">
                <td><?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars(trim((string)$conversation['firstname'] . ' ' . (string)$conversation['lastname']) ?: (string)($conversation['userid'] ?? ('User #' . $conversation['user_id'])), ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$conversation['created_at'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)$conversation['updated_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><span class="ka-status-pill <?= $conversation['archived_at'] === null ? 'is-active' : 'is-archived' ?>"><?= $conversation['archived_at'] === null ? 'Active' : 'Archived' ?></span></td>
                <td><?= (int)$conversation['message_count'] ?></td>
                <td class="ka-admin-actions"><a class="forma-button forma-button--border" href="index.php?r=adm/knowledgeassistant/conversationview&amp;id=<?= (int)$conversation['id'] ?>">View</a><?php if ($conversation['archived_at'] === null): ?><button type="button" class="forma-button forma-button--border" data-action="archive">Archive</button><?php else: ?><button type="button" class="forma-button forma-button--border" data-action="restore">Restore</button><?php endif; ?><?php if (checkPerm('delete_conversations', true, 'knowledgeassistant', 'framework')): ?><button type="button" class="forma-button forma-button--border is-destructive" data-action="delete">Permanently Delete</button><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$conversations): ?><tr><td colspan="7">No conversations found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <div class="ka-admin-confirm" hidden role="dialog" aria-modal="true" aria-labelledby="ka-admin-confirm-title"><div><h3 id="ka-admin-confirm-title">Permanently delete this chat?</h3><p>This action cannot be undone. The conversation and its messages will be permanently removed.</p><span><button type="button" class="forma-button is-destructive" data-confirm-delete>Permanently Delete</button><button type="button" class="forma-button forma-button--border" data-cancel-delete>Cancel</button></span></div></div>
</div>
