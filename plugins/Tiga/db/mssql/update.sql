-- One statement per IF (no BEGIN/END): the importer splits on ";\n".
IF COL_LENGTH('dbo.learning_tiga_poll', 'tenant_id') IS NULL
    ALTER TABLE dbo.learning_tiga_poll ADD tenant_id INT NULL;

IF COL_LENGTH('dbo.learning_tiga_quiz', 'tenant_id') IS NULL
    ALTER TABLE dbo.learning_tiga_quiz ADD tenant_id INT NULL;

IF COL_LENGTH('dbo.learning_tiga_badges', 'tenant_id') IS NULL
    ALTER TABLE dbo.learning_tiga_badges ADD tenant_id INT NULL;

-- Idempotent via NOT EXISTS; runs as its own batch so tenant_id already exists.
INSERT INTO learning_tiga_badges
    (title, description, type, threshold, default_filename, filename, tenant_id)
SELECT
    b.title,
    b.description,
    b.type,
    b.threshold,
    b.default_filename,
    NULL,
    d.orgId
FROM learning_tiga_badges b
CROSS JOIN (
    SELECT DISTINCT orgId
    FROM core_domain_configs
    WHERE orgId IS NOT NULL
      AND orgId <> 0
) d
WHERE b.tenant_id IS NULL
  AND NOT EXISTS (
      SELECT 1
      FROM learning_tiga_badges existing
      WHERE existing.tenant_id = d.orgId
        AND existing.type = b.type
        AND existing.threshold = b.threshold
  )
ORDER BY d.orgId ASC, b.id ASC;
