<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Clear wrongly-set core_user.is_ldap flags.
 *
 * Between Aug and Dec 2025 Tangerine365User::createFormaUserFromLogin() left $ldapuser = true when the
 * LDAP bind failed and the ldap_alternate_check (local password) fallback succeeded, so manual
 * users who logged in with their local password were flagged is_ldap = 1.
 *
 * Accounts created from LDAP carry the 'ldap' password placeholder and are kept. Everyone else is
 * unflagged; genuine AD users are re-flagged on their next successful LDAP bind.
 */
final class Version20261007000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reset is_ldap for users with a local password (wrongly flagged by login fallback)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE core_user SET is_ldap = NULL WHERE is_ldap = 1 AND pass <> 'ldap'");
    }

    public function down(Schema $schema): void
    {
    }
}
