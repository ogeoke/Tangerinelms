IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_email_logs')
BEGIN
    CREATE TABLE core_email_logs (
        id INT IDENTITY(1,1) PRIMARY KEY,
        recipient NVARCHAR(255) NOT NULL,
        sender NVARCHAR(255) NULL,
        subject NVARCHAR(255) NOT NULL,
        body NVARCHAR(MAX) NOT NULL,
        extra NVARCHAR(MAX) NULL,
        sent_at DATETIME DEFAULT GETDATE(),
        status NVARCHAR(50) NOT NULL CHECK (status IN ('success', 'failed')),
        error_message NVARCHAR(MAX) NULL,
        created_at DATETIME DEFAULT GETDATE(),
        updated_at DATETIME DEFAULT GETDATE()
    )
END;