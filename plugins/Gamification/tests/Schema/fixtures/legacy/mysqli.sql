-- A pre-existing, NON-canonical learning_gamification_* schema (not produced by
-- any version of this plugin) reproducing the symptoms of the failed real
-- install: ids of another integer type (BIGINT UNSIGNED), a settings table
-- without setting_value, a levels table without level_number / tenant_uq.
CREATE TABLE learning_gamification_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    setting_key VARCHAR(64) NOT NULL,
    `value` TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO learning_gamification_settings (tenant_id, setting_key, `value`) VALUES (NULL, 'xp_plural', 'Points');
CREATE TABLE learning_gamification_levels (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    name VARCHAR(100) NOT NULL,
    min_xp INT NOT NULL DEFAULT 0,
    icon VARCHAR(64) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO learning_gamification_levels (tenant_id, name, min_xp) VALUES (NULL, 'Novice', 0), (NULL, 'Pro', 1000);
CREATE TABLE learning_gamification_badges (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    name VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE learning_gamification_achievements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    name VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE learning_gamification_poll_responses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    poll_id BIGINT UNSIGNED NOT NULL,
    user_id INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE learning_gamification_quiz_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    quiz_id BIGINT UNSIGNED NOT NULL,
    user_id INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
