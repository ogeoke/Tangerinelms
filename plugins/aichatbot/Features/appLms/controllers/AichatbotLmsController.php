<?php

defined('IN_FORMA') or exit('Direct access is forbidden');

require_once _plugins_ . '/aichatbot/Features/lib/AichatbotAiService.php';

class AichatbotLmsController extends \LmsController
{
    protected $model;

    protected $aclManager;

    public function init()
    {
        AichatbotAiService::debug();
        $this->model = new AichatbotLms();
        $this->aclManager = \FormaLms\lib\Forma::getAclManager();
    }

    public function viewPath()
    {
        return _plugins_ . '/aichatbot/Features/appLms/views';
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

    public function newchat()
    {
        $userId = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();

        $this->model->createNewConversation($userId);

        echo json_encode(['status' => 'ok']);
        exit;
    }

    public function loadhistory()
    {
        $userId = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();

        $conversationId = $this->model->getOrCreateActiveConversation($userId);

        $messages = $this->model->getConversationMessages($conversationId);

        echo json_encode($messages);
        exit;
    }


    public function send()
    {
        $userId = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $message = trim($_POST['message'] ?? '');

        if (!$message) {
            echo json_encode(['status' => 'error']);
            exit;
        }

        $conversationId = $this->model->getOrCreateActiveConversation($userId);

        $this->model->saveUserMessage($conversationId, $message);

        if (!$this->model->getConversationTitle($conversationId)) {
            $this->generateTitle($conversationId, $message);
        }

        $chunks = AichatbotAiService::searchSimilarChunks($message, 5);

        if (empty($chunks)) {
            $fallback = '<p>I could not find this information in the knowledge repository.</p>';
            $id = $this->model->saveBotMessage($conversationId, $fallback);
            echo json_encode([
                'status' => 'ok',
                'message' => $fallback,
                'message_id' => $id,
                'message_type' => 'ai'
            ]);
            exit;
        }

        $context = '';

        foreach ($chunks as $chunk) {
            $context .= $chunk['content'] . "\n\n";
        }

        $systemPrompt = '
            You are an LMS AI assistant.
            You answer using only internal knowledge provided in the context.
            You must NEVER use external knowledge.
            If the answer is not found in the knowledge, respond exactly with:
            "I could not find this information in the knowledge repository."
            
            Response format rules:
            1. Start with a short <p> summary introduction (1–2 sentences).
            2. Then provide a structured bullet summary using <ul> and <li>.
            3. Highlight important keywords using <strong>.
            4. Keep responses concise and professional.
            5. Do NOT add explanations outside this structure.
            
            HTML rules:
            - Use only <p>, <ul>, <li>, <strong>.
            - Do NOT use markdown.
            - Do NOT use backticks.
            - Do NOT wrap with <html> or <body>.
            - Do NOT use any other HTML tags.
            ';

        $prompt = "Knowledge:\n$context\n\nUser Question:\n$message";

        $aiReply = AichatbotAiService::call($prompt, $systemPrompt, 300, 0.2);

        $aiReply = $this->appendSources($aiReply, $chunks);

        $messageId = $this->model->saveBotMessage($conversationId, $aiReply);

        $this->model->logQuery($userId, $conversationId, $messageId, $message, $aiReply, $chunks);

        echo json_encode([
            'status' => 'ok',
            'message' => $aiReply,
            'message_id' => $messageId,
            'message_type' => 'ai'
        ]);
        exit;
    }


    public function listconversations()
    {
        $userId = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        echo json_encode($this->model->getUserConversations($userId));
        exit;
    }

    public function loadconversation()
    {
        $userId = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $conversationId = (int)($_GET['id'] ?? 0);

        if (!$conversationId) {
            echo json_encode([]);
            exit;
        }

        if (!$this->model->userOwnsConversation($userId, $conversationId)) {
            echo json_encode([]);
            exit;
        }

        $messages = $this->model->getConversationMessages($conversationId);

        echo json_encode($messages);
        exit;
    }

    public function activateconversation()
    {
        $userId = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $conversationId = (int)($_POST['id'] ?? 0);

        if (!$this->model->setActiveConversation($userId, $conversationId)) {
            echo json_encode(['status' => 'error']);
            exit;
        }

        echo json_encode([
            'status' => 'ok',
            'messages' => $this->model->getConversationMessages($conversationId)
        ]);

        exit;
    }

    public function clearhistory()
    {
        $userId = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $this->model->archiveAllUserConversations($userId);
        echo json_encode(['status' => 'ok']);
        exit;
    }


    public function rate()
    {
        $id = (int)($_POST['id'] ?? 0);
        $rating = (int)($_POST['rating'] ?? -1);

        if ($id && ($rating === 0 || $rating === 1)) {
            $this->model->updateRating($id, $rating);
        }

        echo json_encode(['status' => 'ok']);
        exit;
    }

    private function appendSources(string $reply, array $chunks): string
    {
        $fallback = 'I could not find this information in the knowledge repository';
        if (stripos($reply, $fallback) !== false) {
            return $reply;
        }

        $sources = [];

        foreach ($chunks as $chunk) {
            $meta = $chunk['metadata'] ?? [];

            if (!empty($meta['title'])) {
                $title = trim($meta['title']);

                // Use title as unique key to avoid duplicates
                $sources[$title] = $title;
            }
        }

        if (!empty($sources)) {
            $reply .= '<p><strong>Sources:</strong></p><ul>';

            foreach ($sources as $title) {
                $reply .= '<li><strong>' . htmlspecialchars($title) . '</strong></li>';
            }

            $reply .= '</ul>';
        }

        return $reply;
    }
    private function appendSources_old(string $reply, array $chunks): string
    {
        $fallback = 'I could not find this information in the knowledge repository';
        if (stripos($reply, $fallback) !== false) {
            return $reply;
        }

        $sources = [];

        foreach ($chunks as $chunk) {
            $meta = $chunk['metadata'] ?? [];
            if (!empty($meta['title'])) {

                $sources[] = [
                    'title' => $meta['title'],
                    'section' => $meta['section'] ?? null
                ];
            }
        }

        $sources = array_unique($sources, SORT_REGULAR);
        if (!empty($sources)) {
            $reply .= '<p><strong>Sources:</strong></p><ul>';
            foreach ($sources as $source) {
                $reply .= '<li>';
                $reply .= '<strong>' . htmlspecialchars($source['title']) . '</strong>';
                if (!empty($source['section'])) {
                    $reply .= ' — ' . htmlspecialchars($source['section']);
                }
                $reply .= '</li>';
            }
            $reply .= '</ul>';
        }

        return $reply;
    }

    private function generateTitle(int $conversationId, string $message): void
    {
        $prompt = "Generate a short 4-6 word professional title.\n\n$message";

        $title = AichatbotAiService::call(
            $prompt,
            'You generate short professional conversation titles.',
            20,
            0.3
        );

        $this->model->setConversationTitle($conversationId, trim($title));
    }

    public function knowledgesources()
    {
        $sources = $this->model->getIndexedDocuments();

        echo json_encode([
            'status' => 'ok',
            'sources' => $sources
        ]);
        exit;
    }


}
