<?php
declare(strict_types=1);
/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Tangerine365Logger;

use Tangerine365\lib\Get;

class Lmslogger{

    public $enableTiga;
    public $enableActivitylogs;
    public $enableSystemlogs;

    public function __construct()
    {
        $this->enableActivitylogs = (Get::sett('lmslogger_enable_activitylogs') === 'on') ? true : false;
        $this->enableSystemlogs = (Get::sett('lmslogger_enable_systemlogs') === 'on') ? true : false;
    }

    public function name()
    {
        return Plugin::getName();
    }

}