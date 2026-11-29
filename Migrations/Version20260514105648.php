<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260514105648 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'migration to separate menu for tenants';
    }

    public function up(Schema $schema): void
    {
        $dbTables = [
            'learning_menucustom',
            'learning_menucustom_main',
            'learning_menucustom_under'
        ];

        foreach ($dbTables as $table) {
            if(isMssql()){
                $this->addSql("IF COL_LENGTH('$table', 'tenant_id') IS NULL ALTER TABLE $table ADD tenant_id INT NULL");
            }else{
                $this->addSql("ALTER TABLE $table ADD COLUMN tenant_id INT NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
