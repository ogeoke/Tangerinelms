IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_failed_emails')
BEGIN
    CREATE TABLE  core_failed_emails(
        id INT IDENTITY(1,1) PRIMARY KEY,
        mail_data NVARCHAR(MAX) NOT NULL,
        failure_reason NVARCHAR(MAX) NULL,
        sent_status INT DEFAULT 0,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
END;
