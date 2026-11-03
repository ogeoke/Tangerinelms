<?php

/*
 * Contentapproval
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Contentapproval;

require_once _lms_ . '/lib/lib.levels.php';
require_once _base_ . '/lib/lib.modulemanager.php';

class Plugin extends \Tangerine365Plugin
{
    public static function getModule(){
        return "contentapproval";
    }

    public static function install(){
        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

         // CORE MENU
        $menu = ['name' => '_CONTENT_APPROVAL','idParent'=>'2', 'ofPlatform' => 'alms'];
        $menu_under = ['moduleName' => 'contentapproval', 'defaultName' => '_CONTENT_APPROVAL', 'associatedToken' => 'view', 'mvcPath' => 'alms/contentapproval/show', 'ofPlatform' => 'alms'];
        self::addMenu($menu, $menu_under, $permission_admins);

        self::addRequest('alms', 'contentapproval', 'ContentapprovalAlmsController', 'ContentapprovalAlms');

        self::createMailTemplate();
    }

    public static function uninstall(){
        // Code to handle plugin uninstallation
        self::removeMailTemplate();
    }

    public static function activate(){
        //Code to handle plugin activation
        parent::addRequest('alms', 'contentapproval', 'ContentapprovalAlmsController', 'ContentapprovalAlms');

        self::createMailTemplate();

        self::registerContentApprovalModule();
    }

    public static function deactivate(){
        // Code to handle plugin deactivation
        self::removeContentApprovalModule();
    }

    private static function registerContentApprovalModule()
    {
        $moduleManager = new \ModuleManager('contentapproval', 'Content Approval', [
            'default_op' => 'show',
            'default_name' => '_CONTENT_APPROVAL',
            'file_name' => 'class.contentapproval.php',
            'class_name' => 'Module_Contentapproval',
            'main_module_id' => 4,
            'module_info' => 'plugin',
            'permissions' => [
                7 => ['view' => 1, 'mod' => 1],
                6 => ['view' => 1, 'mod' => 1],
                5 => ['view' => 1, 'mod' => 1],
                4 => ['view' => 1, 'mod' => 1],
                3 => [],
                2 => [],
                1 => [],
            ]
        ]);

        $moduleManager->installModule();
        $moduleManager->addModuleToLmsMenu();
        $moduleManager->addModuleToCourses('Teacher Area');
    }

    private static function removeContentApprovalModule() {
        $moduleManager = new \ModuleManager('contentapproval', 'Content Approval');
        $moduleManager->uninstallModule('Teacher Area');
    }

    private static function createMailTemplate(){
        $mailTemplates = [
            [
                'title' => 'Content Pending Approval',
                'email_code' => 'CONTENT_APPROVAL_MAIL',
                'subject' => 'Action Required: Content Pending Approval for [course]',
                'body' => 'Dear<strong> Admin</strong>,<br /><br />I hope this email finds you well. You are receiving this message because there is a content awaiting your review and approval.<br /><br /><strong>Details of the Pending Content:</strong><br /><strong>Course:</strong> [course]<br /><strong>Learning Object:</strong> [content_title]<br /><strong>Submitted by:</strong> [author_name]<br /><strong>Submitted on:</strong> [created_at]<br /><strong>Description:</strong> [description]<br /><br />We kindly request that you review and approve the content at your earliest convenience to ensure it is available for the intended users. If any changes or feedback are required, please provide them during the approval process.<br /><br /><strong>Next Steps:</strong><br />Please log in to your admin panel and navigate to the<strong> "Content Approvals"</strong> under course menu section to review the content. If you encounter any issues or have any questions, feel free to reach out to our support team.<br /><br />Thank you for your prompt attention to this matter.<br /><br />Best regards,',
                'active' => 1
            ],
            [
                'title' => 'Content Approval Review Update',
                'email_code' => 'CONTENT_APPROVAL_USER_MAIL',
                'subject' => 'Your Content Review Update for [course]',
                'body' => 'Dear [author_name],<br /><br />This is to let you know that the content you submitted, has been reviewed. Kindly see the details below:<br /><br /><strong>Review Details:</strong><br />- <strong>Course:</strong> [course]<br />- <strong>Title:</strong> [content_title]<br />- <strong>Status:</strong> [approval_status]<br />- <strong>Reviewed by:</strong> [reviewed_by]<br />- <strong>Reviewed on:</strong> [reviewed_at]<br />- <strong>Comments/Feedback:</strong> [comment]<br /><br /><strong>Next Steps:</strong><br />- If your content was <strong>approved</strong>, it is now live and accessible to the intended users.<br />- If your content was <strong>rejected</strong>, please review the feedback provided by the admin and make the necessary changes before resubmitting.<br /><br />If you have any questions or need assistance, feel free to contact our support team.<br /><br />Thank you for your continued contributions to our platform.<br /><br />Best regards,',
                'active' => 1
            ],
            [
                'title' => 'Content Approval Review Update',
                'email_code' => 'CONTENT_APPROVAL_USER_MAIL_MULTIPLE',
                'subject' => 'Your Content Review Update',
                'body' => 'Dear [author_name],<br /><br />This is to let you know that the content you submitted, has been reviewed. Kindly see the details below:<br /><br /><strong>Review Details:</strong><br />[review_details]<br /><br /><strong>Next Steps:</strong><br />- If your content was <strong>approved</strong>, it is now live and accessible to the intended users.<br />- If your content was <strong>rejected</strong>, please review the feedback provided by the admin and make the necessary changes before resubmitting.<br /><br />If you have any questions or need assistance, feel free to contact our support team.<br /><br />Thank you for your continued contributions to our platform.<br /><br />Best regards,',
                'active' => 1
            ]
        ];

        foreach ($mailTemplates as $template) {
            $title = sanitizeData($template['title']);
            $emailCode = trim($template['email_code']);
            $subject = sanitizeData($template['subject']);
            $body = sanitizeData($template['body']);
            $active = (int) $template['active'];

            // Check if the mail template exists
            $tenant_query = getTenantQuery("core_mail_templates");
            $query = "SELECT * FROM core_mail_templates WHERE emailCode = '$emailCode'" . $tenant_query;
            $qres = sql_query($query);

            if (!$qres || sql_num_rows($qres) <= 0) {
                // Insert new mail template if it does not exist
                $insertQuery = "INSERT INTO core_mail_templates (title, emailCode, subject, body, " . sql_format_column('status') . ")
                                VALUES ('$title', '$emailCode', '$subject', '$body', '$active')";

                sql_query($insertQuery);
            }
        }
    }

    private static function removeMailTemplate(){
        $tenant_query = getTenantQuery("core_mail_templates");
        sql_query("DELETE FROM core_mail_templates WHERE emailCode IN ('CONTENT_APPROVAL_MAIL', 'CONTENT_APPROVAL_USER_MAIL','CONTENT_APPROVAL_USER_MAIL_MULTIPLE')" . $tenant_query);
    }
}
