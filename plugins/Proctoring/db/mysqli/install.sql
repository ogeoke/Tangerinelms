-- Add a new column to the learning_testtrack table
ALTER TABLE learning_testtrack
ADD COLUMN proctoring_video_path VARCHAR(255) DEFAULT '' NULL AFTER suspended_until;

-- Add a new column to the learning_test table
ALTER TABLE learning_test
ADD COLUMN enable_proctoring TINYINT(1) NOT NULL DEFAULT 0 AFTER gradimento;
