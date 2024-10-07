-- Uninstall
IF EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_meeting_id' AND object_id = OBJECT_ID('learning_jitsimeet'))
BEGIN
    DROP INDEX idx_meeting_id ON learning_jitsimeet
END;
