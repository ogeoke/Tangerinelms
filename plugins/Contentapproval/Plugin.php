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
require_once _plugins_ . '/Contentapproval/lib/lib.manmenu.php';

class Plugin extends \FormaPlugin
{
    public static function getModule(){
        return "contentapproval";
    }

    public static function install(){
        $acl_manager = \FormaLms\lib\Forma::getAclManager();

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

        self::createModule();

        self::addModuleToTeacherArea();
        self::addModuleToCourses();
    }

    public static function deactivate(){
        // Code to handle plugin deactivation
        self::removeModule();
        self::removeModuleFromTeacherArea();
        self::removeModuleFromCourse();
    }

    private static function createModule(){
        $checkQuery = "SELECT 1 FROM learning_module WHERE module_name = 'contentapproval'";
        $exists = false;
        $res = sql_query($checkQuery);
        if($res && sql_num_rows($res) >=1){
            $exists = true;
        }

        if(!$exists){
            $insertQuery = "INSERT INTO learning_module (module_name, default_op, default_name, token_associated, file_name, class_name, module_info,mvc_path) VALUES('contentapproval', 'show', '_CONTENT_APPROVAL', 'view', 'class.contentapproval.php', 'Module_Contentapproval', 'plugin','')";

            sql_query($insertQuery);
        }
    }

    private static function removeModule(){
        $query = "
        DELETE FROM learning_module
        WHERE module_name = 'contentapproval'";

        sql_query($query);
    }

    private static function getModuleId(){
        $query = "SELECT idModule FROM learning_module WHERE module_name = 'contentapproval'";

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            return sql_fetch_assoc($res)['idModule'];
        }

