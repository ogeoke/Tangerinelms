<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once dirname(__FILE__) . '/../../../../lib/TicketAuditLogger.php';

class SupportdeskAlms extends Model
{

    protected $curUserIdst;
    protected $mailer;
    protected $acl;
    protected $acl_man;

    public function __construct()
    {
        parent::__construct();
        $this->acl = \FormaLms\lib\Forma::getAcl();
        $this->acl_man = \FormaLms\lib\Forma::getAclManager();
        $this->curUserIdst = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $this->mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
    }

    public function getTicket($ticketId, $includeResponse = true)
    {
        if (empty($ticketId)) {
            return [];
        }

        $ticket = [];

        $query = "SELECT t.*, c.category_name, "
            . sql_concatedata(["u.firstname", "' '", "u.lastname"]) . " AS ticket_owner, "
            . sql_concatedata(["requested_user.firstname", "' '", "requested_user.lastname"]) . " AS requested_by_name "
            . "FROM core_tickets AS t "
            . "JOIN core_ticket_categories c ON t.category_id = c.id "
            . "JOIN core_user AS u ON t.user_id = u.idst "
            . "LEFT JOIN core_user AS requested_user ON t.requested_by = requested_user.idst "
            . "WHERE t.ticket_id = '$ticketId' ";

        if (!isAdmin() && !isSpecialUser()) {
            $query .= " AND (t.user_id = {$this->curUserIdst} OR t.requested_by = {$this->curUserIdst})";
        }

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $ticket = sql_fetch_assoc($res);
            $ticket['statusLabel'] = $this->getTicketStatusLabel($ticket['status']);
            $ticket['priorityLabel'] = $this->getTicketPriorityLabel($ticket['priority']);
            $ticket['last_updated_by_name'] = '';
            if(!empty($ticket['last_updated_by'])){
                $userInfo = $this->acl_man->getUser($ticket['last_updated_by'], false);
                if(!empty($userInfo)){
                    $ticket['last_updated_by_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
                }
            }
        }

        //fetch the ticket attachments
        $ticket['attachments'] = $this->getTicketAttachments($ticketId);
        if ($includeResponse) {
            $ticket['responses'] = $this->getTicketResponses($ticketId);
        }

        //fetch the audit log entries
        $ticket['audit_logs'] = $this->getTicketAuditLogs($ticketId);

        return $ticket;
    }

    // Fetch All Tickets
    public function getTickets($status = null, $search = null, $categoryId = null, $page = 1, $limit = 20)
    {
        $output = [];

        $query = "SELECT t.*, c.category_name, "
            . sql_concatedata(["u.firstname", "' '", "u.lastname"]) . " AS ticket_owner, "
            . sql_concatedata(["requested_user.firstname", "' '", "requested_user.lastname"]) . " AS requested_by_name "
            . "FROM core_tickets AS t "
            . "JOIN core_ticket_categories c ON t.category_id = c.id "
            . "JOIN core_user AS u ON t.user_id = u.idst "
            . "LEFT JOIN core_user AS requested_user ON t.requested_by = requested_user.idst WHERE 1=1 ";

        $filterQuery = "";
        if (!empty($status)) {
            $statuses = array_map('trim', explode(',', $status));
            $statuses = array_map('sql_escape_string', $statuses);
            $filterQuery .= " AND t.status IN ('" . implode("','", $statuses) . "') ";
        }

         if (!empty($categoryId)) {
             $filterQuery .= " AND t.category_id = '$categoryId' ";
         }

        if (!empty($search)) {
            $filterQuery .= " AND (t.ticket_id LIKE '%$search%' OR t.subject LIKE '%$search%' OR t.description LIKE '%$search%' OR t.priority LIKE '%$search%' OR t.status LIKE '%$search%') ";
        }

        //check if the current user is a special user
        $userFilterQuery = " AND (t.user_id = " . $this->curUserIdst . " OR t.requested_by = " . $this->curUserIdst . ')';
        if (isAdmin() || isSpecialUser()) {
            $userFilterQuery = '';
        }

        //order by
        $orderQuery = " ORDER BY t.created_at DESC ";

        //Calculate pagination OFFSET and LIMIT
        $limit = max(1, (int)$limit);
        $page = max(1, (int)$page);
        $offset = ($page - 1) * $limit;
        $paginationQuery = sql_get_limit($limit, $offset, true);

        $query .= $filterQuery . $userFilterQuery . $orderQuery . $paginationQuery;

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $row['last_updated_by_name'] = '';
                if(!empty($row['last_updated_by'])){
                    $userInfo = $this->acl_man->getUser($row['last_updated_by'], false);
                    if(!empty($userInfo)){
                        $row['last_updated_by_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
                    }
                }
                $output[] = $row;
            }
        }

