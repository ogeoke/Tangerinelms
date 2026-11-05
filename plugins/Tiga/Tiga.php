<?php
declare(strict_types=1);
/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Tiga;

use Tangerine365\lib\Get;

class Tiga{
    
    public $enableTiga;

    public function __construct()
    {
        $this->enableTiga = (Get::sett('Enable_Tiga') === 'on') ? true : false;
    }

    public function name()
    {
        return Plugin::getName();
    }

    public function getSettingGui(){
        require_once _base_ . '/lib/lib.form.php'; 
    }
 }