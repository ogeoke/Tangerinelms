<?php
$kaEscape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$kaConversationId = (int)$conversation['id'];
$kaIsArchived = $conversation['archived_at'] !== null;
$kaDisplayName = trim((string)($conversation['firstname'] ?? '') . ' ' . (string)($conversation['lastname'] ?? ''));
$kaUsername = trim((string)($conversation['userid'] ?? ''));
if ($kaDisplayName === '') $kaDisplayName = $kaUsername !== '' ? $kaUsername : 'User #' . (int)$conversation['user_id'];
$kaCreated = \Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp::format((string)$conversation['created_at']);
$kaUpdated = \Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp::format((string)$conversation['updated_at']);
$kaHeaderActions = [
        ['label' => 'Back to Conversations', 'url' => 'index.php?r=adm/knowledgeassistant/conversations', 'class' => 'forma-button forma-button-v1', 'icon' => '<i data-lucide="chevron-left"></i>'],
        ['label' => $kaIsArchived ? 'Restore' : 'Archive', 'type' => 'button', 'class' => 'forma-button forma-button-v1', 'icon' => '<i data-lucide="' . ($kaIsArchived ? 'undo-2' : 'archive') . '"></i>', 'attributes' => ['type' => 'button', 'data-conversation-action' => $kaIsArchived ? 'restore' : 'archive']],
];
if ($canDelete) $kaHeaderActions[] = ['label' => 'Permanently Delete', 'type' => 'button', 'class' => 'forma-button ka-conversation-delete', 'icon' => '<i data-lucide="trash-2"></i>', 'attributes' => ['type' => 'button', 'data-conversation-action' => 'delete']];
?>
<?= getContentHeader('Conversation', [['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => 'Conversations', 'url' => 'index.php?r=adm/knowledgeassistant/conversations'], ['label' => (string)$conversation['title'], 'url' => '#']], 'Administrative read-only conversation view.', $kaHeaderActions) ?>
<?php $active = 'conversations';
include __DIR__ . '/_tabs.php'; ?>

<main class="ka-admin-conversation-view" data-conversation-id="<?= $kaConversationId ?>"
      data-authentic-request="<?= $kaEscape($authenticRequest) ?>"
      data-archive-url="index.php?r=adm/knowledgeassistant/archiveconversation"
      data-restore-url="index.php?r=adm/knowledgeassistant/restoreconversation"
      data-delete-url="index.php?r=adm/knowledgeassistant/permanentlydeleteconversation"
      data-back-url="index.php?r=adm/knowledgeassistant/conversations">
    <div class="ka-admin-status" role="status" aria-live="polite"></div>

    <section class="ka-card ka-conversation-summary" aria-labelledby="ka-conversation-title">
        <div class="ka-conversation-summary-heading"><h2
                    id="ka-conversation-title"><?= $kaEscape($conversation['title']) ?></h2><span
                    class="ka-status-pill <?= $kaIsArchived ? 'is-archived' : 'is-active' ?>"
                    data-conversation-status><?= $kaIsArchived ? 'Archived' : 'Active' ?></span></div>
        <dl>
            <div>
                <dt>User</dt>
                <dd><?= $kaEscape($kaDisplayName) ?><?php if ($kaUsername !== '' && $kaUsername !== $kaDisplayName): ?>
                        <small>@<?= $kaEscape(ltrim($kaUsername, '@')) ?></small><?php endif; ?></dd>
            </div>
            <div>
                <dt>Created</dt>
                <dd>
                    <time datetime="<?= $kaEscape($kaCreated['created_at_iso']) ?>"><?= $kaEscape($kaCreated['created_at_title']) ?></time>
                </dd>
            </div>
            <div>
                <dt>Last activity</dt>
                <dd>
                    <time datetime="<?= $kaEscape($kaUpdated['created_at_iso']) ?>"><?= $kaEscape($kaUpdated['created_at_title']) ?></time>
                </dd>
            </div>
            <div>
                <dt>Messages</dt>
                <dd><?= (int)$conversation['message_count'] ?></dd>
            </div>
        </dl>
    </section>

    <section class="ka-conversation-transcript" aria-label="Conversation transcript">
        <?php $kaPreviousDate = null; ?>
        <?php foreach ($messages as $message): ?>
            <?php $kaTimestamp = \Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp::format((string)($message['created_at'] ?? ''));
            $kaRole = $message['role'] === 'user' ? 'user' : 'assistant'; ?>
            <?php if ($kaTimestamp['date_key'] !== '' && $kaTimestamp['date_key'] !== $kaPreviousDate): ?>
                <div class="ka-date-separator"><span><?= $kaEscape($kaTimestamp['date_label']) ?></span>
                </div><?php $kaPreviousDate = $kaTimestamp['date_key']; endif; ?>
            <article class="ka-admin-transcript-message ka-admin-transcript-message--<?= $kaRole ?>">
                <div class="ka-admin-transcript-meta">
                    <strong><?= $kaRole === 'user' ? 'User' : 'Knowledge Assistant' ?></strong><?php if ($kaTimestamp['created_at_display'] !== ''): ?>
                        <span aria-hidden="true">•</span>
                        <time datetime="<?= $kaEscape($kaTimestamp['created_at_iso']) ?>"
                              title="<?= $kaEscape($kaTimestamp['created_at_title']) ?>"><?= $kaEscape($kaTimestamp['created_at_display']) ?></time><?php endif; ?>
                </div>
                <div class="ka-admin-transcript-bubble"><?= \Plugin\KnowledgeAssistant\Support\KnowledgeChatMessageFormatter::format((string)$message['message']) ?></div>
                <?php if ($kaRole === 'assistant' && !empty($message['sources'])): ?>
                <div class="ka-admin-transcript-sources"><h3><i data-lucide="link" aria-hidden="true"></i>
                        Sources</h3>
                    <?php $kaSeenSources = [];
                    foreach ($message['sources'] as $source): ?>
                    <?php $kaSourceId = (int)($source['knowledge_item_id'] ?? $source['id'] ?? 0);
                    $kaSourceTitle = trim((string)($source['title'] ?? $source['source_title'] ?? 'Knowledge item')) ?: 'Knowledge item';
                    $kaSourceSection = trim((string)($source['section'] ?? ''));
                    $kaSourceType = strtoupper(trim((string)($source['extension'] ?? $source['type'] ?? $source['source_type'] ?? '')));
                    $kaSourceMeta = implode(' • ', array_filter([$kaSourceType, $kaSourceSection !== $kaSourceTitle ? $kaSourceSection : '']));
                    $kaSourceKey = $kaSourceId . '|' . $kaSourceTitle . '|' . $kaSourceMeta;
                    if (isset($kaSeenSources[$kaSourceKey])) continue;
                    $kaSeenSources[$kaSourceKey] = true; ?>
                    <?php if ($kaSourceId > 0): ?><a
                            href="index.php?r=adm/knowledgerepo/view&amp;id=<?= $kaSourceId ?>"
                            class="ka-admin-source-card"><?php else: ?>
                        <div class="ka-admin-source-card"><?php endif; ?>
                            <i data-lucide="file-text"
                               aria-hidden="true"></i><span><strong><?= $kaEscape($kaSourceTitle) ?></strong><?php if ($kaSourceMeta !== ''): ?>
                                    <small><?= $kaEscape($kaSourceMeta) ?></small><?php endif; ?></span><?php if ($kaSourceId > 0): ?>
                                <i data-lucide="chevron-right" aria-hidden="true"></i><?php endif; ?>
                            <?= $kaSourceId > 0 ? '</a>' : '</div>' ?>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($kaRole === 'assistant' && (!empty($message['confidence']) || !empty($message['feedback']))): ?>
                            <div class="ka-admin-message-quality">
                            <?php if (!empty($message['confidence'])): ?><span
                                class="ka-confidence-pill is-<?= $kaEscape($message['confidence']) ?>">
                                Confidence: <?= $kaEscape(ucfirst($message['confidence'])) ?></span><?php endif; ?>
                            <?php if (!empty($message['confidence']) && !empty($message['feedback'])): ?><span
                                class="ka-quality-separator" aria-hidden="true">•</span><?php endif; ?>
                            <?php if (!empty($message['feedback'])): ?><span
                                class="ka-feedback-pill <?= (int)$message['feedback']['rating'] > 0 ? 'is-helpful' : 'is-unhelpful' ?>"><?= (int)$message['feedback']['rating'] > 0 ? '👍 Helpful' : '👎 Not Helpful' ?></span><?php endif; ?>
                            </div><?php endif; ?>
            </article>
        <?php endforeach; ?>
        <?php if (!$messages): ?>
            <div class="ka-conversation-empty"><i data-lucide="messages" aria-hidden="true"></i>
                <h2>No messages were recorded in this conversation.</h2></div><?php endif; ?>
    </section>

    <?php if ($canDelete): ?>
        <div class="ka-admin-confirm" hidden role="dialog" aria-modal="true"
             aria-labelledby="ka-conversation-delete-title"
             aria-describedby="ka-conversation-delete-description">
            <div><h3 id="ka-conversation-delete-title">Permanently delete this conversation?</h3>
                <p id="ka-conversation-delete-description">This action cannot be undone. The conversation and
                    all of its messages will be permanently removed.</p><span><button type="button"
                                                                                      class="forma-button is-destructive"
                                                                                      data-confirm-delete>Permanently Delete</button><button
                            type="button" class="forma-button forma-button--border" data-cancel-delete>Cancel</button></span></div>
        </div><?php endif; ?>
</main>
