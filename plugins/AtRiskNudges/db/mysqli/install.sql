CREATE TABLE IF NOT EXISTS arn_nudge (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    user_id INT NOT NULL,
    course_id INT NOT NULL,
    level VARCHAR(10) NOT NULL,
    due_date DATE NOT NULL,
    days_left INT NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'suggested',
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    acted_by INT NOT NULL DEFAULT 0,
    acted_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY arn_once (user_id, course_id),
    KEY arn_status (status, tenant_id, days_left)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
