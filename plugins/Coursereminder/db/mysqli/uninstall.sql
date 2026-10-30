-- Uninstall
DROP TABLE IF EXISTS learning_course_reminders;

DROP TABLE IF EXISTS learning_course_reminders_interval;

DROP TABLE IF EXISTS learning_course_reminders_sent;

DROP TABLE IF EXISTS learning_course_reminders_queue;

ALTER TABLE learning_course DROP COLUMN reminders_enabled;
ALTER TABLE learning_course DROP COLUMN reminders_custom;