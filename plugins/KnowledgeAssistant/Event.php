<?php

use Plugin\KnowledgeAssistant\Indexing\KnowledgeChatIndexer;
use Plugin\KnowledgeAssistant\Analytics\KnowledgeUnansweredQuestionService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatEventRepository;

require_once __DIR__ . '/Plugin.php';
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

Events::listen('knowledge.repository.deleted', static function ($event): void {
    $itemId = (int)($event['knowledge_item_id'] ?? 0);
    if ($itemId <= 0) return;
    $result = ['unlinked' => 0, 'reopened' => 0];
    $chunksDeleted = 0;
    $cleanupErrors = [];
    try {
        $chunks = new KnowledgeChatChunkRepository();
        $chunksDeleted = $chunks->countForItem($itemId);
        if (!$chunks->removeItem($itemId)) {
            $cleanupErrors[] = 'Unable to remove derived Knowledge chunks.';
        }
        try {
            $result = (new KnowledgeUnansweredQuestionService())->handleDeletedKnowledge($itemId);
        } catch (\Throwable $e) {
            $cleanupErrors[] = $e->getMessage();
        }
        (new KnowledgeChatEventRepository())->recordMaintenance('knowledge_deleted', isset($event['deleted_by']) ? (int)$event['deleted_by'] : null, [
            'component' => 'knowledgeassistant',
            'operation' => 'knowledge_item_deleted',
            'knowledge_item_id' => $itemId,
            'unanswered_unlinked' => $result['unlinked'],
            'unanswered_reopened' => $result['reopened'],
            'chunks_deleted' => $chunksDeleted,
            'errors' => $cleanupErrors,
        ]);
        if ($cleanupErrors) throw new \RuntimeException(implode(' ', $cleanupErrors));
    } catch (\Throwable $e) {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        \ApplicationLogger::logError('Knowledge Assistant deleted-item cleanup failed.', [
            'component' => 'knowledgeassistant',
            'operation' => 'knowledge_item_deleted',
            'knowledge_item_id' => $itemId,
            'unanswered_unlinked' => $result['unlinked'],
            'unanswered_reopened' => $result['reopened'],
            'chunks_deleted' => $chunksDeleted,
            'exception' => $e,
        ]);
    }
});

