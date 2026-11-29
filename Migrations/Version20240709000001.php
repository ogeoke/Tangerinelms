<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240709000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_HOME_WELCOME_MESSAGE', 'standard', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_HOME_WELCOME_MESSAGE'), 'english', 'Welcome Page', GETDATE(), GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_HOME_WELCOME_MESSAGE', 'middlearea', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_HOME_WELCOME_MESSAGE'), 'english', 'Welcome', GETDATE(), GETDATE(), GETDATE());");

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
