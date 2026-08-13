<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2022 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

require_once dirname(__FILE__) . '/../../../../lib/TicketAuditLogger.php';

class SupportdeskAlmsController extends AlmsController
{
    protected Services_JSON $json;
    protected SupportdeskAlms $model;
    protected $queryString;
    protected $requestObj;

    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        $this->model = new SupportdeskAlms();
        $this->json = new Services_JSON();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();

        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/SupportDesk/Features/appLms/admin/views/supportdesk/supportdesk.css?v=' . time();
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/SupportDesk/Features/appLms/admin/views/supportdesk/supportdesk.js?v=' . time();

        Util::get_css(\FormaLms\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/bootstrap-icons/font/bootstrap-icons.min.css', true, true);
        Util::get_js(\FormaLms\lib\Get::rel_path('base') . '/plugins/SupportDesk/Features/appLms/admin/views/supportdesk/showmore.js?v=' . time(), true, true);
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
        Util::get_js(\FormaLms\lib\Get::rel_path('base').'/templates/modern/assets/vendor_components/jquery.peity/jquery.peity.js', true, true);
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/SupportDesk/Features/appLms/admin/views';
    }

    private function handleMessages(): void
    {
        $msg = \FormaLms\lib\Get::req('res', DOTY_ALPHANUM, '');

        switch (strtolower($msg)) {
            case 'ok':
                \UIFeedback::info(\Lang::t('_OPERATION_SUCCESS', 'standard'));
                break;
            case 'err':
                \UIFeedback::error(\Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            case 'no_cat':
                \UIFeedback::error('Ticket category is required');
                break;
            case 'no_subj':
                \UIFeedback::error('Ticket subject is required');
                break;
            case 'no_desc':
                \UIFeedback::error('Ticket description is required');
                break;
            case 'invalid_requester':
                \UIFeedback::error('The selected requested-by user is invalid.');
                break;
            case 'invalid_file_type':
                \UIFeedback::error('The file type of one of the files attached is not allowed. Only JPEG, JPG, PNG, and PDF files are accepted.');
                break;
            case 'file_too_large':
                \UIFeedback::error('The file size of one of the files attached exceeds the maximum limit of 5MB.');
                break;
            case 'max_files':
                \UIFeedback::error('You can attach a maximum of 5 files.');
                break;
        }
    }


    public function show()
    {
        $this->handleMessages();

        $statusFilter = FormaLms\lib\Get::req('status', DOTY_MIXED, '');
        $searchFilter = FormaLms\lib\Get::req('search', DOTY_MIXED, '');
        $categoryFilter = FormaLms\lib\Get::req('category_id', DOTY_MIXED, '');
        $page = FormaLms\lib\Get::req('page', DOTY_INT, 1);

        $filtered = !empty($searchFilter) || !empty($statusFilter) || !empty($categoryFilter);
        $tickets = $this->model->getTickets($statusFilter, $searchFilter, $categoryFilter, $page);
        $analytics = $this->model->getTicketAnalytics();
        $categories = $this->model->getCategories();

        $params = [
            'activeTab' => 'show',
            'viewPath' => $this->viewPath(),
            'statusFilter' => $statusFilter,
            'searchFilter' => $searchFilter,
            'categoryFilter' => $categoryFilter,
            'filtered' => $filtered,
            'records' => $tickets,
            'analytics' => $analytics,
            'categories' => $categories,
            'model' => $this->model
        ];

        $this->render('show', $params);
    }

    public function createticket()
    {
        $this->handleMessages();
        $categories = $this->model->getCategories();
        $analytics = $this->model->getTicketAnalytics();

        $params = [
            'activeTab' => 'createticket',
            'viewPath' => $this->viewPath(),
            'categories' => $categories,
            'analytics' => $analytics,
            'requestedByUsers' => (isAdmin() || isSpecialUser()) ? $this->model->getRequestableUsers() : [],
            'canRequestForOthers' => isAdmin() || isSpecialUser(),
            'model' => $this->model
        ];

        $this->render('createticket', $params);
    }

    public function categories()
    {
        $this->handleMessages();
        $categories = $this->model->getCategories();
        $analytics = $this->model->getTicketAnalytics();

        $params = [
            'activeTab' => 'categories',
            'viewPath' => $this->viewPath(),
            'categories' => $categories,
            'analytics' => $analytics,
            'model' => $this->model
        ];

        $this->render('categories', $params);
    }

    public function savecategory(){
        $categoryId = !empty($this->requestObj['category_id']) ? $this->requestObj['category_id'] : null;
        $categoryName = !empty($this->requestObj['category_name']) ? sanitizeData(trim($this->requestObj['category_name'])) : '';
        $sla = !empty($this->requestObj['sla']) ? $this->requestObj['sla'] : 'null';
        $priority = !empty($this->requestObj['priority']) ? sanitizeData(trim($this->requestObj['priority'])) : 'Low';

        $res = $this->model->saveCategory($categoryId, $categoryName, $sla, $priority);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/categories&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/categories&res=err');
        }
    }

