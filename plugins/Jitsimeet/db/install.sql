IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_jitsimeet')
BEGIN
  CREATE TABLE learning_jitsimeet (
      id INT IDENTITY(1,1) PRIMARY KEY,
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
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
  CREATE INDEX meeting_id ON learning_jitsimeet (meeting_id)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_jitsimeet_users')
BEGIN
  CREATE TABLE learning_jitsimeet_users (
    id INT IDENTITY(1,1) PRIMARY KEY,
    meeting_id VARCHAR(255),
    user_id VARCHAR(255),
    participant_id VARCHAR(255),
    joined_at DATETIME DEFAULT GETDATE(),
    left_at DATETIME NULL,
    status VARCHAR(255),
    created_at DATETIME DEFAULT GETDATE(),
    updated_at DATETIME DEFAULT GETDATE()
  )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_jitsimeet_participants')
BEGIN
  CREATE TABLE learning_jitsimeet_participants (
    id INT IDENTITY(1,1) PRIMARY KEY,
    meeting_id VARCHAR(255),
    user_id VARCHAR(255),
    created_at DATETIME DEFAULT GETDATE(),
    updated_at DATETIME DEFAULT GETDATE()
  )
END;

