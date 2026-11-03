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

class MiddleareaAdmController extends AdmController
{
    protected $db;
    protected $table;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->table = 'learning_middlearea';
    }

    public function order()
    {
        $list = $_GET['list'];

        $elements = explode(',', $list);
        $order = 1;
        foreach ($elements as $element) {
            if (!sql_query('UPDATE ' . $this->table . " SET sequence = '$order' WHERE obj_index = '" . sanitizeData($element) . "'")) {
                echo 'false';
            }
            $order = $order + 1;
        }
        \Tangerine365\lib\Audit\AuditLog::record('Middle Area Order Update', [
            'summary' => 'Learner area (middle area) blocks reordered',
            'event_type' => 'settings.updated',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('middle_area', null, 'Middle area order', ['label' => 'Middle Area']),
            'context' => ['New Order' => implode(', ', $elements)],
        ]);
        echo 'true';
    }

    public function menuOrder()
    {
        $list = $_GET['list'];

        $elements = explode(',', $list);
        $order = 1;
        foreach ($elements as $element) {
            CoreMenu::updateSequence($element, $order);

            ++$order;
        }
        \Tangerine365\lib\Audit\AuditLog::record('Main Menu Order Update', [
            'summary' => 'Main menu items reordered',
            'event_type' => 'settings.updated',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('menu', null, 'Main menu order', ['label' => 'Menu']),
            'context' => ['New Order' => implode(', ', $elements)],
        ]);
        echo 'true';
    }
}
