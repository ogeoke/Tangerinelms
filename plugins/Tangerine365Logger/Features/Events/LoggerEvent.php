<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

if (!class_exists('LoggerEvent')) {
class LoggerEvent
    {
        private static $instance;
        private $logging = false;

        private function __construct() {}

        public static function getInstance()
        {
            if (!isset(self::$instance)) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        public function run($methodName, $arguments = []) {
            // Check if the method exists
            if (method_exists($this, $methodName)) {
                // Call the method dynamically with optional arguments
                return call_user_func_array([$this, $methodName], $arguments);
            }
        }

        public function createLog($eventData){
            $pg = new \PluginManager('Lmslogger');
            if (!$pg::is_plugin_active("Tangerine365Logger")) {
                return;
            }

            // a failed audit insert fires core.logger.systemlog again; don't recurse into ourselves
            if ($this->logging) {
                return;
            }
            $this->logging = true;
            try {
                // outside a web request (scheduler, cron, CLI) the logger's controller is not there: get_feature gives false
                $controller = $pg::get_feature('alms', 'lmslogger');
                if (!is_object($controller) || !method_exists($controller, 'createLog')) {
                    error_log('[audit log] ' . ($eventData['action'] ?? 'event') . ': ' . strip_tags((string) ($eventData['details'] ?? '')));

                    return;
                }
                $controller->createLog($eventData);
            } catch (\Throwable $e) {
                // writing the audit log must never break what is being logged
                error_log('[audit log] could not record ' . ($eventData['action'] ?? 'event') . ': ' . $e->getMessage());
            } finally {
                $this->logging = false;
            }
        }
    }
}