<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Knowledge Assistant: the privacy notice the customer writes in the settings and learners read next to the course help (knowledgeassistant_privacy_text).
 * The row is added next to the one of the privacy link; nothing is done where the plugin was never installed or the row is already there.
 */
final class Version20261029000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Knowledge Assistant: setting knowledgeassistant_privacy_text (privacy notice for learners)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info, tenant_id)
            SELECT 'knowledgeassistant_privacy_text', '', 'string', 4000, pack, regroup, 362, param_load, hide_in_modify, extra_info, tenant_id
            FROM core_setting
            WHERE param_name = 'knowledgeassistant_privacy_url'
              AND NOT EXISTS (SELECT 1 FROM (SELECT param_name FROM core_setting WHERE param_name = 'knowledgeassistant_privacy_text') existing)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_setting WHERE param_name = 'knowledgeassistant_privacy_text'");
    }
}