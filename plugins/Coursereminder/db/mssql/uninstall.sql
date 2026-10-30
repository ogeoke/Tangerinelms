-- Uninstall
IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_reminders')
BEGIN
    DROP TABLE  learning_course_reminders
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_reminders_interval')
BEGIN
    DROP TABLE  learning_course_reminders_interval
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_reminders_sent')
BEGIN
    DROP TABLE  learning_course_reminders_sent
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_reminders_queue')
BEGIN
    DROP TABLE  learning_course_reminders_queue
END;

ALTER TABLE learning_course DROP CONSTRAINT DF_reminders_enabled;

ALTER TABLE learning_course DROP COLUMN reminders_enabled;
ALTER TABLE learning_course DROP CONSTRAINT DF_reminders_custom;
ALTER TABLE learning_course DROP COLUMN reminders_custom;
