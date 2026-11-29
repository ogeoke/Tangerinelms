<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260227000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add enable_recommendation to enable or disable for recommendation';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql("IF COL_LENGTH('learning_course', 'enable_recommendation') IS NULL ALTER TABLE learning_course ADD enable_recommendation BIT NOT NULL DEFAULT 1");
        } else {
            $this->addSql("ALTER TABLE learning_course ADD COLUMN enable_recommendation TINYINT(1) NOT NULL DEFAULT 1");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
