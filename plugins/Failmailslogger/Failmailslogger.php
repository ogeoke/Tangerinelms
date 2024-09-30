<?php
declare(strict_types=1);
/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Failmailslogger;

use FormaLms\lib\Get;

class Failmailslogger{

    public $enableLogger;

    public function __construct()
    {
        $this->enableLogger = (Get::sett('failmailslogger_enable_logger') === 'on') ? true : false;
    }

    public function name()
    {
        return Plugin::getName();
    }

}