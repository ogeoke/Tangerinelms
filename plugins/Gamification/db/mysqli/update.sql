-- LMS Gamification schema (MySQL). Generated from one spec for both drivers;
-- keep db/mysqli and db/mssql in step (tests/Schema checks this).
--
-- Idempotent: safe to run on every install AND every update (the Plugin
-- Manager re-runs the whole update.sql on each update, with no version
-- tracking), so update.sql is identical to install.sql. Existing tables and
-- data are never dropped or rewritten; seeds only insert missing rows.
--
-- Tenancy: every table has a nullable tenant_id. Cloud tenant rows carry the
-- tenant id; Enterprise rows are tenant_id IS NULL (never 0).
--
-- Uniqueness per tenant: MySQL treats NULLs as distinct in a UNIQUE index, so
-- (tenant_id, key) alone would allow duplicate Enterprise rows. Tables that
-- need per-tenant uniqueness add tenant_uq, a STORED generated column
-- COALESCE(tenant_id, -1) used ONLY by those unique indexes (tenant_id itself
-- stays NULL for Enterprise). Nullable single-column UNIQUE indexes
-- (reversal_of_id, winner_rank) rely on NULLs being distinct.
-- Importer rules (PluginmanagerAdm::importSqlFile): statements are split on a
-- semicolon at end of line and comment lines are stripped, so no statement
-- may contain an end-of-line semicolon. Avoid ISNULL( and WHERE 1 (rewritten
-- by the MSSQL driver) and question marks or colon-names (PDO placeholders).


-- learning_gamification_settings: Per-tenant plugin settings (key/value). Enterprise rows: tenant_id IS NULL.
CREATE TABLE IF NOT EXISTS learning_gamification_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    setting_key VARCHAR(64) NOT NULL,
    setting_value TEXT NULL,
    updated_at DATETIME NULL,
    updated_by INT NULL,
    tenant_uq INT AS (COALESCE(tenant_id, -1)) STORED,
    UNIQUE KEY gmf_settings_key (tenant_uq, setting_key),
    KEY gmf_settings_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_levels: Level ladder, owned by the tenant.
CREATE TABLE IF NOT EXISTS learning_gamification_levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    level_number INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    min_xp INT NOT NULL DEFAULT 0,
    icon VARCHAR(64) NULL,
    tone VARCHAR(16) NULL,
    image_path VARCHAR(255) NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL,
    updated_at DATETIME NULL,
    updated_by INT NULL,
    archived_at DATETIME NULL,
    archived_by INT NULL,
    tenant_uq INT AS (COALESCE(tenant_id, -1)) STORED,
    UNIQUE KEY gmf_levels_number (tenant_uq, level_number),
    UNIQUE KEY gmf_levels_threshold (tenant_uq, min_xp),
    KEY gmf_levels_min_xp (tenant_id, is_active, min_xp),
    KEY gmf_levels_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_rules: Rule engine definitions (WHEN normalised event / IF conditions / THEN actions).
CREATE TABLE IF NOT EXISTS learning_gamification_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(255) NULL,
    trigger_event VARCHAR(64) NOT NULL,
    conditions_json TEXT NULL,
    actions_json TEXT NULL,
    frequency VARCHAR(32) NOT NULL DEFAULT 'repeatable',
    max_per_learner INT NULL,
    cooldown_hours INT NULL,
    priority INT NOT NULL DEFAULT 0,
    status VARCHAR(16) NOT NULL DEFAULT 'draft',
    times_triggered INT NOT NULL DEFAULT 0,
    last_triggered_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL,
    updated_at DATETIME NULL,
    updated_by INT NULL,
    archived_at DATETIME NULL,
    archived_by INT NULL,
    KEY gmf_rules_trigger (tenant_id, trigger_event, status),
    KEY gmf_rules_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_badges: Badge catalog, owned by the tenant.
CREATE TABLE IF NOT EXISTS learning_gamification_badges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(255) NULL,
    icon VARCHAR(64) NULL,
    image_path VARCHAR(255) NULL,
    category VARCHAR(64) NULL,
    rarity VARCHAR(16) NULL,
    criteria_type VARCHAR(16) NOT NULL DEFAULT 'manual',
    criteria_rule_id INT NULL,
    criteria_json TEXT NULL,
    xp_reward INT NOT NULL DEFAULT 0,
    max_obtainable INT NOT NULL DEFAULT 1,
    valid_from DATETIME NULL,
    valid_to DATETIME NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL,
    updated_at DATETIME NULL,
    updated_by INT NULL,
    archived_at DATETIME NULL,
    archived_by INT NULL,
    KEY gmf_badges_active (tenant_id, is_active),
    KEY gmf_badges_category (tenant_id, category),
    KEY gmf_badges_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_achievements: Progress-based achievement catalog, owned by the tenant.
CREATE TABLE IF NOT EXISTS learning_gamification_achievements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(255) NULL,
    icon VARCHAR(64) NULL,
    category VARCHAR(64) NULL,
    progress_type VARCHAR(32) NOT NULL,
    target INT NOT NULL DEFAULT 1,
    scope_type VARCHAR(16) NULL,
    scope_ref VARCHAR(191) NULL,
    config_json TEXT NULL,
    xp_reward INT NOT NULL DEFAULT 0,
    badge_id INT NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL,
    updated_at DATETIME NULL,
    updated_by INT NULL,
    archived_at DATETIME NULL,
    archived_by INT NULL,
    KEY gmf_achievements_type (tenant_id, progress_type, is_active),
    KEY gmf_achievements_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_user_state: Cached per-learner aggregate. Authoritative source is xp_ledger; xp_total is the effective balance and is never negative.
CREATE TABLE IF NOT EXISTS learning_gamification_user_state (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    user_id INT NOT NULL,
    xp_total INT NOT NULL DEFAULT 0,
    xp_earned_total INT NOT NULL DEFAULT 0,
    level_id INT NULL,
    current_streak INT NOT NULL DEFAULT 0,
    longest_streak INT NOT NULL DEFAULT 0,
    last_activity_date DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE KEY gmf_user_state_user (user_id),
    KEY gmf_user_state_rank (tenant_id, xp_total),
    KEY gmf_user_state_tenant (tenant_id),
    CONSTRAINT gmf_fk_user_state_level FOREIGN KEY (level_id) REFERENCES learning_gamification_levels (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_processed_events: Idempotency ledger: one row per (tenant, event, learner, source, rule[, bucket]); unique dedupe_hash.
CREATE TABLE IF NOT EXISTS learning_gamification_processed_events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    dedupe_hash CHAR(64) NOT NULL,
    event_name VARCHAR(64) NOT NULL,
    user_id INT NULL,
    source_type VARCHAR(32) NULL,
    source_ref VARCHAR(191) NULL,
    rule_id INT NULL,
    processed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    occurred_at DATETIME NULL,
    UNIQUE KEY gmf_processed_hash (dedupe_hash),
    KEY gmf_processed_user_rule (user_id, rule_id, processed_at),
    KEY gmf_processed_rule_time (rule_id, user_id, occurred_at),
    KEY gmf_processed_events_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_event_log: Normalised LMS events observed by the plugin, with outcome (admin Event Log).
CREATE TABLE IF NOT EXISTS learning_gamification_event_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    event_name VARCHAR(64) NOT NULL,
    raw_event VARCHAR(128) NULL,
    user_id INT NULL,
    source_type VARCHAR(32) NULL,
    source_ref VARCHAR(191) NULL,
    course_id INT NULL,
    payload_json TEXT NULL,
    rules_matched INT NOT NULL DEFAULT 0,
    result VARCHAR(24) NOT NULL DEFAULT 'received',
    result_detail VARCHAR(500) NULL,
    occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY gmf_event_log_created (tenant_id, created_at),
    KEY gmf_event_log_name (tenant_id, event_name, created_at),
    KEY gmf_event_log_user (user_id, created_at),
    KEY gmf_event_log_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_xp_ledger: Immutable reward transaction ledger. Rows are never updated or deleted; a reversal is a new row pointing at the original (reversal_of_id, unique). amount = requested signed change, applied_amount = change actually applied after the non-negative balance rule, balance_after = effective balance after this row.
CREATE TABLE IF NOT EXISTS learning_gamification_xp_ledger (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    user_id INT NOT NULL,
    entry_type VARCHAR(24) NOT NULL,
    reward_type VARCHAR(16) NOT NULL DEFAULT 'xp',
    reward_ref_id INT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'granted',
    amount INT NOT NULL DEFAULT 0,
    applied_amount INT NOT NULL DEFAULT 0,
    balance_after INT NOT NULL DEFAULT 0,
    source_type VARCHAR(32) NOT NULL,
    source_ref VARCHAR(191) NULL,
    rule_id INT NULL,
    event_name VARCHAR(64) NULL,
    event_log_id BIGINT NULL,
    processed_event_id BIGINT NULL,
    course_id INT NULL,
    description VARCHAR(255) NULL,
    reason VARCHAR(500) NULL,
    context_json TEXT NULL,
    reversal_of_id BIGINT NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY gmf_ledger_user (tenant_id, user_id, created_at),
    KEY gmf_ledger_created (tenant_id, created_at),
    KEY gmf_ledger_course (tenant_id, course_id, created_at),
    KEY gmf_ledger_rule (rule_id, user_id),
    KEY gmf_ledger_source (source_type, source_ref),
    UNIQUE KEY gmf_ledger_reversal (reversal_of_id),
    KEY gmf_xp_ledger_tenant (tenant_id),
    CONSTRAINT gmf_fk_ledger_reversal FOREIGN KEY (reversal_of_id) REFERENCES learning_gamification_xp_ledger (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_user_badges: Badges awarded to learners. Revocation sets revoked_*; rows are never deleted.
CREATE TABLE IF NOT EXISTS learning_gamification_user_badges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    user_id INT NOT NULL,
    badge_id INT NOT NULL,
    awarded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    awarded_by INT NULL,
    source_type VARCHAR(32) NULL,
    source_ref VARCHAR(191) NULL,
    ledger_id BIGINT NULL,
    revoked_at DATETIME NULL,
    revoked_by INT NULL,
    revoke_reason VARCHAR(500) NULL,
    grant_seq INT NOT NULL DEFAULT 1,
    grant_key CHAR(64) NULL,
    UNIQUE KEY gmf_user_badges_seq (badge_id, user_id, grant_seq),
    UNIQUE KEY gmf_user_badges_key (grant_key),
    KEY gmf_user_badges_user (user_id, badge_id),
    KEY gmf_user_badges_badge (tenant_id, badge_id, awarded_at),
    KEY gmf_user_badges_tenant (tenant_id),
    CONSTRAINT gmf_fk_user_badges_badge FOREIGN KEY (badge_id) REFERENCES learning_gamification_badges (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_user_achievements: Per-learner achievement progress and unlocks (one row per learner and achievement).
CREATE TABLE IF NOT EXISTS learning_gamification_user_achievements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    user_id INT NOT NULL,
    achievement_id INT NOT NULL,
    current_progress INT NOT NULL DEFAULT 0,
    unlocked_at DATETIME NULL,
    unlocked_by INT NULL,
    ledger_id BIGINT NULL,
    revoked_at DATETIME NULL,
    revoked_by INT NULL,
    revoke_reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE KEY gmf_user_ach_unique (achievement_id, user_id),
    KEY gmf_user_ach_user (user_id, unlocked_at),
    KEY gmf_user_ach_tenant (tenant_id, unlocked_at),
    KEY gmf_user_achievements_tenant (tenant_id),
    CONSTRAINT gmf_fk_user_ach_achievement FOREIGN KEY (achievement_id) REFERENCES learning_gamification_achievements (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_notifications: Durable celebration queue; shown_at is set once (race-safe) when displayed.
CREATE TABLE IF NOT EXISTS learning_gamification_notifications (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    user_id INT NOT NULL,
    kind VARCHAR(24) NOT NULL,
    payload_json TEXT NULL,
    ledger_id BIGINT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    shown_at DATETIME NULL,
    dismissed_at DATETIME NULL,
    KEY gmf_notifications_pending (user_id, shown_at),
    KEY gmf_notifications_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_audit_log: Manual/admin actions: adjustments, reversals, revokes and configuration changes.
CREATE TABLE IF NOT EXISTS learning_gamification_audit_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    actor_user_id INT NULL,
    action VARCHAR(64) NOT NULL,
    target_type VARCHAR(32) NOT NULL,
    target_id VARCHAR(64) NULL,
    subject_user_id INT NULL,
    reason VARCHAR(500) NULL,
    before_json TEXT NULL,
    after_json TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY gmf_audit_created (tenant_id, created_at),
    KEY gmf_audit_target (target_type, target_id),
    KEY gmf_audit_subject (subject_user_id, created_at),
    KEY gmf_audit_log_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_challenges: Individual challenges (no team challenges).
CREATE TABLE IF NOT EXISTS learning_gamification_challenges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    title VARCHAR(150) NOT NULL,
    description VARCHAR(500) NULL,
    icon VARCHAR(64) NULL,
    challenge_type VARCHAR(32) NOT NULL,
    trigger_event VARCHAR(64) NULL,
    conditions_json TEXT NULL,
    target INT NOT NULL DEFAULT 1,
    participation VARCHAR(16) NOT NULL DEFAULT 'open',
    max_winners INT NULL,
    start_at DATETIME NULL,
    end_at DATETIME NULL,
    reward_xp INT NOT NULL DEFAULT 0,
    reward_badge_id INT NULL,
    eligibility_json TEXT NULL,
    config_json TEXT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'draft',
    ended_at DATETIME NULL,
    ended_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL,
    updated_at DATETIME NULL,
    updated_by INT NULL,
    archived_at DATETIME NULL,
    archived_by INT NULL,
    KEY gmf_challenges_status (tenant_id, status, start_at),
    KEY gmf_challenges_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_challenge_participants: Per-learner challenge progress. Winner ranks are unique per challenge (race-safe first-to-complete).
CREATE TABLE IF NOT EXISTS learning_gamification_challenge_participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    challenge_id INT NOT NULL,
    user_id INT NOT NULL,
    progress INT NOT NULL DEFAULT 0,
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_progress_at DATETIME NULL,
    completed_at DATETIME NULL,
    winner_rank INT NULL,
    reward_ledger_id BIGINT NULL,
    UNIQUE KEY gmf_participants_unique (challenge_id, user_id),
    UNIQUE KEY gmf_participants_winner (challenge_id, winner_rank),
    KEY gmf_participants_user (user_id, completed_at),
    KEY gmf_challenge_participants_tenant (tenant_id),
    CONSTRAINT gmf_fk_participants_challenge FOREIGN KEY (challenge_id) REFERENCES learning_gamification_challenges (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_streak_log: One row per learner per qualifying day.
CREATE TABLE IF NOT EXISTS learning_gamification_streak_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    user_id INT NOT NULL,
    activity_date DATE NOT NULL,
    qualifying_event VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY gmf_streak_day (user_id, activity_date),
    KEY gmf_streak_tenant (tenant_id, activity_date),
    KEY gmf_streak_log_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_leaderboard_cache: Optional materialised standings. scope_id = 0 for the global scope.
CREATE TABLE IF NOT EXISTS learning_gamification_leaderboard_cache (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    period_type VARCHAR(16) NOT NULL,
    period_key VARCHAR(16) NOT NULL,
    scope_type VARCHAR(16) NOT NULL DEFAULT 'global',
    scope_id INT NOT NULL DEFAULT 0,
    user_id INT NOT NULL,
    xp INT NOT NULL DEFAULT 0,
    rank_position INT NOT NULL DEFAULT 0,
    computed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY gmf_lb_cache_unique (period_type, period_key, scope_type, scope_id, user_id),
    KEY gmf_lb_cache_rank (tenant_id, period_type, period_key, scope_type, scope_id, rank_position),
    KEY gmf_leaderboard_cache_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_polls: Polls: single_choice, multiple_choice (max_selections) or rating_scale (scale_min..scale_max).
CREATE TABLE IF NOT EXISTS learning_gamification_polls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    question VARCHAR(255) NOT NULL,
    description VARCHAR(500) NULL,
    poll_type VARCHAR(24) NOT NULL DEFAULT 'single_choice',
    max_selections INT NULL,
    scale_min INT NULL,
    scale_max INT NULL,
    start_at DATETIME NULL,
    end_at DATETIME NULL,
    xp_reward INT NOT NULL DEFAULT 0,
    is_anonymous SMALLINT NOT NULL DEFAULT 0,
    show_results SMALLINT NOT NULL DEFAULT 1,
    status VARCHAR(16) NOT NULL DEFAULT 'draft',
    closed_at DATETIME NULL,
    closed_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL,
    updated_at DATETIME NULL,
    updated_by INT NULL,
    archived_at DATETIME NULL,
    archived_by INT NULL,
    KEY gmf_polls_status (tenant_id, status, start_at),
    KEY gmf_polls_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_poll_options: Answer options of a poll, in display order.
CREATE TABLE IF NOT EXISTS learning_gamification_poll_options (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    poll_id INT NOT NULL,
    label VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    KEY gmf_poll_options_poll (poll_id, sort_order),
    KEY gmf_poll_options_tenant (tenant_id),
    CONSTRAINT gmf_fk_poll_options_poll FOREIGN KEY (poll_id) REFERENCES learning_gamification_polls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_poll_responses: One submission per learner per poll (unique), for every poll type.
CREATE TABLE IF NOT EXISTS learning_gamification_poll_responses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    poll_id INT NOT NULL,
    user_id INT NOT NULL,
    rating INT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ledger_id BIGINT NULL,
    UNIQUE KEY gmf_poll_responses_once (poll_id, user_id),
    KEY gmf_poll_responses_user (user_id, submitted_at),
    KEY gmf_poll_responses_tenant (tenant_id),
    CONSTRAINT gmf_fk_poll_responses_poll FOREIGN KEY (poll_id) REFERENCES learning_gamification_polls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_poll_response_options: Options chosen in a response (several for multiple_choice).
CREATE TABLE IF NOT EXISTS learning_gamification_poll_response_options (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    response_id INT NOT NULL,
    poll_id INT NOT NULL,
    option_id INT NOT NULL,
    UNIQUE KEY gmf_poll_choice_unique (response_id, option_id),
    KEY gmf_poll_choice_option (poll_id, option_id),
    KEY gmf_poll_response_options_tenant (tenant_id),
    CONSTRAINT gmf_fk_poll_choice_response FOREIGN KEY (response_id) REFERENCES learning_gamification_poll_responses (id),
    CONSTRAINT gmf_fk_poll_choice_option FOREIGN KEY (option_id) REFERENCES learning_gamification_poll_options (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_quizzes: Lightweight gamification quizzes (not the LMS Test module).
CREATE TABLE IF NOT EXISTS learning_gamification_quizzes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    title VARCHAR(150) NOT NULL,
    description VARCHAR(500) NULL,
    icon VARCHAR(64) NULL,
    pass_score INT NOT NULL DEFAULT 70,
    attempts_allowed INT NULL,
    time_limit_seconds INT NULL,
    xp_reward INT NOT NULL DEFAULT 0,
    perfect_bonus INT NOT NULL DEFAULT 0,
    reward_badge_id INT NULL,
    show_feedback SMALLINT NOT NULL DEFAULT 1,
    include_in_leaderboard SMALLINT NOT NULL DEFAULT 1,
    start_at DATETIME NULL,
    end_at DATETIME NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'draft',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT NULL,
    updated_at DATETIME NULL,
    updated_by INT NULL,
    archived_at DATETIME NULL,
    archived_by INT NULL,
    KEY gmf_quizzes_status (tenant_id, status, start_at),
    KEY gmf_quizzes_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_quiz_questions: Quiz questions, in display order.
CREATE TABLE IF NOT EXISTS learning_gamification_quiz_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    quiz_id INT NOT NULL,
    prompt VARCHAR(1000) NOT NULL,
    question_type VARCHAR(16) NOT NULL DEFAULT 'single',
    explanation VARCHAR(1000) NULL,
    points INT NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    KEY gmf_quiz_questions_quiz (quiz_id, sort_order),
    KEY gmf_quiz_questions_tenant (tenant_id),
    CONSTRAINT gmf_fk_quiz_questions_quiz FOREIGN KEY (quiz_id) REFERENCES learning_gamification_quizzes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_quiz_options: Options of a quiz question. is_correct is server-side only and must never be sent to learners.
CREATE TABLE IF NOT EXISTS learning_gamification_quiz_options (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    question_id INT NOT NULL,
    label VARCHAR(500) NOT NULL,
    is_correct SMALLINT NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    KEY gmf_quiz_options_question (question_id, sort_order),
    KEY gmf_quiz_options_tenant (tenant_id),
    CONSTRAINT gmf_fk_quiz_options_question FOREIGN KEY (question_id) REFERENCES learning_gamification_quiz_questions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_quiz_attempts: Server-side quiz attempts; (quiz, learner, attempt_number) unique so the attempt limit is race-safe.
CREATE TABLE IF NOT EXISTS learning_gamification_quiz_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    quiz_id INT NOT NULL,
    user_id INT NOT NULL,
    attempt_number INT NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'in_progress',
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_at DATETIME NULL,
    question_count INT NOT NULL DEFAULT 0,
    correct_count INT NOT NULL DEFAULT 0,
    score_pct INT NULL,
    passed SMALLINT NULL,
    is_perfect SMALLINT NULL,
    xp_awarded INT NOT NULL DEFAULT 0,
    ledger_id BIGINT NULL,
    UNIQUE KEY gmf_quiz_attempts_unique (quiz_id, user_id, attempt_number),
    KEY gmf_quiz_attempts_user (user_id, submitted_at),
    KEY gmf_quiz_attempts_tenant (tenant_id),
    CONSTRAINT gmf_fk_quiz_attempts_quiz FOREIGN KEY (quiz_id) REFERENCES learning_gamification_quizzes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- learning_gamification_quiz_answers: Options selected in a quiz attempt (scored server-side).
CREATE TABLE IF NOT EXISTS learning_gamification_quiz_answers (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    attempt_id INT NOT NULL,
    question_id INT NOT NULL,
    option_id INT NOT NULL,
    is_correct SMALLINT NOT NULL DEFAULT 0,
    UNIQUE KEY gmf_quiz_answers_unique (attempt_id, question_id, option_id),
    KEY gmf_quiz_answers_tenant (tenant_id),
    CONSTRAINT gmf_fk_quiz_answers_attempt FOREIGN KEY (attempt_id) REFERENCES learning_gamification_quiz_attempts (id),
    CONSTRAINT gmf_fk_quiz_answers_question FOREIGN KEY (question_id) REFERENCES learning_gamification_quiz_questions (id),
    CONSTRAINT gmf_fk_quiz_answers_option FOREIGN KEY (option_id) REFERENCES learning_gamification_quiz_options (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Columns and indexes added after a table was first released (M5, M6). Guarded, so each
-- runs once: they upgrade tables made by an earlier version (on SQL Server they
-- also create those indexes on a fresh install - see the CREATE TABLE blocks).
SET @gmf_sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE learning_gamification_user_badges ADD COLUMN grant_seq INT NOT NULL DEFAULT 1', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'learning_gamification_user_badges' AND column_name = 'grant_seq');
PREPARE gmf_stmt FROM @gmf_sql;
EXECUTE gmf_stmt;
DEALLOCATE PREPARE gmf_stmt;
SET @gmf_sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE learning_gamification_user_badges ADD COLUMN grant_key CHAR(64) NULL', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'learning_gamification_user_badges' AND column_name = 'grant_key');
PREPARE gmf_stmt FROM @gmf_sql;
EXECUTE gmf_stmt;
DEALLOCATE PREPARE gmf_stmt;
SET @gmf_sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE learning_gamification_processed_events ADD COLUMN occurred_at DATETIME NULL', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'learning_gamification_processed_events' AND column_name = 'occurred_at');
PREPARE gmf_stmt FROM @gmf_sql;
EXECUTE gmf_stmt;
DEALLOCATE PREPARE gmf_stmt;
SET @gmf_sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE learning_gamification_levels ADD UNIQUE KEY gmf_levels_threshold (tenant_uq, min_xp)', 'DO 0') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'learning_gamification_levels' AND index_name = 'gmf_levels_threshold');
PREPARE gmf_stmt FROM @gmf_sql;
EXECUTE gmf_stmt;
DEALLOCATE PREPARE gmf_stmt;
SET @gmf_sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE learning_gamification_user_badges ADD UNIQUE KEY gmf_user_badges_seq (badge_id, user_id, grant_seq)', 'DO 0') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'learning_gamification_user_badges' AND index_name = 'gmf_user_badges_seq');
PREPARE gmf_stmt FROM @gmf_sql;
EXECUTE gmf_stmt;
DEALLOCATE PREPARE gmf_stmt;
SET @gmf_sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE learning_gamification_user_badges ADD UNIQUE KEY gmf_user_badges_key (grant_key)', 'DO 0') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'learning_gamification_user_badges' AND index_name = 'gmf_user_badges_key');
PREPARE gmf_stmt FROM @gmf_sql;
EXECUTE gmf_stmt;
DEALLOCATE PREPARE gmf_stmt;
SET @gmf_sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE learning_gamification_processed_events ADD KEY gmf_processed_rule_time (rule_id, user_id, occurred_at)', 'DO 0') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'learning_gamification_processed_events' AND index_name = 'gmf_processed_rule_time');
PREPARE gmf_stmt FROM @gmf_sql;
EXECUTE gmf_stmt;
DEALLOCATE PREPARE gmf_stmt;

-- Seeds for the Enterprise tenant (tenant_id IS NULL). Cloud tenants are seeded
-- by the plugin on first use. Only missing rows are inserted, so admin changes
-- and deletions are never overwritten by a later update.
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'enabled', 'on' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'enabled');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'xp_singular', 'XP' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'xp_singular');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'xp_plural', 'XP' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'xp_plural');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'xp_symbol', '' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'xp_symbol');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'notification_position', 'top-right' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'notification_position');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'celebration_level', 'standard' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'celebration_level');
INSERT INTO learning_gamification_levels (tenant_id, level_number, name, description, min_xp, icon, tone, is_active, sort_order)
SELECT NULL, seed.level_number, seed.name, seed.description, seed.min_xp, seed.icon, seed.tone, 1, seed.sort_order
FROM (SELECT 1 AS level_number, 'Beginner' AS name, 'Just getting started.' AS description, 0 AS min_xp, 'sprout' AS icon, 'slate' AS tone, 1 AS sort_order
    UNION ALL SELECT 2 AS level_number, 'Explorer' AS name, 'Building momentum across courses.' AS description, 500 AS min_xp, 'compass' AS icon, 'blue' AS tone, 2 AS sort_order
    UNION ALL SELECT 3 AS level_number, 'Achiever' AS name, 'Consistently finishing what you start.' AS description, 1500 AS min_xp, 'target' AS icon, 'purple' AS tone, 3 AS sort_order
    UNION ALL SELECT 4 AS level_number, 'Expert' AS name, 'Deep, demonstrated mastery.' AS description, 3500 AS min_xp, 'award' AS icon, 'orange' AS tone, 4 AS sort_order
    UNION ALL SELECT 5 AS level_number, 'Master' AS name, 'The top of the learning curve.' AS description, 7500 AS min_xp, 'crown' AS icon, 'yellow' AS tone, 5 AS sort_order) seed
WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_levels WHERE tenant_id IS NULL);
