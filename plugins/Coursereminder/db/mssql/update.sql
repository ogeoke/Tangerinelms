-- PluginmanagerAdm imports this file when updating the plugin (1.1: reminder intervals per course).
-- Keep every statement idempotent because the same file runs on future updates.

-- the interval table: course_id (empty = the default list shared by all courses, as every existing row)
IF COL_LENGTH('learning_course_reminders_interval', 'course_id') IS NULL
    ALTER TABLE learning_course_reminders_interval ADD course_id INT NULL;

-- the course: reminders_custom (0 = it uses the default intervals, 1 = its own)
IF COL_LENGTH('learning_course', 'reminders_custom') IS NULL
    ALTER TABLE learning_course ADD reminders_custom INT NOT NULL CONSTRAINT DF_reminders_custom DEFAULT 0;
