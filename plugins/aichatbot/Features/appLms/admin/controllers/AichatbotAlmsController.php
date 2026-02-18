<?php

defined('IN_FORMA') or exit('Direct access is forbidden');

require_once _plugins_ . '/aichatbot/Features/lib/AichatbotAiService.php';

class AichatbotAlmsController extends \AlmsController
{
    public const mod_name = 'aichatbot';

    protected $model;

    public function init()
    {
        $this->model = new AichatbotAlms();
    }

    public function viewPath()
    {
        return _plugins_ . '/aichatbot/Features/appLms/admin/views';
    }

    public function show()
    {
        $stats = $this->model->getStats();
        $recent = $this->model->getRecentMessages();

        $config = AichatbotAiService::getConfig();

        $ai_model = $config['model'];
        $ai_endpoint = $config['endpoint'];

        $ai_connected = false;

        if ($ai_model && $ai_endpoint) {
            $ai_connected = AichatbotAiService::testConnection();
        }

        $this->render('dashboard', [
            'stats' => $stats,
            'recent' => $recent,
            'ai_model' => $ai_model,
            'ai_endpoint' => $ai_endpoint,
            'ai_connected' => $ai_connected
        ]);
    }

    public function documents()
    {
        $documents = $this->model->getDocuments();

        $this->render('documents', [
            'documents' => $documents
        ]);
    }

    public function upload()
    {
        if (empty($_FILES['document']['name'])) {
            Notification::warning(
                'Please select a document to upload.',
                'No File Selected'
            );

            \Util::jump_to('index.php?r=alms/aichatbot/documents');
        }

        $title = trim($_POST['title'] ?? '');
        $file = $_FILES['document'];

        if (empty($title)) {
            Notification::warning(
                'Document title is required.',
                'Missing Title'
            );
            \Util::jump_to('index.php?r=alms/aichatbot/documents');
        }

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        $allowed = ['pdf', 'doc', 'docx', 'txt', 'html', 'ppt', 'pptx', 'scorm'];

        if (!in_array($extension, $allowed)) {
            Notification::error(
                'Unsupported file type.',
                'Invalid File Type'
            );
            \Util::jump_to('index.php?r=alms/aichatbot/documents');
        }

        $uploadDir = _base_ . '/files/aichatbot/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $filename = time() . '_' . basename($file['name']);
        $path = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $path)) {

            Notification::error(
                'File upload failed. Please check folder permissions.',
                'Upload Failed'
            );

            \Util::jump_to('index.php?r=alms/aichatbot/documents');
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
            Notification::error(
                'Document uploaded but database insert failed.',
                'Database Error'
            );

            \Util::jump_to('index.php?r=alms/aichatbot/documents');
        }

        $documentId = sql_insert_id();

        /* ============================
           AUTO TRIGGER CHUNKING
        ============================ */

        require_once _plugins_ . '/aichatbot/Features/lib/AichatbotDocumentProcessor.php';

        try {
            AichatbotDocumentProcessor::process($documentId);

            Notification::success(
                'Document uploaded and indexed successfully.',
                'Upload Complete'
            );
        } catch (Exception $e) {

            sql_query("
            UPDATE ai_documents 
            SET status = 'failed'
            WHERE id = $documentId
        ");

            Notification::error(
                'Document uploaded but indexing failed.',
                'Indexing Error'
            );
        }

        \Util::jump_to('index.php?r=alms/aichatbot/documents');
    }

    public function delete()
    {
        $id = (int)($_GET['id'] ?? 0);

        if (!$id) {
            Notification::error('Invalid document ID.', 'Delete Failed');
            \Util::jump_to('index.php?r=alms/aichatbot/documents');
        }

        // Fetch document
        $doc = sql_fetch_assoc(sql_query("
        SELECT file_path 
        FROM ai_documents 
        WHERE id = $id
        LIMIT 1
    "));

        if (!$doc) {
            Notification::error('Document not found.', 'Delete Failed');
            \Util::jump_to('index.php?r=alms/aichatbot/documents');
        }

        $filePath = _base_ . '/files/aichatbot/' . $doc['file_path'];

        // Delete physical file
        if (file_exists($filePath)) {
            if (!unlink($filePath)) {
                Notification::warning(
                    'Document removed from database but file could not be deleted.',
                    'Partial Delete'
                );
            }
        }

        // Delete chunks first (avoid orphaned embeddings)
        sql_query("DELETE FROM ai_chunks WHERE document_id = $id");

        // Delete document record
        sql_query("DELETE FROM ai_documents WHERE id = $id");

        Notification::success(
            'Document and all associated chunks deleted successfully.',
            'Delete Successful'
        );

        \Util::jump_to('index.php?r=alms/aichatbot/documents');
    }

    public function settings()
    {
        $this->render('settings', []);
    }
}
