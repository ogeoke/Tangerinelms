<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/** Names the permission for the Administrator Profiles; the report itself is Attestation::report(). */
class AttestationAlms extends Model
{
    public function getPerm()
    {
        return ['view' => ''];
    }
}
