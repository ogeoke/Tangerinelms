-- A pre-existing, NON-canonical learning_gamification_* schema (not produced by
-- any version of this plugin): BIGINT ids where the plugin uses INT, a settings
-- table without setting_value, a levels table without level_number.
CREATE TABLE learning_gamification_settings (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    tenant_id INT NULL,
    setting_key NVARCHAR(64) NOT NULL,
    value NVARCHAR(MAX) NULL
);
INSERT INTO learning_gamification_settings (tenant_id, setting_key, value) VALUES (NULL, 'xp_plural', 'Points');
CREATE TABLE learning_gamification_levels (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    tenant_id INT NULL,
    name NVARCHAR(100) NOT NULL,
    min_xp INT NOT NULL DEFAULT 0,
    icon NVARCHAR(64) NULL
);
INSERT INTO learning_gamification_levels (tenant_id, name, min_xp) VALUES (NULL, 'Novice', 0), (NULL, 'Pro', 1000);
CREATE TABLE learning_gamification_badges (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    tenant_id INT NULL,
    name NVARCHAR(150) NOT NULL
);
CREATE TABLE learning_gamification_achievements (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    tenant_id INT NULL,
    name NVARCHAR(150) NOT NULL
);
CREATE TABLE learning_gamification_poll_responses (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    tenant_id INT NULL,
    poll_id BIGINT NOT NULL,
    user_id INT NOT NULL
);
CREATE TABLE learning_gamification_quiz_attempts (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    tenant_id INT NULL,
    quiz_id BIGINT NOT NULL,
    user_id INT NOT NULL
);
