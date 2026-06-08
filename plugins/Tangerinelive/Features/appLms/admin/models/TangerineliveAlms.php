<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

use FormaLms\lib\Get;

class TangerineliveAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getConfig(): array
    {
        $config = [];
        $query = "SELECT param_name, param_value, value_type FROM %adm_setting WHERE pack = 'Tangerinelive'";
        $result = sql_query($query);

        if ($result && sql_num_rows($result) > 0) {
            while ($row = sql_fetch_assoc($result)) {
                $config[$row['param_name']] = $row;
            }
        }

        return $config;
    }

    public function printSelectBox($name, $selectedValue = null): string
    {
        $select = "<select name=\"option[$name]\" id=\"$name\" class=\"form-control\">\n";

        $options = [
            'on' => 'On',
            'off' => 'Off'
        ];

        foreach ($options as $value => $label) {
            $isSelected = ($selectedValue === $value) ? 'selected' : '';
            $select .= "<option value=\"$value\" $isSelected>$label</option>\n";
        }

        $select .= "</select>";

        return $select;
    }

    public function getPerm()
    {
        return [
            "view" => "standard/view.png",
            "add" => "",
            "mod" => "",
            "del" => "",
        ];
    }

}
