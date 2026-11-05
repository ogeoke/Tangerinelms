IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_reminders')
BEGIN
    CREATE TABLE learning_course_reminders (
        id INT IDENTITY(1,1) PRIMARY KEY,
        reminder_type VARCHAR(50) CHECK (reminder_type IN ('course_login', 'course_start', 'course_end')),
        message NVARCHAR(MAX),
        subject VARCHAR(255),
        is_active INT DEFAULT 1,
        created_at DATETIME2 DEFAULT GETDATE(),
        updated_at DATETIME2 DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_reminders_interval')
BEGIN
    CREATE TABLE learning_course_reminders_interval (
        id INT IDENTITY(1,1) PRIMARY KEY,
        reminder_type VARCHAR(50) CHECK (reminder_type IN ('course_login', 'course_start', 'course_end')),
        days INT DEFAULT 0,
        hours INT DEFAULT 0,
        mins INT DEFAULT 0,
        course_id INT NULL,
        created_at DATETIME2 DEFAULT GETDATE(),
        updated_at DATETIME2 DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_reminders_sent')
BEGIN
    CREATE TABLE learning_course_reminders_sent (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_id INT,
        course_id INT,
        reminder_type VARCHAR(50) CHECK (reminder_type IN ('course_login', 'course_start', 'course_end')),
        reminder_ref VARCHAR(255) NOT NULL,
        sent_at DATETIME2 DEFAULT GETDATE(),
        created_at DATETIME2 DEFAULT GETDATE(),
        updated_at DATETIME2 DEFAULT GETDATE()
    )
END;


IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_course_reminders_queue')
BEGIN
    CREATE TABLE learning_course_reminders_queue (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_id INT NOT NULL,
        course_id INT NOT NULL,
        reminder_type VARCHAR(50) NOT NULL CHECK (reminder_type IN ('course_login', 'course_start', 'course_end')),
        reminder_ref VARCHAR(255) NOT NULL,
        mail_data NVARCHAR(MAX) NOT NULL,
        sent_status VARCHAR(10) DEFAULT 'pending' CHECK (sent_status IN ('pending', 'failed')),
        attempts INT DEFAULT 0,
        max_attempts INT DEFAULT 3,
        created_at DATETIME2 DEFAULT GETDATE(),
        updated_at DATETIME2 DEFAULT GETDATE()
    )
END;


ALTER TABLE learning_course ADD reminders_enabled INT;

ALTER TABLE learning_course ADD CONSTRAINT DF_reminders_enabled DEFAULT 1 FOR reminders_enabled;

UPDATE learning_course SET reminders_enabled = 1 WHERE reminders_enabled IS NULL;

ALTER TABLE learning_course ADD reminders_custom INT NOT NULL CONSTRAINT DF_reminders_custom DEFAULT 0;

