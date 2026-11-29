<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250709000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'alter learning tracking column';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(sql_alterColumnSize('learning_trackingeneral', 'ip', 200));
    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
