<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250802000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'multi-tenancy update';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE learning_report_filter ADD tenant_id INT NULL");
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE learning_report_filter ADD COLUMN tenant_id INT UNSIGNED NULL");
        }
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
