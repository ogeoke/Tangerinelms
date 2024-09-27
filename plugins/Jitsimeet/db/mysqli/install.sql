-- Creating the learning_jitsimeet table
CREATE TABLE IF NOT EXISTS learning_jitsimeet (
    id INT AUTO_INCREMENT PRIMARY KEY,
    meeting_id VARCHAR(255),
    course_id VARCHAR(255) NULL,
    title VARCHAR(255),
    description VARCHAR(255) NULL,
    timezone VARCHAR(255) NULL,
    meeting_date DATE,
    start_time TIME,
    end_time TIME NULL,
    meeting_password VARCHAR(255) NULL,
    created_by VARCHAR(255),
    status VARCHAR(255) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Creating an index for the meeting_id column
CREATE INDEX idx_meeting_id ON learning_jitsimeet (meeting_id);

-- Creating the learning_jitsimeet_users table
CREATE TABLE IF NOT EXISTS learning_jitsimeet_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    meeting_id VARCHAR(255),
    user_id VARCHAR(255),
    participant_id VARCHAR(255),
    joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    left_at DATETIME NULL,
    status VARCHAR(255),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Creating the learning_jitsimeet_participants table
CREATE TABLE IF NOT EXISTS learning_jitsimeet_participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    meeting_id VARCHAR(255),
    user_id VARCHAR(255),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
