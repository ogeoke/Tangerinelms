-- Install
CREATE TABLE IF NOT EXISTS ai_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    file_path TEXT,
    type VARCHAR(50),
    course_id INT NULL,
    visibility_role VARCHAR(100) NULL,
    status VARCHAR(50) DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS ai_chunks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    source_type VARCHAR(50) NOT NULL,
    source_id INT NOT NULL,
    content LONGTEXT NOT NULL,
    embedding LONGTEXT NOT NULL,
    metadata JSON NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_source (source_type, source_id)
);

CREATE TABLE IF NOT EXISTS ai_query_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    conversation_id INT,
    message_id INT,
    query TEXT,
    response TEXT,
    sources JSON,
    rating INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS ai_conversations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NULL,
    status VARCHAR(20) DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX(user_id),
    INDEX(deleted_at)
);

CREATE TABLE IF NOT EXISTS ai_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT NOT NULL,
    sender VARCHAR(10) NOT NULL,
    message TEXT NOT NULL,
    message_type VARCHAR(20) DEFAULT 'ai',
    rating INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(conversation_id)
);

CREATE TABLE IF NOT EXISTS ai_faqs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    question TEXT NOT NULL,
    answer LONGTEXT NOT NULL,
    status ENUM('draft','published') DEFAULT 'draft',
    index_status ENUM('not_indexed','indexed','processing','failed') DEFAULT 'not_indexed',
    created_by INT NULL,
    updated_by INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX(status),
    INDEX idx_faq_index_status (index_status)
);