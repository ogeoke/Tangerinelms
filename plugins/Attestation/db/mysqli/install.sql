CREATE TABLE IF NOT EXISTS attestation (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_course INT NOT NULL,
    type VARCHAR(30) NOT NULL,
    placement VARCHAR(10) NOT NULL,
    enabled TINYINT NOT NULL DEFAULT 0,
    active_since DATETIME NULL,
    mandatory TINYINT NOT NULL DEFAULT 1,
    block_progress TINYINT NOT NULL DEFAULT 0,
    block_completion TINYINT NOT NULL DEFAULT 0,
    block_certificate TINYINT NOT NULL DEFAULT 0,
    allow_resubmission TINYINT NOT NULL DEFAULT 0,
    notify_decline TINYINT NOT NULL DEFAULT 0,
    valid_from DATE NULL,
    valid_months INT NOT NULL DEFAULT 0,
    renew_on DATE NULL,
    version INT NOT NULL DEFAULT 1,
    min_version INT NOT NULL DEFAULT 1,
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_attestation_course (id_course)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attestation_version (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_attestation INT NOT NULL,
    version INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    statement MEDIUMTEXT NOT NULL,
    response_type VARCHAR(10) NOT NULL,
    accept_label VARCHAR(100) NOT NULL,
    decline_label VARCHAR(100) NOT NULL,
    require_full_name TINYINT NOT NULL DEFAULT 0,
    content_hash CHAR(64) NOT NULL,
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE INDEX idx_attestation_version_number (id_attestation, version)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attestation_submission (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_attestation INT NOT NULL,
    version INT NOT NULL,
    id_course INT NOT NULL,
    id_user INT NOT NULL,
    decision VARCHAR(10) NOT NULL,
    submitted_at DATETIME NOT NULL,
    typed_name VARCHAR(255) NULL,
    ip_address VARCHAR(45) NULL,
    username VARCHAR(255) NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    employee_id VARCHAR(255) NULL,
    job_role VARCHAR(255) NULL,
    course_code VARCHAR(255) NULL,
    course_name VARCHAR(255) NOT NULL,
    type VARCHAR(30) NOT NULL,
    placement VARCHAR(10) NOT NULL,
    title VARCHAR(255) NOT NULL,
    statement MEDIUMTEXT NOT NULL,
    response_label VARCHAR(100) NOT NULL,
    content_hash CHAR(64) NOT NULL,
    INDEX idx_attestation_submission_learner (id_user, id_attestation),
    INDEX idx_attestation_submission_attestation (id_attestation)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attestation_exemption (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_attestation INT NOT NULL,
    id_user INT NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    granted_by INT NOT NULL,
    granted_at DATETIME NOT NULL,
    revoked_by INT NULL,
    revoked_at DATETIME NULL,
    INDEX idx_attestation_exemption_learner (id_user, id_attestation)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attestation_hold (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_course INT NOT NULL,
    id_user INT NOT NULL,
    by_activity TINYINT NOT NULL DEFAULT 0,
    held_at DATETIME NOT NULL,
    UNIQUE INDEX idx_attestation_hold_learner (id_course, id_user)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attestation_reminder (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_submission INT NOT NULL,
    kind VARCHAR(10) NOT NULL,
    sent_at DATETIME NOT NULL,
    UNIQUE INDEX idx_attestation_reminder_once (id_submission, kind)
) DEFAULT CHARSET=utf8mb4;
