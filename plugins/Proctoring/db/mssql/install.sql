-- Check and add 'proctoring_video_path' column to 'learning_testtrack'
--IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_NAME = 'learning_testtrack' AND COLUMN_NAME = 'proctoring_video_path') BEGIN
--     EXEC('ALTER TABLE learning_testtrack ADD proctoring_video_path VARCHAR(255) NULL DEFAULT ''')
-- END;

-- Check and add 'enable_proctoring' column to 'learning_test'
-- IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_NAME = 'learning_test' AND COLUMN_NAME = 'enable_proctoring')
-- BEGIN
--     EXEC('ALTER TABLE learning_test ADD enable_proctoring INT NOT NULL DEFAULT 0')
-- END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_chunk_path')
BEGIN
    CREATE TABLE core_chunk_path (
        id INT IDENTITY(1,1) PRIMARY KEY,
        idTrack INT NOT NULL,
        session_token VARCHAR(100) NOT NULL,
        file_path NVARCHAR(MAX) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
)
END;
