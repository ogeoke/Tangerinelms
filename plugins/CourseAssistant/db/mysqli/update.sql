CREATE TABLE IF NOT EXISTS courseassistant_index (
    course_id INT NOT NULL,
    tenant_id INT UNSIGNED NULL,
    signature CHAR(40) NOT NULL,
    summary_json LONGTEXT NULL,
    indexed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (course_id),
    KEY cassist_index_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courseassistant_chunks (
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

CREATE TABLE IF NOT EXISTS courseassistant_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(32) NOT NULL,
    user_id INT NOT NULL,
    details_json LONGTEXT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY cassist_event_type (event_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courseassistant_memory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    course_id INT NOT NULL,
    tenant_id INT NULL,
    thread_id INT NOT NULL DEFAULT 0,
    role VARCHAR(10) NOT NULL,
    content VARCHAR(2000) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY cassist_memory_learner (user_id, course_id, id),
    KEY cassist_memory_thread (thread_id, id),
    KEY cassist_memory_age (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courseassistant_threads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    course_id INT NOT NULL,
    tenant_id INT NULL,
    title VARCHAR(80) NOT NULL DEFAULT '',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY cassist_thread_learner (user_id, course_id, updated_at),
    KEY cassist_thread_age (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
