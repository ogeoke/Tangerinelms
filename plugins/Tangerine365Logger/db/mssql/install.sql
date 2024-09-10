IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_auditlogs')
BEGIN
    CREATE TABLE core_auditlogs (
      id INT IDENTITY(1,1) PRIMARY KEY,
      userid VARCHAR(255),
      ip VARCHAR(50) NULL,
      osplatform VARCHAR(255) NULL,
      browser VARCHAR(255) NULL,
      action VARCHAR(255) NULL,
      detail VARCHAR(MAX) NULL,
      url VARCHAR(255) NULL,
      originatingfile VARCHAR(255) NULL,
      debuginfo VARCHAR(MAX) NULL,
      logtype INT CHECK (logtype IN (1, 2)) DEFAULT 1,
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
    )
END;