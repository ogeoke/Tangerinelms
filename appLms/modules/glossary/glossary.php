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

if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    // XXX: mod glossary interface
    function modglossarygui($object_glos = null)
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('glossary');

        require_once _base_ . '/lib/lib.table.php';

        $tableGlossary = new Table(Tangerine365\lib\Get::sett('visuItem'), '', $lang->def('_GLOSSARY_SUMMARY'));

        $tableGlossary->initNavBar('ini', 'link');
        $ini = $tableGlossary->getSelectedElement();

        $back_coded = htmlentities(urlencode($object_glos->back_url));

        list($title) = sql_fetch_row(sql_query('
	SELECT title
	FROM ' . $GLOBALS['prefix_lms'] . "_glossary
	WHERE idGlossary = '" . $object_glos->getId() . "'"));

        $reTerm = sql_query('
	SELECT idTerm, term
	FROM ' . $GLOBALS['prefix_lms'] . "_glossaryterm
	WHERE idGlossary = '" . $object_glos->getId() . "'
	ORDER BY term
	LIMIT $ini," . Tangerine365\lib\Get::sett('visuItem'));

        list($num_of_term) = sql_fetch_row(sql_query('
	SELECT COUNT(*)
	FROM ' . $GLOBALS['prefix_lms'] . "_glossaryterm
	WHERE idGlossary = '" . $object_glos->getId() . "'"));

        if ($title == '') {
            \Tangerine365\lib\Tangerine365::addError($lang->def('_FILEUNSPECIFIED'));
            Util::jump_to(Util::str_replace_once('&', '&amp;', $object_glos->back_url) . '&amp;create_result=0');
        }

        $GLOBALS['page']->add(
        getTitleArea($lang->def('_GLOSSARY'), 'glossary', $lang->def('_GLOSSARY'))
        . '<div class="std_block">'
        . getBackUi(Util::str_replace_once('&', '&amp;', $object_glos->back_url) . '&amp;mod_result=0', $lang->def('_BACK'))
        . '<b>' . $lang->def('_GLOSSARY') . ' : ' . $title . '</b><br /><br />'
        . '<div class="mod_container">'
        . '<a href="index.php?modname=glossary&amp;op=modglossary&amp;idGlossary=' . $object_glos->getId()
        . '&amp;back_url=' . $back_coded . '" title="' . $lang->def('_MOD_TITLE') . '">'
        . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" /> ' . $lang->def('_MOD_TITLE') . '</a>'
        . '</div><br />', 'content');

        $contentArray = [
        $lang->def('_TERM'),
        '<img src="' . getPathImage() . 'standard/edit.png" title="' . $lang->def('_MOD') . '" alt="' . $lang->def('_MOD') . '" />',
        '<img src="' . getPathImage() . 'standard/delete.png" title="' . $lang->def('_DEL') . '" alt="' . $lang->def('_DEL') . '" />',
    ];
        $typeArray = ['', 'image', 'image'];
        $GLOBALS['page']->add($tableGlossary->addHead($contentArray, $typeArray));
        while (list($idTerm, $term) = sql_fetch_row($reTerm)) {
            $content = [
            $term,

            '<a href="index.php?modname=glossary&amp;op=modterm&amp;idTerm=' . $idTerm
            . '&amp;back_url=' . $back_coded . '" title="' . $lang->def('_MOD') . '">'
            . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" /></a>',

            '<a href="index.php?modname=glossary&amp;op=delterm&amp;idTerm=' . $idTerm
            . '&amp;back_url=' . $back_coded . '" title="' . $lang->def('_DEL') . '">'
            . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" /></a>',
        ];
            $tableGlossary->addBody($content);
        }
        $tableGlossary->addActionAdd('<a href="index.php?modname=glossary&amp;op=addterm&amp;idGlossary=' . $object_glos->getId()
        . '&amp;back_url=' . $back_coded . '" title="' . $lang->def('_ADDTERM') . '">'
        . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" /> ' . $lang->def('_ADDTERM') . '</a>');

        $tableGlossary->setLink('index.php?modname=glossary&amp;op=modglossarygui' . '&amp;idGlossary=' . $object_glos->getId()
            . '&amp;back_url=' . $back_coded);

        $GLOBALS['page']->add(
        $tableGlossary->getTable()
        . $tableGlossary->getNavBar($ini, $num_of_term)
        . '</div>', 'content');
    }

    // XXX: addglossary (insert information for a new glossary)
    function addglossary($object_glos)
    {
        checkPerm('view', false, 'storage');

        $lang = Tangerine365Language::createInstance('glossary');
        require_once _base_ . '/lib/lib.form.php';

        $GLOBALS['page']->add(getTitleArea($lang->def('_GLOSSARY'), 'glossary', $lang->def('_GLOSSARY'))
        . '<div class="std_block">'

        . getBackUi(Util::str_replace_once('&', '&amp;', $object_glos->back_url) . '&amp;create_result=0', $lang->def('_BACK'))

        . Form::openForm('glossaryform', 'index.php?modname=glossary&amp;op=insglossary')
        . Form::openElementSpace()
        . Form::getHidden('back_url', 'back_url', htmlentities(urlencode($object_glos->back_url)))
        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 150, '', '', '', '', 'placeholder="' . $lang->def('_TITLE') . '"')
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $lang->def('_DESCRIPTION'))
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('addglossary', 'addglossary', $lang->def('_INSERT'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: insglossary (save new glossary)
    function insglossary()
    {
        checkPerm('view', false, 'storage');

        if ($_POST['title'] == '') {
            $_POST['title'] = Lang::t('_NOTITLE', 'glossary');
        }

    //     $queryIns = '
	// INSERT INTO ' . $GLOBALS['prefix_lms'] . "_glossary
	// SET title = '" . $_POST['title'] . "',
	// 	description = '" . $_POST['description'] . "',
	// 	author = '" . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";
        $title = sanitizeData($_POST['title']);
        $desc = sanitizeData($_POST['desc']);
        $queryIns = "INSERT INTO ". $GLOBALS['prefix_lms'] . "_glossary (title,description,author) VALUES(
            '".$title."', '".$desc."', '".(int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()."'
        )";
        if (!sql_query($queryIns)) {
            \Tangerine365\lib\Tangerine365::addError(Lang::t('_OPERATION_FAILURE', 'glossary'));
            Util::jump_to(urldecode($_POST['back_url']) . '&create_result=0');
        }
        list($id) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

        Events::trigger('core.logger.activitylog', [
            'action' => 'Glossary Creation',
            'details' => "Glossary Created: <br>" .
                        "ID: $id <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);

        Util::jump_to(urldecode($_POST['back_url']) . '&id_lo=' . $id . '&create_result=1');
    }

    // XXX: modglossary (modify the infomation of a glossary)
    function modglossary()
    {
        checkPerm('view', false, 'storage');

        $lang = Tangerine365Language::createInstance('glossary');
        require_once _base_ . '/lib/lib.form.php';

        $idGlossary = importVar('idGlossary', true, 0);
        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));

        list($title, $description) = sql_fetch_row(sql_query('
	SELECT title, description
	FROM ' . $GLOBALS['prefix_lms'] . "_glossary
	WHERE idGlossary = '" . $idGlossary . "'"));

        $GLOBALS['page']->add(getTitleArea($lang->def('_GLOSSARY'), 'glossary', $lang->def('_GLOSSARY'))
        . '<div class="std_block">'

        . getBackUi(Util::str_replace_once('&', '&amp;', $back_url) . '&amp;create_result=0', $lang->def('_BACK'))

        . Form::openForm('glossaryform', 'index.php?modname=glossary&amp;op=upglossary')
        . Form::openElementSpace()
        . Form::getHidden('back_url', 'back_url', $back_coded)
        . Form::getHidden('idGlossary', 'idGlossary', $idGlossary)
        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 150, $title)
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $description)
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('modglossary', 'modglossary', $lang->def('_SAVE'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: upglossary (update new glossary info)
    function upglossary()
    {
        checkPerm('view', false, 'storage');

        $back_url = urldecode($_POST['back_url']);
        $back_coded = htmlentities(urlencode($back_url));

        if ($_POST['title'] == '') {
            $_POST['title'] = Lang::t('_NOTITLE', 'glossary');
        }
        $title = sanitizeData($_POST['title']);
        $desc = sanitizeData($_POST['desc']);
        $id_glossary = sanitizeInt($_POST['idGlossary']);
        if (!sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_glossary
	SET title='" . $title . "',
	description='" . $desc . "'
	WHERE idGlossary='" . $id_glossary . "'")) {
            //error while inserting
            $GLOBALS['page']->add(getErrorUi(
                     Lang::t('_OPERATION_FAILURE', 'glossary')
                        . getBackUi('index.php?modname=glossary&amp;op=modglossarygui&amp;idGlossary='
                            . (int) $_POST['idGlossary']
                            . '&amp;back_url=' . $back_coded, Lang::t('_BACK'))), 'content');

            return;
        }

        Events::trigger('core.logger.activitylog', [
            'action' => 'Glossary Upate',
            'details' => "Glossary Updated: <br>" .
                        "ID: ".$_POST['idGlossary']." <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);

        require_once _lms_ . '/class.module/track.object.php';
        Track_Object::updateObjectTitle($_POST['idGlossary'], 'glossary', $_POST['title']);

        Util::jump_to('index.php?modname=glossary&op=modglossarygui&idGlossary=' . (int) $_POST['idGlossary']
        . '&back_url=' . $back_coded);
    }

    // XXX: addterm
    function addterm()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('glossary');

        require_once _base_ . '/lib/lib.form.php';

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));

        $GLOBALS['page']->add(getTitleArea($lang->def('_GLOSSARY'), 'glossary', $lang->def('_GLOSSARY'))
        . '<div class="std_block">'
        . getBackUi('index.php?modname=glossary&amp;op=modglossarygui&amp;idGlossary=' . (int) $_GET['idGlossary']
            . '&amp;back_url=' . $back_coded, $lang->def('_BACK'))

        . Form::openForm('glossaryform', 'index.php?modname=glossary&amp;op=insterm')
        . Form::openElementSpace()
        . Form::getHidden('back_url', 'back_url', $back_coded)
        . Form::getHidden('idGlossary', 'idGlossary', $_GET['idGlossary'])
        . Form::getTextfield($lang->def('_TERM'), 'term', 'term', 255, $lang->def('_TERM'))
        . Form::getTextarea($lang->def('_TERMDESCR'), 'description', 'description', $lang->def('_TERMDESCR'))
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('modglossary', 'modglossary', $lang->def('_INSERT'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: insterm
    function insterm()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('glossary');

        $back_url = urldecode($_POST['back_url']);
        $back_coded = htmlentities(urlencode($back_url));

        if ($_POST['term'] == '') {
            $_POST['term'] = $lang->def('_NOTITLE');
        }
        $term = sanitizeData($_POST['term']);
        $desc = sanitizeData($_POST['desc']);
        $id_glossary = sanitizeInt($_POST['idGlossary']);
        $queryIns = "
        INSERT INTO " . $GLOBALS['prefix_lms'] . "_glossaryterm
        (idGlossary, term, description)
        VALUES
        ('" . $id_glossary . "',
        '" . $term . "',
        '" . $desc . "')";


        if (!sql_query($queryIns)) {
            $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURE')
            . getBackUi('index.php?modname=glossary&op=modglossarygui&idGlossary=' . (int) $_POST['idGlossary']
            . '&amp;back_url=' . $back_coded, $lang->def('_BACK'))), 'content');

            return;
        }

        Events::trigger('core.logger.activitylog', [
            'action' => 'Glossary Term Creation',
            'details' => "Glossary Term Created: <br>" .
                        "ID: ".(int) $_POST['idGlossary']." <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);

        Util::jump_to('index.php?modname=glossary&op=modglossarygui&idGlossary=' . (int) $_POST['idGlossary']
        . '&back_url=' . $back_coded);
    }

    // XXX: modterm
    function modterm()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('glossary');

        require_once _base_ . '/lib/lib.form.php';

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));
        $id_term = (int) $_GET['idTerm'];
        list($idGlossary, $term, $description) = sql_fetch_row(sql_query('
	SELECT idGlossary, term, description
	FROM ' . $GLOBALS['prefix_lms'] . "_glossaryterm
	WHERE idTerm = '" . $id_term . "'"));

        $GLOBALS['page']->add(getTitleArea($lang->def('_GLOSSARY'), 'glossary', $lang->def('_GLOSSARY'))
        . '<div class="std_block">'
        . getBackUi('index.php?modname=glossary&amp;op=modglossarygui&amp;idGlossary=' . (int) $idGlossary
        . '&amp;back_url=' . $back_coded, $lang->def('_BACK'))

        . Form::openForm('glossaryform', 'index.php?modname=glossary&amp;op=upterm')
        . Form::openElementSpace()
        . Form::getHidden('back_url', 'back_url', $back_coded)
        . Form::getHidden('idTerm', 'idTerm', $_GET['idTerm'])
        . Form::getTextfield($lang->def('_TERM'), 'term', 'term', 255, $term)
        . Form::getTextarea($lang->def('_TERMDESCR'), 'description', 'description', $description)
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('modterm', 'modterm', $lang->def('_SAVE'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: upterm
    function upterm()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('glossary');

        $back_url = urldecode($_POST['back_url']);
        $back_coded = htmlentities(urlencode($back_url));

        if ($_POST['term'] == '') {
            $_POST['term'] = $lang->def('_NOTITLE');
        }
        $id_term = (int) $_POST['idTerm'];
        list($idGlossary) = sql_fetch_row(sql_query('
	SELECT idGlossary
	FROM ' . $GLOBALS['prefix_lms'] . "_glossaryterm
	WHERE idTerm = $id_term"));

        if (!sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_glossaryterm
	SET term = '" . sanitizeData($_POST['term']) . "',
		description = '" . sanitizeData($_POST['description']) . "'
		WHERE idTerm='" . (int) $_POST['idTerm'] . "' AND idGlossary = '$idGlossary'")) {
            $GLOBALS['page']->add(getErrorUi(
                $lang->def('_OPERATION_FAILURE')
                . getBackUi('index.php?modname=glossary&op=modglossarygui&idGlossary=' . $idGlossary
                    . '&amp;back_url=' . $back_coded, $lang->def('_BACK'))), 'content');

            return;
        }

        Events::trigger('core.logger.activitylog', [
            'action' => 'Glossary Term Upate',
            'details' => "Glossary Term Updated: <br>" .
                        "ID: $idGlossary <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);

        Util::jump_to('index.php?modname=glossary&op=modglossarygui&idGlossary=' . $idGlossary
        . '&back_url=' . $back_coded);
    }

    // XXX: delterm
    function delterm()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('glossary');

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));

        $GLOBALS['page']->add(
        getTitleArea($lang->def('_GLOSSARY'), 'glossary', $lang->def('_GLOSSARY')), 'content');
        $id_term =  (int) $_GET['idTerm'];
        if (isset($_GET['confirm'])) {
            list($idGlossary) = sql_fetch_row(sql_query('
		SELECT idGlossary
		FROM ' . $GLOBALS['prefix_lms'] . "_glossaryterm
		WHERE idTerm = $id_term"));

            if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_glossaryterm
		WHERE idTerm= $id_term")) {
                $GLOBALS['page']->add(getErrorUi(
                $lang->def('_OPERATION_FAILURE')
                . getBackUi('index.php?modname=glossary&op=modglossarygui&idGlossary=' . $idGlossary . '&amp;back_url=' . $back_coded,
                    $lang->def('_BACK')), 'content'));

                return;
            }
            Events::trigger('core.logger.activitylog', [
                'action' => 'Glossary Term Deletion',
                'details' => "Glossary Term Deleted: <br>" .
                            "ID: ".(int) $_GET['idTerm']." <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'other_info' => ''
                ]);
            Util::jump_to('index.php?modname=glossary&op=modglossarygui&idGlossary=' . $idGlossary
            . '&back_url=' . $back_coded);
        } else {
            list($idGlossary, $term, $descr) = sql_fetch_row(sql_query('
		SELECT idGlossary, term, description
		FROM ' . $GLOBALS['prefix_lms'] . "_glossaryterm
		WHERE idTerm = $id_term"));

            $GLOBALS['page']->add(
            '<div class="std_block">'
            . getDeleteUi($lang->def('_AREYOUSURE'),
                            '<span class="text_bold">' . $lang->def('_TERM') . ' : </span>' . $term . '<br />'
                                . '' . $descr . '',
                            true,
                            'index.php?modname=glossary&amp;op=delterm&amp;idTerm=' . $_GET['idTerm']
                                . '&amp;back_url=' . $back_coded . '&amp;confirm=1',
                            'index.php?modname=glossary&amp;op=modglossarygui&amp;idGlossary='
                                . $idGlossary . '&amp;back_url=' . $back_coded
                            )
            . '</div>'
            . '</div>', 'content');
        }
    }

    // XXX: switch
    if (isset($GLOBALS['op'])) {
        switch ($GLOBALS['op']) {
    case 'modglossarygui':
        $idGlossary = importVar('idGlossary', true, 0);
        $back_url = importVar('back_url');

        $object_glos = createLO('glossary', $idGlossary);
        $object_glos->edit($idGlossary, urldecode($back_url));
     break;
    //add a glossary
    case 'addglossary':
        addglossary();
     break;
    case 'insglossary':
        insglossary();
     break;
    // modify a glossary
    case 'modglossary':
        modglossary();
     break;
    case 'upglossary':
        upglossary();
     break;

    // add a term
    case 'addterm':
        addterm();
     break;
    case 'insterm':
        insterm();
     break;
    // modify a term
    case 'modterm':
        modterm();
     break;
    case 'upterm':
        upterm();
     break;
    // delete a term
    case 'delterm':
        delterm();
     break;

    case 'play':
        require_once dirname(__FILE__) . '/do.glossary.php';

        $idGlossary = importVar('idGlossary', true, 0);
        $idParams = importVar('idParams', true, 0);
        $back_url = importVar('back_url');

        $object_glos = createLO('glossary', $idGlossary);
        $object_glos->play($idGlossary, $idParams, urldecode($back_url));
     break;
}
    }
}
