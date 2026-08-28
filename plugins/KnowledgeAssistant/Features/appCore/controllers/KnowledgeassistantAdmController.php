<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\KnowledgeAssistant\Indexing\KnowledgeChatIndexer;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;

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
        $stats = (new KnowledgeChatChunkRepository())->stats();
        $stats['conversations'] = $this->count('knowledge_chat_conversations');
        $stats['questions'] = $this->count('knowledge_chat_messages', "role = 'user'");
        $stats['helpful'] = $this->count('knowledge_chat_feedback', 'rating = 1');
        $stats['provider_errors'] = $this->count('knowledge_chat_events', "event_type = 'provider_error'");
        $this->render('show', ['stats' => $stats]);
    }

    public function settings()
    {
        $this->requirePermission('manage_settings');
        $this->render('settings', ['settings' => $this->settingsData(), 'csrf' => $this->token()]);
    }

    public function savesettings()
    {
        $this->requirePermission('manage_settings'); $this->verifyToken();
        $allowed = ['enabled', 'provider', 'model', 'max_sources', 'max_tokens', 'history_limit', 'show_sources', 'grounded_mode'];
        foreach ($allowed as $key) {
            if (isset($_POST[$key])) $this->saveSetting('knowledgeassistant_' . $key, trim((string)$_POST[$key]));
        }
        if (trim((string)($_POST['api_key'] ?? '')) !== '') $this->saveSetting('knowledgeassistant_api_key', trim((string)$_POST['api_key']));
        Util::jump_to('index.php?r=adm/knowledgeassistant/settings&saved=1');
    }

    public function index()
    {
        $this->requirePermission('rebuild_index');
        $repo = new KnowledgeChatChunkRepository();
        $this->render('index', ['stats' => $repo->stats(), 'diagnostics' => $repo->diagnostics(), 'repositoryItems' => $this->count('knowledge_items'), 'csrf' => $this->token()]);
    }

    public function rebuild()
    {
        $this->requirePermission('rebuild_index'); $this->verifyToken();
        try { $result = (new KnowledgeChatIndexer())->rebuildIndex(); $this->json(['success' => true, 'data' => $result]); }
        catch (Throwable $e) { $this->json(['success' => false, 'message' => 'The index could not be rebuilt. Check the server log.'], 500); }
    }

    public function analytics()
    {
        $this->requirePermission('view_analytics');
        $stats = ['questions' => $this->count('knowledge_chat_messages', "role = 'user'"), 'unanswered' => $this->count('knowledge_chat_messages', "status = 'unanswered'"), 'helpful' => $this->count('knowledge_chat_feedback', 'rating = 1'), 'unhelpful' => $this->count('knowledge_chat_feedback', 'rating = -1')];
        $query = getDatabaseDriver() === 'mssql'
            ? "SELECT TOP 50 message, created_at FROM knowledge_chat_messages WHERE role = 'user' AND conversation_id IN (SELECT conversation_id FROM knowledge_chat_messages WHERE status = 'unanswered') ORDER BY id DESC"
            : "SELECT message, created_at FROM knowledge_chat_messages WHERE role = 'user' AND conversation_id IN (SELECT conversation_id FROM knowledge_chat_messages WHERE status = 'unanswered') ORDER BY id DESC LIMIT 50";
        $res = sql_query($query);
        $questions = []; if ($res) while ($row = sql_fetch_assoc($res)) $questions[] = $row;
        $this->render('analytics', ['stats' => $stats, 'unanswered' => $questions]);
    }

    private function requirePermission(string $token): void { if (!checkPerm($token, true, 'knowledgeassistant', 'framework')) { http_response_code(403); exit('Access denied.'); } }
    private function count(string $table, string $where = '1=1'): int { $res = sql_query('SELECT COUNT(*) AS total FROM ' . $table . ' WHERE ' . $where); $row = $res ? sql_fetch_assoc($res) : null; return (int)($row['total'] ?? 0); }
    private function settingsData(): array { $keys = ['enabled','provider','model','max_sources','max_tokens','history_limit','show_sources','grounded_mode']; $data = []; foreach ($keys as $key) $data[$key] = \FormaLms\lib\Get::sett('knowledgeassistant_' . $key, ''); return $data; }
    private function saveSetting(string $name, string $value): void { sql_query("UPDATE core_setting SET param_value = '" . sql_escape_string($value) . "' WHERE param_name = '" . sql_escape_string($name) . "'"); }
    private function token(): string { if (empty($_SESSION['knowledgeassistant_csrf'])) $_SESSION['knowledgeassistant_csrf'] = bin2hex(random_bytes(24)); return $_SESSION['knowledgeassistant_csrf']; }
    private function verifyToken(): void { if (!hash_equals((string)($_SESSION['knowledgeassistant_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Invalid request token.'); } }
    private function json(array $payload, int $status = 200): void { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($payload); exit; }
}
