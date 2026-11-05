<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once dirname(__FILE__) . '/../../../../lib/TicketAuditLogger.php';
require_once dirname(__FILE__) . '/../../../../lib/SupportdeskHelper.php';
require_once dirname(__FILE__) . '/../../../../Plugin.php';

class SupportdeskAlms extends Model
{

    protected $curUserIdst;
    protected $mailer;
    protected $acl;
    protected $acl_man;

    public function __construct()
    {
        parent::__construct();
        $this->acl = \Tangerine365\lib\Tangerine365::getAcl();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->curUserIdst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $this->mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
    }

    /**
     * Permissions listed in Administrator Profiles (see AdminrulesAdm::createPerm).
     */
    public function getPerm()
    {
        return array_fill_keys(\Plugin\SupportDesk\Plugin::ADMIN_PERMISSIONS, '');
    }

    public function getTicket($ticketId, $includeResponse = true)
    {
        if (empty($ticketId)) {
            return [];
        }

        $ticket = [];

        $query = "SELECT t.*, c.category_name, "
            . sql_concatedata(["u.firstname", "' '", "u.lastname"]) . " AS ticket_owner, "
            . sql_concatedata(["requested_user.firstname", "' '", "requested_user.lastname"]) . " AS requested_by_name, "
            . sql_concatedata(["lub.firstname", "' '", "lub.lastname"]) . " AS last_updated_by_name "
            . "FROM core_tickets AS t "
            . "JOIN core_ticket_categories c ON t.category_id = c.id "
            . "JOIN core_user AS u ON t.user_id = u.idst "
            . "LEFT JOIN core_user AS requested_user ON t.requested_by = requested_user.idst "
            . "LEFT JOIN core_user AS lub ON t.last_updated_by = lub.idst "
            . "WHERE t.ticket_id = '" . sql_escape_string($ticketId) . "' ";

        if (!isAdmin() && !isSpecialUser()) {
            $query .= " AND (t.user_id = " . (int) $this->curUserIdst . " OR t.requested_by = " . (int) $this->curUserIdst . ")";
        }

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $ticket = sql_fetch_assoc($res);
            $ticket['statusLabel'] = $this->getTicketStatusLabel($ticket['status']);
            $ticket['priorityLabel'] = $this->getTicketPriorityLabel($ticket['priority']);
            if (empty($ticket['last_updated_by_name'])) {
                $ticket['last_updated_by_name'] = '';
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
        $tenant_query = getTenantQuery('core_tickets', 't', 'tenant_id',false);
        $query = "SELECT t.*, c.category_name, "
            . sql_concatedata(["u.firstname", "' '", "u.lastname"]) . " AS ticket_owner, "
            . sql_concatedata(["requested_user.firstname", "' '", "requested_user.lastname"]) . " AS requested_by_name, "
            . sql_concatedata(["lub.firstname", "' '", "lub.lastname"]) . " AS last_updated_by_name "
            . "FROM core_tickets AS t "
            . "JOIN core_ticket_categories c ON t.category_id = c.id "
            . "JOIN core_user AS u ON t.user_id = u.idst "
            . "LEFT JOIN core_user AS requested_user ON t.requested_by = requested_user.idst "
            . "LEFT JOIN core_user AS lub ON t.last_updated_by = lub.idst WHERE 1=1 " . $tenant_query;

        $filterQuery = "";
        if (strtolower((string) $status) === 'overdue') {
            $currentDate = sql_get_current_date();
            $filterQuery .= " AND t.due_date IS NOT NULL AND t.due_date < $currentDate AND t.status NOT IN ('Resolved', 'Closed') ";
        } elseif (!empty($status)) {
            $statuses = array_map('trim', explode(',', $status));
            $statuses = array_map('sql_escape_string', $statuses);
            $filterQuery .= " AND t.status IN ('" . implode("','", $statuses) . "') ";
        }

         if (!empty($categoryId)) {
             $filterQuery .= " AND t.category_id = " . (int) $categoryId . " ";
         }

        if (!empty($search)) {
            $search = sql_escape_string($search);
            $filterQuery .= " AND (t.ticket_id LIKE '%" . $search . "%' OR t.subject LIKE '%" . $search . "%' OR t.description LIKE '%" . $search . "%' OR t.priority LIKE '%" . $search . "%' OR t.status LIKE '%" . $search . "%') ";
        }

        //check if the current user is a special user
        $userFilterQuery = " AND (t.user_id = " . (int) $this->curUserIdst . " OR t.requested_by = " . (int) $this->curUserIdst . ')';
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
                if (empty($row['last_updated_by_name'])) {
                    $row['last_updated_by_name'] = '';
                }
                $output[] = $row;
            }
        }

