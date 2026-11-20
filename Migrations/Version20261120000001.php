<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gives a tenant its own org code where two tenants were created with the same one. TenantHelper::getNextOrgCode()
 * took the highest org chart path as text, so a nested path could hand out a code already in use. Setting up the
 * second tenant's admin then resolved the code to the first tenant's org node and made the admin a member of the
 * first tenant's org groups, and with them of its catalogue.
 *
 * For each shared code the oldest tenant keeps it. Every later tenant gets the next unused code: on its domain config
 * and org node, as the prefix of its users' ids (login builds "/<code>/<username>"), and its users that sit in the
 * first tenant's org groups are moved to their own tenant's groups. Runs again without effect once codes are unique.
 */
final class Version20261120000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Give tenants that share an org code their own code, user id prefix and org groups';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';

        $shared = $this->connection->fetchFirstColumn(
            "SELECT orgCode FROM core_domain_configs WHERE orgCode IS NOT NULL AND orgCode <> '' GROUP BY orgCode HAVING COUNT(*) > 1"
        );
        if (empty($shared)) {
            return;
        }

        $taken = array_flip(array_merge(
            $this->connection->fetchFirstColumn("SELECT orgCode FROM core_domain_configs WHERE orgCode IS NOT NULL"),
            $this->connection->fetchFirstColumn("SELECT code FROM core_org_chart_tree WHERE code IS NOT NULL")
        ));
        $next = 1;
        foreach (array_keys($taken) as $code) {
            if (preg_match('/^TAN(\d+)$/', (string) $code, $m)) {
                $next = max($next, (int) $m[1] + 1);
            }
        }

        foreach ($shared as $code) {
            $orgIds = array_map('intval', $this->connection->fetchFirstColumn(
                'SELECT orgId FROM core_domain_configs WHERE orgCode = ? ORDER BY orgId', [$code]
            ));
            $keeper = array_shift($orgIds);
            $keeperGroups = $this->orgGroups($keeper);

            foreach ($orgIds as $orgId) {
                do {
                    $newCode = 'TAN' . str_pad((string) $next++, 6, '0', STR_PAD_LEFT);
                } while (isset($taken[$newCode]));
                $taken[$newCode] = true;

                $this->addSql("UPDATE core_domain_configs SET orgCode = '$newCode' WHERE orgId = $orgId");
                $this->addSql("UPDATE core_org_chart_tree SET code = '$newCode' WHERE idOrg = $orgId");

                // "/OLD/username" -> "/NEW/username" for the tenant's active, pending and deleted users
                $from = strlen('/' . $code . '/') + 1;
                $renamed = $mssql
                    ? "'/$newCode/' + SUBSTRING(userid, $from, 4000)"
                    : "CONCAT('/$newCode/', SUBSTRING(userid, $from))";
                foreach (['core_user', 'core_user_temp', 'core_deleted_user'] as $table) {
                    $this->addSql("UPDATE $table SET userid = $renamed WHERE tenant_id = $orgId AND userid LIKE '/$code/%'");
                }

                // members of the first tenant's org groups that belong to this tenant: into their own groups, then out
                $ownGroups = $this->orgGroups($orgId);
                $tenantUsers = "SELECT idst FROM core_user WHERE tenant_id = $orgId";
                foreach ($keeperGroups as $i => $keeperGroup) {
                    $ownGroup = $ownGroups[$i] ?? 0;
                    if ($ownGroup > 0) {
                        $this->addSql("INSERT INTO core_group_members (idst, idstMember, filter)
                            SELECT $ownGroup, m.idstMember, '' FROM core_group_members m
                            WHERE m.idst = $keeperGroup AND m.idstMember IN ($tenantUsers)
                              AND NOT EXISTS (SELECT 1 FROM core_group_members o WHERE o.idst = $ownGroup AND o.idstMember = m.idstMember)");
                    }
                    $this->addSql("DELETE FROM core_group_members WHERE idst = $keeperGroup AND idstMember IN ($tenantUsers)");
                }
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The shared org codes are not restored.');
    }

    /** The org node's two groups, /oc_<id> and /ocd_<id>, in that order (0 when missing). */
    private function orgGroups(int $orgId): array
    {
        $row = $this->connection->fetchAssociative('SELECT idst_oc, idst_ocd FROM core_org_chart_tree WHERE idOrg = ?', [$orgId]) ?: [];

        return [(int) ($row['idst_oc'] ?? 0), (int) ($row['idst_ocd'] ?? 0)];
    }
}
