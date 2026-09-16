IF COL_LENGTH('core_auditlogs', 'tenant_id') IS NULL ALTER TABLE core_auditlogs ADD tenant_id INT NULL;
IF COL_LENGTH('core_auditlogs', 'severity') IS NULL ALTER TABLE core_auditlogs ADD severity VARCHAR(16) NULL CONSTRAINT DF_audit_severity DEFAULT 'info';
IF COL_LENGTH('core_auditlogs', 'event_type') IS NULL ALTER TABLE core_auditlogs ADD event_type VARCHAR(100) NULL;
IF COL_LENGTH('core_auditlogs', 'category') IS NULL ALTER TABLE core_auditlogs ADD category VARCHAR(100) NULL;
IF COL_LENGTH('core_auditlogs', 'metadata') IS NULL ALTER TABLE core_auditlogs ADD metadata VARCHAR(MAX) NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name='idx_audit_type_date' AND object_id=OBJECT_ID('core_auditlogs')) CREATE INDEX idx_audit_type_date ON core_auditlogs (logtype, created_at);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name='idx_audit_tenant_type_date' AND object_id=OBJECT_ID('core_auditlogs')) CREATE INDEX idx_audit_tenant_type_date ON core_auditlogs (tenant_id, logtype, created_at);
