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
