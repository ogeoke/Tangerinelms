-- Talent Marketplace. Every table carries tenant_id (0 = the main site / a single-company installation).

IF OBJECT_ID('tm_opportunity', 'U') IS NULL
BEGIN
    CREATE TABLE tm_opportunity (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        title NVARCHAR(200) NOT NULL,
        description NVARCHAR(MAX) NULL,
        id_fncrole INT NOT NULL,
        role_name NVARCHAR(255) NOT NULL,
        department_code NVARCHAR(50) NULL,
        start_date DATE NULL,
        end_date DATE NULL,
        apply_by DATE NULL,
        places_total INT NOT NULL DEFAULT 1,
        places_taken INT NOT NULL DEFAULT 0,
        status NVARCHAR(12) NOT NULL DEFAULT 'draft',
        created_by INT NOT NULL,
        version INT NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME NULL,
        published_at DATETIME NULL
    )
    CREATE INDEX tm_opp_tenant_status ON tm_opportunity (tenant_id, status)
    CREATE INDEX tm_opp_role ON tm_opportunity (tenant_id, id_fncrole)
END;

IF OBJECT_ID('tm_opportunity_competence', 'U') IS NULL
BEGIN
    CREATE TABLE tm_opportunity_competence (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_opportunity BIGINT NOT NULL,
        id_competence INT NOT NULL,
        min_score FLOAT NULL,
        importance NVARCHAR(10) NOT NULL DEFAULT 'required',
        source NVARCHAR(10) NOT NULL DEFAULT 'manual'
    )
    CREATE UNIQUE INDEX tm_oppcomp_once ON tm_opportunity_competence (id_opportunity, id_competence)
    CREATE INDEX tm_oppcomp_tenant ON tm_opportunity_competence (tenant_id)
END;

IF OBJECT_ID('tm_application', 'U') IS NULL
BEGIN
    CREATE TABLE tm_application (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_opportunity BIGINT NOT NULL,
        id_user INT NOT NULL,
        status NVARCHAR(12) NOT NULL DEFAULT 'submitted',
        motivation NVARCHAR(MAX) NULL,
        share_interests TINYINT NOT NULL DEFAULT 0,
        match_snapshot NVARCHAR(MAX) NULL,
        applied_at DATETIME DEFAULT GETDATE(),
        decided_by INT NULL,
        decided_at DATETIME NULL,
        decision_note NVARCHAR(500) NULL,
        updated_at DATETIME NULL
    )
    CREATE UNIQUE INDEX tm_app_once ON tm_application (id_opportunity, id_user)
    CREATE INDEX tm_app_user ON tm_application (tenant_id, id_user)
    CREATE INDEX tm_app_opp ON tm_application (tenant_id, id_opportunity, status)
END;

IF OBJECT_ID('tm_application_event', 'U') IS NULL
BEGIN
    CREATE TABLE tm_application_event (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_application BIGINT NOT NULL,
        from_status NVARCHAR(12) NULL,
        to_status NVARCHAR(12) NOT NULL,
        actor_user INT NOT NULL,
        note NVARCHAR(500) NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE INDEX tm_appevt_app ON tm_application_event (tenant_id, id_application)
END;

IF OBJECT_ID('tm_skill_map', 'U') IS NULL
BEGIN
    CREATE TABLE tm_skill_map (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        skill_key NVARCHAR(150) NOT NULL,
        id_competence INT NULL,
        confidence FLOAT NOT NULL DEFAULT 1,
        source NVARCHAR(10) NOT NULL DEFAULT 'exact',
        status NVARCHAR(10) NOT NULL DEFAULT 'approved',
        approved_by INT NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX tm_skillmap_once ON tm_skill_map (tenant_id, skill_key)
END;

IF OBJECT_ID('tm_plan_item', 'U') IS NULL
BEGIN
    CREATE TABLE tm_plan_item (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_user INT NOT NULL,
        id_course INT NOT NULL,
        id_competence INT NULL,
        id_opportunity BIGINT NULL,
        status NVARCHAR(12) NOT NULL DEFAULT 'planned',
        target_date DATE NULL,
        added_at DATETIME DEFAULT GETDATE(),
        notified_at DATETIME NULL
    )
    CREATE UNIQUE INDEX tm_plan_once ON tm_plan_item (id_user, id_course)
    CREATE INDEX tm_plan_tenant ON tm_plan_item (tenant_id)
END;

IF OBJECT_ID('tm_explanation', 'U') IS NULL
BEGIN
    CREATE TABLE tm_explanation (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_user INT NOT NULL,
        id_opportunity BIGINT NOT NULL,
        profile_hash CHAR(40) NOT NULL,
        opp_version INT NOT NULL,
        text NVARCHAR(1500) NOT NULL,
        created_at DATETIME DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX tm_expl_once ON tm_explanation (id_user, id_opportunity)
    CREATE INDEX tm_expl_tenant ON tm_explanation (tenant_id, created_at)
END;

IF OBJECT_ID('tm_consent', 'U') IS NULL
BEGIN
    CREATE TABLE tm_consent (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_user INT NOT NULL,
        consent_at DATETIME DEFAULT GETDATE(),
        withdrawn_at DATETIME NULL
    )
    CREATE UNIQUE INDEX tm_consent_once ON tm_consent (id_user)
END;

IF OBJECT_ID('tm_invitation', 'U') IS NULL
BEGIN
    CREATE TABLE tm_invitation (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_opportunity BIGINT NOT NULL,
        id_user INT NOT NULL,
        invited_by INT NOT NULL DEFAULT 0,
        invited_at DATETIME DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX tm_invitation_once ON tm_invitation (id_opportunity, id_user)
END;

IF OBJECT_ID('tm_key_role', 'U') IS NULL
BEGIN
    CREATE TABLE tm_key_role (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_fncrole BIGINT NOT NULL,
        marked_by INT NOT NULL DEFAULT 0,
        marked_at DATETIME DEFAULT GETDATE(),
        no_successor_told TINYINT NOT NULL DEFAULT 0
    )
    CREATE UNIQUE INDEX tm_key_role_once ON tm_key_role (tenant_id, id_fncrole)
END;

IF OBJECT_ID('tm_readiness', 'U') IS NULL
BEGIN
    CREATE TABLE tm_readiness (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NOT NULL DEFAULT 0,
        id_fncrole BIGINT NOT NULL,
        id_user INT NOT NULL,
        level VARCHAR(20) NOT NULL,
        confirmed INT NULL,
        computed_at DATETIME DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX tm_readiness_once ON tm_readiness (tenant_id, id_fncrole, id_user)
END;
