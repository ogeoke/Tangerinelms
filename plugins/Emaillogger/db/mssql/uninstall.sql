-- Uninstall
IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_failed_emails')
BEGIN
    DROP TABLE  core_failed_emails
END;