        //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM core_tickets t WHERE 1=1 ";
        $metaQuery .= $filterQuery . $userFilterQuery;

        $totalRes = sql_query($metaQuery);
        $total = sql_fetch_assoc($totalRes)['total'];
        $totalPages = ceil($total / $limit);

        return [
            'data' => $output,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_records' => $total,
                'limit' => $limit
            ]
        ];
    }


    public function getTicketAttachments($ticketId)
    {
        $attachments = [];
        $query = "SELECT file_name FROM core_ticket_attachments WHERE ticket_id = '$ticketId' AND (response_id IS NULL OR response_id = '')";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($attachment = sql_fetch_assoc($res)) {
                $attachments[] = $attachment['file_name'];
            }
        }

        return $attachments;
    }

    public function getTicketResponses($ticketId)
    {
        $responses = [];
        $query = "SELECT r.*, CONCAT(u.firstname,' ',u.lastname) AS responder_name
                  FROM core_ticket_responses AS r
                  JOIN core_user AS u ON r.user_id = u.idst
                  WHERE r.ticket_id = '$ticketId'
                  ORDER BY r.created_at DESC";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($response = sql_fetch_assoc($res)) {
                $response['attachments'] = $this->getResponseAttachments($ticketId, $response['id']);
                $responses[] = $response;
            }
        }

        return $responses;
    }

    public function getResponseAttachments($ticketId, $responseId)
    {
        $attachments = [];
        $query = "SELECT file_name FROM core_ticket_attachments WHERE ticket_id = '$ticketId' AND response_id = '$responseId'";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($attachment = sql_fetch_assoc($res)) {
                $attachments[] = $attachment['file_name'];
            }
        }

        return $attachments;
    }

    public function getTicketAuditLogs($ticketId)
    {
        return TicketAuditLogger::getLogs($ticketId);
    }

    /**
     * Convenience wrapper so the controller and other features can log audit
     * entries without having to load the logger themselves.
     */
    public function logAudit($ticketId, $action, $description = '', $oldValue = null, $newValue = null, $userId = null)
    {
        return TicketAuditLogger::log($ticketId, $action, $description, $oldValue, $newValue, $userId);
    }

    public function getCategories()
    {
        $query = "SELECT * FROM core_ticket_categories";
        $output = [];

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $output[] = $row;
            }
        }

        return $output;
    }

    public function getCategory($category_id)
    {
        $query = "SELECT * FROM core_ticket_categories WHERE id = '$category_id'";
        $output = [];

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $output = sql_fetch_assoc($res);
        }

        return $output;
    }

    public function saveCategory($categoryId, $categoryName, $sla, $priority)
    {
        $currentDate = sql_get_current_date();

        if (empty($categoryName)) {
            return false;
        }

        if ($categoryId) {
            $query = "UPDATE core_ticket_categories
                      SET category_name = '$categoryName', sla = $sla, priority = '$priority', updated_at = $currentDate
                      WHERE id = $categoryId";
            $result = sql_query($query);

            if ($result) {
                return true;
            }
            return false;
        } else {
            $query = "INSERT INTO core_ticket_categories (category_name, sla, priority)
                      VALUES ('$categoryName', $sla, '$priority')";
            $result = sql_query($query);

            if ($result) {
                return true;
            }
            return false;
        }
    }

    public function deleteCategory($categoryId)
    {
        $query = "DELETE FROM core_ticket_categories WHERE id = $categoryId";

        $res = sql_query($query);

        return $res;
    }

    public function getTicketAnalytics()
    {
        $analytics = [];

        //check if the current user is a special user
        $userFilterQuery = " AND (user_id = " . $this->curUserIdst . " OR requested_by = " . $this->curUserIdst . ')';
        if (isAdmin() || isSpecialUser()) {
            $userFilterQuery = '';
        }

        //Query for total tickets
        $queryTotal = "SELECT COUNT(*) as total FROM core_tickets WHERE 1 = 1 $userFilterQuery";
        $resultTotal = sql_query($queryTotal);
        $analytics['totalTickets'] = sql_fetch_assoc($resultTotal)['total'] ?? 0;

        //Query for active tickets (Open and In Progress)
        $queryActive = "SELECT COUNT(*) as total FROM core_tickets WHERE status IN ('Open', 'In Progress') $userFilterQuery";
        $resultActive = sql_query($queryActive);
        $analytics['activeTickets'] = sql_fetch_assoc($resultActive)['total'] ?? 0;

        //Query for resolved tickets
        $queryResolved = "SELECT COUNT(*) as total FROM core_tickets WHERE status IN ('Resolved', 'Closed') $userFilterQuery";

        $resultResolved = sql_query($queryResolved);
        $analytics['resolvedTickets'] = sql_fetch_assoc($resultResolved)['total'] ?? 0;

        //Query for closed tickets
        $queryClosed = "SELECT COUNT(*) as total FROM core_tickets WHERE status = 'Closed' $userFilterQuery";
        $resultClosed = sql_query($queryClosed);
        $analytics['closedTickets'] = sql_fetch_assoc($resultClosed)['total'] ?? 0;

        return $analytics;
    }

    public function saveTicket($categoryId, $subject, $description, $priority = 'Low', $attachments = [], $requestedBy = null)
    {
        $categoryId = sanitizeData($categoryId);
        $subject = sanitizeData($subject);
        $description = sanitizeData($description);
        $priority = !empty($priority) ? sanitizeData($priority) : 'Low';
        $ticketId = $this->generateTicketId();
        $userId = $this->curUserIdst;
        $requestedBy = (isAdmin() || isSpecialUser()) && !empty($requestedBy) ? (int) $requestedBy : $userId;

        if (!$this->userExists($requestedBy)) {
            return 'invalid_requester';
        }
        $current_date = DATE('Y-m-d H:i:s');

        $query = "INSERT INTO core_tickets (ticket_id, user_id, requested_by, category_id, subject, description, priority, status, created_at, updated_at)
                VALUES ('$ticketId', '$userId', '$requestedBy', '$categoryId', '$subject', '$description', '$priority', 'Open','$current_date','$current_date')";

        $res = sql_query($query);

        if ($res && sql_affected_rows() > 0) {
            if ($attachments && $attachments['error'][0] !== UPLOAD_ERR_NO_FILE) {
                $this->handleFileUploads($ticketId, $attachments);
            }

            TicketAuditLogger::log(
                $ticketId,
                TicketAuditLogger::CREATED,
                'Created the ticket',
                null,
                [
                    'subject' => $subject,
                    'priority' => $priority,
                    'category_id' => $categoryId,
                    'requested_by' => $requestedBy,
                ]
            );

            $this->notifyAdminOnTicketCreation($ticketId);
            $this->notifyRequestedByOnTicketCreation($ticketId);
            return true;
        }

        return false;
    }

    public function getRequestableUsers()
    {
        $users = [];
        $query = "SELECT idst, userid, firstname, lastname FROM core_user WHERE userid NOT IN ('/Anonymous') AND userid != '' ORDER BY firstname, lastname, idst";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($user = sql_fetch_assoc($res)) {
                $user['userid'] = $this->acl_man->relativeId($user['userid']);
                $users[] = $user;
            }
        }

        return $users;
    }

    private function userExists($userId)
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return false;
        }

        $res = sql_query("SELECT idst FROM core_user WHERE idst = $userId");
        return $res && sql_num_rows($res) > 0;
    }

    public function saveTicketReply($ticketId, $response, $status, $attachments = [])
    {
        $ticketId = sanitizeData($ticketId);
        $response = sanitizeData($response);
        $status = sanitizeData($status);
        $userId = $this->curUserIdst;
        $userType = isSpecialUser() ? 'Agent' : 'User';
        $currentTime = date('Y-m-d H:i:s');

        $responseId = null;

        $oldStatus = '';
        $oldStatusRes = sql_query("SELECT status FROM core_tickets WHERE ticket_id = '$ticketId'");
        if ($oldStatusRes && sql_num_rows($oldStatusRes) > 0) {
            $oldStatusRow = sql_fetch_assoc($oldStatusRes);
            $oldStatus = $oldStatusRow['status'] ?? '';
        }

        if (!empty($response)) {
            $query = "INSERT INTO core_ticket_responses (ticket_id, user_id, user_type, response, created_at)
                      VALUES ('$ticketId', '$userId', '$userType', '$response', '$currentTime')";

            $res = sql_query($query);

            if ($res && sql_affected_rows() > 0) {
                $responseId = sql_insert_id();

                TicketAuditLogger::log(
                    $ticketId,
                    TicketAuditLogger::REPLY_ADDED,
                    'Added a reply',
                    null,
                    ['response' => $response]
                );

                if ($attachments && $attachments['error'][0] !== UPLOAD_ERR_NO_FILE) {
                    $this->handleFileUploads($ticketId, $attachments, $responseId);
                }
            } else {
                return false;
            }
        }

        // Update ticket status and last_reply
        $updateQuery = "UPDATE core_tickets
                        SET status = '$status', last_reply = '$currentTime', last_updated_by = '$userId', updated_at = '$currentTime'
                        WHERE ticket_id = '$ticketId'";
        $updateRes = sql_query($updateQuery);

        if ($updateRes) {
            $actionDetails = [
                'type' => !empty($response) ? 'response' : 'update',
                'response' => $response,
            ];
            $this->notifyUserOnTicketUpdate($ticketId, $actionDetails);

            // Record status transitions triggered from the reply form
            if ($oldStatus !== $status) {
                switch ($status) {
                    case 'Resolved':
                        $auditAction = TicketAuditLogger::RESOLVED;
                        $description = 'Resolved the ticket';
                        break;
                    case 'Closed':
                        $auditAction = TicketAuditLogger::CLOSED;
                        $description = 'Closed the ticket';
                        break;
                    default:
                        $auditAction = TicketAuditLogger::STATUS_CHANGED;
                        $description = 'Changed status';
                        break;
                }

                TicketAuditLogger::log($ticketId, $auditAction, $description, $oldStatus, $status);
            }

            return true;
        }

        return false;
    }

    private function generateTicketId($prefix = 'SP')
    {
        $uuid = bin2hex(random_bytes(4));
        return $prefix . strtoupper($uuid);
    }

    private function handleFileUploads($ticketId, $attachments, $responseId = null)
    {
        $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
        $maxFileSize = 5 * 1024 * 1024; // 5MB

        $uploadDir = str_replace('\\', '/', _files_app_ . '/tickets/' . $ticketId);

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true)) {
            return false;
        }


        $currentTime = date('Y-m-d H:i:s');
        foreach ($attachments['name'] as $index => $fileName) {
            if ($attachments['error'][$index] === UPLOAD_ERR_OK) {
                $tmpName = $attachments['tmp_name'][$index];
                $newFileName = uniqid() . '-' . sanitize_filename(basename($fileName));
                $filePath = $uploadDir . '/' . $newFileName;

                if (in_array(mime_content_type($tmpName), $allowedTypes) && filesize($tmpName) <= $maxFileSize) {
                    if (move_uploaded_file($tmpName, $filePath)) {
                        if (!empty($responseId)) {
                            $query = "INSERT INTO core_ticket_attachments (ticket_id, response_id, file_name, uploaded_at) VALUES ('$ticketId', $responseId, '$newFileName', '$currentTime')";
                        } else {
                            $query = "INSERT INTO core_ticket_attachments (ticket_id, file_name, uploaded_at) VALUES ('$ticketId', '$newFileName', '$currentTime')";
                        }
                        sql_query($query);

                        TicketAuditLogger::log(
                            $ticketId,
                            TicketAuditLogger::ATTACHMENT_UPLOADED,
                            'Uploaded an attachment',
                            null,
                            ['file_name' => $newFileName]
                        );
                    }
                }
            }
        }
    }

    public function getTicketStatusLabel($status)
    {
        $statusClasses = [
            'Open' => 'label label-primary',
            'In Progress' => 'label label-warning',
            'Resolved' => 'label label-success',
            'Closed' => 'label label-danger',
        ];

        $labelClass = $statusClasses[$status] ?? 'label label-default';

        return "<span class=\"$labelClass rounded-pill px-3\">$status</span>";
    }

    public function getTicketPriorityLabel($priority)
    {
        $priorityClasses = [
            'Low' => 'label label-success',
            'Medium' => 'label label-primary',
            'High' => 'label label-warning',
            'Urgent' => 'label label-danger',
        ];

        $labelClass = $priorityClasses[$priority] ?? 'label label-default';

        return "<span class=\"$labelClass rounded-pill px-3\">$priority</span>";
    }

    public function updateTicket($ticketId, array $fields)
    {
        if (empty($ticketId) || empty($fields)) {
            return false;
        }

        $ticketId = sanitizeData($ticketId);
        $currentDate = Date('Y-m-d H:i:s');
        $userId = $this->curUserIdst;

        $oldTicket = $this->getTicket($ticketId, false);

        $updateFields = [];
        foreach ($fields as $column => $value) {
            $updateFields[] = "$column = '" . sanitizeData($value) . "'";
        }

        $setClause = implode(', ', $updateFields);
        $query = "UPDATE core_tickets SET $setClause,  last_updated_by = '$userId', updated_at = '$currentDate' WHERE ticket_id = '$ticketId'";
        $res = sql_query($query);

        $result = $res && sql_affected_rows() > 0;

        if ($result) {
            foreach ($fields as $column => $value) {
                switch ($column) {
                    case 'status':
                        $this->notifyUserOnTicketUpdate($ticketId, [
                            'type' => 'status_change',
                            'status' => $value
                        ]);

                        $oldStatus = $oldTicket['status'] ?? '';
                        $this->auditStatusChange($ticketId, $oldStatus, $value);
                        break;

                    case 'priority':
                        $this->notifyUserOnTicketUpdate($ticketId, [
                            'type' => 'priority_change',
                            'priority' => $value
                        ]);

                        TicketAuditLogger::log(
                            $ticketId,
                            TicketAuditLogger::PRIORITY_CHANGED,
                            'Changed priority',
                            $oldTicket['priority'] ?? null,
                            $value
                        );
                        break;

                    case 'category_id':
                        $category_name = $this->getCategory($value)['category_name'];
                        if(!empty($category_name)){
                            $this->notifyUserOnTicketUpdate($ticketId, [
                                'type' => 'category_change',
                                'category' => $category_name
                            ]);

                            TicketAuditLogger::log(
                                $ticketId,
                                TicketAuditLogger::CATEGORY_CHANGED,
                                'Changed category',
                                $oldTicket['category_name'] ?? null,
                                $category_name
                            );
                        }
                        break;

                    case 'due_date':
                        $this->notifyUserOnTicketUpdate($ticketId, [
                            'type' => 'due_date_change',
                            'due_date' => $value
                        ]);

                        TicketAuditLogger::log(
                            $ticketId,
                            TicketAuditLogger::DUE_DATE_CHANGED,
                            'Changed due date',
                            $oldTicket['due_date'] ?? null,
                            $value
                        );
                        break;
                }
            }
        }

        return $result;
    }

    /**
     * Map a status transition to a specific audit action (reopen/close/resolve)
     * and record it with the old -> new values.
     */
    private function auditStatusChange($ticketId, $oldStatus, $newStatus)
    {
        if (empty($oldStatus) || $oldStatus === $newStatus) {
            return;
        }

        switch ($newStatus) {
            case 'Open':
                $action = TicketAuditLogger::REOPENED;
                $description = 'Reopened the ticket';
                break;
            case 'Closed':
                $action = TicketAuditLogger::CLOSED;
                $description = 'Closed the ticket';
                break;
            case 'Resolved':
                $action = TicketAuditLogger::RESOLVED;
                $description = 'Resolved the ticket';
                break;
            default:
                $action = TicketAuditLogger::STATUS_CHANGED;
                $description = 'Changed status';
                break;
        }

        TicketAuditLogger::log($ticketId, $action, $description, $oldStatus, $newStatus);
    }

    public function deleteTicket($ticketId)
    {
        if (empty($ticketId)) {
            return false;
        }

        $ticketId = sanitizeData($ticketId);

        TicketAuditLogger::log($ticketId, TicketAuditLogger::DELETED, 'Deleted the ticket');

        $query = "DELETE FROM core_ticket_responses WHERE ticket_id = '$ticketId'";
        sql_query($query);

        $query1 = "DELETE FROM core_tickets WHERE ticket_id = '$ticketId'";
        $res = sql_query($query1);

        return $res && sql_affected_rows() > 0;
    }


    public function getNotificationRecipient($ticketId)
    {
        $currentUserId = $this->curUserIdst;

        $query = "SELECT user_id, requested_by FROM core_tickets WHERE ticket_id = '$ticketId'";
        $res = sql_query($query);
        $ticket = ($res && sql_num_rows($res) > 0) ? sql_fetch_assoc($res) : null;
        $ticketCreatorId = $ticket['user_id'] ?? null;
        $requestedById = $ticket['requested_by'] ?? null;

        if (!$ticketCreatorId) {
            return [];
        }

        return array_values(array_unique(array_filter([$ticketCreatorId, $requestedById], function ($userId) use ($currentUserId) {
            return !empty($userId) && (int) $userId !== (int) $currentUserId;
        })));
    }

    private function notifyRequestedByOnTicketCreation($ticketId)
    {
        $ticket = $this->getTicket($ticketId, false);
        if (empty($ticket['requested_by']) || (int) $ticket['requested_by'] === (int) $ticket['user_id']) {
            return;
        }

        $res = sql_query("SELECT email FROM core_user WHERE idst = " . (int) $ticket['requested_by']);
        $recipientEmail = ($res && sql_num_rows($res) > 0) ? sql_fetch_assoc($res)['email'] : null;
        if (empty($recipientEmail)) {
            return;
        }

        $subject = "A Support Ticket Was Raised for You: {$ticket['subject']} ({$ticketId})";
        $message = "<p>A support ticket has been raised on your behalf.</p>"
            . "<p><strong>Ticket ID:</strong> {$ticketId}</p>"
            . "<p><strong>Subject:</strong> {$ticket['subject']}</p>"
            . "<p>Please log in to view the ticket and any future updates.</p>";
        $this->mailer->SendMail([$recipientEmail], $subject, $message, null);
    }

    public function notifyAdminOnTicketCreation($ticketId)
    {
        if (empty($ticketId)) {
            return;
        }

        $ticketDetails = $this->getTicket($ticketId, false);
        $supportEmail = \FormaLms\lib\Get::sett('supportdesk_supportmail', 'info@tangerine365.com');
        $supportCCEmail = 'semeton@zercomsystems.com ebenezer@zercomsystems.com ogechi@zercomsystems.com priscilla@zercomsystems.com';
        $supportCCEmail .= \FormaLms\lib\Get::sett('supportdesk_supportaltmail', 'info@zercomsystems.com');

        $supportEmails = $this->getSupportMails();
        $sendTo = !empty($supportEmails) ? $supportEmails : [$supportEmail];

        $sender = null;
        $subject = "New Ticket Created: {$ticketDetails['subject']}({$ticketId})";

        $message = "
            <p>Dear Support,</p>
            <p>A ticket has been created with details below:<br></p>
            <p><strong>Ticket ID:</strong> {$ticketId}</p>
            <p><strong>Subject:</strong> {$ticketDetails['subject']}</p>
            <p><strong>Category:</strong> {$ticketDetails['category_name']}</p>
            <p><strong>Priority:</strong> {$ticketDetails['priority']}</p>
            <p><strong>Description:</strong></p>
            <p>{$ticketDetails['description']}</p>
            <p>Please log in to the admin panel to view more details.</p>
        ";


        $params['recipientscc'] = !empty($supportCCEmail) ? trim($supportCCEmail) : '';
        $params['use_recipient_aclname'] = true;

        $this->mailer->SendMail($sendTo, $subject, $message, $sender, [], $params);
    }


    public function notifyUserOnTicketUpdate($ticketId, $actionDetails)
    {
        $actionType = $actionDetails['type'];

        $sender = null;
        $ticketDetails = $this->getTicket($ticketId);
        $subject = "Update on Your Ticket: {$ticketDetails['subject']} {$ticketId}";

        $recipientIds = $this->getNotificationRecipient($ticketId);
        if (empty($recipientIds)) {
            return false;
        }
        $query = 'SELECT email FROM core_user WHERE idst IN (' . implode(',', array_map('intval', $recipientIds)) . ')';
        $res = sql_query($query);
        $recipientEmails = [];
        if ($res && sql_num_rows($res) > 0) {
            while ($recipient = sql_fetch_assoc($res)) {
                if (!empty($recipient['email'])) {
                    $recipientEmails[] = $recipient['email'];
                }
            }
        }

        if (empty($recipientEmails)) {
            return false;
        }

        switch ($actionType) {
            case 'response':
                $message = "
                    <h2>New Response on Your Ticket</h2>
                    <p><strong>Ticket ID:</strong> {$ticketId}</p>
                    <p><strong>Response:</strong></p>
                    <p>{$actionDetails['response']}</p>
                    <p>Please log in to your account to view the full details.</p>
                ";
                break;

            case 'status_change':
                $message = "
                    <h2>Ticket Status Updated</h2>
                    <p><strong>Ticket ID:</strong> {$ticketId}</p>
                    <p><strong>New Status:</strong> {$actionDetails['status']}</p>
                    <p>Please log in to your account to view more details.</p>
                ";
                break;

            case 'category_change':
                $message = "
                    <h2>Ticket Category Updated</h2>
                    <p><strong>Ticket ID:</strong> {$ticketId}</p>
                    <p><strong>New Category:</strong> {$actionDetails['category']}</p>
                    <p>Please log in to your account to view more details.</p>
                ";
                break;

            case 'priority_change':
                $message = "
                    <h2>Ticket Priority Updated</h2>
                    <p><strong>Ticket ID:</strong> {$ticketId}</p>
                    <p><strong>New Priority:</strong> {$actionDetails['priority']}</p>
                    <p>Please log in to your account to view more details.</p>
                ";
                break;

            case 'due_date_change':
                $message = "
                    <h2>Ticket Due Date Updated</h2>
                    <p><strong>Ticket ID:</strong> {$ticketId}</p>
                    <p><strong>New Due Date:</strong> {$actionDetails['due_date']}</p>
                    <p>Please log in to your account to view more details.</p>
                ";
                break;

            default:
                $message = "<p>There has been an update on your ticket. <br>Please check your account for more details.</p>";
                break;
        }

        $supportCCEmail = 'semeton@zercomsystems.com ebenezer@zercomsystems.com ogechi@zercomsystems.com priscilla@zercomsystems.com';
        $supportCCEmail .= \FormaLms\lib\Get::sett('supportdesk_supportaltmail', 'info@zercomsystems.com');
        $supportEmails = $this->getSupportMails();
        $ccTo = !empty($supportEmails) ? $supportEmails : $supportCCEmail;
        $params['recipientscc'] = $supportCCEmail . !empty($ccTo) ? implode(' ',$ccTo) : '';

        $this->mailer->SendMail($recipientEmails, $subject, $message, $sender,[],$params);
    }

    public function getSupportEmails(){
        $query = "SELECT * FROM core_tickets_support_emails";
        $output = [];

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $output[] = $row;
            }
        }

        return $output;
    }

    public function getSupportMails(){
        $query = "SELECT email FROM core_tickets_support_emails";
        $output = [];

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $output[] = $row['email'];
            }
        }

        return $output;
    }

    public function saveSupportEmail($emailId, $email)
    {
        $currentDate = sql_get_current_date();

        if (empty($email)) {
            return false;
        }

        if ($emailId) {
            $query = "UPDATE core_tickets_support_emails
                      SET email = '$email', updated_at = $currentDate
                      WHERE id = $emailId";
            $result = sql_query($query);

            if ($result) {
                return true;
            }
            return false;
        } else {
            $query = "INSERT INTO core_tickets_support_emails (email)
                      VALUES ('$email')";
            $result = sql_query($query);

            if ($result) {
                return true;
            }
            return false;
        }
    }

    public function deleteSupportEmail($emailId)
    {
        $query = "DELETE FROM core_tickets_support_emails WHERE id = $emailId";

        $res = sql_query($query);

        return $res;
    }

    public function getPriorityData()
    {
        $query = "
        SELECT p.priority, COUNT(t.id) AS total
        FROM (
            SELECT 'Urgent' AS priority
            UNION ALL SELECT 'High'
            UNION ALL SELECT 'Medium'
            UNION ALL SELECT 'Low'
        ) AS p
        LEFT JOIN core_tickets t ON t.priority = p.priority
        GROUP BY p.priority
        ORDER BY
            CASE
                WHEN p.priority = 'Urgent' THEN 1
                WHEN p.priority = 'High' THEN 2
                WHEN p.priority = 'Medium' THEN 3
                WHEN p.priority = 'Low' THEN 4
                ELSE 5
            END";

        $res = sql_query($query);

        $priorityData = [];
        $counts = [];

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $priorityData[] = $row;
                $counts[] = $row['total'];
            }
        }

        $chartData = implode(',', $counts);

        return [
            'priorityData' => $priorityData,
            'chartData' => $chartData
        ];
    }

}
