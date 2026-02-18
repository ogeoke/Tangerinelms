<?php

defined('IN_FORMA') or exit('Direct access is forbidden');

require_once _plugins_ . '/aichatbot/Features/lib/AichatbotAiService.php';

class AichatbotLmsController extends \LmsController
{
    protected $model;

    protected $debug = false;

    protected $aclManager;

    public function init()
    {
        if ($this->debug) {
            ini_set('display_errors', 1);
            ini_set('display_startup_errors', 1);
            error_reporting(E_ALL);
        }
        $this->model = new AichatbotLms();
        $this->aclManager = \FormaLms\lib\Forma::getAclManager();
    }
    public function viewPath()
    {
        return _plugins_ . '/aichatbot/Features/appLms/views';
    }
    public function chat()
    {
        $this->render('chat',[]);
    }

    public function getwidget()
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();

        $firstName = 'there';

        if (!empty($user->getFirstName())) {
            $firstName = $user->getFirstName();
        } elseif (!empty($user->getUserId())) {
            $firstName = $this->aclManager->relativeId($user->getUserId());
        }

        $hour = date('H');

        if ($hour < 12) {
            $greeting = 'Good morning';
        } elseif ($hour < 18) {
            $greeting = 'Good afternoon';
        } else {
            $greeting = 'Good evening';
        }

        echo $this->render('aichatbot-widget', [
            'firstName' => $firstName,
            'greeting'  => $greeting
        ],true);
        exit();
    }

    public function loadhistory()
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = (int)$user->getIdSt();

        $conversationId = $this->getOrCreateConversationId($userId);

        $messages = [];

        $res = sql_query("SELECT sender, message FROM ai_messages WHERE conversation_id = $conversationId ORDER BY id ASC LIMIT 20");

        while ($row = sql_fetch_assoc($res)) {
            $messages[] = $row;
        }

        echo json_encode($messages);
        exit;
    }

    public function send()
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = (int)$user->getIdSt();

        $message = trim($_POST['message'] ?? '');

        if (!$message) {
            echo json_encode(['status' => 'error']);
            exit;
        }

        $conversationId = $this->getOrCreateConversationId($userId);

        // Save user message
        sql_query("INSERT INTO ai_messages (conversation_id, sender, message) VALUES ($conversationId, 'user', '" . sanitizeData($message) . "')");

        // 🔥 Generate title if needed
        $this->ensureConversationHasTitle($conversationId, $message);

        // Placeholder AI reply
        $aiReply = "AI processing not yet connected.";

        sql_query("INSERT INTO ai_messages (conversation_id, sender, message) VALUES ($conversationId, 'bot', '" . sanitizeData($aiReply) . "')");

        echo json_encode([
            'status' => 'ok',
            'message' => $aiReply
        ]);

        exit;
    }

    private function getOrCreateConversationId(int $userId): int
    {
        $conv = sql_fetch_row(sql_query("SELECT id FROM ai_conversations WHERE user_id = $userId AND status = 'active' ORDER BY id DESC LIMIT 1"));

        if (!$conv) {
            sql_query("INSERT INTO ai_conversations (user_id) VALUES ($userId)");

            $conversationId = sql_insert_id();

            $initialMessage = "Ask me anything from the knowledge repository.";

            sql_query("INSERT INTO ai_messages (conversation_id, sender, message) VALUES ($conversationId, 'bot', '" . sanitizeData($initialMessage) . "')");

            return (int)$conversationId;
        }

        return (int)$conv[0];
    }

    public function newchat()
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = (int)$user->getIdSt();

        sql_query("UPDATE ai_conversations SET status = 'archived' WHERE user_id = $userId AND status = 'active'");

        sql_query("INSERT INTO ai_conversations (user_id) VALUES ($userId)");

        $conversationId = sql_insert_id();

        $initialMessage = "Ask me anything from the knowledge repository.";

        sql_query("
            INSERT INTO ai_messages (conversation_id, sender, message)
            VALUES ($conversationId, 'bot', '" . sanitizeData($initialMessage) . "')
        ");

        echo json_encode(['status' => 'ok']);
        exit;
    }

    public function listconversations()
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = (int)$user->getIdSt();

        $res = sql_query("
            SELECT id, title, created_at FROM ai_conversations WHERE user_id = $userId ORDER BY id DESC LIMIT 20");

        $list = [];

        while ($row = sql_fetch_assoc($res)) {
            $list[] = [
                'id' => $row['id'],
                'title' => $row['title'] ?: 'Untitled Chat'
            ];
        }

        echo json_encode($list);
        exit;
    }

    public function loadconversation()
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        $userId = (int)$user->getIdSt();

        $conversationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

        if (!$conversationId) {
            echo json_encode([]);
            exit;
        }

        // Security check
        $check = sql_fetch_row(sql_query("
        SELECT id
        FROM ai_conversations
        WHERE id = $conversationId
        AND user_id = $userId
        LIMIT 1
    "));

        if (!$check) {
            echo json_encode([]);
            exit;
        }

        $messages = [];

        $res = sql_query("
        SELECT sender, message
        FROM ai_messages
        WHERE conversation_id = $conversationId
        ORDER BY id ASC
    ");

        while ($row = sql_fetch_assoc($res)) {
            $messages[] = $row;
        }

        echo json_encode($messages);
        exit;
    }

    /* =========================================================
       TITLE GENERATION LOGIC
    ========================================================= */

    private function ensureConversationHasTitle(int $conversationId, string $message): void
    {
        $titleCheck = sql_fetch_row(sql_query("
            SELECT title
            FROM ai_conversations
            WHERE id = $conversationId
            LIMIT 1
        "));

        if (!empty($titleCheck[0])) {
            return;
        }

        // Choose your strategy:
        //$generatedTitle = $this->generateSimpleTitle($message);
        $generatedTitle = $this->generateAiTitle($message);

        sql_query("
            UPDATE ai_conversations
            SET title = '" . sanitizeData($generatedTitle) . "'
            WHERE id = $conversationId
        ");
    }

    private function generateSimpleTitle(string $message): string
    {
        $clean = strip_tags($message);
        $clean = trim($clean);

        if (strlen($clean) > 50) {
            $clean = substr($clean, 0, 50) . '...';
        }

        return ucfirst($clean);
    }

    private function generateAiTitle(string $message): string
    {
        $prompt = "
    Generate a short 4-6 word professional title for this conversation.
    Return only the title.

    Message:
    \"$message\"
    ";

        $response = AichatbotAiService::call(
            $prompt,
            'You generate short professional conversation titles.',
            20,
            0.3
        );


        return trim($response);
    }
}
