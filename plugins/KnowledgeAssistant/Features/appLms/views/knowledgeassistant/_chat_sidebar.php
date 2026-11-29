<aside class="ka-sidebar">
    <a class="forma-button ka-new" href="index.php?r=lms/knowledgeassistant/show"><i data-lucide="plus" aria-hidden="true"></i><span>New Chat</span></a>
    <?php if (!empty($kaOneGov)): ?>
        <div class="og-input-icon ka-search"><i data-lucide="search" aria-hidden="true"></i>
            <label class="sr-only" for="ka-search">Search conversations</label>
            <input type="search" id="ka-search" class="form-control" placeholder="Search conversations" autocomplete="off">
        </div>
    <?php endif; ?>
    <div class="ka-conversation-view" data-view="active"<?= $isArchived ? ' hidden' : '' ?>>
        <h3><?= !empty($kaOneGov) ? 'Recent' : 'Conversations' ?></h3>
        <nav aria-label="Active conversations">
            <?php foreach ($conversations as $conversation): ?>
                <?php $kaConversationTime = strtotime((string)($conversation['updated_at'] ?? '')); ?>
                <div class="ka-conversation-row" data-conversation-id="<?= (int)$conversation['id'] ?>" data-conversation-title="<?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?>">
                    <a class="<?= (int)$conversation['id'] === $conversationId ? 'is-active' : '' ?>" href="index.php?r=lms/knowledgeassistant/show&amp;id=<?= (int)$conversation['id'] ?>">
                        <i data-lucide="message-circle" aria-hidden="true"></i><span class="ka-conversation-title" title="<?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if ($kaConversationTime !== false): ?><time datetime="<?= htmlspecialchars(date(DATE_ATOM, $kaConversationTime), ENT_QUOTES, 'UTF-8') ?>"><?= date('Y-m-d', $kaConversationTime) === date('Y-m-d') ? date('g:i A', $kaConversationTime) : date('M j', $kaConversationTime) ?></time><?php endif; ?>
                    </a>
                    <button type="button" class="ka-conversation-menu" aria-label="Actions for <?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?>" aria-expanded="false"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                    <div class="ka-conversation-menu-popover" hidden><button type="button" class="ka-rename-action"><i data-lucide="pencil" aria-hidden="true"></i> Rename chat</button><button type="button" class="ka-archive-action"><i data-lucide="archive" aria-hidden="true"></i> Archive chat</button></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$conversations): ?><p class="ka-conversation-empty">No active chats.</p><?php endif; ?>
        </nav>
        <button type="button" class="ka-archive-view-toggle" data-show-view="archived"><i data-lucide="archive" aria-hidden="true"></i> Archived Chats <i data-lucide="chevron-right" aria-hidden="true"></i></button>
    </div>
    <div class="ka-conversation-view" data-view="archived"<?= $isArchived ? '' : ' hidden' ?>>
        <button type="button" class="ka-archive-view-toggle ka-archive-view-back" data-show-view="active"><i data-lucide="chevron-left" aria-hidden="true"></i> Active Chats</button>
        <h3>Archived</h3>
        <nav aria-label="Archived conversations">
            <?php foreach ($archivedConversations as $conversation): ?>
                <?php $kaArchiveTime = strtotime((string)($conversation['archived_at'] ?? '')); ?>
                <div class="ka-conversation-row ka-conversation-row--archived" data-conversation-id="<?= (int)$conversation['id'] ?>" data-conversation-title="<?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?>">
                    <a class="<?= (int)$conversation['id'] === $conversationId ? 'is-active' : '' ?>" href="index.php?r=lms/knowledgeassistant/show&amp;id=<?= (int)$conversation['id'] ?>">
                        <i data-lucide="archive" aria-hidden="true"></i><span class="ka-conversation-title" title="<?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if ($kaArchiveTime !== false): ?><time datetime="<?= htmlspecialchars(date(DATE_ATOM, $kaArchiveTime), ENT_QUOTES, 'UTF-8') ?>"><?= date('M j', $kaArchiveTime) ?></time><?php endif; ?>
                    </a>
                    <button type="button" class="ka-conversation-menu" aria-label="Actions for <?= htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8') ?>" aria-expanded="false"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                    <div class="ka-conversation-menu-popover" hidden><button type="button" class="ka-rename-action"><i data-lucide="pencil" aria-hidden="true"></i> Rename chat</button><button type="button" class="ka-restore-action"><i data-lucide="undo-2" aria-hidden="true"></i> Restore chat</button></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$archivedConversations): ?><div class="ka-conversation-empty"><strong>No archived chats</strong><span>Chats you archive will appear here.</span></div><?php endif; ?>
        </nav>
    </div>
</aside>
