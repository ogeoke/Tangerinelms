<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Video learning object: an uploaded video file or a YouTube / Vimeo / direct video link. Each video sets how it is
 * completed (completion_mode): watched to the end, watched to completion_percent, or opened.
 * Every statement is guarded, so it can run again.
 */
final class Version20261113000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Video learning object: learning_video table, lo_types row and menu label';
    }

    public function up(Schema $schema): void
    {
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_video' AND xtype = 'U')
                CREATE TABLE learning_video (
                    idVideo INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    author INT NOT NULL DEFAULT 0,
                    title NVARCHAR(255) NOT NULL DEFAULT '',
                    description NVARCHAR(MAX) NULL,
                    source_type NVARCHAR(10) NOT NULL DEFAULT 'file',
                    path NVARCHAR(1024) NOT NULL DEFAULT '',
                    completion_mode NVARCHAR(10) NOT NULL DEFAULT 'end',
                    completion_percent INT NOT NULL DEFAULT 90,
                    created_at DATETIME NULL DEFAULT GETDATE(),
                    updated_at DATETIME NULL DEFAULT GETDATE()
                )
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT 1 FROM learning_lo_types WHERE objectType = 'video')
                INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack)
                VALUES ('video', 'Learning_Video', 'learning.video.php', 'Track_Video', 'track.video.php')
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_LONAME_video' AND text_module = 'storage')
                INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at)
                VALUES ('_LONAME_video', 'storage', '', 0, GETDATE(), GETDATE())
            ");
            $this->addSql("
                IF NOT EXISTS (SELECT 1 FROM core_lang_translation tr JOIN core_lang_text t ON t.id_text = tr.id_text
                               WHERE t.text_key = '_LONAME_video' AND t.text_module = 'storage' AND tr.lang_code = 'english')
                INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at)
                SELECT id_text, 'english', 'Video', GETDATE(), GETDATE(), GETDATE() FROM core_lang_text
                WHERE text_key = '_LONAME_video' AND text_module = 'storage'
            ");

            return;
        }

        $this->addSql("
            CREATE TABLE IF NOT EXISTS learning_video (
                idVideo INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                author INT NOT NULL DEFAULT 0,
                title VARCHAR(255) NOT NULL DEFAULT '',
                description LONGTEXT NULL,
                source_type VARCHAR(10) NOT NULL DEFAULT 'file',
                path VARCHAR(1024) NOT NULL DEFAULT '',
                completion_mode VARCHAR(10) NOT NULL DEFAULT 'end',
                completion_percent INT NOT NULL DEFAULT 90,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->addSql("
            INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack)
            SELECT 'video', 'Learning_Video', 'learning.video.php', 'Track_Video', 'track.video.php' FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM learning_lo_types WHERE objectType = 'video')
        ");
        $this->addSql("
            INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id)
            SELECT '_LONAME_video', 'storage', '', 0 FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM core_lang_text WHERE text_key = '_LONAME_video' AND text_module = 'storage')
        ");
        $this->addSql("
            INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
            SELECT t.id_text, 'english', 'Video', NOW() FROM core_lang_text t
            WHERE t.text_key = '_LONAME_video' AND t.text_module = 'storage'
              AND NOT EXISTS (SELECT 1 FROM core_lang_translation tr WHERE tr.id_text = t.id_text AND tr.lang_code = 'english')
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM learning_lo_types WHERE objectType = 'video'");
        if (getDatabaseDriver() != 'mysqli') {
            $this->addSql("IF EXISTS (SELECT * FROM sysobjects WHERE name = 'learning_video' AND xtype = 'U') DROP TABLE learning_video");

            return;
        }
        $this->addSql('DROP TABLE IF EXISTS learning_video');
    }
}
