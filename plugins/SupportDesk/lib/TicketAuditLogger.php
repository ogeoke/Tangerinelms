<?php

/*
 * Tangerine365 Support Desk - Ticket Audit Log
 *
 * Centralized audit logger for support tickets.
 * Every important action performed on a ticket is recorded here so the
 * Activity Log tab can render a chronological timeline (like Jira,
 * Freshdesk or Zendesk).
 *
 * Usage:
 *   TicketAuditLogger::log($ticketId, TicketAuditLogger::STATUS_CHANGED, 'Changed status', 'Open', 'In Progress');
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class TicketAuditLogger
{
    const CREATED = 'created';
    const VIEWED = 'viewed';
    const STATUS_CHANGED = 'status_changed';
    const PRIORITY_CHANGED = 'priority_changed';
    const CATEGORY_CHANGED = 'category_changed';
    const DUE_DATE_CHANGED = 'due_date_changed';
    const REOPENED = 'reopened';
    const CLOSED = 'closed';
    const RESOLVED = 'resolved';
    const REPLY_ADDED = 'reply_added';
    const ATTACHMENT_UPLOADED = 'attachment_uploaded';
    const DELETED = 'deleted';

    protected static $tableReady = false;

    /**
     * Record a single audit entry.
     *
     * @param string      $ticketId
     * @param string      $action     one of the class constants
     * @param string      $description human readable summary
     * @param string|null $oldValue   previous value (or array for structured data)
     * @param string|null $newValue   new value (or array for structured data)
     * @param int|null    $userId     actor id, defaults to the current user
     */
    public static function log($ticketId, $action, $description = '', $oldValue = null, $newValue = null, $userId = null)
    {
        if (empty($ticketId)) {
            return;
        }

        self::ensureTable();

        $userId = !empty($userId) ? (int) $userId : (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $userRole = self::detectRole($userId);

        $oldJson = (self::isEmpty($oldValue)) ? null : json_encode($oldValue);
        $newJson = (self::isEmpty($newValue)) ? null : json_encode($newValue);

        $ipAddress = sanitizeData($_SERVER['REMOTE_ADDR'] ?? '');

        $query = "INSERT INTO core_ticket_audit_logs
                    (ticket_id, user_id, user_role, action, old_value, new_value, description, ip_address)
                  VALUES
                    ('" . sanitizeData($ticketId) . "', $userId, '" . sanitizeData($userRole) . "', '"
                    . sanitizeData($action) . "', " . self::dbValue($oldJson) . ', ' . self::dbValue($newJson) . ", '"
                    . sanitizeData($description) . "', '" . $ipAddress . "')";

        sql_query($query);
    }

    /**
     * Fetch all audit entries for a ticket, oldest first.
     */
    public static function getLogs($ticketId)
    {
        if (empty($ticketId)) {
            return [];
        }

        $logs = [];
        $query = "SELECT l.*, CONCAT(u.firstname, ' ', u.lastname) AS user_name
                  FROM core_ticket_audit_logs AS l
                  LEFT JOIN core_user AS u ON l.user_id = u.idst
                  WHERE l.ticket_id = '" . sanitizeData($ticketId) . "'
                  ORDER BY l.created_at ASC, l.id ASC";

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $row['old_value'] = !empty($row['old_value']) ? json_decode($row['old_value'], true) : null;
                $row['new_value'] = !empty($row['new_value']) ? json_decode($row['new_value'], true) : null;
                $logs[] = $row;
            }
        }

        return $logs;
    }

    /**
     * Make sure the audit log table exists. Self-healing so the feature works
     * even if the plugin was installed before this table was added.
     */
    public static function ensureTable()
    {
        if (self::$tableReady) {
            return;
        }

        if (sql_column_exists('core_ticket_audit_logs', 'id')) {
            self::$tableReady = true;
            return;
        }

        if (isMssql()) {
            $query = "IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_ticket_audit_logs')
                      BEGIN
                          CREATE TABLE core_ticket_audit_logs (
                              id INT IDENTITY(1,1) PRIMARY KEY,
                              ticket_id VARCHAR(50) NOT NULL,
                              user_id INT NOT NULL,
                              user_role NVARCHAR(20) NULL,
                              action NVARCHAR(60) NOT NULL,
                              old_value NVARCHAR(MAX) NULL,
                              new_value NVARCHAR(MAX) NULL,
                              description NVARCHAR(MAX) NULL,
                              ip_address VARCHAR(45) NULL,
                              created_at DATETIME DEFAULT GETDATE()
                          );

                          CREATE INDEX idx_audit_ticket ON core_ticket_audit_logs (ticket_id);
                      END";
        } else {
            $query = "CREATE TABLE IF NOT EXISTS core_ticket_audit_logs (
                          id INT AUTO_INCREMENT PRIMARY KEY,
                          ticket_id VARCHAR(50) NOT NULL,
                          user_id INT NOT NULL,
                          user_role VARCHAR(20) NULL,
                          action VARCHAR(60) NOT NULL,
                          old_value TEXT NULL,
                          new_value TEXT NULL,
                          description TEXT NULL,
                          ip_address VARCHAR(45) NULL,
                          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                          KEY idx_audit_ticket (ticket_id)
                      )";
        }

        sql_query($query);

        self::$tableReady = true;
    }

    /**
     * Build a quoted SQL value (or NULL) for a text column.
     */
    protected static function dbValue($value)
    {
        if (self::isEmpty($value)) {
            return 'NULL';
        }

        return "'" . sanitizeData($value) . "'";
    }

    protected static function isEmpty($value)
    {
        return ($value === null || $value === '');
    }

    /**
     * Detect the actor role. Admins take precedence over special users.
     */
    protected static function detectRole($userId)
    {
        if (function_exists('isAdmin') && isAdmin()) {
            return 'Admin';
        }

        if (function_exists('isSpecialUser') && isSpecialUser($userId)) {
            return 'Agent';
        }

        return 'User';
    }
}
