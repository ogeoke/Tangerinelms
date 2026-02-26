<?php

defined('IN_FORMA') or exit('Direct access is forbidden');

require_once _plugins_ . '/aichatbot/Features/lib/AichatbotAiService.php';
require_once _plugins_ . '/aichatbot/Features/lib/AichatbotDocumentProcessor.php';

class AichatbotAlmsController extends \AlmsController
{
    public const mod_name = 'aichatbot';

    protected $model;

    public function init()
    {
        AichatbotAiService::debug();
        $this->model = new AichatbotAlms();
    }

    public function viewPath()
    {
        return _plugins_ . '/aichatbot/Features/appLms/admin/views';
    }

    public function show()
    {
        $stats = $this->model->getStats();
        //$recent = $this->model->getRecentMessages();
        $recent = $this->model->getRecentQueryLogs(20);

        $config = AichatbotAiService::getConfig();

        $ai_connected = false;
        if ($config['model'] && $config['endpoint']) {
            $ai_connected = AichatbotAiService::testConnection();
        }

        $this->render('dashboard', [
            'stats' => $stats,
            'recent' => $recent,
            'ai_model' => $config['model'],
            'ai_endpoint' => $config['endpoint'],
            'ai_connected' => $ai_connected
        ]);
    }


    public function settings()
    {
        $config = AichatbotAiService::getConfig();

        $this->render('settings', [
            'api_key'  => $config['api_key'] ?? '',
            'endpoint' => $config['endpoint'] ?? '',
            'model'    => $config['model'] ?? ''
        ]);
    }

