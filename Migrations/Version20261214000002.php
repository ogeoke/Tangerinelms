<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * LDAP users were stored with the plain word 'ldap' as password. Replace it with the unusable hash the app now stores
 * (Tangerine365ACLManager::LDAP_NO_LOCAL_PASSWORD). No password signs in with either value.
 */
final class Version20261214000002 extends AbstractMigration
{
    private const HASH = '$2y$10$f1GYmaj6KV622xVtyAYF2ewvz/VrGLnK7SMMJukx7XCA3608IQlv6';

    public function getDescription(): string
    {
        return "Replace the plain 'ldap' password placeholder of LDAP users with an unusable hash";
    }

    public function up(Schema $schema): void
    {
        foreach (['core_user', 'core_deleted_user'] as $table) { // deleted users get their stored password back when restored
            $this->addSql("UPDATE $table SET pass = '" . self::HASH . "' WHERE pass = 'ldap'");
        }
    }

    public function down(Schema $schema): void
    {
    }
}
