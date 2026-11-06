<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/../../../Plugin.php';

class KnowledgeassistantAdm
{
    /**
     * Permissions listed in Administrator Profiles (see AdminrulesAdm::createPerm).
     */
    public function getPerm()
    {
        return array_fill_keys(\Plugin\KnowledgeAssistant\Plugin::ADMIN_PERMISSIONS, '');
    }
}
