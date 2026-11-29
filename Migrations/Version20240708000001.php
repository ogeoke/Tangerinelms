<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240708000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info) VALUES('client_id', '', 'string', 255, '0', 1, (SELECT MAX(sequence)+1 FROM core_setting WHERE regroup=1), 1, 0, '')");

        $this->addSql("INSERT INTO core_lang_text (text_key, text_module, text_attributes, plugin_id, created_at, updated_at) VALUES ('_CLIENT_ID', 'configuration', '', 0, GETDATE(), GETDATE());");

        $this->addSql("INSERT INTO core_lang_translation (id_text, lang_code, translation_text, save_date, created_at, updated_at) VALUES ((select max(id_text) FROM core_lang_text where text_key= '_CLIENT_ID'), 'english', 'Client ID', GETDATE(), GETDATE(), GETDATE());");

    }


    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
