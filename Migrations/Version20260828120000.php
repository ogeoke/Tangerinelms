<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260828120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the independent Knowledge AI Assistant derived index, conversations, feedback and analytics tables';
    }

    public function up(Schema $schema): void
    {
        getDatabaseDriver() === 'mssql' ? $this->createMssql() : $this->createMysql();
        $this->registerRoles();
    }

    public function down(Schema $schema): void
    {
        $tables = ['knowledge_chat_feedback', 'knowledge_chat_messages', 'knowledge_chat_conversations', 'knowledge_chat_chunks', 'knowledge_chat_rate_limits', 'knowledge_chat_events'];
        foreach ($tables as $table) {
            if (getDatabaseDriver() === 'mssql') {
                $this->addSql("IF OBJECT_ID('" . $table . "', 'U') IS NOT NULL DROP TABLE " . $table);
            } else {
                $this->addSql('DROP TABLE IF EXISTS ' . $table);
            }
        }
        foreach (['knowledgeassistant_enabled', 'knowledgeassistant_provider', 'knowledgeassistant_api_key', 'knowledgeassistant_model', 'knowledgeassistant_max_sources', 'knowledgeassistant_max_tokens', 'knowledgeassistant_history_limit', 'knowledgeassistant_show_sources', 'knowledgeassistant_grounded_mode', 'knowledgeassistant_index_version', 'knowledgeassistant_last_rebuild'] as $setting) {
            $this->addSql("DELETE FROM core_setting WHERE param_name = '" . $setting . "'");
        }
        $this->addSql("DELETE FROM core_menu_under WHERE mvc_path IN ('adm/knowledgeassistant/show', 'lms/knowledgeassistant/show')");
    }

    private function createMysql(): void
    {
        $this->addSql("CREATE TABLE IF NOT EXISTS knowledge_chat_chunks (
            id INT AUTO_INCREMENT PRIMARY KEY, knowledge_item_id INT NOT NULL, content_id INT NULL,
            faq_item_id INT NULL, attachment_id INT NULL, chunk_type VARCHAR(32) NOT NULL,
            title VARCHAR(255) NOT NULL, content LONGTEXT NOT NULL, content_hash CHAR(64) NOT NULL,
            metadata_json LONGTEXT NULL, sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL,
            KEY kchat_chunk_item (knowledge_item_id), KEY kchat_chunk_content (content_id),
            KEY kchat_chunk_faq (faq_item_id), KEY kchat_chunk_attachment (attachment_id),
            KEY kchat_chunk_type (chunk_type), KEY kchat_chunk_hash (content_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE IF NOT EXISTS knowledge_chat_conversations (
            id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, title VARCHAR(255) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL,
            KEY kchat_conv_user (user_id), KEY kchat_conv_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE IF NOT EXISTS knowledge_chat_messages (
            id INT AUTO_INCREMENT PRIMARY KEY, conversation_id INT NOT NULL, role VARCHAR(16) NOT NULL,
            message LONGTEXT NOT NULL, sources_json LONGTEXT NULL, token_usage INT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'answered', created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY kchat_msg_conv (conversation_id), KEY kchat_msg_role (role), KEY kchat_msg_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE IF NOT EXISTS knowledge_chat_feedback (
            id INT AUTO_INCREMENT PRIMARY KEY, message_id INT NOT NULL, user_id INT NOT NULL,
            rating SMALLINT NOT NULL, comment TEXT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY kchat_feedback_once (message_id, user_id), KEY kchat_feedback_rating (rating)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE IF NOT EXISTS knowledge_chat_rate_limits (
            id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, window_started_at DATETIME NOT NULL,
            request_count INT NOT NULL DEFAULT 0, UNIQUE KEY kchat_rate_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE IF NOT EXISTS knowledge_chat_events (
            id INT AUTO_INCREMENT PRIMARY KEY, event_type VARCHAR(32) NOT NULL, user_id INT NULL,
            conversation_id INT NULL, details_json LONGTEXT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY kchat_event_type (event_type), KEY kchat_event_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function createMssql(): void
    {
        $definitions = [
            'knowledge_chat_chunks' => "id INT IDENTITY(1,1) PRIMARY KEY, knowledge_item_id INT NOT NULL, content_id INT NULL, faq_item_id INT NULL, attachment_id INT NULL, chunk_type NVARCHAR(32) NOT NULL, title NVARCHAR(255) NOT NULL, content NVARCHAR(MAX) NOT NULL, content_hash CHAR(64) NOT NULL, metadata_json NVARCHAR(MAX) NULL, sort_order INT NOT NULL DEFAULT 0, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME NULL",
            'knowledge_chat_conversations' => "id INT IDENTITY(1,1) PRIMARY KEY, user_id INT NOT NULL, title NVARCHAR(255) NOT NULL, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME NULL",
            'knowledge_chat_messages' => "id INT IDENTITY(1,1) PRIMARY KEY, conversation_id INT NOT NULL, role NVARCHAR(16) NOT NULL, message NVARCHAR(MAX) NOT NULL, sources_json NVARCHAR(MAX) NULL, token_usage INT NULL, status NVARCHAR(24) NOT NULL DEFAULT 'answered', created_at DATETIME DEFAULT GETDATE()",
            'knowledge_chat_feedback' => "id INT IDENTITY(1,1) PRIMARY KEY, message_id INT NOT NULL, user_id INT NOT NULL, rating SMALLINT NOT NULL, comment NVARCHAR(MAX) NULL, created_at DATETIME DEFAULT GETDATE()",
            'knowledge_chat_rate_limits' => "id INT IDENTITY(1,1) PRIMARY KEY, user_id INT NOT NULL, window_started_at DATETIME NOT NULL, request_count INT NOT NULL DEFAULT 0",
            'knowledge_chat_events' => "id INT IDENTITY(1,1) PRIMARY KEY, event_type NVARCHAR(32) NOT NULL, user_id INT NULL, conversation_id INT NULL, details_json NVARCHAR(MAX) NULL, created_at DATETIME DEFAULT GETDATE()",
        ];
        foreach ($definitions as $table => $definition) {
            $this->addSql("IF OBJECT_ID('" . $table . "', 'U') IS NULL CREATE TABLE " . $table . " (" . $definition . ")");
        }
        $indexes = [
            ['kchat_chunk_item', 'knowledge_chat_chunks', 'knowledge_item_id', false], ['kchat_chunk_content', 'knowledge_chat_chunks', 'content_id', false],
            ['kchat_chunk_faq', 'knowledge_chat_chunks', 'faq_item_id', false], ['kchat_chunk_attachment', 'knowledge_chat_chunks', 'attachment_id', false],
            ['kchat_chunk_type', 'knowledge_chat_chunks', 'chunk_type', false], ['kchat_chunk_hash', 'knowledge_chat_chunks', 'content_hash', false],
            ['kchat_conv_user', 'knowledge_chat_conversations', 'user_id', false], ['kchat_msg_conv', 'knowledge_chat_messages', 'conversation_id', false],
            ['kchat_feedback_once', 'knowledge_chat_feedback', 'message_id, user_id', true], ['kchat_rate_user', 'knowledge_chat_rate_limits', 'user_id', true],
            ['kchat_event_type', 'knowledge_chat_events', 'event_type', false],
        ];
        foreach ($indexes as [$name, $table, $columns, $unique]) {
            $this->addSql("IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name='" . $name . "' AND object_id=OBJECT_ID('" . $table . "')) CREATE " . ($unique ? 'UNIQUE ' : '') . "INDEX " . $name . " ON " . $table . " (" . $columns . ")");
        }
    }

    private function registerRoles(): void
    {
        $acl = \FormaLms\lib\Forma::getAclManager();
        $paths = ['/framework/admin/knowledgeassistant/view', '/framework/admin/knowledgeassistant/manage_settings', '/framework/admin/knowledgeassistant/rebuild_index', '/framework/admin/knowledgeassistant/view_analytics', '/lms/course/public/knowledgeassistant/view'];
        foreach ($paths as $path) {
            $role = $acl->getRole(false, $path);
            $roleId = $role === false ? $acl->registerRole($path, '') : $role[ACL_INFO_IDST];
            $levels = strpos($path, '/lms/') === 0 ? ['/framework/level/godadmin', '/framework/level/admin', '/framework/level/user'] : ['/framework/level/godadmin'];
            foreach ($levels as $level) {
                $group = $acl->getGroupST($level);
                if ($group) {
                    $acl->addToRole($roleId, $group);
                }
            }
        }
    }
}
