-- Install

-- Creating the learning_tangerinelive_meeting table
CREATE TABLE IF NOT EXISTS learning_tangerinelive_meeting (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(50) NOT NULL DEFAULT 'jitsimeet',
    provider_meeting_id VARCHAR(512) NOT NULL,
    provider_uuid VARCHAR(255) NULL,
    course_id BIGINT UNSIGNED NULL,
    creator_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    meeting_type ENUM('general','course') NOT NULL DEFAULT 'general',
    access_mode ENUM('course_enrollment','restricted_participants','organization') NOT NULL DEFAULT 'organization',
    status ENUM('scheduled','live','ended','cancelled') NOT NULL DEFAULT 'scheduled',
    timezone VARCHAR(100) NOT NULL DEFAULT 'UTC',
    start_time DATETIME NOT NULL,
    end_time DATETIME NULL,
    started_at DATETIME NULL,
    ended_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    scheduled_duration_minutes INT NULL,
    provider_meeting_url TEXT NULL,
    meeting_password VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    tenant_id INT UNSIGNED NULL,

    INDEX idx_provider (provider),
    INDEX idx_course (course_id),
    INDEX idx_creator (creator_id),
    INDEX idx_status (status),
    INDEX idx_start_time (start_time),
    INDEX idx_tangerinelive_meeting_tenant (tenant_id)
);

-- Creating the learning_tangerinelive_meeting_access table
CREATE TABLE IF NOT EXISTS learning_tangerinelive_meeting_access (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_id BIGINT UNSIGNED NOT NULL,
    access_idst BIGINT UNSIGNED NOT NULL,
    access_type ENUM('user','group','orgchart','fncrole') NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_meeting (meeting_id),
    INDEX idx_access_idst (access_idst),
    INDEX idx_access_type (access_type),
    UNIQUE KEY uniq_meeting_access (meeting_id,access_type,access_idst)
);

-- Creating the learning_tangerinelive_meeting_attendance table
CREATE TABLE IF NOT EXISTS learning_tangerinelive_meeting_attendance (
     id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
     meeting_id BIGINT UNSIGNED NOT NULL,
     user_id BIGINT UNSIGNED NOT NULL,
     provider_participant_id VARCHAR(255) NULL,
    role ENUM('host','co_host','participant') NOT NULL DEFAULT 'participant',
    joined_at DATETIME NULL,
    left_at DATETIME NULL,
    total_duration_minutes INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_meeting_user (meeting_id,user_id),
    INDEX idx_meeting (meeting_id),
    INDEX idx_user (user_id)
);

-- Creating the learning_tangerinelive_meeting_sessions table for tracking join/leave sessions
CREATE TABLE IF NOT EXISTS learning_tangerinelive_meeting_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    session_number INT NOT NULL DEFAULT 1,
    provider_participant_id VARCHAR(255) NULL,
    joined_at DATETIME NOT NULL,
    left_at DATETIME NULL,
    duration_minutes INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_session_meeting_user (meeting_id, user_id),
    INDEX idx_session_meeting (meeting_id),
    INDEX idx_session_user (user_id),
    INDEX idx_session_number (meeting_id, user_id, session_number)
);

-- Creating the learning_tangerinelive_provider_config table (Phase 2: tenant-aware
-- provider credentials). tenant_id = 0 is the sentinel for the default/enterprise
-- configuration (used by non-cloud installs, and as the cloud fallback when a
-- tenant has not configured its own credentials). config_data holds non-secret
-- fields as JSON; secret_data holds secret fields as JSON, encrypted at rest.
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

-- Creating the learning_tangerinelive_graph_token_cache table (Phase 2: caches
-- Microsoft Graph OAuth access tokens so we don't request a new one per API call).
-- access_token is encrypted at rest; never logged.
CREATE TABLE IF NOT EXISTS learning_tangerinelive_graph_token_cache (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cache_key VARCHAR(64) NOT NULL,
    access_token TEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uniq_cache_key (cache_key)
);

