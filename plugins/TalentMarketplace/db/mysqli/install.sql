-- Talent Marketplace. Every table carries tenant_id (0 = the main site / a single-company installation).

CREATE TABLE IF NOT EXISTS tm_opportunity (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    id_fncrole INT NOT NULL,
    role_name VARCHAR(255) NOT NULL,
    department_code VARCHAR(50) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    apply_by DATE NULL,
    places_total INT NOT NULL DEFAULT 1,
    places_taken INT NOT NULL DEFAULT 0,
    status VARCHAR(12) NOT NULL DEFAULT 'draft',
    created_by INT NOT NULL,
    version INT NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    published_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY tm_opp_tenant_status (tenant_id, status),
    KEY tm_opp_role (tenant_id, id_fncrole)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_opportunity_competence (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_opportunity BIGINT NOT NULL,
    id_competence INT NOT NULL,
    min_score FLOAT NULL,
    importance VARCHAR(10) NOT NULL DEFAULT 'required',
    source VARCHAR(10) NOT NULL DEFAULT 'manual',
    PRIMARY KEY (id),
    UNIQUE KEY tm_oppcomp_once (id_opportunity, id_competence),
    KEY tm_oppcomp_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_application (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_opportunity BIGINT NOT NULL,
    id_user INT NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'submitted',
    motivation TEXT NULL,
    share_interests TINYINT(1) NOT NULL DEFAULT 0,
    match_snapshot LONGTEXT NULL,
    applied_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    decided_by INT NULL,
    decided_at DATETIME NULL,
    decision_note VARCHAR(500) NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY tm_app_once (id_opportunity, id_user),
    KEY tm_app_user (tenant_id, id_user),
    KEY tm_app_opp (tenant_id, id_opportunity, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_application_event (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_application BIGINT NOT NULL,
    from_status VARCHAR(12) NULL,
    to_status VARCHAR(12) NOT NULL,
    actor_user INT NOT NULL,
    note VARCHAR(500) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY tm_appevt_app (tenant_id, id_application)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_skill_map (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    skill_key VARCHAR(150) NOT NULL,
    id_competence INT NULL,
    confidence FLOAT NOT NULL DEFAULT 1,
    source VARCHAR(10) NOT NULL DEFAULT 'exact',
    status VARCHAR(10) NOT NULL DEFAULT 'approved',
    approved_by INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY tm_skillmap_once (tenant_id, skill_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_plan_item (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_user INT NOT NULL,
    id_course INT NOT NULL,
    id_competence INT NULL,
    id_opportunity BIGINT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'planned',
    target_date DATE NULL,
    added_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    notified_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY tm_plan_once (id_user, id_course),
    KEY tm_plan_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_explanation (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_user INT NOT NULL,
    id_opportunity BIGINT NOT NULL,
    profile_hash CHAR(40) NOT NULL,
    opp_version INT NOT NULL,
    text VARCHAR(1500) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY tm_expl_once (id_user, id_opportunity),
    KEY tm_expl_tenant (tenant_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_consent (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_user INT NOT NULL,
    consent_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    withdrawn_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY tm_consent_once (id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_invitation (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_opportunity BIGINT NOT NULL,
    id_user INT NOT NULL,
    invited_by INT NOT NULL DEFAULT 0,
    invited_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY tm_invitation_once (id_opportunity, id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_key_role (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_fncrole BIGINT NOT NULL,
    marked_by INT NOT NULL DEFAULT 0,
    marked_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    no_successor_told TINYINT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY tm_key_role_once (tenant_id, id_fncrole)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tm_readiness (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    id_fncrole BIGINT NOT NULL,
    id_user INT NOT NULL,
    level VARCHAR(20) NOT NULL,
    confirmed INT NULL,
    computed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY tm_readiness_once (tenant_id, id_fncrole, id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
