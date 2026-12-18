IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'attestation')
BEGIN
    CREATE TABLE attestation (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_course INT NOT NULL,
        type VARCHAR(30) NOT NULL,
        placement VARCHAR(10) NOT NULL,
        enabled TINYINT NOT NULL DEFAULT 0,
        active_since DATETIME2 NULL,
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
        created_at DATETIME2 NOT NULL,
        updated_at DATETIME2 NOT NULL
    )
    CREATE INDEX idx_attestation_course ON attestation (id_course)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'attestation_version')
BEGIN
    CREATE TABLE attestation_version (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_attestation INT NOT NULL,
        version INT NOT NULL,
        title NVARCHAR(255) NOT NULL,
        statement NVARCHAR(MAX) NOT NULL,
        response_type VARCHAR(10) NOT NULL,
        accept_label NVARCHAR(100) NOT NULL,
        decline_label NVARCHAR(100) NOT NULL,
        require_full_name TINYINT NOT NULL DEFAULT 0,
        content_hash CHAR(64) NOT NULL,
        created_by INT NOT NULL,
        created_at DATETIME2 NOT NULL
    )
    CREATE UNIQUE INDEX idx_attestation_version_number ON attestation_version (id_attestation, version)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'attestation_submission')
BEGIN
    CREATE TABLE attestation_submission (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_attestation INT NOT NULL,
        version INT NOT NULL,
        id_course INT NOT NULL,
        id_user INT NOT NULL,
        decision VARCHAR(10) NOT NULL,
        submitted_at DATETIME2 NOT NULL,
        typed_name NVARCHAR(255) NULL,
        ip_address VARCHAR(45) NULL,
        username NVARCHAR(255) NOT NULL,
        full_name NVARCHAR(255) NOT NULL,
        employee_id NVARCHAR(255) NULL,
        job_role NVARCHAR(255) NULL,
        course_code NVARCHAR(255) NULL,
        course_name NVARCHAR(255) NOT NULL,
        type VARCHAR(30) NOT NULL,
        placement VARCHAR(10) NOT NULL,
        title NVARCHAR(255) NOT NULL,
        statement NVARCHAR(MAX) NOT NULL,
        response_label NVARCHAR(100) NOT NULL,
        content_hash CHAR(64) NOT NULL
    )
    CREATE INDEX idx_attestation_submission_learner ON attestation_submission (id_user, id_attestation)
    CREATE INDEX idx_attestation_submission_attestation ON attestation_submission (id_attestation)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'attestation_exemption')
BEGIN
    CREATE TABLE attestation_exemption (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_attestation INT NOT NULL,
        id_user INT NOT NULL,
        reason NVARCHAR(1000) NOT NULL,
        granted_by INT NOT NULL,
        granted_at DATETIME2 NOT NULL,
        revoked_by INT NULL,
        revoked_at DATETIME2 NULL
    )
    CREATE INDEX idx_attestation_exemption_learner ON attestation_exemption (id_user, id_attestation)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'attestation_hold')
BEGIN
    CREATE TABLE attestation_hold (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_course INT NOT NULL,
        id_user INT NOT NULL,
        by_activity TINYINT NOT NULL DEFAULT 0,
        held_at DATETIME2 NOT NULL
    )
    CREATE UNIQUE INDEX idx_attestation_hold_learner ON attestation_hold (id_course, id_user)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'attestation_reminder')
BEGIN
    CREATE TABLE attestation_reminder (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_submission INT NOT NULL,
        kind VARCHAR(10) NOT NULL,
        sent_at DATETIME2 NOT NULL
    )
    CREATE UNIQUE INDEX idx_attestation_reminder_once ON attestation_reminder (id_submission, kind)
END;
