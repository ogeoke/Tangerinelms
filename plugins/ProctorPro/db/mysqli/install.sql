CREATE TABLE IF NOT EXISTS proctorpro_test (
    id_test INT NOT NULL PRIMARY KEY,
    enabled TINYINT NOT NULL DEFAULT 0,
    use_defaults TINYINT NOT NULL DEFAULT 0,
    notify_email TINYINT NOT NULL DEFAULT 0,
    notify_app TINYINT NOT NULL DEFAULT 0,
    detectors VARCHAR(255) NOT NULL DEFAULT '',
    auto_submit_after INT NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS proctorpro_session (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_track INT NOT NULL,
    id_user INT NOT NULL,
    id_test INT NOT NULL,
    token CHAR(64) NOT NULL,
    storage_dir VARCHAR(64) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    end_reason VARCHAR(30) NULL,
    detectors VARCHAR(255) NOT NULL DEFAULT '',
    reference_embedding TEXT NULL,
    started_at DATETIME NOT NULL,
    last_heartbeat_at DATETIME NOT NULL,
    ended_at DATETIME NULL,
    violation_count INT NOT NULL DEFAULT 0,
    risk_score INT NOT NULL DEFAULT 0,
    media TEXT NULL,
    merge_attempts INT NOT NULL DEFAULT 0,
    merge_error VARCHAR(255) NULL,
    checks TEXT NULL,
    INDEX idx_proctorpro_session_track (id_track),
    INDEX idx_proctorpro_session_test (id_test),
    INDEX idx_proctorpro_session_status (status)
);

CREATE TABLE IF NOT EXISTS proctorpro_violation (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    type VARCHAR(40) NOT NULL,
    severity INT NOT NULL DEFAULT 1,
    occurred_at DATETIME NOT NULL,
    offset_ms INT NOT NULL DEFAULT 0,
    detail VARCHAR(255) NULL,
    snapshot VARCHAR(100) NULL,
    INDEX idx_proctorpro_violation_session (session_id)
);

CREATE TABLE IF NOT EXISTS proctorpro_decision (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    decision VARCHAR(20) NOT NULL,
    notes TEXT NULL,
    decided_by INT NOT NULL,
    decided_at DATETIME NOT NULL,
    INDEX idx_proctorpro_decision_session (session_id)
);

CREATE TABLE IF NOT EXISTS proctorpro_appeal (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    id_user INT NOT NULL,
    message TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    created_at DATETIME NOT NULL,
    response TEXT NULL,
    responded_by INT NULL,
    responded_at DATETIME NULL,
    INDEX idx_proctorpro_appeal_session (session_id)
);


CREATE TABLE IF NOT EXISTS proctorpro_notification (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    session_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL,
    read_at DATETIME NULL,
    INDEX idx_proctorpro_notification_user (id_user, read_at)
);
