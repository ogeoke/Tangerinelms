<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\KnowledgeAssistant\Indexing\KnowledgeChatIndexer;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatConversationService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeUnansweredQuestionRepository;
use Plugin\KnowledgeAssistant\Analytics\KnowledgeAssistantDashboardService;
use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Support\Settings as AiSettings;
use Plugin\KnowledgeAssistant\Core\Support\SettingsSchema;
use Plugin\KnowledgeAssistant\Core\Usage\UsageAccess;

class KnowledgeassistantAdmController extends AdmController
{
    public $name = 'knowledgeassistant';

    public function init()
    {
        \Plugin\KnowledgeAssistant\Plugin::bootstrap();
        // the settings (the AI provider, key and limits every AI feature uses) work without the Knowledge Repository; the pages about the repository do not
        $needsRepository = !in_array(basename((string)($_GET['r'] ?? '')), ['settings', 'savesettings', 'testconnection'], true);
        if ($needsRepository && !\Plugin\KnowledgeAssistant\Plugin::repositoryAvailable()) {
            http_response_code(404);
            exit('Knowledge Assistant is not available on this instance.');
        }
        Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/knowledgeassistant.css', true, true);
    }

    public function viewPath()
    {
        return _plugins_ . '/KnowledgeAssistant/Features/appCore/views';
    }

    public function show()
    {
        $this->requirePermission('view');
        $this->render('show', ['dashboard' => (new KnowledgeAssistantDashboardService())->getDashboard()]);
    }

    public function settings()
    {
        $this->requirePermission('manage_settings');
        $this->render('settings', ['settings' => $this->settingsData(), 'providerStatus' => $this->providerStatus(), 'authenticRequest' => \Util::getSignature()]);
    }

    public function savesettings()
    {
        $this->requirePermission('manage_settings');
        $currentProvider = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_provider', 'openai');
        $currentModel = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_model', 'gpt-4.1-mini');
        $newKey = trim((string)($_POST['api_key'] ?? ''));
        $chosen = isset($_POST['provider']) ? AiSettings::canonical((string)$_POST['provider']) : '';
        if ($chosen !== '' && !array_key_exists($chosen, ProviderFactory::providers())) {
            unset($_POST['provider']);
        }
        $providerChanged = isset($_POST['provider']) && trim((string)$_POST['provider']) !== $currentProvider;
        $modelChanged = isset($_POST['model']) && trim((string)$_POST['model']) !== $currentModel;
        $allowed = ['enabled', 'provider', 'model', 'max_sources', 'max_tokens', 'history_limit', 'show_sources', 'grounded_mode', 'confidence_high', 'confidence_medium', 'confidence_related', 'related_limit', 'follow_ups_enabled', 'follow_up_limit'];
        $auditOld = [];
        $auditNew = [];
        foreach ($allowed as $key) {
            if (isset($_POST[$key])) {
                $auditOld[$key] = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_' . $key, '');
                $auditNew[$key] = trim((string)$_POST[$key]);
            }
            if (isset($_POST[$key])) $this->saveSetting('knowledgeassistant_' . $key, trim((string)$_POST[$key]));
        }
        if ($newKey !== '') {
            // the key is remembered together with the provider it was entered for: it is never used with another one
            $this->saveSetting('knowledgeassistant_api_key', $newKey);
            $this->saveSetting('knowledgeassistant_key_provider', AiSettings::canonical((string)($_POST['provider'] ?? $currentProvider)));
        }
        $this->saveAiSettings($auditOld, $auditNew);
        // a model name left from the previous provider is not the new provider's: empty = the provider's usual model
        if ($providerChanged && !$modelChanged) {
            $this->saveSetting('knowledgeassistant_model', '');
            $auditNew['model'] = '';
        }
        if ($providerChanged || $modelChanged || $newKey !== '') $this->storeProviderTest('not_tested', '', '');
        // the API key itself is never logged: only the fact that it was replaced
        $auditChanges = \Tangerine365\lib\Audit\AuditLog::diff($auditOld, $auditNew);
        if ($newKey !== '') {
            $auditChanges['api_key'] = ['label' => 'API Key', 'old' => \Tangerine365\lib\Audit\AuditLog::REDACTED, 'new' => \Tangerine365\lib\Audit\AuditLog::REDACTED, 'redacted' => true];
        }
        if ($auditChanges) {
            \Tangerine365\lib\Audit\AuditLog::record('Knowledge Assistant Settings Update', [
                'summary' => 'Knowledge Assistant settings updated',
                'event_type' => 'settings.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('settings', 'knowledgeassistant', 'Knowledge Assistant settings', ['label' => 'Settings']),
                'changes' => $auditChanges,
            ]);
        }
        Util::jump_to('index.php?r=adm/knowledgeassistant/settings&saved=1');
    }

