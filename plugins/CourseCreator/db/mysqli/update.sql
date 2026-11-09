CREATE TABLE IF NOT EXISTS coursecreator_drafts (
    id INT NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NULL,
    course_id INT NOT NULL,
    kind VARCHAR(16) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'draft',
    created_by INT NOT NULL,
    content_json LONGTEXT NOT NULL,
    sources_json LONGTEXT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY ccreator_draft_course (course_id, created_at),
    KEY ccreator_draft_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
