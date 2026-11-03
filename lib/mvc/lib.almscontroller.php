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

class AlmsController extends Controller
{
    protected $_mvc_name = 'almscontroller';

    public function viewPath()
    {
        return _lms_ . '/admin/views';
    }

    public function templatePath()
    {
        return _templates_ . '/' . getTemplate() . '/layout';
    }

    public function init()
    {
        parent::init();
        checkPerm('view', false, $this->_mvc_name, 'lms');
    }
}