Events::listen('knowledge.repository.changed', static function ($event): void {
    if (($event['action'] ?? 'update') === 'delete') return;
    $itemId = (int)($event['knowledge_item_id'] ?? 0);
    if ($itemId <= 0) return;
    try {
        $item = \Plugin\KnowledgeRepository\KnowledgeService::getInstance()->getItemDetail($itemId);
        if (($item['status'] ?? '') === 'published') {
            (new KnowledgeUnansweredQuestionService())->resolvePublishedKnowledge($itemId, (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        }
    } catch (\Throwable $e) {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        \ApplicationLogger::logError('Knowledge Assistant gap publish resolution failed.', ['component' => 'knowledgeassistant', 'operation' => 'resolve_published_gap', 'knowledge_item_id' => $itemId, 'exception' => $e]);
    }
});

Events::listen('knowledge.repository.create_context', static function ($event): void {
    if (!checkPerm('view_analytics', true, 'knowledgeassistant', 'framework')) return;
    $context = (new KnowledgeUnansweredQuestionService())->getCreateContext((int)($event['unanswered_question_id'] ?? 0));
    if ($context) $event->setArgument('origin', $context);
});

Events::listen('knowledge.repository.saved', static function ($event): void {
    $originId = (int)($event['origin_unanswered_question_id'] ?? 0);
    if ($originId <= 0 || !checkPerm('view_analytics', true, 'knowledgeassistant', 'framework')) return;
    try {
        $linked = (new KnowledgeUnansweredQuestionService())->linkCreatedKnowledge(
            $originId,
            (int)($event['knowledge_item_id'] ?? 0),
            (string)($event['status'] ?? 'draft'),
            (int)($event['admin_user_id'] ?? 0)
        );
        $event->setArgument('origin_linked', $linked);
    } catch (\Throwable $e) {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        \ApplicationLogger::logError('Knowledge Assistant gap linkage failed.', ['component' => 'knowledgeassistant', 'operation' => 'link_unanswered', 'exception' => $e]);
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
    if (!defined('LMS') || LMS !== true || !\Plugin\KnowledgeAssistant\Plugin::aiAvailable()) {
        return;
    }

    $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
    if (!$user->isLoggedIn() || $user->isAnonymous()) {
        return;
    }

    $route = trim((string)($GLOBALS['req'] ?? ''), '/');
    if (strpos($route, 'lms/knowledgeassistant') === 0) {
        return;
    }

    // inside a course the same assistant helps with that course (its lessons, a summary, a practice quiz) and never with a test
    $course = null;
    try {
        $course = \Plugin\KnowledgeAssistant\Course\Widget\CourseContext::forCurrentPage((int)$user->getIdSt(), $route);
    } catch (\Throwable $e) {
        // the course help must never break a page
    }

    $knowledge = \Plugin\KnowledgeAssistant\Plugin::repositoryAvailable()
        && \Plugin\KnowledgeAssistant\Support\Settings::enabled()
        && checkPerm('view', true, 'knowledgeassistant');
    if (!$knowledge && $course === null) {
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
        'basePath' => \Tangerine365\lib\Get::rel_path('base'),
        'suggestions' => $knowledge ? (new \Plugin\KnowledgeAssistant\Suggestion\KnowledgeChatSuggestionService())->getSuggestions($user, 3) : [],
        'knowledge' => $knowledge,
        'course' => $course === null ? null : $course + [
            'askUrl' => 'index.php?r=lms/knowledgecourse/ask',
            'statusUrl' => 'index.php?r=lms/knowledgecourse/status',
            'privacyUrl' => \Plugin\KnowledgeAssistant\Core\Support\Settings::privacyUrl(),
            'privacyText' => \Plugin\KnowledgeAssistant\Core\Support\Settings::privacyText(),
        ],
    ];

    include __DIR__ . '/Features/appLms/views/knowledgeassistant/_widget.php';
});

// The Settings button of the Plugin Manager opens the settings screen of this plugin (the one with its own help texts and connection test) instead of the plain form
// the LMS makes for every plugin. Both show the same stored settings. Without the permission to manage them the plain form is still what the administrator gets.
// System configuration > Settings gets a tab of its own for the AI usage and limits, for the platform's super administrator only (the same figures and forms as the screen
// under Contents, which stays as it is).
Events::listen('adm.setting.tabs', static function ($event): void {
    try {
        \Plugin\KnowledgeAssistant\Plugin::bootstrap();
        if (!\Plugin\KnowledgeAssistant\Core\Usage\UsageAccess::currentUserAllowed()) {
            return;
        }
        require_once _plugins_ . '/KnowledgeAssistant/Features/appCore/controllers/KnowledgeusageAdmController.php';
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/knowledgeassistant.css', true, true);
        $html = \KnowledgeusageAdmController::embeddedHtml();
        if ($html === '') {
            return;
        }
        $tabs = is_array($event['tabs'] ?? null) ? $event['tabs'] : [];
        $tabs[] = ['id' => 'ka_usage', 'label' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('AI Usage and Limits', [], 'knowledgeassistant'), 'html' => $html];
        $event->setArgument('tabs', $tabs);
    } catch (\Throwable $e) {
        error_log('[KnowledgeAssistant] the usage tab of Settings could not be drawn: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
    }
});

Events::listen('adm.pluginmanager.settings_page', static function ($event): void {
    if ((string)($event['plugin'] ?? '') !== 'KnowledgeAssistant') {
        return;
    }
    try {
        if (checkPerm('manage_settings', true, 'knowledgeassistant', 'framework')) {
            $event->setArgument('url', 'index.php?r=adm/knowledgeassistant/settings');
        }
    } catch (\Throwable $e) {
        // the plain form is the fallback: a settings button must never break
    }
});
