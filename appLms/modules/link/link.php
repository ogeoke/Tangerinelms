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
    // XXX: modlinkgui
    function modlinkgui($object_link)
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');

        require_once _base_ . '/lib/lib.table.php';
        $del_perm = checkPerm('view', false, 'storage');

        $back_coded = htmlentities(urlencode($object_link->back_url));

        $textQuery = '
	SELECT idLink, title, link_address, sequence
	FROM ' . $GLOBALS['prefix_lms'] . "_link
	WHERE idCategory = '" . $object_link->getId() . "'
	ORDER BY sequence";
        $result = sql_query($textQuery);
        $num_link = sql_num_rows($result);

        list($title_cat) = sql_fetch_row(sql_query('
	SELECT title
	FROM ' . $GLOBALS['prefix_lms'] . "_link_cat
	WHERE idCategory = '" . $object_link->getId() . "'"));

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_LINK'), 'link')
        . '<div class="std_block">'
        . getBackUi(Util::str_replace_once('&', '&amp;', $object_link->back_url) . '&amp;mod_result=0', $lang->def('_BACK'))

        . '<b>' . $lang->def('_TITLE') . ' : ' . $title_cat . '</b><br /><br />'
        . '<div class="mod_container">'
        . '<a href="index.php?modname=link&amp;op=modlinkcat&amp;idCategory=' . $object_link->getId()
            . '&amp;back_url=' . $back_coded . '" title="' . $lang->def('_MOD_TITLE') . '">'
        . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" /> ' . $lang->def('_MOD_TITLE') . '</a>'
        . '</div><br />', 'content');
        $tableCat = new Table(0, '', $lang->def('_SUMMARY_LINK'));

        $contentH = [$lang->def('_TITLE'), $lang->def('_URL'),
        '<img src="' . getPathImage() . 'standard/down.png" alt="' . $lang->def('_DOWN') . '" title="' . $lang->def('_MOVE_DOWN') . '" />',
        '<img src="' . getPathImage() . 'standard/up.png" alt="' . $lang->def('_UP') . '" title="' . $lang->def('_MOVE_UP') . '" />',
        '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" title="' . $lang->def('_MOD') . '" />',
        '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" title="' . $lang->def('_DEL') . '" />', ];
        // title and URL are text; only the four action columns are icon columns
        $typeH = ['', 'link-url', 'image', 'image', 'image', 'image'];
        $tableCat->setColsStyle($typeH);
        $tableCat->addHead($contentH);

        $i = 1;
        while (list($idLink, $title, $link_address, $seq) = sql_fetch_row($result)) {
            $rowContent = [$seq . ') ' . $title, $link_address];
            if ($i != $num_link) {
                $rowContent[] = '<a href="index.php?modname=link&amp;op=movedown&amp;idLink='
                . $idLink . '&amp;back_url=' . $back_coded . '">'
                . '<img src="' . getPathImage() . 'standard/down.png" alt="' . $lang->def('_DOWN') . '" title="' . $lang->def('_MOVE_DOWN') . '" /></a>';
            } else {
                $rowContent[] = '&nbsp;';
            }
            if ($i != 1) {
                $rowContent[] = '<a href="index.php?modname=link&amp;op=moveup&amp;idLink='
                . $idLink . '&amp;back_url=' . $back_coded . '">'
                . '<img src="' . getPathImage() . 'standard/up.png" alt="' . $lang->def('_UP') . '" title="' . $lang->def('_MOVE_UP') . '" /></a>';
            } else {
                $rowContent[] = '&nbsp;';
            }
            $rowContent[] = '<a href="index.php?modname=link&amp;op=modlink&amp;idLink='
            . $idLink . '&amp;back_url=' . $back_coded . '">'
            . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" title="' . $lang->def('_MOD') . '" /></a>';
            $rowContent[] = '<a href="index.php?modname=link&amp;op=dellink&amp;idLink='
                . $idLink . '&amp;back_url=' . $back_coded . '">'
                . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" title="' . $lang->def('_DEL') . '" /></a>';

            $tableCat->addBody($rowContent);
            ++$i;
        }

        $tableCat->addActionAdd('<a href="index.php?modname=link&amp;op=newlink&amp;idCategory='
            . $object_link->getId() . '&amp;back_url=' . $back_coded . '" title="' . $lang->def('_ADDLINKT') . '">'
            . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" /> ' . $lang->def('_ADDLINK') . '</a>');

        $GLOBALS['page']->add($tableCat->getTable()
        . '<span class="text_bold text_little">[ '
        . '<a href="index.php?modname=link&amp;op=fixsequence&amp;idCategory=' . $object_link->getId()
            . '&amp;back_url=' . $back_coded . '">' . $lang->def('_FIX_SEQUENCE') . '</a>'
        . ' ]</span>'
        . '</div>', 'content');
    }

    // XXX: addlinkcat
    function addlinkcat($object_link)
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');
        require_once _base_ . '/lib/lib.form.php';
        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_LINK'), 'link')
        . '<div class="std_block">'
        . Form::openForm('faqform', 'index.php?modname=link&amp;op=inslinkcat')
        . Form::openElementSpace()
        . Form::getHidden('back_url', 'back_url', htmlentities(urlencode($object_link->back_url)))

        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, '', '', '', '', 'placeholder="' . $lang->def('_TITLE') . '"')
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $lang->def('_DESCRIPTION'))
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('addlinkcat', 'addlinkcat', $lang->def('_INSERT'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: inslinkcat
    function inslinkcat()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');

        $back_url = urldecode($_POST['back_url']);
        $title = sanitizeData($_POST['title']);
        $desc = sanitizeData($_POST['description']);
        $query_ins = "INSERT INTO ".$GLOBALS['prefix_lms'] . "_link_cat"
        ."(title,description,author) "
        . " VALUES("
        ."'".((trim($_POST['title']) == '') ? $lang->def('_NOTITLE') : $title)."'"
        . ",'".$desc."'"
        . ",'".(int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()."')";
        if (!sql_query($query_ins)) {
            \Tangerine365\lib\Tangerine365::addError($lang->def('_OPERATION_FAILURE'));
            Util::jump_to('' . $back_url . '&create_result=0');
        }
        list($idLink) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Link Collection Learning Object Creation', 'Link collection created', 'learning_object.created', 'link', $idLink, $_POST['title'] ?? null);
        Util::jump_to('' . $back_url . '&id_lo=' . $idLink . '&create_result=1');
    }

    // XXX: modlinkcat
    function modlinkcat()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');
        require_once _base_ . '/lib/lib.form.php';
        $idCategory = importVar('idCategory', true, 0);
        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));

        list($title, $descr) = sql_fetch_row(sql_query('
	SELECT title, description
	FROM ' . $GLOBALS['prefix_lms'] . "_link_cat
	WHERE idCategory = '" . $idCategory . "'"));

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_LINK'), 'link')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=link&amp;op=modlinkgui&amp;idCategory='
            . $idCategory . '&amp;back_url=' . $back_coded, $lang->def('_BACK'))

        . Form::openForm('faqform', 'index.php?modname=link&amp;op=uplinkcat')
        . Form::openElementSpace()
        . Form::getHidden('idCategory', 'idCategory', $idCategory)
        . Form::getHidden('back_url', 'back_url', $back_coded)

        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $title)
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $descr)
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('addlinkcat', 'addlinkcat', $lang->def('_SAVE'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: uplinkcat
    function uplinkcat()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');

        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));

        $rawTitle = $_POST['title'] ?? '';
        $title = trim($rawTitle) === ''
            ? sanitizeData($lang->def('_NOTITLE'))
            : sanitizeData($rawTitle);

        $desc = sanitizeData($_POST['description'] ?? '');
        $idCategory = sanitizeInt($_POST['idCategory']);

        $query_ins = "
        UPDATE {$GLOBALS['prefix_lms']}_link_cat
        SET
            title = '{$title}',
            description = '{$desc}'
        WHERE idCategory = {$idCategory}
        ";

        if (!sql_query($query_ins)) {
            $GLOBALS['page']->add(
                getErrorUi(
                    $lang->def('_OPERATION_FAILURE') .
                    getBackUi(
                        'index.php?modname=link&op=modlinkgui&idCategory=' .
                        $idCategory . '&back_url=' . $back_coded,
                        $lang->def('_BACK')
                    )
                ),
                'content'
            );
            return;
        }

        require_once _lms_ . '/class.module/track.object.php';

        Track_Object::updateObjectTitle($idCategory, 'link', $title);

        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Link Collection Learning Object Update', 'Link collection title/description updated', 'learning_object.updated', 'link', $idCategory, $rawTitle);

        Util::jump_to('index.php?modname=link&op=modlinkgui&idCategory=' . $idCategory . '&back_url=' . $back_coded);
    }

    // XXX: movelink
    function movelink($direction)
    {
        checkPerm('view', false, 'storage');

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));
        $id_link = (int) $_GET['idLink'];
        list($idCategory, $seq) = sql_fetch_row(sql_query('
	SELECT idCategory, sequence
	FROM ' . $GLOBALS['prefix_lms'] . "_link
	WHERE idLink = $id_link"));

        if ($direction == 'up') {
            if ($seq == 0) {
                return;
            }
            sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_link
		SET sequence = '$seq'
		WHERE idCategory = '" . $idCategory . "' AND sequence = '" . ($seq - 1) . "'");
            sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_link
		SET sequence = sequence - 1
		WHERE idLink = $id_link");
        }
        if ($direction == 'down') {
            sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_link
		SET sequence = '$seq'
		WHERE idCategory = '" . $idCategory . "' AND sequence = '" . ($seq + 1) . "'");
            sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_link
		SET sequence = '" . ($seq + 1) . "'
		WHERE idLink = $id_link");
        }
        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Link Object Reorder', 'Link moved ' . $direction . ' in link collection', 'learning_object.moved', 'link', $id_link, null, ['context' => ['Link Collection ID' => $idCategory]]);
        Util::jump_to('index.php?modname=link&op=modlinkgui&idCategory=' . $idCategory . '&back_url=' . $back_coded);
    }

    // XXX: fixsequence
    function fixsequence()
    {
        checkPerm('view', false, 'storage');

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));
        $id_category = (int) $_GET['idCategory'];
        $reQuest = sql_query('
	SELECT idLink
	FROM ' . $GLOBALS['prefix_lms'] . "_link
	WHERE idCategory = $id_category
	ORDER BY sequence");

        $i = 1;
        while (list($idLink) = sql_fetch_row($reQuest)) {
            sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_link
		SET sequence = '" . ($i++) . "'
		WHERE idLink = '$idLink'");
        }

        Util::jump_to('index.php?modname=link&op=modlinkgui&idCategory=' . $_GET['idCategory'] . '&back_url=' . $back_coded);
    }

    // XXX: newlink
    function newlink()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');

        require_once _base_ . '/lib/lib.form.php';

        $idCategory = importVar('idCategory', true, 0);
        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_LINK'), 'link')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=link&op=modlinkgui&idCategory='
            . $idCategory . '&back_url=' . $back_coded, $lang->def('_BACK'))

        . Form::openForm('faqform', 'index.php?modname=link&amp;op=inslink')
        . Form::openElementSpace()
        . Form::getHidden('idCategory', 'idCategory', $idCategory)
        . Form::getHidden('back_url', 'back_url', $back_coded)

        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, '', '', '', '', 'placeholder="' . $lang->def('_TITLE') . '"')
        . Form::getTextfield($lang->def('_LINK_ADDRESS'), 'link_a', 'link_a', 255, 'http://')
        . Form::getSimpleTextarea($lang->def('_KEYWORD'), 'keyword', 'keyword', $lang->def('_KEYWORD'))
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $lang->def('_DESCRIPTION'))
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('addlink', 'addlink', $lang->def('_INSERT'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: inslink
    function inslink()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');

        $idCategory = importVar('idCategory', true, 0);
        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));

        list($seq) = sql_fetch_row(sql_query('
	SELECT MAX(sequence)
	FROM ' . $GLOBALS['prefix_lms'] . "_link
	WHERE idCategory = '" . $idCategory . "'"));
    $title = sanitizeData($_POST['title']);
    $a_link = sanitizeData($_POST['link_a']);
    $keyword = sanitizeData( $_POST['keyword']);
    $desc = sanitizeData($_POST['description']);
    $query_ins = '
    INSERT INTO ' . $GLOBALS['prefix_lms'] . "_link
    (idCategory, title, link_address, keyword, description, sequence)
    VALUES
    ('" . $idCategory . "',
    '" . $title . "',
    '" . $a_link . "',
    '" . $keyword . "',
    '" . $desc . "',
    '" . ($seq + 1) . "')";

        if (!sql_query($query_ins)) {
            $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURE')
            . getBackUi('index.php?modname=link&op=modlinkgui&idCategory='
            . $idCategory . '&back_url=' . $back_coded, $lang->def('_BACK'))), 'content');

            return;
        }
        $idLink = sql_insert_id();
        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Link Object Creation', 'Link added to link collection', 'learning_object.created', 'link', $idLink, $title, ['context' => ['Link Collection ID' => $idCategory]]);

        Util::jump_to('index.php?modname=link&op=modlinkgui&idCategory=' . $idCategory . '&back_url=' . $back_coded);
    }
    //DEBUG: arrivato qui
    // XXX: modlink
    function modlink()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');
        require_once _base_ . '/lib/lib.form.php';
        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));
        $id_link = (int) $_GET['idLink'];
        list($idCategory, $title, $link_a, $keyword, $description) = sql_fetch_row(sql_query('
	SELECT idCategory, title, link_address, keyword, description
	FROM ' . $GLOBALS['prefix_lms'] . "_link
	WHERE idLink = $id_link "));

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_LINK'), 'link')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=link&op=modlinkgui&idCategory='
            . $idCategory . '&back_url=' . $back_coded, $lang->def('_BACK'))

        . Form::openForm('faqform', 'index.php?modname=link&amp;op=uplink')
        . Form::openElementSpace()
        . Form::getHidden('idLink', 'idLink', $_GET['idLink'])
        . Form::getHidden('back_url', 'back_url', $back_coded)

        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $title)
        . Form::getTextfield($lang->def('_LINK_ADDRESS'), 'link_a', 'link_a', 255, $link_a)
        . Form::getSimpleTextarea($lang->def('_KEYWORD'), 'keyword', 'keyword', $keyword)
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $description)
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('modlink', 'modlink', $lang->def('_SAVE'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: uplink
    function uplink()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');

        $back_url = urldecode($_POST['back_url']);
        $back_coded = htmlentities(urlencode($back_url));
        $id_link = (int) $_POST['idLink'];
        $title = sanitizeData($_POST['title']);
        $link_address = sanitizeData($_POST['link_a']);
        $keyword = sanitizeData($_POST['keyword']);
        $desc = sanitizeData($_POST['description']);

        list($idCategory) = sql_fetch_row(sql_query('
	SELECT idCategory
	FROM ' . $GLOBALS['prefix_lms'] . "_link
	WHERE idLink = $id_link"));

        $query_ins = '
	UPDATE ' . $GLOBALS['prefix_lms'] . "_link
	SET title = '" . $title . "',
		link_address = '" . $link_address . "',
		keyword = '" . $keyword . "',
		description = '" . $desc . "'
	WHERE idLink = $id_link";
        if (!sql_query($query_ins)) {
            $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURE')
            . getBackUi('index.php?modname=link&op=modlinkgui&idCategory='
            . $idCategory . '&back_url=' . $back_coded, $lang->def('_BACK'))), 'content');

            return;
        }

        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Link Object Update', 'Link updated', 'learning_object.updated', 'link', $id_link, $title, ['context' => ['Link Collection ID' => $idCategory]]);

        Util::jump_to('index.php?modname=link&op=modlinkgui&idCategory=' . $idCategory . '&back_url=' . $back_coded);
    }

    // XXX: dellink
    function dellink()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('link');

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));
        $id_link = (int) $_GET['idLink'];

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_LINK'), 'link'), 'content');
        if (isset($_GET['confirm'])) {
            list($idCategory, $seq) = sql_fetch_row(sql_query('
		SELECT idCategory, sequence
		FROM ' . $GLOBALS['prefix_lms'] . "_link
		WHERE idLink =  $id_link"));

            if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_link
		WHERE idLink  = $id_link")) {
                $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURELINK') . getBackUi('index.php?modname=link&op=modlinkgui&idCategory='
                . $idCategory . '&back_url=' . $back_coded, $lang->def('_BACK'))), 'content');

                return;
            }
            sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_link
		SET sequence = sequence -1
		WHERE sequence > '" . $seq . "'");

        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Link Object Deletion', 'Link removed from link collection', 'learning_object.deleted', 'link', $id_link, null, ['context' => ['Link Collection ID' => $idCategory]]);

            Util::jump_to('index.php?modname=link&op=modlinkgui&idCategory=' . $idCategory . '&back_url=' . $back_coded);
        } else {
            list($idCategory, $title, $link_a, $description) = sql_fetch_row(sql_query('
		SELECT idCategory, title, link_address, description
		FROM ' . $GLOBALS['prefix_lms'] . "_link
		WHERE idLink = $id_link"));

            $GLOBALS['page']->add('<div class="std_block">'
            . getDeleteUi($lang->def('_AREYOUSURE'),
                            '<span>' . $lang->def('_TITLE') . ' : </span>' . $title . '<br />'
                                . '<span>' . $lang->def('_URL') . ' : </span>' . $link_a . '<br />'
                                . '<span>' . $lang->def('_DESCRIPTION') . ' : </span>' . $description,
                            true,
                            'index.php?modname=link&amp;op=dellink&amp;idLink=' . $_GET['idLink'] . '&amp;back_url='
                                . $back_coded . '&amp;confirm=1',
                            'index.php?modname=link&amp;op=modlinkgui&amp;idCategory=' . $idCategory . '&amp;back_url='
                                . $back_coded . ''
                        )
            . '</div>'
            . '</div>', 'content');
        }
    }

    // XXX: switch
    if (isset($GLOBALS['op'])) {
        switch ($GLOBALS['op']) {
    case 'modlinkgui':
        $idCategory = importVar('idCategory', true, 0);
        $back_url = importVar('back_url');

        $object_link = createLO('link', $idCategory);
        $object_link->edit($idCategory, urldecode($back_url));
     break;
    //add category
    case 'addlinkcat':
        addlinkcat();
     break;
    case 'inslinkcat':
        inslinkcat();
     break;
    //mod category
    case 'modlinkcat':
        modlinkcat();
     break;
    case 'uplinkcat':
        uplinkcat();
     break;
    //mod
    case 'movedown':
        movelink('down');
     break;
    case 'moveup':
        movelink('up');
     break;
    case 'fixsequence':
        fixsequence();
     break;
    //add link
    case 'newlink':
        newlink();
     break;
    case 'inslink':
        inslink();
     break;
    //mod link
    case 'modlink':
        modlink();
     break;
    case 'uplink':
        uplink();
     break;
    //del link
    case 'dellink':
        dellink();
     break;
}
    }
}
