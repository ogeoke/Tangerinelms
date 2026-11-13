<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * PDF learning object: an uploaded PDF shown with PDF.js. Each PDF sets how it is completed (completion_mode):
 * opened, every page viewed, or completion_percent of its pages viewed; allow_download shows a download button.
 * learning_pdf_track keeps each learner's viewed pages ('0'/'1' per page) across visits.
 * Every statement is guarded, so it can run again.
 */
final class Version20261113000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'PDF learning object: learning_pdf and learning_pdf_track tables, lo_types row and menu label';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_pdf' AND xtype = 'U')
                CREATE TABLE learning_pdf (
                    idPdf INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    author INT NOT NULL DEFAULT 0,
                    title NVARCHAR(255) NOT NULL DEFAULT '',
                    description NVARCHAR(MAX) NULL,
                    path NVARCHAR(255) NOT NULL DEFAULT '',
                    completion_mode NVARCHAR(10) NOT NULL DEFAULT 'all',
                    completion_percent INT NOT NULL DEFAULT 90,
                    allow_download SMALLINT NOT NULL DEFAULT 0,
                    created_at DATETIME NULL DEFAULT GETDATE(),
                    updated_at DATETIME NULL DEFAULT GETDATE()
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_pdf_track' AND xtype = 'U')
                CREATE TABLE learning_pdf_track (
                    id_reference INT NOT NULL,
                    id_user INT NOT NULL,
                    id_resource INT NOT NULL,
                    pages NVARCHAR(MAX) NOT NULL DEFAULT '',
                    page_count INT NOT NULL DEFAULT 0,
                    last_page INT NOT NULL DEFAULT 1,
                    updated_at DATETIME NULL DEFAULT GETDATE(),
                    CONSTRAINT PK_learning_pdf_track PRIMARY KEY (id_reference, id_user)
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'IX_learning_pdf_track_resource')
                CREATE INDEX IX_learning_pdf_track_resource ON learning_pdf_track (id_resource)
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT 1 FROM learning_lo_types WHERE objectType = 'pdf')
                INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack)
                VALUES ('pdf', 'Learning_Pdf', 'learning.pdf.php', 'Track_Pdf', 'track.pdf.php')
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_LONAME_pdf' AND text_module = 'storage')
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                VALUES ('_LONAME_pdf', 'storage', '', 0, GETDATE(), GETDATE())
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT 1 FROM core_lang_translation tr JOIN core_lang_text t ON t.id_text = tr.id_text
                               WHERE t.text_key = '_LONAME_pdf' AND t.text_module = 'storage' AND tr.lang_code = 'english')
                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT id_text, 'english', 'PDF', GETDATE(), GETDATE(), GETDATE() FROM core_lang_text
                WHERE text_key = '_LONAME_pdf' AND text_module = 'storage'
            ");

            return;
        }

        $this->addSql("
            CREATE TABLE IF NOT EXISTS learning_pdf (
                idPdf INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                author INT NOT NULL DEFAULT 0,
                title VARCHAR(255) NOT NULL DEFAULT '',
                description LONGTEXT NULL,
                path VARCHAR(255) NOT NULL DEFAULT '',
                completion_mode VARCHAR(10) NOT NULL DEFAULT 'all',
                completion_percent INT NOT NULL DEFAULT 90,
                allow_download SMALLINT NOT NULL DEFAULT 0,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->addSql("
            CREATE TABLE IF NOT EXISTS learning_pdf_track (
                id_reference INT NOT NULL,
                id_user INT NOT NULL,
                id_resource INT NOT NULL,
                pages LONGTEXT NOT NULL,
                page_count INT NOT NULL DEFAULT 0,
                last_page INT NOT NULL DEFAULT 1,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id_reference, id_user),
                KEY ix_pdf_track_resource (id_resource)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->addSql("
            INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack)
            SELECT 'pdf', 'Learning_Pdf', 'learning.pdf.php', 'Track_Pdf', 'track.pdf.php' FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM learning_lo_types WHERE objectType = 'pdf')
        ");
        $this->addSql("
            INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id)
            SELECT '_LONAME_pdf', 'storage', '', 0 FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_LONAME_pdf' AND text_module = 'storage')
        ");
        $this->addSql("
            INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
            SELECT t.id_text, 'english', 'PDF', NOW() FROM core_lang_text t
            WHERE t.text_key = '_LONAME_pdf' AND t.text_module = 'storage'
              AND NOT EXISTS (SELECT 1 FROM core_lang_translation tr WHERE tr.id_text = t.id_text AND tr.lang_code = 'english')
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM learning_lo_types WHERE objectType = 'pdf'");
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("IF EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_pdf_track' AND xtype = 'U') DROP TABLE learning_pdf_track");
            $this->addSql("IF EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_pdf' AND xtype = 'U') DROP TABLE learning_pdf");

            return;
        }
        $this->addSql('DROP TABLE IF EXISTS learning_pdf_track');
        $this->addSql('DROP TABLE IF EXISTS learning_pdf');
    }
}
