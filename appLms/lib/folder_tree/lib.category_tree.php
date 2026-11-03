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

function getNodeOptions($id_category, $is_leaf)
{
    $lang = &Tangerine365Language::CreateInstance('course', 'lms');
    $node_options = [];

    $node_options[] = [
        'id' => 'mod_' . $id_category,
        'command' => 'modify',
        //'content' => '<img src="'.Tangerine365\lib\Get::tmpl_path().'images/standard/edit.png" alt="'.$lang->def('_MOD').'" title="'.$lang->def('_MOD').'" />'
        'icon' => '<i data-lucide="pencil"></i>',
        'alt' => $lang->def('_MOD'),
    ];

    if ($is_leaf) {
        $node_options[] = [
            'id' => 'del_' . $id_category,
            'command' => 'delete',
            //'content' => '<img src="'.Tangerine365\lib\Get::tmpl_path().'images/standard/delete.png" alt="'.$lang->def('_DEL').'" title="'.$lang->def('_DEL').'" />'
            'icon' => '<i data-lucide="trash-2"></i>',
            'alt' => $lang->def('_DEL'),
        ];
    } else {
        $node_options[] = [
            'id' => 'del_' . $id_category,
            'command' => false,
            //'content' => '<img src="'.Tangerine365\lib\Get::tmpl_path().'images/blank.png" />'
            'icon' => 'blank.png',
        ];
    }

    return $node_options;
}
