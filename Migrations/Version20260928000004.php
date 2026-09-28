<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create tenant-specific badge records for existing tenants.
 */
final class Version20260928000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create default badge records for existing tenants';
    }

    public function up(Schema $schema): void
    {
        if (!isCloudInstance()) {
            return;
        }

        $this->addSql("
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
            ORDER BY d.orgId ASC, b.id ASC
        ");
    }

    public function down(Schema $schema): void
    {
        // Do not remove tenant badges automatically.
    }
}