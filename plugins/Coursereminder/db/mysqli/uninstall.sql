-- Uninstall
DROP TABLE IF EXISTS learning_course_reminders;

DROP TABLE IF EXISTS learning_course_reminders_interval;

DROP TABLE IF EXISTS learning_course_reminder_sent;

ALTER TABLE learning_course DROP COLUMN reminders_enabled;