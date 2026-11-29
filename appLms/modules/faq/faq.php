<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {

    function modfaqgui($object_faq)
    {
        checkPerm('view', false, 'storage');
        require_once _base_ . '/lib/lib.table.php';
        $lang = Tangerine365Language::createInstance('faq');
        $idCategory = (int) $object_faq->getId();
        $back_coded = htmlentities(urlencode($object_faq->back_url));

        $result = sql_query("
            SELECT idFaq, question, sequence
            FROM {$GLOBALS['prefix_lms']}_faq
            WHERE idCategory = {$idCategory}
            ORDER BY sequence
        ");
        $num_faq = sql_num_rows($result);

        list($title_cat) = sql_fetch_row(sql_query("
            SELECT title
            FROM {$GLOBALS['prefix_lms']}_faq_cat
            WHERE idCategory = {$idCategory}
        "));

        // plugins may add an action (html link) next to "Edit"
        $pluginActions = Events::trigger('lms.faq.list.actions', ['idFaq' => $idCategory, 'idCourse' => (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse'), 'actions' => ''])['actions'] ?? '';
        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_FAQ'), 'faq')
        . '<div class="std_block">'
        . getBackUi(Util::str_replace_once('&', '&amp;', $object_faq->back_url) . '&amp;mod_result=0', $lang->def('_BACK'))

        . '<b>' . $lang->def('_TITLE') . ' : ' . $title_cat . '</b><br /><br />'
        . '<div class="mod_container">'
        . '<a href="index.php?modname=faq&amp;op=modfaqcat&amp;idCategory=' . $object_faq->getId()
            . '&amp;back_url=' . $back_coded . '" title="' . $lang->def('_MOD') . '">'
        . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" /> ' . $lang->def('_MOD') . '</a>'
        . $pluginActions
        . '</div><br />', 'content');
        $tableCat = new Table(0, '', $lang->def('_SUMMARY_FAQ'));

        $contentH = [$lang->def('_QUESTION'),
        '<img src="' . getPathImage() . 'standard/down.png" alt="' . $lang->def('_DOWN') . '" title="' . $lang->def('_MOVE_DOWN') . '" />',
        '<img src="' . getPathImage() . 'standard/up.png" alt="' . $lang->def('_UP') . '" title="' . $lang->def('_MOVE_UP') . '" />',
        '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" title="' . $lang->def('_MOD') . '" />',
        '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" title="' . $lang->def('_DEL') . '" />',
    ];
        $typeH = ['', 'image', 'image', 'image', 'image'];

        $tableCat->setColsStyle($typeH);
        $tableCat->addHead($contentH);
        $i = 1;
        while (list($idFaq, $title, $seq) = sql_fetch_row($result)) {
            $rowContent = [$seq . ') ' . stripslashes($title)];
            if ($i != $num_faq) {
                $rowContent[] = '<a href="index.php?modname=faq&amp;op=movedown&amp;idFaq='
                . $idFaq . '&amp;back_url=' . $back_coded . '">'
                . '<img src="' . getPathImage() . 'standard/down.png" alt="' . $lang->def('_DOWN') . '" title="' . $lang->def('_MOVE_DOWN') . '" /></a>';
            } else {
                $rowContent[] = '&nbsp;';
            }
            if ($i != 1) {
                $rowContent[] = '<a href="index.php?modname=faq&amp;op=moveup&amp;idFaq='
                . $idFaq . '&amp;back_url=' . $back_coded . '">'
                . '<img src="' . getPathImage() . 'standard/up.png" alt="' . $lang->def('_UP') . '" title="' . $lang->def('_MOVE_UP') . '" /></a>';
            } else {
                $rowContent[] = '&nbsp;';
            }

            $rowContent[] = '<a href="index.php?modname=faq&amp;op=modfaq&amp;idFaq='
            . $idFaq . '&amp;back_url=' . $back_coded . '">'
            . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" title="' . $lang->def('_MOD') . '" /></a>';
            $rowContent[] = '<a href="index.php?modname=faq&amp;op=delfaq&amp;idFaq='
                . $idFaq . '&amp;back_url=' . $back_coded . '">'
                . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" title="' . $lang->def('_DEL') . '" /></a>';

            $tableCat->addBody($rowContent);
            ++$i;
        }
        $tableCat->addActionAdd('<a href="index.php?modname=faq&amp;op=newfaq&amp;idCategory='
        . $object_faq->getId() . '&amp;back_url=' . $back_coded . '" title="' . $lang->def('_ADD') . '">'
        . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" /> ' . $lang->def('_ADDFAQ') . '</a>');

        $GLOBALS['page']->add(
        $tableCat->getTable()
        . '<span class="text_bold text_little">[ '
        . '<a href="index.php?modname=faq&amp;op=fixsequence&amp;idCategory=' . $object_faq->getId()
            . '&amp;back_url=' . $back_coded . '">' . $lang->def('_FIX_SEQUENCE') . '</a>'
        . ' ]</span>'
        . '</div>', 'content');
    }

    // XXX: addfaqcat
    function addfaqcat($object_faq)
    {
        checkPerm('view', false, 'storage');

        require_once _base_ . '/lib/lib.form.php';
        $lang = Tangerine365Language::createInstance('faq');

        $GLOBALS['page']->add(
        getTitleArea($lang->def('_SECT_FAQ'), 'faq')
        . '<div class="std_block">'

        . getBackUi(Util::str_replace_once('&', '&amp;', $object_faq->back_url) . '&amp;create_result=0', $lang->def('_BACK'))

        . Form::openForm('faqform', 'index.php?modname=faq&amp;op=insfaqcat')
        . Form::openElementSpace()
        . Form::getHidden('back_url', 'back_url', htmlentities(urlencode($object_faq->back_url)))

        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, '', '', '', '', 'placeholder="' . $lang->def('_TITLE') . '"')
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $lang->def('_DESCRIPTION'))
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('addfaq', 'addfaq', $lang->def('_INSERT'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: insfaqcat
    function insfaqcat()
    {
        checkPerm('view', false, 'storage');
        useFilteredRequest(['title', 'description']);

        $back_url = urldecode($_REQUEST['back_url']);

        // Fix Vulnerability CVE-2023-46693
        $_REQUEST['title'] = Tangerine365\lib\Get::filter($_REQUEST['title'], DOTY_ALPHANUM);

        // $query_ins = '
	// INSERT INTO ' . $GLOBALS['prefix_lms'] . "_faq_cat
	// SET title = '" . (sanitizeData(trim($_REQUEST['title'])) == '' ? sanitizeData(Lang::t('_NOTITLE', 'faq', 'lms')) : sanitizeData($_REQUEST['title'])) . "',
	// 	description = '" . sanitizeData($_REQUEST['description']) . "',
	// 	author = '" . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";

        $query_ins = "INSERT INTO " . $GLOBALS['prefix_lms'] . "_faq_cat (title,description,author)
        VALUES(
            '".(sanitizeData(trim($_REQUEST['title'])) == '' ? sanitizeData(Lang::t('_NOTITLE', 'faq', 'lms')) : sanitizeData($_REQUEST['title']))."',
            '".sanitizeData($_REQUEST['description'])."',
            '".(int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()."'
        )";

        if (!sql_query($query_ins)) {
            \Tangerine365\lib\Tangerine365::addError(Lang::t('_OPERATION_FAILURECAT', 'faq', 'lms'));
            Util::jump_to($back_url . '&create_result=0');
        }


        list($idFaq) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
        Events::trigger('core.logger.activitylog', [
            'action' => 'FAQ Category Creation',
            'details' => "New FAQ Category Created: <br>" .
                        "FAQ Category ID: $idFaq <br>".
                        "FAQ Category Name: ". sanitizeData(trim($_REQUEST['title'])),
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);
        Util::jump_to($back_url . '&id_lo=' . $idFaq . '&create_result=1');
    }

    // XXX: modfaqcat
    function modfaqcat()
    {
        checkPerm('view', false, 'storage');

        require_once _base_ . '/lib/lib.form.php';
        $lang = Tangerine365Language::createInstance('faq');

        $idCategory = importVar('idCategory', true, 0);
        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));

        list($title, $descr) = sql_fetch_row(sql_query('
	SELECT title, description
	FROM ' . $GLOBALS['prefix_lms'] . "_faq_cat
	WHERE idCategory = '" . $idCategory . "'"));

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_FAQ'), 'faq')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=faq&amp;op=modfaqgui&amp;idCategory='
            . $idCategory . '&amp;back_url=' . $back_coded, $lang->def('_BACK'))

        . Form::openForm('faqform', 'index.php?modname=faq&amp;op=upfaqcat')
        . Form::openElementSpace()
        . Form::getHidden('idCategory', 'idCategory', $idCategory)
        . Form::getHidden('back_url', 'back_url', $back_coded)

        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $title)
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $descr)
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('addfaq', 'addfaq', $lang->def('_SAVE'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: upfaqcat
    function upfaqcat()
    {
        checkPerm('view', false, 'storage');
        useFilteredRequest(['title', 'description']);

        $idCategory = sanitizeInt($_REQUEST['idCategory'] ?? 0);
        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));


        $query_ins = "
            UPDATE {$GLOBALS['prefix_lms']}_faq_cat
            SET
                title = '" . ((trim(sanitizeData($_REQUEST['title'])) == '')
                ? sanitizeData(Lang::t('_NOTITLE', 'faq'))
                : sanitizeData($_REQUEST['title'])) . "',
                description = '" . sanitizeData($_REQUEST['description']) . "'
            WHERE idCategory = {$idCategory}
        ";
        if (!sql_query($query_ins)) {
            $GLOBALS['page']->add(getErrorUi(Lang::t('_OPERATION_FAILURECAT', 'faq', 'lms') . getBackUi('index.php?modname=faq&op=modfaqgui&idCategory='
                    . $idCategory . '&back_url=' . $back_coded, Lang::t('_BACK', 'faq', 'lms'))), 'content');

            return;
        }

        Events::trigger('core.logger.activitylog', [
            'action' => 'FAQ Category Update',
            'details' => "FAQ Category Updated: <br>" .
                        "ID: ".(int) $_REQUEST['idCategory']." <br>".
                        "Name: ". sanitizeData(trim($_REQUEST['title'])),
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);

        require_once _lms_ . '/class.module/track.object.php';
        Track_Object::updateObjectTitle($_REQUEST['idCategory'], 'faq', ((trim($_REQUEST['title']) == '') ? Lang::t('_NOTITLE', 'faq') : $_REQUEST['title']));

        Util::jump_to('index.php?modname=faq&op=modfaqgui&idCategory=' . (int) $_REQUEST['idCategory'] . '&back_url=' . $back_coded);
    }

    // XXX: movefaq
    function movefaq($direction)
    {
        checkPerm('view', false, 'storage');

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));
        $idFaq = filter_input(INPUT_GET, 'idFaq', FILTER_SANITIZE_NUMBER_INT);
        $idFaq = (int) $idFaq;

        list($idCategory, $seq) = sql_fetch_row(sql_query("
            SELECT idCategory, sequence
            FROM {$GLOBALS['prefix_lms']}_faq
            WHERE idFaq = {$idFaq}
        "));

        $idCategory = (int) $idCategory;
        $seq = (int) $seq;

        if ($direction === 'up' && $seq > 0) {
            sql_query("
                UPDATE {$GLOBALS['prefix_lms']}_faq
                SET sequence = {$seq}
                WHERE idCategory = {$idCategory}
                AND sequence = " . ($seq - 1)
            );
            sql_query("
                UPDATE {$GLOBALS['prefix_lms']}_faq
                SET sequence = sequence - 1
                WHERE idFaq = {$idFaq}
            ");
        }
        if ($direction === 'down') {
            sql_query("
                UPDATE {$GLOBALS['prefix_lms']}_faq
                SET sequence = {$seq}
                WHERE idCategory = {$idCategory}
                AND sequence = " . ($seq + 1)
            );

            sql_query("
                UPDATE {$GLOBALS['prefix_lms']}_faq
                SET sequence = " . ($seq + 1) . "
                WHERE idFaq = {$idFaq}
            ");
        }
        \Tangerine365\lib\Audit\AuditLog::recordLearningObject('FAQ Reorder', 'FAQ moved ' . $direction . ' in FAQ category', 'learning_object.moved', 'faq', $idCategory, null, ['context' => ['FAQ ID' => $idFaq]]);
        Util::jump_to("index.php?modname=faq&op=modfaqgui&idCategory={$idCategory}&back_url={$back_coded}");
    }

    // XXX: fixsequence
    function fixsequence()
    {
        checkPerm('view', false, 'storage');

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));
        $idCategory = filter_input(INPUT_GET, 'idCategory', FILTER_SANITIZE_NUMBER_INT);
        $idCategory = (int) $idCategory;

        $result = sql_query("
        SELECT idFaq
            FROM {$GLOBALS['prefix_lms']}_faq
        WHERE idCategory = {$idCategory}
        ORDER BY sequence");

        $i = 1;
        while (list($idFaq) = sql_fetch_row($result)) {
            $idFaq = (int) $idFaq;
            sql_query("
                UPDATE {$GLOBALS['prefix_lms']}_faq
                SET sequence = {$i}
                WHERE idFaq = {$idFaq}
            ");
            $i++;
        }

        Util::jump_to("index.php?modname=faq&op=modfaqgui&idCategory={$idCategory}&back_url={$back_coded}");
    }

    // XXX: newfaq
    function newfaq()
    {
        checkPerm('view', false, 'storage');

        require_once _base_ . '/lib/lib.form.php';
        $lang = Tangerine365Language::createInstance('faq');

        $idCategory = importVar('idCategory', true, 0);
        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_FAQ'), 'faq')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=faq&op=modfaqgui&idCategory='
            . $idCategory . '&back_url=' . $back_coded, $lang->def('_BACK'))

        . Form::openForm('faqform', 'index.php?modname=faq&amp;op=insfaq')
        . Form::openElementSpace()
        . Form::getHidden('idCategory', 'idCategory', $idCategory)
        . Form::getHidden('back_url', 'back_url', $back_coded)

        . Form::getTextfield($lang->def('_QUESTION'), 'question', 'question', 255, '', '', '', '', 'placeholder="' . $lang->def('_QUESTION') . '"')
        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, '', '', '', '', 'placeholder="' . $lang->def('_TITLE') . '"')

        . Form::getSimpleTextarea($lang->def('_KEYWORD'), 'keyword', 'keyword', '', false, false, false, 5, 22, '', null, 'placeholder="' . $lang->def('_KEYWORD') . '"' )

        . Form::getTextarea($lang->def('_ANSWER'), 'answer', 'answer')

        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('addsinglefaq', 'addsinglefaq', $lang->def('_INSERT'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: insfaq
    function insfaq()
    {
        checkPerm('view', false, 'storage');
        useFilteredRequest(['question', 'title', 'keyword', 'answer']);

        $idCategory = importVar('idCategory', true, 0);
        $back_url = urldecode(importVar('back_url'));
        $back_coded = htmlentities(urlencode($back_url));

        list($seq) = sql_fetch_row(sql_query('
	SELECT MAX(sequence)
	FROM ' . $GLOBALS['prefix_lms'] . "_faq
	WHERE idCategory = '" . $idCategory . "'"));

        $query_ins = '
        INSERT INTO ' . $GLOBALS['prefix_lms'] . "_faq
        (idCategory, question, title, keyword, answer, sequence)
        VALUES
        ('" . $idCategory . "',
        '" . sanitizeData($_REQUEST['question']) . "',
        '" . sanitizeData($_REQUEST['title']) . "',
        '" . sanitizeData($_REQUEST['keyword']) . "',
        '" . sanitizeData($_REQUEST['answer']) . "',
        '" . ($seq + 1) . "')";

        if (!sql_query($query_ins)) {
            $GLOBALS['page']->add(getErrorUi(def('_OPERATION_FAILURE', 'faq') . getBackUi('index.php?modname=faq&op=modfaqgui&idCategory='
            . $idCategory . '&back_url=' . $back_coded, Lang::t('_BACK'))), 'content');

            return;
        }
        Events::trigger('core.logger.activitylog', [
            'action' => 'FAQ Creation',
            'details' => "New FAQ Created: <br>" .
                        "FAQ ID: $idCategory <br>".
                        "FAQ Name: ". sanitizeData(trim($_REQUEST['title'])),
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);
        Util::jump_to('index.php?modname=faq&op=modfaqgui&idCategory=' . $idCategory . '&back_url=' . $back_coded);
    }

    // XXX: modfaq
    function modfaq()
    {
        checkPerm('view', false, 'storage');

        require_once _base_ . '/lib/lib.form.php';
        $lang = Tangerine365Language::createInstance('faq');

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));

        $idFaq = filter_input(INPUT_GET, 'idFaq', FILTER_SANITIZE_NUMBER_INT);
        $idFaq = (int) $idFaq;

        list($idCategory, $question, $title, $keyword, $answer) =
            sql_fetch_row(sql_query("
                SELECT idCategory, question, title, keyword, answer
                FROM {$GLOBALS['prefix_lms']}_faq
                WHERE idFaq = {$idFaq}
            "));

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_FAQ'), 'faq')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=faq&op=modfaqgui&idCategory='
            . $idCategory . '&back_url=' . $back_coded, $lang->def('_BACK'))

        . Form::openForm('faqform', 'index.php?modname=faq&amp;op=upfaq')
        . Form::openElementSpace()
        . Form::getHidden('idFaq', 'idFaq', $_GET['idFaq'])
        . Form::getHidden('back_url', 'back_url', $back_coded)

        . Form::getTextfield($lang->def('_QUESTION'), 'question', 'question', 255, stripslashes($question))
        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, stripslashes($title))

        . Form::getSimpleTextarea($lang->def('_KEYWORD'), 'keyword', 'keyword', stripslashes($keyword))

        . Form::getTextarea($lang->def('_ANSWER'), 'answer', 'answer', stripslashes($answer))

        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('addsinglefaq', 'addsinglefaq', $lang->def('_SAVE'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    // XXX: upfaq
    function upfaq()
    {
        checkPerm('view', false, 'storage');

        $back_url = urldecode($_POST['back_url']);
        $back_coded = htmlentities(urlencode($back_url));

        $idFaq = sanitizeInt($_POST['idFaq'] ?? null);

        list($idCategory) = sql_fetch_row(sql_query("
            SELECT idCategory
            FROM {$GLOBALS['prefix_lms']}_faq
            WHERE idFaq = {$idFaq}
        "));

        $query_ins = "
            UPDATE {$GLOBALS['prefix_lms']}_faq
            SET
                question = '" . sanitizeData($_POST['question']) . "',
                title = '" . sanitizeData($_POST['title']) . "',
                keyword = '" . sanitizeData($_POST['keyword']) . "',
                answer = '" . sanitizeData($_POST['answer']) . "'
            WHERE idFaq = {$idFaq}
        ";
        if (!sql_query($query_ins)) {
            $GLOBALS['page']->add(getErrorUi(def('_OPERATION_FAILURE', 'faq') . getBackUi('index.php?modname=faq&op=modfaqgui&idCategory='
            . $idCategory . '&back_url=' . $back_coded, Lang::t('_BACK'))), 'content');

            return;
        }

        Events::trigger('core.logger.activitylog', [
            'action' => 'FAQ Update',
            'details' => "FAQ Updated: <br>" .
                        "ID: $idCategory <br>".
                        "Name: ". sanitizeData(trim($_POST['title'])),
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);
        Util::jump_to('index.php?modname=faq&op=modfaqgui&idCategory=' . $idCategory . '&back_url=' . $back_coded);
    }

    // XXX: delfaq
    function delfaq()
    {
        checkPerm('view', false, 'storage');
        $lang = Tangerine365Language::createInstance('faq');

        $back_url = urldecode($_GET['back_url']);
        $back_coded = htmlentities(urlencode($back_url));

        $idFaq = filter_input(INPUT_GET, 'idFaq', FILTER_SANITIZE_NUMBER_INT);
        $idFaq = (int) $idFaq;

        $GLOBALS['page']->add(getTitleArea($lang->def('_SECT_FAQ'), 'faq'), 'content');
        if (isset($_GET['confirm'])) {
            list($idCategory, $seq) = sql_fetch_row(sql_query("
            SELECT idCategory, sequence
            FROM {$GLOBALS['prefix_lms']}_faq
            WHERE idFaq = {$idFaq}
        "));

            if (!sql_query("
                DELETE FROM {$GLOBALS['prefix_lms']}_faq
                WHERE idFaq = {$idFaq}
            ")) {
                $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILUREFAQ') . getBackUi('index.php?modname=faq&op=modfaqgui&idCategory='
                . $idCategory . '&back_url=' . $back_coded, $lang->def('_BACK'))), 'content');

                return;
            }
            sql_query("
            UPDATE {$GLOBALS['prefix_lms']}_faq
            SET sequence = sequence - 1
            WHERE sequence > {$seq}
        ");

        Events::trigger('core.logger.activitylog', [
            'action' => 'FAQ Deletion',
            'details' => "FAQ Deleted: <br>" .
                        "FAQ ID: $idCategory <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
        ]);

            Util::jump_to('index.php?modname=faq&op=modfaqgui&idCategory=' . $idCategory . '&back_url=' . $back_coded);
        } else {
            $idFaq = isset($_GET['idFaq']) ? (int) $_GET['idFaq'] : 0;
            $query = "
                SELECT idCategory, question, answer
                FROM {$GLOBALS['prefix_lms']}_faq
                WHERE idFaq = {$idFaq}";

            list($idCategory, $question, $answer) = sql_fetch_row(sql_query($query));


            $GLOBALS['page']->add(
            '<div class="std_block">'
            . getDeleteUi($lang->def('_AREYOUSURE'),
                            '<span>' . $lang->def('_QUESTION') . ' : </span>' . $question . '<br />'
                                . '<span>' . $lang->def('_ANSWER') . ' : </span>' . $answer,
                            true,
                            'index.php?modname=faq&amp;op=delfaq&amp;idFaq=' . $_GET['idFaq'] . '&amp;back_url=' . $back_coded . '&amp;confirm=1',
                            'index.php?modname=faq&amp;op=modfaqgui&amp;idCategory=' . $idCategory . '&amp;back_url=' . $back_coded . '">')
            . '</div>'
            . '</div>', 'content');
        }
    }

    // XXX: switch
    if (isset($GLOBALS['op'])) {
        switch ($GLOBALS['op']) {
    case 'modfaqgui':
        $idCategory = importVar('idCategory', true, 0);
        $back_url = importVar('back_url');

        $object_faq = createLO('faq', $idCategory);
        $object_faq->edit($idCategory, urldecode($back_url));
     break;
    //add category
    case 'addfaqcat':
        addfaqcat();
     break;
    case 'insfaqcat':
        insfaqcat();
     break;
    //mod category
    case 'modfaqcat':
        modfaqcat();
     break;
    case 'upfaqcat':
        upfaqcat();
     break;
    //mod
    case 'movedown':
        movefaq('down');
     break;
    case 'moveup':
        movefaq('up');
     break;
    case 'fixsequence':
        fixsequence();
     break;
    //add faq
    case 'newfaq':
        newfaq();
     break;
    case 'insfaq':
        insfaq();
     break;
    //mod faq
    case 'modfaq':
        modfaq();
     break;
    case 'upfaq':
        upfaq();
     break;
    //del faq
    case 'delfaq':
        delfaq();
     break;
}
    }
}
