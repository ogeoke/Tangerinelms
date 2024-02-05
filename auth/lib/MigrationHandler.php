<?php
namespace Auth\Library;
use FormaLms\lib\Database\FormaMigrator;

require_once _base_ . '/lib/Database/FormaMigrator.php';

class MigrationHandler {
    private $migrator;
    private $messages = [];

    public function __construct() {
        $this->migrator = FormaMigrator::getInstance();
    }

    public function migrate($debug = false) {
        try {
            $responseMigration = $this->migrator->executeCommand('migrate', ['debug' => $debug]);

            if (!$responseMigration['success']) {
                $this->messages[] = $responseMigration['message'];
            } else {
                $this->messages[] = "Migrations completed successfully";
            }

            return [
                'success' => $responseMigration['success'],
                'messages' => $this->messages,
            ];

        } catch (\PDOException $e) {
            $this->messages[] = $e->getMessage();
            return [
                'success' => false,
                'messages' => $this->messages,
                'type' => 'database migration',
            ];
        }
    }
}
