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

require_once dirname(__FILE__) . '/learning.object.php';

class Learning_Htmlpage extends Learning_Object
{
    public $id;

    public $idAuthor;

    public $title;

    public $back_url;

    /**
     * function learning_Object()
     * class constructor.
     **/
    public function __construct($id = null)
    {
        parent::__construct($id);
        if ($id !== null) {
            $res = sql_query("SELECT author, title FROM %lms_htmlpage WHERE idPage = '" . $id . "'");
            if ($res && $this->db->num_rows($res) > 0) {
                list($this->idAuthor, $this->title) = $this->db->fetch_row($res);
                $this->isPhysicalObject = true;
            }
        }
    }

    public function getObjectType()
    {
        return 'htmlpage';
    }

    public function getParamInfo()
    {
        $params = parent::getParamInfo();

        return $params;
    }

    public function renderCustomSettings($arrParams, $form, $lang)
    {
        $out = parent::renderCustomSettings($arrParams, $form, $lang);

        return $out;
    }

    /**
     * function create( $back_url ).
     *
     * @param string $back_url contains the back url
     *
     * @return nothing
     *                 attach the id of the created object at the end of back_url with the name, in attach the result in create_result
     *
     * static
     **/
    public function create($back_url)
    {
        $this->back_url = $back_url;

        \Tangerine365\lib\Tangerine365::removeErrors();

        require_once _lms_ . '/modules/htmlpage/htmlpage.php';
        addpage($this);
    }

    /**
     * function edit.
     *
     * @param int    $id       contains the resource id
     * @param string $back_url contains the back url
     *
     * @return nothing
     *                 attach in back_url id_lo that is passed $id and attach edit_result with the result of operation in boolean format
     **/
    public function edit($id, $back_url)
    {
        $this->id = $id;
        $this->back_url = $back_url;

        \Tangerine365\lib\Tangerine365::removeErrors();

        require_once _lms_ . '/modules/htmlpage/htmlpage.php';
        modpage($this);
    }

    /**
     * function del.
     *
     * @param int    $id       contains the resource id
     * @param string $back_url contains the back url (not used yet)
     *
     * @return false if fail, else return the id lo
     **/
    public function del($id, $back_url = null)
    {
        // the admin area (course deletion) already checked the admin's permissions
        if (!defined('CORE')) {
            checkPerm('view', false, 'storage');
        }

        \Tangerine365\lib\Tangerine365::removeErrors();

        $delete_query = '
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_htmlpage
		WHERE idPage = '" . $id . "'";
        if (!sql_query($delete_query)) {
            \Tangerine365\lib\Tangerine365::addError(Lang::t('_OPERATION_FAILURE', 'htmlpage'));

            return false;
        }
        $delete_query = '
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_htmlpage_attachment
		WHERE idpage = '" . $id . "'";
        if (!sql_query($delete_query)) {
            \Tangerine365\lib\Tangerine365::addError(Lang::t('_OPERATION_FAILURE', 'htmlpage'));

            return false;
        }

        return $id;
    }

