<?php $kaOneGov = function_exists('useNewUi') && useNewUi(); ?>
<?php if ($kaOneGov): // 1Gov (Gov Knowledge learner design, page 6) ?>
<?php echo getContentHeader('Knowledge AI Assistant', [['label' => 'Knowledge AI Assistant']], \Plugin\KnowledgeAssistant\Core\Support\Text::t('Ask about your courses, deadlines and results, problems using the platform, or your organization’s Knowledge Repository.', [], 'knowledgeassistant'), [['label' => 'Browse Knowledge', 'url' => 'index.php?r=lms/knowledgerepo/show', 'class' => 'btn btn-default', 'icon' => '<i data-lucide="database" aria-hidden="true"></i>']]); ?>
<?php else: ?>
<?php echo getContentHeader('Knowledge Assistant', [['label' => 'Knowledge Assistant', 'url' => 'index.php?r=lms/knowledgeassistant/show']], \Plugin\KnowledgeAssistant\Core\Support\Text::t('Ask about your courses, deadlines and results, problems using the platform, or your organization’s Knowledge Repository.', [], 'knowledgeassistant'), []); ?>
<?php endif; ?>
<div class="ka-app" data-empty-text="<?= htmlspecialchars(\Plugin\KnowledgeAssistant\Core\Support\Text::t('Ask about your courses, deadlines and results, problems using the platform, or information in the Knowledge Repository.', [], 'knowledgeassistant'), ENT_QUOTES, 'UTF-8') ?>" data-tari-url="<?= htmlspecialchars(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/tari/', ENT_QUOTES, 'UTF-8') ?>" data-ask-url="<?= htmlspecialchars($askUrl, ENT_QUOTES, 'UTF-8') ?>" data-archive-url="<?= htmlspecialchars($archiveUrl, ENT_QUOTES, 'UTF-8') ?>" data-restore-url="<?= htmlspecialchars($restoreUrl, ENT_QUOTES, 'UTF-8') ?>" data-rename-url="<?= htmlspecialchars($renameUrl, ENT_QUOTES, 'UTF-8') ?>" data-suggestions-url="<?= htmlspecialchars($suggestionsUrl, ENT_QUOTES, 'UTF-8') ?>" data-feedback-url="<?= htmlspecialchars($feedbackUrl, ENT_QUOTES, 'UTF-8') ?>" data-authentic-request="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>" data-conversation-id="<?= (int)$conversationId ?>" data-conversation-archived="<?= $isArchived ? 'true' : 'false' ?>">
    <?php include __DIR__ . '/_chat_sidebar.php'; ?>
    <section class="ka-chat">
        <header>
            <div class="ka-chat-heading">
                <span class="ka-assistant-mark ka-tari" aria-hidden="true"><img src="<?= htmlspecialchars(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/tari/', ENT_QUOTES, 'UTF-8') ?>face-smiling.webp" width="44" height="44" alt="" decoding="async"></span>
                <div>
                    <strong>Tari</strong>
                    <small><?= htmlspecialchars(\Plugin\KnowledgeAssistant\Core\Support\Text::t('Your assistant for your learning and the Knowledge Repository', [], 'knowledgeassistant'), ENT_QUOTES, 'UTF-8') ?></small>
                </div>
            </div>
            <?php if ($kaOneGov): ?>
                <?php /* the browser's connection: the page itself is only reachable while the assistant is enabled */ ?>
                <span class="og-badge og-badge--success ka-online" data-ka-online role="status"><span class="ka-online__dot" aria-hidden="true"></span><span data-ka-online-label>Online</span></span>
            <?php else: ?>
            <a class="ka-browse-link" href="index.php?r=lms/knowledgerepo/show">
                Browse Knowledge <i data-lucide="external-link" aria-hidden="true"></i>
            </a>
            <?php endif; ?>
        </header>
        <div class="ka-messages" aria-live="polite">
            <?php if (!$messages): ?>
                <?php include __DIR__ . '/_empty_chat.php'; ?>
            <?php else: ?>
                <?php $kaPreviousMessageDate = null; ?>
                <?php foreach ($messages as $message): ?>
                    <?php
                    $kaMessageTimestamp = \Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp::format((string)($message['created_at'] ?? ''));
                    if ($kaMessageTimestamp['date_key'] !== '' && $kaMessageTimestamp['date_key'] !== $kaPreviousMessageDate) {
                        $kaDateKey = $kaMessageTimestamp['date_key'];
                        $kaDateLabel = $kaMessageTimestamp['date_label'];
                        include __DIR__ . '/_date_separator.php';
                        $kaPreviousMessageDate = $kaDateKey;
                    }
                    ?>
                    <?php include __DIR__ . '/_chat_message.php'; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div class="ka-status" role="status"></div>
        <?php if ($isArchived): ?>
            <div class="ka-archived-banner"><span><i data-lucide="archive" aria-hidden="true"></i> This chat is archived.</span><button type="button" class="forma-button ka-restore-current">Restore chat</button></div>
        <?php endif; ?>
        <form class="ka-composer"<?= $isArchived ? ' hidden' : '' ?>>
            <label class="sr-only" for="ka-question">Ask a question</label>
            <textarea id="ka-question" name="question" maxlength="2000" rows="1" placeholder="Ask a question…" required></textarea>
            <button type="submit" aria-label="Send question"><i data-lucide="send"></i></button>
        </form>
        <?php if ($kaOneGov && !$isArchived): ?>
            <p class="ka-disclaimer"><?= htmlspecialchars(\Plugin\KnowledgeAssistant\Core\Support\Text::t('Answers come from your learning record and your organization’s Knowledge Repository. Check important details.', [], 'knowledgeassistant'), ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
    </section>
    <div class="ka-confirm" hidden role="dialog" aria-modal="true" aria-labelledby="ka-confirm-title" aria-describedby="ka-confirm-copy">
        <div class="ka-confirm__card"><h3 id="ka-confirm-title">Archive this chat?</h3><p id="ka-confirm-copy">You can restore it later from Archived Chats.</p><div><button type="button" class="forma-button ka-confirm-archive">Archive</button><button type="button" class="ka-confirm-cancel">Cancel</button></div></div>
    </div>
    <div class="ka-rename-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="ka-rename-title">
        <form class="ka-rename-dialog__card"><h3 id="ka-rename-title">Rename chat</h3><label for="ka-rename-input">Chat title</label><input id="ka-rename-input" maxlength="150" required><div class="ka-rename-error" role="alert"></div><span><button type="submit" class="forma-button">Save</button><button type="button" class="ka-rename-cancel">Cancel</button></span></form>
    </div>
</div>
<?php if ($kaOneGov): ?>
<script>
(function () {
    // Conversation search: filters the conversations listed in the sidebar (active and archived) by title.
    var input = document.getElementById('ka-search');
    if (input) {
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            document.querySelectorAll('.ka-sidebar .ka-conversation-row').forEach(function (row) {
                row.hidden = q !== '' && (row.getAttribute('data-conversation-title') || '').toLowerCase().indexOf(q) === -1;
            });
            document.querySelectorAll('.ka-sidebar nav').forEach(function (nav) {
                var none = nav.querySelector('.ka-search-none');
                var anyRow = nav.querySelector('.ka-conversation-row');
                var anyShown = nav.querySelector('.ka-conversation-row:not([hidden])');
                if (anyRow && !anyShown && !none) {
                    nav.insertAdjacentHTML('beforeend', '<p class="ka-conversation-empty ka-search-none">No chats match your search.</p>');
                } else if (anyShown && none) {
                    none.remove();
                }
            });
        });
    }
    // Online / Offline: the browser's network state.
    var badge = document.querySelector('[data-ka-online]');
    if (badge) {
        var show = function () {
            var on = navigator.onLine;
            badge.classList.toggle('og-badge--success', on);
            badge.classList.toggle('og-badge--muted', !on);
            badge.querySelector('[data-ka-online-label]').textContent = on ? 'Online' : 'Offline';
        };
        window.addEventListener('online', show);
        window.addEventListener('offline', show);
        show();
    }
})();
</script>
<?php endif; ?>