    public function testconnection()
    {
        $this->requirePermission('manage_settings');
        $providerName = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_provider', 'openai');
        $model = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_model', 'gpt-4.1-mini');
        $configuration = $this->providerStatus();
        if ($configuration['status'] === 'configuration_missing') {
            $result = ['success' => false, 'status' => 'configuration_missing', 'provider' => $configuration['provider'], 'model' => $configuration['model'], 'message' => $configuration['message'], 'diagnostic' => []];
        } else {
            try {
                $result = (new ProviderFactory('knowledgeassistant'))->create()->testConnection();
            } catch (Throwable $e) {
                $result = ['success' => false, 'status' => 'failed', 'provider' => self::providerLabel($providerName), 'model' => $model, 'message' => 'The AI provider connection test could not be completed.', 'diagnostic' => ['exception_class' => get_class($e), 'exception_message' => $e->getMessage()]];
            }
        }
        $testedAt = date('Y-m-d H:i:s');
        $this->storeProviderTest($result['status'], $testedAt, $result['message']);
        if ($result['status'] === 'failed') {
            require_once _base_ . '/lib/logging/ApplicationLogger.php';
            \ApplicationLogger::logError('Knowledge Assistant provider connection test failed.', array_merge([
                'component' => 'knowledgeassistant', 'operation' => 'test_provider_connection', 'provider' => $providerName, 'model' => $model,
            ], (array)($result['diagnostic'] ?? [])));
        }
        unset($result['diagnostic']);
        // a test sends a request to the AI company with the stored key: who asked, which provider, and whether it worked (never the key or the answer)
        \Tangerine365\lib\Audit\AuditLog::record('Knowledge Assistant Connection Test', [
            'summary' => 'The connection to the AI provider was tested',
            'event_type' => 'settings.connection_tested',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('settings', 'knowledgeassistant', 'Knowledge Assistant settings', ['label' => 'Settings']),
            'context' => ['Provider' => $providerName, 'Status' => (string)$result['status']],
            'result' => $result['status'] === 'connected' ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
        $labels = ['connected' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Connected'), 'failed' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Connection Failed'), 'configuration_missing' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Configuration Missing'), 'not_tested' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Not Tested')];
        $result['message'] = \Plugin\KnowledgeAssistant\Core\Support\Text::message((string)$result['message']);
        $result['status_label'] = $labels[$result['status']] ?? 'Connection Failed';
        $result['tested_at'] = date(DATE_ATOM, strtotime($testedAt));
        $result['tested_at_display'] = date('M j, Y g:i A', strtotime($testedAt));
        $this->json(['success' => (bool)$result['success'], 'data' => $result]);
    }

    public function index()
    {
        $this->requirePermission('rebuild_index');
        $repo = new KnowledgeChatChunkRepository();
        $this->render('index', ['stats' => $repo->stats(), 'diagnostics' => $repo->diagnostics(), 'repositoryItems' => $this->count('knowledge_items'), 'authenticRequest' => \Util::getSignature()]);
    }

