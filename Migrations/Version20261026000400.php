<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The notifications of the AI plugins (allowance used, top-up of tokens, platform alert) as events of the Event Manager (Admin > Settings > Event manager), each with its mail template and its name in
 * the Language management. Nothing is changed when an event is already there.
 */
final class Version20261026000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the AI notifications to the Event Manager';
    }

    private function events(): array
    {
        require_once dirname(__DIR__) . '/lib/lib.plugineventnotifier.php';
        require_once dirname(__DIR__) . '/plugins/KnowledgeAssistant/src/Core/Support/AiEvents.php';

        return \Plugin\KnowledgeAssistant\Core\Support\AiEvents::all();
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        foreach ($this->events() as $def) {
            foreach (\PluginEventNotifier::registrationSql($def, $mssql) as $sql) {
                $this->addSql($sql);
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach ($this->events() as $def) {
            $class = str_replace("'", "''", $def['class']);
            $this->addSql("DELETE FROM core_event_consumer_class WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '$class')");
            $this->addSql("DELETE FROM core_event_manager WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '$class')");
            $this->addSql("DELETE FROM core_event_class WHERE class = '$class'");
            $this->addSql("DELETE FROM core_mail_templates WHERE emailCode = '" . str_replace("'", "''", $def['code']) . "'");
            $this->addSql("DELETE FROM core_lang_translation WHERE id_text IN (SELECT id_text FROM core_lang_text WHERE text_key = '_EVENT_CLASS_" . $class . "' AND text_module = 'event_manager')");
            $this->addSql("DELETE FROM core_lang_text WHERE text_key = '_EVENT_CLASS_" . $class . "' AND text_module = 'event_manager'");
        }
    }
}
