
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga')
BEGIN
    CREATE TABLE learning_tiga (
        id INT IDENTITY(1,1) PRIMARY KEY,
        title VARCHAR(255) NULL,
        description TEXT NULL,
        start_date_time DATETIME NULL,
        end_date_time DATETIME NULL,
        created_by INT,
        status TINYINT DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_comments')
BEGIN
  CREATE TABLE learning_tiga_comments (
      id INT IDENTITY(1,1) PRIMARY KEY,
      user_idst INT,
      tiga_id INT,
      comment VARCHAR(255) NULL,
      status TINYINT DEFAULT 1,
      created_at DATETIME NOT NULL DEFAULT GETDATE(),
      updated_at DATETIME NOT NULL DEFAULT GETDATE()
  )
END;

-- Setting Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_settings')
BEGIN
  CREATE TABLE learning_tiga_settings (
      id INT IDENTITY(1,1) PRIMARY KEY,
      tab_name NVARCHAR(255),
      field_name NVARCHAR(255),
      field_value NVARCHAR(255) NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

-- Points Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_points')
BEGIN
  CREATE TABLE learning_tiga_points (
      id INT IDENTITY(1,1) PRIMARY KEY,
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
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

-- Badges Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_badges')
BEGIN
  CREATE TABLE learning_tiga_badges (
      id INT IDENTITY(1,1) PRIMARY KEY,
      title NVARCHAR(255) NOT NULL,
      description NVARCHAR(MAX),
      type NVARCHAR(255) NOT NULL,
      threshold INT NULL DEFAULT 0,
      default_filename NVARCHAR(MAX),
      filename NVARCHAR(MAX) NULL,
      tenant_id INT NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

-- User Badges Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_userbadges')
BEGIN
  CREATE TABLE learning_tiga_userbadges (
      id INT IDENTITY(1,1) PRIMARY KEY,
      user_idst INT,
      badge_id INT,
      year_received INT NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;


-- Levels Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_levels')
BEGIN
  CREATE TABLE learning_tiga_levels (
      id INT IDENTITY(1,1) PRIMARY KEY,
      user_idst INT,
      user_level INT NULL DEFAULT 0,
      prev_points INT NULL  DEFAULT 0,
      prev_badgecount INT NULL  DEFAULT 0,
      prev_coursecount INT NULL  DEFAULT 0,
      year_received INT NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

-- Leaderboard Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_leaderboard')
BEGIN
  CREATE TABLE learning_tiga_leaderboard (
      id INT IDENTITY(1,1) PRIMARY KEY,
      user_idst INT,
      total_points INT NULL,
      total_badges INT NULL,
      current_level INT NULL,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
  )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_notification')
BEGIN
    CREATE TABLE learning_tiga_notification (
        id INT IDENTITY(1,1) PRIMARY KEY,
        title NVARCHAR(255),
        event NVARCHAR(255),
        course_filter NVARCHAR(MAX),
        recipient_type NVARCHAR(50),
        recipients NVARCHAR(MAX),
        body NVARCHAR(MAX),
        allow_comment BIT DEFAULT 0,
        status BIT DEFAULT 0,
        start_date DATE NULL,
        end_date DATE NULL,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
END;

-- Create Poll Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_poll')
BEGIN
    CREATE TABLE learning_tiga_poll (
        id INT IDENTITY(1,1) PRIMARY KEY,
        question VARCHAR(255) NULL,
        startdate DATETIME NULL,
        enddate DATETIME NULL,
        created_by INT NULL,
        status TINYINT DEFAULT 0,
        tenant_id INT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;

-- Create PollOptions Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_polloptions')
BEGIN
    CREATE TABLE learning_tiga_polloptions (
        id INT IDENTITY(1,1) PRIMARY KEY,
        poll_id INT NOT NULL,
        option_text VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;

    -- Create PollVotes Table
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_pollvotes')
    BEGIN
        CREATE TABLE learning_tiga_pollvotes (
            id INT IDENTITY(1,1) PRIMARY KEY,
            user_id INT NOT NULL,
            poll_id INT NOT NULL,
            option_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT GETDATE(),
            updated_at DATETIME NOT NULL DEFAULT GETDATE()
        )
    END;

-- Create Quizzes Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_quiz')
BEGIN
    CREATE TABLE learning_tiga_quiz (
        id INT IDENTITY(1,1) PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT NULL,
        startdate DATETIME NULL,
        enddate DATETIME NULL,
        pass_mark INT NOT NULL,
        point_incentive INT DEFAULT 0,
        created_by INT NULL,
        status TINYINT DEFAULT 0,
        tenant_id INT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;

-- Create Questions Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_quizquest')
BEGIN
    CREATE TABLE learning_tiga_quizquest (
        id INT IDENTITY(1,1) PRIMARY KEY,
        quiz_id INT NOT NULL,
        question_text TEXT NOT NULL,
        question_type VARCHAR(50) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE(),
    )
END;

-- Create Options Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_quizoptions')
BEGIN
    CREATE TABLE learning_tiga_quizoptions (
        id INT IDENTITY(1,1) PRIMARY KEY,
        question_id INT NOT NULL,
        option_text VARCHAR(255) NOT NULL,
        is_correct INT DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE(),
    )
END;

-- Create User_Quizzes Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_user_quizzes')
BEGIN
    CREATE TABLE learning_tiga_user_quizzes (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_id INT NOT NULL,
        quiz_id INT NOT NULL,
        completed_at DATETIME NULL,
        score INT DEFAULT 0,
        points INT DEFAULT 0,
		status INT DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE(),
    )
END;


-- Create User_Answers Table
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_tiga_user_answers')
BEGIN
    CREATE TABLE learning_tiga_user_answers (
        id INT IDENTITY(1,1) PRIMARY KEY,
        user_quiz_id INT NOT NULL,
        question_id INT NOT NULL,
        option_id INT NULL,
        answered_at DATETIME NOT NULL DEFAULT GETDATE(),
        is_correct INT NULL,
        created_at DATETIME NOT NULL DEFAULT GETDATE(),
        updated_at DATETIME NOT NULL DEFAULT GETDATE(),
    )
END;