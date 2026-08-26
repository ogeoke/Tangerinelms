<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Adds grouped FAQ children to existing Knowledge Repository installations. */
final class Version20260826120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add normalized Knowledge Repository FAQ items and migrate legacy FAQ questions';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() === 'mysqli') {
            $this->addSql("
                CREATE TABLE IF NOT EXISTS knowledge_faq_items (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    content_id INT NOT NULL,
                    question TEXT NOT NULL,
                    answer LONGTEXT NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT NULL,
                    KEY kr_faq_content_id (content_id),
                    KEY kr_faq_sort_order (content_id, sort_order)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $this->addSql("
                INSERT INTO knowledge_faq_items (content_id, question, answer, sort_order, created_at, updated_at)
                SELECT kc.id, kc.question, COALESCE(kc.answer, ''), 1, COALESCE(kc.created_at, CURRENT_TIMESTAMP), kc.updated_at
                FROM knowledge_contents kc
                WHERE kc.content_type = 'faq' AND kc.question IS NOT NULL AND TRIM(kc.question) <> ''
                  AND NOT EXISTS (SELECT 1 FROM knowledge_faq_items kfi WHERE kfi.content_id = kc.id)
            ");

            $this->addSql('ALTER TABLE knowledge_contents ADD COLUMN description TEXT NULL AFTER title');
        } else {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_faq_items' AND xtype='U')
                CREATE TABLE knowledge_faq_items (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    content_id INT NOT NULL,
                    question NVARCHAR(MAX) NOT NULL,
                    answer NVARCHAR(MAX) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT GETDATE(),
                    updated_at DATETIME NULL
                )
            ");
            $this->addSql("IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name='kr_faq_content_id' AND object_id=OBJECT_ID('knowledge_faq_items')) CREATE INDEX kr_faq_content_id ON knowledge_faq_items (content_id)");
            $this->addSql("IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name='kr_faq_sort_order' AND object_id=OBJECT_ID('knowledge_faq_items')) CREATE INDEX kr_faq_sort_order ON knowledge_faq_items (content_id, sort_order)");
            $this->addSql("
                INSERT INTO knowledge_faq_items (content_id, question, answer, sort_order, created_at, updated_at)
                SELECT kc.id, kc.question, COALESCE(kc.answer, ''), 1, COALESCE(kc.created_at, GETDATE()), kc.updated_at
                FROM knowledge_contents kc
                WHERE kc.content_type = 'faq' AND kc.question IS NOT NULL AND LTRIM(RTRIM(kc.question)) <> ''
                  AND NOT EXISTS (SELECT 1 FROM knowledge_faq_items kfi WHERE kfi.content_id = kc.id)
            ");
            $this->addSql("IF COL_LENGTH('knowledge_contents', 'description') IS NULL ALTER TABLE knowledge_contents ADD description NVARCHAR(MAX) NULL");
        }
    }

    public function down(Schema $schema): void
    {
        if (getDatabaseDriver() === 'mysqli') {
            $this->addSql('DROP TABLE IF EXISTS knowledge_faq_items');
            $this->addSql('ALTER TABLE knowledge_contents DROP COLUMN description');
        } else {
            $this->addSql("IF EXISTS (SELECT * FROM sysobjects WHERE name='knowledge_faq_items' AND xtype='U') DROP TABLE knowledge_faq_items");
            $this->addSql("IF COL_LENGTH('knowledge_contents', 'description') IS NOT NULL ALTER TABLE knowledge_contents DROP COLUMN description");
        }
    }
}
