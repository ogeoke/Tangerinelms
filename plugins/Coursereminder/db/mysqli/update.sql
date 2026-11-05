-- PluginmanagerAdm imports this file when updating the plugin (1.1: reminder intervals per course).
-- Keep every statement idempotent because the same file runs on future updates.

-- the interval table: course_id (empty = the default list shared by all courses, as every existing row)
SET @coursereminder_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'learning_course_reminders_interval'
       AND COLUMN_NAME = 'course_id') = 0,
    'ALTER TABLE learning_course_reminders_interval ADD COLUMN course_id INT NULL',
    'SELECT 1'
);
PREPARE coursereminder_stmt FROM @coursereminder_sql;
EXECUTE coursereminder_stmt;
DEALLOCATE PREPARE coursereminder_stmt;

-- the course: reminders_custom (0 = it uses the default intervals, 1 = its own)
SET @coursereminder_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'learning_course'
       AND COLUMN_NAME = 'reminders_custom') = 0,
    'ALTER TABLE learning_course ADD COLUMN reminders_custom INT NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE coursereminder_stmt FROM @coursereminder_sql;
EXECUTE coursereminder_stmt;
DEALLOCATE PREPARE coursereminder_stmt;
