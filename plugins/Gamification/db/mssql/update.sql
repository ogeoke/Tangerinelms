-- LMS Gamification schema (SQL Server). Generated from one spec for both drivers;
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
-- Uniqueness per tenant: SQL Server treats NULLs as equal in a UNIQUE index,
-- so UNIQUE (tenant_id, key) already allows one Enterprise (NULL) row per key.
-- The flip side: a UNIQUE index on a nullable column allows only one NULL, so
-- reversal_of_id and winner_rank use filtered unique indexes (WHERE ... IS NOT
-- NULL). Filtered indexes need QUOTED_IDENTIFIER/ANSI_NULLS ON (the PDO
-- sqlsrv / ODBC default).
-- Importer rules (PluginmanagerAdm::importSqlFile): statements are split on a
-- semicolon at end of line and comment lines are stripped, so no statement
-- may contain an end-of-line semicolon. Avoid ISNULL( and WHERE 1 (rewritten
-- by the MSSQL driver) and question marks or colon-names (PDO placeholders).


-- learning_gamification_settings: Per-tenant plugin settings (key/value). Enterprise rows: tenant_id IS NULL.
IF OBJECT_ID('learning_gamification_settings', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_settings (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        setting_key NVARCHAR(64) NOT NULL,
        setting_value NVARCHAR(MAX) NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL
    )
    CREATE UNIQUE INDEX gmf_settings_key ON learning_gamification_settings (tenant_id, setting_key)
    CREATE INDEX gmf_settings_tenant ON learning_gamification_settings (tenant_id)
END;

-- learning_gamification_levels: Level ladder, owned by the tenant.
IF OBJECT_ID('learning_gamification_levels', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_levels (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        level_number INT NOT NULL,
        name NVARCHAR(100) NOT NULL,
        description NVARCHAR(255) NULL,
        min_xp INT NOT NULL DEFAULT 0,
        icon NVARCHAR(64) NULL,
        tone NVARCHAR(16) NULL,
        image_path NVARCHAR(255) NULL,
        is_active SMALLINT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        created_by INT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        archived_at DATETIME NULL,
        archived_by INT NULL
    )
    CREATE UNIQUE INDEX gmf_levels_number ON learning_gamification_levels (tenant_id, level_number)
    CREATE INDEX gmf_levels_min_xp ON learning_gamification_levels (tenant_id, is_active, min_xp)
    CREATE INDEX gmf_levels_tenant ON learning_gamification_levels (tenant_id)
END;

-- learning_gamification_rules: Rule engine definitions (WHEN normalised event / IF conditions / THEN actions).
IF OBJECT_ID('learning_gamification_rules', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_rules (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        name NVARCHAR(150) NOT NULL,
        description NVARCHAR(255) NULL,
        trigger_event NVARCHAR(64) NOT NULL,
        conditions_json NVARCHAR(MAX) NULL,
        actions_json NVARCHAR(MAX) NULL,
        frequency NVARCHAR(32) NOT NULL DEFAULT 'repeatable',
        max_per_learner INT NULL,
        cooldown_hours INT NULL,
        priority INT NOT NULL DEFAULT 0,
        status NVARCHAR(16) NOT NULL DEFAULT 'draft',
        times_triggered INT NOT NULL DEFAULT 0,
        last_triggered_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        created_by INT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        archived_at DATETIME NULL,
        archived_by INT NULL
    )
    CREATE INDEX gmf_rules_trigger ON learning_gamification_rules (tenant_id, trigger_event, status)
    CREATE INDEX gmf_rules_tenant ON learning_gamification_rules (tenant_id)
END;

-- learning_gamification_badges: Badge catalog, owned by the tenant.
IF OBJECT_ID('learning_gamification_badges', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_badges (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        name NVARCHAR(150) NOT NULL,
        description NVARCHAR(255) NULL,
        icon NVARCHAR(64) NULL,
        image_path NVARCHAR(255) NULL,
        category NVARCHAR(64) NULL,
        rarity NVARCHAR(16) NULL,
        criteria_type NVARCHAR(16) NOT NULL DEFAULT 'manual',
        criteria_rule_id INT NULL,
        criteria_json NVARCHAR(MAX) NULL,
        xp_reward INT NOT NULL DEFAULT 0,
        max_obtainable INT NOT NULL DEFAULT 1,
        valid_from DATETIME NULL,
        valid_to DATETIME NULL,
        is_active SMALLINT NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        created_by INT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        archived_at DATETIME NULL,
        archived_by INT NULL
    )
    CREATE INDEX gmf_badges_active ON learning_gamification_badges (tenant_id, is_active)
    CREATE INDEX gmf_badges_category ON learning_gamification_badges (tenant_id, category)
    CREATE INDEX gmf_badges_tenant ON learning_gamification_badges (tenant_id)
END;

-- learning_gamification_achievements: Progress-based achievement catalog, owned by the tenant.
IF OBJECT_ID('learning_gamification_achievements', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_achievements (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        name NVARCHAR(150) NOT NULL,
        description NVARCHAR(255) NULL,
        icon NVARCHAR(64) NULL,
        category NVARCHAR(64) NULL,
        progress_type NVARCHAR(32) NOT NULL,
        target INT NOT NULL DEFAULT 1,
        scope_type NVARCHAR(16) NULL,
        scope_ref NVARCHAR(191) NULL,
        config_json NVARCHAR(MAX) NULL,
        xp_reward INT NOT NULL DEFAULT 0,
        badge_id INT NULL,
        is_active SMALLINT NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        created_by INT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        archived_at DATETIME NULL,
        archived_by INT NULL
    )
    CREATE INDEX gmf_achievements_type ON learning_gamification_achievements (tenant_id, progress_type, is_active)
    CREATE INDEX gmf_achievements_tenant ON learning_gamification_achievements (tenant_id)
END;

-- learning_gamification_user_state: Cached per-learner aggregate. Authoritative source is xp_ledger; xp_total is the effective balance and is never negative.
IF OBJECT_ID('learning_gamification_user_state', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_user_state (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        user_id INT NOT NULL,
        xp_total INT NOT NULL DEFAULT 0,
        xp_earned_total INT NOT NULL DEFAULT 0,
        level_id INT NULL,
        current_streak INT NOT NULL DEFAULT 0,
        longest_streak INT NOT NULL DEFAULT 0,
        last_activity_date DATE NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NULL,
        CONSTRAINT gmf_fk_user_state_level FOREIGN KEY (level_id) REFERENCES learning_gamification_levels (id)
    )
    CREATE UNIQUE INDEX gmf_user_state_user ON learning_gamification_user_state (user_id)
    CREATE INDEX gmf_user_state_rank ON learning_gamification_user_state (tenant_id, xp_total)
    CREATE INDEX gmf_user_state_tenant ON learning_gamification_user_state (tenant_id)
END;

-- learning_gamification_processed_events: Idempotency ledger: one row per (tenant, event, learner, source, rule[, bucket]); unique dedupe_hash.
IF OBJECT_ID('learning_gamification_processed_events', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_processed_events (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        dedupe_hash CHAR(64) NOT NULL,
        event_name NVARCHAR(64) NOT NULL,
        user_id INT NULL,
        source_type NVARCHAR(32) NULL,
        source_ref NVARCHAR(191) NULL,
        rule_id INT NULL,
        processed_at DATETIME NOT NULL DEFAULT GETDATE(),
        occurred_at DATETIME NULL
    )
    CREATE UNIQUE INDEX gmf_processed_hash ON learning_gamification_processed_events (dedupe_hash)
    CREATE INDEX gmf_processed_user_rule ON learning_gamification_processed_events (user_id, rule_id, processed_at)
    CREATE INDEX gmf_processed_events_tenant ON learning_gamification_processed_events (tenant_id)
END;

-- learning_gamification_event_log: Normalised LMS events observed by the plugin, with outcome (admin Event Log).
IF OBJECT_ID('learning_gamification_event_log', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_event_log (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        event_name NVARCHAR(64) NOT NULL,
        raw_event NVARCHAR(128) NULL,
        user_id INT NULL,
        source_type NVARCHAR(32) NULL,
        source_ref NVARCHAR(191) NULL,
        course_id INT NULL,
        payload_json NVARCHAR(MAX) NULL,
        rules_matched INT NOT NULL DEFAULT 0,
        result NVARCHAR(24) NOT NULL DEFAULT 'received',
        result_detail NVARCHAR(500) NULL,
        occurred_at DATETIME NOT NULL DEFAULT GETDATE(),
        created_at DATETIME NOT NULL DEFAULT GETDATE()
    )
    CREATE INDEX gmf_event_log_created ON learning_gamification_event_log (tenant_id, created_at)
    CREATE INDEX gmf_event_log_name ON learning_gamification_event_log (tenant_id, event_name, created_at)
    CREATE INDEX gmf_event_log_user ON learning_gamification_event_log (user_id, created_at)
    CREATE INDEX gmf_event_log_tenant ON learning_gamification_event_log (tenant_id)
END;

-- learning_gamification_xp_ledger: Immutable reward transaction ledger. Rows are never updated or deleted; a reversal is a new row pointing at the original (reversal_of_id, unique). amount = requested signed change, applied_amount = change actually applied after the non-negative balance rule, balance_after = effective balance after this row.
IF OBJECT_ID('learning_gamification_xp_ledger', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_xp_ledger (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        user_id INT NOT NULL,
        entry_type NVARCHAR(24) NOT NULL,
        reward_type NVARCHAR(16) NOT NULL DEFAULT 'xp',
        reward_ref_id INT NULL,
        status NVARCHAR(16) NOT NULL DEFAULT 'granted',
        amount INT NOT NULL DEFAULT 0,
        applied_amount INT NOT NULL DEFAULT 0,
        balance_after INT NOT NULL DEFAULT 0,
        source_type NVARCHAR(32) NOT NULL,
        source_ref NVARCHAR(191) NULL,
        rule_id INT NULL,
        event_name NVARCHAR(64) NULL,
        event_log_id BIGINT NULL,
        processed_event_id BIGINT NULL,
        course_id INT NULL,
        description NVARCHAR(255) NULL,
        reason NVARCHAR(500) NULL,
        context_json NVARCHAR(MAX) NULL,
        reversal_of_id BIGINT NULL,
        created_by INT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        CONSTRAINT gmf_fk_ledger_reversal FOREIGN KEY (reversal_of_id) REFERENCES learning_gamification_xp_ledger (id)
    )
    CREATE INDEX gmf_ledger_user ON learning_gamification_xp_ledger (tenant_id, user_id, created_at)
    CREATE INDEX gmf_ledger_created ON learning_gamification_xp_ledger (tenant_id, created_at)
    CREATE INDEX gmf_ledger_course ON learning_gamification_xp_ledger (tenant_id, course_id, created_at)
    CREATE INDEX gmf_ledger_rule ON learning_gamification_xp_ledger (rule_id, user_id)
    CREATE INDEX gmf_ledger_source ON learning_gamification_xp_ledger (source_type, source_ref)
    CREATE UNIQUE INDEX gmf_ledger_reversal ON learning_gamification_xp_ledger (reversal_of_id) WHERE reversal_of_id IS NOT NULL
    CREATE INDEX gmf_xp_ledger_tenant ON learning_gamification_xp_ledger (tenant_id)
END;

-- learning_gamification_user_badges: Badges awarded to learners. Revocation sets revoked_*; rows are never deleted.
IF OBJECT_ID('learning_gamification_user_badges', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_user_badges (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        user_id INT NOT NULL,
        badge_id INT NOT NULL,
        awarded_at DATETIME NOT NULL DEFAULT GETDATE(),
        awarded_by INT NULL,
        source_type NVARCHAR(32) NULL,
        source_ref NVARCHAR(191) NULL,
        ledger_id BIGINT NULL,
        revoked_at DATETIME NULL,
        revoked_by INT NULL,
        revoke_reason NVARCHAR(500) NULL,
        grant_seq INT NOT NULL DEFAULT 1,
        grant_key CHAR(64) NULL,
        CONSTRAINT gmf_fk_user_badges_badge FOREIGN KEY (badge_id) REFERENCES learning_gamification_badges (id)
    )
    CREATE INDEX gmf_user_badges_user ON learning_gamification_user_badges (user_id, badge_id)
    CREATE INDEX gmf_user_badges_badge ON learning_gamification_user_badges (tenant_id, badge_id, awarded_at)
    CREATE INDEX gmf_user_badges_tenant ON learning_gamification_user_badges (tenant_id)
END;

-- learning_gamification_user_achievements: Per-learner achievement progress and unlocks (one row per learner and achievement).
IF OBJECT_ID('learning_gamification_user_achievements', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_user_achievements (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        user_id INT NOT NULL,
        achievement_id INT NOT NULL,
        current_progress INT NOT NULL DEFAULT 0,
        unlocked_at DATETIME NULL,
        unlocked_by INT NULL,
        ledger_id BIGINT NULL,
        revoked_at DATETIME NULL,
        revoked_by INT NULL,
        revoke_reason NVARCHAR(500) NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NULL,
        CONSTRAINT gmf_fk_user_ach_achievement FOREIGN KEY (achievement_id) REFERENCES learning_gamification_achievements (id)
    )
    CREATE UNIQUE INDEX gmf_user_ach_unique ON learning_gamification_user_achievements (achievement_id, user_id)
    CREATE INDEX gmf_user_ach_user ON learning_gamification_user_achievements (user_id, unlocked_at)
    CREATE INDEX gmf_user_ach_tenant ON learning_gamification_user_achievements (tenant_id, unlocked_at)
    CREATE INDEX gmf_user_achievements_tenant ON learning_gamification_user_achievements (tenant_id)
END;

-- learning_gamification_notifications: Durable celebration queue; shown_at is set once (race-safe) when displayed.
IF OBJECT_ID('learning_gamification_notifications', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_notifications (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        user_id INT NOT NULL,
        kind NVARCHAR(24) NOT NULL,
        payload_json NVARCHAR(MAX) NULL,
        ledger_id BIGINT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        shown_at DATETIME NULL,
        dismissed_at DATETIME NULL
    )
    CREATE INDEX gmf_notifications_pending ON learning_gamification_notifications (user_id, shown_at)
    CREATE INDEX gmf_notifications_tenant ON learning_gamification_notifications (tenant_id)
END;

-- learning_gamification_audit_log: Manual/admin actions: adjustments, reversals, revokes and configuration changes.
IF OBJECT_ID('learning_gamification_audit_log', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_audit_log (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        actor_user_id INT NULL,
        action NVARCHAR(64) NOT NULL,
        target_type NVARCHAR(32) NOT NULL,
        target_id NVARCHAR(64) NULL,
        subject_user_id INT NULL,
        reason NVARCHAR(500) NULL,
        before_json NVARCHAR(MAX) NULL,
        after_json NVARCHAR(MAX) NULL,
        ip_address NVARCHAR(45) NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE()
    )
    CREATE INDEX gmf_audit_created ON learning_gamification_audit_log (tenant_id, created_at)
    CREATE INDEX gmf_audit_target ON learning_gamification_audit_log (target_type, target_id)
    CREATE INDEX gmf_audit_subject ON learning_gamification_audit_log (subject_user_id, created_at)
    CREATE INDEX gmf_audit_log_tenant ON learning_gamification_audit_log (tenant_id)
END;

-- learning_gamification_challenges: Individual challenges (no team challenges).
IF OBJECT_ID('learning_gamification_challenges', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_challenges (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        title NVARCHAR(150) NOT NULL,
        description NVARCHAR(500) NULL,
        icon NVARCHAR(64) NULL,
        challenge_type NVARCHAR(32) NOT NULL,
        trigger_event NVARCHAR(64) NULL,
        conditions_json NVARCHAR(MAX) NULL,
        target INT NOT NULL DEFAULT 1,
        participation NVARCHAR(16) NOT NULL DEFAULT 'open',
        max_winners INT NULL,
        start_at DATETIME NULL,
        end_at DATETIME NULL,
        reward_xp INT NOT NULL DEFAULT 0,
        reward_badge_id INT NULL,
        eligibility_json NVARCHAR(MAX) NULL,
        config_json NVARCHAR(MAX) NULL,
        status NVARCHAR(16) NOT NULL DEFAULT 'draft',
        ended_at DATETIME NULL,
        ended_by INT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        created_by INT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        archived_at DATETIME NULL,
        archived_by INT NULL
    )
    CREATE INDEX gmf_challenges_status ON learning_gamification_challenges (tenant_id, status, start_at)
    CREATE INDEX gmf_challenges_tenant ON learning_gamification_challenges (tenant_id)
END;

-- learning_gamification_challenge_participants: Per-learner challenge progress. Winner ranks are unique per challenge (race-safe first-to-complete).
IF OBJECT_ID('learning_gamification_challenge_participants', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_challenge_participants (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        challenge_id INT NOT NULL,
        user_id INT NOT NULL,
        progress INT NOT NULL DEFAULT 0,
        joined_at DATETIME NOT NULL DEFAULT GETDATE(),
        last_progress_at DATETIME NULL,
        completed_at DATETIME NULL,
        winner_rank INT NULL,
        reward_ledger_id BIGINT NULL,
        CONSTRAINT gmf_fk_participants_challenge FOREIGN KEY (challenge_id) REFERENCES learning_gamification_challenges (id)
    )
    CREATE UNIQUE INDEX gmf_participants_unique ON learning_gamification_challenge_participants (challenge_id, user_id)
    CREATE UNIQUE INDEX gmf_participants_winner ON learning_gamification_challenge_participants (challenge_id, winner_rank) WHERE winner_rank IS NOT NULL
    CREATE INDEX gmf_participants_user ON learning_gamification_challenge_participants (user_id, completed_at)
    CREATE INDEX gmf_challenge_participants_tenant ON learning_gamification_challenge_participants (tenant_id)
END;

-- learning_gamification_streak_log: One row per learner per qualifying day.
IF OBJECT_ID('learning_gamification_streak_log', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_streak_log (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        user_id INT NOT NULL,
        activity_date DATE NOT NULL,
        qualifying_event NVARCHAR(64) NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX gmf_streak_day ON learning_gamification_streak_log (user_id, activity_date)
    CREATE INDEX gmf_streak_tenant ON learning_gamification_streak_log (tenant_id, activity_date)
    CREATE INDEX gmf_streak_log_tenant ON learning_gamification_streak_log (tenant_id)
END;

-- learning_gamification_leaderboard_cache: Optional materialised standings. scope_id = 0 for the global scope.
IF OBJECT_ID('learning_gamification_leaderboard_cache', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_leaderboard_cache (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        period_type NVARCHAR(16) NOT NULL,
        period_key NVARCHAR(16) NOT NULL,
        scope_type NVARCHAR(16) NOT NULL DEFAULT 'global',
        scope_id INT NOT NULL DEFAULT 0,
        user_id INT NOT NULL,
        xp INT NOT NULL DEFAULT 0,
        rank_position INT NOT NULL DEFAULT 0,
        computed_at DATETIME NOT NULL DEFAULT GETDATE()
    )
    CREATE UNIQUE INDEX gmf_lb_cache_unique ON learning_gamification_leaderboard_cache (period_type, period_key, scope_type, scope_id, user_id)
    CREATE INDEX gmf_lb_cache_rank ON learning_gamification_leaderboard_cache (tenant_id, period_type, period_key, scope_type, scope_id, rank_position)
    CREATE INDEX gmf_leaderboard_cache_tenant ON learning_gamification_leaderboard_cache (tenant_id)
END;

-- learning_gamification_polls: Polls: single_choice, multiple_choice (max_selections) or rating_scale (scale_min..scale_max).
IF OBJECT_ID('learning_gamification_polls', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_polls (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        question NVARCHAR(255) NOT NULL,
        description NVARCHAR(500) NULL,
        poll_type NVARCHAR(24) NOT NULL DEFAULT 'single_choice',
        max_selections INT NULL,
        scale_min INT NULL,
        scale_max INT NULL,
        start_at DATETIME NULL,
        end_at DATETIME NULL,
        xp_reward INT NOT NULL DEFAULT 0,
        is_anonymous SMALLINT NOT NULL DEFAULT 0,
        show_results SMALLINT NOT NULL DEFAULT 1,
        status NVARCHAR(16) NOT NULL DEFAULT 'draft',
        closed_at DATETIME NULL,
        closed_by INT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        created_by INT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        archived_at DATETIME NULL,
        archived_by INT NULL
    )
    CREATE INDEX gmf_polls_status ON learning_gamification_polls (tenant_id, status, start_at)
    CREATE INDEX gmf_polls_tenant ON learning_gamification_polls (tenant_id)
END;

-- learning_gamification_poll_options: Answer options of a poll, in display order.
IF OBJECT_ID('learning_gamification_poll_options', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_poll_options (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        poll_id INT NOT NULL,
        label NVARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        CONSTRAINT gmf_fk_poll_options_poll FOREIGN KEY (poll_id) REFERENCES learning_gamification_polls (id)
    )
    CREATE INDEX gmf_poll_options_poll ON learning_gamification_poll_options (poll_id, sort_order)
    CREATE INDEX gmf_poll_options_tenant ON learning_gamification_poll_options (tenant_id)
END;

-- learning_gamification_poll_responses: One submission per learner per poll (unique), for every poll type.
IF OBJECT_ID('learning_gamification_poll_responses', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_poll_responses (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        poll_id INT NOT NULL,
        user_id INT NOT NULL,
        rating INT NULL,
        submitted_at DATETIME NOT NULL DEFAULT GETDATE(),
        ledger_id BIGINT NULL,
        CONSTRAINT gmf_fk_poll_responses_poll FOREIGN KEY (poll_id) REFERENCES learning_gamification_polls (id)
    )
    CREATE UNIQUE INDEX gmf_poll_responses_once ON learning_gamification_poll_responses (poll_id, user_id)
    CREATE INDEX gmf_poll_responses_user ON learning_gamification_poll_responses (user_id, submitted_at)
    CREATE INDEX gmf_poll_responses_tenant ON learning_gamification_poll_responses (tenant_id)
END;

-- learning_gamification_poll_response_options: Options chosen in a response (several for multiple_choice).
IF OBJECT_ID('learning_gamification_poll_response_options', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_poll_response_options (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        response_id INT NOT NULL,
        poll_id INT NOT NULL,
        option_id INT NOT NULL,
        CONSTRAINT gmf_fk_poll_choice_response FOREIGN KEY (response_id) REFERENCES learning_gamification_poll_responses (id),
        CONSTRAINT gmf_fk_poll_choice_option FOREIGN KEY (option_id) REFERENCES learning_gamification_poll_options (id)
    )
    CREATE UNIQUE INDEX gmf_poll_choice_unique ON learning_gamification_poll_response_options (response_id, option_id)
    CREATE INDEX gmf_poll_choice_option ON learning_gamification_poll_response_options (poll_id, option_id)
    CREATE INDEX gmf_poll_response_options_tenant ON learning_gamification_poll_response_options (tenant_id)
END;

-- learning_gamification_quizzes: Lightweight gamification quizzes (not the LMS Test module).
IF OBJECT_ID('learning_gamification_quizzes', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_quizzes (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        title NVARCHAR(150) NOT NULL,
        description NVARCHAR(500) NULL,
        icon NVARCHAR(64) NULL,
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
        status NVARCHAR(16) NOT NULL DEFAULT 'draft',
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        created_by INT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        archived_at DATETIME NULL,
        archived_by INT NULL
    )
    CREATE INDEX gmf_quizzes_status ON learning_gamification_quizzes (tenant_id, status, start_at)
    CREATE INDEX gmf_quizzes_tenant ON learning_gamification_quizzes (tenant_id)
END;

-- learning_gamification_quiz_questions: Quiz questions, in display order.
IF OBJECT_ID('learning_gamification_quiz_questions', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_quiz_questions (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        quiz_id INT NOT NULL,
        prompt NVARCHAR(1000) NOT NULL,
        question_type NVARCHAR(16) NOT NULL DEFAULT 'single',
        explanation NVARCHAR(1000) NULL,
        points INT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        CONSTRAINT gmf_fk_quiz_questions_quiz FOREIGN KEY (quiz_id) REFERENCES learning_gamification_quizzes (id)
    )
    CREATE INDEX gmf_quiz_questions_quiz ON learning_gamification_quiz_questions (quiz_id, sort_order)
    CREATE INDEX gmf_quiz_questions_tenant ON learning_gamification_quiz_questions (tenant_id)
END;

-- learning_gamification_quiz_options: Options of a quiz question. is_correct is server-side only and must never be sent to learners.
IF OBJECT_ID('learning_gamification_quiz_options', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_quiz_options (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        question_id INT NOT NULL,
        label NVARCHAR(500) NOT NULL,
        is_correct SMALLINT NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0,
        CONSTRAINT gmf_fk_quiz_options_question FOREIGN KEY (question_id) REFERENCES learning_gamification_quiz_questions (id)
    )
    CREATE INDEX gmf_quiz_options_question ON learning_gamification_quiz_options (question_id, sort_order)
    CREATE INDEX gmf_quiz_options_tenant ON learning_gamification_quiz_options (tenant_id)
END;

-- learning_gamification_quiz_attempts: Server-side quiz attempts; (quiz, learner, attempt_number) unique so the attempt limit is race-safe.
IF OBJECT_ID('learning_gamification_quiz_attempts', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_quiz_attempts (
        id INT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        quiz_id INT NOT NULL,
        user_id INT NOT NULL,
        attempt_number INT NOT NULL,
        status NVARCHAR(16) NOT NULL DEFAULT 'in_progress',
        started_at DATETIME NOT NULL DEFAULT GETDATE(),
        submitted_at DATETIME NULL,
        question_count INT NOT NULL DEFAULT 0,
        correct_count INT NOT NULL DEFAULT 0,
        score_pct INT NULL,
        passed SMALLINT NULL,
        is_perfect SMALLINT NULL,
        xp_awarded INT NOT NULL DEFAULT 0,
        ledger_id BIGINT NULL,
        CONSTRAINT gmf_fk_quiz_attempts_quiz FOREIGN KEY (quiz_id) REFERENCES learning_gamification_quizzes (id)
    )
    CREATE UNIQUE INDEX gmf_quiz_attempts_unique ON learning_gamification_quiz_attempts (quiz_id, user_id, attempt_number)
    CREATE INDEX gmf_quiz_attempts_user ON learning_gamification_quiz_attempts (user_id, submitted_at)
    CREATE INDEX gmf_quiz_attempts_tenant ON learning_gamification_quiz_attempts (tenant_id)
END;

-- learning_gamification_quiz_answers: Options selected in a quiz attempt (scored server-side).
IF OBJECT_ID('learning_gamification_quiz_answers', 'U') IS NULL
BEGIN
    CREATE TABLE learning_gamification_quiz_answers (
        id BIGINT IDENTITY(1,1) PRIMARY KEY,
        tenant_id INT NULL,
        attempt_id INT NOT NULL,
        question_id INT NOT NULL,
        option_id INT NOT NULL,
        is_correct SMALLINT NOT NULL DEFAULT 0,
        CONSTRAINT gmf_fk_quiz_answers_attempt FOREIGN KEY (attempt_id) REFERENCES learning_gamification_quiz_attempts (id),
        CONSTRAINT gmf_fk_quiz_answers_question FOREIGN KEY (question_id) REFERENCES learning_gamification_quiz_questions (id),
        CONSTRAINT gmf_fk_quiz_answers_option FOREIGN KEY (option_id) REFERENCES learning_gamification_quiz_options (id)
    )
    CREATE UNIQUE INDEX gmf_quiz_answers_unique ON learning_gamification_quiz_answers (attempt_id, question_id, option_id)
    CREATE INDEX gmf_quiz_answers_tenant ON learning_gamification_quiz_answers (tenant_id)
END;

-- Columns and indexes added after a table was first released (M5, M6). Guarded, so each
-- runs once: they upgrade tables made by an earlier version (on SQL Server they
-- also create those indexes on a fresh install - see the CREATE TABLE blocks).
IF COL_LENGTH('learning_gamification_user_badges', 'grant_seq') IS NULL ALTER TABLE learning_gamification_user_badges ADD grant_seq INT NOT NULL DEFAULT 1;
IF COL_LENGTH('learning_gamification_user_badges', 'grant_key') IS NULL ALTER TABLE learning_gamification_user_badges ADD grant_key CHAR(64) NULL;
IF COL_LENGTH('learning_gamification_processed_events', 'occurred_at') IS NULL ALTER TABLE learning_gamification_processed_events ADD occurred_at DATETIME NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'gmf_levels_threshold' AND object_id = OBJECT_ID('learning_gamification_levels')) CREATE UNIQUE INDEX gmf_levels_threshold ON learning_gamification_levels (tenant_id, min_xp);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'gmf_user_badges_seq' AND object_id = OBJECT_ID('learning_gamification_user_badges')) CREATE UNIQUE INDEX gmf_user_badges_seq ON learning_gamification_user_badges (badge_id, user_id, grant_seq);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'gmf_user_badges_key' AND object_id = OBJECT_ID('learning_gamification_user_badges')) CREATE UNIQUE INDEX gmf_user_badges_key ON learning_gamification_user_badges (grant_key) WHERE grant_key IS NOT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'gmf_processed_rule_time' AND object_id = OBJECT_ID('learning_gamification_processed_events')) CREATE INDEX gmf_processed_rule_time ON learning_gamification_processed_events (rule_id, user_id, occurred_at);

-- Seeds for the Enterprise tenant (tenant_id IS NULL). Cloud tenants are seeded
-- by the plugin on first use. Only missing rows are inserted, so admin changes
-- and deletions are never overwritten by a later update.
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'enabled', 'on' WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'enabled');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'xp_singular', 'XP' WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'xp_singular');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'xp_plural', 'XP' WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'xp_plural');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'xp_symbol', '' WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'xp_symbol');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'notification_position', 'top-right' WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'notification_position');
INSERT INTO learning_gamification_settings (tenant_id, setting_key, setting_value) SELECT NULL, 'celebration_level', 'standard' WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_settings WHERE tenant_id IS NULL AND setting_key = 'celebration_level');
INSERT INTO learning_gamification_levels (tenant_id, level_number, name, description, min_xp, icon, tone, is_active, sort_order)
SELECT NULL, seed.level_number, seed.name, seed.description, seed.min_xp, seed.icon, seed.tone, 1, seed.sort_order
FROM (SELECT 1 AS level_number, 'Beginner' AS name, 'Just getting started.' AS description, 0 AS min_xp, 'sprout' AS icon, 'slate' AS tone, 1 AS sort_order
    UNION ALL SELECT 2 AS level_number, 'Explorer' AS name, 'Building momentum across courses.' AS description, 500 AS min_xp, 'compass' AS icon, 'blue' AS tone, 2 AS sort_order
    UNION ALL SELECT 3 AS level_number, 'Achiever' AS name, 'Consistently finishing what you start.' AS description, 1500 AS min_xp, 'target' AS icon, 'purple' AS tone, 3 AS sort_order
    UNION ALL SELECT 4 AS level_number, 'Expert' AS name, 'Deep, demonstrated mastery.' AS description, 3500 AS min_xp, 'award' AS icon, 'orange' AS tone, 4 AS sort_order
    UNION ALL SELECT 5 AS level_number, 'Master' AS name, 'The top of the learning curve.' AS description, 7500 AS min_xp, 'crown' AS icon, 'yellow' AS tone, 5 AS sort_order) seed
WHERE NOT EXISTS (SELECT 1 FROM learning_gamification_levels WHERE tenant_id IS NULL);
