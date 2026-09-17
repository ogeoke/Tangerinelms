SET @tangerinelive_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='learning_tangerinelive_meeting' AND COLUMN_NAME='tenant_id')=0, 'ALTER TABLE learning_tangerinelive_meeting ADD tenant_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE tangerinelive_stmt FROM @tangerinelive_sql;
EXECUTE tangerinelive_stmt;
DEALLOCATE PREPARE tangerinelive_stmt;
SET @tangerinelive_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='learning_tangerinelive_meeting' AND INDEX_NAME='idx_tangerinelive_meeting_tenant')=0, 'CREATE INDEX idx_tangerinelive_meeting_tenant ON learning_tangerinelive_meeting (tenant_id)', 'SELECT 1');
PREPARE tangerinelive_stmt FROM @tangerinelive_sql;
EXECUTE tangerinelive_stmt;
DEALLOCATE PREPARE tangerinelive_stmt;

-- Phase 2: widen provider_meeting_id to fit Microsoft Graph onlineMeeting IDs,
-- which can exceed the 255 characters that were sufficient for Zoom's numeric IDs.
SET @tangerinelive_sql = IF((SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='learning_tangerinelive_meeting' AND COLUMN_NAME='provider_meeting_id') < 512, 'ALTER TABLE learning_tangerinelive_meeting MODIFY COLUMN provider_meeting_id VARCHAR(512) NOT NULL', 'SELECT 1');
PREPARE tangerinelive_stmt FROM @tangerinelive_sql;
EXECUTE tangerinelive_stmt;
DEALLOCATE PREPARE tangerinelive_stmt;

-- Phase 2: tenant-aware provider credential storage (Zoom + Microsoft Teams).
CREATE TABLE IF NOT EXISTS learning_tangerinelive_provider_config (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL DEFAULT 0,
    provider VARCHAR(50) NOT NULL,
    config_data TEXT NULL,
    secret_data TEXT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uniq_tenant_provider (tenant_id, provider),
    INDEX idx_provider_config_provider (provider)
);

-- Phase 2: Microsoft Graph access token cache.
CREATE TABLE IF NOT EXISTS learning_tangerinelive_graph_token_cache (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cache_key VARCHAR(64) NOT NULL,
    access_token TEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uniq_cache_key (cache_key)
);
