CREATE TABLE IF NOT EXISTS learning_course_recommendations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    recommender_id INT NOT NULL,
    user_id INT NOT NULL,
    course_id INT NOT NULL,
    status ENUM('pending', 'accepted', 'rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
