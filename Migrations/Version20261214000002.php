<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * LDAP users were stored with the plain word 'ldap' as password. Replace it with the unusable value the app now stores
 * (see Tangerine365ACLManager::noLocalPassword()). No password signs in with either value.
 */
final class Version20261214000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Replace the plain 'ldap' password placeholder of LDAP users with an unusable value";
    }

    public function up(Schema $schema): void
    {
        $unusable = '!' . password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);
        foreach (['core_user', 'core_deleted_user'] as $table) { // deleted users get their stored password back when restored
            $this->addSql("UPDATE $table SET pass = ? WHERE pass = 'ldap'", [$unusable]);
        }
    }

    public function down(Schema $schema): void
    {
    }
}
