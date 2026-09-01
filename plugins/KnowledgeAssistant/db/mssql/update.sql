-- PluginmanagerAdm imports this file when updating the plugin.
-- Keep every statement idempotent because the same file runs on future updates.
IF COL_LENGTH('knowledge_chat_conversations', 'archived_at') IS NULL
    ALTER TABLE knowledge_chat_conversations ADD archived_at DATETIME NULL;

IF COL_LENGTH('knowledge_chat_conversations', 'title_is_custom') IS NULL
    ALTER TABLE knowledge_chat_conversations ADD title_is_custom SMALLINT NOT NULL CONSTRAINT DF_kchat_conv_title_custom DEFAULT 0;

IF COL_LENGTH('knowledge_chat_conversations', 'archived_by') IS NULL
    ALTER TABLE knowledge_chat_conversations ADD archived_by INT NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kchat_conv_user_archive' AND object_id = OBJECT_ID('knowledge_chat_conversations'))
    CREATE INDEX kchat_conv_user_archive ON knowledge_chat_conversations (user_id, archived_at);
