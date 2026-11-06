<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class LicmgrAlms extends Model
{
    public function __construct()
    {
        parent::__construct();
    }

    public function saveLicense($serialKey, $licenseKey){
        $res1 = sql_query("UPDATE core_setting SET param_value = '$serialKey' WHERE param_name = 'serial_key' AND regroup = '1'");
        $res2 = sql_query("UPDATE core_setting SET param_value = '$licenseKey' WHERE param_name = 'license_key' AND regroup = '1'");

        return $res1 && $res2;
    }

}
