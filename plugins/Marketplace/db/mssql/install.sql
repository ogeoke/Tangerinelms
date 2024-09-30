IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_request')
BEGIN
  CREATE TABLE learning_course_request (
    id INT IDENTITY(1,1) PRIMARY KEY,
    course_name VARCHAR(255) NOT NULL,
    hours_training VARCHAR(25) NOT NULL,
    durations VARCHAR(255) NOT NULL,
    price_tag DECIMAL(11,0) NOT NULL DEFAULT 0,
    num_of_users INT,
    total DECIMAL(11,0),
    course_id VARCHAR(255) NOT NULL,
    request_status int NOT NULL DEFAULT 0,
    [timestamp] DATETIME2 NOT NULL DEFAULT GETDATE(),
    users_name VARCHAR(250),
  )
END;
