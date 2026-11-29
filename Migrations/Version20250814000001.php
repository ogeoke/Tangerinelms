<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250814000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'LDAP USER INDICATOR KEY';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();

        if ($dbDriver === 'mssql') {
            $this->addSql("ALTER TABLE core_user ADD is_ldap BIT NULL");
        } elseif ($dbDriver === 'mysqli') {
            $this->addSql("ALTER TABLE core_user ADD COLUMN is_ldap TINYINT(1) UNSIGNED NULL");
        }

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
