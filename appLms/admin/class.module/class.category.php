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

/**
 * @version  $Id: class.category.php 573 2006-08-23 09:38:54Z fabio $
 *
 * @category Category
 */
require_once dirname(__FILE__) . '/class.definition.php';

class Module_Category extends LmsAdminModule
{
    public function loadBody()
    {
        require_once _lms_ . '/admin/modules/category/tree.category.php';
        require_once dirname(__FILE__) . '/../modules/category/category.php';

        $lang = Tangerine365Language::createInstance('course', 'lms');
        $treeView = new TreeView_CatView(new TreeDb_CatDb('%lms_category'), 'course_category', $lang->def('_CATEGORY'));
        $treeView->parsePositionData($_POST, $_POST, $_POST);

        $GLOBALS['page']->add('<form id="category_tree" method="post" action="index.php?modname=category&amp;op=category">'
            . '<input type="hidden" id="authentic_request_category" name="authentic_request" value="' . Util::getSignature() . '" />', 'content');
        categoryDispatch($treeView->op, $treeView);
        $GLOBALS['page']->add('</form>', 'content');
    }
}
