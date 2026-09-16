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
      updated_at DATETIME DEFAULT GETDATE(),
      tenant_id INT NULL,
      severity VARCHAR(16) NULL DEFAULT 'info',
      event_type VARCHAR(100) NULL,
      category VARCHAR(100) NULL,
      metadata VARCHAR(MAX) NULL
    )
    CREATE INDEX idx_audit_type_date ON core_auditlogs (logtype, created_at)
    CREATE INDEX idx_audit_tenant_type_date ON core_auditlogs (tenant_id, logtype, created_at)
END;