    public function savesettings()
    {
        $endpoint = trim($_POST['option']['aichatbot_api_endpoint'] ?? '');
        $modelName = trim($_POST['option']['aichatbot_model'] ?? '');
        
        if (!$endpoint || !$modelName) {
            Notification::warning('Endpoint and model are required.', 'Validation Error');
            \Util::jump_to('index.php?r=alms/aichatbot/settings');
        }

        $row = sql_fetch_assoc(sql_query("
            SELECT regroup 
            FROM core_setting 
            WHERE pack = 'aichatbot' LIMIT 1
        "));

        if (!$row || empty($row['regroup'])) {
            Notification::error('Settings configuration not found.', 'System Error');
            \Util::jump_to('index.php?r=alms/aichatbot/settings');
        }

        $regroup = $row['regroup'];

        $settingAdm = new SettingAdm();
        $result = $settingAdm->saveElement($regroup);

        if (!$result) {
            Notification::error('Failed to save settings.', 'Save Error');
            \Util::jump_to('index.php?r=alms/aichatbot/settings');
        }

        Notification::success('AI settings saved successfully.', 'Success');
        \Util::jump_to('index.php?r=alms/aichatbot/settings');
    }

    public function testconnection()
    {
        try {
            $connected = AichatbotAiService::testConnection();

            if ($connected) {
                Notification::success('Connection successful.', 'AI Connected');
            } else {
                Notification::error('Connection failed.', 'AI Error');
            }

        } catch (Exception $e) {
            Notification::error($e->getMessage(), 'Connection Error');
        }

        \Util::jump_to('index.php?r=alms/aichatbot/settings');
    }

    public function documents()
    {
        $this->render('documents', [
            'documents' => $this->model->getDocuments()
        ]);
    }

    public function upload()
    {
        try {

            $documentId = $this->model->uploadDocument($_POST, $_FILES);

            Notification::success('Document uploaded and indexed successfully.', 'Success');

        } catch (Exception $e) {

            Notification::error($e->getMessage(), 'Upload Error');
        }

        \Util::jump_to('index.php?r=alms/aichatbot/documents');
    }

    public function delete()
    {
        $id = (int)($_GET['id'] ?? 0);

        if (!$id) {
            Notification::warning('Invalid document.', 'Warning');
            \Util::jump_to('index.php?r=alms/aichatbot/documents');
        }

        $this->model->deleteDocument($id);

        Notification::success('Document deleted successfully.', 'Success');
        \Util::jump_to('index.php?r=alms/aichatbot/documents');
    }

    public function reindex()
    {
        $documentId = (int)($_GET['id'] ?? 0);

        if (!$documentId) {
            Notification::warning('Invalid document ID.', 'Warning');
            \Util::jump_to('index.php?r=alms/aichatbot/documents');
        }

        try {
            AichatbotDocumentProcessor::process($documentId);
            Notification::success('Document reindexed successfully.', 'Success');
        } catch (Exception $e) {
            Notification::error('Reindex failed: ' . $e->getMessage(), 'Error');
        }

        \Util::jump_to('index.php?r=alms/aichatbot/documents');
    }


    public function faqs()
    {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        $q = trim($_GET['q'] ?? '');
        $status = trim($_GET['status'] ?? '');

        $data = $this->model->getFaqsPaginated($limit, $offset, $q, $status);

        $this->render('faqs', [
            'faqs' => $data['rows'],
            'total' => $data['total'],
            'page' => $page,
            'limit' => $limit,
            'totalPages' => ceil($data['total'] / $limit),
            'q' => $q,
            'status' => $status
        ]);
    }

    public function faqcreate()
    {
        $this->render('faq_form', ['faq' => null]);
    }

    public function faqedit()
    {
        $id = (int)($_GET['id'] ?? 0);

        if (!$id) {
            Notification::warning('Invalid FAQ.', 'Warning');
            \Util::jump_to('index.php?r=alms/aichatbot/faqs');
        }

        $faq = $this->model->getFaqById($id);

        if (!$faq) {
            Notification::error('FAQ not found.', 'Error');
            \Util::jump_to('index.php?r=alms/aichatbot/faqs');
        }

        $this->render('faq_form', [
            'faq' => $faq
        ]);
    }

    public function faqsavesubmit()
    {
        $id = (int)($_POST['id'] ?? 0);
        $question = trim($_POST['question'] ?? '');
        $answer = trim($_POST['answer'] ?? '');
        $status = $_POST['status'] ?? 'draft';

        if (!$question || !$answer) {
            Notification::warning('Question and Answer are required.', 'Validation Error');
            \Util::jump_to('index.php?r=alms/aichatbot/faqs');
        }

        if ($id) {
            $this->model->updateFaq($id, $question, $answer, $status);
            Notification::success('FAQ updated successfully.', 'Success');
        } else {
            $id = $this->model->createFaq($question, $answer, $status);
            Notification::success('FAQ created successfully.', 'Success');
        }

        if ($status === 'published') {
            $this->model->indexFaq($id);
        } else {
            $this->model->deleteChunks('faq', $id);
        }

        \Util::jump_to('index.php?r=alms/aichatbot/faqs');
    }

    public function faqtoggle()
    {
        $id = (int)($_GET['id'] ?? 0);

        if (!$id) {
            Notification::warning('Invalid FAQ.', 'Warning');
            \Util::jump_to('index.php?r=alms/aichatbot/faqs');
        }

        $newStatus = $this->model->toggleFaqStatus($id);

        if ($newStatus === 'published') {
            $this->model->indexFaq($id);
            Notification::success('FAQ published and indexed.', 'Success');
        } else {
            $this->model->deleteChunks('faq', $id);
            sql_query("UPDATE ai_faqs SET index_status = 'not_indexed'WHERE id = $id");
            Notification::success('FAQ moved to draft.', 'Success');
        }

        \Util::jump_to('index.php?r=alms/aichatbot/faqs');
    }


    public function faqdelete()
    {
        $id = (int)($_GET['id'] ?? 0);

        if (!$id) {
            Notification::warning('Invalid FAQ.', 'Warning');
            \Util::jump_to('index.php?r=alms/aichatbot/faqs');
        }

        $this->model->deleteFaq($id);
        $this->model->deleteChunks('faq', $id);

        Notification::success('FAQ deleted successfully.', 'Success');
        \Util::jump_to('index.php?r=alms/aichatbot/faqs');
    }

    public function faqbulk()
    {
        $action = $_POST['bulk_action'] ?? '';
        $ids = $_POST['ids'] ?? [];

        if (empty($action) || empty($ids) || !is_array($ids)) {
            Notification::warning('No FAQs selected.', 'Warning');
            \Util::jump_to('index.php?r=alms/aichatbot/faqs');
        }

        foreach ($ids as $id) {
            $id = (int)$id;

            if (!$id) continue;

            switch ($action) {

                case 'publish':
                    $this->model->updateFaqStatus($id, 'published');
                    $this->model->reindexFaq($id);
                    break;

                case 'draft':
                    $this->model->updateFaqStatus($id, 'draft');
                    $this->model->deleteChunks('faq', $id);
                    break;

                case 'delete':
                    $this->model->deleteFaq($id);
                    $this->model->deleteChunks('faq', $id);
                    break;
            }
        }

        Notification::success('Bulk action applied successfully.', 'Success');
        \Util::jump_to('index.php?r=alms/aichatbot/faqs');
    }

    public function faqreindex()
    {
        $id = (int)($_GET['id'] ?? 0);

        if (!$id) {
            Notification::warning('Invalid FAQ.', 'Warning');
            \Util::jump_to('index.php?r=alms/aichatbot/faqs');
        }

        $this->model->reindexFaq($id);

        Notification::success('FAQ reindexed successfully.', 'Success');
        \Util::jump_to('index.php?r=alms/aichatbot/faqs');
    }

    public function querylogs()
    {
        $page  = max(1, (int)($_GET['page'] ?? 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        $data = $this->model->getQueryLogsPaginated($limit, $offset);
        $stats = $this->model->getQueryAnalytics();

        //logDebugData($data,'',true);
        $this->render('query_logs', [
            'logs'       => $data['rows'],
            'total'      => $data['total'],
            'page'       => $page,
            'limit'      => $limit,
            'totalPages' => ceil($data['total'] / $limit),
            'stats'      => $stats
        ]);
    }

}
