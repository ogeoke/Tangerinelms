<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/** Teacher Area menu item. The pages are MVC (AttestationLmsController); this class only declares the permissions. */
class Module_Attestation extends LmsModule
{
    public static function getAllToken($op = '')
    {
        return [
            'view' => ['code' => 'view', 'name' => '_VIEW', 'image' => 'standard/view.png'],
            'mod' => ['code' => 'mod', 'name' => '_MOD', 'image' => 'standard/edit.png'],
        ];
    }

    public function getPermissionsForMenu($op)
    {
        return array_fill(1, 5, []) + [
            6 => $this->selectPerm($op, 'view,mod'),
            7 => $this->selectPerm($op, 'view,mod'),
        ];
    }
}
