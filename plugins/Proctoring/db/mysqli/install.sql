-- Add 'proctoring_video_path' column if it doesn't exist
-- ALTER TABLE learning_testtrack ADD IF NOT EXISTS proctoring_video_path VARCHAR(255) NULL DEFAULT '';

-- Add 'enable_proctoring' column if it doesn't exist
-- ALTER TABLE learning_test ADD IF NOT EXISTS enable_proctoring INT NOT NULL DEFAULT 0;

