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
    function play($object_faq, $id_param)
    {
        !checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage');

        require_once _base_ . '/lib/lib.form.php';
        require_once _lms_ . '/lib/lib.param.php';

        $lang = Tangerine365Language::createInstance('faq');

        $idCategory = $object_faq->getId();
        $mode = importVar('mode', false, 'faq');
        $back_coded = htmlentities(urlencode($object_faq->back_url));

        // Fix Vulnerability CVE-2022-41679
        $back_filtered = Tangerine365\lib\Get::filter($object_faq->back_url, DOTY_URL);

        $search = importVar('search');
        if (isset($_POST['empty'])) {
            $search = '';
        }

        $idReference = getLOParam($id_param, 'idReference');
        $link = 'index.php?modname=faq&amp;op=play&amp;idCategory=' . $idCategory
        . '&amp;id_param=' . $id_param . '&amp;back_url=' . $back_coded;

        // NOTE: Track only if $idReference is present
        if ($idReference !== false) {
            require_once _lms_ . '/class.module/track.faq.php';
            list($exist, $idTrack) = Track_Faq::getIdTrack($idReference, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idCategory, true);
            if ($exist) {
                $ti = new Track_Faq($idTrack);
                $ti->setDate(date('Y-m-d H:i:s'));
                $ti->status = 'completed';
                $ti->update();
            } else {
                $ti = new Track_Faq(false);
                $ti->createTrack($idReference, $idTrack, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), date('Y-m-d H:i:s'), 'completed', 'faq');
            }
        }

        list($title) = sql_fetch_row(sql_query('
	SELECT title 
	FROM ' . $GLOBALS['prefix_lms'] . "_faq_cat 
	WHERE idCategory = '" . (int) $idCategory . "'"));

        if (use1GovBranding()) {
            // 1Gov: the same FAQ (questions in sequence, or browsed by keyword), search and links, in the course's
            // visual language (lib.lo_ui.php). Tracking above is unchanged.
            require_once _lms_ . '/lib/lib.lo_ui.php';
            $back = Util::str_replace_once('&', '&amp;', $back_filtered);
            $help = $mode == 'help';
            $out = ogLoOpen('FAQ', 'circle-help', $title, $back)
                . '<nav class="og-segmented og-lo__modes" aria-label="FAQ view">'
                . '<a href="' . $link . '&amp;mode=faq"' . (!$help ? ' class="is-active" aria-current="page"' : '') . '>Questions</a>'
                . '<a href="' . $link . '&amp;mode=help"' . ($help ? ' class="is-active" aria-current="page"' : '') . '>Keywords</a>'
                . '</nav>';
            $hidden = ['idCategory' => $idCategory, 'id_param' => $id_param, 'back_url' => $back_coded];
            if ($help) {
                $link .= '&amp;mode=help';
                $letter = importVar('letter', true, '');
                $search = urldecode(importVar('search'));
                $searching = $search != '' && !isset($_POST['empty']);
                $res = sql_query('SELECT keyword FROM ' . $GLOBALS['prefix_lms'] . "_faq WHERE idCategory = '" . (int) $idCategory . "'"
                    . ($searching ? " AND ( question LIKE '%" . sql_escape_string($search) . "%' OR answer LIKE '%" . sql_escape_string($search) . "%' ) " : ''));
                $keyword_help = [];
                while (list($keyword) = sql_fetch_row($res)) {
                    foreach (explode(',', (string) $keyword) as $value) {
                        $value = trim($value);
                        if ($value !== '' && ($letter == 0 || substr($value, 0, 1) == chr($letter))) {
                            $keyword_help[$value] = ($keyword_help[$value] ?? 0) + 1;
                        }
                    }
                }
                ksort($keyword_help);
                $word = isset($_GET['word']) ? (string) $_GET['word'] : '';
                $out .= ogLoSearch('faq_play', 'index.php?modname=faq&amp;op=play', $hidden + ['mode' => 'help'], $searching ? $search : '', 'Search questions and answers')
                    . ogLoLetters(static fn ($c) => $link . '&amp;letter=' . $c, $letter, $link)
                    . '<div class="og-lo__split"><div class="og-lo__index"><h3 class="og-lo__index-title">Keywords <span class="og-count">' . count($keyword_help) . '</span></h3>';
                if ($keyword_help) {
                    $out .= '<ul class="og-lo__index-list">';
                    foreach ($keyword_help as $key => $count) {
                        $active = $word !== '' && $word === (string) $key;
                        $out .= '<li><a class="og-lo__index-link' . ($active ? ' is-active' : '') . '"' . ($active ? ' aria-current="true"' : '')
                            . ' href="' . $link . '&amp;letter=' . (int) $letter . '&amp;search=' . urlencode($search) . '&amp;word=' . urlencode((string) $key) . '">'
                            . ogLoE($key) . ' <span class="og-lo__index-count">' . (int) $count . '</span></a></li>';
                    }
                    $out .= '</ul>';
                } else {
                    $out .= '<p class="og-lo__none">No keywords' . ($searching || $letter ? ' match this filter' : ' in this FAQ') . '.</p>';
                }
                $out .= '</div><div class="og-lo__detail">';
                if ($word !== '') {
                    $re = sql_query('SELECT title, answer FROM ' . $GLOBALS['prefix_lms'] . "_faq WHERE keyword LIKE '%" . sql_escape_string($word) . "%' AND idCategory = '" . (int) $idCategory . "' ORDER BY title");
                    while (list($q_title, $answer) = sql_fetch_row($re)) {
                        $out .= '<article class="og-lo__entry"><h3 class="og-lo__entry-title">' . ogLoE(strip_tags((string) $q_title)) . '</h3>'
                            . '<div class="og-lo__entry-body">' . ($searching ? ogLoHighlight((string) $answer, $search) : $answer) . '</div></article>';
                    }
                } else {
                    $out .= '<div class="og-empty og-empty--compact"><span class="og-empty__icon"><i data-lucide="mouse-pointer-click" aria-hidden="true"></i></span><p class="og-empty__text">Choose a keyword to read the answers that use it.</p></div>';
                }
                $out .= '</div></div>';
            } else {
                $searching = isset($_POST['search']) && !isset($_POST['empty']) && $search != '';
                $res = sql_query('SELECT question, answer FROM ' . $GLOBALS['prefix_lms'] . "_faq WHERE idCategory = '" . (int) $idCategory . "' "
                    . ($searching ? " AND ( question LIKE '%" . sql_escape_string($search) . "%' OR answer LIKE '%" . sql_escape_string($search) . "%' ) " : '')
                    . 'ORDER BY sequence');
                $out .= ogLoSearch('faq_play', 'index.php?modname=faq&amp;op=play', $hidden, $searching ? $search : '', 'Search questions and answers');
                $items = '';
                $n = 0;
                while (list($question, $answer) = sql_fetch_row($res)) {
                    ++$n;
                    $items .= '<details class="og-faq__item"' . ($searching || $n === 1 ? ' open' : '') . '><summary class="og-faq__question"><span>'
                        . ($searching ? ogLoHighlight(ogLoE(strip_tags((string) $question)), $search) : ogLoE(strip_tags((string) $question)))
                        . '</span></summary><div class="og-faq__answer">' . ($searching ? ogLoHighlight((string) $answer, $search) : $answer) . '</div></details>';
                }
                $out .= $n
                    ? '<p class="og-lo__count" aria-live="polite">' . $n . ' ' . ($n === 1 ? 'question' : 'questions') . ($searching ? ($n === 1 ? ' matches' : ' match') . ' your search' : '') . '</p><div class="og-faq">' . $items . '</div>'
                    : '<div class="og-empty og-empty--compact"><span class="og-empty__icon"><i data-lucide="circle-help" aria-hidden="true"></i></span><p class="og-empty__title">'
                        . ($searching ? 'No questions match your search' : 'No questions yet') . '</p><p class="og-empty__text">'
                        . ($searching ? 'Try another word or reset the search.' : 'This FAQ does not have any questions.') . '</p></div>';
            }
            $GLOBALS['page']->add($out . ogLoClose(), 'content');

            return;
        }

        //$GLOBALS['page']->add('<div id="top" class="std_block">', 'content');

        cout('<div class="yui-navset yui-navset-top tab_block">
			<ul class="yui-nav">
				<li class="first' . ($mode == 'faq' ? ' selected' : '') . '">
					<a href="' . $link . '&amp;mode=faq">
						<em>' . Lang::t('_SWITCH_TO_FAQ', 'faq') . '</em>
					</a>
				</li>
				<li' . ($mode == 'help' ? ' class="selected"' : '') . '>
					<a href="' . $link . '&amp;mode=help">
						<em>' . Lang::t('_SWITCH_TO_HELP', 'faq') . '</em>
					</a>
				</li>
			</ul>
			<div class="yui-content">', 'content');

        $GLOBALS['page']->add(
        getBackUi(Util::str_replace_once('&', '&amp;', $back_filtered), $lang->def('_BACK')));

        $GLOBALS['page']->add(
        '<b>' . $lang->def('_TITLE') . ' : ' . $title . '</b><br />'
        . '<br />', 'content');
        if ($mode == 'help') {
            $link .= '&amp;mode=help';
            $letter = importVar('letter', true, '');
            $search = urldecode(importVar('search'));

            // Display as help
            $textQuery = '
		SELECT keyword 
		FROM ' . $GLOBALS['prefix_lms'] . "_faq 
		WHERE idCategory = '" . importVar('idCategory', true) . "'";
            if ($search != '' && !isset($_POST['empty'])) {
                $textQuery .= " AND ( question LIKE '%" . sql_escape_string($search) . "%' OR answer LIKE '%" . sql_escape_string($search) . "%' ) ";
            }
            $result = sql_query($textQuery);

            $GLOBALS['page']->add(Form::openForm('glossary_play', 'index.php?modname=faq&amp;op=play')
            . Form::getOpenFieldset($lang->def('_FILTER'))
            . Form::getHidden('idCategory', 'idCategory', $idCategory)
            . Form::getHidden('id_param', 'id_param', $id_param)
            . Form::getHidden('back_url', 'back_url', $back_coded)
            . Form::getHidden('mode', 'mode', $mode)

            . Form::getTextfield($lang->def('_SEARCH'), 'search', 'search', 255,
                ($search != '' && !isset($_POST['empty']) ? $search : '')), 'content');
            $GLOBALS['page']->add('[ ', 'content');
            //letter selection
            for ($i = 97; $i < 123; ++$i) {
                if ($letter == $i) {
                    $GLOBALS['page']->add('<span class="text_bold">(', 'content');
                }
                $GLOBALS['page']->add('<a href="' . $link . '&amp;letter=' . $i . '">' . chr($i) . '</a>', 'content');

                if ($letter == $i) {
                    $GLOBALS['page']->add(')</span>', 'content');
                }
                if ($i < 122) {
                    $GLOBALS['page']->add('-', 'content');
                }
            }
            $GLOBALS['page']->add('&nbsp;]&nbsp;[&nbsp;', 'content');
            for ($i = 48; $i < 58; ++$i) {
                if ($letter == $i) {
                    $GLOBALS['page']->add('<span class="text_bold">(', 'content');
                }
                $GLOBALS['page']->add('<a href="' . $link . '&amp;letter=' . $i . '">' . chr($i) . '</a>', 'content');

                if ($letter == $i) {
                    $GLOBALS['page']->add(')</span>', 'content');
                }
                if ($i < 57) {
                    $GLOBALS['page']->add('-', 'content');
                }
            }
            $GLOBALS['page']->add(' ] ', 'content');

            $GLOBALS['page']->add(Form::getBreakRow()
            . Form::openButtonSpace()
            . Form::getButton('do_search', 'do_search', $lang->def('_SEARCH'))
            . Form::getButton('empty', 'empty', $lang->def('_RESET'))
            . Form::closeButtonSpace()
            . Form::getCloseFieldset()
            . Form::closeForm(), 'content');

            //analyze keyword
            $keyword_help = [];
            while (list($keyword) = sql_fetch_row($result)) {
                $keyword_split = explode(',', $keyword);
                if (is_array($keyword_split)) {
                    foreach ($keyword_split as $value) {
                        $value = trim($value);
                        if ($value != '') {
                            if ($letter == 0) {
                                if (isset($keyword_help[$value])) {
                                    ++$keyword_help[$value];
                                } else {
                                    $keyword_help[$value] = 1;
                                }
                            } elseif (substr($value, 0, 1) == chr($letter)) {
                                if (isset($keyword_help[$value])) {
                                    ++$keyword_help[$value];
                                } else {
                                    $keyword_help[$value] = 1;
                                }
                            }
                        }
                    }
                }
            }
            ksort($keyword_help);
            reset($keyword_help);
            $GLOBALS['page']->add('<div class="yui-gf">'
            . '<div class="yui-u first" >'
            . '<div class="boxinfo_title">' . $lang->def('_TERM') . '</div>'
            . '<div class="boxinfo_container">'
            . '<ul class="link_list">', 'content');
            foreach ($keyword_help as $key => $value) {
                $GLOBALS['page']->add('<li><a class="href_block" href="' . $link . '&amp;letter=' . $letter . '&amp;search='
                . urlencode($search) . '&amp;word=' . ($key) . '">'
                . $key . ' (' . $value . ')</a></li>', 'content');
            }
            $GLOBALS['page']->add('</ul>'
            . '</div></div>'
            . '<div class="yui-u">', 'content');
            if (isset($_GET['word'])) {
                $word = sql_escape_string(($_GET['word']));
                $idCategory = sanitizeInt($_GET['idCategory']);
                $reDef = sql_query('
			SELECT title, answer 
			FROM ' . $GLOBALS['prefix_lms'] . "_faq 
			WHERE keyword LIKE '%" . $word . "%' AND idCategory = '" . $idCategory . "'
			ORDER BY title");
                while (list($title, $answer) = sql_fetch_row($reDef)) {
                    $GLOBALS['page']->add('<div class="boxinfo_title">' . $title . '</div>'
                    . '<div class="boxinfo_container">'
                    . ($search == '' ? $answer :
                     preg_replace('/' . preg_quote($search, '/') . '/i', '<span class="highlight">$0</span>', $answer)) . '</div><br />', 'content');
                }
            }
            $GLOBALS['page']->add('</div>'
            . '<div class="nofloat"></div>'
            . '</div>', 'content');
        } else {
            // Display as faq
            $textQuery = '
		SELECT question, answer 
		FROM ' . $GLOBALS['prefix_lms'] . "_faq 
		WHERE idCategory = '" . (int) $idCategory . "' "
        . (isset($_POST['search']) && !isset($_POST['empty']) ?
            " AND ( question LIKE '%" . sql_escape_string($search) . "%' OR answer LIKE '%" . sql_escape_string($search) . "%' ) " : '')
        . 'ORDER BY sequence';
            $result = sql_query($textQuery);

            $GLOBALS['page']->add(Form::openForm('glossary_play', 'index.php?modname=faq&amp;op=play')
            . Form::getOpenFieldset($lang->def('_FILTER'))
            . Form::getHidden('idCategory', 'idCategory', $idCategory)
            . Form::getHidden('id_param', 'id_param', $id_param)
            . Form::getHidden('back_url', 'back_url', $back_coded)

            . Form::getTextfield($lang->def('_SEARCH'), 'search', 'search', 255,
                ($search != '' && !isset($_POST['empty']) ? $search : ''))

            . Form::getBreakRow()
            . Form::openButtonSpace()
            . Form::getButton('do_search', 'do_search', $lang->def('_SEARCH'))
            . Form::getButton('empty', 'empty', $lang->def('_RESET'))
            . Form::closeButtonSpace()
            . Form::getCloseFieldset()
            . Form::closeForm(), 'content');

            while (list($question, $answer) = sql_fetch_row($result)) {
                $GLOBALS['page']->add('<div class="boxinfo_title">'
                . ($search == '' ? $question :
                    preg_replace('/' . preg_quote($search, '/') . '/i', '<span class="highlight">$0</span>', $question))
                . '</div>'
                . '<div class="boxinfo_container">'
                . ($search == '' ? $answer :
                    preg_replace('/' . preg_quote($search, '/') . '/i', '<span class="highlight">$0</span>', $answer)) . '</div><br />', 'content');
            }
        }
        $GLOBALS['page']->add('<div class="align_center">'
        . '<a href="#top">'
            . '<img src="' . getPathImage() . 'standard/up_arrow.png" title="' . $lang->def('_BACKTOTOP') . '" />'
            . $lang->def('_BACKTOTOP')
        . '</a>'
        . getBackUi(Util::str_replace_once('&', '&amp;', $back_filtered), $lang->def('_BACK')), 'content');

        cout('<div class="nofloat"></div>
		</div><!-- yui content -->
		</div></div>', 'content');
    }
}
