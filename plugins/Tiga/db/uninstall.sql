-- -- Disable foreign key checks
-- EXEC sp_MSforeachtable 'ALTER TABLE ? NOCHECK CONSTRAINT ALL';

-- Drop the tables
-- DROP TABLE learning_tiga_comments;
-- DROP TABLE learning_tiga;

-- Enable foreign key checks
-- EXEC sp_MSforeachtable 'ALTER TABLE ? WITH CHECK CHECK CONSTRAINT ALL';
