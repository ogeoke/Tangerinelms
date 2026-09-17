IF COL_LENGTH('learning_tangerinelive_meeting', 'tenant_id') IS NULL ALTER TABLE learning_tangerinelive_meeting ADD tenant_id INT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name='idx_tangerinelive_meeting_tenant' AND object_id=OBJECT_ID('learning_tangerinelive_meeting')) CREATE INDEX idx_tangerinelive_meeting_tenant ON learning_tangerinelive_meeting (tenant_id);

-- Phase 2: widen provider_meeting_id to fit Microsoft Graph onlineMeeting IDs,
-- which can exceed the 255 characters that were sufficient for Zoom's numeric IDs.
-- Uses INFORMATION_SCHEMA.COLUMNS.CHARACTER_MAXIMUM_LENGTH (character count),
-- not COL_LENGTH() (byte count — NVARCHAR stores 2 bytes/char, so COL_LENGTH
-- would return 510 for today's NVARCHAR(255), not 255; comparing that byte
-- count directly against the 512 target character count is the wrong
-- comparison, even though it happens to still evaluate correctly for this one
-- transition — CHARACTER_MAXIMUM_LENGTH avoids the ambiguity entirely).
IF (SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME='learning_tangerinelive_meeting' AND COLUMN_NAME='provider_meeting_id') < 512 ALTER TABLE learning_tangerinelive_meeting ALTER COLUMN provider_meeting_id NVARCHAR(512) NOT NULL;

-- Phase 2: tenant-aware provider credential storage (Zoom + Microsoft Teams).
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[learning_tangerinelive_provider_config]') AND type = N'U')
BEGIN
    CREATE TABLE learning_tangerinelive_provider_config (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        provider NVARCHAR(50) NOT NULL,
        config_data NVARCHAR(MAX) NULL,
        secret_data NVARCHAR(MAX) NULL,
        enabled BIT NOT NULL DEFAULT 0,
        updated_by BIGINT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )

    CREATE UNIQUE INDEX uniq_tangerinelive_provider_config_tenant_provider
        ON learning_tangerinelive_provider_config(tenant_id, provider)

    CREATE INDEX idx_tangerinelive_provider_config_provider
        ON learning_tangerinelive_provider_config(provider)

END;

-- Phase 2: Microsoft Graph access token cache.
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[learning_tangerinelive_graph_token_cache]') AND type = N'U')
BEGIN
    CREATE TABLE learning_tangerinelive_graph_token_cache (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        cache_key NVARCHAR(64) NOT NULL,
        access_token NVARCHAR(MAX) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )

    CREATE UNIQUE INDEX uniq_tangerinelive_graph_token_cache_key
        ON learning_tangerinelive_graph_token_cache(cache_key)

END;
