-- Install
CREATE TABLE IF NOT EXISTS core_email_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recipient VARCHAR(255) NOT NULL,
    sender VARCHAR(255) DEFAULT NULL,
    subject VARCHAR(255) NOT NULL,
    body LONGTEXT NOT NULL,
    attachments TEXT DEFAULT NULL,
    params TEXT DEFAULT NULL,
    status VARCHAR(20) DEFAULT 'pending',
    attempts INT DEFAULT 0,
    max_attempts INT DEFAULT 3,
    last_error TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE INDEX idx_email_queue_status ON core_email_queue (status);
CREATE INDEX idx_email_queue_recipient ON core_email_queue (recipient);
