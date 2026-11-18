IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'proctorpro_test')
BEGIN
    CREATE TABLE proctorpro_test (
        id_test INT NOT NULL PRIMARY KEY,
        enabled TINYINT NOT NULL DEFAULT 0,
        use_defaults TINYINT NOT NULL DEFAULT 0,
        notify_email TINYINT NOT NULL DEFAULT 0,
        notify_app TINYINT NOT NULL DEFAULT 0,
        detectors VARCHAR(255) NOT NULL DEFAULT '',
        auto_submit_after INT NOT NULL DEFAULT 0
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'proctorpro_session')
BEGIN
    CREATE TABLE proctorpro_session (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_track INT NOT NULL,
        id_user INT NOT NULL,
        id_test INT NOT NULL,
        token CHAR(64) NOT NULL,
        storage_dir VARCHAR(64) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        end_reason VARCHAR(30) NULL,
        detectors VARCHAR(255) NOT NULL DEFAULT '',
        reference_embedding NVARCHAR(MAX) NULL,
        started_at DATETIME2 NOT NULL,
        last_heartbeat_at DATETIME2 NOT NULL,
        ended_at DATETIME2 NULL,
        violation_count INT NOT NULL DEFAULT 0,
        risk_score INT NOT NULL DEFAULT 0,
        media NVARCHAR(MAX) NULL,
        merge_attempts INT NOT NULL DEFAULT 0,
        merge_error NVARCHAR(255) NULL,
        checks NVARCHAR(MAX) NULL
    )
    CREATE INDEX idx_proctorpro_session_track ON proctorpro_session (id_track)
    CREATE INDEX idx_proctorpro_session_test ON proctorpro_session (id_test)
    CREATE INDEX idx_proctorpro_session_status ON proctorpro_session (status)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'proctorpro_violation')
BEGIN
    CREATE TABLE proctorpro_violation (
        id INT IDENTITY(1,1) PRIMARY KEY,
        session_id INT NOT NULL,
        type VARCHAR(40) NOT NULL,
        severity INT NOT NULL DEFAULT 1,
        occurred_at DATETIME2 NOT NULL,
        offset_ms INT NOT NULL DEFAULT 0,
        detail NVARCHAR(255) NULL,
        snapshot VARCHAR(100) NULL
    )
    CREATE INDEX idx_proctorpro_violation_session ON proctorpro_violation (session_id)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'proctorpro_decision')
BEGIN
    CREATE TABLE proctorpro_decision (
        id INT IDENTITY(1,1) PRIMARY KEY,
        session_id INT NOT NULL,
        decision VARCHAR(20) NOT NULL,
        notes NVARCHAR(MAX) NULL,
        decided_by INT NOT NULL,
        decided_at DATETIME2 NOT NULL
    )
    CREATE INDEX idx_proctorpro_decision_session ON proctorpro_decision (session_id)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'proctorpro_appeal')
BEGIN
    CREATE TABLE proctorpro_appeal (
        id INT IDENTITY(1,1) PRIMARY KEY,
        session_id INT NOT NULL,
        id_user INT NOT NULL,
        message NVARCHAR(MAX) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'open',
        created_at DATETIME2 NOT NULL,
        response NVARCHAR(MAX) NULL,
        responded_by INT NULL,
        responded_at DATETIME2 NULL
    )
    CREATE INDEX idx_proctorpro_appeal_session ON proctorpro_appeal (session_id)
END;


IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'proctorpro_notification')
BEGIN
    CREATE TABLE proctorpro_notification (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_user INT NOT NULL,
        session_id INT NOT NULL,
        title NVARCHAR(255) NOT NULL,
        created_at DATETIME2 NOT NULL,
        read_at DATETIME2 NULL
    )
    CREATE INDEX idx_proctorpro_notification_user ON proctorpro_notification (id_user, read_at)
END;