        return 0;
    }

    private static function addModuleToTeacherArea(){
        $id_main = 4;
        $id_module = self::getModuleId();
        $id_custom = \CA_Manmenu::getIdCustomFromMain($id_main);

        if($id_module > 0){
            $acl_man = \FormaLms\lib\Forma::getAclManager();

            // Load module info
            $moduleInfo = self::loadModuleInfo($id_module,$action='createLmsModule');
            $module_name = $moduleInfo['module_name'];
            $module_op = $moduleInfo['module_op'];
            $module_obj = $moduleInfo['module_obj'];

            //*************************************************************//
            //* Find permission to save or delete *************************//
            //*************************************************************//
            $levels = \CourseLevel::getTranslatedLevels();
            $all_token = $module_obj->getAllToken($module_op);
            $new_token = [
                7 => ['view' => 1, 'mod' => 1],
                6 => ['view' => 1, 'mod' => 1],
                5 => ['view' => 1, 'mod' => 1],
                4 => ['view' => 1, 'mod' => 1],
                3 => [],
                2 => [],
                1 => [],
            ];

            // corresponding of token -> idst role
            $map_idst_token = \CA_Manmenu::getModuleRoleSt($module_name, $all_token);
            // corresponding of level -> idst level
            $map_idst_level = \CA_Manmenu::getCustomLevelSt($id_custom);
            // idst of the selected perm
            $idst_new_perm = \CA_Manmenu::fromTokenToSt($new_token, $map_idst_token);
            // old permission of all module
            $getAllModulesPermissionSt = \CA_Manmenu::getAllModulesPermissionSt($map_idst_level, array_flip($map_idst_token));
            $idst_old_perm = &$getAllModulesPermissionSt;

            // What to add what to delete
            foreach ($levels as $lv => $name_level) {
                if (isset($idst_new_perm[$lv])) {
                    $perm_to_add_idst[$lv] = array_diff_assoc($idst_new_perm[$lv], $idst_old_perm[$lv]);

                    $perm_to_del_idst[$lv] = array_diff_assoc($idst_old_perm[$lv], $idst_new_perm[$lv]);
                } else {
                    $perm_to_add_idst[$lv] = [];
                    $perm_to_del_idst[$lv] = $idst_old_perm[$lv];
                }
            }

            foreach ($levels as $lv => $name_level) {
                $idlevel = $map_idst_level[$lv];
                foreach ($perm_to_add_idst[$lv] as $idrole => $v) {
                    $acl_man->addToRole($idrole, $idlevel);
                }
                foreach ($perm_to_del_idst[$lv] as $idrole => $v) {
                    $acl_man->removeFromRole($idrole, $idlevel);
                }
            }

            $seq = \CA_Manmenu::getModuleNextSeq($id_main,'learning_menucustom_under');
            $my_name = 'Content Approval';

            // Insert module in the list of this menu custom
            $re = sql_query("INSERT INTO learning_menucustom_under( idCustom, idMain, idModule, sequence, my_name ) VALUES ( '" . $id_custom . "', '" . $id_main . "', '" . $id_module . "', '" . $seq . "', '" . $my_name . "' ) ");
        }
    }

    private static function removeModuleFromTeacherArea(){
        $id_main = 4;
        $id_module = self::getModuleId();
        $id_custom = \CA_Manmenu::getIdCustomFromMain($id_main);
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        if($id_module > 0){
            // Load module info
            $moduleInfo = self::loadModuleInfo($id_module,$action='createLmsModule');
            $module_name = $moduleInfo['module_name'];
            $module_op = $moduleInfo['module_op'];
            $module_obj = $moduleInfo['module_obj'];

            $levels = \CourseLevel::getTranslatedLevels();
            $all_token = $module_obj->getAllToken($module_op);
            // corresponding of token -> idst role
            $map_idst_token = \CA_Manmenu::getModuleRoleSt($module_name, $all_token);
            // corresponding of level -> idst level
            $map_idst_level = \CA_Manmenu::getCustomLevelSt($id_custom);
            // old permission of all module
            $getAllModulesPermissionSt = \CA_Manmenu::getAllModulesPermissionSt($map_idst_level, array_flip($map_idst_token));
            $actual_perm = &$getAllModulesPermissionSt;

            $re = true;
            foreach ($levels as $lv => $name_level) {
                $idlevel = $map_idst_level[$lv];
                foreach ($actual_perm[$lv] as $idrole => $v) {
                    $acl_man->removeFromRole($idrole, $idlevel);
                }
            }
            if ($re) {
                $re = sql_query("
        		DELETE FROM " . $GLOBALS['prefix_lms'] . "_menucustom_under
        		WHERE idMain = '" . (int) $id_main . "' AND idModule = '" . (int) $id_module . "'");
            }
        }
    }

    private static function addModuleToCourses(){
        $id_module = self::getModuleId();

        if($id_module > 0){
            $lang = \FormaLanguage::createInstance('manmenu');
            $acl_man = \FormaLms\lib\Forma::getAclManager();

            // Load module info
            $moduleInfo = self::loadModuleInfo($id_module,$action='createModule');
            $module_name = $moduleInfo['module_name'];
            $module_op = $moduleInfo['module_op'];
            $module_obj = $moduleInfo['module_obj'];

            //*************************************************************//
            //* Find permission to save or delete *************************//
            //*************************************************************//
            $levels = \CourseLevel::getTranslatedLevels();
            $all_token = $module_obj->getAllToken($module_op);
            $new_token = [
                7 => ['view' => 1, 'mod' => 1],
                6 => ['view' => 1, 'mod' => 1],
                5 => ['view' => 1, 'mod' => 1],
                4 => ['view' => 1, 'mod' => 1],
                3 => [],
                2 => [],
                1 => [],
            ];

            //fetch all courses that has menu
            $query = "select idMain,idCourse from learning_menucourse_main WHERE name='Teacher area'";
            $cres = sql_query($query);
            if($cres && sql_num_rows($cres) > 0){
                while($row = sql_fetch_assoc($cres)){
                    $id_main = $row['idMain'];
                    $id_course = $row['idCourse'];

                    // corresponding of token -> idst role
                    $map_idst_token = \CA_Manmenu::getModuleRoleSt($module_name, $all_token, $id_course);

                    // idst of the selected perm
                    $idst_new_perm = \CA_Manmenu::fromTokenToSt($new_token, $map_idst_token);

                    // corresponding of level -> idst level
                    $map_idst_level = \CA_Manmenu::getCourseLevelSt($id_course);

                    // old permission of all module
                    $getAllModulesPermissionSt = \CA_Manmenu::getAllModulesPermissionSt($map_idst_level, array_flip($map_idst_token));
                    $idst_old_perm = &$getAllModulesPermissionSt;


                    // What to add what to delete
                    foreach ($levels as $lv => $name_level) {
                        if (isset($idst_new_perm[$lv])) {
                            $perm_to_add_idst[$lv] = array_diff_assoc($idst_new_perm[$lv], $idst_old_perm[$lv]);

                            $perm_to_del_idst[$lv] = array_diff_assoc($idst_old_perm[$lv], $idst_new_perm[$lv]);
                        } else {
                            $perm_to_add_idst[$lv] = [];
                            $perm_to_del_idst[$lv] = $idst_old_perm[$lv];
                        }
                    }

                    foreach ($levels as $lv => $name_level) {
                        $idlevel = $map_idst_level[$lv];
                        foreach ($perm_to_add_idst[$lv] as $idrole => $v) {
                            $acl_man->addToRole($idrole, $idlevel);
                        }
                        foreach ($perm_to_del_idst[$lv] as $idrole => $v) {
                            $acl_man->removeFromRole($idrole, $idlevel);
                        }
                    }

                    $seq = \CA_Manmenu::getModuleNextSeq($id_main, 'learning_menucourse_under');
                    $my_name = 'Content Approval';

                    // Insert module in the list of this menu custom
                    $re = sql_query("INSERT INTO learning_menucourse_under( idCourse, idMain, idModule, sequence, my_name ) VALUES ( '" . $id_course . "', '" . $id_main . "', '" . $id_module . "', '" . $seq . "', '" . $my_name . "' ) ");
                }
            }
        }

    }

    private static function removeModuleFromCourse(){
        $id_module = self::getModuleId();
        if($id_module > 0){
            $acl_man = \FormaLms\lib\Forma::getAclManager();

            // Load module info
            $moduleInfo = self::loadModuleInfo($id_module,$action='createModule');
            $module_name = $moduleInfo['module_name'];
            $module_op = $moduleInfo['module_op'];
            $module_obj = $moduleInfo['module_obj'];

            $levels = \CourseLevel::getTranslatedLevels();
            $all_token = $module_obj->getAllToken($module_op);

            //fetch all courses that has menu
            $query = "select idMain,idCourse from learning_menucourse_main WHERE name='Teacher area'";
            $cres = sql_query($query);
            if($cres && sql_num_rows($cres) > 0){
                while($row = sql_fetch_assoc($cres)){
                    $id_main = $row['idMain'];
                    $id_course = $row['idCourse'];

                    // corresponding of token -> idst role
                    $map_idst_token = \CA_Manmenu::getModuleRoleSt($module_name, $all_token, $id_course);
                    // corresponding of level -> idst level
                    $map_idst_level = \CA_Manmenu::getCourseLevelSt($id_course);
                    // old permission of all module
                    $getAllModulesPermissionSt = \CA_Manmenu::getAllModulesPermissionSt($map_idst_level, array_flip($map_idst_token));
                    $actual_perm = &$getAllModulesPermissionSt;

                    foreach ($levels as $lv => $name_level) {
                        $idlevel = $map_idst_level[$lv];
                        foreach ($actual_perm[$lv] as $idrole => $v) {
                            $acl_man->removeFromRole($idrole, $idlevel);
                        }
                    }
                    $re = sql_query("
                    DELETE FROM learning_menucourse_under
                    WHERE idMain = '" . (int) $id_main . "' AND idModule = '" . (int) $id_module . "' AND idCourse = '" . $id_course . "'");
                }
            }
        }
    }

    private static function loadModuleInfo($id_module,$action='createLmsModule') {
        // Load module info
        $query_module = "SELECT module_name, default_name, file_name, class_name, default_op FROM learning_module WHERE idModule = '" . $id_module . "'";

        // Execute query and fetch results
        list($module_name, $name_db, $file_name, $class_name, $module_op) = sql_fetch_row(sql_query($query_module));

        switch($action){
            case 'createModule':
                $createModule = createModule($module_name, $class_name, $file_name,'lms');
                $module_obj = &$createModule;
                break;
            case 'createLmsModule':
            default:
                $createLmsModule = createLmsModule($module_name, $class_name, $file_name);
                $module_obj = &$createLmsModule;
                break;
        }

       return [
            'module_name' => $module_name,
            'module_op' => $module_op,
            'module_obj' => $module_obj
        ];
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
            $query = "SELECT * FROM core_mail_templates WHERE emailCode = '$emailCode'";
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
        sql_query("DELETE FROM core_mail_templates WHERE emailCode IN ('CONTENT_APPROVAL_MAIL', 'CONTENT_APPROVAL_USER_MAIL','CONTENT_APPROVAL_USER_MAIL_MULTIPLE')");
    }
}