        //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM core_tickets t WHERE 1=1 " . $tenant_query;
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
        $query = "SELECT file_name FROM core_ticket_attachments WHERE ticket_id = '" . sql_escape_string($ticketId) . "' AND (response_id IS NULL OR response_id = '')";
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
        $isStaff = isAdmin() || isSpecialUser();

        $query = "SELECT r.*, CONCAT(u.firstname,' ',u.lastname) AS responder_name
                  FROM core_ticket_responses AS r
                  JOIN core_user AS u ON r.user_id = u.idst
                  WHERE r.ticket_id = '" . sql_escape_string($ticketId) . "'";
        if (!$isStaff) {
            $query .= " AND (r.is_internal IS NULL OR r.is_internal = 0)";
        }
        $query .= " ORDER BY r.created_at DESC";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($response = sql_fetch_assoc($res)) {
                $response['is_internal'] = (int) ($response['is_internal'] ?? 0) > 0;
                $responses[$response['id']] = $response;
            }
        }

        // Load the attachments for all responses in a single query.
        if (!empty($responses)) {
            $attQuery = "SELECT response_id, file_name FROM core_ticket_attachments
                         WHERE ticket_id = '" . sql_escape_string($ticketId) . "'
                           AND response_id IS NOT NULL AND response_id != ''
                         ORDER BY uploaded_at ASC";
            $attRes = sql_query($attQuery);
            if ($attRes && sql_num_rows($attRes) > 0) {
                while ($att = sql_fetch_assoc($attRes)) {
                    $responseId = $att['response_id'];
                    if (isset($responses[$responseId])) {
                        $responses[$responseId]['attachments'][] = $att['file_name'];
                    }
                }
            }
        }

        return array_values($responses);
    }

    public function getResponseAttachments($ticketId, $responseId)
    {
        $attachments = [];
        $query = "SELECT file_name FROM core_ticket_attachments WHERE ticket_id = '" . sql_escape_string($ticketId) . "' AND response_id = '" . sql_escape_string($responseId) . "'";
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

    /**
     * Log the first time the current user views a ticket after it was created.
     * A 'viewed' entry is recorded once per user per ticket, so the Activity
     * Log timeline is not flooded on every page load.
     */
    public function logFirstView($ticketId)
    {
        if (empty($ticketId)) {
            return;
        }

        $ticketId = sanitizeData($ticketId);
        $userId = (int) $this->curUserIdst;

        $res = sql_query("SELECT 1 FROM core_ticket_audit_logs
                          WHERE ticket_id = '" . $ticketId . "'
                            AND action = '" . TicketAuditLogger::VIEWED . "'
                            AND user_id = $userId");

        if ($res && sql_num_rows($res) > 0) {
            return;
        }

        TicketAuditLogger::log($ticketId, TicketAuditLogger::VIEWED, 'Ticket viewed for the first time', null, null, $userId);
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
        $query = "SELECT * FROM core_ticket_categories WHERE id = " . (int) $category_id;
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

        if (!SupportdeskHelper::isPriority($priority)) {
            $priority = SupportdeskHelper::PRIORITY_LOW;
        }

        $categoryName = sql_escape_string($categoryName);
        $priority = sql_escape_string($priority);
        $sla = max(0, (int) $sla);

        if ($categoryId) {
            $categoryId = (int) $categoryId;
            $query = "UPDATE core_ticket_categories
                      SET category_name = '$categoryName', sla = $sla, priority = '$priority', updated_at = $currentDate
                      WHERE id = $categoryId";
            $result = sql_query($query);

            return (bool) $result;
        }

        $query = "INSERT INTO core_ticket_categories (category_name, sla, priority)
                  VALUES ('$categoryName', $sla, '$priority')";
        $result = sql_query($query);

        return (bool) $result;
    }

    public function deleteCategory($categoryId)
    {
        $query = "DELETE FROM core_ticket_categories WHERE id = " . (int) $categoryId;

        $res = sql_query($query);

        return $res;
    }

    public function getTicketAnalytics()
    {
        $analytics = [];

        //check if the current user is a special user
        $userFilterQuery = " AND (user_id = " . (int) $this->curUserIdst . " OR requested_by = " . (int) $this->curUserIdst . ')';
        if (isAdmin() || isSpecialUser()) {
            $userFilterQuery = '';
        }

        // Single aggregate query instead of four separate COUNT queries.
        $currentDate = sql_get_current_date();
        $tenant_query = getTenantQuery('core_tickets', '', 'tenant_id',false);
        $query = "SELECT
                    COUNT(*) AS total_tickets,
                    SUM(CASE WHEN status IN ('Open', 'In Progress', 'Waiting for Customer') THEN 1 ELSE 0 END) AS active_tickets,
                    SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_tickets,
                    SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END) AS closed_tickets,
                    SUM(CASE WHEN status NOT IN ('Resolved', 'Closed') AND due_date IS NOT NULL AND due_date < $currentDate THEN 1 ELSE 0 END) AS overdue_tickets
                  FROM core_tickets WHERE 1 = 1 $userFilterQuery $tenant_query";

        $result = sql_query($query);
        $row = $result ? sql_fetch_assoc($result) : [];

        $analytics['totalTickets'] = (int) ($row['total_tickets'] ?? 0);
        $analytics['activeTickets'] = (int) ($row['active_tickets'] ?? 0);
        $analytics['resolvedTickets'] = (int) ($row['resolved_tickets'] ?? 0);
        $analytics['closedTickets'] = (int) ($row['closed_tickets'] ?? 0);
        $analytics['overdueTickets'] = (int) ($row['overdue_tickets'] ?? 0);

        return $analytics;
    }

    public function saveTicket($categoryId, $subject, $description, $priority = 'Low', $reportedOn = null, $attachments = [], $requestedBy = null)
    {
        $categoryId = (int) $categoryId;
        $subject = trim((string) $subject);
        $description = SupportdeskHelper::sanitizeRichText($description);
        $priority = !empty($priority) ? $priority : 'Low';
        $reportedOn = trim((string) $reportedOn);

        if (!SupportdeskHelper::isPriority($priority)) {
            return false;
        }
        if ($categoryId <= 0 || !$this->categoryExists($categoryId)) {
            return false;
        }
        $reportedOnDate = \DateTime::createFromFormat('!Y-m-d', $reportedOn);
        if (!$reportedOnDate || $reportedOnDate->format('Y-m-d') !== $reportedOn || $reportedOn > date('Y-m-d')) {
            return false;
        }

        $ticketId = $this->generateTicketId();
        $userId = (int) $this->curUserIdst;
        $requestedBy = (isAdmin() || isSpecialUser()) && !empty($requestedBy) ? (int) $requestedBy : $userId;

        if (!$this->userExists($requestedBy)) {
            return 'invalid_requester';
        }
        $current_date = DATE('Y-m-d H:i:s');

        $category = $this->getCategory($categoryId);
        $slaHours = (int) ($category['sla'] ?? 0);
        $dueDate = SupportdeskHelper::calculateDueDate($current_date, $slaHours);
        $dueDateSql = $dueDate !== null ? "'" . sql_escape_string($dueDate) . "'" : 'NULL';

        $query = "INSERT INTO core_tickets (ticket_id, user_id, requested_by, category_id, subject, description, priority, status, reported_on, due_date, created_at, updated_at)
                VALUES ('" . sql_escape_string($ticketId) . "', $userId, $requestedBy, $categoryId, '" . sql_escape_string($subject) . "', '" . sql_escape_string($description) . "', '" . sql_escape_string($priority) . "', 'Open', '" . sql_escape_string($reportedOn) . "', $dueDateSql, '$current_date', '$current_date')";

        $res = sql_query($query);

        if ($res && sql_affected_rows() > 0) {
            updateTenantIdAfterInsert('core_tickets');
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
                    'reported_on' => $reportedOn,
                    'due_date' => $dueDate,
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

    private function categoryExists($categoryId)
    {
        $categoryId = (int) $categoryId;
        if ($categoryId <= 0) {
            return false;
        }

        $res = sql_query("SELECT id FROM core_ticket_categories WHERE id = $categoryId");
        return $res && sql_num_rows($res) > 0;
    }

    public function saveTicketReply($ticketId, $response, $status, $attachments = [], $isInternal = false, $resolutionSummary = null)
    {
        $ticketId = sql_escape_string($ticketId);
        $response = SupportdeskHelper::sanitizeRichText($response);
        $resolutionSummary = SupportdeskHelper::sanitizeRichText($resolutionSummary);
        $userId = (int) $this->curUserIdst;
        $userType = isSpecialUser() ? 'Agent' : 'User';
        $currentTime = date('Y-m-d H:i:s');

        // Only staff may post internal (staff-only) notes.
        if (!isAdmin() && !isSpecialUser()) {
            $isInternal = false;
            $resolutionSummary = null;
        }
        $isInternal = $isInternal ? 1 : 0;

        $responseId = null;
        $responseIsEmpty = SupportdeskHelper::isEmptyRichText($response);
        $hasFiles = !empty($attachments) && !empty($attachments['name'][0]) && $attachments['error'][0] !== UPLOAD_ERR_NO_FILE;

        $oldStatus = '';
        $oldStatusRes = sql_query("SELECT status FROM core_tickets WHERE ticket_id = '$ticketId'");
        if ($oldStatusRes && sql_num_rows($oldStatusRes) > 0) {
            $oldStatusRow = sql_fetch_assoc($oldStatusRes);
            $oldStatus = $oldStatusRow['status'] ?? '';
        }

        if (!SupportdeskHelper::isStatus($status) || !SupportdeskHelper::canTransition($oldStatus, $status)) {
            return false;
        }

        // Resolving a ticket requires a resolution summary (staff only).
        if ($status === SupportdeskHelper::STATUS_RESOLVED && $oldStatus !== SupportdeskHelper::STATUS_RESOLVED && empty($resolutionSummary)) {
            return 'resolution_required';
        }

        // Internal notes must contain a message.
        if ($isInternal && $responseIsEmpty) {
            return false;
        }

        // A reply must contain a message, an attachment or a status change.
        if ($responseIsEmpty && !$hasFiles && $oldStatus === $status) {
            return false;
        }

        if (!$responseIsEmpty || $hasFiles) {
            $query = "INSERT INTO core_ticket_responses (ticket_id, user_id, user_type, is_internal, response, created_at)
                      VALUES ('$ticketId', $userId, '" . sql_escape_string($userType) . "', $isInternal, '" . sql_escape_string($response) . "', '$currentTime')";

            $res = sql_query($query);

            if ($res && sql_affected_rows() > 0) {
                $responseId = sql_insert_id();

                TicketAuditLogger::log(
                    $ticketId,
                    TicketAuditLogger::REPLY_ADDED,
                    $isInternal ? 'Added an internal note' : 'Added a reply',
                    null,
                    ['response' => $response]
                );

                if ($hasFiles) {
                    $this->handleFileUploads($ticketId, $attachments, $responseId);
                }
            } else {
                return false;
            }
        }

        // Update ticket status, last_reply and (when provided) resolution summary
        $resolutionSet = '';
        if (!empty($resolutionSummary)) {
            $resolutionSet = "resolution_summary = '" . sql_escape_string($resolutionSummary) . "', ";
        }
        $updateQuery = "UPDATE core_tickets
                        SET $resolutionSet status = '" . sql_escape_string($status) . "', last_reply = '$currentTime', last_updated_by = $userId, updated_at = '$currentTime'
                        WHERE ticket_id = '$ticketId'";
        $updateRes = sql_query($updateQuery);

        if ($updateRes) {
            // Pure internal notes are invisible to the requester, so no email is sent.
            if (!($isInternal && $oldStatus === $status)) {
                $actionDetails = [
                    'type' => $oldStatus !== $status ? 'status_change' : (!$responseIsEmpty ? 'response' : 'update'),
                    'response' => $response,
                    'status' => $status,
                ];
                $this->notifyUserOnTicketUpdate($ticketId, $actionDetails);
            }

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

            if (!empty($resolutionSummary)) {
                TicketAuditLogger::log(
                    $ticketId,
                    TicketAuditLogger::RESOLVED,
                    'Added a resolution summary',
                    null,
                    ['resolution_summary' => $resolutionSummary]
                );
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
        $result = ['saved' => 0, 'rejected' => 0];

        if (empty($attachments) || empty($attachments['name'])) {
            return $result;
        }

        $uploadDir = str_replace('\\', '/', _files_app_ . '/tickets/' . $ticketId);

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            return $result;
        }

        $currentTime = date('Y-m-d H:i:s');
        foreach ($attachments['name'] as $index => $fileName) {
            if ($attachments['error'][$index] !== UPLOAD_ERR_OK) {
                continue;
            }

            $tmpName = $attachments['tmp_name'][$index];
            if (!is_uploaded_file($tmpName)) {
                $result['rejected']++;
                continue;
            }

            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $mime = mime_content_type($tmpName);

            $extToMime = [
                'jpeg' => 'image/jpeg',
                'jpg' => 'image/jpeg',
                'png' => 'image/png',
                'pdf' => 'application/pdf',
            ];

            if (!isset($extToMime[$ext]) || !in_array($mime, $allowedTypes, true) || \Validator::uploadRejection($tmpName, $fileName) !== null || (int) $attachments['size'][$index] <= 0 || (int) $attachments['size'][$index] > $maxFileSize) {
                $result['rejected']++;
                continue;
            }

            $newFileName = uniqid() . '-' . sanitize_filename(basename($fileName));
            $filePath = $uploadDir . '/' . $newFileName;

            if (move_uploaded_file($tmpName, $filePath)) {
                $escapedTicketId = sql_escape_string($ticketId);
                $escapedFileName = sql_escape_string($newFileName);

                if (!empty($responseId)) {
                    $query = "INSERT INTO core_ticket_attachments (ticket_id, response_id, file_name, uploaded_at) VALUES ('$escapedTicketId', " . (int) $responseId . ", '$escapedFileName', '$currentTime')";
                } else {
                    $query = "INSERT INTO core_ticket_attachments (ticket_id, file_name, uploaded_at) VALUES ('$escapedTicketId', '$escapedFileName', '$currentTime')";
                }
                sql_query($query);

                TicketAuditLogger::log(
                    $ticketId,
                    TicketAuditLogger::ATTACHMENT_UPLOADED,
                    'Uploaded an attachment',
                    null,
                    ['file_name' => $newFileName]
                );

                $result['saved']++;
            } else {
                $result['rejected']++;
            }
        }

        return $result;
    }

    /**
     * Remove the physical files (and directory) stored for a ticket.
     */
    public function deleteTicketFiles($ticketId)
    {
        $dir = str_replace('\\', '/', _files_app_ . '/tickets/' . $ticketId);
        if (!is_dir($dir)) {
            return;
        }

        $files = glob($dir . '/*');
        if (is_array($files)) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    \Tangerine365\lib\Helpers\SafeFile::delete($file);
                }
            }
        }

        @rmdir($dir);
    }

    /**
     * Whether the current user is allowed to interact with the given ticket.
     * Staff may act on any ticket; regular users only on their own tickets
     * (owner or requested-by).
     *
     * @param mixed $ticketId
     *
     * @return bool
     */
    public function canAccessTicket($ticketId)
    {
        if (empty($ticketId)) {
            return false;
        }

        if (isAdmin() || isSpecialUser()) {
            return true;
        }

        $ticketId = sql_escape_string($ticketId);
        $res = sql_query("SELECT ticket_id FROM core_tickets
                          WHERE ticket_id = '$ticketId'
                            AND (user_id = " . (int) $this->curUserIdst . " OR requested_by = " . (int) $this->curUserIdst . ')');

        return $res && sql_num_rows($res) > 0;
    }

    public function getTicketStatusLabel($status)
    {
        $statusClasses = [
            'Open' => 'label label-primary',
            'In Progress' => 'label label-warning',
            'Waiting for Customer' => 'label label-info',
            'Resolved' => 'label label-success',
            'Closed' => 'label label-danger',
        ];

        $labelClass = $statusClasses[$status] ?? 'label label-default';

        return "<span class=\"$labelClass rounded-pill px-3\">" . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . "</span>";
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

        return "<span class=\"$labelClass rounded-pill px-3\">" . htmlspecialchars($priority, ENT_QUOTES, 'UTF-8') . "</span>";
    }

    public function updateTicket($ticketId, array $fields)
    {
        if (empty($ticketId) || empty($fields)) {
            return false;
        }

        $ticketId = sql_escape_string($ticketId);
        $currentDate = Date('Y-m-d H:i:s');
        $userId = (int) $this->curUserIdst;

        $oldTicket = $this->getTicket($ticketId, false);

        // Resolving a ticket requires a resolution summary (staff only).
        $requestedStatus = $fields['status'] ?? '';
        $oldStatus = $oldTicket['status'] ?? '';
        if ($requestedStatus === SupportdeskHelper::STATUS_RESOLVED
            && $oldStatus !== SupportdeskHelper::STATUS_RESOLVED
            && empty(trim((string) ($fields['resolution_summary'] ?? '')))) {
            return 'resolution_required';
        }

        $allowedColumns = ['status', 'priority', 'category_id', 'due_date', 'resolution_summary'];
        $updateFields = [];
        foreach ($fields as $column => $value) {
            if (!in_array($column, $allowedColumns, true)) {
                continue;
            }

            switch ($column) {
                case 'status':
                    if (!SupportdeskHelper::isStatus($value)) {
                        continue 2;
                    }
                    $value = sql_escape_string($value);
                    break;
                case 'priority':
                    if (!SupportdeskHelper::isPriority($value)) {
                        continue 2;
                    }
                    $value = sql_escape_string($value);
                    break;
                case 'category_id':
                    $value = (int) $value;
                    if ($value <= 0) {
                        continue 2;
                    }
                    break;
                default:
                    $value = sql_escape_string($value);
                    break;
            }

            $updateFields[] = "$column = '$value'";
        }

        if (empty($updateFields)) {
            return false;
        }

        $setClause = implode(', ', $updateFields);
        $query = "UPDATE core_tickets SET $setClause, last_updated_by = $userId, updated_at = '$currentDate' WHERE ticket_id = '$ticketId'";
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

        $ticketId = sql_escape_string($ticketId);

        TicketAuditLogger::log($ticketId, TicketAuditLogger::DELETED, 'Deleted the ticket');

        $this->deleteTicketFiles($ticketId);

        $query = "DELETE FROM core_ticket_responses WHERE ticket_id = '$ticketId'";
        sql_query($query);

        $query = "DELETE FROM core_ticket_attachments WHERE ticket_id = '$ticketId'";
        sql_query($query);

        $query = "DELETE FROM core_ticket_audit_logs WHERE ticket_id = '$ticketId'";
        sql_query($query);

        $query = "DELETE FROM core_tickets WHERE ticket_id = '$ticketId'";
        $res = sql_query($query);

        return $res && sql_affected_rows() > 0;
    }


    public function getNotificationRecipient($ticketId)
    {
        $currentUserId = $this->curUserIdst;

        $query = "SELECT user_id, requested_by FROM core_tickets WHERE ticket_id = '" . sql_escape_string($ticketId) . "'";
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
        $supportEmail = \Tangerine365\lib\Get::sett('supportdesk_supportmail', 'info@tangerine365.com');
        $supportCCEmail = \Tangerine365\lib\Get::sett('supportdesk_supportcc', '');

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

        $params = [];
        if (!empty($supportCCEmail)) {
            $params['recipientscc'] = trim($supportCCEmail);
        }

        $this->mailer->SendMail($sendTo, $subject, $message, $sender, [], $params);
    }


    public function notifyUserOnTicketUpdate($ticketId, $actionDetails)
    {
        $actionType = $actionDetails['type'];

        $sender = null;
        $ticketDetails = $this->getTicket($ticketId, false);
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

        $supportCCEmail = \Tangerine365\lib\Get::sett('supportdesk_supportcc', '');
        $params = [];
        if (!empty($supportCCEmail)) {
            $params['recipientscc'] = trim($supportCCEmail);
        }

        $this->mailer->SendMail($recipientEmails, $subject, $message, $sender, [], $params);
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

        $email = trim((string) $email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $email = sql_escape_string($email);

        if ($emailId) {
            $emailId = (int) $emailId;
            $query = "UPDATE core_tickets_support_emails
                      SET email = '$email', updated_at = $currentDate
                      WHERE id = $emailId";
            $result = sql_query($query);

            return (bool) $result;
        }

        $query = "INSERT INTO core_tickets_support_emails (email)
                  VALUES ('$email')";
        $result = sql_query($query);

        return (bool) $result;
    }

    public function deleteSupportEmail($emailId)
    {
        $query = "DELETE FROM core_tickets_support_emails WHERE id = " . (int) $emailId;

        $res = sql_query($query);

        return $res;
    }

    public function getPriorityData()
    {
        $tenant_query = getTenantQuery('core_tickets', 't','tenant_id',false);
        $userFilterQuery = " AND (t.user_id = " . (int) $this->curUserIdst . " OR t.requested_by = " . (int) $this->curUserIdst . ')';
        if (isAdmin() || isSpecialUser()) {
            $userFilterQuery = '';
        }

        $userFilterQuery .= $tenant_query;

        $query = "
        SELECT p.priority, COUNT(t.id) AS total
        FROM (
            SELECT 'Urgent' AS priority
            UNION ALL SELECT 'High'
            UNION ALL SELECT 'Medium'
            UNION ALL SELECT 'Low'
        ) AS p
        LEFT JOIN core_tickets t ON t.priority = p.priority
        $userFilterQuery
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
