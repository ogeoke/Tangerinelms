-- PluginmanagerAdm imports this file when updating the plugin.
-- Keep every statement idempotent because the same file runs on future updates.
SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_conversations' AND COLUMN_NAME = 'archived_at') = 0, 'ALTER TABLE knowledge_chat_conversations ADD archived_at DATETIME NULL AFTER updated_at', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;

CREATE TABLE IF NOT EXISTS knowledge_chat_unanswered (
    id INT AUTO_INCREMENT PRIMARY KEY,
    normalized_question VARCHAR(191) NOT NULL,
    sample_question VARCHAR(500) NOT NULL,
    occurrence_count INT NOT NULL DEFAULT 1,
    last_confidence_level VARCHAR(16) NOT NULL,
    best_match_item_id INT NULL,
    best_match_score DECIMAL(10,2) NULL,
    first_seen_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'open',
    resolved_knowledge_item_id INT NULL,
    resolved_at DATETIME NULL,
    resolved_by INT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY kchat_unanswered_question (normalized_question),
    KEY kchat_unanswered_priority (status, occurrence_count, last_seen_at),
    KEY kchat_unanswered_resolution (resolved_knowledge_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_unanswered' AND COLUMN_NAME = 'resolved_knowledge_item_id') = 0, 'ALTER TABLE knowledge_chat_unanswered ADD resolved_knowledge_item_id INT NULL AFTER status', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;
SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_unanswered' AND COLUMN_NAME = 'resolved_at') = 0, 'ALTER TABLE knowledge_chat_unanswered ADD resolved_at DATETIME NULL AFTER resolved_knowledge_item_id', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;
SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_unanswered' AND COLUMN_NAME = 'resolved_by') = 0, 'ALTER TABLE knowledge_chat_unanswered ADD resolved_by INT NULL AFTER resolved_at', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;
SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_unanswered' AND INDEX_NAME = 'kchat_unanswered_resolution') = 0, 'CREATE INDEX kchat_unanswered_resolution ON knowledge_chat_unanswered (resolved_knowledge_item_id)', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;

UPDATE knowledge_chat_unanswered SET status = CASE WHEN status IN ('resolved','reviewing') THEN 'open' ELSE status END, resolved_knowledge_item_id = NULL, resolved_at = NULL, resolved_by = NULL, updated_at = CURRENT_TIMESTAMP WHERE resolved_knowledge_item_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM knowledge_items ki WHERE ki.id = knowledge_chat_unanswered.resolved_knowledge_item_id);

SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_conversations' AND COLUMN_NAME = 'title_is_custom') = 0, 'ALTER TABLE knowledge_chat_conversations ADD title_is_custom SMALLINT NOT NULL DEFAULT 0 AFTER title', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;

SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_conversations' AND COLUMN_NAME = 'archived_by') = 0, 'ALTER TABLE knowledge_chat_conversations ADD archived_by INT NULL AFTER archived_at', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;

SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_conversations' AND INDEX_NAME = 'kchat_conv_user_archive') = 0, 'CREATE INDEX kchat_conv_user_archive ON knowledge_chat_conversations (user_id, archived_at)', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;


-- ---- the AI engine (usage count, limits, embeddings, unanswered questions): formerly the AI Core plugin ----
CREATE TABLE IF NOT EXISTS aicore_embeddings (
    content_hash CHAR(64) NOT NULL,
    model VARCHAR(64) NOT NULL,
    dimensions INT NOT NULL,
    vector_data LONGTEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (content_hash, model, dimensions)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_rate_limits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    scope VARCHAR(40) NOT NULL,
    window_started_at DATETIME NOT NULL,
    request_count INT NOT NULL DEFAULT 0,
    UNIQUE KEY aicore_rate_user_scope (user_id, scope)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_usage (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    plugin VARCHAR(40) NOT NULL,
    kind VARCHAR(16) NOT NULL,
    tokens INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY aicore_usage_month (tenant_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_unanswered (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    plugin VARCHAR(40) NOT NULL,
    course_id INT NOT NULL,
    question_key CHAR(40) NOT NULL,
    question VARCHAR(300) NOT NULL,
    times INT NOT NULL DEFAULT 1,
    status VARCHAR(12) NOT NULL DEFAULT 'open',
    draft_id INT NULL,
    first_seen DATETIME NOT NULL,
    last_seen DATETIME NOT NULL,
    KEY aicore_unanswered_course (course_id, status, last_seen),
    KEY aicore_unanswered_key (course_id, question_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_tenant_limits (
    tenant_id INT NOT NULL PRIMARY KEY,
    token_limit BIGINT NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_limit_notices (
    tenant_id INT NOT NULL,
    month_key CHAR(7) NOT NULL,
    level INT NOT NULL,
    notified_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, month_key, level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_usage_month (
    tenant_id INT NOT NULL,
    month_key CHAR(7) NOT NULL,
    tokens BIGINT NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id, month_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_user_day (
    user_id INT NOT NULL,
    day_key CHAR(10) NOT NULL,
    tokens BIGINT NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, day_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