    public function rebuild()
    {
        $this->requirePermission('rebuild_index');
        try {
            $result = (new KnowledgeChatIndexer())->rebuildIndex();
            \Tangerine365\lib\Audit\AuditLog::record('Knowledge Assistant Index Rebuild', [
                'summary' => 'Knowledge Assistant search index rebuilt',
                'event_type' => 'knowledgeassistant.index_rebuilt',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('knowledgeassistant_index', null, 'Knowledge Assistant index', ['label' => 'Index']),
            ]);
            $this->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            $this->json(['success' => false, 'message' => 'The index could not be rebuilt. Check the server log.'], 500);
        }
    }

    public function reindexitem()
    {
        $this->requirePermission('rebuild_index');
        $itemId = max(0, (int)($_POST['knowledge_item_id'] ?? 0));
        try {
            $ok = $itemId > 0 && (new KnowledgeChatIndexer())->reindexItem($itemId);
            \Tangerine365\lib\Audit\AuditLog::record('Knowledge Assistant Item Reindex', [
                'summary' => $ok ? 'Knowledge item reindexed' : 'Knowledge item reindex rejected (not eligible)',
                'event_type' => 'knowledgeassistant.item_reindexed',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('knowledge_item', $itemId, null, ['label' => 'Knowledge Item']),
                'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            ]);
            $this->json(['success' => $ok, 'message' => $ok ? 'Knowledge item reindexed.' : 'The item is not eligible for indexing.'], $ok ? 200 : 409);
        } catch (Throwable $e) {
            require_once _base_ . '/lib/logging/ApplicationLogger.php';
            \ApplicationLogger::logError('Knowledge Assistant item reindex failed.', [
                'component' => 'knowledgeassistant',
                'operation' => 'reindex_item',
                'knowledge_item_id' => $itemId,
                'exception' => $e,
            ]);
            $this->json(['success' => false, 'message' => 'The item could not be reindexed. Check the server log.'], 500);
        }
    }

    public function analytics()
    {
        $this->requirePermission('view');
        \Util::jump_to('index.php?r=adm/knowledgeassistant/show');
    }

    public function conversations()
    {
        $this->requirePermission('manage_conversations');
        $assetBase = \Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/';
        Util::get_js($assetBase . 'knowledgeassistant-admin-conversations.js?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant-admin-conversations.js'), true, true, 'text/javascript', 'defer');
        $this->render('conversations', ['conversations' => (new KnowledgeChatConversationRepository())->listForAdministration(), 'authenticRequest' => \Util::getSignature()]);
    }

    public function conversationview()
    {
        $this->requirePermission('manage_conversations');
        $assetBase = \Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/';
        Util::get_js($assetBase . 'knowledgeassistant-admin-conversation-view.js?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant-admin-conversation-view.js'), true, true, 'text/javascript', 'defer');
        $id = max(0, (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        $conversation = (new KnowledgeChatConversationRepository())->find($id);
        if ($conversation === null) {
            http_response_code(404);
            exit('Conversation not found.');
        }
        $this->render('conversationview', [
            'conversation' => $conversation,
            'messages' => (new KnowledgeChatMessageRepository())->listForAdministration($id),
            'authenticRequest' => \Util::getSignature(),
            'canDelete' => checkPerm('delete_conversations', true, 'knowledgeassistant', 'framework'),
        ]);
    }

    public function archiveconversation()
    {
        $this->requirePermission('manage_conversations');
        $ok = (new KnowledgeChatConversationService())->archiveAsAdmin((int)($_POST['conversation_id'] ?? 0), $this->adminUserId());
        \Tangerine365\lib\Audit\AuditLog::record('Knowledge Chat Archive', [
            'summary' => $ok ? 'Knowledge Assistant chat archived by an administrator' : 'Knowledge Assistant chat archived by an administrator (operation failed)',
            'event_type' => 'knowledgeassistant.conversation_archived',
            'category' => 'knowledge',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('knowledge_conversation', (int)($_POST['conversation_id'] ?? 0), null, ['label' => 'Chat Conversation']),
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
        $this->json(['success' => $ok, 'message' => $ok ? 'Chat archived.' : 'Conversation could not be archived.'], $ok ? 200 : 409);
    }

    public function restoreconversation()
    {
        $this->requirePermission('manage_conversations');
        $ok = (new KnowledgeChatConversationService())->restoreAsAdmin((int)($_POST['conversation_id'] ?? 0));
        \Tangerine365\lib\Audit\AuditLog::record('Knowledge Chat Restore', [
            'summary' => $ok ? 'Knowledge Assistant chat restored by an administrator' : 'Knowledge Assistant chat restored by an administrator (operation failed)',
            'event_type' => 'knowledgeassistant.conversation_restored',
            'category' => 'knowledge',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('knowledge_conversation', (int)($_POST['conversation_id'] ?? 0), null, ['label' => 'Chat Conversation']),
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
        $this->json(['success' => $ok, 'message' => $ok ? 'Chat restored.' : 'Conversation could not be restored.'], $ok ? 200 : 409);
    }

    public function permanentlydeleteconversation()
    {
        $this->requirePermission('delete_conversations');
        $ok = (new KnowledgeChatConversationService())->permanentlyDeleteAsAdmin((int)($_POST['conversation_id'] ?? 0));
        \Tangerine365\lib\Audit\AuditLog::record('Knowledge Chat Deletion', [
            'summary' => $ok ? 'Knowledge Assistant chat permanently deleted by an administrator' : 'Knowledge Assistant chat permanently deleted by an administrator (operation failed)',
            'event_type' => 'knowledgeassistant.conversation_deleted',
            'category' => 'knowledge',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('knowledge_conversation', (int)($_POST['conversation_id'] ?? 0), null, ['label' => 'Chat Conversation']),
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
        $this->json(['success' => $ok, 'message' => $ok ? 'Chat permanently deleted.' : 'Conversation could not be deleted.'], $ok ? 200 : 409);
    }

    public function unanswered()
    {
        $this->requirePermission('view_analytics');
        $status = (string)\Tangerine365\lib\Get::req('status', DOTY_ALPHANUM, '');
        $confidence = (string)\Tangerine365\lib\Get::req('confidence', DOTY_ALPHANUM, '');
        $status = in_array($status, ['open', 'reviewing', 'resolved', 'ignored'], true) ? $status : '';
        $confidence = in_array($confidence, ['high', 'medium', 'low', 'none'], true) ? $confidence : '';
        $allowedPerPage = [10, 20, 50, 100];
        $requestedPerPage = (int)\Tangerine365\lib\Get::req('per_page', DOTY_INT, 20);
        $perPage = in_array($requestedPerPage, $allowedPerPage, true) ? $requestedPerPage : 20;
        $page = max(1, (int)\Tangerine365\lib\Get::req('page', DOTY_INT, 1));
        $repository = new KnowledgeUnansweredQuestionRepository();
        $result = $repository->getPaginatedUnansweredQuestions(['status' => $status, 'confidence' => $confidence], $page, $perPage);
        $page = $result['page'];
        $startIndex = ($page - 1) * $perPage;
        foreach ($result['items'] as &$question) {
            $question['first_seen_display'] = !empty($question['first_seen_at']) ? \Format::date($question['first_seen_at'], 'datetime') : '—';
            $question['last_seen_display'] = !empty($question['last_seen_at']) ? \Format::date($question['last_seen_at'], 'datetime') : '—';
        }
        unset($question);
        $queryBase = 'index.php?r=adm/knowledgeassistant/unanswered'
            . '&status=' . urlencode($status)
            . '&confidence=' . urlencode($confidence)
            . '&per_page=' . $perPage;
        $assetBase = \Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/';
        Util::get_css(\Plugin\KnowledgeRepository\Plugin::assetUrl('knowledgerepo.css'), true, true);
        Util::get_js(\Plugin\KnowledgeRepository\Plugin::assetUrl('knowledgerepo.pagination.js'), true, true);
        Util::get_js($assetBase . 'knowledgeassistant-unanswered.js?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant-unanswered.js'), true, true, 'text/javascript', 'defer');
        $this->render('unanswered', [
            'questions' => $result['items'], 'statusFilter' => $status, 'confidenceFilter' => $confidence,
            'total' => $result['total'], 'startIndex' => $startIndex, 'perPage' => $perPage,
            'perPageOptions' => $allowedPerPage, 'pagination' => $this->buildUnansweredPagination($page, $perPage, $result['total'], $queryBase),
            'authenticRequest' => \Util::getSignature(),
        ]);
    }

    private function buildUnansweredPagination(int $page, int $perPage, int $total, string $queryBase): array
    {
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $totalPages);
        $numbers = [1, $totalPages];
        for ($number = max(1, $page - 1); $number <= min($totalPages, $page + 1); ++$number) $numbers[] = $number;
        $numbers = array_values(array_unique($numbers));
        sort($numbers);
        $items = [];
        $previous = 0;
        foreach ($numbers as $number) {
            if ($previous && $number > $previous + 1) $items[] = ['ellipsis' => true];
            $items[] = ['page' => $number, 'url' => $queryBase . '&page=' . $number, 'active' => $number === $page];
            $previous = $number;
        }
        return [
            'currentPage' => $page, 'totalPages' => $totalPages,
            'previousUrl' => $page > 1 ? $queryBase . '&page=' . ($page - 1) : '',
            'nextUrl' => $page < $totalPages ? $queryBase . '&page=' . ($page + 1) : '', 'items' => $items,
        ];
    }

    public function updateunansweredstatus()
    {
        $this->requirePermission('view_analytics');
        $ok = (new KnowledgeUnansweredQuestionRepository())->updateStatus((int)($_POST['id'] ?? 0), (string)($_POST['status'] ?? ''));
        \Tangerine365\lib\Audit\AuditLog::record('Knowledge Gap Status Update', [
            'summary' => $ok ? 'Knowledge gap status updated' : 'Knowledge gap status update rejected',
            'event_type' => 'knowledgeassistant.gap_updated',
            'category' => 'knowledge',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('knowledge_gap', (int)($_POST['id'] ?? 0), null, ['label' => 'Knowledge Gap']),
            'context' => ['New Status' => (string)($_POST['status'] ?? '')],
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
        $this->json(['success' => $ok, 'message' => $ok ? 'Knowledge gap updated.' : 'Unable to update the knowledge gap.'], $ok ? 200 : 422);
    }

    /**
     * Saves the AI settings of the screen's other sections (see SettingsSchema), each only if its value is acceptable. An empty secret keeps
     * the stored one; the platform-only settings are changed by the super administrator only. Secrets are never put in the audit record.
     */
    private function saveAiSettings(array &$auditOld, array &$auditNew): void
    {
        if (isset($_POST['ai_enabled']) && in_array($_POST['ai_enabled'], ['on', 'off'], true)) {
            $auditOld['ai_enabled'] = AiSettings::enabled() ? 'on' : 'off';
            $auditNew['ai_enabled'] = (string)$_POST['ai_enabled'];
            $this->saveSetting(AiSettings::key('enabled'), (string)$_POST['ai_enabled']);
        }
        foreach (SettingsSchema::fields() as $name => $field) {
            if (!isset($_POST[$name]) || (in_array($name, SettingsSchema::PLATFORM_ONLY, true) && !UsageAccess::currentUserAllowed())) {
                continue;
            }
            $value = SettingsSchema::sanitize($name, $_POST[$name]);
            if ($value === null) {
                continue;
            }
            if (in_array($name, SettingsSchema::SECRET, true)) {
                if ($value !== '') {
                    $this->saveSetting(AiSettings::key($name), $value);
                    $auditOld[$name] = \Tangerine365\lib\Audit\AuditLog::REDACTED;
                    $auditNew[$name] = \Tangerine365\lib\Audit\AuditLog::REDACTED . ' (replaced)';
                }
                continue;
            }
            $auditOld[$name] = (string)\Tangerine365\lib\Get::sett(AiSettings::key($name), '');
            $auditNew[$name] = $value;
            if ($name === 'privacy_text') {
                // a long text of the customer: the log says it changed and how long it is
                $auditOld[$name] = mb_strlen($auditOld[$name]) . ' characters';
                $auditNew[$name] = mb_strlen($value) . ' characters';
            }
            $this->saveSetting(AiSettings::key($name), $value);
        }
    }

    private function requirePermission(string $token): void
    {
        if (!checkPerm($token, true, 'knowledgeassistant', 'framework')) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    private function adminUserId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    private function count(string $table, string $where = '1=1'): int
    {
        $res = sql_query('SELECT COUNT(*) AS total FROM ' . $table . ' WHERE ' . $where);
        $row = $res ? sql_fetch_assoc($res) : null;
        return (int)($row['total'] ?? 0);
    }

    private function settingsData(): array
    {
        $keys = ['enabled', 'provider', 'model', 'max_sources', 'max_tokens', 'history_limit', 'show_sources', 'grounded_mode', 'confidence_high', 'confidence_medium', 'confidence_related', 'related_limit', 'follow_ups_enabled', 'follow_up_limit'];
        $data = [];
        foreach ($keys as $key) $data[$key] = \Tangerine365\lib\Get::sett('knowledgeassistant_' . $key, '');
        $data['ai_enabled'] = AiSettings::enabled() ? 'on' : 'off';
        foreach (SettingsSchema::fields() as $name => $field) {
            $data[$name] = in_array($name, SettingsSchema::SECRET, true) ? '' : (string)\Tangerine365\lib\Get::sett('knowledgeassistant_' . $name, '');
        }
        return $data;
    }

    /** the name of the provider as people know it ("Anthropic (Claude)", not "anthropic") */
    private static function providerLabel(string $provider): string
    {
        $labels = ProviderFactory::providers();
        $key = \Plugin\KnowledgeAssistant\Core\Support\Settings::canonical($provider);

        return $labels[$key] ?? ucfirst($provider);
    }

    private function providerStatus(): array
    {
        $provider = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_provider', 'openai');
        $model = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_model', 'gpt-4.1-mini');
        $hasKey = AiSettings::apiKey() !== '';
        $status = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_provider_test_status', 'not_tested');
        $message = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_provider_test_message', '');
        $testedAt = (string)\Tangerine365\lib\Get::sett('knowledgeassistant_provider_tested_at', '');
        if ($provider === '' || $model === '' || !$hasKey) {
            $status = 'configuration_missing';
            $message = !$hasKey ? 'Configure an API key before testing the connection.' : 'Configure the provider and model before testing the connection.';
        }
        $labels = ['connected' => 'Connected', 'failed' => 'Connection Failed', 'configuration_missing' => 'Configuration Missing', 'not_tested' => 'Not Tested'];
        return ['provider' => $provider === '' ? 'Not configured' : self::providerLabel($provider), 'model' => $model ?: 'Not configured', 'api_key_configured' => $hasKey, 'status' => $status, 'status_label' => $labels[$status] ?? 'Not Tested', 'message' => $message, 'tested_at_display' => $testedAt !== '' ? date('M j, Y g:i A', strtotime($testedAt)) : 'Never'];
    }

    private function storeProviderTest(string $status, string $testedAt, string $message): void
    {
        $this->saveSetting('knowledgeassistant_provider_test_status', $status);
        $this->saveSetting('knowledgeassistant_provider_tested_at', $testedAt);
        $this->saveSetting('knowledgeassistant_provider_test_message', mb_substr($message, 0, 255));
    }

    private function saveSetting(string $name, string $value): void
    {
        sql_query("UPDATE core_setting SET param_value = '" . sql_escape_string($value) . "' WHERE param_name = '" . sql_escape_string($name) . "'");
    }

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
}
