CREATE TABLE IF NOT EXISTS learning_course_reminders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reminder_type ENUM('course_login', 'course_start', 'course_end'),
    message TEXT,
    subject VARCHAR(255),
    is_active INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS learning_course_reminders_interval (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reminder_type ENUM('course_login', 'course_start', 'course_end'),
    days INT DEFAULT 0,
	hours INT DEFAULT 0,
	mins INT DEFAULT 0,
    course_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS learning_course_reminders_sent (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    course_id INT,
    reminder_type ENUM('course_login', 'course_start', 'course_end'),
    reminder_ref VARCHAR(255) NOT NULL,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS learning_course_reminders_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    course_id INT,
    reminder_type ENUM('course_login', 'course_start', 'course_end'),
    reminder_ref VARCHAR(255) NOT NULL,
    mail_data LONGTEXT NOT NULL,
    sent_status ENUM('pending', 'failed') DEFAULT 'pending',
    attempts INT DEFAULT 0,
    max_attempts INT DEFAULT 3,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE learning_course ADD COLUMN reminders_enabled INT DEFAULT 1;

ALTER TABLE learning_course ADD COLUMN reminders_custom INT NOT NULL DEFAULT 0;

UPDATE learning_course SET reminders_enabled = 1 WHERE reminders_enabled IS NULL;