<?php
declare(strict_types=1);
/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Coursereminder;

use Tangerine365\lib\Get;

class Coursereminder{


    public function __construct()
    {
    }

    public function name()
    {
        return Plugin::getName();
    }

}