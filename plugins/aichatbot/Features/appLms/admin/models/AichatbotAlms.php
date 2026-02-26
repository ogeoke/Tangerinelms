<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _plugins_ . '/aichatbot/Features/lib/AichatbotAiService.php';
require_once _plugins_ . '/aichatbot/Features/lib/AichatbotDocumentProcessor.php';

class AichatbotAlms extends Model
{
    private $aclManager;

    public function __construct()
    {
        parent::__construct();
        $this->aclManager = \FormaLms\lib\Forma::getAclManager();
    }

    public function getPerm()
    {
        return [
            "view" => "standard/view.png",
            "add" => "",
            "mod" => "",
            "del" => "",
        ];
    }

    public function uploadDocument(array $post, array $files): int
    {
        if (empty($files['document']['name'])) {
            throw new Exception('Please select a document.');
        }

        $title = trim($post['title'] ?? '');

        if (!$title) {
            throw new Exception('Document title required.');
        }

        $file = $files['document'];
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        $allowed = ['pdf', 'doc', 'docx', 'txt', 'html', 'ppt', 'pptx', 'scorm'];

        if (!in_array($extension, $allowed)) {
            throw new Exception('Unsupported file type.');
        }

        $uploadDir = _base_ . '/files/aichatbot/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $filename = time() . '_' . basename($file['name']);
        $path = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $path)) {
            throw new Exception('File upload failed.');
        }

        $insert = sql_query("
            INSERT INTO ai_documents (title, file_path, type, status)
            VALUES (
                '" . sanitizeData($title) . "',
                '" . sanitizeData($filename) . "',
                '" . sanitizeData($extension) . "',
                'processing'
            )
        ");

        if (!$insert) {
            throw new Exception('Database insert failed.');
        }

        $documentId = sql_insert_id();

        try {

            AichatbotDocumentProcessor::process($documentId);

        } catch (Exception $e) {

            sql_query("
                UPDATE ai_documents 
                SET status = 'failed'
                WHERE id = $documentId
            ");

            throw new Exception('Document uploaded but indexing failed.');
        }

        return $documentId;
    }

    public function getDocuments(): array
    {
        $res = sql_query("
        SELECT id, title, type, status, created_at
            FROM ai_documents
        WHERE (type IS NULL OR type != 'system')
            ORDER BY id DESC
        ");

        $list = [];

        while ($row = sql_fetch_assoc($res)) {
            $list[] = $row;
        }

        return $list;
    }

    public function getStats(): array
    {
        $stats = [];

        $stats['documents'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_documents WHERE type !='system' ")
        )[0];

        $stats['chunks'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_chunks")
        )[0];

        $stats['conversations'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_conversations")
        )[0];

        $stats['active_conversations'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_conversations WHERE status = 'active'")
        )[0];

        $stats['faqs'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_faqs WHERE status = 'published'")
        )[0];

        return $stats;
    }




    public function getRecentMessages(): array
    {
        $list = [];

        $res = sql_query("
        SELECT 
            m.sender,
            m.message,
            m.created_at,
            c.user_id
        FROM ai_messages m
        JOIN ai_conversations c 
            ON m.conversation_id = c.id
        ORDER BY m.id DESC
        LIMIT 20
        ");

        while ($row = sql_fetch_assoc($res)) {
            $userid = $row['user_id'];
            $user = $this->aclManager->getUser($userid, false, true);
            if ($user) {
                $username = $this->aclManager->relativeId($user['userid']);
                $row['username'] = $username;
            }
            $list[] = $row;
        }

        return $list;
    }

    public function getFaqs(): array
    {
        $res = sql_query("
        SELECT id, question, status, created_at
        FROM ai_faqs
        ORDER BY id DESC
    ");

        $list = [];

        while ($row = sql_fetch_assoc($res)) {
            $list[] = $row;
        }

        return $list;
    }

    public function getFaqsPaginated(int $limit, int $offset, string $q = '', string $status = ''): array
    {
        $where = "WHERE 1=1";

        if ($q !== '') {
            $qSafe = sanitizeData($q);
            $where .= " AND question LIKE '%$qSafe%'";
        }

        if ($status !== '') {
            $statusSafe = sanitizeData($status);
            $where .= " AND status = '$statusSafe'";
        }

        // Total count
        $totalRow = sql_fetch_row(sql_query("SELECT COUNT(*) FROM ai_faqs $where"));
        $total = (int)$totalRow[0];

        $res = sql_query("
            SELECT id, question, status, index_status, created_at
            FROM ai_faqs $where
            ORDER BY id DESC " . sql_get_limit($limit, $offset, true)
        );

        $rows = [];

        while ($row = sql_fetch_assoc($res)) {
            $rows[] = $row;
        }

        return [
            'rows' => $rows,
            'total' => $total
        ];
    }

    public function deleteDocument(int $id): void
    {
        $doc = sql_fetch_assoc(sql_query("
            SELECT file_path FROM ai_documents WHERE id = $id
        "));

        if ($doc) {
            $filePath = _base_ . '/files/aichatbot/' . $doc['file_path'];
            if (file_exists($filePath)) unlink($filePath);
        }

        $this->deleteChunks('document', $id);

        sql_query("DELETE FROM ai_documents WHERE id=$id");
    }

    public function indexFaq(int $faqId): void
    {
        $faq = $this->getFaqById($faqId);
        if (!$faq || $faq['status'] !== 'published') return;

        $this->deleteChunks('faq', $faqId);

        $content = $faq['question'] . "\n\n" . $faq['answer'];

        $embedding = AichatbotAiService::generateEmbedding($content);

        sql_query("
            INSERT INTO ai_chunks (source_type,source_id,content,embedding,metadata)
            VALUES (
                'faq',
                $faqId,
                '" . sanitizeData($content) . "',
                '" . sanitizeData(json_encode($embedding)) . "',
                '" . sanitizeData(json_encode([
                'title' => 'FAQ',
                'section' => $faq['question'],
                'type' => 'faq',
                'created_at' => date('Y-m-d H:i:s')
            ])) . "'
            )
        ");
    }

    public function deleteChunks(string $type, int $id): void
    {
        sql_query("
        DELETE FROM ai_chunks
        WHERE source_type = '" . sanitizeData($type) . "'
        AND source_id = $id
    ");
    }

    private function splitIntoChunks(string $text, int $size = 1000): array
    {
        $chunks = [];
        $length = strlen($text);

        for ($i = 0; $i < $length; $i += $size) {
            $chunks[] = substr($text, $i, $size);
        }

        return $chunks;
    }

    public function getFaqById(int $id): ?array
    {
        return sql_fetch_assoc(sql_query("
            SELECT * FROM ai_faqs WHERE id = $id
        ")) ?: null;
    }

    public function createFaq(string $question, string $answer, string $status): int
    {
        sql_query("
        INSERT INTO ai_faqs (question, answer, status)
        VALUES (
            '" . sanitizeData($question) . "',
            '" . sanitizeData($answer) . "',
            '" . sanitizeData($status) . "'
        )
    ");

        return sql_insert_id();
    }

    public function updateFaq(int $id, string $question, string $answer, string $status): void
    {
        $currentDate = date('Y-m-d H:i:s');
        sql_query("
        UPDATE ai_faqs
        SET question = '" . sanitizeData($question) . "',
            answer   = '" . sanitizeData($answer) . "',
            status   = '" . sanitizeData($status) . "',
            updated_at = '$currentDate'
        WHERE id = $id
    ");
    }

    public function toggleFaqStatus(int $id): string
    {
        $currentDate = date('Y-m-d H:i:s');
        $row = sql_fetch_row(sql_query("SELECT status FROM ai_faqs WHERE id = $id"));

        if (!$row) return 'draft';

        $newStatus = ($row[0] === 'published') ? 'draft' : 'published';

        sql_query("
            UPDATE ai_faqs SET status = '$newStatus', updated_at = '$currentDate' WHERE id = $id
        ");

        return $newStatus;
    }

    public function deleteFaq(int $id): void
    {
        $this->deleteChunks('faq', $id);
        sql_query("DELETE FROM ai_faqs WHERE id=$id");
    }

    public function reindexFaq(int $faqId): void
    {
        $faq = $this->getFaqById($faqId);
        if (!$faq || $faq['status'] !== 'published') return;

        $this->deleteChunks('faq', $faqId);

        $content = $faq['question'] . "\n\n" . $faq['answer'];

        $embedding = AichatbotAiService::generateEmbedding($content);

        sql_query("
        INSERT INTO ai_chunks (source_type,source_id,content,embedding,metadata)
        VALUES (
            'faq',
            $faqId,
            '" . sanitizeData($content) . "',
            '" . sanitizeData(json_encode($embedding)) . "',
            '" . sanitizeData(json_encode([
                'title' => 'FAQ',
                'section' => $faq['question'],
                'type' => 'faq',
                'created_at' => date('Y-m-d H:i:s')
            ])) . "'
        )
    ");
    }

    public function getQueryLogs(int $limit = 100): array
    {

        $res = sql_query("
        SELECT q.*,
               u.userid AS username
        FROM ai_query_logs q
        LEFT JOIN core_user u ON u.idst = q.user_id
        ORDER BY q.id DESC
        LIMIT " . (int)$limit
        );

        $rows = [];

        while ($row = sql_fetch_assoc($res)) {
            $row['username'] = $this->aclManager->relativeId($row['username']);
            $rows[] = $row;
        }

        return $rows;
    }

    public function getRecentQueryLogs(int $limit = 20): array
    {
        $res = sql_query("
        SELECT q.id,
               q.query,
               q.rating,
               q.created_at,
               u.userid AS username
        FROM ai_query_logs q
        LEFT JOIN core_user u ON u.idst = q.user_id
        ORDER BY q.id DESC
        LIMIT " . (int)$limit
        );

        $rows = [];

        while ($row = sql_fetch_assoc($res)) {
            $row['username'] = $this->aclManager->relativeId($row['username']);
            $rows[] = $row;
        }

        return $rows;
    }

    public function getQueryLogsPaginated(int $limit, int $offset): array
    {
        $total = sql_fetch_assoc(sql_query("SELECT COUNT(*) as total FROM ai_query_logs"))['total'];

        $res = sql_query("
            SELECT 
                q.*,
                m.rating,
                u.userid AS username
            FROM ai_query_logs q
            LEFT JOIN ai_messages m ON m.id = q.message_id
            LEFT JOIN core_user u ON u.idst = q.user_id
            ORDER BY q.id DESC
            LIMIT " . (int)$limit . "
            OFFSET " . (int)$offset
        );

        $rows = [];

        while ($row = sql_fetch_assoc($res)) {

            if (!empty($row['username'])) {
                $row['username'] = $this->aclManager->relativeId($row['username']);
            }

            $rows[] = $row;
        }

        return [
            'rows' => $rows,
            'total' => (int)$total
        ];
    }

    public function getQueryAnalytics(): array
    {
        $total = sql_fetch_assoc(sql_query("SELECT COUNT(*) AS total FROM ai_query_logs"))['total'];

        $today = sql_fetch_assoc(sql_query("SELECT COUNT(*) AS total FROM ai_query_logs WHERE DATE(created_at) = CURDATE()"))['total'];

        $helpful = sql_fetch_assoc(sql_query("SELECT COUNT(*) AS total FROM ai_query_logs WHERE rating = 1"))['total'];

        $notHelpful = sql_fetch_assoc(sql_query("SELECT COUNT(*) AS total FROM ai_query_logs WHERE rating = 0"))['total'];

        $fallbacks = sql_fetch_assoc(sql_query("SELECT COUNT(*) AS total FROM ai_query_logs WHERE response LIKE '%I could not find this information%'"))['total'];

        $topUsersRes = sql_query("SELECT u.userid, COUNT(*) AS total FROM ai_query_logs q LEFT JOIN core_user u ON u.idst = q.user_id GROUP BY q.user_id ORDER BY total DESC LIMIT 5");

        $topUsers = [];
        while ($row = sql_fetch_assoc($topUsersRes)) {
            $topUsers[] = $row;
        }

        return [
            'total_queries' => $total,
            'today_queries' => $today,
            'helpful' => $helpful,
            'not_helpful' => $notHelpful,
            'fallbacks' => $fallbacks,
            'top_users' => $topUsers
        ];
    }

}
