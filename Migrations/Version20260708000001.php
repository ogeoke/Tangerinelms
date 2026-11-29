<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260708000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add cert_template to aggregate certificate assign table';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            if(!sql_column_exists('learning_aggregated_cert_assign', 'cert_template')) {
                $this->addSql("IF COL_LENGTH('learning_aggregated_cert_assign', 'cert_template') IS NULL ALTER TABLE learning_aggregated_cert_assign ADD cert_template NVARCHAR(MAX) NULL");
            }
        }
        else{
            if(!sql_column_exists('learning_aggregated_cert_assign', 'cert_template')) {
                $this->addSql("ALTER TABLE learning_aggregated_cert_assign ADD COLUMN cert_template  LONGTEXT  NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
