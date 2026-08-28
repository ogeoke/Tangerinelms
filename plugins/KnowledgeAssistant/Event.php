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
        if (class_exists('Log')) {
            \Log::add('Knowledge Assistant indexing failed: ' . $e->getMessage(), 'knowledgeassistant');
        }
    }
});

Events::listen('knowledge.repository.rebuild', static function (): void {
    try {
        (new KnowledgeChatIndexer())->rebuildIndex();
    } catch (\Throwable $e) {
        if (class_exists('Log')) {
            \Log::add('Knowledge Assistant rebuild failed: ' . $e->getMessage(), 'knowledgeassistant');
        }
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

    if (empty($_SESSION['knowledgeassistant_csrf'])) {
        $_SESSION['knowledgeassistant_csrf'] = bin2hex(random_bytes(24));
    }

    $widget = [
        'userId' => (int)$user->getIdSt(),
        'csrf' => (string)$_SESSION['knowledgeassistant_csrf'],
        'askUrl' => 'index.php?r=lms/knowledgeassistant/ask',
        'stateUrl' => 'index.php?r=lms/knowledgeassistant/widgetstate',
        'fullUrl' => 'index.php?r=lms/knowledgeassistant/show',
        'basePath' => \FormaLms\lib\Get::rel_path('base'),
    ];

    include __DIR__ . '/Features/appLms/views/knowledgeassistant/_widget.php';
});
