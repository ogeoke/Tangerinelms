CREATE TABLE IF NOT EXISTS learning_course_request (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_name VARCHAR(255) NOT NULL,
    hours_training VARCHAR(25) NOT NULL,
    durations VARCHAR(255) NOT NULL,
    price_tag DECIMAL(11,0) NOT NULL DEFAULT 0,
    num_of_users INT,
    total DECIMAL(11,0),
    course_id VARCHAR(255) NOT NULL,
    request_status INT NOT NULL DEFAULT 0,
    timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    users_name VARCHAR(250)
);
