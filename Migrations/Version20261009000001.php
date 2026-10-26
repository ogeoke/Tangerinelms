<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * CV import: keep certifications that are not in the admin's list as free text.
 */
final class Version20261009000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add other_certifications to core_user_profiledetail for the CV import'; 
    }

    public function up(Schema $schema): void
    {
        // nothing to do if the profile table is missing or the column already exists
        if (sql_column_exists('core_user_profiledetail', 'other_certifications')) {
            return;
        }

        if (isMssql()) {
            $this->addSql('ALTER TABLE core_user_profiledetail ADD other_certifications NVARCHAR(500) NULL');
        } else {
            $this->addSql('ALTER TABLE core_user_profiledetail ADD COLUMN other_certifications TEXT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        if (!sql_column_exists('core_user_profiledetail', 'other_certifications')) {
            return;
        }

        $this->addSql('ALTER TABLE core_user_profiledetail DROP COLUMN other_certifications');
       
    }
}
