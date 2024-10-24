-- Uninstall
IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_content_approvals')
BEGIN
    DROP TABLE  core_content_approvals
END;

ALTER TABLE learning_organization DROP CONSTRAINT DF_isApproved;

ALTER TABLE learning_organization DROP COLUMN isApproved;
