<?php
namespace Tangerine365\lib\Domain;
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

class DomainInfo
{

    protected $domain;

    protected $title;


    public function __construct($title, $domain) {
        
        $this->title = $title;
        $this->domain = $domain;
        
    }


    public function getTitle() {
        return $this->title;
    }

    public function getDomain() {
        return $this->domain;
    }

    public function getTemplate() {
        return $this->template;
    }
}