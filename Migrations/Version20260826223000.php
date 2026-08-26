<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260826223000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add an optional description to Knowledge Repository content blocks';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() === 'mysqli') {
            $this->addSql('ALTER TABLE knowledge_contents ADD COLUMN description TEXT NULL AFTER title');
        } else {
            $this->addSql("IF COL_LENGTH('knowledge_contents', 'description') IS NULL ALTER TABLE knowledge_contents ADD description NVARCHAR(MAX) NULL");
        }
    }

    public function down(Schema $schema): void
    {
        if (getDatabaseDriver() === 'mysqli') {
            $this->addSql('ALTER TABLE knowledge_contents DROP COLUMN description');
        } else {
            $this->addSql("IF COL_LENGTH('knowledge_contents', 'description') IS NOT NULL ALTER TABLE knowledge_contents DROP COLUMN description");
        }
    }
}
