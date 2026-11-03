<?php
/*
 * Emaillogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Coursereco;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Tangerine365\lib\Get;

class Recommendation{


    public function __construct()
    {
    }

    public function name()
    {
        return Plugin::getName();
    }

}