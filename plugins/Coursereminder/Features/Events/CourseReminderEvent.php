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

if (!class_exists('CourseReminderEvent')) {
class CourseReminderEvent
    {
        private static $instance;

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

        // public function createLog($eventData){
        //     $pg = new \PluginManager('Failmailslogger');
        //     if (!$pg::is_plugin_active("Failmailslogger")) {
        //         return;
        //     }

        //     $controller = $pg::get_feature('alms', 'mailslogger');
        //     $controller->createLog($eventData);
        // }
    }
}