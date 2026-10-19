-- PluginmanagerAdm imports this file when updating the plugin.
-- Keep every statement idempotent because the same file runs on future updates.
IF COL_LENGTH('knowledge_chat_conversations', 'archived_at') IS NULL
    ALTER TABLE knowledge_chat_conversations ADD archived_at DATETIME NULL;

IF OBJECT_ID('knowledge_chat_unanswered', 'U') IS NULL
BEGIN
    CREATE TABLE knowledge_chat_unanswered (
        id INT IDENTITY(1,1) PRIMARY KEY,
        normalized_question NVARCHAR(191) NOT NULL,
        sample_question NVARCHAR(500) NOT NULL,
        occurrence_count INT NOT NULL DEFAULT 1,
        last_confidence_level NVARCHAR(16) NOT NULL,
        best_match_item_id INT NULL,
        best_match_score DECIMAL(10,2) NULL,
        first_seen_at DATETIME NOT NULL,
        last_seen_at DATETIME NOT NULL,
        status NVARCHAR(16) NOT NULL DEFAULT 'open',
        resolved_knowledge_item_id INT NULL,
        resolved_at DATETIME NULL,
        resolved_by INT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL
    )
    CREATE UNIQUE INDEX kchat_unanswered_question ON knowledge_chat_unanswered (normalized_question)
    CREATE INDEX kchat_unanswered_priority ON knowledge_chat_unanswered (status, occurrence_count, last_seen_at)
    CREATE INDEX kchat_unanswered_resolution ON knowledge_chat_unanswered (resolved_knowledge_item_id)
END;

IF COL_LENGTH('knowledge_chat_unanswered', 'resolved_knowledge_item_id') IS NULL
    ALTER TABLE knowledge_chat_unanswered ADD resolved_knowledge_item_id INT NULL;
IF COL_LENGTH('knowledge_chat_unanswered', 'resolved_at') IS NULL
    ALTER TABLE knowledge_chat_unanswered ADD resolved_at DATETIME NULL;
IF COL_LENGTH('knowledge_chat_unanswered', 'resolved_by') IS NULL
    ALTER TABLE knowledge_chat_unanswered ADD resolved_by INT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kchat_unanswered_resolution' AND object_id = OBJECT_ID('knowledge_chat_unanswered'))
    CREATE INDEX kchat_unanswered_resolution ON knowledge_chat_unanswered (resolved_knowledge_item_id);

UPDATE knowledge_chat_unanswered SET status = CASE WHEN status IN ('resolved','reviewing') THEN 'open' ELSE status END, resolved_knowledge_item_id = NULL, resolved_at = NULL, resolved_by = NULL, updated_at = GETDATE() WHERE resolved_knowledge_item_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM knowledge_items ki WHERE ki.id = knowledge_chat_unanswered.resolved_knowledge_item_id);

IF COL_LENGTH('knowledge_chat_conversations', 'title_is_custom') IS NULL
    ALTER TABLE knowledge_chat_conversations ADD title_is_custom SMALLINT NOT NULL CONSTRAINT DF_kchat_conv_title_custom DEFAULT 0;

IF COL_LENGTH('knowledge_chat_conversations', 'archived_by') IS NULL
    ALTER TABLE knowledge_chat_conversations ADD archived_by INT NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kchat_conv_user_archive' AND object_id = OBJECT_ID('knowledge_chat_conversations'))
    CREATE INDEX kchat_conv_user_archive ON knowledge_chat_conversations (user_id, archived_at);

-- 1.5.0: knowledge gaps are grouped per tenant (0 = the main site, and every gap recorded before 1.5.0).
IF COL_LENGTH('knowledge_chat_unanswered', 'tenant_id') IS NULL
    ALTER TABLE knowledge_chat_unanswered ADD tenant_id INT NOT NULL CONSTRAINT DF_kchat_unanswered_tenant DEFAULT 0;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kchat_unanswered_tenant_question' AND object_id = OBJECT_ID('knowledge_chat_unanswered'))
    CREATE UNIQUE INDEX kchat_unanswered_tenant_question ON knowledge_chat_unanswered (tenant_id, normalized_question);
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'kchat_unanswered_question' AND object_id = OBJECT_ID('knowledge_chat_unanswered'))
    DROP INDEX kchat_unanswered_question ON knowledge_chat_unanswered;
