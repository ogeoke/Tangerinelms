<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251119130843 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add cert_template to certificate assign table';
    }

    public function up(Schema $schema): void
    {
        if(isMssql()){
            $this->addSql("ALTER TABLE learning_certificate_assign ADD cert_template NVARCHAR(MAX) NULL");
        }
        else{
            $this->addSql("ALTER TABLE learning_certificate_assign ADD COLUMN cert_template LONGTEXT NULL");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
