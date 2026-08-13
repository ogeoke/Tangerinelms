<?php


/*
 * LicenseManager
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\SupportDesk;

defined('IN_FORMA') or exit('Direct access is forbidden.');

class Plugin extends \FormaPlugin
{
    public static function install(){
        $acl_manager = \FormaLms\lib\Forma::getAclManager();

        parent::addSetting('supportdesk_supportmail', 'string', 255, 'info@tangerine365.com');
        parent::addSetting('supportdesk_supportaltmail', 'string', 255, 'info@zercomsystems.com');

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

         // CORE MENU
        $menu = ['name' => '_SUPPORT_DESK','idParent'=>'NULL', 'ofPlatform' => 'alms', 'image' => '<i class="fa fa-question-circle-o fa-fw"></i>'];
        $menu_under = ['moduleName' => 'supportdesk', 'defaultName' => '_SUPPORT_DESK', 'associatedToken' => 'view', 'mvcPath' => 'alms/supportdesk/show', 'ofPlatform' => 'alms'];
        $idMenu = self::addMenu($menu, $menu_under, $permission_admins);

        self::addRequest('alms', 'supportdesk', 'SupportdeskAlmsController', 'SupportdeskAlms');
        self::createCategories();
    }

    public static function uninstall(){

    }

    public static function activate(){
        self::migrateSupportEmails();
        self::addColumnIfNotExists();
        self::addRequestedByColumnIfNotExists();
        self::addAuditLogTable();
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

        $query = "SELECT email FROM core_tickets_support_emails";
        $res = sql_query($query);

        $existingEmails = [];
        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $existingEmails[] = $row['category_name'];
            }
        }

        $emailsToInsert = array_diff_key($supportEmails, $existingEmails);

        if (!empty($emailsToInsert)) {
            $insertQuery = "INSERT INTO core_tickets_support_emails (email) VALUES ";
            $values = [];

            foreach ($emailsToInsert as $email) {
                $values[] = "('" . sanitizeData($email) . "')";
            }

            $insertQuery .= implode(', ', $values);
            sql_query($insertQuery);
        }
    }
    
    private static function addColumnIfNotExists() {
       $query = null;
       if(!sql_column_exists('core_tickets', 'last_updated_by')) {
            if(isMssql()){
                $query = "ALTER TABLE core_tickets ADD last_updated_by NVARCHAR(255) NULL";
            }
            else{
                $query = "ALTER TABLE core_tickets ADD COLUMN last_updated_by VARCHAR(255) NULL";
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

    private static function addAuditLogTable() {
        if (sql_column_exists('core_ticket_audit_logs', 'id')) {
            return;
        }

        $query = isMssql()
            ? "IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_ticket_audit_logs')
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
               END"
            : "CREATE TABLE IF NOT EXISTS core_ticket_audit_logs (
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

        sql_query($query);
    }

}
