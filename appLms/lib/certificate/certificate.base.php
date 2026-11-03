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

class CertificateSubstitution
{
    public $id_user;
    public $id_course;
    public $id_meta;

    public function __construct($id_user, $id_course, $id_meta = 0)
    {
        $this->id_user = $id_user;
        $this->id_course = $id_course;
        $this->id_meta = $id_meta;
    }

    public function getSubstitution()
    {
        return [];
    }

    public function getSubstitutionTags()
    {
        return [];
    }
}
