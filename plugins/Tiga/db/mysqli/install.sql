-- Create learning_tiga table
CREATE TABLE IF NOT EXISTS learning_tiga (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NULL,
    description TEXT NULL,
    start_date_time DATETIME NULL,
    end_date_time DATETIME NULL,
    created_by INT,
    status TINYINT DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_comments table
CREATE TABLE IF NOT EXISTS learning_tiga_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_idst INT,
    tiga_id INT,
    comment VARCHAR(255) NULL,
    status TINYINT DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_settings table
CREATE TABLE IF NOT EXISTS learning_tiga_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tab_name VARCHAR(255),
    field_name VARCHAR(255),
    field_value VARCHAR(255) NULL,
    tenant_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_points table
CREATE TABLE IF NOT EXISTS learning_tiga_points (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_idst INT,
    login_points INT NULL DEFAULT 0,
    login_counts INT NULL DEFAULT 0,
    course_points INT NULL DEFAULT 0,
    course_counts INT NULL DEFAULT 0,
    last_course_id INT NULL DEFAULT 0,
    certificate_points INT NULL DEFAULT 0,
    certificate_counts INT NULL DEFAULT 0,
    last_certificate_id INT NULL DEFAULT 0,
    test_points INT NULL DEFAULT 0,
    test_counts INT NULL DEFAULT 0,
    last_test_id INT NULL DEFAULT 0,
    discussion_points INT NULL DEFAULT 0,
    discussion_counts INT NULL DEFAULT 0,
    last_discussion_id INT NULL DEFAULT 0,
    competence_points INT NULL DEFAULT 0,
    competence_counts INT NULL DEFAULT 0,
    last_competence_id INT NULL DEFAULT 0,
    other_counts INT NULL DEFAULT 0,
    other_points INT NULL DEFAULT 0,
    year_received INT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_badges table
CREATE TABLE IF NOT EXISTS learning_tiga_badges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    type VARCHAR(255) NOT NULL,
    threshold INT NULL DEFAULT 0,
    default_filename TEXT,
    filename TEXT NULL,
    tenant_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_userbadges table
CREATE TABLE IF NOT EXISTS learning_tiga_userbadges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_idst INT,
    badge_id INT,
    year_received INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_levels table
CREATE TABLE IF NOT EXISTS learning_tiga_levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_idst INT,
    user_level INT NULL DEFAULT 0,
    prev_points INT NULL DEFAULT 0,
    prev_badgecount INT NULL DEFAULT 0,
    prev_coursecount INT NULL DEFAULT 0,
    year_received INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_leaderboard table
CREATE TABLE IF NOT EXISTS learning_tiga_leaderboard (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_idst INT,
    total_points INT NULL,
    total_badges INT NULL,
    current_level INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_notification table
CREATE TABLE IF NOT EXISTS learning_tiga_notification (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255),
    event VARCHAR(255),
    course_filter TEXT,
    recipient_type VARCHAR(50),
    recipients TEXT,
    body TEXT,
    allow_comment BIT DEFAULT 0,
    status BIT DEFAULT 0,
    start_date DATE NULL,
    end_date DATE NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_poll table
CREATE TABLE IF NOT EXISTS learning_tiga_poll (
    id INT AUTO_INCREMENT PRIMARY KEY,
    question VARCHAR(255) NULL,
    startdate DATETIME NULL,
    enddate DATETIME NULL,
    created_by INT NULL,
    status TINYINT DEFAULT 0,
    tenant_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_polloptions table
CREATE TABLE IF NOT EXISTS learning_tiga_polloptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    poll_id INT NOT NULL,
    option_text VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_pollvotes table
CREATE TABLE IF NOT EXISTS learning_tiga_pollvotes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    poll_id INT NOT NULL,
    option_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_quiz table
CREATE TABLE IF NOT EXISTS learning_tiga_quiz (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    startdate DATETIME NULL,
    enddate DATETIME NULL,
    pass_mark INT NOT NULL,
    point_incentive INT DEFAULT 0,
    created_by INT NULL,
    status TINYINT DEFAULT 0,
    tenant_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_quizquest table
CREATE TABLE IF NOT EXISTS learning_tiga_quizquest (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id INT NOT NULL,
    question_text TEXT NOT NULL,
    question_type VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_quizoptions table
CREATE TABLE IF NOT EXISTS learning_tiga_quizoptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    question_id INT NOT NULL,
    option_text VARCHAR(255) NOT NULL,
    is_correct INT DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_user_quizzes table
CREATE TABLE IF NOT EXISTS learning_tiga_user_quizzes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    quiz_id INT NOT NULL,
    completed_at DATETIME NULL,
    score INT DEFAULT 0,
    points INT DEFAULT 0,
    status INT DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Create learning_tiga_user_answers table
CREATE TABLE IF NOT EXISTS learning_tiga_user_answers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_quiz_id INT NOT NULL,
    question_id INT NOT NULL,
    option_id INT NULL,
    answered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_correct INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
