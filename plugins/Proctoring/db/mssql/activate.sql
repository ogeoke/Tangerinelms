-- Activate

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'proctoring_violations')
BEGIN
    CREATE TABLE proctoring_violations (
        id INT IDENTITY(1,1) PRIMARY KEY,
        testtrack_id INT NOT NULL,
        violation_type VARCHAR(50) CHECK (violation_type IN ('NOISE_DETECTED', 'NO_FACE_DETECTED', 'EXITED_FULL_SCREEN', 'TAB_SWITCHED', 'MULTIPLE_FACES', 'MULTIPLE_MONITORS')),
        violation_time DATETIME2 NOT NULL,
        description NVARCHAR(MAX),
        created_at DATETIME2 DEFAULT GETDATE(),
        updated_at DATETIME2 DEFAULT GETDATE()
    )
END;