    /**
     * function copy( $id, $back_url ).
     *
     * @param int    $id       contains the resource id
     * @param string $back_url contain the back url (not used yet)
     *
     * @return int $id if success FALSE if fail
     **/
    public function copy($id, $back_url = null)
    {
        //find source info
        list($title, $textof, $author) = sql_fetch_row(sql_query('
		SELECT title, textof, author
		FROM ' . $GLOBALS['prefix_lms'] . "_htmlpage
		WHERE idPage = '" . (int) $id . "'"));

        //insert new item
        $insertQuery =
        "INSERT INTO " . $GLOBALS['prefix_lms'] . "_htmlpage (title,textof,author)
        VALUES(
            '" . sql_escape_string($title) . "',
            '" . sql_escape_string($textof) . "',
            '" . $author . "'
        )";
        if (!sql_query($insertQuery)) {
            return false;
        }
        list($idPage) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

        return $idPage;
    }

    /**
     * function play( $id, $id_param, $back_url ).
     *
     * @param int    $id       contains the resource id
     * @param int    $id_param contains the id needed for params retriving
     * @param string $back_url contain the back url
     *
     * @return nothing return
     **/
    public function play($id, $id_param, $back_url)
    {
        //-kb-play-// if(!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) die("You can't access");

        $this->id = $id;
        $this->back_url = $back_url;

        $this->checkObjPerm();

        list($title, $textof) = sql_fetch_row(sql_query('
		SELECT title, textof
		FROM ' . $GLOBALS['prefix_lms'] . "_htmlpage
		WHERE idPage = '" . (int) $id . "'"));

        // recuper gli allegati
        $path = '/appLms/htmlpages/';
        $query = 'SELECT * FROM %lms_htmlpage_attachment WHERE idpage = ' . $id;
        $res = sql_query($query);
        $attachments = [];
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $attachments[] = [
                    'id' => $row['id'],
                    'title' => $row['title'],
                    'file' => $GLOBALS['where_files_relative'] . $path . $row['file'],
                ];
            }
        }

        require_once _lms_ . '/lib/lib.param.php';
        $idReference = getLOParam($id_param, 'idReference');
        // NOTE: Track only if $idReference is present
        if ($idReference !== false) {
            require_once _lms_ . '/class.module/track.htmlpage.php';
            list($exist, $idTrack) = Track_Htmlpage::getIdTrack($idReference, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $this->id, true);
            if ($exist) {
                $ti = new Track_Htmlpage($idTrack);
                $ti->setDate(date('Y-m-d H:i:s'));
                if($ti->status !== 'completed'){
                    $ti->status = 'in-progress';
                }
                $ti->update();
            } else {
                $ti = new Track_Htmlpage(false);
                $ti->createTrack($idReference, $idTrack, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), date('Y-m-d H:i:s'), 'in-progress', 'htmlpage');
            }
        }

        if (use1GovBranding()) {
            // 1Gov: the same page, attachments and completion step (htmlpage.js relies on #scrollableContent,
            // #agreeCheckbox and #markAsCompleted, kept as they are), without the "<< Back" links and bare title
            require_once _lms_ . '/lib/lib.lo_ui.php';
            $back = str_replace('&', '&amp;', $this->back_url);
            $out = ogLoOpen('Page', 'file-text', $title, $back)
                . '<div class="og-lo__content textof" id="scrollableContent">' . $textof . '</div>';
            if ($attachments) {
                $out .= '<div class="og-lo__attachments"><h3 class="og-lo__index-title">' . Lang::t('_ATTACH_TITLE', 'htmlpage', 'lms') . ' <span class="og-count">' . count($attachments) . '</span></h3><ul>';
                foreach ($attachments as $attachment) {
                    $out .= '<li><a id="' . (int) $attachment['id'] . '" href="' . ogLoE($attachment['file']) . '" target="_blank" rel="noopener"><i data-lucide="paperclip" aria-hidden="true"></i> ' . ogLoE($attachment['title']) . '</a></li>';
                }
                $out .= '</ul></div>';
            }
            $out .= '<div class="og-lo__complete">'
                . '<label class="og-lo__confirm"><input type="checkbox" id="agreeCheckbox"> <span>I confirm I have completed the required material. I understand that falsely claiming completion may result in penalties or other consequences as outlined by organizational policies.</span></label>'
                . '<a class="btn btn-primary disabled" href="index.php?modname=organization&amp;op=mark_item_as_completed&amp;id_item=' . (int) $idReference . '" id="markAsCompleted"><i data-lucide="circle-check" aria-hidden="true"></i> Mark as Completed</a>'
                . '</div>' . ogLoClose();
            $GLOBALS['page']->add($out, 'content');
            Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/htmlpage/htmlpage.js', true, true);

            return;
        }

        $atts = '';
        foreach ($attachments as $attachment) {
            $atts .= '<a id="' . $attachment['id'] . '" href="' . $attachment['file'] . '" target="_blank">' . $attachment['title'] . '</a><br/>';
        }

        $GLOBALS['page']->add('<div id="top" class="std_block">'
            . getBackUi(str_replace('&', '&amp;', $this->back_url), Lang::t('_BACK'))
            . '<div class="title">' . $title . '</div>'
            . '<div class="textof" id="scrollableContent">' . $textof, 'content');

        if ($atts != '') {
            $GLOBALS['page']->add('<br/><br/></div><div class="attach">' . Lang::t('_ATTACH_TITLE', 'htmlpage', 'lms') . '<br/>' . $atts . '</div>', 'content');
        } else {
            $GLOBALS['page']->add('</div>', 'content');
        }

        $GLOBALS['page']->add('<label class="mt-5">
            <input type="checkbox" id="agreeCheckbox" class="me-3">
            I confirm I have completed the required material. I understand that falsely claiming completion may result in penalties or other consequences as outlined by organizational policies.
        </label>
        <br>
        <a class="forma-button disabled" href="index.php?modname=organization&op=mark_item_as_completed&id_item='.$idReference.'" id="markAsCompleted">Mark as Completed</a>','content');

        $GLOBALS['page']->add('<br /><br />'
            /*.'<a href="#top" title="'. Lang::t('_BACKTOTOP', 'htmlpage', 'lms').'">'
                .'<img src="'.getPathImage().'standard/upcheck.gif" alt="'. Lang::t('_BACKTOTOP', 'htmlpage', 'lms').'" />'
                . Lang::t('_BACKTOTOP', 'htmlpage', 'lms').'</a>'*/
            . getBackUi(str_replace('&', '&amp;', $this->back_url), Lang::t('_BACK'))
            . '</div>', 'content');

            Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/htmlpage/htmlpage.js', true, true);
    }

    /**
     * function import( $source, $back_url ) NOT IMPLEMENTED YET.
     *
     * @param string $source contains the filename
     *
     * @return bool TRUE if success FALSE if fail
     *              if operation success attach the new id at the back url with the name id_lo
     **/
    public function import($source, $back_url)
    {
    }

    /**
     * function export( $id, $format, $back_url ) NOT IMPLEMENTED YET.
     *
     * @param string $id       contain resource id
     * @param string $format   contain output format
     * @param string $back_url contain the back url
     *
     * @return bool TRUE if success FALSE if fail
     **/
    public function export($id, $format, $back_url)
    {
    }

    /**
     * function search( $key ).
     *
     * @param string $key contains the keyword to search
     *
     * @return array with results found
     **/
    public function search($key)
    {
        $output = false;
        $query = "SELECT * FROM %lms_htmlpage WHERE title LIKE '%" . $key . "%' ORDER BY title";
        $res = sql_query($query);
        $results = [];
        if ($res) {
            $output = [];
            while ($row = $this->db->fetch_obj($res)) {
                $output[] = [
                    'id' => $row->idPage,
                    'title' => $row->title,
                    'description' => '',
                ];
            }
        }

        return $output;
    }

    public function markAsComplete($idResource, $idParams, $back_url){
        require_once _lms_ . '/lib/lib.param.php';
        $idReference = getLOParam($idParams, 'idReference');
        // NOTE: Track only if $idReference is present
        if ($idReference !== false) {
            require_once _lms_ . '/class.module/track.htmlpage.php';
            list($exist, $idTrack) = Track_Htmlpage::getIdTrack($idReference, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $this->id, true);
            if ($exist) {
                $ti = new Track_Htmlpage($idTrack);
                $ti->status = 'completed';
                $ti->update();
            } else {
                $ti = new Track_Htmlpage(false);
                $ti->createTrack($idReference, $idTrack, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), date('Y-m-d H:i:s'), 'completed', 'htmlpage');
            }
        }
        Util::jump_to($back_url);
    }
}
