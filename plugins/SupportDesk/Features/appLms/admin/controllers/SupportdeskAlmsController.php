<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

require_once dirname(__FILE__) . '/../../../../lib/TicketAuditLogger.php';
require_once dirname(__FILE__) . '/../../../../lib/SupportdeskAssistant.php';
require_once dirname(__FILE__) . '/../../../../lib/SupportdeskAudit.php';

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
        parent::init();
        $this->model = new SupportdeskAlms();
        $this->json = new Services_JSON();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();

        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/SupportDesk/Features/appLms/admin/views/supportdesk/supportdesk.css?v=' . time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/SupportDesk/Features/appLms/admin/views/supportdesk/supportdesk.js?v=' . time();

        Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/bootstrap-icons/font/bootstrap-icons.min.css', true, true);
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
        Util::get_js(\Tangerine365\lib\Get::rel_path('base').'/templates/modern/assets/vendor_components/jquery.peity/jquery.peity.js', true, true);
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
        $msg = \Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '');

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
            case 'invalid_reported_on':
                \UIFeedback::error('Reported on date is required and cannot be in the future.');
                break;
            case 'invalid_requester':
                \UIFeedback::error('The selected requested-by user is invalid.');
                break;
            case 'res_required':
                \UIFeedback::error('A resolution summary is required before marking a ticket as Resolved.');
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

    /**
     * Administrator Profile permission /lms/admin/supportdesk/<token>
     * (see Plugin::ADMIN_PERMISSIONS). Super admins always pass.
     */
    private function can(string $token): bool
    {
        return checkPerm($token, true, 'supportdesk', 'lms');
    }

    private function denyAccess(): void
    {
        Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
    }


    public function show()
    {
        $this->handleMessages();

        $statusFilter = Tangerine365\lib\Get::req('status', DOTY_MIXED, '');
        $searchFilter = Tangerine365\lib\Get::req('search', DOTY_MIXED, '');
        $categoryFilter = Tangerine365\lib\Get::req('category_id', DOTY_MIXED, '');
        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);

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
        if (!$this->can('add')) {
            $this->denyAccess();
            return;
        }

        $this->handleMessages();
        $categories = $this->model->getCategories();
        $analytics = $this->model->getTicketAnalytics();

        $params = [
            'activeTab' => 'createticket',
            'viewPath' => $this->viewPath(),
            'categories' => $categories,
            'analytics' => $analytics,
            'requestedByUsers' => $this->can('manage_tickets') ? $this->model->getRequestableUsers() : [],
            'canRequestForOthers' => $this->can('manage_tickets'),
            'model' => $this->model
        ];

        $this->render('createticket', $params);
    }

    public function categories()
    {
        if (!$this->can('manage_categories')) {
            $this->denyAccess();
            return;
        }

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
        if (!$this->can('manage_categories')) {
            $this->denyAccess();
            return;
        }

        $categoryId = !empty($this->requestObj['category_id']) ? $this->requestObj['category_id'] : null;
        $categoryName = !empty($this->requestObj['category_name']) ? trim($this->requestObj['category_name']) : '';
        $sla = !empty($this->requestObj['sla']) ? $this->requestObj['sla'] : 'null';
        $priority = !empty($this->requestObj['priority']) ? trim($this->requestObj['priority']) : 'Low';

        $res = $this->model->saveCategory($categoryId, $categoryName, $sla, $priority);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/categories&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/categories&res=err');
        }
    }

    public function delcategory(){
        if (!$this->can('manage_categories')) {
            $this->denyAccess();
            return;
        }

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
        if (!$this->can('add')) {
            $this->denyAccess();
            return;
        }

        $categoryId = $this->requestObj['category_id'] ?? null;
        $subject = trim((string) ($this->requestObj['subject'] ?? ''));
        $description = $this->requestObj['description'] ?? '';
        $priority = $this->requestObj['priority'] ?? 'Low';
        $reportedOn = trim((string) ($this->requestObj['reported_on'] ?? ''));
        // Filing a ticket on behalf of another user is a ticket-management capability.
        $requestedBy = $this->can('manage_tickets') ? ($this->requestObj['requested_by'] ?? null) : null;
        $attachments = $_FILES['attachment'] ?? [];
        $allowedExtensions = ['jpeg', 'jpg', 'png', 'pdf'];
        $maxFileSize = 5 * 1024 * 1024; // 5MB max file size

        $hasError = false;
        $error = 'err';

        if (empty($categoryId)) {
            $error = 'NO_CAT';
            $hasError = true;
        }
        if ($subject === '' || mb_strlen($subject) > 255) {
            $error = 'NO_SUBJ';
            $hasError = true;
        }
        if (empty($description) || SupportdeskHelper::isEmptyRichText($description)) {
            $error = 'NO_DESC';
            $hasError = true;
        }
        $reportedOnDate = \DateTime::createFromFormat('!Y-m-d', $reportedOn);
        $reportedOnIsValid = $reportedOnDate
            && $reportedOnDate->format('Y-m-d') === $reportedOn
            && $reportedOn <= date('Y-m-d');
        if (!$reportedOnIsValid) {
            $error = 'INVALID_REPORTED_ON';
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

                // Check file MIME type so a renamed file can't bypass the filter
                $mime = @mime_content_type($attachments['tmp_name'][$i]);
                if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'])) {
                    $error = 'INVALID_FILE_TYPE';
                    $hasError = true;
                    break;
                }
            }
        }

        if ($hasError) {
            Util::jump_to('index.php?r=alms/supportdesk/createticket&res=' . $error);
            return;
        }

        $res = $this->model->saveTicket($categoryId, $subject, $description, $priority, $reportedOn, $attachments, $requestedBy);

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

        if (empty($ticketId) || !$this->can('reply') || !$this->model->canAccessTicket($ticketId)) {
            Util::jump_to('index.php?r=alms/supportdesk/show&res=err');
            return;
        }

        $description = $this->requestObj['description'] ?? '';
        $status = $this->requestObj['status'] ?? 'In Progress';
        $isInternal = !empty($this->requestObj['is_internal']);
        $resolutionSummary = $this->requestObj['resolution_summary'] ?? '';
        $attachments = $_FILES['attachment'] ?? [];
        $allowedExtensions = ['jpeg', 'jpg', 'png', 'pdf'];
        $maxFileSize = 5 * 1024 * 1024; // 5MB max file size

        // Only ticket managers may post internal (staff-only) notes or resolution summaries.
        if ($isInternal && !$this->can('manage_tickets')) {
            $this->denyAccess();
            return;
        }
        $resolutionSummary = $this->can('manage_tickets') ? trim((string) $resolutionSummary) : '';

        // A reply must contain a message, an attachment or a status change.
        $hasFiles = !empty($attachments['name'][0]);
        $currentStatus = $this->model->getTicket($ticketId, false)['status'] ?? '';
        if (SupportdeskHelper::isEmptyRichText($description) && !$hasFiles && $status === $currentStatus) {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=no_desc');
            return;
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

                // Check file MIME type so a renamed file can't bypass the filter
                $mime = @mime_content_type($attachments['tmp_name'][$i]);
                if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'])) {
                    $error = 'INVALID_FILE_TYPE';
                    $hasError = true;
                    break;
                }
            }
        }

        $res = $this->model->saveTicketReply($ticketId, $description, $status, $attachments, $isInternal, $resolutionSummary);

        if ($res === 'resolution_required') {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=res_required');
        } elseif ($res) {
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
        $this->model->logFirstView($ticketId);
        $categories = $this->model->getCategories();

        $params = [
            'ticket' => $ticket,
            'categories' => $categories,
            'model' => $this->model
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

        if (!$this->model->canAccessTicket($ticketId)) {
            $this->denyAccess();
            return;
        }

        $ticketId = $this->requestObj['ticket_id'] ?? null;
        $fields = [];

        switch ($action) {
            case 'reopen_ticket':
            case 'close_ticket':
                if (!$this->can('reply')) {
                    $this->denyAccess();
                    return;
                }
                $fields['status'] = $action === 'reopen_ticket' ? 'Open' : 'Closed';
                break;
            case 'change_category':
                if (!$this->can('manage_tickets')) {
                    $this->denyAccess();
                    return;
                }
                $categoryId = $this->requestObj['category_id'] ?? null;
                if (!empty($categoryId)) {
                    $fields['category_id'] = (int) $categoryId;
                }
                break;
            case 'change_priority':
                if (!$this->can('manage_tickets')) {
                    $this->denyAccess();
                    return;
                }
                $priority = $this->requestObj['priority'] ?? null;
                if (!empty($priority)) {
                    $fields['priority'] = $priority;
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

        if ($res === 'resolution_required') {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=res_required');
        } elseif ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/ticket&id=' . $ticketId . '&res=err');
        }
    }

    public function deleteticketTask()
    {
        if (!$this->can('del')) {
            $this->denyAccess();
            return;
        }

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
        if (!$this->can('manage_settings')) {
            $this->denyAccess();
            return;
        }

        $this->handleMessages();
        $supportEmails = $this->model->getSupportEmails();
        $analytics = $this->model->getTicketAnalytics();

        $params = [
            'activeTab' => 'settings',
            'viewPath' => $this->viewPath(),
            'supportEmails' => $supportEmails,
            'supportCC' => \Tangerine365\lib\Get::sett('supportdesk_supportcc', ''),
            'suggestArticles' => SupportdeskAssistant::articlesOn(),
            'aiDraft' => SupportdeskAssistant::draftOn(),
            'aiDraftPerHour' => SupportdeskAssistant::perHour(),
            'aiEngineReady' => SupportdeskAssistant::engineReady(),
            'analytics' => $analytics,
            'model' => $this->model
        ];

        $this->render('settings', $params);
    }

    public function savesupportsettings()
    {
        if (!$this->can('manage_settings')) {
            $this->denyAccess();
            return;
        }

        $raw = trim((string) ($this->requestObj['supportcc'] ?? ''));
        $emails = array_filter(array_map('trim', explode(',', $raw)), 'strlen');

        $valid = [];
        foreach ($emails as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid[] = $email;
            }
        }

        if (count($valid) !== count($emails)) {
            Util::jump_to('index.php?r=alms/supportdesk/settings&res=err');
            return;
        }

        $cc = implode(', ', $valid);
        $query = "UPDATE %adm_setting SET param_value = '" . sql_escape_string($cc) . "' WHERE param_name = 'supportdesk_supportcc'";
        sql_query($query);

        Util::jump_to('index.php?r=alms/supportdesk/settings&res=ok');
    }

    /**
     * Answer suggestions for a ticket (JSON, for the agents who may reply): the knowledge base articles that match it, and whether an AI draft can
     * be asked for. Needs no AI.
     */
    public function suggest()
    {
        $ticket = $this->ticketForAssistant();
        if ($ticket === null) {
            return;
        }
        $articles = SupportdeskAssistant::articlesOn() ? SupportdeskAssistant::articles($ticket) : [];
        $list = array_map(static function (array $a): array {
            return ['id' => $a['id'], 'title' => $a['title'], 'type' => $a['type'], 'faq' => $a['faq'], 'snippet' => $a['snippet'], 'url' => $a['url']];
        }, $articles);

        echo $this->json->encode([
            'success' => true,
            'enabled' => SupportdeskAssistant::articlesOn(),
            'articles' => $list,
            'ai' => SupportdeskAssistant::aiAvailable(),
        ]);
    }

    /**
     * A first draft of the reply from the matching articles, written by AI (JSON). It is only a draft for the agent to read and edit; nothing is sent.
     */
    public function draftreply()
    {
        $ticket = $this->ticketForAssistant();
        if ($ticket === null) {
            return;
        }
        $agentId = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $ticketNumber = (string) $ticket['ticket_id'];
        $articles = SupportdeskAssistant::articlesOn() ? SupportdeskAssistant::articles($ticket) : [];
        $draft = SupportdeskAssistant::aiAvailable() && $articles ? SupportdeskAssistant::draft($ticket, $articles, $agentId) : null;

        if ($draft === null) {
            SupportdeskAudit::record('Support Desk AI Draft', 'An AI reply draft could not be made for a ticket', 'support_desk.ai_draft_created', $ticketNumber, [
                'Reason' => !SupportdeskAssistant::aiAvailable() ? 'not available' : (!$articles ? 'no articles' : 'no usable answer'),
            ], 'failed');
            echo $this->json->encode(['success' => false, 'message' => 'No draft could be made now. The suggested articles are still there.']);

            return;
        }
        SupportdeskAudit::record('Support Desk AI Draft', 'An AI reply draft was made for a ticket', 'support_desk.ai_draft_created', $ticketNumber, [
            'Articles used' => count($draft['sources']),
        ]);
        echo $this->json->encode(['success' => true, 'html' => $draft['html'], 'sources' => $draft['sources']]);
    }

    /**
     * The ticket for the suggestion calls, or null after answering that the call is not allowed. The agent must be able to reply and to see the ticket.
     */
    private function ticketForAssistant(): ?array
    {
        $ticketId = (string) ($this->requestObj['ticket_id'] ?? $this->queryString['id'] ?? '');
        if ($ticketId === '' || !$this->can('reply') || !$this->model->canAccessTicket($ticketId)) {
            http_response_code(403);
            echo $this->json->encode(['success' => false, 'message' => 'Not allowed.']);

            return null;
        }
        $ticket = $this->model->getTicket($ticketId, false);
        if (empty($ticket)) {
            http_response_code(404);
            echo $this->json->encode(['success' => false, 'message' => 'Ticket not found.']);

            return null;
        }

        return $ticket;
    }

    /** Saves the three settings of the answer suggestions (Settings page, administrators who may manage settings). */
    public function savesuggestionsettings()
    {
        if (!$this->can('manage_settings')) {
            $this->denyAccess();
            return;
        }
        \Plugin\SupportDesk\Plugin::ensureSuggestionSettings();
        $new = [
            'supportdesk_suggest_articles' => !empty($this->requestObj['suggest_articles']) ? 'on' : 'off',
            'supportdesk_ai_draft' => !empty($this->requestObj['ai_draft']) ? 'on' : 'off',
            'supportdesk_ai_draft_per_hour' => (string) max(1, min(200, (int) ($this->requestObj['ai_draft_per_hour'] ?? 20))),
        ];
        $old = [];
        foreach ($new as $name => $value) {
            $old[$name] = (string) \Tangerine365\lib\Get::sett($name, '');
            sql_query("UPDATE %adm_setting SET param_value = '" . sql_escape_string($value) . "' WHERE param_name = '" . $name . "'");
        }
        $labels = [
            'supportdesk_suggest_articles' => 'Suggested articles',
            'supportdesk_ai_draft' => 'AI reply draft',
            'supportdesk_ai_draft_per_hour' => 'AI drafts per agent per hour',
        ];
        $changes = class_exists('Tangerine365\\lib\\Audit\\AuditLog') ? \Tangerine365\lib\Audit\AuditLog::diff($old, $new, ['labels' => $labels]) : [];
        if ($changes) {
            SupportdeskAudit::record('Support Desk Suggestion Settings', 'The settings of the Support Desk answer suggestions were changed', 'support_desk.settings_changed', null, [], 'success', $changes);
        }
        Util::jump_to('index.php?r=alms/supportdesk/settings&res=ok');
    }

    public function savesupportemail(){
        if (!$this->can('manage_settings')) {
            $this->denyAccess();
            return;
        }

        $emailId = !empty($this->requestObj['email_id']) ? $this->requestObj['email_id'] : null;
        $email = !empty($this->requestObj['email']) ? trim($this->requestObj['email']) : '';

        $res = $this->model->saveSupportEmail($emailId, $email);

        if ($res) {
            Util::jump_to('index.php?r=alms/supportdesk/settings&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/supportdesk/settings&res=err');
        }
    }

    public function delemail(){
        if (!$this->can('manage_settings')) {
            $this->denyAccess();
            return;
        }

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
