IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_recommendations')
BEGIN
   CREATE TABLE learning_course_recommendations (
        id INT IDENTITY(1,1) PRIMARY KEY,
        recommender_id INT NOT NULL,
        user_id INT NOT NULL,
        course_id INT NOT NULL,
        status VARCHAR(10) DEFAULT 'pending' CHECK (status IN ('pending', 'accepted', 'rejected')),
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
END;