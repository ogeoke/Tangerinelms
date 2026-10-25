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


SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_conversations' AND COLUMN_NAME = 'course_id') = 0, 'ALTER TABLE knowledge_chat_conversations ADD course_id INT NULL AFTER user_id, ADD tenant_id INT NULL AFTER course_id', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;

SET @ka_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'knowledge_chat_conversations' AND INDEX_NAME = 'kchat_conv_course') = 0, 'CREATE INDEX kchat_conv_course ON knowledge_chat_conversations (user_id, course_id, archived_at)', 'SELECT 1');
PREPARE ka_stmt FROM @ka_sql;
EXECUTE ka_stmt;
DEALLOCATE PREPARE ka_stmt;

-- ---- help inside a course: the course content index (formerly the Course Assistant plugin) ----
CREATE TABLE IF NOT EXISTS knowledge_course_index (
    course_id INT NOT NULL,
    tenant_id INT UNSIGNED NULL,
    signature CHAR(40) NOT NULL,
    summary_json LONGTEXT NULL,
    indexed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (course_id),
    KEY cassist_index_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_course_chunks (
    id INT NOT NULL AUTO_INCREMENT,
    course_id INT NOT NULL,
    tenant_id INT UNSIGNED NULL,
    source_id INT NOT NULL,
    source_title VARCHAR(255) NOT NULL,
    source_type VARCHAR(32) NOT NULL,
    title VARCHAR(255) NOT NULL,
    content LONGTEXT NOT NULL,
    content_hash CHAR(64) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY cassist_chunk_once (course_id, source_id, sort_order),
    KEY cassist_chunk_hash (content_hash),
    KEY cassist_chunk_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_course_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(32) NOT NULL,
    user_id INT NOT NULL,
    details_json LONGTEXT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY cassist_event_type (event_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- the course help keeps its conversations in the assistant's own tables now
DROP TABLE IF EXISTS courseassistant_memory;
DROP TABLE IF EXISTS courseassistant_threads;

-- token top-ups: the bundles the platform sells, what clients asked for and paid, and the bought tokens that carry over until used (tenant 0 is the platform)
CREATE TABLE IF NOT EXISTS aicore_token_tiers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    tokens BIGINT NOT NULL,
    price DECIMAL(14,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'NGN',
    active TINYINT NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_topups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NOT NULL,
    tier_id INT NULL,
    tier_name VARCHAR(80) NOT NULL,
    tokens BIGINT NOT NULL,
    price DECIMAL(14,2) NOT NULL,
    currency CHAR(3) NOT NULL,
    method VARCHAR(12) NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'pending',
    reference VARCHAR(40) NOT NULL,
    provider_ref VARCHAR(100) NULL,
    po_number VARCHAR(80) NULL,
    note VARCHAR(500) NULL,
    requested_by INT NULL,
    requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    paid_at DATETIME NULL,
    decided_by INT NULL,
    decided_at DATETIME NULL,
    UNIQUE KEY aicore_topups_ref (reference),
    KEY aicore_topups_tenant (tenant_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aicore_token_credit (
    tenant_id INT NOT NULL PRIMARY KEY,
    balance BIGINT NOT NULL DEFAULT 0,
    purchased BIGINT NOT NULL DEFAULT 0,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
