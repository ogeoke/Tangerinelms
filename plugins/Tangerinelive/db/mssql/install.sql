-- =========================================================
-- INSTALL SCRIPT (MSSQL)
-- =========================================================

-- =========================================================
-- learning_tangerinelive_meeting
-- =========================================================

IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[learning_tangerinelive_meeting]') AND type = N'U')
BEGIN

    CREATE TABLE learning_tangerinelive_meeting (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        provider NVARCHAR(50) NOT NULL DEFAULT 'jitsimeet',
        provider_meeting_id NVARCHAR(512) NOT NULL,
        provider_uuid NVARCHAR(255) NULL,
        course_id BIGINT NULL,
        creator_id BIGINT NOT NULL,
        title NVARCHAR(255) NOT NULL,
        description NVARCHAR(MAX) NULL,
        meeting_type NVARCHAR(20) NOT NULL DEFAULT 'general' CHECK (meeting_type IN ('general', 'course')),
        access_mode NVARCHAR(50) NOT NULL DEFAULT 'organization' CHECK (access_mode IN ('course_enrollment','restricted_participants','organization')),
        status NVARCHAR(20) NOT NULL DEFAULT 'scheduled' CHECK (status IN ('scheduled','live','ended','cancelled')),
        timezone NVARCHAR(100) NOT NULL DEFAULT 'UTC',
        start_time DATETIME NOT NULL,
        end_time DATETIME NULL,
        started_at DATETIME NULL,
        ended_at DATETIME NULL,
        cancelled_at DATETIME NULL,
        scheduled_duration_minutes INT NULL,
        provider_meeting_url NVARCHAR(MAX) NULL,
        meeting_password NVARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE(),
        tenant_id INT NULL
    )

    CREATE INDEX idx_tangerinelive_meeting_provider
        ON learning_tangerinelive_meeting(provider)

    CREATE INDEX idx_tangerinelive_meeting_course
        ON learning_tangerinelive_meeting(course_id)

    CREATE INDEX idx_tangerinelive_meeting_creator
        ON learning_tangerinelive_meeting(creator_id)

    CREATE INDEX idx_tangerinelive_meeting_status
        ON learning_tangerinelive_meeting(status)

    CREATE INDEX idx_tangerinelive_meeting_start_time
        ON learning_tangerinelive_meeting(start_time)

    CREATE INDEX idx_tangerinelive_meeting_tenant
        ON learning_tangerinelive_meeting(tenant_id)

END;



-- =========================================================
-- learning_tangerinelive_meeting_access
-- =========================================================

IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[learning_tangerinelive_meeting_access]') AND type = N'U')
BEGIN
    CREATE TABLE learning_tangerinelive_meeting_access (
           id BIGINT IDENTITY(1,1) PRIMARY KEY,
           meeting_id BIGINT NOT NULL,
           access_idst BIGINT NOT NULL,
           access_type NVARCHAR(20) NOT NULL DEFAULT 'user' CHECK (access_type IN ('user','group','orgchart','fncrole')),
           created_by BIGINT NOT NULL,
           created_at DATETIME NOT NULL DEFAULT GETDATE()
    )

    CREATE INDEX idx_tangerinelive_access_meeting
        ON learning_tangerinelive_meeting_access(meeting_id)

    CREATE INDEX idx_tangerinelive_access_idst
        ON learning_tangerinelive_meeting_access(access_idst)

    CREATE INDEX idx_tangerinelive_access_type
        ON learning_tangerinelive_meeting_access(access_type)

    CREATE UNIQUE INDEX uniq_tangerinelive_meeting_access
        ON learning_tangerinelive_meeting_access(meeting_id,access_type,access_idst)
END;


-- =========================================================
-- learning_tangerinelive_meeting_attendance
-- =========================================================

IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[learning_tangerinelive_meeting_attendance]') AND type = N'U')
BEGIN
    CREATE TABLE learning_tangerinelive_meeting_attendance (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        meeting_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL,
        provider_participant_id NVARCHAR(255) NULL,
        role NVARCHAR(20) NOT NULL DEFAULT 'participant' CHECK (role IN ('host','co_host','participant')),
        joined_at DATETIME NULL,
        left_at DATETIME NULL,
        total_duration_minutes INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )

    CREATE UNIQUE INDEX uniq_tangerinelive_meeting_user
        ON learning_tangerinelive_meeting_attendance(meeting_id,user_id)

    CREATE INDEX idx_tangerinelive_attendance_meeting
        ON learning_tangerinelive_meeting_attendance(meeting_id)

    CREATE INDEX idx_tangerinelive_attendance_user
        ON learning_tangerinelive_meeting_attendance(user_id)


END;


-- =========================================================
-- learning_tangerinelive_meeting_sessions
-- =========================================================

IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[learning_tangerinelive_meeting_sessions]') AND type = N'U')
BEGIN
    CREATE TABLE learning_tangerinelive_meeting_sessions (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        meeting_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL,
        session_number INT NOT NULL DEFAULT 1,
        provider_participant_id NVARCHAR(255) NULL,
        joined_at DATETIME NOT NULL,
        left_at DATETIME NULL,
        duration_minutes INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )

    CREATE INDEX idx_tangerinelive_session_meeting_user
        ON learning_tangerinelive_meeting_sessions(meeting_id, user_id)

    CREATE INDEX idx_tangerinelive_session_meeting
        ON learning_tangerinelive_meeting_sessions(meeting_id)

    CREATE INDEX idx_tangerinelive_session_user
        ON learning_tangerinelive_meeting_sessions(user_id)

    CREATE INDEX idx_tangerinelive_session_number
        ON learning_tangerinelive_meeting_sessions(meeting_id, user_id, session_number)

END;


-- =========================================================
-- learning_tangerinelive_provider_config (Phase 2: tenant-aware provider
-- credentials). tenant_id = 0 is the sentinel for the default/enterprise
-- configuration (used by non-cloud installs, and as the cloud fallback when
-- a tenant has not configured its own credentials). config_data holds
-- non-secret fields as JSON; secret_data holds secret fields as JSON,
-- encrypted at rest.
-- =========================================================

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


-- =========================================================
-- learning_tangerinelive_graph_token_cache (Phase 2: caches Microsoft Graph
-- OAuth access tokens so we don't request a new one per API call).
-- access_token is encrypted at rest; never logged.
-- =========================================================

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
