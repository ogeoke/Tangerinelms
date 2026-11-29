<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261028000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove 1Gov platform accounts (no tenant, plain /username) from tenant org chart node groups they were added to by the SSO sync';
    }

    public function up(Schema $schema): void
    {
        if (!isCloudInstance()) {
            return;
        }

        // Platform accounts: imported from 1Gov, no tenant, and no org code in the userid ("/name", not "/TAN000002/name").
        // Their tenant node groups are /oc_<orgId> and /ocd_<orgId> for every tenant in core_domain_configs;
        // the root groups (/oc_0, /ocd_0) are kept.
        $this->addSql("
            DELETE FROM core_group_members
            WHERE idstMember IN (
                SELECT idst FROM core_user
                WHERE tenant_id IS NULL
                  AND onegov_id IS NOT NULL AND onegov_id <> ''
                  AND userid NOT LIKE '/%/%'
            )
            AND idst IN (
                SELECT g.idst FROM core_group g
                JOIN core_domain_configs d
                  ON g.groupid IN (CONCAT('/oc_', d.orgId), CONCAT('/ocd_', d.orgId))
                WHERE d.orgId IS NOT NULL AND d.orgId <> 0
            )
        ");
    }

    public function down(Schema $schema): void
    {
        // The removed memberships are not restored: the sync no longer creates them.
    }
}
