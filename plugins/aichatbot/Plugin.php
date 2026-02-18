<?php


/*
 * AI Chatbot
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\aichatbot;

defined('IN_FORMA') or exit('Direct access is forbidden.');

class Plugin extends \FormaPlugin
{
    public static function install(){
        $acl_manager = \FormaLms\lib\Forma::getAclManager();

        parent::addSetting('aichatbot_api_key', 'string', 255, '');
        parent::addSetting('aichatbot_api_endpoint', 'string', 255, 'https://api.openai.com/v1/chat/completions');
        parent::addSetting('aichatbot_model', 'string', 255, 'gpt-4o-mini');

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin,$permission_godadmin);

        $menu = [
            'name' => '_AI_CHATBOT',
            'idParent' => 'NULL',
            'ofPlatform' => 'alms',
            'image' => '<i class="fa fa-robot fa-fw"></i>'
        ];
        $menu_under = [
            'moduleName' => 'aichatbot',
            'defaultName' => '_AI_CHATBOT',
            'associatedToken' => 'view',
            'mvcPath' => 'alms/aichatbot/show',
            'ofPlatform' => 'alms'
        ];

        self::addMenu($menu, $menu_under, $permission_admins);

    }

    public static function uninstall(){

    }

    public static function activate(){
        parent::addRequest("lms", "aichatbot", "AichatbotLmsController", "AichatbotLms");
        parent::addRequest("alms", "aichatbot", "AichatbotAlmsController", "AichatbotAlms");
    }

    public static function deactivate(){

    }

}
