CREATE TABLE IF NOT EXISTS knowledge_chat_chunks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    knowledge_item_id INT NOT NULL,
    content_id INT NULL,
    faq_item_id INT NULL,
    attachment_id INT NULL,
    chunk_type VARCHAR(32) NOT NULL,
    title VARCHAR(255) NOT NULL,
    content LONGTEXT NOT NULL,
    content_hash CHAR(64) NOT NULL,
    metadata_json LONGTEXT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    KEY kchat_chunk_item (knowledge_item_id),
    KEY kchat_chunk_content (content_id),
    KEY kchat_chunk_faq (faq_item_id),
    KEY kchat_chunk_attachment (attachment_id),
    KEY kchat_chunk_type (chunk_type),
    KEY kchat_chunk_hash (content_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_chat_conversations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    title_is_custom SMALLINT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    archived_at DATETIME NULL,
    archived_by INT NULL,
    KEY kchat_conv_user (user_id),
    KEY kchat_conv_user_archive (user_id, archived_at),
    KEY kchat_conv_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_chat_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT NOT NULL,
    role VARCHAR(16) NOT NULL,
    message LONGTEXT NOT NULL,
    sources_json LONGTEXT NULL,
    token_usage INT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'answered',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY kchat_msg_conv (conversation_id),
    KEY kchat_msg_role (role),
    KEY kchat_msg_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_chat_feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id INT NOT NULL,
    user_id INT NOT NULL,
    rating SMALLINT NOT NULL,
    comment TEXT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY kchat_feedback_once (message_id, user_id),
    KEY kchat_feedback_rating (rating)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_chat_rate_limits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    window_started_at DATETIME NOT NULL,
    request_count INT NOT NULL DEFAULT 0,
    UNIQUE KEY kchat_rate_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_chat_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(32) NOT NULL,
    user_id INT NULL,
    conversation_id INT NULL,
    details_json LONGTEXT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY kchat_event_type (event_type),
    KEY kchat_event_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS knowledge_chat_embeddings (
    content_hash CHAR(64) NOT NULL,
    model VARCHAR(64) NOT NULL,
    dimensions INT NOT NULL,
    vector_data LONGTEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (content_hash, model, dimensions)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
