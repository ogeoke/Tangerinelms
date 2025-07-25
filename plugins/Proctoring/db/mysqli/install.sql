-- Add 'proctoring_video_path' column if it doesn't exist
-- ALTER TABLE learning_testtrack ADD IF NOT EXISTS proctoring_video_path VARCHAR(255) NULL DEFAULT '';

-- Add 'enable_proctoring' column if it doesn't exist
-- ALTER TABLE learning_test ADD IF NOT EXISTS enable_proctoring INT NOT NULL DEFAULT 0;

--creating core_chunk_path table
CREATE TABLE IF NOT EXISTS core_chunk_path (
    id INT AUTO_INCREMENT PRIMARY KEY,
    idTrack VARCHAR(100) NOT NULL,
    session_token VARCHAR(100) NOT NULL,
    file_path TEXT NOT NULL,
    status ENUM('pending', 'processing', 'done', 'error') DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
