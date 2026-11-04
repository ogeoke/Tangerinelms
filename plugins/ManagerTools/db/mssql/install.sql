-- Manager Tools (SQL Server). Every table carries tenant_id (0 = the main site / a single-company installation).

IF NOT EXISTS (SELECT 1 FROM sysobjects WHERE name = 'mgt_manager' AND xtype = 'U')
CREATE TABLE mgt_manager (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    tenant_id INT NOT NULL DEFAULT 0,
    manager_id INT NOT NULL,
    created_by INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL DEFAULT GETDATE(),
    CONSTRAINT mgt_manager_once UNIQUE (tenant_id, manager_id)
);

IF NOT EXISTS (SELECT 1 FROM sysobjects WHERE name = 'mgt_assignment' AND xtype = 'U')
CREATE TABLE mgt_assignment (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    tenant_id INT NOT NULL DEFAULT 0,
    manager_id INT NOT NULL,
    target_idst INT NOT NULL,
    created_by INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL DEFAULT GETDATE(),
    CONSTRAINT mgt_assign_once UNIQUE (tenant_id, manager_id, target_idst)
);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'mgt_assign_manager' AND object_id = OBJECT_ID('mgt_assignment'))
CREATE INDEX mgt_assign_manager ON mgt_assignment (tenant_id, manager_id);

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'mgt_assign_target' AND object_id = OBJECT_ID('mgt_assignment'))
CREATE INDEX mgt_assign_target ON mgt_assignment (tenant_id, target_idst);
