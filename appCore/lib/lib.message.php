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

use Tangerine365\lib\Helpers\HelperTool;
use Tangerine365\lib\Interfaces\Accessible;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

define('_MESSAGE_UNREADED', 0);
define('_MESSAGE_READED', 1);
define('_MESSAGE_MY', 2);
define('_MESSAGE_VALID', 0);
define('_OPERATION_SUCCESSFUL', 1);

// ----------------------------------------------------------------------------

class MessageModule implements Accessible
{
    protected $db;
    protected $mvc_urls;
    protected $session;

    public function __construct($mvc = false)
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->mvc_urls = (bool) $mvc;
        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    }

    // private functions
    private function decodePriority($prio)
    {
        switch ($prio) {
            case 5:
                $img_priority = 'veryimportant.png';
                $text_priority = Lang::t('_VERYHIGH', 'message');
                $color_priority = 'danger'; // added 15/03/2016
                break;
            case 4:
                $img_priority = 'important.png';
                $text_priority = Lang::t('_HIGH', 'message');
                $color_priority = 'warning'; // added 15/03/2016
                break;
            case 3:
                $img_priority = 'notimportant.png';
                $text_priority = Lang::t('_NORMAL', 'message');
                $color_priority = 'success'; // added 15/03/2016
                break;
            case 2:
                $img_priority = 'lowmessage.png';
                $text_priority = Lang::t('_LOW', 'message');
                $color_priority = 'info'; // added 15/03/2016
                break;
            case 1:
                $img_priority = 'verylowmessage.png';
                $text_priority = Lang::t('_VERYLOW', 'message');
                $color_priority = 'info'; // added 15/03/2016
                break;
            default:
                $img_priority = 'notimportant.png';
                $text_priority = Lang::t('_NORMAL', 'message');
                $color_priority = 'success'; // added 15/03/2016
                break;
        }

        return [$img_priority, $text_priority, $color_priority];
    }

    // 1Gov mailbox ------------------------------------------------------
    // 1Gov renders the same data, routes and form fields through
    // appLms/views/message/message_mailbox.html.twig; other clients keep the markup below.

    private function isOneGovMailbox(): bool
    {
        return $this->mvc_urls && class_exists('Layout') && Layout::useNewUi();
    }

    private function isMessageAdmin(): bool
    {
        return in_array(
            \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId(),
            [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN]
        );
    }

    private function renderMailbox(string $folder, array $data): void
    {
        $unread = 0;
        $re = sql_query(getQUery('MessageModule', 'getCountUnreaded', [
            'id_user' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
        ]));
        while ($re && ($row = sql_fetch_row($re))) {
            $unread += (int) $row[1];
        }

        $data += [
            'folder' => $folder,
            'inbox_url' => 'index.php?r=message/show',
            'sent_url' => 'index.php?r=message/outbox',
            // composing stays an admin action, as in the list markup below
            'compose_url' => $this->isMessageAdmin() ? 'index.php?r=adm/userselector/show&instance=message&tab_filters[]=user' : null,
            'unread' => $unread,
            'result' => Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, ''),
        ];

        cout(\Tangerine365\appCore\Template\TwigManager::getInstance()->render(
            'message_mailbox.html.twig',
            $data,
            _lms_ . '/views/message'
        ), 'content');
    }

    /** Plain text of a stored (entity-encoded, HTML) title or body, optionally cut to $length characters. */
    private function mailText($html, int $length = 0): string
    {
        $text = str_replace(['<br', '</p>', '</div>', '</li>'], [' <br', ' </p>', ' </div>', ' </li>'], (string) $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        if ($length > 0 && mb_strlen($text) > $length) {
            $text = rtrim(mb_substr($text, 0, $length)) . '…';
        }

        return $text;
    }

    private function mailDate($posted): array
    {
        return ['short' => Format::date($posted, 'date'), 'full' => Format::date($posted)];
    }

    private function mailUserName($user_info, $acl_man): string
    {
        $name = trim($user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME]);

        return html_entity_decode($name !== '' ? $name : $acl_man->relativeId($user_info[ACL_INFO_USERID]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    //operations functions

    public function saveMessageAttach($attach)
    {
        require_once _base_ . '/lib/lib.upload.php';

        $path = _PATH_MESSAGE;
        $file = '';
        sl_open_fileoperations();
        if (isset($attach['tmp_name']['attach']) && $attach['tmp_name']['attach'] != '') {
            $file = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . '_' . mt_rand(0, 100) . '_' . time() . '_' . $attach['name']['attach'];
            $strategy = UploadStrategyFactory::getStrategy();
            $uploadResult = $strategy->upload($attach['tmp_name']['attach'], $path . $file);
            if(!$uploadResult['success']){
                $error = 1;
                $file = '';
            }

        }
        sl_close_fileoperations();
        if (!$error) {
            return $file;
        }

        return false;
    }

    public function deleteAttach($attach)
    {
        require_once _base_ . '/lib/lib.upload.php';

        $path = _PATH_MESSAGE;
        sl_open_fileoperations();
        $re = sl_unlink($path . $attach);
        sl_close_fileoperations();

        return $re;
    }

    public function message(){
        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_STRING, 'inbox');
        if ($active_tab != 'inbox' && $active_tab != 'outbox') {
            $active_tab = 'inbox';
        }

        switch($active_tab){
            case 'outbox':
                $this->getOutbox();
                break;
            default:
                $this->getInbox();

        }

    }
    public function message_old()
    {
        //checkPerm('view');
        require_once _base_ . '/lib/lib.tab.php';
        require_once _lms_ . '/lib/lib.course.php';

        //YuiLib::load('tabview');
        $send_perm = true; //checkPerm('send_all', true) || checkPerm('send_upper', true);

        $output = '';

        $um = UrlManager::getInstance('message');

        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_STRING, 'inbox');
        if ($active_tab != 'inbox' && $active_tab != 'outbox') {
            $active_tab = 'inbox';
        }

        $form_url = $this->mvc_urls ? 'index.php?r=message/show' : $um->getUrl();
        //$output .= Form::openForm('tab_advice', $form_url);

        $course_man = new Man_Course();
        $all_value = [0 => Lang::t('_ALL_COURSES')];
        $all_courses = $course_man->getUserCourses(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_value = $all_value + $all_courses;

        $_filter_inbox = Tangerine365\lib\Get::req('msg_course_filter_inbox', DOTY_INT, 0);
        $_filter_outbox = Tangerine365\lib\Get::req('msg_course_filter_outbox', DOTY_INT, 0);

        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if ($_filter_inbox == '') {
            if (isset($idCourse)) {
                $_filter_inbox = $idCourse;
            } else {
                $_filter_inbox = 0;
            }
        }

        if ($_filter_outbox == '') {
            if (isset($idCourse)) {
                $_filter_outbox = $idCourse;
            } else {
                $_filter_outbox = 0;
            }
        }

        if (count($all_value) > 0) {
            $form_filter_inbox =
                Form::getLineDropdown('form_line_l pull-right',
                                        // 'label_padded',
                                        // Lang::t('_FILTER'),
                                        '',
                                        '',
                                        'dropdown_nowh',
                                        'msg_course_filter_inbox',
                                        'msg_course_filter_inbox',
                                        $all_value,
                                        $_filter_inbox,
                                        ' onchange="form.submit();"',
                                        '',//' '.Form::getButton( 'refresh_msg_filter', 'refresh_msg_filter', Lang::t('_REFRESH'), 'button_nowh' ),
                                        '')
                . Form::getHidden('msg_course_filter_outbox', 'msg_course_filter_outbox', $_filter_outbox)
                . Form::getBreakRow();
            $form_filter_outbox =
                Form::getLineDropdown('form_line_l pull-right',
                                        // 'label_padded',
                                        // Lang::t('_FILTER'),
                                        '',
                                        '',
                                        'dropdown_nowh',
                                        'msg_course_filter_outbox',
                                        'msg_course_filter_outbox',
                                        $all_value,
                                        $_filter_outbox,
                                        ' onchange="form.submit();"',
                                        '',//' '.Form::getButton( 'refresh_msg_filter', 'refresh_msg_filter', Lang::t('_REFRESH'), 'button_nowh' ),
                                        '')
                . Form::getHidden('msg_course_filter_inbox', 'msg_course_filter_inbox', $_filter_inbox)
                . Form::getBreakRow();
        } else {
            $form_filter_inbox = $form_filter_outbox =
                Form::getHidden('msg_course_filter_outbox', 'msg_course_filter_outbox', 0)
                . Form::getHidden('msg_course_filter_inbox', 'msg_course_filter_inbox', 0);
        }

        $output .= '
			<div class="std_block">
				<div id="tab_message">
					<ul class="nav nav-tabs">
							<li' . ($active_tab == 'inbox' ? ' class="active"' : '') . '>
								<a data-toggle="tab" href="#inbox-messages"><em>' . Lang::t('_INBOX', 'message') . '</em></a>
							</li>
							<li' . ($active_tab == 'outbox' ? ' class="active"' : '') . '>
								<a data-toggle="tab" href="#outbox-messages"><em>' . Lang::t('_OUTBOX', 'message') . '</em></a>
							</li>
					</ul>
					<div class="tab-content">
							<div class="tab-pane' . ($active_tab == 'inbox' ? ' active' : '') . '" id="inbox-messages">
								' . Form::openForm('inbox_tab_advice', $form_url)
                                . $form_filter_inbox
                                . $this->inbox($all_courses, true,false,$active_tab == 'inbox') // mod: passing filter
                                . Form::closeForm() . '
							</div>
							<div class="tab-pane' . ($active_tab == 'outbox' ? ' active' : '') . '" id="outbox-messages">
								' . Form::openForm('outbox_tab_advice', $form_url,false,$active_tab == 'outbox')
                                . $form_filter_outbox
                                . $this->outbox($all_courses, true) // mod: passing filter
                                . Form::closeForm() . '
							</div>
					</div>
				</div>
			</div>';

        cout($output, 'content');

        $this->getInbox();
    }

    public function getInbox()
    {
        require_once _lms_ . '/lib/lib.course.php';

        $lang = Tangerine365Language::createInstance('message', 'lms');
        $send_perm = true; //checkPerm('send_all', true) || checkPerm('send_upper', true);
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $output = '';
        $lg_user_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        $admin_Arr =[ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN];

        $um = UrlManager::getInstance('message');

        $form_url = $this->mvc_urls ? 'index.php?r=message/show' : $um->getUrl();

        $course_man = new Man_Course();
        $all_value = [0 => Lang::t('_ALL_COURSES')];
        $all_courses = $course_man->getUserCourses(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_value = $all_value + $all_courses;
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();


        $_filter_inbox = Tangerine365\lib\Get::req('msg_course_filter_inbox', DOTY_INT, 0);

        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if ($_filter_inbox == '') {
            if (isset($idCourse)) {
                $_filter_inbox = $idCourse;
            } else {
                $_filter_inbox = 0;
            }
        }

        if (count($all_value) > 0) {
            $form_filter_inbox =
                Form::getLineDropdown('form_line_l pull-right',
                                        // 'label_padded',
                                        // Lang::t('_FILTER'),
                                        '',
                                        '',
                                        'dropdown_nowh',
                                        'msg_course_filter_inbox',
                                        'msg_course_filter_inbox',
                                        $all_value,
                                        $_filter_inbox,
                                        ' onchange="form.submit();"',
                                        '',//' '.Form::getButton( 'refresh_msg_filter', 'refresh_msg_filter', Lang::t('_REFRESH'), 'button_nowh' ),
                                        '')
                . Form::getHidden('msg_course_filter_inbox', 'msg_course_filter_inbox', $_filter_inbox)
                . Form::getBreakRow();
        } else {
            $form_filter_inbox = Form::getHidden('msg_course_filter_inbox', 'msg_course_filter_inbox', 0);
        }

        $add_url = $this->mvc_urls ? 'index.php?r=adm/userselector/show&instance=message&tab_filters[]=user' : $um->getUrl('op=addmessage&from=out');
        $inbox_url = $this->mvc_urls ? 'index.php?r=message/show' : $um->getUrl('op=message');
        $outox_url = $this->mvc_urls ? 'index.php?r=message/outbox' : $um->getUrl('op=outbox');
        $ini = null;
            $params = [
                'idCourse' => $idCourse,
                'ini' => $ini,
                'ord' => isset($_POST['ord']) ? $_POST['ord'] : '',
                '_filter' => $_filter_inbox
            ];
            $query = getQUery('MessageModule','inbox',$params);
            $re_message = sql_query($query);

            // -----------------------------------------------------
            $query = "
            SELECT COUNT(*)
            FROM %adm_message AS m JOIN
                %adm_message_user AS muser
                ON m.idMessage = muser.idMessage
            WHERE
                muser.idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
                m.sender <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";
            if (($_filter_inbox != '') && ($_filter_inbox != '0')) {
                $query .= " AND m.idCourse = '" . $_filter_inbox . "'";
            }

            list($tot_message) = $this->db->fetch_row(sql_query($query));

            if(in_array($lg_user_level, $admin_Arr)){
                $compose_link = ' <a href="'.$add_url.'" class="btn btn-danger w-p100 mb-30">Compose</a>';
            }else{
                $compose_link = '';
            }

        $output .= '
        <div class="row mt-30">
				<div class="col-xl-2 col-lg-4 col-12">'
                    . $compose_link .

				  '<div class="box">
					<div class="box-header with-border">
					  <h4 class="box-title border-0">Folders</h4>
					  <ul class="box-controls pull-right">
						<li><a class="box-btn-slide" href="#"></a></li>
					  </ul>
					</div>
					<div class="box-body no-padding mailbox-nav">
					  <ul class="nav nav-pills flex-column">
						<li class="nav-item"><a class="nav-link active" href="'.$inbox_url.'"><i class="ion ion-ios-email-outline"></i> Inbox</a></li>
						<li class="nav-item"><a class="nav-link" href="'.$outox_url.'"><i class="ion ion-paper-airplane"></i> Sent</a></li>
					    </ul>
					</div>
					<!-- /.box-body-->
				 </div>
				  <!-- /. box-->
				</div>
				<!-- /.col -->
                <div class="col-xl-10 col-lg-8 col-12">'
                  .Form::openForm('inbox_tab_advice', $form_url)
				  . '<div class="box">
                        <div class="box-header with-border">
                            <h4 class="box-title border-0">Inbox</h4>
                            <!--<div class="box-controls pull-right">
                                <div class="box-header-actions">
                                '. $form_filter_inbox.'
                                </div>
                            </div>-->
                        </div>
                        <!-- /.box-header -->
                        <div class="box-body">
                        <div class="mailbox-messages inbox-bx">
                            <div class="table-responsive">
                                <table class="table table-hover table-striped">
                                <tbody>';
                                $mail_rows = [];
                                while (list($id_mess, $id_course, $sender, $posted, $attach, $title, $priority, $read, $textof) = sql_fetch_row($re_message)) {
                                    $sender_info = $acl_man->getUser($sender, false);
                                    $author = ($sender_info[ACL_INFO_LASTNAME] . $sender_info[ACL_INFO_FIRSTNAME] == '' ?
                                                $acl_man->relativeId($sender_info[ACL_INFO_USERID]) :
                                                $sender_info[ACL_INFO_LASTNAME] . ' ' . $sender_info[ACL_INFO_FIRSTNAME]);
                                    list($img_priority, $text_priority, $color_priority) = self::decodePriority($priority);

                                    $msg_priority = '<i data-lucide="circle-alert" class="text-' . $color_priority . '" title="' . $text_priority . '"></i>';
                                    $readStatus = ($read == _MESSAGE_READED) ? '<i data-lucide="folder-open" title="' . Lang::t('_TITLE_READ') . '"></i>' : '<i data-lucide="folder-closed" title="' . Lang::t('_UNREAD') . '"></i>';
                                    $read_url = $this->mvc_urls ? 'index.php?r=message/read&from=out&id_message=' . $id_mess : $um->getUrl('op=readmessage&from=out&id_message=' . $id_mess);
                                    $authorName = $author . ' '
                                    . (((!isset($_POST['msg_course_filter']) || ($_POST['msg_course_filter'] == false)) && $id_course != 0)
                                            ? '[' . $course_list[$id_course] . ']'
                                            : '');

                                    $add_filter = '';
                                    if (($_filter != '') && ($_filter != '0')) {
                                        $add_filter = '&msg_course_filter=' . $_filter;
                                    }

                                    $del_url = $this->mvc_urls ? 'index.php?r=message/delete_message&from=out&id_message=' . $id_mess . $add_filter : $um->getUrl('op=delmessage&from=out&id_message=' . $id_mess . $add_filter);
                                    if ($lg_user_level == ADMIN_GROUP_GODADMIN || $lg_user_level == ADMIN_GROUP_ADMIN) {
                                        $del_msg = '<a id="_del_inbox_' . $id_mess . '" href="' . $del_url . '" class="forma-button__action forma-delete" title=""><i data-lucide="x"></i></a>';
                                    }else{
                                        $del_msg = '';
                                    }
                                    $mail_rows[] = [
                                        'id' => $id_mess,
                                        'name' => $sender_info ? $this->mailUserName($sender_info, $acl_man) : '',
                                        'course' => $id_course && isset($all_courses[$id_course]) ? $this->mailText($all_courses[$id_course]) : '',
                                        'subject' => $this->mailText($title),
                                        'preview' => $this->mailText($textof, 160),
                                        'date' => $this->mailDate($posted),
                                        'unread' => $read == _MESSAGE_UNREADED,
                                        'attach' => !empty($attach),
                                        'priority' => $priority >= 4 ? ['label' => $text_priority, 'tone' => $color_priority] : null,
                                        'read_url' => $read_url,
                                        'del_url' => $del_msg !== '' ? $del_url : null,
                                    ];
                                    $output .= '<tr>
                                    <td>'.$msg_priority.'</td>
                                    <td>'.$readStatus.'</td>
                                    <td>
                                        <p class="mailbox-name mb-0 fs-16 fw-600">'.$authorName.'</p>
                                        <a id="_title_inbox_' . $id_mess . '" class="mailbox-subject" href="'.$read_url.'" title="' . Lang::t('_READ_MESS') . '">' . $title . '</a>
                                    </td>
                                    <td>'.(!empty($attach) ? '<img src="' . getPathImage('fw') . mimeDetect($attach) . '" alt="' . Lang::t('_MIME') . '" />' : '').'</td>
                                    <td>'.Format::date($posted).'</td>
                                    <td>'.$del_msg.'</td>
                                    <!--<td><a id="_del_inbox_' . $id_mess . '" href="' . $del_url . '" class="forma-button__action forma-delete" title=""><i data-lucide="x"></i></a></td>-->
                                    </tr>';

                                }

                               $output .=' </tbody>
                                </table>
                            </div>
                            <!-- /.table -->
                        </div>
                        <!-- /.mail-box-messages -->
                        </div>
                        <!-- /.box-body -->
				    </div>
				  <!-- /. box -->'
                  . Form::closeForm() . '
				</div>
				<!-- /.col -->

			  </div>
        ';

        if ($this->isOneGovMailbox()) {
            $this->renderMailbox('inbox', [
                'view' => 'list',
                'rows' => $mail_rows,
                'limit' => (int) Tangerine365\lib\Get::sett('visuItem', 25),
                'form_open' => Form::openForm('inbox_tab_advice', $form_url),
                'form_close' => Form::closeForm(),
                'del_prefix' => '_del_inbox_',
                'title_prefix' => '_title_inbox_',
            ]);

            return;
        }

        cout($output, 'content');

    }

    public function getOutbox()
    {
        require_once _lms_ . '/lib/lib.course.php';

        $lang = Tangerine365Language::createInstance('message', 'lms');
        $send_perm = true; //checkPerm('send_all', true) || checkPerm('send_upper', true);
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $output = '';
        $lg_user_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        $um = UrlManager::getInstance('message');

        $form_url = $this->mvc_urls ? 'index.php?r=message/outbox' : $um->getUrl();

        $course_man = new Man_Course();
        $all_value = [0 => Lang::t('_ALL_COURSES')];
        $all_courses = $course_man->getUserCourses(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_value = $all_value + $all_courses;
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $_filter_outbox = Tangerine365\lib\Get::req('msg_course_filter_outbox', DOTY_INT, 0);

        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if ($_filter_outbox == '') {
            if (isset($idCourse)) {
                $_filter_outbox = $idCourse;
            } else {
                $_filter_outbox = 0;
            }
        }

        if (count($all_value) > 0) {
            $form_filter_outbox =
                Form::getLineDropdown('form_line_l pull-right',
                                        // 'label_padded',
                                        // Lang::t('_FILTER'),
                                        '',
                                        '',
                                        'dropdown_nowh',
                                        'msg_course_filter_outbox',
                                        'msg_course_filter_outbox',
                                        $all_value,
                                        $_filter_outbox,
                                        ' onchange="form.submit();"',
                                        '',//' '.Form::getButton( 'refresh_msg_filter', 'refresh_msg_filter', Lang::t('_REFRESH'), 'button_nowh' ),
                                        '')
                . Form::getHidden('msg_course_filter_inbox', 'msg_course_filter_inbox', $_filter_inbox)
                . Form::getBreakRow();
        } else {
            $form_filter_outbox = Form::getHidden('msg_course_filter_outbox', 'msg_course_filter_outbox', 0);
        }

        $add_url = $this->mvc_urls ? 'index.php?r=message/add' : $um->getUrl('op=addmessage');
        $inbox_url = $this->mvc_urls ? 'index.php?r=message/show' : $um->getUrl('op=message');
        $outox_url = $this->mvc_urls ? 'index.php?r=message/outbox' : $um->getUrl('op=outbox');

        $query = "
		SELECT m.idMessage, m.posted, m.attach, m.title, m.priority, m.textof
		FROM %adm_message AS m JOIN
			%adm_message_user AS muser
            ON m.idMessage = muser.idMessage
		WHERE
			muser.idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
			m.sender = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
            (muser.deleted = '" . _MESSAGE_VALID . "' OR muser.deleted IS NULL) ";

        if (($_filter_outbox != '') && ($_filter_outbox != 0)) {
            $res = $acl_man->getGroupsIdstFromBasePath('/lms/course/' . $_filter_outbox . '/subscribed/');
            $res = $acl_man->getAllUsersFromIdst($res);
            $query .= ' AND muser.idMessage IN ( SELECT idMessage FROM %adm_message_user as muser WHERE muser.idUser IN (' . implode(',', $res) . ') AND muser.idUser <> ' . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ') ';
        } else {
            if (isset($idCourse) && $_filter_outbox == '') {
                $_filter_outbox = $idCourse;
                $res = $acl_man->getGroupsIdstFromBasePath('/lms/course/' . $_filter_outbox . '/subscribed/');
                $res = $acl_man->getAllUsersFromIdst($res);
                $query .= ' AND muser.idMessage IN ( SELECT idMessage FROM %adm_message_user as muser WHERE muser.idUser IN (' . implode(',', $res) . ') AND muser.idUser <> ' . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ') ';
            }
        }
        $query .= '	ORDER BY ';
        if (isset($_POST['ord'])) {
            switch ($_POST['ord']) {
                case 'pry': $query .= 'm.priority DESC,'; break;
                case 'sen': $query .= 'm.sender,'; break;
                case 'tit': $query .= 'm.title,'; break;
                case 'ath': $query .= 'm.attach DESC,'; break;
            }
        }
        // $query .= "m.posted DESC LIMIT $ini," . Tangerine365\lib\Get::sett('visuItem', 25);
        $query .= "m.posted DESC LIMIT " . Tangerine365\lib\Get::sett('visuItem', 25);
        $re_message = sql_query($query);

        $query = "
        SELECT COUNT(*)
        FROM %adm_message AS m JOIN
            %adm_message_user AS muser
            ON  m.idMessage = muser.idMessage
        WHERE
            muser.idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
            m.sender = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
            (muser.deleted = '" . _MESSAGE_VALID . "' OR muser.deleted IS NULL) ";
        if (($_filter_outbox != '') && ($_filter_outbox != false)) {
            $query .= " AND m.idCourse = '" . $_filter_outbox . "'";
        }
        $countres = sql_query($query);
        list($tot_message) = sql_fetch_row($countres);
        $admin_Arr =[ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN];
        if(in_array($lg_user_level, $admin_Arr)){
            $compose_link = ' <a href="'.$add_url.'" class="btn btn-danger w-p100 mb-30">Compose</a>';
        }else{
            $compose_link = '';
        }
        $output .= '
        <div class="row mt-30">
				<div class="col-xl-2 col-lg-4 col-12">'
                    . $compose_link .

				  '<div class="box">
					<div class="box-header with-border">
					  <h4 class="box-title border-0">Folders</h4>
					  <ul class="box-controls pull-right">
						<li><a class="box-btn-slide" href="#"></a></li>
					  </ul>
					</div>
					<div class="box-body no-padding mailbox-nav">
					  <ul class="nav nav-pills flex-column">
						<li class="nav-item"><a class="nav-link" href="'.$inbox_url.'"><i class="ion ion-ios-email-outline"></i> Inbox</a></li>
						<li class="nav-item"><a class="nav-link active" href="'.$outox_url.'"><i class="ion ion-paper-airplane"></i> Sent</a></li>
					    </ul>
					</div>
					<!-- /.box-body -->
				  </div>
				  <!-- /. box -->
				</div>
				<!-- /.col -->
				<div class="col-xl-10 col-lg-8 col-12">'
                 . Form::openForm('outbox_tab_advice', $form_url,false,$active_tab == 'outbox')
				  . '<div class="box">
                        <div class="box-header with-border">
                        <h4 class="box-title border-0">Outbox</h4>
                            <!--<div class="box-controls pull-right">
                            <div class="box-header-actions">
                            '. $form_filter_outbox.'
                            </div>
                        </div>-->
                        </div>
                        <!-- /.box-header -->
                        <div class="box-body">
                        <div class="mailbox-messages inbox-bx">
                            <div class="table-responsive">
                                <table class="table table-hover table-striped">
                                <tbody>';
                                $mail_rows = [];
                                while (list($id_mess, $posted, $attach, $title, $priority, $textof) = sql_fetch_row($re_message)) {
                                    list($img_priority, $text_priority, $color_priority) = self::decodePriority($priority);

                                    $msg_priority = '<i data-lucide="circle-alert" class="text-' . $color_priority . '" title="' . $text_priority . '"></i>';

                                    $read_url = $this->mvc_urls ? 'index.php?r=message/read&from=out&id_message=' . $id_mess : $um->getUrl('op=readmessage&from=out&id_message=' . $id_mess);

                                    $del_url = $this->mvc_urls ? 'index.php?r=message/delete_message&from=out&id_message=' . $id_mess . $add_filter : $um->getUrl('op=delmessage&from=out&id_message=' . $id_mess . $add_filter);

                                    $sql_receiver = "
                                        SELECT muser.idUser
                                        FROM %adm_message_user AS muser
                                        WHERE muser.idMessage = '" . $id_mess . "' AND
                                            muser.idUser != '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";

                                    $result_receiver = sql_query($sql_receiver);
                                    $counter_receiver = 0;
                                    $cont_temp = '';
                                    $recipient_names = [];
                                    while ($receiver = $this->db->fetch_array($result_receiver)) {
                                        $recipient_info = $acl_man->getUser($receiver[0], false);
                                        if ($recipient_info) {
                                            $recipient_names[] = $this->mailUserName($recipient_info, $acl_man);
                                        }
                                        if ($counter_receiver == 0) {
                                            $message_user = $acl_man->getUser($receiver[0], false);
                                            $username = $acl_man->relativeId($message_user[ACL_INFO_USERID]);
                                            $cont_temp = $username;
                                        } else {
                                            $message_user = $acl_man->getUser($receiver[0], false);
                                            $username = $acl_man->relativeId($message_user[ACL_INFO_USERID]);
                                            $cont_temp .= ', ' . $username;
                                        }
                                        ++$counter_receiver;
                                    }

                                    $add_filter = '';
                                    if (($_filter != '') && ($_filter != false)) {
                                        $add_filter = '&msg_course_filter=' . $_filter;
                                    }
                                    $del_url = $this->mvc_urls
                                        ? 'index.php?r=message/delete_message&id_message=' . $id_mess . '&out=out' . $add_filter
                                        : $um->getUrl('op=delmessage&id_message=' . $id_mess . '&out=out' . $add_filter);
                                    if ($lg_user_level == ADMIN_GROUP_GODADMIN || $lg_user_level == ADMIN_GROUP_ADMIN) {
                                        $del_msg = '<a id="_del_outbox_' . $id_mess . '" href="' . $del_url . '" class="forma-button__action forma-delete" title=""><i data-lucide="x"></i></a>';
                                    }else{
                                        $del_msg = '';
                                    }
                                    $mail_rows[] = [
                                        'id' => $id_mess,
                                        'name' => implode(', ', $recipient_names),
                                        'recipient_count' => count($recipient_names),
                                        'subject' => $this->mailText($title),
                                        'preview' => $this->mailText($textof, 160),
                                        'date' => $this->mailDate($posted),
                                        'unread' => false,
                                        'attach' => !empty($attach),
                                        'priority' => $priority >= 4 ? ['label' => $text_priority, 'tone' => $color_priority] : null,
                                        'read_url' => $read_url,
                                        'del_url' => $del_msg !== '' ? $del_url : null,
                                    ];

                                    $output .= '<tr>
                                    <td>'.$msg_priority.'</td>
                                    <td>
                                        <p class="mailbox-name mb-0 fs-16 fw-600">'.$cont_temp.'</p>
                                        <a id="_title_inbox_' . $id_mess . '" class="mailbox-subject" href="'.$read_url.'" title="' . Lang::t('_READ_MESS') . '">' . $title . '</a>
                                    </td>
                                    <td>'.(!empty($attach) ? '<img src="' . getPathImage('fw') . mimeDetect($attach) . '" alt="' . Lang::t('_MIME') . '" />' : '').'</td>
                                    <td>'.Format::date($posted).'</td>
                                    <td>'.$del_msg.'</td>
                                    <!--<td><a id="_del_outbox_' . $id_mess . '" href="' . $del_url . '" class="forma-button__action forma-delete" title=""><i data-lucide="x"></i></a></td>-->
                                    </tr>';

                                }

                               $output .=' </tbody>
                                </table>
                            </div>
                            <!-- /.table -->
                        </div>
                        <!-- /.mail-box-messages -->
                        </div>
                        <!-- /.box-body -->
				    </div>
				  <!-- /. box -->'
                  . Form::closeForm() . '
				</div>
				<!-- /.col -->

			  </div>
        ';

        if ($this->isOneGovMailbox()) {
            $this->renderMailbox('outbox', [
                'view' => 'list',
                'rows' => $mail_rows,
                'limit' => (int) Tangerine365\lib\Get::sett('visuItem', 25),
                'form_open' => Form::openForm('outbox_tab_advice', $form_url),
                'form_close' => Form::closeForm(),
                'del_prefix' => '_del_outbox_',
                'title_prefix' => '_title_outbox_',
            ]);

            return;
        }

        cout($output, 'content');

    }

    // mod 15/03/2016: passing filter to be rendered in table actions section
    public function inbox(&$course_list, $noprint = false, $filter_form = false,$isActiveTab=false)
    {
        require_once _base_ . '/lib/lib.table.php';

        $lang = Tangerine365Language::createInstance('message', 'lms');
        $send_perm = true; //checkPerm('send_all', true) || checkPerm('send_upper', true);
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');
        $um = UrlManager::getInstance('message');

        // $tb = new Table(Tangerine365\lib\Get::sett('visuItem', 25), '', '', 'messages-recv');
        $tb = new Table(Tangerine365\lib\Get::sett('visuItem', 25), '', '', 'messages-recv');
        $tb->initNavBar('ini', 'button');
        $ini = $tb->getSelectedElement();
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');

        $_filter = Tangerine365\lib\Get::req('msg_course_filter_inbox', DOTY_INT, 0);

        $params = [
            'idCourse' => $idCourse,
            'ini' => $ini,
            'ord' => isset($_POST['ord']) ? $_POST['ord'] : '',
            '_filter' => $_filter
        ];
        $query = getQUery('MessageModule','inbox',$params);
        $re_message = sql_query($query);

        // -----------------------------------------------------
        $query = "
		SELECT COUNT(*)
		FROM %adm_message AS m JOIN
			%adm_message_user AS muser
            ON m.idMessage = muser.idMessage
		WHERE
			muser.idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
			m.sender <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";
        if (($_filter != '') && ($_filter != '0')) {
            $query .= " AND m.idCourse = '" . $_filter . "'";
        }

        list($tot_message) = $this->db->fetch_row(sql_query($query));

        $cont_h = [
            '<i data-lucide="circle-alert" title="' . Lang::t('_PRIORITY', 'message') . '"></i>',
            '<i data-lucide="folder-closed" title="' . Lang::t('_UNREAD', 'message') . '"></i>',
            Lang::t('_TITLE', 'message'),
            '<i data-lucide="paperclip" title="' . Lang::t('_ATTACH_TITLE', 'message') . '"></i>',
            Lang::t('_SENDER', 'message'),
            Lang::t('_DATE', 'message'),
            '<span>' . Lang::t('_DEL', 'standard') . '</span>',
        ];

        $type_h = [
            'image hidden-xs',
            'image hidden-xs',
            'col-xs-5',
            'image hidden-xs',
            'col-xs-3',
            'col-xs-3 message_posted',
            'col-xs-1 image',
        ];

        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);

        while (list($id_mess, $id_course, $sender, $posted, $attach, $title, $priority, $read) = $this->db->fetch_row($re_message)) {
            $sender_info = $acl_man->getUser($sender, false);
            $author = ($sender_info[ACL_INFO_LASTNAME] . $sender_info[ACL_INFO_FIRSTNAME] == '' ?
                        $acl_man->relativeId($sender_info[ACL_INFO_USERID]) :
                        $sender_info[ACL_INFO_LASTNAME] . ' ' . $sender_info[ACL_INFO_FIRSTNAME]);

            // list($img_priority,$text_priority) = self::decodePriority($priority);

            list($img_priority, $text_priority, $color_priority) = self::decodePriority($priority);

            $cont = [];
            // $cont[] = '<img src="'.getPathImage().'standard/'.$img_priority.'" '
            // 	.'title="'.$text_priority.'" '
            // 	.'alt="'.$text_priority.'" />';

            $cont[] = '<i data-lucide="circle-alert" class="text-' . $color_priority . '" title="' . $text_priority . '"></i>';

            // if($read == _MESSAGE_READED) {
            // 	$cont[] = '<img src="'.getPathImage('fw').'standard/msg_read.png" title="'.Lang::t('_TITLE_READ').'" '
            // 					.'alt="'.Lang::t('_READ').'" />';
            // } else  { //($read == _MESSAGE_UNREADED)
            // 	$cont[] = '<img src="'.getPathImage('fw').'standard/msg_unread.png" title="'.Lang::t('_UNREAD').'" '
            // 					.'alt="'.Lang::t('_UNREAD').'" />';
            // }

            if ($read == _MESSAGE_READED) {
                $cont[] = '<i data-lucide="folder-open" title="' . Lang::t('_TITLE_READ') . '"></i>';
            } else { //($read == _MESSAGE_UNREADED)
                $cont[] = '<i data-lucide="folder-closed" title="' . Lang::t('_UNREAD') . '"></i>';
            }

            $read_url = $this->mvc_urls
                ? 'index.php?r=message/read&from=out&id_message=' . $id_mess
                : $um->getUrl('op=readmessage&from=out&id_message=' . $id_mess);
            $cont[] = '<a id="_title_inbox_' . $id_mess . '" href="' . $read_url . '" '
                            . 'title="' . Lang::t('_READ_MESS') . '">' . $title . '</a>';

            if ($attach != '') {
                $cont[] = '<img src="' . getPathImage('fw') . mimeDetect($attach) . '" alt="' . Lang::t('_MIME') . '" />';
            } else {
                $cont[] = '&nbsp;';
            }
            $cont[] = $author . ' '
                . (((!isset($_POST['msg_course_filter']) || ($_POST['msg_course_filter'] == false)) && $id_course != 0)
                        ? '[' . $course_list[$id_course] . ']'
                        : '');
            $cont[] = Format::date($posted);

            //$cont[] = '<a href="'.$um->getUrl("op=delmessage&from=out&id_message=".$id_mess).'">'
            $add_filter = '';
            if (($_filter != '') && ($_filter != '0')) {
                $add_filter = '&msg_course_filter=' . $_filter;
            }
            /*$cont[] = '<a href="'.$um->getUrl("op=delmessage&from=out&id_message=".$id_mess.$add_filter)
            .'">'
                        .'<img src="'.getPathImage().'/standard/rem.gif"  '
                            .'title="'.Lang::t('_DEL').' : '.strip_tags($title).'" '
                            .'alt="'.Lang::t('_DEL').' : '.strip_tags($title).'" /></a>';*/
            // $del_url = $this->mvc_urls
            //     ? 'ajax.server.php?r=message/delete_message&id=' . $id_mess
            //     : $um->getUrl('op=delmessage&from=out&id_message=' . $id_mess . $add_filter);
            $del_url = $this->mvc_urls
                ? 'index.php?r=message/delete_message&from=out&id_message=' . $id_mess . $add_filter
                : $um->getUrl('op=delmessage&from=out&id_message=' . $id_mess . $add_filter);
            // $cont[] = '<a id="_del_inbox_'.$id_mess.'" href="'.$del_url.'" class="ico-sprite subs_del" title=""><span></span></a>';
            $cont[] = '<a id="_del_inbox_' . $id_mess . '" href="' . $del_url . '" class="forma-button" title=""><i data-lucide="x"></i></a>';
            $tb->addBody($cont);
        }
        //if(checkPerm('send_all', true) || checkPerm('send_upper', true)) {
        $add_url = $this->mvc_urls
                ? 'index.php?r=adm/userselector/show&instance=message&tab_filters[]=user'//'index.php?r=message/add&from=out'
                : $um->getUrl('op=addmessage&from=out');

        // $tb->addActionAdd('<a class="ico-wt-sprite subs_add" href="'.$add_url.'" title="'.Lang::t('_SEND').'">'
        // 	.'<span>'.Lang::t('_SEND').'</span></a>');

        $tb->addActionAdd('<a class="forma-button" href="' . $add_url . '" title="' . Lang::t('_SEND') . '">
														<i data-lucide="plus"></i>&nbsp;
													<span>' . Lang::t('_SEND') . '</span>
												</a>');
        $tb->hideActionAdd_under = true;
        if ($filter_form) {
            $tb->addActionAdd($filter_form);
        }
        //}

        $output = '';
        $output .= '<div class="std_block">';

        if (isset($_GET['result']) && $isActiveTab) {
            switch ($_GET['result']) {
                case 'ok': $output .= getResultUi(Lang::t('_OPERATION_SUCCESSFUL')); break;
                case 'ok_del': $output .= getResultUi(Lang::t('_OPERATION_SUCCESSFUL')); break;
                case 'err': $output .= getErrorUi(Lang::t('_SEND_FAIL')); break;
            }
        }
        $output .= $tb->getTable() . $tb->getNavBar($ini, $tot_message) . '</div>';

        if ($noprint) {
            return $output;
        } else {
            cout($output, 'content');
        }
    }

    // mod 15/03/2016: passing filter to be rendered in table actions section
    public function outbox(&$course_list, $noprint = false, $filter_form = false,$isActiveTab=false)
    {
        require_once _base_ . '/lib/lib.table.php';

        //if(!checkPerm('send_all', true) && !checkPerm('send_upper', true)) die("You can't access");

        $lang = Tangerine365Language::createInstance('message', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');
        $um = UrlManager::getInstance('message');
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $tb = new Table(Tangerine365\lib\Get::sett('visuItem', 25), '', '', 'messages-sent');
        $tb->initNavBar('iniout', 'button');
        $ini = $tb->getSelectedElement('iniout');
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $query = "
		SELECT m.idMessage, m.posted, m.attach, m.title, m.priority
		FROM %adm_message AS m JOIN
			%adm_message_user AS muser
            ON m.idMessage = muser.idMessage
		WHERE
			muser.idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
			m.sender = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
            (muser.deleted = '" . _MESSAGE_VALID . "' OR muser.deleted IS NULL) ";
        /*if(isset($_POST['msg_course_filter']) && ($_POST['msg_course_filter'] != false)) {
            $query .= " AND m.idCourse = '".sanitizeData($_POST['msg_course_filter'])."'";
        }*/
        $_filter = Tangerine365\lib\Get::req('msg_course_filter_outbox', DOTY_INT, 0);
        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if (($_filter != '') && ($_filter != 0)) {
            $res = $acl_man->getGroupsIdstFromBasePath('/lms/course/' . $_filter . '/subscribed/');
            $res = $acl_man->getAllUsersFromIdst($res);
            $query .= ' AND muser.idMessage IN ( SELECT idMessage FROM %adm_message_user as muser WHERE muser.idUser IN (' . implode(',', $res) . ') AND muser.idUser <> ' . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ') ';
        } else {
            if (isset($idCourse) && $_filter == '') {
                $_filter = $idCourse;
                $res = $acl_man->getGroupsIdstFromBasePath('/lms/course/' . $_filter . '/subscribed/');
                $res = $acl_man->getAllUsersFromIdst($res);
                $query .= ' AND muser.idMessage IN ( SELECT idMessage FROM %adm_message_user as muser WHERE muser.idUser IN (' . implode(',', $res) . ') AND muser.idUser <> ' . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ') ';
            }
        }
        $query .= '	ORDER BY ';
        if (isset($_POST['ord'])) {
            switch ($_POST['ord']) {
                case 'pry': $query .= 'm.priority DESC,'; break;
                case 'sen': $query .= 'm.sender,'; break;
                case 'tit': $query .= 'm.title,'; break;
                case 'ath': $query .= 'm.attach DESC,'; break;
            }
        }
        $query .= "m.posted DESC LIMIT $ini," . Tangerine365\lib\Get::sett('visuItem', 25);
        $re_message = sql_query($query);

        $query = "
		SELECT COUNT(*)
		FROM %adm_message AS m JOIN
			%adm_message_user AS muser
            ON  m.idMessage = muser.idMessage
		WHERE
			muser.idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
			m.sender = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND
			(muser.deleted = '" . _MESSAGE_VALID . "' OR muser.deleted IS NULL) ";
        if (($_filter != '') && ($_filter != false)) {
            $query .= " AND m.idCourse = '" . $_filter . "'";
        }
        $countres = sql_query($query);
        list($tot_message) = $this->db->fetch_row($countres);

        // $cont_h = array(
        // 	'<img src="'.getPathImage().'standard/notimportant.png" title="'.Lang::t('_PRIORITY', 'message').'" alt="'.Lang::t('_PRIORITY', 'message').'" />',
        // 	Lang::t('_TITLE'),
        // 	'<img src="'.getPathImage().'standard/attach.png" title="'.Lang::t('_ATTACH_TITLE').'" alt="'.Lang::t('_ATTACHMENT').'" />',
        // 	Lang::t('_DATE'),
        // 	Lang::t('_RECIPIENTS'),
        // 	'<span class="ico-sprite subs_del"><span>'.Lang::t('_DEL', 'standard').'</span></span>'
        // );

        $cont_h = [
            '<i data-lucide="circle-alert" title="' . Lang::t('_PRIORITY', 'message') . '"></i>',
            Lang::t('_TITLE', 'message'),
            '<i data-lucide="paperclip" title="' . Lang::t('_ATTACH_TITLE', 'message') . '"></i>',
            Lang::t('_DATE', 'message'),
            Lang::t('_RECIPIENTS', 'message'),
            '<span>' . Lang::t('_DEL', 'standard') . '</span>',
        ];

        $type_h = [
            'image hidden-xs',
            'col-xs-5',
            'image hidden-xs',
            'col-xs-3 message_posted',
            'col-xs-3 message_posted',
            'col-xs-1 image', ];

        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);

        while (list($id_mess, $posted, $attach, $title, $priority) = $this->db->fetch_row($re_message)) {
            list($img_priority, $text_priority, $color_priority) = self::decodePriority($priority);

            $cont = [];
            // $cont[] = '<img src="'.getPathImage().'standard/'.$img_priority.'" '
            // 	.'title="'.$text_priority.'" '
            // 	.'alt="'.$text_priority.'" />';

            $cont[] = '<i data-lucide="circle-alert" class="text-' . $color_priority . '" title="' . $text_priority . '"></i>';

            $read_url = $this->mvc_urls
                ? 'index.php?r=message/read&id_message=' . $id_mess
                : $um->getUrl('op=readmessage&id_message=' . $id_mess);
            $cont[] = '<a id="_title_outbox_' . $id_mess . '" href="' . $read_url . '" '
                            . 'title="' . Lang::t('_READ_MESS') . '">' . $title . '</a>';

            if ($attach != '') {
                $cont[] = '<img src="' . getPathImage('fw') . mimeDetect($attach) . '" alt="' . Lang::t('_MIME') . '" />';
            } else {
                $cont[] = '&nbsp;';
            }
            $cont[] = Format::date($posted);

            $sql_receiver = "
				SELECT muser.idUser
				FROM %adm_message_user AS muser
				WHERE muser.idMessage = '" . $id_mess . "' AND
					muser.idUser != '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";

            $result_receiver = sql_query($sql_receiver);
            $counter_receiver = 0;
            $cont_temp = '';
            while ($receiver = $this->db->fetch_array($result_receiver)) {
                if ($counter_receiver == 0) {
                    $message_user = $acl_man->getUser($receiver[0], false);
                    $username = $acl_man->relativeId($message_user[ACL_INFO_USERID]);
                    $cont_temp = $username;
                } else {
                    $message_user = $acl_man->getUser($receiver[0], false);
                    $username = $acl_man->relativeId($message_user[ACL_INFO_USERID]);
                    $cont_temp .= ', ' . $username;
                }
                ++$counter_receiver;
            }
            $cont[] = $cont_temp;

            //$cont[] = '<a href="'.$um->getUrl("op=delmessage&id_message=".$id_mess.'&out=out').'">'
            $add_filter = '';
            if (($_filter != '') && ($_filter != false)) {
                $add_filter = '&msg_course_filter=' . $_filter;
            }
            /*$cont[] = '<a href="'.$um->getUrl("op=delmessage&id_message=".$id_mess.'&out=out'.$add_filter).'">'
                        .'<img src="'.getPathImage().'/standard/rem.gif"  '
                            .'title="'.Lang::t('_DEL').' : '.strip_tags($title).'" '
                            .'alt="'.Lang::t('_DEL').' : '.strip_tags($title).'" /></a>';*/
            // $del_url = $this->mvc_urls
            //     ? 'ajax.server.php?r=message/delete_message&id=' . $id_mess
            //     : $um->getUrl('op=delmessage&id_message=' . $id_mess . '&out=out' . $add_filter);
            $del_url = $this->mvc_urls
                ? 'index.php?r=message/delete_message&id_message=' . $id_mess . '&out=out' . $add_filter
                : $um->getUrl('op=delmessage&id_message=' . $id_mess . '&out=out' . $add_filter);
            // $cont[] = '<a id="_del_outbox_'.$id_mess.'" href="'.$del_url.'" class="ico-sprite subs_del" title=""><span></span></a>';
            $cont[] = '<a id="_del_outbox_' . $id_mess . '" href="' . $del_url . '" class="forma-button" title=""><i data-lucide="x"></i></a>';
            $tb->addBody($cont);
        }
        //if(checkPerm('send_all', true) || checkPerm('send_upper', true)) {
        $add_url = $this->mvc_urls
                ? 'index.php?r=message/add'
                : $um->getUrl('op=addmessage');
        // $tb->addActionAdd('<a class="ico-wt-sprite subs_add" href="'.$add_url.'" title="'.Lang::t('_SEND').'">'
        // 	.'<span>'.Lang::t('_SEND').'</span></a>');

        $tb->addActionAdd('<a class="forma-button" href="' . $add_url . '" title="' . Lang::t('_SEND') . '">
														<i data-lucide="plus"></i>&nbsp;
													<span>' . Lang::t('_SEND') . '</span>
												</a>');
        $tb->hideActionAdd_under = true;
        if ($filter_form) {
            $tb->addActionAdd($filter_form);
        }
        //}

        $output = '';
        $output .= '<div class="std_block">';

        if (isset($_GET['result']) && $isActiveTab) {
            switch ($_GET['result']) {
                case 'ok': $output .= getResultUi(Lang::t('_OPERATION_SUCCESSFUL')); break;
                case 'ok_del': $output .= getResultUi(Lang::t('_OPERATION_SUCCESSFUL')); break;
                case 'err': $output .= getErrorUi(Lang::t('_SEND_FAIL')); break;
            }
        }

        $output .=
            Form::getHidden('active_tab', 'active_tab', 'outbox')
            . $tb->getTable()
            . $tb->getNavBar($ini, $tot_message)
            . '</div>';

        if ($noprint) {
            return $output;
        } else {
            cout($output, 'content');
        }
    }

    public function addmessage()
    {
        $send_all = true; // checkPerm('send_all', true);
        $send_upper = true; // checkPerm('send_upper', true);
        if (!$send_all && !$send_upper) {
            accessDenied();
        }

        require_once _base_ . '/lib/lib.userselector.php';

        require_once _lms_ . '/lib/lib.course.php';

        $lang = Tangerine365Language::createInstance('message', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');
        $from = importVar('out');
        $um = UrlManager::getInstance('message');

        $aclManager = new Tangerine365ACLManager();
        $user_select = new UserSelector();

        $user_select->show_user_selector = true;
        $user_select->show_group_selector = false;
        $user_select->show_orgchart_selector = false;
        $user_select->show_fncrole_selector = false;

        $user_select->nFields = 0;

        if (isset($_POST['message']['recipients'])) {
            $recipients = Util::unserialize(urldecode($_POST['message']['recipients']));
            $user_select->resetSelection($recipients);
        }

        $me = [\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()];

        $course_man = new Man_Course();
        $all_value = [0 => Lang::t('_ALL_COURSES')];
        $all_courses = $course_man->getUserCourses(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_value = $all_value + $all_courses;
        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if (count($all_value) > 0) {
            $drop = Form::getLineDropdown('form_line_right',
                                        'label_padded',
                                        Lang::t('_FILTER_MESSAGE_FOR'),
                                        'dropdown_nowh',
                                        'msg_course_filter',
                                        'msg_course_filter',
                                        $all_value,
                                        (isset($_POST['msg_course_filter'])
                                            ? $_POST['msg_course_filter']
                                            : (isset($idCourse) ? $idCourse : 0)),
                                        '',
                                        ' ' . Form::getButton('refresh_msg_filter', 'refresh_msg_filter', Lang::t('_REFRESH'), 'button_nowh'),
                                        '');
            $drop .= "
				<script type=\"text/javascript\"><!--
					var hide_refresh = document.getElementById('refresh_msg_filter');
					hide_refresh.style.display = 'none';
					var option_elem = document.getElementById('msg_course_filter');
					option_elem.onchange = function() {
						var hide_refresh = document.getElementById('refresh_msg_filter');
						hide_refresh.click();
					}
				--></script>";
            $user_select->addFormInfo($drop);
        } else {
            $user_select->addFormInfo(Form::getHidden('msg_course_filter', 'msg_course_filter', 0));
        }

        $user_select->setUserFilter('exclude', $me);
        if (isset($_POST['msg_course_filter'])) {
            $filter = $_POST['msg_course_filter'];
        } elseif (isset($_GET['set_course_filter'])) {
            $filter = $_GET['set_course_filter'];
        } else {
            $filter = 0;
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('message_filter', $filter);
        $session->save();

        $user_select->learning_filter = 'message';

        //$user_select->requested_tab = PEOPLEVIEW_TAB;
        $id_forward = importVar('id_forward', true, 0);

        $title_url = $this->mvc_urls
            ? 'index.php?r=message/show' . ($from == 'out' ? '&active_tab=outbox' : '')
            : $um->getUrl(($from == 'out' ? '&active_tab=outbox' : ''));

        $user_select->setPageTitle(
            $this->messageGetTitleArea([$title_url => Lang::t('_MESSAGES'),
            Lang::t('_SEND'), ],
            'forum'));

        $load_url = $this->mvc_urls
            ? 'index.php?r=message/add&id_forward=' . $id_forward . '' . ($from == 'out' ? '&from=out' : '')
            : $um->getUrl('op=addmessage&id_forward=' . $id_forward . '' . ($from == 'out' ? '&from=out' : ''));
        $user_select->loadSelector($load_url,
                false,
                Lang::t('_RECIPIENTS'),
                true);
    }

    public function writemessage()
    {
        $send_all = true; // checkPerm('send_all', true);
        $send_upper = true; // checkPerm('send_upper', true);
        if (!$send_all && !$send_upper) {
            accessDenied();
        }

        require_once _base_ . '/lib/lib.userselector.php';

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');
        $from = importVar('out');
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $um = UrlManager::getInstance('message');
        $user_selected = [];

        if (!isset($_POST['message']['recipients'])) {
            if (isset($_GET['reply_recipients'])) {
                $user_selected = json_decode(stripslashes(urldecode($_GET['reply_recipients'])), true);
                $recipients = urlencode(Util::serialize($user_selected));
            } else {
                $user_select = new UserSelector();
                $user_selected = $user_select->getSelection($_POST);
                $recipients = urlencode(Util::serialize($user_selected));
            }
        } else {
                $user_selected = Util::unserialize(urldecode($_POST['message']['recipients']));
                $recipients = urlencode($_POST['message']['recipients']);
        }

        if($this->session->has('message_recipients')) {
            $user_selected = $this->session->get('message_recipients');
            $recipients = urlencode(Util::serialize($this->session->get('message_recipients')));

        }


        $title_url = $this->mvc_urls
            ? 'index.php?r=message/show' . ($from == 'out' ? '&active_tab=outbox' : '')
            : $um->getUrl(($from == 'out' ? '&active_tab=outbox' : ''));

        $output = '';
        $output .=
            $this->messageGetTitleArea([$title_url => Lang::t('_MESSAGES'),
                Lang::t('_SEND'), ], 'message')
            . '<div class="std_block">';

        $validation_errors = [];
        if (isset($_POST['send'])) {
            // Validate required fields server-side

            if (empty($_POST['message']['subject']) || trim($_POST['message']['subject']) === '') {
                $validation_errors[] = Lang::t('_MUST_INS_SUBJECT');
            }

            $message_content = isset($_POST['message_textof']) ? trim($_POST['message_textof']) : '';
            if (empty($message_content) || $message_content === '<p></p>' || $message_content === '<p><br></p>') {
                $validation_errors[] = 'Message cannot be blank.';
            }

            if (!empty($validation_errors)) {
                foreach ($validation_errors as $error) {
                    $output .= getErrorUi($error);
                }
            } else {
                // send message
                $attach = '';
                if ($_FILES['message']['tmp_name']['attach'] != '') {
                    $attach = sanitizeData($this->saveMessageAttach($_FILES['message']));
                }

                $idCourse = sanitizeData($_POST['msg_course_filter']);
                $sender = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
                $posted = date('Y-m-d H:i:s');
                $title = sanitizeData($_POST['message']['subject']);
                $text_of = sanitizeData($_POST['message_textof']);
                $priority = sanitizeData($_POST['message']['priority']);
                
                $query_mess = "
				INSERT INTO %adm_message
				( idCourse, sender, posted, title, textof, attach, priority ) VALUES
				(
					'" . $idCourse . "',
					'" . $sender . "',
					'" . $posted . "',
					'" . $title . "',
					'" . $text_of . "',
					'" . $attach . "',
					'" . $priority . "'
				)";

                if (!sql_query($query_mess)) {
                    if ($attach) {
                        $this->deleteAttach($attach);
                    }

                    $jump_url = $this->mvc_urls
                         ? 'index.php?r=message/show&result=err'
                         : $um->getUrl('result=err');
                    Util::jump_to($jump_url);
                }
                list($id_message) = $this->db->fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

                if (!in_array(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $user_selected)) {
                    $user_selected[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
                }
                $send_to_idst = $acl_man->getAllUsersFromIdst($user_selected);

                $re = true;
                $recip_alert = [];
                if (is_array($send_to_idst)) {
                    $logged_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
                    foreach ($send_to_idst as $id_recipient) {
                        $params = [
                            'id_message' => $id_message,
                            'id_recipient' => $id_recipient,
                            'msg_course_filter' => $msg_course_filter,
                            'logged_user' => $logged_user
                        ];
                        $query_recipients = getQUery('MessageModule','writemessage',$params);

                        $re_single = sql_query($query_recipients);
                        if ($re_single && $id_recipient != $logged_user) {
                            $recip_alert[] = $id_recipient;
                        }
                        $re = $re && $re_single;
                    }
                    \Tangerine365\lib\Audit\AuditLog::record('Message Sent', [
                        'summary' => $re ? 'Message sent' : 'Message sent (some recipients could not be reached)',
                        'event_type' => 'message.sent',
                        'category' => 'message',
                        'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_PARTIAL,
                        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('message', $id_message, stripslashes($title), ['label' => 'Message']),
                        'related' => \Tangerine365\lib\Audit\AuditLog::users(array_values(array_diff($send_to_idst, [$logged_user]))),
                        'related_total' => count(array_diff($send_to_idst, [$logged_user])),
                        'related_label' => 'Recipients',
                        'context' => ['Course ID' => $idCourse, 'Has attachment' => $attach ? 'Yes' : 'No'],
                    ]);
                    if (!empty($recip_alert)) {
                        require_once _lms_ . '/lib/lib.course.php';
                        require_once _base_ . '/lib/lib.eventmanager.php';
                        $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
                        $is_course = false;
                        if ((isset($idCourse)) && (isset($GLOBALS['course_descriptor']))) {
                            $course_name = $GLOBALS['course_descriptor']->getValue('name');
                            $is_course = true;
                        } elseif ($_POST['msg_course_filter'] != 0 && is_numeric($_POST['msg_course_filter'])) {
                            $idCourse = sanitizeData($_POST['msg_course_filter']);

                            $query_course = 'SELECT name, date_begin, date_end FROM %lms_course WHERE idCourse = ' . $idCourse;

                            $course_result = $this->db->fetch_row(sql_query($query_course));
                            list($name, $course_start_date, $course_end_date) = $course_result;
                            $course_name = $name;
                            $is_course = true;
                        } else {
                            $course_name = '';
                        }

                        // message to user that is odified
                        $msg_composer = new EventMessageComposer();

                        $msg_composer->setSubjectLangText('email', '_YOU_RECIVE_MSG_SUBJECT', false);
                        if (!$is_course) {
                            $msg_composer->setBodyLangText('email', '_YOU_RECIVE_MSG_TEXT', ['[url]' => _MESSAGE_PL_URL,
                                                                                                    '[course]' => $course_name,
                                                                                                    '[from]' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUsername(), ]);

                            $msg_composer->setBodyLangText('sms', '_YOU_RECIVE_MSG_TEXT_SMS', ['[url]' => _MESSAGE_PL_URL,
                                                                                                     '[course]' => $course_name,
                                                                                                     '[from]' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUsername(), ]);
                        } else {
                            $msg_composer->setBodyLangText('email', '_YOU_RECIVE_MSG_TEXT_COURSE', ['[url]' => _MESSAGE_PL_URL,
                                                                                                            '[course]' => $course_name,
                                                                                                            '[from]' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUsername(),
                                                                                                            '[course_start_date]' => $course_start_date,
                                                                                                            '[course_end_date]' => $course_end_date, ]);

                            $msg_composer->setBodyLangText('sms', '_YOU_RECIVE_MSG_TEXT_SMS_COURSE', ['[url]' => _MESSAGE_PL_URL,
                                                                                                            '[course]' => $course_name,
                                                                                                            '[from]' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUsername(), ]);
                        }

                        createNewAlert('MsgNewReceived', 'directory', 'moderate', '1', 'User group subscription to moderate',
                                    $recip_alert, $msg_composer);
                    }
                }

                $this->session->remove('message_recipients');
                $this->session->save();
                $jump_url = $this->mvc_urls
                         ? 'index.php?r=message/show&result=' . ($re ? 'ok' : 'err')
                         : $um->getUrl('result=' . ($re ? 'ok' : 'err'));
                Util::jump_to($jump_url);
            }
        }
        $prio_arr = [
            '5' => Lang::t('_VERYHIGH', 'message'),
            '4' => Lang::t('_HIGH', 'message'),
            '3' => Lang::t('_NORMAL', 'message'),
            '2' => Lang::t('_LOW', 'message'),
            '1' => Lang::t('_VERYLOW', 'message'),
        ];

        $first = true;
        $attach = '';

        if (!is_array($user_selected) || empty(array_filter($user_selected))) {
            Notification::error(Lang::t('_NO_RECIPIENTS_SELECTED'));
//            $write_url = $this->mvc_urls
//                ? 'index.php?r=message/write'
//                : $um->getUrl('op=writemessage');
            $write_url = 'index.php?r=message/show';
            if ($this->isOneGovMailbox()) {
                $this->renderMailbox('compose', ['view' => 'compose_empty', 'error' => Lang::t('_NO_RECIPIENTS_SELECTED')]);

                return;
            }
            $output .=
                '<span class="text_bold">' . Lang::t('_NO_RECIPIENTS_SELECTED') . '</span><br>
                  <a href="'.$write_url.'" class="forma-button mt-5">'.Lang::t('_BACK').'</a>';
//                . Form::openForm('message', $write_url, false, false, 'multipart/form-data')
//                . Form::getHidden('out', 'out', $from)
//                . Form::getHidden('msg_course_filter', 'msg_course_filter', $_POST['msg_course_filter'])
//                . Form::getHidden('message_recipients', 'message[recipients]', $recipients)
//                . Form::openButtonSpace()
//                . Form::getButton('back_recipients', 'back_recipients', Lang::t('_BACK'))
//                . Form::closeButtonSpace()
//                . Form::closeForm();
            cout($output, 'content');

            return;
        }

        $only_users = $acl_man->getUsers($user_selected);
        $only_groups = $acl_man->getGroups($user_selected);

        $output .=
            '<span class="text_bold">' . Lang::t('_RECIPIENTS') . '</span>'
            . '<div class="recipients">';

        if (is_array($only_groups) && !empty($only_groups)) {
            $output .= '<strong>';
            foreach ($only_groups as $group_info) {
                if ($first) {
                    $first = false;
                } else {
                    $attach = ', ';
                }

                $groupid = substr($group_info[ACL_INFO_GROUPID], strrpos($group_info[ACL_INFO_GROUPID], '/') + 1);
                $output .= $attach . $groupid;

                // find user of group
                $members = $acl_man->getGroupAllUser($group_info[ACL_INFO_IDST]);
                $group_users = $acl_man->getUsers($members);
                $output .= ' <span class="message_group_members">( ';
                $m_first = true;
                foreach ($group_users as $user_info) {
                    if ($m_first) {
                        $m_first = false;
                    } else {
                        $attach = ', ';
                    }
                    $output .= $attach
                            . ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
                                    ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
                                    : $acl_man->relativeId($user_info[ACL_INFO_USERID]));
                }
                $output .= ' )</span> ';
            }
            $output .= '</strong>';
        }
        $acl_man->setContext('/');
        if (is_array($only_users) && !empty($only_users)) {
            foreach ($only_users as $user_info) {
                if ($first) {
                    $first = false;
                } else {
                    $attach = ', ';
                }
                $output .= $attach
                    . ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
                            ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
                            : $acl_man->relativeId($user_info[ACL_INFO_USERID]));
            }
        }
        $id_forward = importVar('id_forward', true, 0);
        // only a message the user sent or received is copied into a forward
        $sql_text = "SELECT message.textof, message.title FROM %adm_message AS message WHERE message.idMessage = '" . $id_forward . "'"
            . ' AND ' . self::viewerScope('message', (int) $id_forward);
        $title = '';
        $text_message = '';
        if ($message_forward = $this->db->fetch_row(sql_query($sql_text))) {
            list($text_message, $title) = $message_forward;
            $title = 'Reply: ' . $title;
            $text_message = '<br /><br /><font color="#808080">-------<br /><br />' . $text_message . '</font>';
        }

        $write_url = $this->mvc_urls
            ? 'index.php?r=message/write'
            : $um->getUrl('op=writemessage');

        $validation_js = '<script type="text/javascript">
                YAHOO.util.Event.onDOMReady(function() {
                    var form = document.getElementById("message");
                    if (form) {
                        YAHOO.util.Event.addListener(form, "submit", function(e) {
                            // Check if this is the send button submission
                            var submitButton = document.activeElement;
                            if (submitButton && (submitButton.name === "undo" || submitButton.name === "back_recipients")) {
                                // Allow back/undo buttons to work even with empty fields
                                return true;
                            }

                            // Clear previous validation states
                            var allInputs = document.querySelectorAll("#message input, #message textarea");
                            allInputs.forEach(function(input) {
                                input.style.border = "";
                                var oldAlert = input.closest("div")?.querySelector(".alert-danger");
                                if (oldAlert) oldAlert.remove();
                            });

                            var valid = true;
                            var subjectEmpty = false;
                            var messageEmpty = false;

                            // Validate subject field
                            var subjectField = document.getElementById("message_subject");
                            if (subjectField && subjectField.value.trim() === "") {
                                subjectEmpty = true;
                            }

                            // Validate message textarea (TinyMCE)
                            var messageField = document.getElementById("message_textof");
                            var messageContent = "";
                            if (typeof tinyMCE !== "undefined" && tinyMCE.get("message_textof")) {
                                messageContent = tinyMCE.get("message_textof").getContent();
                            } else if (messageField) {
                                messageContent = messageField.value;
                            }

                            if (messageContent.trim() === "" || messageContent.trim() === "<p></p>" || messageContent.trim() === "<p><br></p>") {
                                messageEmpty = true;
                            }

                            // Show combined error if both fields are empty
                            if (subjectEmpty && messageEmpty) {
                                LMSNotification.error("Please fill in both subject and message.");
                                if (subjectField) subjectField.style.border = "1px solid red";
                                if (messageField) messageField.style.border = "1px solid red";
                                valid = false;
                            } else {
                                // Show specific errors for individual empty fields
                                if (subjectEmpty) {
                                    LMSNotification.error("Subject cannot be blank.");
                                    if (subjectField) subjectField.style.border = "1px solid red";
                                    valid = false;
                                }
                                if (messageEmpty) {
                                    LMSNotification.error("Message cannot be blank.");
                                    if (messageField) messageField.style.border = "1px solid red";
                                    valid = false;
                                }
                            }

                            if (!valid) {
                                YAHOO.util.Event.preventDefault(e);
                                throw new Error("Form Validation Failed");
                            }

                            return valid;
                        });
                    }
                });
            </script>';

        if ($this->isOneGovMailbox()) {
            $recipient_names = [];
            foreach ((is_array($only_groups) ? $only_groups : []) as $group_info) {
                $recipient_names[] = html_entity_decode(substr($group_info[ACL_INFO_GROUPID], strrpos($group_info[ACL_INFO_GROUPID], '/') + 1), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            foreach ((is_array($only_users) ? $only_users : []) as $user_info) {
                $recipient_names[] = $this->mailUserName($user_info, $acl_man);
            }
            $max_mb = min(iniSizeToMb(ini_get('post_max_size')), iniSizeToMb(ini_get('upload_max_filesize')));

            $this->renderMailbox('compose', [
                'view' => 'compose',
                'compose' => [
                    'form_open' => Form::openForm('message', $write_url, false, false, 'multipart/form-data')
                        . Form::getHidden('out', 'out', $from)
                        . Form::getHidden('msg_course_filter', 'msg_course_filter', array_key_exists('msg_course_filter', $_POST) ? $_POST['msg_course_filter'] : 0)
                        . Form::getHidden('message_recipients', 'message[recipients]', $recipients),
                    'form_close' => Form::closeForm(),
                    'recipients' => $recipient_names,
                    'subject' => html_entity_decode((string) (isset($_POST['message']['subject']) ? $_POST['message']['subject'] : $title), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'priorities' => $prio_arr,
                    'priority' => (string) (isset($_POST['message']['priority']) ? $_POST['message']['priority'] : 3),
                    'editor' => loadHtmlEditor('message', 'message_textof', 'message_textof', isset($_POST['message_textof']) ? $_POST['message_textof'] : "$text_message", 'textarea', false, false),
                    'max_mb' => $max_mb,
                    'errors' => $validation_errors,
                    'script' => $validation_js,
                ],
            ]);

            return;
        }

        $output .=
            '</div><br />'
            . Form::openForm('message', $write_url, false, false, 'multipart/form-data')
            . Form::getHidden('out', 'out', $from)
            . Form::getHidden('msg_course_filter', 'msg_course_filter', array_key_exists('msg_course_filter', $_POST) ? $_POST['msg_course_filter'] : 0)
            . Form::getHidden('message_recipients', 'message[recipients]', $recipients)

            . Form::getTextfield(Lang::t('_SUBJECT'), 'message_subject', 'message[subject]', 255,
                (isset($_POST['message']['subject']) ? $_POST['message']['subject'] : "$title"))

            . Form::getDropdown(Lang::t('_PRIORITY'), 'message_priority', 'message[priority]', $prio_arr,
                (isset($_POST['message']['priority']) ? $_POST['message']['priority'] : 3))

            . Form::getTextarea('Message', 'message_textof', 'message_textof',
                (isset($_POST['message_textof']) ? $_POST['message_textof'] : "$text_message"))

            . Form::getFilefield(Lang::t('_ATTACHMENT'), 'message_attach', 'message[attach]', 255)
            . Form::openButtonSpace()
            . Form::getButton('back_recipients', 'back_recipients', Lang::t('_BACK'))

            . Form::getButton('sendbtn', 'send', Lang::t('_SEND'))
            . Form::getButton('undo', 'undo', Lang::t('_UNDO'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . $validation_js
            . '</div>';

        cout($output, 'content');
    }

    public function delmessage()
    {
        //checkPerm('view');

        $lang = Tangerine365Language::createInstance('message', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');
        $um = UrlManager::getInstance('message');

        $from = importVar('out');

        $idMessage = sanitizeInt($_GET['id_message']);
        if (isset($_GET['confirm'])) {
            $re = true;
            $del_query = "
			UPDATE %adm_message_user
			SET deleted = '" . _OPERATION_SUCCESSFUL . "'
			WHERE idUser='" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND idMessage = $idMessage";
            if (!sql_query($del_query)) {
                if ($from === 'out') {
                    Util::jump_to('index.php?r=message/show&active_tab=outbox&result=err');
                }
                Util::jump_to('index.php?r=message/show&active_tab=inbox&result=err');
                //Util::jump_to('index.php?r=message/show $from == 'out' ? '&active_tab=outbox' : '').'&result=err'));
            }

            // only this user's copy is deleted; the message and its attachment go once nobody keeps one
            // (same rule as MessageLms::deleteMessage)
            list($kept) = $this->db->fetch_row(sql_query("
			SELECT COUNT(*)
			FROM %adm_message_user
			WHERE idMessage = $idMessage AND (deleted = '" . _MESSAGE_VALID . "' OR deleted IS NULL)"));
            if ((int) $kept === 0) {
                list($attach) = $this->db->fetch_row(sql_query("
				SELECT attach
				FROM %adm_message
				WHERE idMessage = $idMessage"));
                if ($attach != '') {
                    // a file that is already gone must not keep the message rows alive
                    $this->deleteAttach($attach);
                }
                if (!sql_query("
				DELETE FROM %adm_message_user
				WHERE idMessage = $idMessage")) {
                    if ($from === 'out') {
                        Util::jump_to('index.php?r=message/show&active_tab=outbox&result=err');
                    }
                    Util::jump_to('index.php?r=message/show&active_tab=inbox&result=err');
                    //Util::jump_to('index.php?r=message/show $from == 'out' ? '&active_tab=outbox' : '').'&result=err'));
                }
                if (!sql_query("
				DELETE FROM %adm_message
				WHERE idMessage = $idMessage")) {
                    if ($from === 'out') {
                        Util::jump_to('index.php?r=message/show&active_tab=outbox&result=err');
                    }
                    Util::jump_to('index.php?r=message/show&active_tab=inbox&result=err');
                    //Util::jump_to('index.php?r=message/show $from == 'out' ? '&active_tab=outbox' : '').'&result=err'));
                }
            }

            \Tangerine365\lib\Audit\AuditLog::record('Message Deletion', [
                'summary' => 'Message deleted by user',
                'event_type' => 'message.deleted',
                'category' => 'message',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('message', $idMessage, null, ['label' => 'Message']),
                'context' => ['Mailbox' => $from === 'out' ? 'Outbox' : 'Inbox'],
            ]);

            $_filter = importVar('msg_course_filter');
            if (($_filter != '') && ($_filter != false)) {
                $add_filter = '&msg_course_filter=' . $_filter;
            } else {
                $add_filter = '';
            }

            if ($from === 'out') {
                Util::jump_to('index.php?r=message/show&active_tab=outbox&result=ok_del' . $add_filter);
            }
            Util::jump_to('index.php?r=message/show&active_tab=inbox&result=ok_del' . $add_filter);
            //Util::jump_to('index.php?r=message/show $from == 'out' ? '&active_tab=outbox' : '').'&result=ok_del'));
        } else {
            list($title) = $this->db->fetch_row(sql_query("
			SELECT title
			FROM %adm_message
			WHERE idMessage = $idMessage"));

            $page_title = [
                'index.php?r=message/show'.($from == 'out' ? '&active_tab=outbox' : '') => Lang::t('_MESSAGES'),
                Lang::t('_DEL'),
            ];

            $_filter = importVar('msg_course_filter');
            $add_filter = '';
            if (($_filter != '') && ($_filter != false)) {
                $add_filter = '&msg_course_filter=' . $_filter;
            }

            $output = '';
            $output .=
                $this->messageGetTitleArea($page_title, 'message')
                . '<div class="std_block">'
                . getDeleteUi(Lang::t('_AREYOUSURE'),
                                '<span>' . Lang::t('_TITLE') . ' : </span> "' . $title,
                                true,
                                // $um->getUrl('op=delmessage&id_message=' . $_GET['id_message']
                                // $um->getUrl(($from == 'out' ? '&active_tab=outbox' : ''))
                                // back through delmessage() (deleteTask); message/delete_message is the list's JSON endpoint
                                'index.php?r=message/delete&id_message=' . (int) $_GET['id_message']
                                    . ($from == 'out' ? '&out=out' : '') . '&confirm=1' . $add_filter,
                                'index.php?r=message/show'.($from == 'out' ? '&active_tab=outbox' : '')
                            )
                . '</div>';

            cout($output, 'content');
        }
    }

    //-----------------------------------------------------------------//

    /** SQL condition: the current user sent the message, or is one of its recipients. */
    private static function viewerScope(string $alias, int $idMessage): string
    {
        $idUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        return "({$alias}.sender = {$idUser} OR EXISTS (SELECT 1 FROM %adm_message_user AS mu"
            . " WHERE mu.idMessage = {$idMessage} AND mu.idUser = {$idUser}))";
    }

    public function readmessage()
    {
        //checkPerm('view');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');
        $um = UrlManager::getInstance('message');

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $from = importVar('out');

        $idMessage = sanitizeInt($_GET['id_message']);
        $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        // check the viewer rights
        $re_viewer = sql_query("
		SELECT *
		FROM %adm_message_user
		WHERE idMessage = $idMessage AND idUser = $idUser ");
        if (!$this->db->num_rows($re_viewer)) {
            self::message();

            return;
        }

        $params = [
            'id_message' => $idMessage
        ];
        $query_read = getQUery('MessageModule','readmessage',$params);
        $re_user = sql_query($query_read);

        list($sender, $posted, $title, $textof, $attach, $priority) = $this->db->fetch_row(sql_query("
		SELECT sender, posted, title, textof, attach, priority
		FROM %adm_message
		WHERE idMessage = $idMessage"));

        $sender_info = $acl_man->getUser($sender, false);

        $author = ($sender_info[ACL_INFO_LASTNAME] . $sender_info[ACL_INFO_FIRSTNAME] == '' ?
                        $acl_man->relativeId($sender_info[ACL_INFO_USERID]) :
                        $sender_info[ACL_INFO_LASTNAME] . ' ' . $sender_info[ACL_INFO_FIRSTNAME]);

        $title_url = $this->mvc_urls
            ? 'index.php?r=message/show' . ($from == 'out' ? '&active_tab=outbox' : '')
            : $um->getUrl(($from == 'out' ? '&active_tab=outbox' : ''));
        $page_title = [
            $title_url => Lang::t('_MESSAGES'),
            Lang::t('_READ') . ' : ' . $title,
        ];

        $download_url = $this->mvc_urls
            ? 'index.php?r=message/download&id_message=' . $idMessage
            : $um->getUrl('op=download&id_message=' . $idMessage);

        $output = '';
        $output .=
            $this->messageGetTitleArea($page_title, 'message')
            . '<div class="std_block">'

            . '<h2 class="message_title"><b>' . Lang::t('_TITLE') . ': </b>' . $title . '</h2>'
            . '<br/>'
            . '<p><b>' . Lang::t('_SENDER') . ' : </b>' . $author . '</p>'
            . '<p><b>' . Lang::t('_DATE') . ' : </b>' . Format::date($posted) . '</p>'
            . '<br/>'
            . '<p><b>' . Lang::t('_TEXTOF') . '</b></p>'
            . '<div>' . $textof . '</div>'
            . '<br />'
            . ($attach != ''
                ? '<div class="message_attach"><span class="text_bold">' . Lang::t('_ATTACHMENT') . ' : </span>'
                    . '<a href="' . $download_url . '">'
                    . '<img src="' . getPathImage('fw') . mimeDetect($attach) . '" alt="' . Lang::t('_MIME') . '" />' . preg_replace('/^\d*_\d*_\d*_(.*)/is', '$1', $attach) . '</a></div>'
                : '');
        $sender_arr[$sender_info[ACL_INFO_IDST]] = $sender_info[ACL_INFO_IDST];
        if ($sender == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) {
            $reply_url = $this->mvc_urls
                    ? "index.php?r=message/add&id_forward=$idMessage"
                    : $um->getUrl("op=addmessage&id_forward=$idMessage");
            $output .= '<p class="message_reply"><a href="' . $reply_url . '">' . Lang::t('_NEXT') . '</a></p>';
        } else {
            $reply_url = $this->mvc_urls
                    ? 'index.php?r=message/write&reply_recipients=' . urlencode(Util::serialize($sender_arr))
                    : $um->getUrl('op=writemessage&reply_recipients=' . urlencode(Util::serialize($sender_arr)));
            $output .= '<p class="message_reply"><a href="' . $reply_url . '">' . Lang::t('_REPLY') . '</a></p>';
        }
        $output .= '</div>';

        if ($this->isOneGovMailbox()) {
            $is_mine = $sender == $idUser;
            $recipients = [];
            if ($is_mine) {
                // only the sender sees who else received the message
                $re_recipients = sql_query("
                    SELECT idUser FROM %adm_message_user
                    WHERE idMessage = $idMessage AND idUser <> $idUser");
                while ($re_recipients && (list($id_recipient) = sql_fetch_row($re_recipients))) {
                    $recipient_info = $acl_man->getUser($id_recipient, false);
                    if ($recipient_info) {
                        $recipients[] = $this->mailUserName($recipient_info, $acl_man);
                    }
                }
            }
            list(, $priority_label, $priority_tone) = self::decodePriority($priority);
            $sender_name = $sender_info ? $this->mailUserName($sender_info, $acl_man) : '';

            $this->renderMailbox($is_mine ? 'outbox' : 'inbox', [
                'view' => 'read',
                'message' => [
                    'id' => $idMessage,
                    'subject' => $this->mailText($title),
                    'sender' => $sender_name,
                    'is_mine' => $is_mine,
                    'recipients' => $recipients,
                    'date' => $this->mailDate($posted),
                    'priority' => $priority >= 4 ? ['label' => $priority_label, 'tone' => $priority_tone] : null,
                    'body' => $textof,
                    'attach' => $attach != '' ? [
                        'name' => preg_replace('/^\d*_\d*_\d*_(.*)/is', '$1', $attach),
                        'url' => $download_url,
                    ] : null,
                    'reply_url' => $reply_url,
                    // a message you sent reopens in compose with its text quoted (id_forward)
                    'reply_label' => $is_mine ? 'Forward' : Lang::t('_REPLY'),
                    'back_url' => $is_mine ? 'index.php?r=message/outbox' : 'index.php?r=message/show',
                    'del_url' => $this->isMessageAdmin()
                        ? 'index.php?r=message/delete&id_message=' . $idMessage . ($is_mine ? '&out=out' : '')
                        : null,
                ],
            ]);

            return;
        }

        cout($output, 'content');
    }

    public function download()
    {
        //checkPerm('view');

        require_once _base_ . '/lib/lib.download.php';

        //find selected file
        $idMessage = sanitizeInt($_GET['id_message']);

        // only the attachment of a message the user sent or received
        list($filename) = $this->db->fetch_row(sql_query("
		SELECT attach
		FROM %adm_message AS message
		WHERE idMessage = $idMessage AND " . self::viewerScope('message', (int) $idMessage)));

        if (!$filename) {
            $output = getErrorUi('Sorry, such file does not exist!');
            cout($output, 'content');

            return;
        }
        //recognize mime type
        $extens = array_pop(explode('.', $filename));
        if(fsMethod()){
            $path = \Tangerine365\lib\Get::cfg("fsfilepath"). _PATH_MESSAGE. $filename;
            downloadFiles($path, $filename);
        }else{
            sendFile(_PATH_MESSAGE, $filename, $extens);
        }
    }

    public function messageGetTitleArea($text, $image = '', $alt_image = '')
    {
        $res = getTitleArea($text, $image = '', $alt_image = '');
        return $res;
    }

    public static function quickSendMessage($sender, $recipients, $subject, $textof)
    {
        if (!is_array($recipients)) {
            $recipients = [$recipients];
        }

        $query_mess = "
		INSERT INTO %adm_message
		( idCourse, sender, posted, title, textof, attach, priority ) VALUES
		(
			'0',
			'" . $sender . "',
			'" . date('Y-m-d H:i:s') . "',
			'" . $subject . "',
			'" . $textof . "',
			'',
			'3'
		)";
        if (!self::$db->query($query_mess)) {
            return false;
        }
        list($id_message) = self::$db->fetch_row(self::$db->query('SELECT LAST_INSERT_ID()'));

        $re = true;
        $recipients[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $logged_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        foreach ($recipients as $id_recipient) {
            $params = [
                'id_message' => $id_message,
                'id_recipient' => $id_recipient,
                'logged_user' => $logged_user
            ];
            $query_recipients = getQUery('MessageModule','quickSendMessage',$params);
            $re = $re && self::$db->query($query_recipients);
        }

        \Tangerine365\lib\Audit\AuditLog::record('Message Sent', [
            'summary' => $re ? 'Message sent' : 'Message sent (some recipients could not be reached)',
            'event_type' => 'message.sent',
            'category' => 'message',
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_PARTIAL,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('message', $id_message, stripslashes((string) $subject), ['label' => 'Message']),
            'related' => \Tangerine365\lib\Audit\AuditLog::users(array_values(array_diff($recipients, [$logged_user]))),
            'related_total' => count(array_diff($recipients, [$logged_user])),
            'related_label' => 'Recipients',
        ]);

        return $re;
    }

    public function getAccessList($resourceId) : array {


        return [];
    }

    public function setAccessList($resourceId, array $selection) : bool {

        $this->session->set('message_recipients', $selection);
        $this->session->save();
        return true;
    }

}

function messageDispatch($op, $mvc = false)
{
    if (isset($_POST['undo'])) {
        $op = 'message';
    }
    if (isset($_POST['okselector'])) {
        $op = 'writemessage';
    }
    if (isset($_POST['cancelselector'])) {
        $op = 'message';
    }
    if (isset($_POST['back_recipients'])) {
        $op = 'addmessage';
    }

    $module = new MessageModule($mvc);

    switch ($op) {
        case 'outbox':
            $module->getOutbox();
            break;
        case 'inbox':
        case 'message':
            $module->message();
         break;
        case 'addmessage':
            $module->addmessage();
         break;
        case 'writemessage':
            $module->writemessage();
         break;
        case 'delmessage':
            $module->delmessage();
         break;
        case 'readmessage':
            $module->readmessage();
         break;
        case 'download':
            $module->download();
         break;
    }
}

// ----------------------------------------------------------------------------

class Man_Message
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
    }

    public function getCountUnreaded($id_user, $courses, $last_access, $return_sum = false)
    {
        if ($return_sum === true) {
            $unreaded = 0;
        } else {
            $unreaded = [];
        }

        $params = [
            'id_user' => $id_user
        ];
        $query_unreaded = getQUery('MessageModule','getCountUnreaded',$params);

        $re_message = sql_query($query_unreaded);
        while (list($id_c, $message) = $this->db->fetch_row($re_message)) {
            if ($return_sum === true) {
                $unreaded += $message;
            } else {
                $unreaded[$id_c] = $message;
            }
        }
        if ($unreaded != 0) {
            return '' . $unreaded . '';
        } else {
            return $unreaded;
        }
    }
}
