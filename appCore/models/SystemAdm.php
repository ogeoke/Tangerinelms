<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * The system model class.
 *
 * This class can be used in order to retrive and manipulate all kind of
 * information about the system
 *
 * @since 4.0
 */

class SystemAdm extends Model
{

    public function __construct($lang) {
        if(!in_array($lang, array_keys($this->wholeLangs))) {
            $lang = 'en';
        }
      //  require_once(_lib_ . '/System/lang/' . $this->wholeLangs[$lang] . '.php');
    }

    private array $systemChecks = [
        BOOT_CONFIG => _CONFIG_OK,
        BOOT_PLATFORM => _DATABASE_OK,
        BOOT_PHP => _PHPVERSION_OK,

    ];


    private array $descriptions = [
        'title' => _STATUSCHECK_TITLE,
        'description' => _STATUSCHECK_DESCRIPTION,

    ];

    private array $wholeLangs = [
        'it' => 'italian',
        'en' => 'english',

    ];

    public function getChecks() {
        return $this->systemChecks;
    }

    public function getDescriptions() {
        return $this->descriptions;
    }

    /**
     * Presentation details per check for the status page. Static strings only: this page must
     * render when the database (and therefore DB-backed settings/translations) is unavailable.
     */
    public function getCheckDetails(): array
    {
        $php = $this->getPhpRequirement();

        return [
            BOOT_CONFIG => [
                'title' => 'Configuration file',
                'subtitle' => 'Application configuration',
                'icon' => 'file-text',
                'ok_label' => 'Found',
                'error_label' => 'Missing',
                'error_message' => 'The configuration file is missing or invalid.',
            ],
            BOOT_PLATFORM => [
                'title' => 'Database connection',
                'subtitle' => 'Connection to the application database',
                'icon' => 'database',
                'ok_label' => 'Connected',
                'error_label' => 'Error',
                'error_message' => 'Unable to connect to the application database.',
            ],
            BOOT_PHP => [
                'title' => 'PHP version',
                'subtitle' => 'Required PHP version for this application',
                'icon' => 'code-xml',
                'ok_label' => 'Compatible',
                'error_label' => 'Incompatible',
                // The running version is only disclosed when it is the problem.
                'error_message' => 'Current PHP ' . PHP_VERSION . ' is not supported.',
            ],
        ];
    }

    private function getPhpRequirement(): ?array
    {
        try {
            $version = \Util::config('version');

            return isset($version['php_min_version'], $version['php_max_version'])
                ? ['min' => $version['php_min_version'], 'max' => $version['php_max_version']]
                : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function decodeErrorStatus(string $status) : array{
        return explode("_", base64_decode($status));
    }

}