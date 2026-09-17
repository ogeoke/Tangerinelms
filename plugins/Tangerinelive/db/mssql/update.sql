IF COL_LENGTH('learning_tangerinelive_meeting', 'tenant_id') IS NULL ALTER TABLE learning_tangerinelive_meeting ADD tenant_id INT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name='idx_tangerinelive_meeting_tenant' AND object_id=OBJECT_ID('learning_tangerinelive_meeting')) CREATE INDEX idx_tangerinelive_meeting_tenant ON learning_tangerinelive_meeting (tenant_id);
