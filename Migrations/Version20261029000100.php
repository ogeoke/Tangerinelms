<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Knowledge Assistant: the three numbers of "Search by meaning" (lowest match kept, match that counts as certain, most passages compared) were read as 0 and then
 * raised to their minimum when the box was empty, so the defaults (25, 60, 20000) never applied; a settings page saved in that state also stored 0, 0 and 50.
 * This empties those three numbers where the stored values are exactly that leftover (a "certain" match of 0 is impossible: the least is 10), so the defaults apply.
 * Values an administrator really chose are left alone. Nothing is done where the settings do not exist.
 */
final class Version20261029000100 extends AbstractMigration
{
    private const NAMES = ['knowledgeassistant_semantic_floor', 'knowledgeassistant_semantic_ceiling', 'knowledgeassistant_semantic_max_chunks'];

    public function getDescription(): string
    {
        return 'Knowledge Assistant: reset the leftover 0 / 0 / 50 of Search by meaning so the defaults apply';
    }

    public function up(Schema $schema): void
    {
        $ceiling = $this->connection->fetchOne("SELECT param_value FROM core_setting WHERE param_name = 'knowledgeassistant_semantic_ceiling'");
        if ($ceiling === false || trim((string) $ceiling) !== '0') {
            return;
        }
        $this->addSql("UPDATE core_setting SET param_value = '' WHERE param_name IN ('" . implode("', '", self::NAMES) . "')");
    }

    public function down(Schema $schema): void
    {
        // nothing to restore: an empty number means "the default"
    }
}
