<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class ProctoringAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getConfig(){
        $config = [];
        $regroup = null;
        $query = "SELECT param_name, param_value, value_type, regroup FROM core_setting WHERE pack='Proctoring'";
        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $config[$row['param_name']] = $row;
                if ($regroup === null) {
                    $regroup = $row['regroup'];
                }
            }
        }

        return ['regroup' => $regroup,'configs' => $config];
    }

    public function printSelectBox($name, $selectedValue = null) {
        $select = "<select name=\"option[$name]\" id=\"$name\" class=\"form-control\"";
        $select .= ">\n";

        $options = [
            'on' => 'on',
            'off' => 'off'
        ];

        foreach ($options as $value => $label) {
            $isSelected = ($selectedValue == $value) ? 'selected' : '';
            $select .= "<option value=\"$value\" $isSelected>$label</option>\n";
        }
        $select .= "</select>";

        return $select;
    }


}



