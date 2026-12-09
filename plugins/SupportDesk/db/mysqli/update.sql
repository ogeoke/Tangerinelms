-- PluginmanagerAdm imports this file when updating the plugin.
-- Keep every statement idempotent because the same file runs on future updates.
-- update() fills this table, and a plugin that was already active never runs activate.sql again
CREATE TABLE IF NOT EXISTS core_tickets_support_emails (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
SET @supportdesk_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'core_tickets'
       AND COLUMN_NAME = 'reported_on') = 0,
    'ALTER TABLE core_tickets ADD reported_on DATE NULL AFTER status',
    'SELECT 1'
);
PREPARE supportdesk_stmt FROM @supportdesk_sql;
EXECUTE supportdesk_stmt;
DEALLOCATE PREPARE supportdesk_stmt;
