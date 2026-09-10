-- PluginmanagerAdm imports this file when updating the plugin.
-- Keep every statement idempotent because the same file runs on future updates.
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