    public function delcategory(){
        $categoryId = !empty($this->requestObj['category_id']) ? $this->requestObj['category_id'] : null;

        if(empty($categoryId)){
            Util::jump_to('index.php?r=alms/supportdesk/categories&res=err');
        }

        $res = $this->model->deleteCategory($categoryId);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/categories&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/categories&res=err');
        }
    }

    public function saveticket()
    {
        $categoryId = $this->requestObj['category_id'] ?? null;
        $subject = $this->requestObj['subject'] ?? '';
        $description = $this->requestObj['description'] ?? '';
        $priority = $this->requestObj['priority'] ?? 'Low';
        $requestedBy = $this->requestObj['requested_by'] ?? null;
        $attachments = $_FILES['attachment'] ?? [];
        $allowedExtensions = ['jpeg', 'jpg', 'png', 'pdf'];
        $maxFileSize = 5 * 1024 * 1024; // 5MB max file size

        $hasError = false;
        $error = 'err';

        if (empty($categoryId)) {
            $error = 'NO_CAT';
            $hasError = true;
        }
        if (empty($subject)) {
            $error = 'NO_SUBJ';
            $hasError = true;
        }
        if (empty($description)) {
            $error = 'NO_DESC';
            $hasError = true;
        }

        // Validate attachments
        if (!empty($attachments['name'][0])) {
            if (count($attachments['name']) > 5) {
                $error = 'MAX_FILES';
                $hasError = true;
            }
            for ($i = 0; $i < count($attachments['name']); $i++) {
                $fileName = $attachments['name'][$i];
                $fileSize = $attachments['size'][$i];
                $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

                // Check file extension
                if (!in_array($fileExtension, $allowedExtensions)) {
                    $error = 'INVALID_FILE_TYPE';
                    $hasError = true;
                    break;
                }

                // Check file size
                if ($fileSize > $maxFileSize) {
                    $error = 'FILE_TOO_LARGE';
                    $hasError = true;
                    break;
                }
            }
        }

        if ($hasError) {
            Util::jump_to('index.php?r=alms/supportdesk/createticket&res=' . $error);
            return;
        }

        $res = $this->model->saveTicket($categoryId, $subject, $description, $priority, $attachments, $requestedBy);

        if ($res === 'invalid_requester') {
            Util::jump_to('index.php?r=alms/supportdesk/createticket&res=invalid_requester');
        } elseif ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
        }
    }

    public function replyticket()
    {
        $ticketId = $this->requestObj['ticket_id'] ?? $this->queryString['id'];
        $description = $this->requestObj['description'] ?? '';
        $status = $this->requestObj['status'] ?? 'In Progress';
        $attachments = $_FILES['attachment'] ?? [];
        $allowedExtensions = ['jpeg', 'jpg', 'png', 'pdf'];
        $maxFileSize = 5 * 1024 * 1024; // 5MB max file size

        if (empty($ticketId)) {
            $error = 'err';
            Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
        }

        $hasError = false;
        $error = 'err';
        // Validate attachments
        if (!empty($attachments['name'][0])) {
            if (count($attachments['name']) > 5) {
                $error = 'MAX_FILES';
                $hasError = true;
            }
            for ($i = 0; $i < count($attachments['name']); $i++) {
                $fileName = $attachments['name'][$i];
                $fileSize = $attachments['size'][$i];
                $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

                // Check file extension
                if (!in_array($fileExtension, $allowedExtensions)) {
                    $error = 'INVALID_FILE_TYPE';
                    $hasError = true;
                    break;
                }

                // Check file size
                if ($fileSize > $maxFileSize) {
                    $error = 'FILE_TOO_LARGE';
                    $hasError = true;
                    break;
                }
            }
        }

        $res = $this->model->saveTicketReply($ticketId, $description, $status, $attachments);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=err');
        }
    }

    public function ticket(){
        $this->handleMessages();

        $ticketId = $this->queryString['id'] ?? '';

        if(empty($ticketId)){
            Util::jump_to('index.php?r=alms/supportdesk/createticket&res=err');
            return;
        }

        $ticket = $this->model->getTicket($ticketId);
        if (empty($ticket)) {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
            return;
        }
        $categories = $this->model->getCategories();

        TicketAuditLogger::log($ticketId, TicketAuditLogger::VIEWED, 'Viewed the ticket');

        $params = [
            'ticket' => $ticket,
            'categories' => $categories
        ];

        $this->render('ticket', $params);
    }

    public function updateticketTask()
    {
        $action = $this->requestObj['action'] ?? null;
        $ticketId = $this->requestObj['ticket_id'] ?? null;

        if (empty($action) || empty($ticketId)) {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
            return;
        }

        $ticketId = sanitizeData($ticketId);
        $fields = [];

        switch ($action) {
            case 'reopen_ticket':
                $fields['status'] = 'Open';
                break;
            case 'close_ticket':
                $fields['status'] = 'Closed';
                break;
            case 'change_category':
                $categoryId = $this->requestObj['category_id'] ?? null;
                if (!empty($categoryId)) {
                    $fields['category_id'] = sanitizeData($categoryId);
                }
                break;
            case 'change_priority':
                $priority = $this->requestObj['priority'] ?? null;
                if (!empty($priority)) {
                    $fields['priority'] = sanitizeData($priority);
                }
                break;
            default:
                Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
                return;
        }

        if (empty($fields)) {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
            return;
        }

        $res = $this->model->updateTicket($ticketId, $fields);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=err');
        }
    }

    public function deleteticketTask()
    {
        $ticketId = $this->requestObj['ticket_id'] ?? null;

        if (empty($ticketId)) {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
            return;
        }

        $res = $this->model->deleteTicket($ticketId);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
        }
    }


    public function settings()
    {
        $this->handleMessages();
        $supportEmails = $this->model->getSupportEmails();
        $analytics = $this->model->getTicketAnalytics();

        $params = [
            'activeTab' => 'settings',
            'viewPath' => $this->viewPath(),
            'supportEmails' => $supportEmails,
            'analytics' => $analytics,
            'model' => $this->model
        ];

        $this->render('settings', $params);
    }

    public function savesupportemail(){
        $emailId = !empty($this->requestObj['email_id']) ? $this->requestObj['email_id'] : null;
        $email = !empty($this->requestObj['email']) ? sanitizeData(trim($this->requestObj['email'])) : '';

        $res = $this->model->saveSupportEmail($emailId, $email);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/settings&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/settings&res=err');
        }
    }

    public function delemail(){
        $emailId = !empty($this->requestObj['email_id']) ? $this->requestObj['email_id'] : null;

        if(empty($emailId)){
            Util::jump_to('index.php?r=alms/supportdesk/settings&res=err');
        }

        $res = $this->model->deleteSupportEmail($emailId);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/settings&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/settings&res=err');
        }
    }



}
