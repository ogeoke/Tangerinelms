<?php


/*
 * LicenseManager
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\SupportDesk;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once dirname(__FILE__) . '/lib/TicketAuditLogger.php';

class Plugin extends \Tangerine365Plugin
{
    /**
     * Administrator Profile permissions, enforced by SupportdeskAlmsController:
     *   view: ticket list/details, add: create tickets, reply: reply, close and reopen,
     *   manage_tickets: change category/priority, internal notes, resolution summary, file for others,
     *   del: delete tickets, manage_categories, manage_settings: support emails / CC.
     */
    public const ADMIN_PERMISSIONS = ['view', 'add', 'reply', 'manage_tickets', 'del', 'manage_categories', 'manage_settings'];

    /** What every administrator could already do from the UI before permissions were enforced. */
    private const LEGACY_PERMISSIONS = ['view', 'add', 'reply'];

    public static function install(){
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        parent::addSetting('supportdesk_supportmail', 'string', 255, 'info@tangerine365.com');
        parent::addSetting('supportdesk_supportaltmail', 'string', 255, 'info@zercomsystems.com');
        parent::addSetting('supportdesk_supportcc', 'string', 255, '');
        self::ensureSuggestionSettings();

        // Other administrators get access through their Administrator Profile.
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];

         // CORE MENU
        $menu = ['name' => '_SUPPORT_DESK','idParent'=>'NULL', 'ofPlatform' => 'alms', 'image' => '<i class="fa fa-question-circle-o fa-fw"></i>'];
        $menu_under = ['moduleName' => 'supportdesk', 'defaultName' => '_SUPPORT_DESK', 'associatedToken' => 'view', 'mvcPath' => 'alms/supportdesk/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_godadmin);

        self::addRequest('alms', 'supportdesk', 'SupportdeskAlmsController', 'SupportdeskAlms');
        self::createCategories();
        parent::registerAdminPermissions('/lms/admin/supportdesk/', self::ADMIN_PERMISSIONS, self::LEGACY_PERMISSIONS);
    }

    public static function update(){
        self::activate();
    }

    public static function uninstall(){
        $tables = [
            'core_ticket_audit_logs',
            'core_ticket_attachments',
            'core_ticket_responses',
            'core_ticket_categories',
            'core_tickets',
            'core_tickets_support_emails',
        ];

        foreach ($tables as $table) {
            $stmt = isMssql()
                ? "IF OBJECT_ID('$table', 'U') IS NOT NULL DROP TABLE [$table];"
                : "DROP TABLE IF EXISTS `$table`;";
            sql_query($stmt);
        }
    }

    public static function activate(){
        parent::addSetting('supportdesk_supportcc', 'string', 255, '');
        self::ensureSuggestionSettings();
        self::migrateSupportEmails();
        self::addColumnIfNotExists();
        self::addRequestedByColumnIfNotExists();
        self::addAuditLogTable();
        self::addResolutionSummaryColumnIfNotExists();
        self::addIsInternalColumnIfNotExists();
        self::ensureStatusValues();
        self::ensureDueDateTime();
        self::ensureIndexes();
        parent::registerAdminPermissions('/lms/admin/supportdesk/', self::ADMIN_PERMISSIONS, self::LEGACY_PERMISSIONS);
    }

    /** The settings of the answer suggestions: suggested articles on (no AI), the AI reply draft off until an administrator switches it on. */
    public static function ensureSuggestionSettings(){
        parent::addSetting('supportdesk_suggest_articles', 'string', 8, 'on');
        parent::addSetting('supportdesk_ai_draft', 'string', 8, 'off');
        parent::addSetting('supportdesk_ai_draft_per_hour', 'int', 4, 20);
    }

    public static function deactivate(){

    }

    private static function createCategories() {
        $categories = [
            'Technical Issues' => ['sla' => 48, 'priority' => 'High'],
            'LMS Support' => ['sla' => 72, 'priority' => 'Medium'],
            'Billing and Payments' => ['sla' => 24, 'priority' => 'High'],
            'Course Enrollment' => ['sla' => 48, 'priority' => 'Medium'],
            'Platform Feedback' => ['sla' => 168, 'priority' => 'Low'],
            'Account Management' => ['sla' => 48, 'priority' => 'Medium'],
            'Certificate Issues' => ['sla' => 72, 'priority' => 'Medium'],
            'Content Errors' => ['sla' => 96, 'priority' => 'Low'],
            'Feature Request' => ['sla' => 168, 'priority' => 'Low'],
            'Knowledge Gap' => ['sla' => 120, 'priority' => 'Low'],
            'Others' => ['sla' => 72, 'priority' => 'Medium']
        ];

        $query = "SELECT category_name FROM core_ticket_categories";
        $res = sql_query($query);

        $existingCategories = [];
        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $existingCategories[] = $row['category_name'];
            }
        }

        $newCategories = array_diff_key($categories, array_flip($existingCategories));

        if (!empty($newCategories)) {
            $insertQuery = "INSERT INTO core_ticket_categories (category_name, sla, priority) VALUES ";
            $values = [];

            foreach ($newCategories as $categoryName => $details) {
                $sla = $details['sla'] ?? 'NULL';
                $priority = sanitizeData($details['priority'] ?? 'NULL');
                $values[] = "('" . sanitizeData($categoryName) . "', $sla, '$priority')";
            }

            $insertQuery .= implode(', ', $values);
            sql_query($insertQuery);
        }
    }

    private static function migrateSupportEmails() {
        $supportEmails = ['info@zercomsystems.com','info@tangerine365.com'];

        $res = sql_query("SELECT email FROM core_tickets_support_emails");

        $existingEmails = [];
        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $existingEmails[] = strtolower(trim((string) ($row['email'] ?? '')));
            }
        }

        $emailsToInsert = [];
        foreach ($supportEmails as $email) {
            if (!in_array(strtolower(trim($email)), $existingEmails, true)) {
                $emailsToInsert[] = $email;
            }
        }

        if (!empty($emailsToInsert)) {
            $insertQuery = "INSERT INTO core_tickets_support_emails (email) VALUES ";
            $values = [];

            foreach ($emailsToInsert as $email) {
                $values[] = "('" . sql_escape_string($email) . "')";
            }

            $insertQuery .= implode(', ', $values);
            sql_query($insertQuery);
        }
    }
    
    private static function addColumnIfNotExists() {
       $query = null;
       if(!sql_column_exists('core_tickets', 'last_updated_by')) {
            if(isMssql()){
                $query = "ALTER TABLE core_tickets ADD last_updated_by INT NULL";
            }
            else{
                $query = "ALTER TABLE core_tickets ADD COLUMN last_updated_by INT NULL";
            }
        }
        if ($query !== null) {
            sql_query($query);
        }
    }

    private static function addRequestedByColumnIfNotExists() {
        if (sql_column_exists('core_tickets', 'requested_by')) {
            return;
        }

        $query = isMssql()
            ? 'ALTER TABLE core_tickets ADD requested_by INT NULL'
            : 'ALTER TABLE core_tickets ADD COLUMN requested_by INT NULL';

        sql_query($query);
    }

    private static function addResolutionSummaryColumnIfNotExists() {
        if (sql_column_exists('core_tickets', 'resolution_summary')) {
            return;
        }

        $query = isMssql()
            ? 'ALTER TABLE core_tickets ADD resolution_summary NVARCHAR(MAX) NULL'
            : 'ALTER TABLE core_tickets ADD COLUMN resolution_summary TEXT NULL';

        sql_query($query);
    }

    private static function addIsInternalColumnIfNotExists() {
        if (sql_column_exists('core_ticket_responses', 'is_internal')) {
            return;
        }

        $query = isMssql()
            ? 'ALTER TABLE core_ticket_responses ADD is_internal BIT DEFAULT 0'
            : 'ALTER TABLE core_ticket_responses ADD COLUMN is_internal TINYINT(1) DEFAULT 0';

        sql_query($query);
    }

    /**
     * due_date must be a full DATETIME (not a DATE) so SLA countdowns keep
     * hour/minute precision. Older schemas defined it as DATE.
     */
    private static function ensureDueDateTime() {
        $res = sql_query("SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_NAME = 'core_tickets' AND COLUMN_NAME = 'due_date'");
        $row = $res ? sql_fetch_assoc($res) : null;
        $dataType = strtolower((string) ($row['DATA_TYPE'] ?? ''));

        if ($dataType === 'date') {
            $query = isMssql()
                ? 'ALTER TABLE core_tickets ALTER COLUMN due_date DATETIME NULL'
                : 'ALTER TABLE core_tickets MODIFY due_date DATETIME NULL';
            sql_query($query);
        }
    }

    /**
     * Add the 'Waiting for Customer' status value to the status column on
     * databases created before that status existed. MySQL uses an ENUM column
     * and MSSQL uses a CHECK constraint, so the fix is driver-specific.
     * Idempotent: no-op once the value is present.
     */
    private static function ensureStatusValues() {
        if (isMssql()) {
            $res = sql_query("SELECT c.name AS constraint_name
                              FROM sys.check_constraints c
                              WHERE c.parent_object_id = OBJECT_ID('core_tickets')
                                AND c.definition LIKE '%status%'
                                AND c.definition NOT LIKE '%Waiting%'");
            if ($res && sql_num_rows($res) > 0) {
                $row = sql_fetch_assoc($res);
                $constraintName = preg_replace('/[^A-Za-z0-9_]/', '', $row['constraint_name'] ?? '');
                if ($constraintName !== '') {
                    sql_query("ALTER TABLE core_tickets DROP CONSTRAINT [$constraintName]");
                    sql_query("ALTER TABLE core_tickets ADD CONSTRAINT CK_core_tickets_status CHECK (status IN ('Open', 'In Progress', 'Waiting for Customer', 'Resolved', 'Closed'))");
                }
            }
            return;
        }

        $res = sql_query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'core_tickets' AND COLUMN_NAME = 'status'");
        $row = $res ? sql_fetch_assoc($res) : null;
        $columnType = $row['COLUMN_TYPE'] ?? '';

        if ($columnType !== '' && strpos($columnType, 'Waiting for Customer') === false) {
            sql_query("ALTER TABLE core_tickets MODIFY status ENUM('Open', 'In Progress', 'Waiting for Customer', 'Resolved', 'Closed') DEFAULT 'Open'");
        }
    }

    private static function addAuditLogTable() {
        // Single source of truth for the audit log DDL.
        \TicketAuditLogger::ensureTable();
    }

    /**
     * Create the performance indexes used by the most common ticket queries.
     * Idempotent: an index is only created when it does not already exist.
     */
    private static function ensureIndexes() {
        $indexes = [
            ['core_tickets', 'idx_sd_tickets_status', 'status'],
            ['core_tickets', 'idx_sd_tickets_user', 'user_id'],
            ['core_tickets', 'idx_sd_tickets_requested_by', 'requested_by'],
            ['core_tickets', 'idx_sd_tickets_created_at', 'created_at'],
            ['core_ticket_responses', 'idx_sd_responses_ticket', 'ticket_id'],
            ['core_ticket_attachments', 'idx_sd_attachments_ticket', 'ticket_id'],
            ['core_ticket_categories', 'idx_sd_categories_name', 'category_name'],
        ];

        foreach ($indexes as [$table, $indexName, $column]) {
            if (self::indexExists($table, $indexName)) {
                continue;
            }

            $query = isMssql()
                ? "CREATE INDEX $indexName ON $table ($column)"
                : "CREATE INDEX $indexName ON `$table` (`$column`)";

            sql_query($query);
        }
    }

    private static function indexExists($table, $indexName) {
        if (isMssql()) {
            $res = sql_query("SELECT 1 FROM sys.indexes WHERE name = '" . $indexName . "' AND object_id = OBJECT_ID('" . $table . "')");
        } else {
            $res = sql_query("SHOW INDEX FROM `" . $table . "` WHERE Key_name = '" . $indexName . "'");
        }

        return $res && sql_num_rows($res) > 0;
    }

}
