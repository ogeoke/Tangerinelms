<?php

use Plugin\KnowledgeAssistant\Indexing\KnowledgeChatIndexer;

\Plugin\KnowledgeAssistant\Plugin::bootstrap();

Events::listen('knowledge.repository.changed', static function ($event): void {
    try {
        $action = (string)($event['action'] ?? 'update');
        $itemId = (int)($event['knowledge_item_id'] ?? 0);
        $indexer = new KnowledgeChatIndexer();
        if ($action === 'delete') {
            $indexer->removeItem($itemId);
        } elseif ($itemId > 0) {
            $indexer->reindexItem($itemId);
        }
    } catch (\Throwable $e) {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        \ApplicationLogger::logError('Knowledge Assistant indexing failed.', [
            'component' => 'knowledgeassistant',
            'operation' => 'reindex_item',
            'knowledge_item_id' => $itemId ?? 0,
            'exception' => $e,
        ]);
    }
});

Events::listen('knowledge.repository.rebuild', static function (): void {
    try {
        (new KnowledgeChatIndexer())->rebuildIndex();
    } catch (\Throwable $e) {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        \ApplicationLogger::logError('Knowledge Assistant rebuild failed.', [
            'component' => 'knowledgeassistant',
            'operation' => 'rebuild_index',
            'exception' => $e,
        ]);
    }
});

Events::listen('knowledge.repository.widget', static function (): void {
    if (!defined('LMS') || LMS !== true || !\Plugin\KnowledgeAssistant\Support\Settings::enabled()) {
        return;
    }

    $user = \FormaLms\lib\FormaUser::getCurrentUser();
    if (!$user->isLoggedIn() || $user->isAnonymous()) {
        return;
    }

    $route = trim((string)($GLOBALS['req'] ?? ''), '/');
    if (strpos($route, 'lms/knowledgeassistant') === 0 || !checkPerm('view', true, 'knowledgeassistant')) {
        return;
    }

    $widget = [
        'userId' => (int)$user->getIdSt(),
        'authenticRequest' => \Util::getSignature(),
        'askUrl' => 'index.php?r=lms/knowledgeassistant/ask',
        'stateUrl' => 'index.php?r=lms/knowledgeassistant/widgetstate',
        'conversationsUrl' => 'index.php?r=lms/knowledgeassistant/widgetconversations',
        'archiveUrl' => 'index.php?r=lms/knowledgeassistant/archive',
        'restoreUrl' => 'index.php?r=lms/knowledgeassistant/restore',
        'renameUrl' => 'index.php?r=lms/knowledgeassistant/rename',
        'suggestionsUrl' => 'index.php?r=lms/knowledgeassistant/suggestions',
        'feedbackUrl' => 'index.php?r=lms/knowledgeassistant/feedback',
        'fullUrl' => 'index.php?r=lms/knowledgeassistant/show',
        'basePath' => \FormaLms\lib\Get::rel_path('base'),
        'suggestions' => (new \Plugin\KnowledgeAssistant\Suggestion\KnowledgeChatSuggestionService())->getSuggestions($user, 3),
    ];

    include __DIR__ . '/Features/appLms/views/knowledgeassistant/_widget.php';
});
