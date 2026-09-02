<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\KnowledgeAssistant\Indexing\KnowledgeChatIndexer;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatConversationService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeUnansweredQuestionRepository;
use Plugin\KnowledgeAssistant\Analytics\KnowledgeAssistantDashboardService;
use Plugin\KnowledgeAssistant\Ai\KnowledgeAiProviderFactory;

class KnowledgeassistantAdmController extends AdmController
{
    public $name = 'knowledgeassistant';

    public function init()
    {
        \Plugin\KnowledgeAssistant\Plugin::bootstrap();
        Util::get_css(\FormaLms\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/knowledgeassistant.css', true, true);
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
        $currentProvider = (string)\FormaLms\lib\Get::sett('knowledgeassistant_provider', 'openai');
        $currentModel = (string)\FormaLms\lib\Get::sett('knowledgeassistant_model', 'gpt-4.1-mini');
        $newKey = trim((string)($_POST['api_key'] ?? ''));
        $providerChanged = isset($_POST['provider']) && trim((string)$_POST['provider']) !== $currentProvider;
        $modelChanged = isset($_POST['model']) && trim((string)$_POST['model']) !== $currentModel;
        $allowed = ['enabled', 'provider', 'model', 'max_sources', 'max_tokens', 'history_limit', 'show_sources', 'grounded_mode', 'confidence_high', 'confidence_medium', 'confidence_related', 'related_limit', 'follow_ups_enabled', 'follow_up_limit'];
        foreach ($allowed as $key) {
            if (isset($_POST[$key])) $this->saveSetting('knowledgeassistant_' . $key, trim((string)$_POST[$key]));
        }
        if ($newKey !== '') $this->saveSetting('knowledgeassistant_api_key', $newKey);
        if ($providerChanged || $modelChanged || $newKey !== '') $this->storeProviderTest('not_tested', '', '');
        Util::jump_to('index.php?r=adm/knowledgeassistant/settings&saved=1');
    }

    public function testconnection()
    {
        $this->requirePermission('manage_settings');
        $providerName = (string)\FormaLms\lib\Get::sett('knowledgeassistant_provider', 'openai');
        $model = (string)\FormaLms\lib\Get::sett('knowledgeassistant_model', 'gpt-4.1-mini');
        $configuration = $this->providerStatus();
        if ($configuration['status'] === 'configuration_missing') {
            $result = ['success' => false, 'status' => 'configuration_missing', 'provider' => $configuration['provider'], 'model' => $configuration['model'], 'message' => $configuration['message'], 'diagnostic' => []];
        } else {
            try {
                $result = (new KnowledgeAiProviderFactory())->create()->testConnection();
            } catch (Throwable $e) {
                $result = ['success' => false, 'status' => 'failed', 'provider' => ucfirst($providerName), 'model' => $model, 'message' => 'The AI provider connection test could not be completed.', 'diagnostic' => ['exception_class' => get_class($e), 'exception_message' => $e->getMessage()]];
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
        $labels = ['connected' => 'Connected', 'failed' => 'Connection Failed', 'configuration_missing' => 'Configuration Missing', 'not_tested' => 'Not Tested'];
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
        $assetBase = \FormaLms\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/';
        Util::get_js($assetBase . 'knowledgeassistant-admin-conversations.js?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant-admin-conversations.js'), true, true, 'text/javascript', 'defer');
        $this->render('conversations', ['conversations' => (new KnowledgeChatConversationRepository())->listForAdministration(), 'authenticRequest' => \Util::getSignature()]);
    }

    public function conversationview()
    {
        $this->requirePermission('manage_conversations');
        $assetBase = \FormaLms\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/';
        Util::get_js($assetBase . 'knowledgeassistant-admin-conversation-view.js?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant-admin-conversation-view.js'), true, true, 'text/javascript', 'defer');
        $id = max(0, (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0));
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
        $this->json(['success' => $ok, 'message' => $ok ? 'Chat archived.' : 'Conversation could not be archived.'], $ok ? 200 : 409);
    }

    public function restoreconversation()
    {
        $this->requirePermission('manage_conversations');
        $ok = (new KnowledgeChatConversationService())->restoreAsAdmin((int)($_POST['conversation_id'] ?? 0));
        $this->json(['success' => $ok, 'message' => $ok ? 'Chat restored.' : 'Conversation could not be restored.'], $ok ? 200 : 409);
    }

    public function permanentlydeleteconversation()
    {
        $this->requirePermission('delete_conversations');
        $ok = (new KnowledgeChatConversationService())->permanentlyDeleteAsAdmin((int)($_POST['conversation_id'] ?? 0));
        $this->json(['success' => $ok, 'message' => $ok ? 'Chat permanently deleted.' : 'Conversation could not be deleted.'], $ok ? 200 : 409);
    }

    public function unanswered()
    {
        $this->requirePermission('view_analytics');
        $status = (string)\FormaLms\lib\Get::req('status', DOTY_ALPHANUM, '');
        $confidence = (string)\FormaLms\lib\Get::req('confidence', DOTY_ALPHANUM, '');
        $assetBase = \FormaLms\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/';
        Util::get_js($assetBase . 'knowledgeassistant-unanswered.js?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant-unanswered.js'), true, true, 'text/javascript', 'defer');
        $this->render('unanswered', ['questions' => (new KnowledgeUnansweredQuestionRepository())->list(['status' => $status, 'confidence' => $confidence]), 'statusFilter' => $status, 'confidenceFilter' => $confidence, 'authenticRequest' => \Util::getSignature()]);
    }

    public function updateunansweredstatus()
    {
        $this->requirePermission('view_analytics');
        $ok = (new KnowledgeUnansweredQuestionRepository())->updateStatus((int)($_POST['id'] ?? 0), (string)($_POST['status'] ?? ''));
        $this->json(['success' => $ok, 'message' => $ok ? 'Knowledge gap updated.' : 'Unable to update the knowledge gap.'], $ok ? 200 : 422);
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
        return (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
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
        foreach ($keys as $key) $data[$key] = \FormaLms\lib\Get::sett('knowledgeassistant_' . $key, '');
        return $data;
    }

    private function providerStatus(): array
    {
        $provider = (string)\FormaLms\lib\Get::sett('knowledgeassistant_provider', 'openai');
        $model = (string)\FormaLms\lib\Get::sett('knowledgeassistant_model', 'gpt-4.1-mini');
        $hasKey = trim((string)\FormaLms\lib\Get::sett('knowledgeassistant_api_key', '')) !== '';
        $status = (string)\FormaLms\lib\Get::sett('knowledgeassistant_provider_test_status', 'not_tested');
        $message = (string)\FormaLms\lib\Get::sett('knowledgeassistant_provider_test_message', '');
        $testedAt = (string)\FormaLms\lib\Get::sett('knowledgeassistant_provider_tested_at', '');
        if ($provider === '' || $model === '' || !$hasKey) {
            $status = 'configuration_missing';
            $message = !$hasKey ? 'Configure an API key before testing the connection.' : 'Configure the provider and model before testing the connection.';
        }
        $labels = ['connected' => 'Connected', 'failed' => 'Connection Failed', 'configuration_missing' => 'Configuration Missing', 'not_tested' => 'Not Tested'];
        return ['provider' => ucfirst($provider ?: 'Not configured'), 'model' => $model ?: 'Not configured', 'api_key_configured' => $hasKey, 'status' => $status, 'status_label' => $labels[$status] ?? 'Not Tested', 'message' => $message, 'tested_at_display' => $testedAt !== '' ? date('M j, Y g:i A', strtotime($testedAt)) : 'Never'];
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
