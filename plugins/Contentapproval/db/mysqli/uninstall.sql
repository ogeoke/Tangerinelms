-- Uninstall
DROP TABLE IF EXISTS core_content_approvals;

ALTER TABLE learning_organization DROP COLUMN isApproved;