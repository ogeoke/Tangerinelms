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

use Tangerine365\lib\Helpers\HelperTool;
use Tangerine365\lib\Helpers\ProfileCards;

const UP_FILE_LIMIT = 8;    // when display shared file limit the number showed in the first page of the profile
const UP_FRIEND_LIMIT = 6; //*DEPRECATED*

const PFL_POLICY_FREE = 0;
const PFL_POLICY_TEACHER = 1;
const PFL_POLICY_FRIENDS = 2; //*DEPRECATED*
const PFL_POLICY_NOONE = 3;
const PFL_POLICY_TEACHER_AND_FRIENDS = 4; //*DEPRECATED*

/**
 * @author Fabio Pirovano
 *
 * @since 3.5.0
 *
 * This class will manage the action with performed by the profile (data access, view, etc.)
 */
class UserProfile
{
  // class var =========================================================

  /**
   * @var int the idst of the user
   */
  public $_id_user;

  /**
   * @var int the idst of the viewer
   */
  public $_id_viewer;

  /**
   * @var bool true if the profile must be printed in edit_mode
   */
  public $_edit_mode = false;

  public $_god_mode = false;

  /**
   * @var array|null 1Gov: breadcrumb set by the page that shows the profile (e.g. a forum author's profile), instead of
   *                 Settings / User Management
   */
  public $og_crumbs = null;

  public $_policy_mode = true;

  /**
   * @var UrlManager the instance of the url manager
   */
  public $_url_man;

  /**
   * @var UserProfileViewer the instance of the profile viewver
   */
  public $_up_viewer;

  /**
   * @var UserProfileData the instance of the profile data manager
   */
  public $_up_data_man;

  /**
   * @var Tangerine365Language the instance of the language manager
   */
  public $_lang;

  public $_module_name;

  public $_platform;

  public $_std_query;

  public $_varname_action;

  public $_use_avatar = true;

  public $_end_url = false;

  // class method =======================================================

  /**
   * class constructor.
   */
  public function __construct($id_user, $edit_mode = false)
  {
    $this->_id_user = $id_user;

    if ($edit_mode !== false) {
      $this->enableEditMode();
    } else {
      $this->disableEditMode();
    }
  }

  // initialize functions ===========================================================

  /**
   * initialize the various class used by this one.
   *
   * @param string $std_query the std_query for the address
   * @param resource_id $db_conn the id of a db connection if different form the standard
   */
  public function init($module_name, $platform, $std_query, $varname_action = 'ap', $db_conn = null)
  {
    $this->_module_name = $module_name;
    $this->_platform = $platform;
    $this->_std_query = $std_query;
    $this->_varname_action = $varname_action;

    $this->_id_viewer = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

    $this->_varname_action = $varname_action;

    $this->initLang($module_name, $platform);

    $this->initDataManager($db_conn);
    $this->initUrlManager($std_query);
    $this->initViewer($varname_action, $platform);

    $this->_setReference();

    $options = ['user_use_avatar' => (Tangerine365\lib\Get::sett('user_use_avatar', 'on') == 'on' ? true : false)];

    $this->_use_avatar = $options['user_use_avatar'];

    $this->addStyleSheet($platform);
  }

  /**
   * instance the viewer class of the profile.
   */
  public function initViewer($varname_action, $platform)
  {
    $this->_up_viewer = new UserProfileViewer($this, $varname_action);
  }

  /**
   * instance the data manager class of the profile.
   *
   * @param resource_id $db_conn the database connnection
   */
  public function initDataManager($db_conn = null)
  {
    $this->_up_data_man = new UserProfileData($db_conn);
  }

  /**
   * initialize the internal url manager instance.
   *
   * @param string $std_query the std_query for the address
   */
  public function initUrlManager($std_query)
  {
    require_once _base_ . '/lib/lib.urlmanager.php';

    $this->_url_man = UrlManager::getInstance();
    $this->_url_man->setStdQuery($std_query);
  }

  /**
   * initialize the internal lang manager.
   *
   * @param string $std_query the std_query for the address
   */
  public function initLang($module_name, $platform)
  {
    $this->_lang = Tangerine365Language::createInstance('profile', 'framework');
  }

  /**
   * set the reference trought the urlmanager, viever and data calsses.
   */
  public function _setReference()
  {
    $this->_up_viewer->setUrlManager($this->_url_man);
    $this->_up_viewer->setDataManager($this->_up_data_man);

    $this->_up_data_man->setUserProfile($this);
  }

  public function setCahceForUsers($arr_user)
  {
    $this->_up_data_man->setCacheForUsers($arr_user);
  }

  // setter and getter functions ==============================================

  /**
   * return the id of the user actually used by the instance of the class.
   *
   * @return int the idst of the user
   */
  public function getIdUser()
  {
    return $this->_id_user;
  }

  /**
   * set the id of the user used by the instance of the class.
   *
   * @param int $id_user the idst of the user to assign
   *
   * @return int the idst of the user assigned
   */
  public function setIdUser($id_user)
  {
    return $this->_id_user = $id_user;
  }

  /**
   * return the id of the user that it's watching the profile.
   *
   * @return int the idst of the viewer
   */
  public function getViewer()
  {
    return $this->_id_viewer;
  }

  /**
   * set the id of the user used by the instance of the class.
   *
   * @param int $id_user the idst of the user to assign
   *
   * @return int the idst of the user assigned
   */
  public function setViewer($id_viewer)
  {
    return $id_viewer === false ? $this->_id_viewer = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() : $this->_id_viewer = $id_viewer;
  }

  /**
   * enable the edit mode for the profile.
   */
  public function enableEditMode()
  {
    $this->_edit_mode = true;
  }

  /**
   * disable the edit mode for the profile.
   */
  public function disableEditMode()
  {
    $this->_edit_mode = false;
  }

  public function enableModViewerPolicy()
  {
    $this->_policy_mod = true;
  }

  public function disableModViewerPolicy()
  {
    $this->_policy_mod = false;
  }

  public function enableGodMode()
  {
    $this->_edit_mode = true;
    $this->_god_mode = true;
  }

  public function disableGodMode()
  {
    $this->_edit_mode = false;
    $this->_god_mode = false;
  }

  /**
   * set the end url, when a flow of action is ended the profile jump to this url.
   */
  public function setEndUrl($url)
  {
    $this->_end_url = $url;
  }

  /**
   * @return UrlManager the url manager manager
   */
  public function &getUrlManager()
  {
    return $this->_url_man;
  }

  /**
   * @return UserProfileData the data manager
   */
  public function &getDataManager()
  {
    return $this->_up_data_man;
  }

  /**
   * @return Tangerine365Language the class used for lang
   */
  public function &getLang()
  {
    return $this->_lang;
  }

  /**
   * @return bool true if the edit mode is acrìtive, false otherwise
   */
  public function editMode()
  {
    return $this->_edit_mode;
  }

  public function godMode()
  {
    return $this->_god_mode;
  }

  public function policyMode()
  {
    return $this->_policy_mode;
  }

  public function useAvatar()
  {
    return $this->_use_avatar;
  }

  // function for standard image display =================================================

  /**
   * add in the head area the style sheet for the profile.
   *
   * @param strng $from_platform the code of the platform, is used to create the path to the correct style sheet
   */
  public function addStyleSheet($from_platform)
  {
    return $this->_up_viewer->addStyleSheet($from_platform);
  }

  /**
   * print the title of the page.
   *
   * @param mixed $text the title of the area, or the array with zone path and name
   * @param string $image the image to load before the title
   *
   * @return string the html code for space open
   */
  public function getTitleArea()
  {
    return $this->_up_viewer->getTitleArea();
  }

  /**
   * Print the head of the module space after the getTitle area.
   *
   * @return string the html code for space open
   */
  public function getHead()
  {
    return $this->_up_viewer->getHead();
  }

  /**
   * Print the footer of the module space.
   *
   * @return string the html code for space close
   */
  public function getFooter()
  {
    return $this->_up_viewer->getFooter();
  }

  /**
   * print the back command in the page.
   *
   * @param string $url the url used for back, if not passed will be setted with the one of the urlmanager
   */
  public function backUi($url = false)
  {
    return $this->_up_viewer->getBackUi($url);
  }

  // function for profile management =======================================================

  /**
   * return the label of the next action.
   *
   * @return string the label of the next action to execute
   */
  public function getAction()
  {
    if (isset($_REQUEST[$this->_varname_action])) {
      return Tangerine365\lib\Get::req($this->_varname_action, DOTY_MIXED, '');
    } else {
      return 'profileview';
    }
  }

  /**
   * this function manage the entire profile, identify the action to perform and do the right sequence of action.
   *
   * @return string the html to display
   */
  public function performAction($viewer = false, $start_action = false)
  {
    $this->setViewer($viewer);

    if ($start_action === false) {
      $start_action = 'profileview';
    }
    $ap = Tangerine365\lib\Get::req($this->_varname_action, DOTY_MIXED, $start_action);
    if (isset($_POST['undo'])) {
      $ap = 'profileview';
    }

    // CV import: upload, review, save, delete
    if (in_array($ap, \Tangerine365\lib\CvImport\CvImportController::ACTIONS, true)) {
      $cv = \Tangerine365\lib\CvImport\CvImportController::handle(
        $ap,
        (int) $this->_id_user,
        function ($action) {
          return $this->_url_man->getUrl($this->_varname_action . '=' . $action);
        },
        'index.php?r=lms/profile/show'
      );
      if ($cv !== null) {
        return $cv['html'] . ($cv['show_profile'] ? $this->getProfile() : '');
      }
    }

    switch ($ap) {
      case 'goprofile':
        $ext_prof = new UserProfile(Tangerine365\lib\Get::req('id_user', DOTY_INT, 0), false);
        $ext_prof->init(
          $this->_module_name,
          $this->_platform,
          $this->_std_query,
          $this->_varname_action
        );

        return $ext_prof->getProfile();

        break;
        // display the mod info gui -------------------------------
      case 'mod_profile':
        return $this->getModUser();

        break;
      case 'mod_password':
        if (is1GovAccountLocked((int) $this->_id_user)) {
          return getErrorUi('Your password is managed in Gov Workspace.');
        }
        return $this->_up_viewer->getUserPwdModUi();

        break;

      case 'mod_policy':
        return $this->_up_viewer->modUserPolicyGui();

        break;
        // save modified info of the user -------------------------
      case 'save_policy':
        if ($this->_up_data_man->setFieldAccessList($this->_id_user, $this->_up_viewer->getFilledPolicy())) {
          // all ok --------------------------------------
          $this->_up_viewer->unloadUserData();

          if ($this->_end_url !== false) {
            Util::jump_to($this->_end_url);
          }

          return getResultUi($this->_lang->def('_OPERATION_SUCCESSFUL'))
            . $this->getProfile();
        } else {
          // some error saving ---------------------------
          return getErrorUi($this->_lang->def('_FAILSAVEPOLICY'))
            . $this->_up_viewer->modUserPolicyGui();
        }

        break;
        // save modified info of the user -------------------------
      case 'saveinfo':
        if (!$this->checkUserInfo()) {
          // some error in data filling ------------------
          return getErrorUi($this->_last_error)
            . $this->getModUser();
        }
        $model = new UsermanagementAdm();
        $oldUserdata = $model->getProfileData($this->_id_user);

        if ($this->saveUserInfo()) {
          // all ok --------------------------------------
          $this->_up_viewer->unloadUserData();

          if ($this->_end_url !== false) {
            Util::jump_to($this->_end_url);
          }
          if (isset($_GET['modname']) && $_GET['modname'] == 'reservation') {
            require_once _lms_ . '/lib/lib.reservation.php';
            $id_event = Tangerine365\lib\Get::req('id_event', DOTY_INT, 0);
            $man_res = new Man_Reservation();
            $result = $man_res->addSubscription(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $id_event);
            Util::jump_to('index.php?modname=reservation&op=reservation');
          } else {
            //TODO: EVT_OBJECT (§)
            // SET EDIT USER EVENT
            //$event = new \appCore\Events\Core\User\UsersManagementEditEvent();
            //$event->setType('single');
            //$event->setUser($model->getProfileData($this->_id_user));
            //$event->setOldUser($oldUserdata);
            //TODO: EVT_LAUNCH (&)
            //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementEditEvent::EVENT_NAME, $event);

            require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.eventmanager.php');

            $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($this->_id_user, false);

            $reg_code = null;
            $uma = new UsermanagementAdm();
            if ($nodes = $uma->getUserFolders($this->_id_user)) {
              $idst_oc = array_keys($nodes)[0];

              if ($query = sql_query("SELECT idOrg FROM %adm_org_chart_tree WHERE idst_oc = $idst_oc LIMIT 1")) {
                $reg_code = sql_fetch_object($query)->idOrg;
              }
            }

            $array_subst = [
              '[url]' => Tangerine365\lib\Get::site_url(),
              '[dynamic_link]' => getCurrentDomain($reg_code) ?: Tangerine365\lib\Get::site_url(),
              '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
              '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
              '[username]' => $this->_id_user,
            ];

            // message to user that is odified
            $msg_composer = new EventMessageComposer();

            $msg_composer->setSubjectLangText('email', '_EVENT_MOD_USER_SBJ', false);
            $msg_composer->setBodyLangText('email', '_EVENT_MOD_USER_TEXT', $array_subst);

            $msg_composer->setBodyLangText('sms', '_EVENT_MOD_USER_TEXT_SMS', $array_subst);

            $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

            $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
            $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

            $recipients = $acl_manager->getGroupAllUser($permission_godadmin);
            $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));

            createNewAlert(
              'UserModSuperAdmin',
              'directory',
              'edit',
              '1',
              'User ' . $uinfo[ACL_INFO_USERID] . ' was modified',
              $recipients,
              $msg_composer
            );

            return getResultUi($this->_lang->def('_OPERATION_SUCCESSFULPROFILE')) . $this->getProfile();
          }
        } else {
          // some error saving ---------------------------
          return getErrorUi($this->_lang->def('_OPERATION_FAILURE'))
            . $this->getModUser();
        }
        break;
        // save password -----------------------------------------
      case 'savepwd':
        if (is1GovAccountLocked((int) $this->_id_user)) {
          return getErrorUi('Your password is managed in Gov Workspace.');
        }
        $re = $this->_up_viewer->checkUserPwd();
        if ($re !== true) {
          // some error in data filling --------------------
          return getErrorUi($re)
            . $this->_up_viewer->getUserPwdModUi();
        }
        if ($this->saveUserPwd()) {
          // all ok ----------------------------------------
          $this->_up_viewer->unloadUserData();

          // SET EDIT CHANGE PASSWORD EVENT
          //TODO: EVT_OBJECT (§)
          //$event = new \appCore\Events\Core\User\UsersManagementChangePasswordEvent();
          //$model = new UsermanagementAdm();
          //$event->setUser($model->getProfileData($this->_id_user));
          //$event->setFilledPwd($this->_up_viewer->getFilledPwd());
          //TODO: EVT_LAUNCH (&)
          //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\User\UsersManagementChangePasswordEvent::EVENT_NAME, $event);

          if ($this->_end_url !== false) {
            Util::jump_to($this->_end_url);
          }

          $out = getResultUi($this->_lang->def('_OPERATION_SUCCESSFULPWD'));

          if (Tangerine365\lib\Get::sett('profile_modify') == 'limit') {
            // maybe is better if we display only the confirmation message if all is ok, but if you
            // want something else add the code here
          } elseif (Tangerine365\lib\Get::sett('profile_modify') == 'allow') {
            $out .= $this->getProfile();
          }

          return $out;
        } else {
          // some error saving ----------------------------
          return getErrorUi($this->_lang->def('_OPERATION_FAILURE'))
            . $this->_up_viewer->getUserPwdModUi();
        }
        break;

      case 'uploadavatar':
        return $this->_up_viewer->modAvatarGui();
        break;
      case 'saveavatar':
          $avatar= $this->_up_viewer->getFilledAvatar();
          if(!in_array($avatar,['delete_current','nop'])){
              if(($rejection = Validator::imageUploadRejection($avatar['tmp_name'], $avatar['name'])) !== null){
                  return $this->_up_viewer->modAvatarGui().getErrorUi("Error: The file type is not allowed. Please upload a valid file. ($rejection)");
              }
              //check if file being uploaded is an executable or we application file
              if(Validator::isExecutableOrWebAppFile($avatar['tmp_name'])){
                  return $this->_up_viewer->modAvatarGui().getErrorUi("Error: The file type is not allowed. Please upload a valid file.");
              }
              if(!Validator::validateImage($avatar['tmp_name'])){
                  return $this->_up_viewer->modAvatarGui().getErrorUi("Error: The file type is not valid. Please upload a valid image file.");
              }
          }
        if ($this->saveUserAvatar()) {
          // all ok --------------------------------------
          $this->_up_viewer->unloadUserData();

          if ($this->_end_url !== false) {
            Util::jump_to($this->_end_url);
          }

          return getResultUi($this->_lang->def('_OPERATION_SUCCESSFULAVATAR'))
            . $this->getProfile();
        } else {
          // some error saving ---------------------------
          \Tangerine365\lib\Tangerine365::removeErrors(); // already reported here, must not resurface on a later page
          return getErrorUi($this->_lang->def('_OPERATION_FAILURE'))
            . $this->_up_viewer->modAvatarGui();
        }
        break;
        // teacher curriculum
      case 'del_teach_curric':
        return $this->_up_viewer->delTeacherCurriculumGui();
        break;
      case 'mod_teach_curric':
        return $this->_up_viewer->modTeacherCurriculumGui();
        break;
      case 'save_teach_curric':
        if ($this->_up_data_man->saveTeacherCurriculumAndPublication($this->_id_user, $this->_up_viewer->getFilledCurriculum(), false)) {
          // all ok --------------------------------------
          $this->_up_viewer->unloadUserData();

          if ($this->_end_url !== false) {
            Util::jump_to($this->_end_url);
          }

          return getResultUi($this->_lang->def('_OPERATION_SUCCESSFULCURRICULUM'))
            . $this->getProfile();
        } else {
          // some error saving ---------------------------
          return getErrorUi($this->_lang->def('_OPERATION_FAILURE'))
            . $this->_up_viewer->modTeacherCurriculumGui();
        }
        break;
      case 'mod_teach_publ':
        return $this->_up_viewer->modTeacherPublicationsGui();
        break;
      case 'save_teach_publ':
        if ($this->_up_data_man->saveTeacherCurriculumAndPublication($this->_id_user, false, $this->_up_viewer->getFilledPublications())) {
          // all ok --------------------------------------
          $this->_up_viewer->unloadUserData();

          if ($this->_end_url !== false) {
            Util::jump_to($this->_end_url);
          }

          return getResultUi($this->_lang->def('_OPERATION_SUCCESSFULPUBLICATIONS'))
            . $this->getProfile();
        } else {
          // some error saving ---------------------------
          return getErrorUi($this->_lang->def('_FAILSAVEPUBLICATIONS'))
            . $this->_up_viewer->modTeacherPublicationsGui();
        }
        break;
        // display the profile ------------------------------------
      case 'view_files':
        $this->_id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        return $this->_up_viewer->getViewUserFiles();
        break;
      case 'file_details':
        $this->_id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        return $this->_up_viewer->getViewUserFileDetail();
        break;
      case 'mod_profiledetail':
        return $this->_up_viewer->getProfileDetailGui();
        break; // save modified info of the user -------------------------
      case 'save_profiledetail':
        if (!$this->checkUserInfo()) {
          // some error in data filling ------------------
          return getErrorUi($this->_last_error)
            . $this->_up_viewer->getProfileDetailGui();
        }
        $model = new UsermanagementAdm();

        if ($this->saveProfileDetail()) {
          // all ok --------------------------------------
          $this->_up_viewer->unloadUserData();

          if ($this->_end_url !== false) {
            Util::jump_to($this->_end_url);
          }
          return getResultUi($this->_lang->def('_OPERATION_SUCCESSFULPROFILE')) . $this->getProfile();
        } else {
          // some error saving ---------------------------
          return getErrorUi($this->_lang->def('_OPERATION_FAILURE'))
            . $this->_up_viewer->getProfileDetailGui();
        }
        break;

      case 'profileview':
      default:
        return $this->getProfile();
        break;
    }
  }

  public function getUserInfo($viewer = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    return $this->_up_viewer->getUserInfo();
  }

  public function manualLoadUserData($user_info)
  {
    $this->_up_viewer->manualLoadUserData($user_info);
  }

  public function userIdMailProfile($picture = false, $viewer = false, $intest = true)
  {
    $this->setViewer($viewer);

    return $this->_up_viewer->userIdMailProfile($picture, $viewer, $intest);
  }

  /**
   * show user profile, print the standard user profile for the user considering the user setting.
   *
   * @param int $viewer_id the id of the user that has request the profile, it is used for the permission
   */
  public function getProfile($viewer = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    // save the users view of the profile
    if ($this->_id_viewer != $this->_id_user) {
      if ($this->_id_viewer == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
          $this->_up_data_man->addView($this->_id_user, $this->_id_viewer);
        }
      } else {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $id_anonymous = $acl_man->getAnonymousId();
        if ($this->_id_viewer !== $id_anonymous) {
          $this->_up_data_man->addView($this->_id_user, $this->_id_viewer);
        }
      }
    }
    // user info in general ( name, surname, custom fields, ... )
        return $this->_up_viewer->getUserInfo()

      // // Other user info
      // . $this->_up_viewer->getOtherUserInfo()

      // // user info abput the community (stats, friend list, ...)
      // . $this->_up_viewer->getCommunityInfo()

      // teacher profile, if the user is a teacher
      . $this->getUserTeacherProfile();
  }

  /**
   * show a reduced version of the user profile.
   *
   * @param int $viewer_id the id of the user that has request the profile, it is used for the permission
   * @param string $picture the size of the picture, small, medium, big
   */
  public function tinyUserInfo($viewer = false, $picture = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    return $this->_up_viewer->tinyUserInfo($picture);
  }

  /**
   * show only the essential info of a user.
   *
   * @param int $viewer_id the id of the user that has request the profile, it is used for the permission
   * @param string $picture the size of the picture, small, medium, big
   */
  public function minimalUserInfo($viewer = false, $picture = false, $link_to = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    return $this->_up_viewer->minimalUserInfo($picture, $link_to);
  }

  public function homeUserProfile($picture = false, $viewer = false, $intest = true)
  {
    $this->setViewer($viewer);

    return $this->_up_viewer->homeUserProfile($picture, $viewer, $intest);
  }

  public function homePhotoProfile($picture = false, $viewer = false, $intest = true)
  {
    $this->setViewer($viewer);

    return $this->_up_viewer->homePhotoProfile($picture, $viewer, $intest);
  }

  /**
   * show only username and avatar.
   *
   * @param int $viewer_id the id of the user that has request the profile, it is used for the permission
   * @param string $picture the size of the picture, small, medium [=default], big
   */
  public function getUserPanelData($viewer = false, $picture = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    return $this->_up_viewer->getUserPanelData($picture);
  }

  /**
   * show user profile, print the modification mask for user profile for the user considering the user setting.
   *
   * @param int $viewer_id the id of the user that has request the profile, it is used for the permission
   */
  public function getModUser()
  {
    return $this->_up_viewer->getUserInfoModUi();
  }

  /**
   * return the resolved username (lastname firstaname or, if blank the userid).
   *
   * @param bool $name_only if true when resolve use only the firstname of the user
   *
   * @return string the resolved username
   */
  public function resolveUsername($name_only = false)
  {
    return $this->_up_viewer->resolveUsername($name_only);
  }

  /**
   * check the user info filled in the mod gui.
   *
   * @return bool true if all data was filled correctly, false in case of trouble, you can find the error in $this->_last_error
   */
  public function checkUserInfo()
  {
    $re = $this->_up_viewer->checkUserInfo();
    if ($re === true) {
      return true;
    }
    $this->_last_error = $re;

    return false;
  }

  /**
   * save the user info displaied by  the mod gui.
   *
   * @return bool true if all data was saved correctly, false in case of trouble
   */
  public function saveUserInfo()
  {
    $filled = $this->_up_viewer->getFilledData();

    return $this->_up_data_man->saveUserData($this->_id_user, $filled, true, true);
  }

  public function saveProfileDetail()
  {
    $filled = $this->_up_viewer->getFilledProfileData();

    return $this->_up_data_man->saveProfileData($this->_id_user, $filled);
  }

  /**
   * save the user password displaied by  the mod gui.
   *
   * @return bool true if all data was saved correctly, false in case of trouble
   */
  public function saveUserPwd()
  {
    $filled = $this->_up_viewer->getFilledPwd();

    return $this->_up_data_man->saveUserPwd($this->_id_user, $filled);
  }

  public function getUserPhotoOrAvatar($dimension = 'medium')
  {
    return $this->_up_viewer->getAvailablePhotoAvatar($dimension);
  }

  /**
   * save the user avatar displaied by the mod avatar gui.
   *
   * @return bool true if all data was saved correctly, false in case of trouble
   */
  public function saveUserAvatar()
  {
    $avatar = $this->_up_viewer->getFilledAvatar();
    if ($avatar == 'delete_current') {
      return $this->_up_data_man->deleteAvatarData($this->_id_user);
    } elseif ($avatar == 'nop') {
      return true;
    }

    return $this->_up_data_man->saveAvatarData($this->_id_user, $avatar, $this->_up_viewer->max_dim_avatar, $this->_up_viewer->max_dim_avatar);
  }

  /**
   * return teacher profile.
   */
  public function getUserTeacherProfile($viewer = false, $link_to = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    require_once _base_ . '/lib/lib.platform.php';
    $pl_man = &PlatformManager::CreateInstance();

    if ($pl_man->isLoaded('lms')) {
      return $this->_up_viewer->getUserTeacherProfile($this->_id_user, $link_to);
    } else {
      return '';
    }
  }

  /**
   * return some stats for the user relative to the lms platform.
   */
  public function getUserLmsStat($viewer = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    require_once _base_ . '/lib/lib.platform.php';
    $pl_man = &PlatformManager::CreateInstance();

    //if($pl_man->isLoaded('lms')) {

    //if($this->_up_data_man->isTeacher($this->_id_user)) {

    $user_stat = $this->_up_data_man->getUserCourseStat($this->_id_user);

    return $this->_up_viewer->getUserCourseStatUi($user_stat);
    //}
    //}
    return '';
  }

  /**
   * return list of competences of the user.
   */
  public function getUserCompetencesList($viewer = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    require_once _base_ . '/lib/lib.platform.php';
    $pl_man = &PlatformManager::CreateInstance();

    //	if($pl_man->isLoaded('lms')) {
    $user_comp = $this->_up_data_man->getUserCompetences($this->_id_user);

    return $this->_up_viewer->getUserCompetences($user_comp);
    //}
    //return '';
  }

  /**
   * return list of competences of the user.
   */
  public function getUserFunctionalRolesList($viewer = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    require_once _base_ . '/lib/lib.platform.php';
    $pl_man = &PlatformManager::CreateInstance();

    //if($pl_man->isLoaded('lms')) {
    $user_fncroles = $this->_up_data_man->getUserFunctionalRoles($this->_id_user);

    return $this->_up_viewer->getUserFunctionalRoles($user_fncroles);
    //}
    //return '';
  }

  public function getUserGroupsList($viewer = false)
  {
    if ($viewer !== false) {
      $this->setViewer($viewer);
    }

    require_once _base_ . '/lib/lib.platform.php';
    $pl_man = &PlatformManager::CreateInstance();

    //if($pl_man->isLoaded('lms')) {
    $user_groups = $this->_up_data_man->getUserGroupsList($this->_id_user);

    return $this->_up_viewer->getUserGroupsList($user_groups);
    //}
    //return '';
  }
}

// ========================================================================================================== //
// ========================================================================================================== //
// ========================================================================================================== //

/**
 * @category library
 *
 * @author Fabio Pirovano
 *
 * @since 3.1.0
 *
 * This class will manage the display of the data readed by the data manager
 */
class UserProfileViewer
{
  /**
   * @var UserProfile the instance of the profile
   */
  public $_user_profile;

  /**
   * @var UrlManager the instance of the url manager
   */
  public $_url_man;

  /**
   * @var Tangerine365Language the instance of the language manager
   */
  public $_lang;

  /**
   * @var UserProfileData the instance of the profile data manager
   */
  public $_up_data_man;

  public $_id_user;

  /**
   * @var array cache for user info
   */
  public $user_info = false;
  public $user_profiledetail = false;

  /**
   * @var string the name of the var in GET,POST in which the next acrion is contained
   */
  public $_varname_action;

  public $max_dim_avatar = 150;

  public $_next_refresh = false;

  public $_alredy_init = false;

  /**
   * class constructor.
   */
  public function __construct(&$user_profile, $varname_action = 'ap')
  {
    $this->_user_profile = &$user_profile;
    $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $this->_lang = &$this->_user_profile->getLang();

    $this->_id_user = $this->_user_profile->getIdUser();

    $this->_varname_action = $varname_action;
  }

  public function getViewer()
  {
    return $this->_user_profile->getViewer();
  }

  public function setVarAction($varname_action)
  {
    $this->_varname_action = $varname_action;
  }

  /**
   * set the reference to the UrlManager.
   *
   * @param UrlManager $url_man the url manager instance
   */
  public function setUrlManager(&$url_man)
  {
    $this->_url_man = &$url_man;
  }

  /**
   * set the reference to the DataManager.
   *
   * @param UserProfileData $up_data_man the data manager instance
   */
  public function setDataManager(&$up_data_man)
  {
    $this->_up_data_man = &$up_data_man;
  }

  //--------------------------------------------------------------------------------------//
  //- Some display related function ------------------------------------------------------//
  //--------------------------------------------------------------------------------------//

  /**
   * print the title of the page.
   *
   * @param mixed $text the title of the area, or the array with zone path and name
   * @param string $image the image to load before the title
   *
   * @return string the html code for space open
   */
  public function getTitleArea()
  {
    return '';
  }

  /**
   * Print the head of the module space after the getTitle area.
   *
   * @return string the html code for space open
   */
  public function getHead()
  {
    return '<div class="std_block">' . "\n";
  }

  /**
   * Print the footer of the module space.
   *
   * @return string the html code for space close
   */
  public function getFooter()
  {
    return '</div>' . "\n";
  }

  /**
   * print the back command in the page.
   *
   * @param string $url the url used for back, if not passed will be setted with the one of the urlmanager
   */
  public function backUi($url = false)
  {
    if ($url === false && $this->_url_man != false) {
      $url = $this->_url_man->getUrl();
    } else {
      $url = '';
    }

    return getBackUi($url, $this->_lang->def('_BACK'));
  }

  /**
   * add in the head area the style sheet for the profile.
   *
   * @param strng $from_platform the code of the platform, is used to create the path to the correct style sheet
   */
  public function addStyleSheet($from_platform)
  {
    return true;
  }

  //--------------------------------------------------------------------------------------//
  //- Load user data ---------------------------------------------------------------------//
  //--------------------------------------------------------------------------------------//

  public function manualLoadUserData($user_info)
  {
    $this->user_info = $user_info;
  }

  /**
   * cache the user data  for internal use.
   */
  public function loadUserData($viewer = false)
  {
    $this->_id_user = $this->_user_profile->getIdUser();
    if ($this->_user_profile->godMode()) {
      $this->user_info = $this->_up_data_man->getUserDataNoRestriction($this->_id_user);
    } else {
      $this->user_info = $this->_up_data_man->getUserData($this->_id_user, $this->_next_refresh);
    }
    $this->user_profiledetail = $this->_up_data_man->getUserProfileData($this->_id_user);
    $this->_next_refresh = false;
  }

  /**
   * unload the user data cached.
   */
  public function unloadUserData()
  {
    $this->user_info = false;
    $this->_next_refresh = true;
  }

  /**
   * resolve the username(name surname or username).
   *
   * @return string return the username
   */
  public function resolveUsername($name_only = false)
  {
    $this->loadUserData();
    if ($name_only) {
      return $this->user_info[ACL_INFO_FIRSTNAME]
        ? $this->user_info[ACL_INFO_FIRSTNAME]
        : $this->acl_man->relativeId($this->user_info[ACL_INFO_USERID]);
    } else {
      return $this->user_info[ACL_INFO_LASTNAME] . $this->user_info[ACL_INFO_FIRSTNAME]
        ? $this->user_info[ACL_INFO_LASTNAME] . ' ' . $this->user_info[ACL_INFO_FIRSTNAME]
        : $this->acl_man->relativeId($this->user_info[ACL_INFO_USERID]);
    }
  }

  public function loadUserField()
  {
    if ($this->_user_profile->godMode()) {
      return $this->_up_data_man->getUserFieldNoRestriction($this->_user_profile->getIdUser());
    } else {
      return $this->_up_data_man->getUserField($this->_user_profile->getIdUser());
    }
  }

  public function loadUserContact()
  {
    if ($this->_user_profile->godMode()) {
      return $this->_up_data_man->getUserContactNoRestriction($this->_user_profile->getIdUser());
    } else {
      return $this->_up_data_man->getUserContact($this->_user_profile->getIdUser());
    }
  }

  public function getPlayField()
  {
    return $this->_up_data_man->getPlayField($this->_user_profile->getIdUser(), $this->_user_profile->godMode());
  }

  //--------------------------------------------------------------------------------------//
  //- Main gui functions -----------------------------------------------------------------//
  //--------------------------------------------------------------------------------------//

  /**
   * this function simplify the display of an avatar.
   *
   * @return string the path to the avatar
   */
  public function getPASrc($image, $alt, $base_reduce_class)
  {
    if ($image == '') {
      return;
    }
    $img_size = @getimagesize($GLOBALS['where_files_relative'] . $this->_up_data_man->getPAPath() . $image);
    if(fsMethod()){
      $img_src = \Tangerine365\lib\Get::cfg("fsfilepath"). $this->_up_data_man->getPAPath() . $image;
    }else{
      $img_src = $GLOBALS['where_files_relative'] . $this->_up_data_man->getPAPath() . $image;
    }
    $class_image = '';
    if (!empty($img_size)) {
      if ($img_size[0] > $this->max_dim_avatar && $img_size[0] > $img_size[1]) {
        $class_image .= $base_reduce_class . ' boxed_width';
      } elseif ($img_size[1] > $this->max_dim_avatar) {
        $class_image .= ' ' . $base_reduce_class . ' boxed_height';
      }
    }

    $html = '
      <img' . ($class_image != '' ? ' class="' . $class_image . '"' : '') . '
      src="' . $img_src  .'"
    ';
    if ($alt !== "") {
      $html .= 'alt="' . $alt . '"';
    }
    $html .= '/>';

    return $html;
  }

  public function getPASrcHome($image, $alt, $base_reduce_class)
  {
    return '<img class=boxedhome width=30px; src="' . $GLOBALS['where_files_relative'] . $this->_up_data_man->getPAPath() . $image . '" ></img> &nbsp; ';
  }

  public function getPhotoLimit($dimension)
  {
    $class_picture = false;
    switch ($dimension) {
      case 'micro':
        $class_picture = 'image_limit_micro';
        $max_dim = '28';
        break;
      case 'small':
        $class_picture = 'image_limit_small';
        $max_dim = '50';
        break;
      case 'normal':
        $class_picture = 'image_limit_normal';
        $max_dim = '100';
        break;
      case 'medium':
        $class_picture = 'image_limit_medium';
        $max_dim = '150';
        break;
      case 'large':
        $class_picture = 'image_limit_big';
        $max_dim = '250';
        break;
    }
    if ($class_picture == false) {
      $class_picture = 'image_limit_medium';
      $max_dim = '150';
    }

    return [$class_picture, $max_dim];
  }

  public function getAvailablePhotoAvatar($dimension = 'medium')
  {
    [$class_picture, $this->max_dim_avatar] = $this->getPhotoLimit($dimension);

    // avatar ------------------------------------------------------------------------------
    if ($this->user_info[ACL_INFO_AVATAR] != '') {
      return $this->getPASrc(
        $this->user_info[ACL_INFO_AVATAR],
        $this->_lang->def('_AVATAR'),
        $class_picture
      );
    }

    $img_size = getimagesize(getPathImage() . 'standard/default-avatar.png');

    $class_image = '';
    if ($img_size[0] > $this->max_dim_avatar && $img_size[0] > $img_size[1]) {
      $class_image .= $class_picture . '_width';
    } elseif ($img_size[1] > $this->max_dim_avatar) {
      $class_image .= ' ' . $class_picture . '_height';
    }

    return '<img' . ($class_picture != '' ? ' class="' . $class_picture . '"' : '') . ' '
      . 'src="' . getPathImage() . 'standard/default-avatar.png' . '" '
      . 'alt="' . $this->_lang->def('_NOAVATAR') . '" />';
  }

  public function initAjax()
  {
    if (!isset($GLOBALS['page'])) {
      return;
    }
    if ($this->_alredy_init) {
      return;
    }

    YuiLib::load();
    //addJs($GLOBALS['where_framework_relative'].'/lib/', 'ajax.user_profile.js');
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/ajax.user_profile.js', true, true);

    $lang = Tangerine365Language::createInstance($this->_user_profile->_module_name, $this->_user_profile->_platform);

    $GLOBALS['page']->add('<script type="text/javascript">'
      . "	setup_user_profile('" . $GLOBALS['where_framework_relative'] . "/ajax.adm_server.php?file=user_profile', "
      . " '" . getPathImage('fw') . "' ); "

      . ' var user_profile_lang = {'
      //."_TITLE_ASK_A_FRIEND : '"	.addslashes($lang->def('_TITLE_ASK_A_FRIEND'))."', "
      //."_WRITE_ASK_A_FRIEND : '"	.addslashes($lang->def('_WRITE_ASK_A_FRIEND'))."', "
      . "_SEND : '" . addslashes($lang->def('_SEND')) . "',  "
      . "_UNDO : '" . addslashes($lang->def('_UNDO')) . "', "
      . "_ASK_FRIEND_SEND : '" . addslashes($lang->def('_SEND')) . "', "
      . "_ASK_FRIEND_FAIL : '" . addslashes($lang->def('failed')) . "',  "
      . "_SUBJECT :  '" . addslashes($lang->def('_SUBJECT')) . "', "
      . "_MESSAGE_TEXT : '" . addslashes($lang->def('_MESSAGE_TEXT')) . "',  "
      . "_OPERATION_SUCCESSFUL : '" . addslashes($lang->def('_OPERATION_SUCCESSFUL')) . "',  "
      . "_OPERATION_FAILURE : '" . addslashes($lang->def('_OPERATION_FAILURE')) . "' "
      . '};'
      . '</script>', 'page_head');

    $this->_alredy_init = true;
  }

  /**
   * this function is used to print the row with the user data.
   *
   * @param string $head the header of the data (i.e. name)
   * @param string $head the header of the data (i.e. name)
   */
  public function getUIRowCode($head, $data)
  {
    return '<tr><th scope="row">' . $head . '</th><td>' . $data . '</td></tr>';
  }

  public function getUserRelatedAction($selected, $with_file = true, $reduced = false)
  {
    $this->initAjax();
    $from = Tangerine365\lib\Get::req('from', DOTY_INT, 0);
    $viewer = $this->getViewer();

    YuiLib::load([
      'animation' => 'animation-min.js',
      'dragdrop' => 'dragdrop-min.js',
      'button' => 'button-min.js',
      'container' => 'container-min.js',
      'my_window' => 'windows.js',
    ], [
      'container/assets/skins/sam' => 'container.css',
      'button/assets/skins/sam' => 'button.css',
    ]);

    $pre = ( $reduced === true ? 'l_' : '' );

    $is_friend = $this->_up_data_man->isFriend($viewer, $this->_id_user, true);
    $is_online = $this->_up_data_man->isOnline($this->_id_user);
    //$send_msg 	= $this->_up_data_man->canSendMessage($this->_id_user, $viewer);

    $action = [];

    if ($with_file) {
      $files_info = $this->_up_data_man->getFileInfo($this->_id_user, $viewer);
      $id_thread = Tangerine365\lib\Get::req('idThread', DOTY_INT, 0);
      $file_type = ['image', 'video', 'audio', 'other'];
      $id_thread = Tangerine365\lib\Get::req('idThread', DOTY_INT, 0);
      foreach ($file_type as $type) {
        if ($files_info[$type]) {
          $action[] = '<li>'
            . '<a href="' . $this->_url_man->getUrl('id_user=' . $this->_id_user . '&' . $this->_varname_action . '=view_files&type=' . $type . '&idThread=' . $id_thread . '&from=' . $from) . '" title="' . $this->_lang->def('_VIEW_USER_' . strtoupper($type)) . '">'
            . '<img src="' . getPathImage('fw') . 'profile/' . $pre . $type . '.png" alt="' . $this->_lang->def('_EN_USER_' . strtoupper($type) . '_ALT') . '" />'
            . '</a>'
            . '</li>';
        }
      } // end for
    }
    if ($is_online && $is_online !== 'unk') {
      $action[] = '<li>'
        //.'<img src="'.getPathImage('fw').'standard/online.png" alt="'.$this->_lang->def('_USERONLINE').'" /> '
        . '<i data-lucide="circle" class="text-success"></i>'
        //.$this->_lang->def('_USERONLINE')
        . '</li>';
    } else /*if(!$reduced)*/ {
      $action[] = '<li>'
        // . '<img src="' . getPathImage('fw') . 'standard/online.png" alt="' . $this->_lang->def('_UP_OFFLINE') . '" /> '
        . '<i data-lucide="circle" class="text-danger"></i>'
        //.$this->_lang->def('_UP_OFFLINE')
        . '</li>';
    }

    // action with the user ---------------------------------------------------------------
    if (empty($action)) {
      return '';
    }

    $html = '<ul class="list_user_actions l-0">'
      . implode('', $action)
      . '</ul>';

    return $html;
  }

  /**
   * gui for user info in general ( name, surname, custom fields, ... ).
   */
  public function getUserInfo()
  {
    if (\PluginManager::is_plugin_active('Tiga')) {
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/plugins/Tiga/Features/appLms/admin/views/tiga/tigacss.css?v=' . time(), true, true);
    }

    $viewer = $this->getViewer();
    $this->loadUserData($viewer);
    
    return $this->getNewProfileView();
  }
  
  private function getNewProfileView()
  {
      if (function_exists('useNewUi') && useNewUi()) {
          // 1Gov: complete profile page (lib/lib.onegov_profile.php), same data and edit actions
          require_once _base_ . '/lib/lib.onegov_profile.php';
          // the account may no longer exist (e.g. the author of an old forum post): say so instead of rendering a profile
          if (empty($this->user_info) || empty($this->user_info[ACL_INFO_USERID])) {
              return getContentHeader('User profile', [['label' => 'User profile']])
                  . '<div class="og-empty" role="status"><span class="og-empty__icon"><i data-lucide="user-x" aria-hidden="true"></i></span>'
                  . '<p class="og-empty__title">This user no longer exists</p>'
                  . '<p class="og-empty__text">The account has been removed, so there is no profile to show.</p></div>';
          }
          $og = new OneGovProfile($this);
          $self = (int) $this->getViewer() === (int) $this->_id_user;
          $crumbs = $this->_user_profile->og_crumbs ?? ($self
              ? [['label' => 'Settings'], ['label' => 'User Profile']]
              : [['label' => 'Users'], ['label' => 'User Management', 'url' => 'index.php?r=adm/usermanagement/show'], ['label' => trim($this->user_info[ACL_INFO_FIRSTNAME] . ' ' . $this->user_info[ACL_INFO_LASTNAME]) ?: $this->acl_man->relativeId($this->user_info[ACL_INFO_USERID])]]);
          $badges = '';
          if (\PluginManager::is_plugin_active('Tiga')) {
              $badges = '<section class="og-prof__card og-prof__card--wide">' . $this->renderBadgesTab() . '</section>';
          }

          return getContentHeader($self ? 'User Profile' : 'User profile', $crumbs) . $og->page($badges);
      }

      $username = $this->resolveUsername();

      $styles = ProfileCards::styles();
      $header = $this->renderProfileHeader($username);
      $tabs = $this->renderTabs();
      // 1Gov: breadcrumb follows the sidebar group (Settings)
      $og_up = function_exists('useNewUi') && useNewUi();
      $contentHeader = getContentHeader('User Profile',
        array_merge($og_up ? [['label' => 'Settings']] : [], [['label' => 'User Profile']]));
  
      return <<<HTML
        {$styles}
        {$contentHeader}
        <div class="box shadow-xl pf-hero">
        {$header}
        {$tabs}
        </div>
      HTML;
  }

  /** Banner, photo, name and department, and the account buttons. Only the department is shown under the name. */
  private function renderProfileHeader($username)
  {
      $avatar = $this->renderAvatar();
      $actions = $this->renderProfileActions();
      $detail = is_array($this->user_profiledetail) ? $this->user_profiledetail : [];
      $department = trim((string) HelperTool::getItemDesc((string) ($detail['department'] ?? ''), 'dept'));
      $departmentHtml = ($department !== '' && strtoupper($department) !== 'NONE')
          ? '<div class="pf-hero-dept"><i data-lucide="building-2"></i><span>' . ProfileCards::e($department) . '</span></div>'
          : '';
      $name = ProfileCards::e($username);

      return <<<HTML
        <div class="pf-banner"></div>
        <div class="pf-hero-main">
            <div class="profile-avatar-container">
                {$avatar}
            </div>
            <div class="pf-hero-name">
                <h2 class="profile-name">{$name}</h2>
                {$departmentHtml}
            </div>
            <div class="pf-hero-actions">
                {$actions}
            </div>
        </div>
      HTML;
  }

  private function renderAvatar()
  {
      $edit_mode = $this->_user_profile->editMode();
  
      if (!$this->_user_profile->useAvatar()) {
          return '';
      }
  
      $avatar_img =  '<img src="'.getUserProfilePicture($this->_id_user).'" alt="'.$this->_lang->def('_AVATAR').'" class="profile-avatar-image">';
  
      if ($edit_mode) {
          $avatar_img =
              '<a href="'.$this->_url_man->getUrl($this->_varname_action.'=uploadavatar').'">'
              .$avatar_img.
              '</a>';
      }
      
      $related_actions = $this->getUserRelatedAction('profile');
  
      return <<<HTML
      <div class="profile-avatar-wrapper">
          {$avatar_img}
          {$related_actions}
      </div>
      HTML;
  }
  
  private function renderProfileActions()
  {
      if (!$this->_user_profile->editMode()) {
          return '';
      }
  
      $html = '<div class="profile-actions mt-2">';
  
      if ($this->_user_profile->policyMode()) {
          $html .= '
          <a class="forma-button forma-button-v1 btn-sm me-5"
              href="'.$this->_url_man->getUrl($this->_varname_action.'=mod_policy').'">
              '.$this->_lang->def('_CHANGEPOLICY').'
          </a>';
      }
  
      if (!$this->_user_profile->godMode() && !isLdapUser($this->_user_profile->getIdUser())
          && !is1GovAccountLocked((int) $this->_user_profile->getIdUser())) { // 1Gov accounts: password set in Gov Workspace
          $html .= '
          <a class="forma-button forma-button-v1 btn-sm"
              href="'.$this->_url_man->getUrl($this->_varname_action.'=mod_password').'">
              '.$this->_lang->def('_CHANGEPASSWORD').'
          </a>';
      }
  
      $html .= '
          <a class="forma-button forma-button-v1 btn-sm"
              href="'.$this->_url_man->getUrl($this->_varname_action.'=mod_profile').'">
              '.$this->_lang->def('_MOD').'
          </a>';
  
      $html .= '</div>';
  
      return $html;
  }
  
  private function renderStats()
  {
      $total_courses = 9;
      $in_progress = 1;
      $not_started = 6;
      $certificates = 5;
  
      return <<<HTML
        <div class="profile-stats-section">
            <div class="stat-card">
                <div class="stat-number">{$total_courses}</div>
                <div class="stat-label">Total Courses</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">{$in_progress}</div>
                <div class="stat-label">In Progress Courses</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">{$not_started}</div>
                <div class="stat-label">Not Started Courses</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">{$certificates}</div>
                <div class="stat-label">Certificates Received</div>
            </div>
        </div>
      HTML;
  }

  private function renderTabs()
  {
    $tabs = [
        'user_profile' => [
            'label' => 'User Profile',
            'content' => $this->renderProfileTab(),
        ],
        // 'courses' => [
        //     'label' => 'Courses',
        //     'content' => $this->renderCoursesTab()
        // ]
    ];

      $pg = new PluginManager('Tiga');

    if ($pg::is_plugin_active('Tiga')) {
        $tabs['user_badges'] = [
              'label' => 'Badges',
            'content' => $this->renderBadgesTab(),
          ];
      }

    $nav = '';
    $tabContents = '';
    $isFirst = true;

    foreach($tabs as $key => $tab) {
        $tabId = 'profile_inner_' . $key;
        $navId = $tabId . '_tab';

        $navActive = $isFirst ? ' active' : '';
        $paneActive = $isFirst ? ' active' : '';
        
        /*
         * Navigation
         */
        $nav .= '
            <li class="nav-item">
                <a href="#'.$tabId .'" 
                    class="nav-link'.$navActive.'"
                    data-bs-toggle="tab" 
                    role="tab"
                >
                    '.$tab['label'].'
                </a>
            </li>
        ';

        /*
         * Tab content
         */
        $tabContents .= '
            <div
                class="tab-pane' . $paneActive . '"
                id="' . $tabId . '"
                role="tabpanel"
            >
            '.$tab['content'].'
        </div>';

        $isFirst = false;
    }
  
      return <<<HTML
        <div class="box-body">
            <ul class="nav nav-pills" role="tablist">
                {$nav}
            </ul>
            <div class="tab-content">
                {$tabContents}
            </div>
        </div>
      HTML;
  }
  
  private function renderTabsContent($tabs)
  {
      $html = '';
  
      $first = true;
  
      foreach ($tabs as $key => $tab) {
  
          $class = $first ? 'tab-pane fade active show' : 'tab-pane fade';
  
          $html .= '
          <div
              class="'.$class.'"
              id="'.$key.'-content"
              role="tabpanel"
              aria-labelledby="' . $key . '-tab"
          >
                  '.$tab['content'].'
          </div>';
  
          $first = false;
      }
  
      return $html;
  }
  
  private function renderBadgesTab()
  {
      $tigaModel = new TigaAlms();
      $badges = $tigaModel->getUserBadge($this->_id_user);

      $html = '<div class="col-12">
                  <div class="row">
                      <div class="col-12">
                          <div>
                              <div class="box-header with-border py-3">
                                  <h3>My Badge Collection</h3>
                              </div>
                              <div class="box-body">';
  
      // Loop through badge types 
      foreach ($badges as $type => $typeBadges) {
          $typeLabel = strtoupper($type) . ' BADGES';
          $html .= '<div class="badge-type-header my-2 fw-bold">' . $typeLabel . '</div>
                    <div class="row gx-3 gy-3">';
  
          foreach ($typeBadges as $badge) {
              $earnedClass = $badge['user_has_badge'] ? '' : 'g-grayed-badge-image';
              // $earnedText = $badge['user_has_badge'] ? $badge['description'] : '(Not yet earned)';
              $earnedText = htmlspecialchars($badge['description']);
                if (!$badge['user_has_badge']) {
                    $earnedText .= '<br><span class="text-fade">(Not yet earned)</span>';
                }
  
              $html .= '<div class="col-6 col-md-4 col-lg-3">
                          <div class="box h-p100 d-flex flex-column justify-content-center align-items-center">
                              <div class="no-border d-flex flex-column justify-content-center align-items-center" style="min-height:120px;">
                              <img class="badge-img img-fluid w-100 h-p50 ' . $earnedClass . '" src="' . $badge['badgepath'] . '" alt="' . htmlspecialchars($badge['title']) . '">
                              </div>
                              <div class="d-flex align-items-center justify-content-center">
                                  <div class="text-center">
                                      <h4 class="mb-1">' . htmlspecialchars($badge['title']) . '</h4>
                                      <h6 class="user-info mt-0 mb-10 text-fade">' . $earnedText . '</h6>';
  
              if ($badge['user_has_badge']) {
                  $html .= '<a href="' . $badge['badgepath'] . '" download="' . htmlspecialchars($badge['title']) . '.png">Download</a>';
              }
  
              $html .= '      </div>
                              </div>
                          </div>
                        </div>';
          }
  
          $html .= '</div>'; 
      }
  
      $html .= '      </div>
                    </div>
                  </div>
                </div> 
              </div>';
  
      return $html;
  }
  
  private function renderCoursesTab()
  {
      // return <<<HTML
      // <div class="" id="courses-content">
      //     <div class="profile-content-inner">
      //         Courses content
      //     </div>
      // </div>
      // HTML;
      return '<div class="p-3"><h4>Your Courses</h4><p>Courses content goes here...</p></div>';
  }
  
  /**
   * A user who never signed in has no last access date (empty or a zero date): say so instead of showing 1 January 1970.
   */
  private function formatLastEnter($value)
  {
      $time = empty($value) || strpos((string)$value, '0000-00-00') === 0 ? false : strtotime($value);

      return $time > 0 ? date('F j, Y g:i A', $time) : 'Never';
  }

  private function renderPersonalInfo()
  {
      $viewer = $this->getViewer();
      $edit_mode = $this->_user_profile->editMode();
      $lastenter = $this->formatLastEnter($this->user_info[ACL_INFO_LASTENTER]);
      
    $edit_html = '';
    if ($edit_mode) {
        $edit_html = '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=mod_profiledetail') . '" 
                        class="forma-button forma-button-v1 btn-sm float-end" 
                        title="'.$this->_lang->def('_MOD').'">
                        '.$this->_lang->def('_MOD').'
                    </a>';
    }
  
      return '
      
      <div class="box-header with-border py-2 d-flex align-items-center justify-content-between">
          <h3>Personal Information</h3>
          '.$edit_html.'
      </div>    
      
      <div class="box-body pb-0">
  
          <div class="row mb-2">
              <div class="col-5 text-muted">First Name</div>
              <div class="col-7">'.$this->user_info[ACL_INFO_FIRSTNAME].'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Last Name</div>
              <div class="col-7">'.$this->user_info[ACL_INFO_LASTNAME].'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Username</div>
              <div class="col-7">'.$this->acl_man->relativeId($this->user_info[ACL_INFO_USERID]).'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Email</div>
              <div class="col-7">'.$this->user_info[ACL_INFO_EMAIL].'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 primary-color">Last Login</div>
              <div class="col-7 primary-color">'.$lastenter.'</div>
          </div>
  
      </div>';
  }
  
  private function renderContacts()
  {
      $user_contacts = $this->loadUserContact();
      $contacts_html = '';
  
      if (!empty($user_contacts)) {
  
          foreach ($user_contacts as $value) {
  
              $prefix = '';
              $suffix = '';
  
              if ($value['image']) {
                  $prefix = '<img class="up_'.$value['field_type'].'"
                              src="'.$value['image'].'"
                              alt="" /> ';
              }
  
              if ($value['href']) {
                  $prefix = '<a href="'.$value['href'].'">'.$prefix.'</a>';
              }
  
              $contacts_html .= '
              <div class="row mb-2">
                  <div class="col-5 text-muted">
                      '.$prefix.$value['name'].$suffix.'
                  </div>
                  <div class="col-7">
                      '.$value['value'].'
                  </div>
              </div>';
          }
      }
  
      return $contacts_html;
  }
  
  private function renderHandledBy()
  {
      $str_manage_org_by = $this->getManagerOrgBy($this->_user_profile->getIdUser());
      $str_manage_group_by = $this->getManagerGroupBy($this->_user_profile->getIdUser());
      $str_manage_role_by = $this->getMaganerRoleBy($this->_user_profile->getIdUser());
  
      $html = '';
  
      if ($str_manage_org_by['cont'] > 0) {
          $html .= '
          <div class="row mb-2">
              <div class="col-5 text-muted">Org Chart</div>
            <div class="col-7">' . $str_manage_org_by['content'] . '</div>
          </div>';
      }
  
      if ($str_manage_role_by['cont'] > 0) {
          $html .= '
          <div class="row mb-2">
              <div class="col-5 text-muted">Role</div>
            <div class="col-7">' . $str_manage_role_by['content'] . '</div>
          </div>';
      }
  
      if ($str_manage_group_by['cont'] > 0) {
          $html .= '
          <div class="row mb-2">
              <div class="col-5 text-muted">Groups</div>
            <div class="col-7">' . $str_manage_group_by['content'] . '</div>
          </div>';
      }
  
      return $html;
  }
  
  private function renderQuota()
  {
    $viewer = $this->getViewer();

    if ($viewer != $this->_id_user) {
        return '';
    }
  
    $max_quota = $this->_up_data_man->getQuotaLimit($this->_user_profile->getIdUser());
    $actual_size = $this->_up_data_man->getUsedQuota($this->_user_profile->getIdUser());

    // convert bytes -> MB
    $actual_size = number_format(($actual_size / (1024 * 1024)), '2');
    
    $percent = ($actual_size != 0 
        ? number_format((($actual_size / $max_quota) * 100), '2') 
        : '0'
    );
        
    if ($max_quota == USER_QUOTA_UNLIMIT) {

        $quota_bar = $actual_size . ' MB / ' . $this->_lang->def('_UNLIMITED_QUOTA');

    } else {

        $quota_bar = Util::draw_progress_bar(
            $percent,
            true,
            'progress_bar up_quota_bar',
            false,
            false
        );
    }
  
    return '
    <div class="row mb-2">
        <div class="col-5 text-muted">'.$this->_lang->def('_USER_QUOTA').'</div>
        <div class="col-7 d-flex align-items-center g-5 mt-0">'.$actual_size.' / '.$max_quota.' MB '.$quota_bar.'</div>
    </div>';
  }
  
  private function renderProfileTab()
  {
      $idUser = (int) $this->_user_profile->getIdUser();
      $isOwner = $this->_user_profile->editMode()
          && $idUser === (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
      $skills = \Tangerine365\lib\CvImport\CvImportView::profileSection(
          $idUser,
          $isOwner,
          function ($action) {
              return $this->_url_man->getUrl($this->_varname_action . '=' . $action);
          }
      );

      // tiles, then the person, their work and education, interests, skills, community, and who handles them
      return '<div class="pf-tab">'
          . $this->profileStats($idUser)
          . $this->personalCard()
          . $this->workCard()
          . $this->interestsCard()
          . $skills
          . $this->communityCard($idUser)
          . $this->accountCard()
          . '</div>';
  }

  /** "March 3, 2026", or '' when the stored date is empty or zero. */
  private function profileDate($value, $format = 'F j, Y')
  {
      $time = strtotime((string) $value);

      return ($time === false || $time <= 0 || strpos((string) $value, '0000') === 0) ? '' : date($format, $time);
  }

  private function profileStats($idUser)
  {
      $stat = $this->_up_data_man->getUserStats($idUser);
      $lastLogin = $this->profileDate($this->user_info[ACL_INFO_LASTENTER], 'M j, Y g:i A');
      $registered = Format::date($this->user_info[ACL_INFO_REGISTER_DATE], 'date');
      $registered = (strpos((string) $registered, '00-00') === 0 || strpos((string) $registered, '0000') === 0) ? '' : $registered;

      $tiles = ProfileCards::stat('log-in', $lastLogin !== '' ? $lastLogin : '-', 'Last login')
          . ProfileCards::stat('message-square', (int) ($stat['forum_post'] ?? 0), $this->_lang->def('_FORUM_MESSAGE'))
          . ProfileCards::stat('upload', (int) ($stat['loaded_file'] ?? 0), $this->_lang->def('_LOADED_FILE'));
      // a registration date that was never recorded is not shown as zeros
      if ($registered !== '') {
          $tiles .= ProfileCards::stat('calendar', $registered, $this->_lang->def('_REGISTER_DATE'));
      }

      // disk space is private to the user
      if ($this->getViewer() == $this->_id_user) {
          $max = $this->_up_data_man->getQuotaLimit($idUser);
          $used = (float) $this->_up_data_man->getUsedQuota($idUser) / (1024 * 1024);
          if ($max == USER_QUOTA_UNLIMIT) {
              $tiles .= ProfileCards::stat('hard-drive', number_format($used, 2) . ' MB', $this->_lang->def('_USER_QUOTA') . ' - ' . $this->_lang->def('_UNLIMITED_QUOTA'));
          } else {
              $percent = $max > 0 ? $used / $max * 100 : 0;
              $tiles .= ProfileCards::stat('hard-drive', number_format($used, 2) . ' / ' . $max . ' MB', $this->_lang->def('_USER_QUOTA'),
                  '<div class="pf-stat-bar">' . ProfileCards::bar($percent) . '</div>');
          }
      }

      return '<div class="pf-stats">' . $tiles . '</div>';
  }

  private function profileEditButton()
  {
      if (!$this->_user_profile->editMode()) {
          return '';
      }

      return '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=mod_profiledetail') . '" class="forma-button forma-button-v1 btn-sm" title="'
          . ProfileCards::e($this->_lang->def('_MOD')) . '"><i data-lucide="pencil"></i> ' . ProfileCards::e($this->_lang->def('_MOD')) . '</a>';
  }

  /** May the viewer see the private details (date of birth, marital status)? */
  private function canSeePrivateDetails()
  {
      return $this->getViewer() == $this->_id_user || $this->_user_profile->godMode();
  }

  private function personalCard()
  {
      $detail = is_array($this->user_profiledetail) ? $this->user_profiledetail : [];
      $private = $this->canSeePrivateDetails();
      $dob = !empty($detail['date_of_birth']) ? \Format::date($detail['date_of_birth'], 'date') : '';

      $fields = ProfileCards::field('First name', ProfileCards::text($this->user_info[ACL_INFO_FIRSTNAME]))
          . ProfileCards::field('Last name', ProfileCards::text($this->user_info[ACL_INFO_LASTNAME]))
          . ProfileCards::field('Username', ProfileCards::text($this->acl_man->relativeId($this->user_info[ACL_INFO_USERID])))
          . ProfileCards::field('Email', ProfileCards::text($this->user_info[ACL_INFO_EMAIL]), true)
          . ProfileCards::field('Date of birth', $private ? ProfileCards::text($dob) : ProfileCards::hidden())
          . ProfileCards::field('Marital status', $private ? ProfileCards::text($detail['marital_status'] ?? '') : ProfileCards::hidden());

      // contact fields (social accounts and the like) that the user chose to show
      foreach ((array) $this->loadUserContact() as $contact) {
          $label = ProfileCards::e($contact['name']);
          if (!empty($contact['href'])) {
              $label = '<a href="' . ProfileCards::e($contact['href']) . '">' . $label . '</a>';
          }
          $fields .= '<div class="pf-field"><div class="pf-field-label">' . $label . '</div><div class="pf-field-value">' . ProfileCards::text($contact['value']) . '</div></div>';
      }

      return ProfileCards::card('user-round', 'Personal Information', ProfileCards::fields($fields), $this->profileEditButton());
  }

  /** Grade, tenure, education and certifications. The department is in the header, so it is not repeated here. */
  private function workCard()
  {
      $detail = is_array($this->user_profiledetail) ? $this->user_profiledetail : [];

      // the chosen certifications are stored as codes joined by '#': show each one's name
      $certificates = [];
      foreach (array_filter(explode('#', (string) ($detail['professional_cert'] ?? ''))) as $code) {
          $certificates[] = HelperTool::getItemDesc($code, 'profcert');
      }

      $fields = ProfileCards::field('Organization grade', ProfileCards::text(HelperTool::getItemDesc((string) ($detail['organization_grade'] ?? ''), 'orggrade')))
          . ProfileCards::field('Years in organization', ProfileCards::text($detail['years_in_org'] ?? ''))
          . ProfileCards::field('Education level', ProfileCards::text(HelperTool::getItemDesc((string) ($detail['education_level'] ?? ''), 'edulevel')))
          . ProfileCards::field('Discipline', ProfileCards::text(HelperTool::getItemDesc((string) ($detail['discipline'] ?? ''), 'discipline')))
          . ProfileCards::field('Professional certifications', ProfileCards::chips($certificates, 'accent'), true)
          . ProfileCards::field('Other certifications', ProfileCards::chips(ProfileCards::splitList($detail['other_certifications'] ?? '', ';')), true);

      return ProfileCards::card('briefcase', 'Work and Education', ProfileCards::fields($fields), $this->profileEditButton());
  }

  private function interestsCard()
  {
      $detail = is_array($this->user_profiledetail) ? $this->user_profiledetail : [];

      $fields = ProfileCards::field('Learning interests', ProfileCards::chips(ProfileCards::splitList($detail['learning_interest'] ?? '', ',;')))
          . ProfileCards::field('Hobbies', ProfileCards::chips(ProfileCards::splitList($detail['hobby'] ?? '', ',;')));

      return ProfileCards::card('heart', 'Interests', ProfileCards::fields($fields), $this->profileEditButton());
  }

  /** Who manages the user, and (on one's own profile) the disk space used. Empty when there is nothing to show. */
  /** Who manages the user. Empty when nobody does (the disk space is a tile at the top). */
  private function accountCard()
  {
      $idUser = $this->_user_profile->getIdUser();
      $rows = '';
      foreach ([
          ['network', 'Org chart', $this->getManagerOrgBy($idUser)],
          ['shield', 'Role', $this->getMaganerRoleBy($idUser)],
          ['users', 'Groups', $this->getManagerGroupBy($idUser)],
      ] as [$icon, $label, $managed]) {
          if ($managed['cont'] > 0) {
              // names come from the directory and are already formatted as a list
              $rows .= ProfileCards::row($icon, $label, $managed['content']);
          }
      }

      return $rows === '' ? '' : ProfileCards::card('settings-2', 'Handled by', $rows);
  }

  private function communityCard($idUser)
  {
      $friends = $this->_up_data_man->getUserFriend($idUser);
      $visitors = $this->_up_data_man->getUserProfileViewList($idUser, 15);
      $acl = \Tangerine365\lib\Tangerine365::getAclManager();

      $visitorChips = '';
      foreach ((array) $visitors as $id => $info) {
          $visitorChips .= '<a class="pf-chip' . (($info['days_ago'] ?? 99) <= 15 ? ' pf-chip--accent' : '') . '" href="'
              . ProfileCards::e($this->_url_man->getUrl($this->_varname_action . '=goprofile&id_user=' . (int) $id)) . '">' . ProfileCards::e($info['username']) . '</a>';
      }
      $rows = ProfileCards::row('eye', $this->_lang->def('_LAST_PROFILE_VIEW'), $visitorChips !== '' ? '<span class="pf-chips">' . $visitorChips . '</span>' : '<span class="pf-muted">'
          . ProfileCards::e($this->_lang->def('_NO_PROFILE_VIEW')) . '</span>');

      if (!empty($friends) && is_array($friends)) {
          $friendChips = '';
          $shown = 0;
          foreach ($friends as $id => $info) {
              if (++$shown > 7) {
                  break;
              }
              $friendChips .= '<a class="pf-chip" href="' . ProfileCards::e($this->_url_man->getUrl($this->_varname_action . '=goprofile&id_user=' . (int) $id)) . '">'
                  . ProfileCards::e($acl->getConvertedUserName($info)) . '</a>';
          }
          $rows .= ProfileCards::row('users', str_replace('[firstname]', $this->resolveUsername(true), $this->_lang->def('_FRIENDS_OF')), '<span class="pf-chips">' . $friendChips . '</span>');
      }

      return ProfileCards::card('message-circle', 'Community', $rows);
  }
  private function renderAdminPanel()
  {
      $handled = $this->renderHandledBy();
      $quota = $this->renderQuota();
  
      return <<<HTML
        <div>
            <div class="box-header fw-semibold">
                Handled by:
            </div>
            <div class="box-body">
                {$handled}
                {$quota}
            </div>
        </div>
      HTML;
  }

  public function getOtherUserInfo()
  {
      $viewer = $this->getViewer();
      // $this->loadUserData($viewer);
  
      $department         = $this->user_profiledetail['department'] ?? '';
      $education_level    = $this->user_profiledetail['education_level'] ?? '';
      $discipline         = $this->user_profiledetail['discipline'] ?? '';
      $professional_cert  = $this->user_profiledetail['professional_cert'] ?? '';
      $learning_interest  = $this->user_profiledetail['learning_interest'] ?? '';
      $hobby              = $this->user_profiledetail['hobby'] ?? '';
      $organization_grade = $this->user_profiledetail['organization_grade'] ?? '';
      $years_in_org       = $this->user_profiledetail['years_in_org'] ?? '';
  
      $date_of_birth = isset($this->user_profiledetail['date_of_birth'])
          ? \Format::date($this->user_profiledetail['date_of_birth'], 'date')
          : '';
  
      $marital_status = $this->user_profiledetail['marital_status'] ?? '';
  
      $dob_value = ($viewer == $this->_id_user || $this->_user_profile->godMode())
          ? $date_of_birth
          : 'Hidden';
  
      $marital_value = ($viewer == $this->_id_user || $this->_user_profile->godMode())
          ? $marital_status
          : 'Hidden';
  
      $department = HelperTool::getItemDesc($department, 'dept');
      $education_level = HelperTool::getItemDesc($education_level, 'edulevel');
      $discipline = HelperTool::getItemDesc($discipline, 'discipline');
      $professional_cert = HelperTool::getItemDesc($professional_cert, 'profcert');
      $organization_grade = HelperTool::getItemDesc($organization_grade, 'orggrade');
  
      $html = '
      <div class="box-body pt-0">
          <div class="row mb-2">
              <div class="col-5 text-muted">Department</div>
              <div class="col-7">'.$department.'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Education Level</div>
              <div class="col-7">'.$education_level.'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Discipline</div>
              <div class="col-7">'.$discipline.'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Professional Cert</div>
              <div class="col-7">'.$professional_cert.'</div>
          </div>
  '.(!empty($this->user_profiledetail['other_certifications'])
      ? '<div class="row mb-2"><div class="col-5 text-muted">Other Certifications</div><div class="col-7">'
        .htmlspecialchars((string) $this->user_profiledetail['other_certifications'], ENT_QUOTES, 'UTF-8').'</div></div>'
      : '').'
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Learning Interest</div>
              <div class="col-7">'.$learning_interest.'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Hobby</div>
              <div class="col-7">'.$hobby.'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Organization Grade</div>
              <div class="col-7">'.$organization_grade.'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Years In Org</div>
              <div class="col-7">'.$years_in_org.'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Date Of Birth</div>
              <div class="col-7">'.$dob_value.'</div>
          </div>
  
          <div class="row mb-2">
              <div class="col-5 text-muted">Marital Status</div>
              <div class="col-7">'.$marital_value.'</div>
          </div>
    </div>
      ';
  
      return $html;
  }

  // calcola gli amministratori diretti dell'utente
  public function getManageUser($id_user)
  {
    $sql = 'select idstAdmin, firstname, lastname
                from core_admin_tree, core_user
                where core_admin_tree.idst=' . $id_user . ' and core_admin_tree.idstAdmin = core_user.idst';

    $re = sql_query($sql);
    $out1 = '<ul>';
    $out = '';
    $cont = 0;
    while (list($idstAdmin, $firstname, $lastname) = sql_fetch_row($re)) {
      $out .= '<li><b>' . $firstname . ' ' . $lastname . '</b>,';
      ++$cont;
    }
    $out2 = '</ul>';

    if ($out != '') {
      $out = substr($out, 0, -1);
      $out = $out1 . $out . $out2 . '-' . $cont;
    }

    $array_out = [];
    $array_out['cont'] = $cont;
    $array_out['content'] = $out;

    return $array_out;
  }

  // calcola da chi è gestito l'utente corrente
  public function getManagerOrgBy($id_user)
  {
    // calcola organigrammi di appartenenza

    require_once _adm_ . '/models/UsermanagementAdm.php';

    $modelUser = new UsermanagementAdm();

    $vett_org = $modelUser->getUserFolders($id_user);
    $out = '<ul>';
    $cont = 0;
    foreach ($vett_org as $key => $value) {
      $manager = $this->getManagerFolder($key);
      $vett_manager = explode('#', $manager);
      if ($vett_manager[1] > 0) {
        $out .= '<li>' . $value . ' ' . $vett_manager[0];
        ++$cont;
      }
    }
    $out .= '</ul>';

    $array_out = [];
    $array_out['cont'] = $cont;
    $array_out['content'] = $out;

    return $array_out;
  }

  // calcola gruppi di appartenenza, e relativi admin
  public function getManagerGroupBy($id_user)
  {
    require_once _adm_ . '/models/UsermanagementAdm.php';

    $modelUser = new UsermanagementAdm();

    $vett_gruop = $modelUser->getUserGroups($id_user);
    $out = '<ul>';
    $cont = 0;
    foreach ($vett_gruop as $key => $value) {
      $manager = $this->getManagerGroup($key);
      $vett_manager = explode('#', $manager);
      if ($vett_manager[1] > 0) {
        $out .= '<li>' . $value . ' ' . $vett_manager[0];
        ++$cont;
      }
    }
    $out .= '</ul>';

    $array_out = [];
    $array_out['cont'] = $cont;
    $array_out['content'] = $out;

    //return $out."-".$cont;
    return $array_out;
  }

  // calcola ruoli di appartenenza e relativ admin
  public function getMaganerRoleBy($id_user)
  {
    require_once _adm_ . '/models/FunctionalrolesAdm.php';
    $modelRole = new FunctionalrolesAdm();

    $user_fncroles = $this->_up_data_man->getUserFunctionalRoles($id_user);

    $vett_role = $modelRole->getUserFunctionalRoles($user_fncroles);

    $out = '<ul>';
    $cont = 0;
    foreach ($user_fncroles as $key => $value) {
      $manager = $this->getManagerGroup($key);
      $vett_manager = explode('#', $manager);
      if ($vett_manager[1] > 0) {
        $out .= '<li>' . $value->name . ' ' . $vett_manager[0];
        ++$cont;
      }
    }
    $out .= '</ul>';

    $array_out = [];
    $array_out['cont'] = $cont;
    $array_out['content'] = $out;

    //return $out."-".$cont;
    return $array_out;
  }

  // calcola admin del gruppo
  public function getManagerGroup($id_group)
  {
    $sql = 'select idstAdmin, firstname, lastname
                from core_admin_tree, core_user
                where core_admin_tree.idst=' . $id_group . ' and core_admin_tree.idstAdmin = core_user.idst';

    $re = sql_query($sql);
    $out = '';
    $cont = 0;
    while (list($idstAdmin, $firstname, $lastname) = sql_fetch_row($re)) {
      $out .= $firstname . ' ' . $lastname . ',';
      ++$cont;
    }

    if ($out != '') {
      $out = substr($out, 0, -1);

      return ' <b>(' . $out . ')</b>#' . $cont;
    } else {
      return '#0';
    }
  }

  // calcola admin dell'organigramma
  public function getManagerFolder($id_oc)
  {
    $sql = 'select idstAdmin , firstname, lastname
                from core_admin_tree, core_org_chart_tree , core_user
                where idst_oc=' . $id_oc . ' and idst_ocd=core_admin_tree.idst
                and
                core_admin_tree.idstAdmin = core_user.idst
                ';

    $re = sql_query($sql);
    $out = '';
    $cont = 0;
    while (list($idstAdmin, $firstname, $lastname) = sql_fetch_row($re)) {
      $out .= $firstname . ' ' . $lastname . ',';
      ++$cont;
    }

    if ($out != '') {
      $out = substr($out, 0, -1);

      return ' <b>(' . $out . ')</b>#' . $cont;
    } else {
      return '#0';
    }
  }

  // calcola stringa ruolo amministrativo
  public function getRoleAdmin($id_user)
  {
    $sql = 'select groupid from core_group , core_group_members where idstMember=' . $id_user . " and core_group.idst=core_group_members.idst and groupid like '%adminrules%'";
    $re_query = sql_query($sql);
    $row = sql_fetch_row($re_query);

    if (!$row) {
      return '';
    }
    $vett = explode('/', $row[0]);

    return $vett[3];
  }

  public function getViewUserFiles()
  {
    require_once _base_ . '/lib/lib.navbar.php';

    $viewer = $this->getViewer();
    $type = Tangerine365\lib\Get::req('type', DOTY_MIXED, '');

    $this->loadUserData($viewer);

    // main container ---------------------------------------------------------------------
    $html = '<h1>' . $this->_lang->def('_PROFILE') . ': ' . $this->resolveUsername() . '</h1>';
    $html .= '<div id="up_user_info" class="up_user_info">';

    $html .= $this->getUserRelatedAction($type);

    require_once _adm_ . '/lib/lib.myfiles.php';

    $user_file = new MyFilesPolicy(
      $this->_user_profile->getIdUser(),
      $this->getViewer(),
      $this->_up_data_man->isFriend($this->_user_profile->getIdUser(), $this->getViewer()),
      $this->_up_data_man->isTeacher($this->getViewer())
    );

    $num_files = $user_file->getFileCount($type);

    $nav_bar = new NavBar('ini', UP_FILE_LIMIT, $num_files, 'link');
    $ini = $nav_bar->getSelectedElement();
    $nav_bar->setLink($this->_url_man->getUrl($this->_varname_action . '=view_files&type=' . $type . ''));

    $re_files = $user_file->getFileList($type, false, false, $ini, UP_FILE_LIMIT);

    switch ($type) {
      case 'image':
        $html .= '<h2 class="up_type1">' . $this->_lang->def('_IMAGES') . '</h2>'

          . $nav_bar->getNavBar($ini)
          . '<div class="up_box_files">';
        if ($re_files && $num_files > 0) {
          $html .= '<ul class="image_list">';
          while ($image = $user_file->fetch_row($re_files)) {
            $size = @getimagesize($GLOBALS['where_files_relative'] . $user_file->getFileAddress($image[MYFILE_FILE_NAME]));

            $class_limit = '';
            if (($size[0] > 200) && ($size[0] > $size[1])) {
              $class_limit = 'image_limit_width';
            }
            if ($size[1] > 200 && ($size[0] < $size[1])) {
              $class_limit = 'image_limit_height';
            }
            $html .= '<li>'
              . '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=file_details&id_user=' . $this->_id_user . '&type=' . $type . '&id_file=' . $image[MYFILE_ID_FILE]) . '">'
              . '<img class="user_image ' . $class_limit . '" src="' . $GLOBALS['where_files_relative'] . $user_file->getFileAddress($image[MYFILE_FILE_NAME]) . '" '
              . 'title="' . strip_tags($image[MYFILE_DESCRIPTION]) . '" alt="' . strip_tags($image[MYFILE_TITLE]) . '" />'
              . '<br/>'
              . $image[MYFILE_TITLE]
              . '</a>'
              . '</li>';
          }
          $html .= '</ul>';
        } else {
          $html .= '<p>' . $this->_lang->def('_NO_IMAGE_FOUND') . '</p>';
        }
        $html .= '<div class="nofloat"></div>'
          . '</div>';

        break;
      case 'video':
        $html .= '<h2 class="up_type1">' . $this->_lang->def('_USER_VIDEOS') . '</h2>'

          . $nav_bar->getNavBar($ini)
          . '<div class="up_box_files">';
        if ($re_files && $num_files > 0) {
          require_once _base_ . '/lib/lib.multimedia.php';

          $html .= '<ul class="video_list">';
          while ($video = $user_file->fetch_row($re_files)) {
            $play_code = getEmbedPlay(
              $GLOBALS['where_files_relative'] . $user_file->getFilePath(),
              $video[MYFILE_FILE_NAME],
              false,
              '250',
              false,
              false
            );

            $class_limit = '';
            $html .= '<li>'
              . ($play_code === false
                ? implode('_', array_slice(explode('_', $video[MYFILE_FILE_NAME]), 3))
                : $play_code)
              . '<br />'
              . '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=file_details&id_user=' . $this->_id_user . '&type=' . $type . '&id_file=' . $video[MYFILE_ID_FILE]) . '">'
              . $video[MYFILE_TITLE] . ($play_code === false ? ' (' . $this->_lang->def('_DOWNLOAD') . ')' : '')
              . '</a>'
              . '</li>';
          }
          $html .= '</ul>';
        } else {
          $html .= '<p>' . $this->_lang->def('_NO_IMAGE_FOUND') . '</p>';
        }
        $html .= '<div class="nofloat"></div>'
          . '</div>';

        break;
      case 'audio':
        $html .= '<h2 class="up_type1">' . $this->_lang->def('_USER_AUDIO') . '</h2>'

          . $nav_bar->getNavBar($ini)
          . '<div class="up_box_files">';
        if ($re_files && $num_files > 0) {
          require_once _base_ . '/lib/lib.multimedia.php';

          $html .= '<ul class="video_list">';
          while ($audio = $user_file->fetch_row($re_files)) {
            $play_code = getEmbedPlay(
              $GLOBALS['where_files_relative'] . $user_file->getFilePath(),
              $audio[MYFILE_FILE_NAME],
              false,
              '250',
              false,
              false
            );

            $class_limit = '';
            $html .= '<li>'
              . ($play_code === false
                ? implode('_', array_slice(explode('_', $audio[MYFILE_FILE_NAME]), 3))
                : $play_code)
              . '<br />'
              . '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=file_details&id_user=' . $this->_id_user . '&type=' . $type . '&id_file=' . $audio[MYFILE_ID_FILE]) . '">'
              . $audio[MYFILE_TITLE] . ($play_code === false ? ' (' . $this->_lang->def('_DOWNLOAD') . ')' : '')
              . '</a>'
              . '</li>';
          }
          $html .= '</ul>';
        } else {
          $html .= '<p>' . $this->_lang->def('_NO_IMAGE_FOUND') . '</p>';
        }
        $html .= '<div class="nofloat"></div>'
          . '</div>';

        break;
      case 'other':
        $html .= '<h2 class="up_type1">' . $this->_lang->def('_USER_OTHER') . '</h2>'

          . $nav_bar->getNavBar($ini)
          . '<div class="up_box_files">';
        if ($re_files && $num_files > 0) {
          require_once _base_ . '/lib/lib.multimedia.php';

          $html .= '<ul class="other_list">';
          while ($other = $user_file->fetch_row($re_files)) {
            $class_limit = '';
            $html .= '<li>'
              . '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=file_details&id_user=' . $this->_id_user . '&type=' . $type . '&id_file=' . $other[MYFILE_ID_FILE]) . '">'
              . '<img src="' . getPathImage('fw') . mimeDetect($user_file->getFilePath() . $other[MYFILE_FILE_NAME]) . '" alt="myme-type" />'
              . $other[MYFILE_TITLE]
              . '</a>'
              . '<br/>'
              . $other[MYFILE_DESCRIPTION]
              . '</li>';
          }
          $html .= '</ul>';
        } else {
          $html .= '<p>' . $this->_lang->def('_NO_IMAGE_FOUND') . '</p>';
        }
        $html .= '<div class="nofloat"></div>'
          . '</div>';

        break;
    }
    $html .= $nav_bar->getNavBar($ini);
    $html .= '</div>';

    return $html;
  }

  public function getViewUserFileDetail()
  {
    require_once _base_ . '/lib/lib.navbar.php';

    $viewer = $this->getViewer();
    $type = Tangerine365\lib\Get::req('type', DOTY_MIXED, '');
    $id_file = Tangerine365\lib\Get::req('id_file', DOTY_MIXED, '');

    $this->loadUserData($viewer);

    // main container ---------------------------------------------------------------------
    $html = '<h1>' . $this->_lang->def('_PROFILE') . ': ' . $this->resolveUsername() . '</h1>';
    $html .= '<div id="up_user_info" class="up_user_info">';

    $html .= $this->getUserRelatedAction($type);

    require_once _adm_ . '/lib/lib.myfiles.php';

    $user_file = new MyFilesPolicy(
      $this->_user_profile->getIdUser(),
      $this->getViewer(),
      $this->_up_data_man->isFriend($this->_user_profile->getIdUser(), $this->getViewer()),
      $this->_up_data_man->isTeacher($this->getViewer())
    );

    $file = $user_file->getFileInfo($id_file);

    if ($file == false) {
      $html .= $this->_lang->def('_THE_FILE_DOESNT_EXIST')
        . '</div>';

      return $html;
    }

    $html .= '<h2 class="up_type1">' . $file[MYFILE_TITLE] . '</h2>';
    if ($file[MYFILE_DESCRIPTION] != '') {
      $html .= '<div class="up_description">'
        . '<b>' . $this->_lang->def('_DESCRIPTION') . ': </b>'
        . $file[MYFILE_DESCRIPTION]
        . '</div>';
    }
    $id_thread = Tangerine365\lib\Get::req('idThread', DOTY_INT, 0);
    $html .= getBackUi(
      $this->_url_man->getUrl('id_user=' . $this->_id_user . '&' . $this->_varname_action . '=view_files&type=' . $type . '&idThread=' . $id_thread . ''),
      $this->_lang->def('_BACK')
    );

    $html .= '<div class="up_box_details">';
    $type = $file[MYFILE_AREA];
    switch ($type) {
      case 'image':
        $html .= '<img src="' . $GLOBALS['where_files_relative'] . $user_file->getFileAddress($file[MYFILE_FILE_NAME]) . '" '
          . 'title="' . strip_tags($file[MYFILE_DESCRIPTION]) . '" alt="' . strip_tags($file[MYFILE_TITLE]) . '" />';
        break;
      case 'video':
        require_once _base_ . '/lib/lib.multimedia.php';
        $html .= getEmbedPlay($GLOBALS['where_files_relative'] . $user_file->getFilePath(), $file[MYFILE_FILE_NAME]);
        break;
      case 'audio':
        require_once _base_ . '/lib/lib.multimedia.php';
        $html .= getEmbedPlay($GLOBALS['where_files_relative'] . $user_file->getFilePath(), $file[MYFILE_FILE_NAME]);
        break;
      case 'other':
        require_once _base_ . '/lib/lib.multimedia.php';
        $html .= getEmbedPlay($user_file->getFilePath(), $file[MYFILE_FILE_NAME]);
        break;
    }
    $html .= '</div>';
    $id_thread = Tangerine365\lib\Get::req('idThread', DOTY_INT, 0);
    $html .= getBackUi(
      $this->_url_man->getUrl('id_user=' . $this->_id_user . '&' . $this->_varname_action . '=view_files&type=' . $type . '&idThread=' . $id_thread . ''),
      $this->_lang->def('_BACK')
    );

    $html .= '</div>';

    return $html;
  }

  /**
   * display a little version of the user profile.
   */
  public function tinyUserInfo($picture)
  {
    $this->loadUserData($this->getViewer());
    $user_field = $this->loadUserField();

    $edit_mode = $this->_user_profile->editMode();

    [$class_picture, $this->max_dim_avatar] = $this->getPhotoLimit($picture);

    // main container ---------------------------------------------------------------------
    $html = '<div class="up_user_info">';

    //avatar -------------------------------------------------------------------
    $html .= '<div class="up_img_container">';

    $html .= (($this->user_info[ACL_INFO_AVATAR] != '')
      ? $this->getPASrc($this->user_info[ACL_INFO_AVATAR], $this->_lang->def('_AVATAR'), $class_picture)
      : '<img class="' . $class_picture . '" src="' . getPathImage() . 'standard/default-avatar.png" alt="' . $this->_lang->def('_NOAVATAR') . '" />')
      . '<br />'
      . $this->_lang->def('_AVATAR');
    // end avatar --------------------------------------------------------------------------
    $html .= '</div>';

    // user standard info -----------------------------------------------------------------
    $html .= '<table summary="' . $this->_lang->def('_USERPROFILE_SUMMARY') . '">'
      . '<caption class="up_name">' . $this->resolveUsername(false) . '</caption>';

    $html .= $this->getUIRowCode($this->_lang->def('_USERNAME'), $this->acl_man->relativeId($this->user_info[ACL_INFO_USERID]))
      . $this->getUIRowCode($this->_lang->def('_LASTNAME'), $this->user_info[ACL_INFO_LASTNAME])
      . $this->getUIRowCode($this->_lang->def('_FIRSTNAME'), $this->user_info[ACL_INFO_FIRSTNAME])
      . $this->getUIRowCode($this->_lang->def('_EMAIL'), ($this->user_info[ACL_INFO_EMAIL] !== false
        ? '<a href="mailto:' . $this->user_info[ACL_INFO_EMAIL] . '">' . $this->user_info[ACL_INFO_EMAIL] . '</a>'
        : $this->_lang->def('_HIDDEN')));
    // user extra field ------------------------------------------------------------------

    if (!empty($user_field)) {
      foreach ($user_field as $value) {
        $html .= $this->getUIRowCode($value['name'], $value['value']);
      }
    }

    // end print contacts ----------------------------------------------------------------
    $html .= '</table>';

    // close the floating of the avatar ----------------------------------------
    $html .= '<div class="nofloat"></div>';

    $html .= '</div>';

    return $html;
  }

  /**
   * display a minimal version of the user profile.
   */
  public function minimalUserInfo($picture, $link_to = false)
  {
    $this->loadUserData($this->getViewer());
    $is_online = $this->_up_data_man->isOnline($this->_user_profile->getIdUser());
    $online_status = ($is_online === 'unk'
      ? $this->_lang->def('_HIDDEN')
      : ($is_online ? $this->_lang->def('_USERONLINE') : $this->_lang->def('_USEROFFLINE'))
    );

    [$class_picture, $this->max_dim_avatar] = $this->getPhotoLimit($picture);

    // main container ---------------------------------------------------------------------
    $html = '<div style="width:95%;">';
    $html .= '<div class="up_user_info">';
    if ($this->_user_profile->getIdUser() != $this->getViewer()) {
      $html .= $this->getUserRelatedAction('', false);
    }

    // avatar -------------------------------------------------------------------

    if ($this->_user_profile->useAvatar()) {
      $html .= '<div class="up_img_container">';
      $html .= (($this->user_info[ACL_INFO_AVATAR] != '')
        ? $this->getPASrc($this->user_info[ACL_INFO_AVATAR], $this->_lang->def('_AVATAR'), $class_picture)
        : '<img class="' . $class_picture . '" src="' . getPathImage() . 'standard/default-avatar.png" alt="' . $this->_lang->def('_NOAVATAR') . '" />')
        . '<br />'
        . $this->_lang->def('_AVATAR');
      // end avatar --------------------------------------------------------------------------
      $html .= '</div>';
    }
    // user standard info -----------------------------------------------------------------
    //require_once(_base_.'/lib/lib.urlmanager.php');
    $link = '<a href="' . $this->_url_man->getUrl('modname=profile&op=profile&id_user=' . $this->_id_user . '&back=1&ap=goprofile">');
    $html .= '<table summary="' . $this->_lang->def('_USERPROFILE_SUMMARY') . '">'
      . '<caption class="up_name">' . $link . $this->resolveUsername(false) . '</a></caption>';

    $html .= $this->getUIRowCode($this->_lang->def('_USERNAME'), $this->acl_man->relativeId($this->user_info[ACL_INFO_USERID]))
      . $this->getUIRowCode($this->_lang->def('_LASTNAME'), $this->user_info[ACL_INFO_LASTNAME])
      . $this->getUIRowCode($this->_lang->def('_FIRSTNAME'), $this->user_info[ACL_INFO_FIRSTNAME])
      . $this->getUIRowCode($this->_lang->def('_EMAIL'), ($this->user_info[ACL_INFO_EMAIL] !== false
        ? '<a href="mailto:' . $this->user_info[ACL_INFO_EMAIL] . '">' . $this->user_info[ACL_INFO_EMAIL] . '</a>'
        : $this->_lang->def('_HIDDEN')));
    if ($this->getViewer() != $this->_id_user) {
      if ($this->_up_data_man->isFriend($this->_id_user, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        $html .= $this->getUIRowCode($this->_lang->def('_IS_FRIEND'), $this->_lang->def('_YES'));
      } else {
        $html .= $this->getUIRowCode($this->_lang->def('_IS_FRIEND'), $this->_lang->def('_NO'));
      }
    }
    if ($this->getViewer() != $this->_id_user) {
      $html .= $this->getUIRowCode($this->_lang->def('_STATUS'), $online_status);
    }
    // end print contacts ----------------------------------------------------------------
    $html .= '</table>';
    if ($link_to !== false) {
      $html .= '<a href="' . $link_to . '">' . $this->_lang->def('_GOTO_PROFILE') . '</a>';
    }
    // close the floating of the avatar ----------------------------------------
    $html .= '<div class="nofloat"></div>';

    $html .= '</div>';

    $html .= '</div>';

    return $html;
  }

  public function homePhotoProfile($picture = false, $viewer = false, $intest = false)
  {
    $this->loadUserData($this->getViewer());
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    [$class_picture, $this->max_dim_avatar] = $this->getPhotoLimit($picture);

    $html = '';

    $html .= ''
      . (($this->user_info[ACL_INFO_AVATAR] != '')
        ? $this->getPASrcHome($this->user_info[ACL_INFO_AVATAR], $this->_lang->def('_AVATAR'), 'boxed') . ''
        : '<img width="30px" width="30px"  class="avatar" src="' . getPathImage() . 'standard/default-avatar.png" alt="' . $this->_lang->def('_NOAVATAR') . '" /> ')
      . '';

    return $html;
  }

  public function homeUserProfile($picture = false, $viewer = false, $intest = false)
  { //crea la parte del profilo riguardante la foto e i certificati/messaggi
    $this->loadUserData($this->getViewer());
    $unread_num = 0;
    $perm_message = false;
    [$class_picture, $this->max_dim_avatar] = $this->getPhotoLimit($picture);
    $pendent = 0;
    //$html = ' <div class="container-fluid"> <div class="row">';
    $html = '<div class="row profile">';

    $ma = new Man_MiddleArea();
    if ($ma->currentCanAccessObj('mo_message')) {
      $perm_message = true;
      require_once _adm_ . '/lib/lib.message.php';
      $msg = new Man_Message();
      $unread_num = $msg->getCountUnreaded(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), [], '', true);
    }

    if ($ma->currentCanAccessObj('mo_7')) {
      $perm_certificate = true;
    }

    if ($ma->currentCanAccessObj('mo_34')) {
      $perm_competence = true;
    }

    $html .= '<div class="col-xs-4">'
      . ((!empty($this->user_info) && $this->user_info[ACL_INFO_AVATAR] != '') ? $this->getPASrc($this->user_info[ACL_INFO_AVATAR], "", 'boxed') : '<div class="boxed" style="background-image: url(' . getPathRestylingImage() . ')images/icons/user-panel/icon--up-photo-placeholder.png"></div>')
      . '</div>
                   <div class="col-xs-7">';
    if (!empty($this->user_info)) {
      if (Tangerine365\lib\Get::sett('profile_modify') == 'redirect' && Tangerine365\lib\Get::sett('profile_modify_url')) {
        // $html .= '<a href="' . Tangerine365\lib\Get::sett('profile_modify_url') . '" target="_blank" title="' . Lang::t('_PROFILE', 'profile') . '">
        //                     <i data-lucide="pencil">' . Lang::t('_PROFILE', 'profile') . '</i>
        //                 </a>';
        $html .= '<br><span><b>' . $this->acl_man->relativeId($this->user_info[ACL_INFO_LASTNAME]) . ' ' . $this->acl_man->relativeId($this->user_info[ACL_INFO_FIRSTNAME]) . '</b></span>
        <a href="mailto:' . $this->user_info[ACL_INFO_EMAIL] . '">' . $this->user_info[ACL_INFO_EMAIL] . '</a>
                    ';
      } elseif (Tangerine365\lib\Get::sett('profile_modify') != 'disallow') {
        // $html .= '<a href="index.php?r=lms/profile/show" title="' . Lang::t('_PROFILE', 'profile') . '">
        //                     <i data-lucide="pencil">' . Lang::t('_PROFILE', 'profile') . '</i>
        //                 </a>';
        $html .= '<br><span><b>' . $this->acl_man->relativeId($this->user_info[ACL_INFO_LASTNAME]) . ' ' . $this->acl_man->relativeId($this->user_info[ACL_INFO_FIRSTNAME]) . '</b></span>
        <a href="mailto:' . $this->user_info[ACL_INFO_EMAIL] . '">' . $this->user_info[ACL_INFO_EMAIL] . '</a>
                    ';
      } else {
        $html .= '
                        <a href="index.php?r=lms/profile/show">'
        . $this->acl_man->relativeId($this->user_info[ACL_INFO_LASTNAME]) . ' ' . $this->acl_man->relativeId($this->user_info[ACL_INFO_FIRSTNAME])
          . '</a>
                        <a href="mailto:' . $this->user_info[ACL_INFO_EMAIL] . '">' . $this->user_info[ACL_INFO_EMAIL] . '</a>
                    ';
      }
    }

    $viewer = $this->getViewer();

    $lastenter = $viewer == $this->_id_user
          ? getLastEnter()
          : $this->user_info[ACL_INFO_LASTENTER];

    $lastenter = $this->formatLastEnter($lastenter);

    $html .= '</div></div>'; // /row

    $html .= '<div class="row comunication">'; //pulsanti certificati-messaggi
    $html .= '<div class="col-xs-12 primary-color">Last Login: <span class="primary-color">'.$lastenter.'</span></div>';

    if ($perm_certificate) {
      $html .= '<div class="col-xs-12"><a href="index.php?r=lms/mycertificate/show&sop=unregistercourse">' . Lang::t('_MY_CERTIFICATE', 'menu_over') . '</a></div>';
    }

    // BUG FIX LRZ: #19834
    //if (isset($perm_competence) && $perm_competence) $html .= '<div class="col-xs-4"><a class="btn btn-default" href="index.php?modname=mycompetences&op=mycompetences&op=unregistercourse">' . Lang::t('_COMPETENCES', 'standard') . '</a></div>';
    if (isset($perm_competence) && $perm_competence) {
      $html .= '<div class="col-xs-12"><a href="index.php?modname=mycompetences&op=mycompetences&sop=unregistercourse">' . Lang::t('_COMPETENCES', 'standard') . '</a></div>';
    }

    if ($unread_num > 0 && $perm_message) {
      $html .= '<div class="col-xs-12"><a href="index.php?r=message/show&sop=unregistercourse">' . Lang::t('_MESSAGES', 'standard') . '<b class="num_notify"><i style="font-size:.78em">' . $unread_num . '</i></b></a></div>';
    }
    if ($unread_num == 0 && $perm_message) {
      $html .= '<div class="col-xs-12"><a href="index.php?r=message/show&sop=unregistercourse">' . Lang::t('_MESSAGES', 'standard') . '</a></div>';
    }

    $buttonsHtml = Events::trigger('lms.profile.buttons', ['manager' => $ma, 'html' => $html]);

    $html = $buttonsHtml['html'];

    $html .= '</div>'; //chiusura pulsanti certificati-messaggi

    $pg = new PluginManager('UserProfile');
    foreach ($pg->run('show_home') as $_html) {
      $html .= $_html;
    }

    // box carriera
    require_once _lms_ . '/lib/lib.middlearea.php';
    require_once _lms_ . '/modules/course/course.php';
    $ma = new Man_MiddleArea();
    $access_career = $ma->currentCanAccessObj('career');

    if ($access_career) {
      $url = $this->_url_man;
      $course_stats = userCourseList($url, false, false);        //TODO:  review this call . use course list to compute carreer

      $base_url = 'index.php?' . Tangerine365\lib\Get::home_page_query() . '&amp;filter=';
      $end = 0;
      if (isset($course_stats['with_ustatus'][_CUS_END]) && $course_stats['with_ustatus'][_CUS_END] != 0) {
        $end = $course_stats['with_ustatus'][_CUS_END];
      }

      $html .= '<div class="row career">';
      $html .= '<div class="col-xs-12">'
        . '
          <h2 onclick="showUserPanelCareerStats()">
            ' . $this->_lang->def('_CAREER') .
            '<span><i id="caret-icon" data-lucide="chevron-right"></i></span>
          </h2>'
        . '<ul class="list-group" id="user-panel__career-statlist" hidden>'
        . '<li class="list-group-item">'
        . $this->_lang->def('_TOTAL_COURSE') . '<span class="badge">' . ($course_stats['total'] - $end) . '</span>'
        . '</li>'
        . (isset($course_stats['with_ustatus'][_CUS_END]) && $course_stats['with_ustatus'][_CUS_END] != 0
          ? '<li class="list-group-item">' . $this->_lang->def('_COURSE_END') . '<span class="badge">' . $course_stats['with_ustatus'][_CUS_END] . '</span></li>'
          : '')
        . (isset($course_stats['expiring']) && $course_stats['expiring'] != 0
          ? '<li class="list-group-item">' . $this->_lang->def('_COURSE_EXPIRING') . '<span class="badge">' . $course_stats['expiring'] . '</span></li>'
          : '');

      if (count($course_stats['with_ulevel']) > 1) {
        require_once _lms_ . '/lib/lib.levels.php';
        $lvl = CourseLevel::getTranslatedLevels();
        foreach ($course_stats['with_ulevel'] as $lvl_num => $quantity) {
          $html .= '<li class="list-group-item">' . str_replace('[level]', $lvl[$lvl_num], $this->_lang->def('_COURSE_AS')) . '<span class="badge">' . $quantity . '</span></li>';
        } //end foreach
      }

      require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
      $cert = new Certificate();

      $filter['id_user'] = $this->_id_user;

      $modelMyCertLMS = new MycertificateLms($this->_id_user);

      $tot_cert = $cert->countAssignment($filter) + $modelMyCertLMS->countMyMetaCertificates();

      $html .= ''

        . (isset($course_stats['cert_relesable']) /*&& $tot_cert != 0*/
          ? '<li class="list-group-item"><a href="index.php?r=lms/mycertificate/show&sop=unregistercourse">' . $this->_lang->def('_CERT_RELESABLE') . '</a><span class="badge">' . $tot_cert . '</span></li>'
          : '')

        . ($pendent != 0
          ? '<li class="list-group-item"><a href="index.php?modname=myfriends&amp;op=myfriends">' . $this->_lang->def('_FRIEND_PENDENT') . '</a><span class="badge">' . $pendent . '</span></li>'
          : '')

        . '</ul>' // ./content
        . '</div>' // ./col-xs-12
        . '</div>'; // ./row
    }

    return $html;
  }

  /**
   * display username and avatar.
   */
  public function getUserPanelData($picture)
  {
    $this->loadUserData($this->getViewer());

    [$class_picture, $this->max_dim_avatar] = $this->getPhotoLimit($picture);

    // main container ---------------------------------------------------------------------
    $data = [];
    $data['display_name'] = $this->resolveUsername();

    $data['avatar'] = (($this->user_info[ACL_INFO_AVATAR] != '')
      ? $this->getPASrc($this->user_info[ACL_INFO_AVATAR], $this->_lang->def('_AVATAR'), $class_picture)
      : '<img class="' . $class_picture . '" src="' . getPathImage() . 'standard/default-avatar.png" alt="' . $this->_lang->def('_NOAVATAR') . '" />');

    $data['actions'] = $this->getUserRelatedAction('', false, true);

    $data['is_online'] = $this->_up_data_man->isOnline($this->_id_user);

    return $data;
  }

  public function userIdMailProfile($picture = false, $viewer = false, $intest = true)
  {
    $this->loadUserData($this->getViewer());
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $html = '<div class="user_presentation">' . "\n"

      . '<div class="mini_block">' . "\n\t"
      . '<p class="userinfo">' . "\n\t\t"
      . '<b>' . $this->_lang->def('_USERNAME') . ':</b> ' . $this->acl_man->relativeId($this->user_info[ACL_INFO_USERID])
      . '</p>' . "\n\t"
      . '<p class="userinfo">' . "\n\t\t"
      . '<b>' . $this->_lang->def('_EMAIL') . ':</b> '
      . ($this->user_info[ACL_INFO_EMAIL] !== false
        ? '<a href="mailto:' . $this->user_info[ACL_INFO_EMAIL] . '">' . $this->user_info[ACL_INFO_EMAIL] . '</a>'
        : $this->_lang->def('_HIDDEN')
      ) . "\n\t"
      . '</p>' . "\n\t"
      . '</div>' . "\n"

      . '</div>' . "\n";

    return $html;
  }

  /**
   * gui for user info management.
   */
  public function getUserInfoModUi()
  {
    if (function_exists('useNewUi') && useNewUi()) {
      // 1Gov page (lib/lib.onegov_profile.php): same form, fields and save action
      require_once _base_ . '/lib/lib.onegov_profile.php';

      return (new OneGovProfileForms($this))->editProfile();
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.preference.php';

    $this->loadUserData($this->_user_profile->getIdUser());

    $preference = new UserPreferences($this->_user_profile->getIdUser());

    $getContentHeader= getContentHeader('Edit Profile', array_merge(
      function_exists('useNewUi') && useNewUi() ? [['label' => 'Settings']] : [], [
      ['label' => 'User Profile', 'url' => 'index.php?r=lms/profile/show'],
      ['label' => 'Edit Profile'],
    ]));

    $html = $getContentHeader . '<div class="box">
    <div class="up_user_info box-body">'
      . '<div class="up_name">' . $this->resolveUsername(false, $this->_user_profile->getIdUser()) . '</div>';
    // user standard info -----------------------------------------------------------------
    $html .= Form::openForm('mod_up', $this->_url_man->getUrl($this->_varname_action . '=saveinfo'), false, false, 'multipart/form-data');
    if ($this->_user_profile->godMode()) {
      $html .= Form::getTextfield(
        $this->_lang->def('_USERNAME'),
        'up_userid',
        'up_userid',
        '255',
        Tangerine365\lib\Get::req('up_userid', DOTY_MIXED, $this->acl_man->relativeId($this->user_info[ACL_INFO_USERID]), true)
      );
    } else {
      $html .= Form::getLineBox(
        $this->_lang->def('_USERNAME'),
        $this->acl_man->relativeId($this->user_info[ACL_INFO_USERID])
      );
    }
    $html .= Form::getTextfield(
      $this->_lang->def('_LASTNAME'),
      'up_lastname',
      'up_lastname',
      '255',
      Tangerine365\lib\Get::req('up_lastname', DOTY_MIXED, $this->user_info[ACL_INFO_LASTNAME], true)
    )
      . Form::getTextfield(
        $this->_lang->def('_FIRSTNAME'),
        'up_firstname',
        'up_firstname',
        '255',
        Tangerine365\lib\Get::req('up_firstname', DOTY_MIXED, $this->user_info[ACL_INFO_FIRSTNAME], true)
      )

      // . Form::getLineBox(
      //   $this->_lang->def('_EMAIL'),
      //   $this->user_info[ACL_INFO_EMAIL]
      // );
      . Form::getHidden(
        $this->_lang->def('_EMAIL'),
        'up_email',
        Tangerine365\lib\Get::req('up_email', DOTY_MIXED, $this->user_info[ACL_INFO_EMAIL], true),
      );
    // user extra field ------------------------------------------------------------------

    $html .= $this->getPlayField();

    $html .= $preference->getModifyMask('ui.');

    if ($this->_user_profile->godMode()) {
      $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

      $html .= Form::getPassword(
        Lang::t('_NEW_PASSWORD', 'register'),
        'up_new_pwd',
        'up_new_pwd',
        '255'
      );

      $html .= Form::getPassword(
        Lang::t('_RETYPE_PASSWORD', 'register'),
        'up_repeat_pwd',
        'up_repeat_pwd',
        '255'
      );

      if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN && Tangerine365\lib\Get::cur_plat() === 'framework') {
        $html .= Form::getCheckBox(Lang::t('_FORCE_PASSWORD_CHANGE', 'admin_directory'), 'force_changepwd', 'force_changepwd', 1, $this->user_info[ACL_INFO_FORCE_CHANGE]);
      }

      $lv_lang = Tangerine365Language::createInstance('admin_directory', 'framework');
      if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN) {
        $level_list = [
          ADMIN_GROUP_GODADMIN => $lv_lang->def('_DIRECTORY_' . ADMIN_GROUP_GODADMIN),
          ADMIN_GROUP_ADMIN => $lv_lang->def('_DIRECTORY_' . ADMIN_GROUP_ADMIN),
          ADMIN_GROUP_USER => $lv_lang->def('_DIRECTORY_' . ADMIN_GROUP_USER),
        ];
      } else {
        $level_list = [
          ADMIN_GROUP_USER => $lv_lang->def('_DIRECTORY_' . ADMIN_GROUP_USER),
        ];
      }

      $html .= Form::getDropdown(
        $this->_lang->def('_LEVEL'),
        'up_level',
        'up_level',
        $level_list,
        $acl_man->getUserLevelId($this->_user_profile->getIdUser())
      );
    }

    //signature --------------------------------------------------------------------------

    $html .= Form::getTextarea(
      $this->_lang->def('_SIGNATURE'),
      'up_signature',
      'up_signature',
      Tangerine365\lib\Get::req('up_signature', DOTY_MIXED, $this->user_info[ACL_INFO_SIGNATURE], true)
    );

    if (isset($_GET['modname']) && $_GET['modname'] == 'reservation') {
      $html .= Form::openButtonSpace()
        . Form::getButton('save', 'save', $this->_lang->def('_SAVE'))
        . Form::getButton('undo_profile', 'undo_profile', $this->_lang->def('_UNDO'))
        . Form::closeButtonSpace();

      $html .= Form::closeForm()
        . '</div>';
    } else {
      $html .= Form::openButtonSpace()
        . Form::getButton('save', 'save', $this->_lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $this->_lang->def('_UNDO'))
        . Form::closeButtonSpace();

      $html .= Form::closeForm()
        . '</div>';
    }

    return $html;
  }

  public function getProfileDetailGui()
  {
    if (function_exists('useNewUi') && useNewUi()) {
      // 1Gov page (lib/lib.onegov_profile.php): same form, fields and save action
      require_once _base_ . '/lib/lib.onegov_profile.php';

      return (new OneGovProfileForms($this))->details();
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.preference.php';

    $this->loadUserData($this->_user_profile->getIdUser());

    $getContentHeader = getContentHeader('Edit Personal Information', [
      ['label' => 'User Profile', 'url' => 'index.php?r=lms/profile/show'],
      ['label' => 'Edit Personal Information'],
    ]);

    $dateofbirth        =   isset($this->user_profiledetail['date_of_birth']) ? \Format::date($this->user_profiledetail['date_of_birth'], 'date') : '';
    $marital_status     =   $this->user_profiledetail['marital_status'] ?? '';
    $department         =   $this->user_profiledetail['department'] ?? '';
    $education_level    =   $this->user_profiledetail['education_level'] ?? '';
    $discipline         =   $this->user_profiledetail['discipline'] ?? '';
    $professional_cert  =   $this->user_profiledetail['professional_cert'] ?? '';
    $learning_interest  =   $this->user_profiledetail['learning_interest'] ?? '';
    $hobby              =   $this->user_profiledetail['hobby'] ?? '';
    $organization_grade =   $this->user_profiledetail['organization_grade'] ?? '';
    $years_in_org       =   $this->user_profiledetail['years_in_org'] ?? '';

    $html = $getContentHeader . '<div class="box">
    <div class="up_user_info box-body">'
      . '<div class="up_name">' . $this->resolveUsername(false, $this->_user_profile->getIdUser()) . '</div>';
    // user standard info -----------------------------------------------------------------
    $html .= Form::openForm('profiledetform', $this->_url_man->getUrl($this->_varname_action . '=save_profiledetail'), false, false, 'multipart/form-data', 'style="padding:20px;"');
    $html .= '
        <div class="form-group row">
            <label for="date_of_birth" class="col-sm-2 col-form-label">Date of Birth</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
             ' . Form::getInputDatefield('', 'date_of_birth', 'date_of_birth', $dateofbirth, false, false, '', 'data-date-orientation="bottom" data-date-container="#profiledetform"') . '
            </div>
        </div>
        <div class="form-group row">
            <label for="marital_status" class="col-sm-2 col-form-label">Marital Status</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="marital_status" name="marital_status" class="form-control select2" data-placeholder="Select Marital Status" style="width: 100%;">
                <option value=""></option>
                <option ' . ($marital_status == 'Single' ? 'selected="selected"' : '') . '>Single</option>
                <option ' . ($marital_status == 'Married' ? 'selected="selected"' : '') . '>Married</option>
                <option ' . ($marital_status == 'Divorced' ? 'selected="selected"' : '') . '>Divorced</option>
                <option ' . ($marital_status == 'Widowed' ? 'selected="selected"' : '') . '>Widowed</option>
            </select>
            </div>
        </div>
        <div class="form-group row">
            <label for="department" class="col-sm-2 col-form-label">Group</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="department" name="department" class="form-control select2" data-placeholder="Select Department" style="width: 100%;">
                <option value=""></option>
                ' . HelperTool::getSysVariableWithOptions(1, '', $department) . '
            </select>
            </div>
        </div>
        <div class="form-group row">
            <label for="edulevel" class="col-sm-2 col-form-label">' . $this->_lang->def('_HIGHEST_LEVEL_OF_EDUCATION') . '</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="edulevel" name="edulevel" class="form-control select2" data-placeholder="Select Highest Level of Education" style="width: 100%;">
                <option value=""></option>
                ' . HelperTool::getSysVariableWithOptions(2, '', $education_level) . '
            </select>
            </div>
        </div>
        <div class="form-group row">
            <label for="discipline" class="col-sm-2 col-form-label">' . $this->_lang->def('_DISCIPLINE') . '</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="discipline" name="discipline" class="form-control select2" data-placeholder="Select Discipline" style="width: 100%;">
                <option value=""></option>
                ' . HelperTool::getSysVariableWithOptions(3, '', $discipline) . '
            </select>
            </div>
        </div>
        <div class="form-group row">
            <label for="profcert" class="col-sm-2 col-form-label">' . $this->_lang->def('_PROFESSIONAL_CERTIFICATION') . '</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="profcert" name="profcert[]" class="form-control select2" multiple="multiple" data-placeholder="Select Professional Certification" style="width: 100%;">
                <option value=""></option>
                ' . HelperTool::getSysVariableWithOptions(4, '', $professional_cert) . '
            </select>
            </div>
        </div>
        <div class="form-group row">
            <label for="learn_interest" class="col-sm-2 col-form-label">' . $this->_lang->def('_LEARNING_INTEREST') . '</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <input type="text" name="learn_interest" class="form-control" id="learn_interest" placeholder="Learning Interest" value="' . $learning_interest . '">
            </div>
        </div>
        <div class="form-group row">
            <label for="hobby" class="col-sm-2 col-form-label">' . $this->_lang->def('_HOBBY') . '</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <input type="text" class="form-control" id="hobby" name="hobby" placeholder="Hobby" value="' . $hobby . '">
            </div>
        </div>
        <div class="form-group row">
            <label for="org_grade" class="col-sm-2 col-form-label">' . $this->_lang->def('_ORGANIZATION_GRADE') . '</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="org_grade" name="org_grade" class="form-control select2" data-placeholder="Select Organization Grade" style="width: 100%;">
                <option value=""></option>
               ' . HelperTool::getSysVariableWithOptions(5, '', $organization_grade) . '
            </select>
            </div>
        </div>
        <div class="form-group row">
            <label for="yearinorg" class="col-sm-2 col-form-label">' . $this->_lang->def('_YEARS_IN_ORGANIZATION') . '</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="yearinorg" name="yearinorg" class="form-control select2" data-placeholder="Select Years in organization" style="width: 100%;">
                <option value=""></option';
    $yearOptions = array(
      "0 - 1 Year",
      "1 - 3 Years",
      "3 - 5 Years",
      "5 - 10 Years",
      "10 - 15 Years",
      "15 - 20 Years",
      "20 - Above"
    );
    foreach ($yearOptions as $yoption) {
      $selected = ($years_in_org == $yoption) ? 'selected="selected"' : '';
      $html .= '<option ' . $selected . '>' . $yoption . '</option>';
    }
    $html .= '
            </select>
            </div>
        </div>

        ';

    $html .= Form::openButtonSpace()
      . Form::getButton('save', 'save', $this->_lang->def('_SAVE'))
      . Form::getButton('undo', 'undo', $this->_lang->def('_UNDO'))
      . Form::closeButtonSpace();

    $html .= Form::closeForm()
      . '
            </div>
            <script>
                $(function () {
                    //Initialize Select2 Elements by iterating and setting dropdownParent to its wrapper column
                    $(".select2").each(function() {
                        var $this = $(this);
                        var $parent = $this.parent();
                        $parent.css("position", "relative");
                        $this.select2({
                            dropdownParent: $parent
                        });
                    });

                    $(".select2bs4").each(function() {
                        var $this = $(this);
                        var $parent = $this.parent();
                        $parent.css("position", "relative");
                        $this.select2({
                            theme: "bootstrap4",
                            dropdownParent: $parent
                        });
                    });

                    //Initialize Date of Birth datepicker to orient bottom
                    $("#date_of_birth").datepicker({
                        autoclose: true,
                        orientation: "bottom",
                        container: "#profiledetform"
                    });
                })
            </script>';

    return $html;
  }
  /**
   * check the user data filled in the mod user gui.
   *
   * @return mixed boolean true if all is ok , else a text that describe the error
   */
  public function checkUserInfo()
  {
    require_once _adm_ . '/lib/lib.field.php';

    $extra_field = new FieldList();
    if (!$this->_user_profile->godMode()) {
      $re_filled = $extra_field->isFilledFieldsForUser($this->_user_profile->getIdUser());
      if ($re_filled !== true) {
        return implode('<br/>', $re_filled);
      }
    }

    return true;
  }

  /**
   * return the standard data filled by the user in the mod gui.
   *
   * @return array the data filed by the user (lastname, firstname, email, password, signature)
   */
  public function getFilledData()
  {
    $std_filled = [
      'lastname' => Tangerine365\lib\Get::req('up_lastname', DOTY_MIXED, ''),
      'firstname' => Tangerine365\lib\Get::req('up_firstname', DOTY_MIXED, ''),
      'email' => Tangerine365\lib\Get::req('up_email', DOTY_MIXED, ''),
      'signature' => Tangerine365\lib\Get::req('up_signature', DOTY_MIXED, ''),
      'facebook_id' => Tangerine365\lib\Get::pReq('facebook_id', DOTY_MIXED, ''),
      'twitter_id' => Tangerine365\lib\Get::pReq('twitter_id', DOTY_MIXED, ''),
      'linkedin_id' => Tangerine365\lib\Get::pReq('linkedin_id', DOTY_MIXED, ''),
      'google_id' => Tangerine365\lib\Get::pReq('google_id', DOTY_MIXED, ''),
    ];
    if ($this->_user_profile->godMode()) {
      $std_filled['userid'] = Tangerine365\lib\Get::req('up_userid', DOTY_MIXED, '');
      $std_filled['new_pwd'] = Tangerine365\lib\Get::req('up_new_pwd', DOTY_MIXED, '');
      $std_filled['repeat_pwd'] = Tangerine365\lib\Get::req('up_repeat_pwd', DOTY_MIXED, '');
      $std_filled['force_change'] = (isset($_POST['force_changepwd']) ? Tangerine365\lib\Get::req('force_changepwd', DOTY_INT, 0) : 'no_mod');
      $std_filled['level'] = Tangerine365\lib\Get::req('up_level', DOTY_MIXED, '');
    }

    return $std_filled;
  }

  public function getFilledProfileData()
  {
    $std_filled = [
      'department' => Tangerine365\lib\Get::req('department', DOTY_MIXED, ''),
      'education_level' => Tangerine365\lib\Get::req('edulevel', DOTY_MIXED, ''),
      'discipline' => Tangerine365\lib\Get::req('discipline', DOTY_MIXED, ''),
      'professional_cert' => Tangerine365\lib\Get::req('profcert', DOTY_MIXED, ''),
      'learning_interest' => Tangerine365\lib\Get::pReq('learn_interest', DOTY_MIXED, ''),
      'hobby' => Tangerine365\lib\Get::pReq('hobby', DOTY_MIXED, ''),
      'organization_grade' => Tangerine365\lib\Get::pReq('org_grade', DOTY_MIXED, ''),
      'years_in_org' => Tangerine365\lib\Get::pReq('yearinorg', DOTY_MIXED, ''),
      'date_of_birth' => Tangerine365\lib\Get::pReq('date_of_birth', DOTY_MIXED, ''),
      'marital_status' => Tangerine365\lib\Get::pReq('marital_status', DOTY_MIXED, ''),
    ];

    return $std_filled;
  }

  /**
   * gui for user info password.
   */
  public function getUserPwdModUi()
  {
    if (function_exists('useNewUi') && useNewUi()) {
      // 1Gov page (lib/lib.onegov_profile.php): same form, fields and save action
      require_once _base_ . '/lib/lib.onegov_profile.php';

      return (new OneGovProfileForms($this))->password();
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.password.php';

    echo getContentHeader('Change Password',
    [
      ['label' => 'User Profile', 'url' => 'index.php?r=lms/profile/show'],
      ['label' => 'Change Password'],
    ]);

    $html = '<div class="up_user_info box">'
        . '<div class="box-body">'
      . '<div class="up_name mb-5">' . $this->resolveUsername(false, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) . '</div>';
    // user standard info -----------------------------------------------------------------
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/sjcl/sjcl.js?v=' . filemtime(_base_ . '/templates/modern/assets/vendor_components/sjcl/sjcl.js'), true, true, 'text/javascript', 'defer');
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/js/form-utils.js?v=' . filemtime(_base_ . '/templates/modern/assets/js/form-utils.js'), true, true, 'text/javascript', 'defer');
    $html .= Form::openForm('mod_pwd', $this->_url_man->getUrl($this->_varname_action . '=savepwd'), false, false, '', ' autocomplete="off" data-encrypt="true" data-password-ids="up_old_pwd,up_new_pwd,up_repeat_pwd" data-auth-selector="authentic_request_mod_pwd" ');

        $html .='<ul class="mt-3">';
          foreach (PasswordPolicies::describe() as $rule) {
              $html .= '<li>' . htmlspecialchars($rule) . '</li>';
          }
      $html .='</ul>';

      if (!$this->_user_profile->godMode()) {
      $html .= Form::getPassword(
        $this->_lang->def('_OLD_PWD'),
        'up_old_pwd',
        'up_old_pwd',
        '255'
      );
    }
    $html .= Form::getPassword(
      Lang::t('_NEW_PASSWORD', 'register'),
      'up_new_pwd',
      'up_new_pwd',
      '255'
    )
      . Form::getPassword(
        Lang::t('_RETYPE_PASSWORD', 'register'),
        'up_repeat_pwd',
        'up_repeat_pwd',
        '255'
      );

    $html .= Form::openButtonSpace()
      . Form::getButton('save', 'save', $this->_lang->def('_SAVE'));
    if (Tangerine365\lib\Get::sett('profile_modify') == 'allow') {
      $html .= Form::getButton('undo', 'undo', $this->_lang->def('_UNDO'));
    }
    $html .= Form::closeButtonSpace();

    $html .= Form::closeForm()
      . '</div>';

    return $html;
  }

  /**
   * check the user password filled in the mod pwd gui.
   *
   * @return mixed boolean true if all is ok , else a text that describe the error
   */
    public function checkUserPwd()
    {
        decryptPostPasswords(['up_old_pwd', 'up_new_pwd', 'up_repeat_pwd']);
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $this->loadUserData(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        if (!$this->_user_profile->godMode()) {
            if (!$acl_man->password_verify_update($_POST['up_old_pwd'], $this->user_info[ACL_INFO_PASS], \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
                return $this->_lang->def('_OLDPASSWRONG');
            }

            $policyResult = PasswordPolicies::check($_POST['up_new_pwd']);

            if (!$policyResult->valid()) {
                $messages = $policyResult->messages();
                return implode("<br/>", $messages);
            }

            //check password history
            $historyLength = (int)\Tangerine365\lib\Get::sett('user_pwd_history_length', 0);
            if ($historyLength > 0) {
                $newPlain = $_POST['up_new_pwd'];

                $pswd_query = '
                    SELECT passw
                    FROM ' . $GLOBALS['prefix_fw'] . '_password_history
                    WHERE idst_user = ' . (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . '
                    ORDER BY pwd_date DESC
                    LIMIT ' . $historyLength;

                $re_pwd = sql_query($pswd_query);

                $i = 0;
                while ($row = sql_fetch_assoc($re_pwd)) {
                    ++$i;
                    if (password_verify($newPlain, $row['passw'])) {
                        return str_replace(
                            '[diff_pwd]',
                            $historyLength,
                            Lang::t('_REG_PASS_MUST_DIFF', 'profile')
                        );
                    }
                }
            }
        }
        if ($_POST['up_new_pwd'] != $_POST['up_repeat_pwd']) {
            return Lang::t('_ERR_PASSWORD_NO_MATCH', 'register');
        }

        return true;
    }

  /**
   * return the password filled by the user in the mod gui.
   *
   * @return string the pwd filed by the user
   */
  public function getFilledPwd()
  {
    decryptPostPasswords(['up_new_pwd']);

    return Tangerine365\lib\Get::req('up_new_pwd', DOTY_MIXED, '');
  }

  public function modAvatarGui()
  {
    if (function_exists('useNewUi') && useNewUi()) {
      // 1Gov page (lib/lib.onegov_profile.php): same form, fields and save action
      require_once _base_ . '/lib/lib.onegov_profile.php';

      return (new OneGovProfileForms($this))->avatar((int) $this->max_dim_avatar);
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.preference.php';

    $this->loadUserData(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

    $user = $this->user_info;
    $name = trim(trim((string)$user[ACL_INFO_FIRSTNAME]) . ' ' . trim((string)$user[ACL_INFO_LASTNAME]));
    if ($name === '') {
      $name = $this->resolveUsername(false, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    }
    $initials = '';
    foreach (preg_split('/\s+/', $name) as $word) {
      $initials .= mb_strtoupper(mb_substr($word, 0, 1));
    }
    $initials = mb_substr($initials, 0, 2);
    $has = $user[ACL_INFO_AVATAR] != '';
    $e = static function ($v): string {
      return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    };
    $noFile = Lang::t('_PHOTO_NO_FILE', 'profile');
    $pic = $has
      ? '<span class="photo-circle" id="photo_circle">' . $this->getPASrc($user[ACL_INFO_AVATAR], $this->_lang->def('_AVATAR'), 'up_avatar_preview_img') . '</span>'
      : '<span class="photo-circle photo-circle--initials" id="photo_circle" aria-hidden="true">' . $e($initials) . '</span>';

    $html = '<div class="up_user_info photo-page">'
      . '<a class="photo-back" href="index.php?r=lms/profile/show"><i data-lucide="arrow-left" aria-hidden="true"></i> ' . $e(Lang::t('_PHOTO_BACK', 'profile')) . '</a>'
      . '<h1 class="photo-heading">' . $e(Lang::t('_PHOTO_TITLE', 'profile')) . '</h1>'
      . '<p class="photo-subtitle">' . $e(Lang::t('_PHOTO_SUBTITLE', 'profile')) . '</p>';

    $html .= Form::openForm('mod_avatar', $this->_url_man->getUrl($this->_varname_action . '=saveavatar'), 'photo-form', false, 'multipart/form-data');
    $html .= '<div class="photo-card"><h2 class="photo-name">' . $e($name) . '</h2><div class="photo-grid">'
      . '<div class="photo-current"><h3>' . $e(Lang::t('_PHOTO_CURRENT', 'profile')) . '</h3>' . $pic . '</div>'
      . '<div class="photo-upload"><h3>' . $e(Lang::t('_PHOTO_UPLOAD', 'profile')) . '</h3>'
      . '<label class="photo-file" for="up_avatar"><i data-lucide="upload" aria-hidden="true"></i>'
      . '<span class="photo-choose">' . $e(Lang::t('_PHOTO_CHOOSE', 'profile')) . '</span>'
      . '<span class="photo-filename" id="up_avatar_name">' . $e($noFile) . '</span>'
      . '<input type="file" name="up_avatar" id="up_avatar" accept=".jpeg,.jpg,.png,.gif"></label>'
      . '<p class="photo-formats">' . $e(Lang::t('_PHOTO_FORMATS', 'profile')) . '</p>'
      . '<p class="photo-info"><i data-lucide="info" aria-hidden="true"></i> <span>' . str_replace('[max_px]', (int)$this->max_dim_avatar, $this->_lang->def('_AVATAR_PHOTO_INSTRUCTION')) . '</span></p>'
      . '</div></div>'
      . '<hr><p class="photo-hint">' . $e(Lang::t('_PHOTO_HINT', 'profile')) . '</p>'
      . '<div class="photo-buttons"><div>'
      . '<button type="submit" name="save" id="save" value="1" class="photo-btn photo-btn--primary">' . $e($this->_lang->def('_SAVE')) . '</button>'
      . '<button type="submit" name="undo" id="undo" value="1" class="photo-btn photo-btn--outline">' . $e($this->_lang->def('_UNDO')) . '</button></div>';
    if ($has) {
      $html .= '<button type="submit" name="delete_current" id="delete_current" value="1" class="photo-btn photo-btn--danger"><i data-lucide="trash-2" aria-hidden="true"></i> ' . $e(Lang::t('_PHOTO_DELETE', 'profile')) . '</button>';
    }
    $html .= '</div></div>';

    // the name of the chosen file, and a preview of the picture in the circle
    $html .= '<script>
      document.getElementById("up_avatar").onchange = function (e) {
        var file = e.target.files[0];
        document.getElementById("up_avatar_name").textContent = file ? file.name : ' . json_encode($noFile) . ';
        if (!file) { return; }
        var reader = new FileReader();
        reader.onload = function (ev) {
          var circle = document.getElementById("photo_circle");
          circle.classList.remove("photo-circle--initials");
          circle.innerHTML = "<img alt=\"\">";
          circle.firstChild.src = ev.target.result;
        };
        reader.readAsDataURL(file);
      };
      </script>';

    $html .= Form::closeForm()
      . '</div>';
    return $html;
  }

  public function getFilledAvatar()
  {
    if (isset($_POST['delete_current'])) {
      return 'delete_current';
    }
    if (isset($_FILES['up_avatar'])) {
      return $_FILES['up_avatar'];
    }

    return 'nop';
  }

  public function getUIPolicyCode($field_name, $field_value, $dropdown)
  {
    if ($field_value === false) {
      return '<tr><th scope="row" colspan="2">' . $field_name . '</th>'
        . '<td>' . $dropdown . '</td></tr>';
    }

    return '<tr><th scope="row">' . $field_name . '</th>'
      . '<td>' . $field_value . '</td>'
      . '<td>' . $dropdown . '</td></tr>';
  }

  public function modUserPolicyGui()
  {
    if (function_exists('useNewUi') && useNewUi()) {
      // 1Gov page (lib/lib.onegov_profile.php): same form, fields and save action
      require_once _base_ . '/lib/lib.onegov_profile.php';

      return (new OneGovProfileForms($this))->policy();
    }

    require_once _base_ . '/lib/lib.form.php';

    $this->loadUserData($this->_id_user);
    $policy_arr = [
      PFL_POLICY_FREE => $this->_lang->def('_ALL'),
      //PFL_ _FRIENDS => $this->_lang->def('_PFL_POLICY_FRIENDS'),
      PFL_POLICY_TEACHER => $this->_lang->def('_PFL_POLICY_TEACHER'),
      //PFL_POLICY_TEACHER_AND_FRIENDS => $this->_lang->def('_PFL_POLICY_TEACHER_AND_FRIENDS'),
      PFL_POLICY_NOONE => $this->_lang->def('_PFL_POLICY_NOONE'),
    ];
    $reduced_policy_arr = [
      PFL_POLICY_FREE => $this->_lang->def('_ALL'),
      //PFL_POLICY_TEACHER_AND_FRIENDS => $this->_lang->def('_PFL_POLICY_TEACHER_AND_FRIENDS')
    ];

    $field_policy = $this->_up_data_man->getFieldAccessList($this->_id_user);

    $user_field = $this->loadUserField();
    $user_contacts = $this->loadUserContact();

    echo getContentHeader('Fields Visibility',
    [
      ['label' => 'User Profile', 'url' => 'index.php?r=lms/profile/show'],
      ['label' => 'Fields Visibility'],
    ]);

    $html = '<div class="up_user_info box p-10">
    <div class="box-body">
    ';
    // user standard info -----------------------------------------------------------------
    $html .= Form::openForm('mod_policy', $this->_url_man->getUrl($this->_varname_action . '=save_policy'));

    $html .= '<table class="mod_policy_table w-p100" summary="' . $this->_lang->def('_USERPROFILE_SUMMARY') . '">'
      . '<caption class="up_name">' . $this->resolveUsername(false, $this->_id_user) . '</caption>';

    $html .= '<thead><tr>'
      . '<th scope="col">' . $this->_lang->def('_FIELD_NAME') . '</th>'
      . '<th scope="col">' . $this->_lang->def('_FIELD_VALUE') . '</th>'
      . '<th scope="col">' . $this->_lang->def('_POLICY_ASSIGNED') . '</th>'
      . '</tr></thead>';

    $html .= '<tbody>';

    // user extra field ------------------------------------------------------------------

    if (!empty($user_field)) {
      foreach ($user_field as $id => $value) {
        $html .= $this->getUIPolicyCode(
          $value['name'],
          $value['value'],
          Form::getInputDropdown(
            'dropdown_wh',
            'policy_selected_' . $id,
            'policy_selected[' . $id . ']',
            $policy_arr,
            (isset($field_policy[$id]) ? $field_policy[$id] : PFL_POLICY_NOONE),
            ''
          )
        );
      }
    }

    $html .= '<tr><th scope="col" colspan="3" id="up_type2">' . $this->_lang->def('_CONTACTS') . '</th></tr>';

    // end extra field -------------------------------------------------------------------

    $html .= $this->getUIPolicyCode(
      $this->_lang->def('_EMAIL'),
      $this->user_info[ACL_INFO_EMAIL],
      Form::getInputDropdown(
        'dropdown_wh',
        'policy_selected_email',
        'policy_selected[email]',
        $policy_arr,
        (isset($field_policy['email']) ? $field_policy['email'] : PFL_POLICY_NOONE),
        ''
      )
    );
    if (!empty($user_contacts)) {
      foreach ($user_field as $id => $value) {
        $html .= $this->getUIPolicyCode(
          $value['name'],
          $value['value'],
          Form::getInputDropdown(
            'dropdown_wh',
            'policy_selected_' . $id,
            'policy_selected[' . $id . ']',
            $policy_arr,
            (isset($field_policy[$id]) ? $field_policy[$id] : PFL_POLICY_NOONE),
            ''
          )
        );
      }
    }

    // end print contacts ----------------------------------------------------------------

    $html .= '<tr><th scope="col" colspan="3" id="up_type2">' . $this->_lang->def('_OTHER_POLICY') . '</th></tr>';

    $html .= $this->getUIPolicyCode(
      $this->_lang->def('_PRIVATE_MESSAGE_FROM'),
      false,
      Form::getInputDropdown(
        'dropdown_wh',
        'policy_selected_message_recipients',
        'policy_selected[message_recipients]',
        $reduced_policy_arr,
        (isset($field_policy['message_recipients']) ? $field_policy['message_recipients'] : /*PFL_POLICY_TEACHER_AND_FRIENDS*/ PFL_POLICY_FREE),
        ''
      )
    );
    $html .= $this->getUIPolicyCode(
      $this->_lang->def('_SHOWME_ONLINE'),
      false,
      Form::getInputDropdown(
        'dropdown_wh',
        'policy_selected_online_satus',
        'policy_selected[online_satus]',
        $reduced_policy_arr,
        (isset($field_policy['online_satus']) ? $field_policy['online_satus'] : /*PFL_POLICY_TEACHER_AND_FRIENDS*/ PFL_POLICY_FREE),
        ''
      )
    );

    $html .= '</tbody></table>';

    $html .= Form::openButtonSpace()
      . Form::getButton('save', 'save', $this->_lang->def('_SAVE'))
      . Form::getButton('undo', 'undo', $this->_lang->def('_UNDO'))
      . Form::closeButtonSpace();

    $html .= Form::closeForm()
      
      . '</div>';

    return $html;
  }

  public function getFilledPolicy()
  {
    $arr_data = $_POST['policy_selected'];
    //id_field => policy_selected
    return $arr_data;
  }

  //---------------------------------------------------------------------------//
  //- community info ----------------------------------------------------------//
  //---------------------------------------------------------------------------//

  /**
   * user info abput the community (stats, friend list, ...).
   */
  public function getCommunityInfo()
  {
    $friend_list = $this->_up_data_man->getUserFriend($this->_user_profile->getIdUser());
    $last_view = $this->_up_data_man->getUserProfileViewList($this->_user_profile->getIdUser(), 15);
    $user_stat = $this->_up_data_man->getUserStats($this->_user_profile->getIdUser());

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $html = '<div class="h-p100">';
    $html .= '<div class="box-header fw-semibold">Community</div>';

    // some usefull statistic ---------------------------------------
    $html .= '
    <div class="box-body">
        <div class="row mb-2">
            <div class="col-5 text-muted">'.$this->_lang->def('_FORUM_MESSAGE').'</div>
            <div class="col-7">'.$user_stat['forum_post'].'</div>
        </div>

        <div class="row mb-2">
            <div class="col-5 text-muted">'.$this->_lang->def('_LOADED_FILE').'</div>
            <div class="col-7">'.$user_stat['loaded_file'].'</div>
        </div>

        <div class="row mb-3">
            <div class="col-5 text-muted">'.$this->_lang->def('_REGISTER_DATE').'</div>
            <div class="col-7">'.Format::date($this->user_info[ACL_INFO_REGISTER_DATE], 'date').'</div>
        </div>
    </div>
    ';

        $html .= '<div class="box-body">';
    if (!empty($friend_list) && is_array($friend_list)) {
    
        $html .= '<div class="mb-3">';
        $html .= '<div class="fw-semibold mb-2">'
            . str_replace('[firstname]', $this->resolveUsername(true), $this->_lang->def('_FRIENDS_OF'))
            . '</div>';

        $html .= '<ul class="list-unstyled">';

        $i = 0;
        foreach ($friend_list as $id => $info) {

            if ($i >= 7) break;

            $friend_username = $acl_man->getConvertedUserName($info);

            $avatar = ($info[ACL_INFO_AVATAR] != '')
                ? $this->getPASrc(
                    $info[ACL_INFO_AVATAR],
                    $this->_lang->def('_AVATAR'),
                    'image_limit_small'
                )
                : '<img class="image_limit_small" src="' . getPathImage() . 'standard/default-avatar.png" alt="' . $this->_lang->def('_NOAVATAR') . '" />';

            $html .= '
                <li class="mb-1">
                    <a href="' . $this->_url_man->getUrl($this->_varname_action . '=goprofile&id_user=' . $id) . '"
                        title="' . str_replace('[firstname]', $friend_username, $this->_lang->def('_GO_TO_PROFILE')) . '"
                        class="d-flex align-items-center gap-2">
                        '.$avatar.'
                        '.$friend_username.'
                    </a>
                </li>';

            ++$i;
        }

        $html .= '</ul>';
        $html .= '</div>';

        reset($friend_list);
    }
    // else $html .= '<i>' . $this->_lang->def('_NO_FRIENDS') . '</i>';

    // some specific action ---------------------------------------
    if (!empty($friend_list) && is_array($friend_list)) {
      $html .= '
        <div class="mb-3">
            <a class="forma-button forma-button-v1 btn-sm me-2"
                href="' . $this->_url_man->getUrl($this->_varname_action . '=goblog') . '"
                title="' . $this->_lang->def('_GOTO_BLOG_TITLE') . '">'
                . str_replace('[firstname]', $this->resolveUsername(true), $this->_lang->def('_GOTO_BLOG')) . '
            </a>
        
            <a class="forma-button forma-button-v1 btn-sm"
                href="' . $this->_url_man->getUrl($this->_varname_action . '=goblog') . '"
                title="' . $this->_lang->def('_OTHER_FRIENDS_TITLE') . '">'
                . str_replace('[firstname]', $this->resolveUsername(true), $this->_lang->def('_OTHER_FRIENDS')) . '
                (' . count($friend_list) . ')
            </a>
        </div>';
    }
    
    $html .= '</div>';

    // last profile view -----------------------------------------
    $html .= '<div class="box-body mt-2 d-flex align-items-center">';
    $html .= '<div class="text-muted me-5">'.$this->_lang->def('_LAST_PROFILE_VIEW').'</div>';

    if (!empty($last_view)) {
      $first = true;
      foreach ($last_view as $id => $info) {
        if (!$first) {
          $html .= ', ';
        } else {
          $first = false;
        }
        // a name, not a link: the page it led to was empty
        $html .= '<span ' . ($info['days_ago'] <= 15 ? ' class="last_visit"' : '')
          . ' title="' . ($info['days_ago'] <= 15 ? str_replace('[days]', '15', $this->_lang->def('_NEW_VISIT')) : '') . '"><i>'
          . $info['username']
          . '</i></span>';
      }
    } else {
      $html .= '<i class="text-muted">' . $this->_lang->def('_NO_PROFILE_VIEW') . '</i>';
    }
    $html .= '</div>';
    
    $html .= '</div>';

    return $html;
  }

  /**
   * the complete list of file of the user (audio, video, images, other).
   */
  public function getFileInfo()
  {
    return;
    /*
        require_once($GLOBALS['where_framework'].'/lib/lib.myfiles.php');

        $user_file = new MyFilesPolicy(	$this->_user_profile->getIdUser(),
                                        $this->getViewer(),
                                        $this->_up_data_man->isFriend($this->_user_profile->getIdUser(), $this->getViewer()),
                                        $this->_up_data_man->isTeacher($this->getViewer())
                                    );

        $re_images 	= $user_file->getFileList('image', false, UP_FILE_LIMIT);
        $num_images = $user_file->getFileCount('image');

        $re_video 	= $user_file->getFileList('video', false, UP_FILE_LIMIT);
        $num_video 	= $user_file->getFileCount('video');

        $re_audio 	= $user_file->getFileList('audio', false, UP_FILE_LIMIT);
        $num_audio 	= $user_file->getFileCount('audio');

        $re_other 	= $user_file->getFileList('other', false, UP_FILE_LIMIT);
        $num_other 	= $user_file->getFileCount('other');

        $html = '<h2 class="up_type1">'.$this->_lang->def('_SHARED_FILE').'</h2>';
        // file of area image -----------------------------------------------------
        $html .= '<div class="up_box_files">'
                .'<h3 id="up_image">'.$this->_lang->def('_IMAGES').'</h3>';

        if($re_images && $num_images > 0) {

            $html .= '<ul>';
            while($image = $user_file->fetch_row($re_images)) {

                $html .= '<li>'
                        .'<a href="'.$this->_url_man->getUrl($this->_varname_action.'=view_photo').'">'
                        .'<img class="image_limit" src="'.$user_file->getFileAddress($image[MYFILE_FILE_NAME]).'" '
                            .'title="'.strip_tags($image[MYFILE_DESCRIPTION]).'" alt="'.strip_tags($image[MYFILE_TITLE]).'" />'
                        .'</a>'
                        .'</li>';
            }
            $html .= '</ul>';
            if($num_images > UP_FILE_LIMIT) {

                $html .= '<a id="up_otherimg" href="'.$this->_url_man->getUrl($this->_varname_action.'=showallfile&area=image').'">'
                        .$this->_lang->def('_OTHER_IMAGES').'</a>';
            }
        } else {

            $html .= '<p>'.$this->_lang->def('_NO_IMAGE_FOUND').'</p>';
        }
        $html .= '</div>';
        // end --------------------------------------------------------------------

        // file of area video -----------------------------------------------------
        $html .= '<div class="up_box_files">'
                .'<h3 id="up_video">'.$this->_lang->def('_USER_VIDEO').'</h3>';

        if($re_video && $num_video > 0) {

            $html .= '<ul>';
            while($video = $user_file->fetch_row($re_video)) {

                $html .= '<li>'
                        .$video[MYFILE_TITLE]
                        .'</li>';
            }
            $html .= '</ul>';
            if($num_images > UP_FILE_LIMIT) {

                $html .= '<a id="up_othervideo" href="'.$this->_url_man->getUrl($this->_varname_action.'=showallfile&area=video').'">'
                        .$this->_lang->def('_OTHER_VIDEO').'</a>';
            }
        } else {

            $html .= '<p>'.$this->_lang->def('_NO_VIDEO_FOUND').'</p>';
        }
        $html .= '</div>';
        // end --------------------------------------------------------------------

        // file of area audio -----------------------------------------------------
        $html .= '<div class="up_box_files_left">'
                .'<h3 id="up_audio">'.$this->_lang->def('_USER_AUDIO').'</h3>';
        if($re_audio && $num_audio > 0) {

            $html .= '<ul>';
            while($audio = $user_file->fetch_row($re_audio)) {

                $html .= '<li>'
                        .$audio[MYFILE_TITLE]
                        .'</li>';
            }
            $html .= '</ul>';
            if($num_audio > UP_FILE_LIMIT) {

                $html .= '<a id="up_otheraudio" href="'.$this->_url_man->getUrl($this->_varname_action.'=showallfile&area=audio').'">'
                        .$this->_lang->def('_OTHER_AUDIO').'</a>';
            }
        } else {

            $html .= '<p>'.$this->_lang->def('_NO_AUDIO_FOUND').'</p>';
        }
        $html .= '</div>';
        // end --------------------------------------------------------------------

        // file of area other -----------------------------------------------------
        $html .= '<div class="up_box_files_right">'
                .'<h3 id="up_file">'.$this->_lang->def('_USER_OTHER').'</h3>';
        if($re_other && $num_other > 0) {

            $html .= '<ul>';
            while($other = $user_file->fetch_row($re_other)) {

                $html .= '<li>'
                        .$other[MYFILE_TITLE]
                        .'</li>';
            }
            $html .= '</ul>';
            if($num_other > UP_FILE_LIMIT) {

                $html .= '<a id="up_otherfile" href="'.$this->_url_man->getUrl($this->_varname_action.'=showallfile&area=other').'">'
                        .$this->_lang->def('_OTHER_OTHER').'</a>';
            }
        } else {

            $html .= '<p>'.$this->_lang->def('_NO_OTHER_FOUND').'</p>';
        }
        $html .= '</div>'
                .'<div class="nofloat"></div>';
        // end --------------------------------------------------------------------

        return $html;
        */
  }

  //--------------------------------------------------------------------------------------//
  //- user statistics --------------------------------------------------------------------//
  //--------------------------------------------------------------------------------------//

  public function getUserTeacherProfile($link_to = false)
  {
    $id_user = $this->_user_profile->getIdUser();
    $html = '';

    $teacher_course = $this->_up_data_man->getCourseAsTeacher($id_user);
    $mentor_course = $this->_up_data_man->getCourseAsMentor($id_user);
    $tutor_course = $this->_up_data_man->getCourseAsTutor($id_user);

    $curriculum = $this->_up_data_man->getTeacherCurriculum($id_user);
    $publications = $this->_up_data_man->getTeacherPublications($id_user);

    if ((count($teacher_course) + count($mentor_course) + count($tutor_course)) == 0) {
      return $html;
    }

    $html .= '<h2 class="up_type1">' . $this->_lang->def('_TEACHER_PROFILE') . '</h2>';

    // teacher course list
    if (!empty($teacher_course)) {
      $html .= '<div class="up_teacher_course">'
        . '<h3>' . $this->_lang->def('_COURSE_AS_TEACHER') . '</h3>'
        . '<ul>';
      foreach ($teacher_course as $id => $data) {
        if ($this->userCourseSubscrived($id)) {
          $html .= '<li><a href="' . Tangerine365\lib\Get::rel_path('lms') . '/index.php?modname=course&amp;op=aula&amp;idCourse=' . $id . '">[' . $data['code'] . '] ' . $data['name'] . '</a></li>';
        } else {
          $html .= '<li>[' . $data['code'] . '] ' . $data['name'] . '</li>';
        }
      }
      $html .= '</ul>'
        . '</div>';
    }
    // tutor course list
    if (!empty($tutor_list)) {
      $html .= '<div class="up_tutor_course">'
        . '<h3>' . $this->_lang->def('_COURSE_AS_TUTOR') . '</h3>'
        . '<ul>';
      foreach ($tutor_list as $id => $data) {
        $html .= '<li>[' . $data['code'] . '] ' . $data['name'] . '</li>';
      }
      $html .= '</ul>'
        . '</div>';
    }
    // menor course list
    if (!empty($mentor_list)) {
      $html .= '<div class="up_mentor_course">'
        . '<h3>' . $this->_lang->def('_COURSE_AS_MENTOR') . '</h3>'
        . '<ul>';
      foreach ($mentor_list as $id => $data) {
        $html .= '<li>[' . $data['code'] . '] ' . $data['name'] . '</li>';
      }
      $html .= '</ul>'
        . '</div>';
    }
    $html .= '<div class="nofloat"></div>';
    if ($curriculum != '') {
      $html .= '<div class="up_teacher_curriculum">'
        . '<h3>' . $this->_lang->def('_TEACHER_CURRICULUM') . '</h3>'
        . '<div class="up_teacher_curriculum_text">' . $curriculum . '</div>'
        . '</div>';
    }
    if ($publications != '') {
      $html .= '<div class="up_teacher_publications">'
        . '<h3>' . $this->_lang->def('_TEACHER_PUBLICATIONS') . '</h3>'
        . '<div class="up_teacher_publications_text">' . $publications . '</div>'
        . '</div>';
    }
    if ($this->_user_profile->editMode()) {
      $html .= '<ul class="up_profile_action">';
      if ($curriculum != '') {
        $html .= '<li id="tp_del_curriculum">'
          . '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=del_teach_curric') . '"
							 title="' . $this->_lang->def('_DEL') . '">'
          . $this->_lang->def('_DEL') . ': ' . $this->_lang->def('_TEACHER_CURRICULUM') . '</a>'
          . '</li>';
      }
      $html .= '<li id="tp_mod_curriculum">'
        . '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=mod_teach_curric') . '"
							 title="' . $this->_lang->def('_MOD') . '">'
        . $this->_lang->def('_MOD') . ': ' . $this->_lang->def('_TEACHER_CURRICULUM') . '</a>'
        . '</li>'
        . '<li id="tp_mod_publications">'
        . '<a href="' . $this->_url_man->getUrl($this->_varname_action . '=mod_teach_publ') . '"
							 title="' . $this->_lang->def('_MOD') . '">'
        . $this->_lang->def('_MOD') . ': ' . $this->_lang->def('_TEACHER_PUBLICATIONS') . '</a>'
        . '</li>'
        . '</ul>';
    }

    return $html;
  }

  public function userCourseSubscrived($id_course)
  {
    $query = 'SELECT COUNT(*)' .
      ' FROM %lms_courseuser' .
      " WHERE idCourse = '" . $id_course . "'" .
      " AND idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";

    $result = sql_fetch_row(sql_query($query));

    return $result[0];
  }

  public function delTeacherCurriculumGui()
  {
    if (isset($_GET['confirm'])) {
      $query = 'UPDATE %lms_teacher_profile' .
        " SET curriculum = ''" .
        " WHERE id_user = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";

      $result = sql_query($query);

      Util::jump_to($this->_url_man->getUrl()); //'index.php?modname=profile&op=profile');
    } else {
      require_once _base_ . '/lib/lib.template.php';

      $html = '<div class="std_block">';

      $html .= getDeleteUi(
        $this->_lang->def('_AREYOUSURE'),
        $this->_lang->def('_NAME'),
        true,
        $this->_url_man->getUrl('ap=del_teach_curric&confirm=1'), //'index.php?modname=profile&op=profile&ap=del_teach_curric&confirm=1',
        $this->_url_man->getUrl() //'index.php?modname=profile&op=profile'
      );
      $html .= '</div>';

      return $html;
    }
  }

  public function modTeacherCurriculumGui()
  {
    require_once _base_ . '/lib/lib.form.php';

    $html = '<div class="up_user_info">'
      . '<div class="up_name">' . $this->resolveUsername(false) . '</div>';

    // user standard info -----------------------------------------------------------------
    $html .= Form::openForm('mod_curriculum', $this->_url_man->getUrl($this->_varname_action . '=save_teach_curric'));

    $html .= Form::getTextarea(
      $this->_lang->def('_TEACHER_CURRICULUM'),
      'tp_curriculum',
      'tp_curriculum',
      Tangerine365\lib\Get::req('tp_curriculum', DOTY_MIXED, $this->_up_data_man->getTeacherCurriculum($this->_user_profile->getIdUser()))
    );

    $html .= Form::openButtonSpace()
      . Form::getButton('save', 'save', $this->_lang->def('_SAVE'))
      . Form::getButton('undo', 'undo', $this->_lang->def('_UNDO'))
      . Form::closeButtonSpace();

    $html .= Form::closeForm()
      . '</div>';

    return $html;
  }

  public function getFilledCurriculum()
  {
    return isset($_POST['tp_curriculum']) ? $_POST['tp_curriculum'] : false;
  }

  public function modTeacherPublicationsGui()
  {
    require_once _base_ . '/lib/lib.form.php';

    $html = '<div class="up_user_info">'
      . '<div class="up_name">' . $this->resolveUsername(false, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) . '</div>';

    // user standard info -----------------------------------------------------------------
    $html .= Form::openForm('mod_publications', $this->_url_man->getUrl($this->_varname_action . '=save_teach_publ'));

    $html .= Form::getTextarea(
      $this->_lang->def('_TEACHER_PUBLICATIONS'),
      'tp_publications',
      'tp_publications',
      Tangerine365\lib\Get::req('tp_publications', DOTY_MIXED, $this->_up_data_man->getTeacherPublications($this->_user_profile->getIdUser()))
    );

    $html .= Form::openButtonSpace()
      . Form::getButton('save', 'save', $this->_lang->def('_SAVE'))
      . Form::getButton('undo', 'undo', $this->_lang->def('_UNDO'))
      . Form::closeButtonSpace();

    $html .= Form::closeForm()
      . '</div>';

    return $html;
  }

  public function getFilledPublications()
  {
    return isset($_POST['tp_publications']) ? $_POST['tp_publications'] : false;
  }

  // stats -----------------------------------------------------------------------

  public function getUserCourseStatUi($stats_data)
  {
    $lang_test = Tangerine365Language::createInstance('test', 'lms');

    $tb = new Table(0, $this->_lang->def('_USERCOURSE_CAPTION'), $this->_lang->def('_USERCOURSE_STATS_SUMMARY'));
    $tb->addHead([
      $this->_lang->def('_CODE'),
      $this->_lang->def('_COURSE_NAME'),
      $this->_lang->def('_STATUS'),
      $this->_lang->def('_USERCOURSE_STATUS'),
      $this->_lang->def('_USER_STATUS_SUBS'),
      $this->_lang->def('_DATE_FIRST_ACCESS'),
      $this->_lang->def('_COMPLETED'),
      $this->_lang->def('_DATE_LAST_ACCESS'),
      $this->_lang->def('_ACCESS_COUNT'),
      $this->_lang->def('_ACCESS_TIME'),
      $this->_lang->def('_SCORE_INIT'),
      $this->_lang->def('_SCORE_FINAL'),
      str_replace(':', '', $lang_test->def('_TEST_TOTAL_SCORE')),
    ]);


    foreach ($stats_data as $id_c => $info) {

      $tb->addBody([
        $info['course_code'],
        $info['course_name'],
        $info['course_status'],
        $info['user_status'],
        Format::date($info['date_inscr']),
        Format::date($info['date_first_access']),
        Format::date($info['date_complete']),
        Format::date($info['access_last']),
        (isset($info['access_count']) ? $info['access_count'] : ''),
        (!empty($info['access_time']) ?
          substr('0' . ((int)($info['access_time'] / 3600)), -2) . 'h '
          . substr('0' . ((int)(($info['access_time'] % 3600) / 60)), -2) . 'm '
          . substr('0' . ((int)($info['access_time'] % 60)), -2) . 's ' : ''),
        (isset($info['score_init']) ? $info['score_init'] : ''),
        (isset($info['score_final']) ? $info['score_final'] : ''),
        $info['point_do'],
      ]);
    }

    return $tb->getTable();
  }

  //competences ----------------------------------------------------------------

  public function getUserCompetences(&$comp_data)
  {
    $tb = new Table(0, Lang::t('_USERCOMPETENCES_CAPTION', 'profile'), Lang::t('_USERCOMPETENCES_SUMMARY', 'profile'));

    $tb->addHead([
      Lang::t('_NAME', 'competences'),
      Lang::t('_CATEGORY', 'competences'),
      Lang::t('_TYPOLOGY', 'standard'),
      Lang::t('_TYPE', 'standard'),
      Lang::t('_SCORE', 'competences'),
      Lang::t('_MANDATORY', 'competences'),
      Lang::t('_GAP', 'fncroles'),
    ], ['', '', 'img-cell', 'img-cell', 'img-cell', 'img-cell', 'img-cell']);

    $icon_flag_ok = '<span class="ico-only subs_actv"><i data-lucide="circle-check" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_MEET', 'competences') . '</span></span>';
    $icon_flag_no = '<span class="ico-only subs_noac"><i data-lucide="circle-x" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_NOT_SATISFIED', 'competences') . '</span></span>';
    $icon_active = '<span class="ico-only subs_actv"><i data-lucide="circle-check" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_MANDATORY', 'competences') . '</span></span>';
    $icon_warn = '<span class="ico-only fd_notice"><i data-lucide="triangle-alert" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_NOT_SATISFIED', 'competences') . '</span></span>';

    $cmodel = new CompetencesAdm();
    $_types = $cmodel->getCompetenceTypes();
    $_typologies = $cmodel->getCompetenceTypologies();
    $_categories = $cmodel->getCategoriesLangs();
    $lang_code = Lang::get();

    if (count($comp_data) > 0) {
      foreach ($comp_data as $id_competence => $value) {
        $_category_name = '';
        if ($value->id_category <= 0) {
          $_category_name .= '<i>(' . Lang::t('_NO_CATEGORY', 'competences') . ')</i>';
        } else {
          if (isset($_categories[$value->id_category][$lang_code]['name'])) {
            $_category_name .= $_categories[$value->id_category][$lang_code]['name'];
          }
        }
        $_score = '';
        switch ($value->type) {
          case 'flag':
            $_score = ($value->score > 0 ? $icon_flag_ok : $icon_flag_no);
            break;
          case 'score':
            $_score = (int)$value->score;
            break;
        }

        $_gap = '';
        if ($value->required !== false) {
          if ($value->type == 'score') {
            if ($value->gap < 0) {
              $_gap .= '<b class="red">' . (int)$value->gap . '</b>&nbsp;' . $icon_warn;
            } else {
              $_gap .= '<b class="green">' . (int)$value->gap . '</b>&nbsp;' . $icon_flag_ok;
            }
          } else {
            if ($value->score > 0) {
              $_gap = $icon_flag_ok;
            } else {
              $_gap = $icon_warn;
            }
          }
        } else {
          $_gap .= '-';
        }

        $tb->addBody([
          $value->name,
          $_category_name,
          $_typologies[$value->typology],
          $_types[$value->type],
          $_score,
          $value->required ? $icon_active : '',
          $_gap,
        ]);
      }
    } else {
      $line = [
        ['colspan' => 7, 'value' => Lang::t('_NO_CONTENT', 'competences')],
      ];
      $tb->addBody($line);
    }

    return $tb->getTable();
  }

  public function getUserFunctionalRoles(&$fncroles_data)
  {
    $tb = new Table(0, Lang::t('_FUNCTIONAL_ROLE', 'profile'), Lang::t('_FUNCTIONAL_ROLE', 'profile'));

    $tb->addHead([
      Lang::t('_NAME', 'fncroles'),
      Lang::t('_SCORE', 'fncroles'),
      '<img src="' . Tangerine365\lib\Get::tmpl_path('base') . 'images/blank.png" />',
    ], ['', 'img-cell', 'img-cell']);

    $icon_flag_ok = '<span class="ico-only subs_actv"><i data-lucide="circle-check" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_MEET', 'fncroles') . '</span></span>';
    $icon_flag_no = '<span class="ico-only fd_notice"><i data-lucide="triangle-alert" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_NOT_SATISFIED', 'fncroles') . '</span></span>';

    if (count($fncroles_data) > 0) {
      foreach ($fncroles_data as $id_fncrole => $value) {
        $obt = (int)$value->competences_obtained;
        $req = (int)$value->competences_required;

        $line = [];
        $line[] = $value->name;
        $line[] = '<b' . ($obt < $req ? ' class="red"' : '') . '>' . $obt . ' / ' . $req . '</b>';
        $line[] = ($obt < $req ? $icon_flag_no : $icon_flag_ok);

        $tb->addBody($line);
      }
    } else {
      $line = [
        ['colspan' => 3, 'value' => Lang::t('_NO_CONTENT', 'fncroles')],
      ];
      $tb->addBody($line);
    }

    return $tb->getTable();
  }

  public function getUserGroupsList(&$groups_data)
  {
    $output = '';
    $array_content_1 = [];
    $array_content_2 = [];

    if (is_array($groups_data)) {
      if (isset($groups_data['folders']) && !empty($groups_data['folders'])) {
        foreach ($groups_data['folders'] as $idst => $label) {
          $array_content_1[] = ['folders' => $label];
        }

        $array_style = [
          'folders' => '',
        ];

        $array_header = [
          'folders' => Lang::t('_DIRECTORY_MEMBERTYPETREE', 'admin_directory'),
        ];

        asort($array_content_1);

        $output .= Util::widget('table', [
          'id' => 'folders_table',
          'styles' => $array_style,
          'header' => $array_header,
          'data' => $array_content_1,
          //'summary'	=> Lang::t('_LEVELS', 'subscribe'),
          'caption' => false, //Lang::t('_LEVELS', 'subscribe')
        ], true);
      }

      if (isset($groups_data['groups']) && !empty($groups_data['groups'])) {
        if ($output != '') {
          $output .= '<br /><br />';
        }
        foreach ($groups_data['groups'] as $idst => $label) {
          $array_content_2[] = ['groups' => $label];
        }

        $array_style = [
          'groups' => '',
        ];

        $array_header = [
          'groups' => Lang::t('_GROUPS', 'standard'),
        ];

        asort($array_content_2);

        $output .= Util::widget('table', [
          'id' => 'groups_table',
          'styles' => $array_style,
          'header' => $array_header,
          'data' => $array_content_2,
          //'summary'	=> Lang::t('_LEVELS', 'subscribe'),
          'caption' => false, //Lang::t('_LEVELS', 'subscribe')
        ], true);
      }
    }

    if ($output == '') {
      $output .= '<p>' . Lang::t('_NO_CONTENT', 'standard') . '</p>';
    }

    return $output;
  }
}

// ========================================================================================================== //
// ========================================================================================================== //
// ========================================================================================================== //

/**
 * @category library
 *
 * @author Fabio Pirovano
 *
 * @since 3.1.0
 *
 * This class will manage the display of the data readed by the
 */
class UserProfileData
{
  public $_db_conn = null;

  public $acl;

  public $acl_man;

  /**
   * @var UserProfile a refer to the main class that must have istanciate this one
   */
  public $_user_profile;

  /* Now a series of cache variables, is usefull if you want to display a lot of profile
     * , you can load the data before in this class and than call normaly the standard profile class
     **/

  /**
   * @var array contains the users main data such as firstname, lastname and so from the table core_user
   **/
  public $_user_data;

  /**
   * @var array contains the access rule setted by the user for its data,
   *            these data is stored in the preferences of the user
   **/
  public $_field_access_list;

  public $_user_quota;

  /**
   * contains the complete list of friends of a user.
   */
  public $_user_friend_list;

  /**
   * @var array contains the user pubblications, curiculum, course data and if the user is a theacer or not
   **/
  public $_teacher_data;

  public $_user_file_list;

  /**
   * @return string the table containing the list of view of the user
   * */
  public function _getTableProfileView()
  {
    return $GLOBALS['prefix_fw'] . '_user_profileview';
  }

  /**
   * class constructor.
   */
  public function __construct($db_conn = null)
  {
    require_once _base_ . '/lib/lib.preference.php';
    require_once _adm_ . '/lib/lib.myfriends.php';
    require_once _lms_ . '/lib/lib.course.php';

    $this->_db_conn = $db_conn;

    $this->acl = \Tangerine365\lib\Tangerine365::getAcl();
    $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
  }

  public function _query($query)
  {
    if ($this->_db_conn === null) {
      $re = sql_query($query);
    } else {
      $re = sql_query($query, $this->_db_conn);
    }

    return $re;
  }

  /**
   * set the refrence to the user_profile class, is needed.
   */
  public function setUserProfile(&$user_profile)
  {
    $this->_user_profile = &$user_profile;
  }

  /**
   * retrive the id of the usre that has request the profile, is needed for access control.
   */
  public function getViewer()
  {
    return $this->_user_profile->getViewer();
  }

  /**
   * this function return the path to the folder in which the avatat are stored.
   *
   * @return string the path to the avatar
   */
  public function getPAPath()
  {
    return '/appCore/' . Tangerine365\lib\Get::sett('pathphoto');
  }

  public function setCacheForUsers($arr_user)
  {
    if (!is_array($arr_user)) {
      return false;
    }

    // caching users data
    $this->_user_data = $this->acl_man->getUsers($arr_user);

    // caching user access list
    $this->_field_access_list = $this->acl_man->getSettingValueOfUsers('user_rules.field_policy', $arr_user);

    $this->_user_quota['used'] = $this->acl_man->getSettingValueOfUsers('user_rules.user_quota_used', $arr_user);
    $this->_user_quota['limit'] = $this->acl_man->getSettingValueOfUsers('user_rules.user_quota', $arr_user);

    // caching user friends
    require_once _adm_ . '/lib/lib.myfriends.php';
    $my_friend = new MyFriends(0);
    $this->_user_friend_list = $my_friend->getAllFriendsSubdividedForUsers($arr_user);

    // caching teachers data
    $t_query = '
		SELECT id_user, curriculum, publications
		FROM ' . $GLOBALS['prefix_lms'] . "_teacher_profile
		WHERE id_user IN ( '" . implode(', ', $arr_user) . "' )";
    $re_teacher_data = $this->_query($t_query);
    while (list($user, $curr, $pubb) = sql_fetch_row($re_teacher_data)) {
      $this->_teacher_data[$user]['curriculum'] = $user;
      $this->_teacher_data[$user]['pubblications'] = $pubb;
    }

    $teachers = Man_CourseUser::getUserWithLevelFilter(['4', '5', '6', '7'], $arr_user);
    foreach ($teachers as $id) {
      $this->_teacher_data[$id]['is_teacher'] = true;
    }
  }

  /**
   * check if the user can view.
   */
  public function getVisibilityResponse($rule, $id_user, $viewer, $is_teacher, $is_friend)
  {
    if ($id_user == $viewer) {
      return true;
    }
    switch ($rule) {
      case PFL_POLICY_FREE:
        return true;
        break;
      case PFL_POLICY_TEACHER:
        if ($is_teacher) {
          return true;
        }
        break;
        //case PFL_POLICY_FRIENDS : if($is_friend) 		return true; break;
        //case PFL_POLICY_TEACHER_AND_FRIENDS : if($is_teacher || $is_friend) return true; break;
      case PFL_POLICY_NOONE:
        if ($id_user == $viewer) {
          return true;
        }
        break;
    }

    return false;
  }

  /**
   * return the user data without the control of the access list.
   */
  public function getUserDataNoRestriction($id_user)
  {
    if (isset($this->_user_data[$id_user])) {
      $user_data = $this->_user_data[$id_user];
    } else {
      $user_data = $this->acl_man->getUser($id_user, false);
      $this->_user_data[$id_user] = $user_data;
    }

    return $user_data;
  }

  /**
   * retrive the user data also check if a field is visibile to the user.
   */
  public function getUserData($id_user, $refresh = false)
  {
    $viewer = $this->getViewer();

    // retrive the user data from cache if there is
    if (isset($this->_user_data[$id_user]) && !$refresh) {
      $user_data = $this->_user_data[$id_user];
    } else {
      $user_data = $this->acl_man->getUser($id_user, false);
      $this->_user_data[$id_user] = $user_data;
    }

    // load other data
    $fal = $this->getFieldAccessList($id_user);
    $is_teacher = $this->isTeacher($viewer);
    $is_friend = $this->isFriend($id_user, $viewer);

    // check visibile data to the viewer
    $visible = false;
    if (isset($fal['firstname'])) {
      $visible = $this->getVisibilityResponse($fal['firstname'], $id_user, $viewer, $is_teacher, $is_friend);
      if (!$visible) {
        $user_data[ACL_INFO_FIRSTNAME] = false;
      }
    }
    if (isset($fal['lastname'])) {
      $visible = $this->getVisibilityResponse($fal['lastname'], $id_user, $viewer, $is_teacher, $is_friend);
      if (!$visible) {
        $user_data[ACL_INFO_LASTNAME] = false;
      }
    }
    if (isset($fal['email'])) {
      $visible = $this->getVisibilityResponse($fal['email'], $id_user, $viewer, $is_teacher, $is_friend);
      if (!$visible) {
        $user_data[ACL_INFO_EMAIL] = false;
      }
    } elseif ($id_user != $viewer) {
      $user_data[ACL_INFO_EMAIL] = false;
    }

    return $user_data;
  }
  public function getUserProfileData($id_user)
  {
    return $this->acl_man->getUserProfileDetail($id_user);
  }
  /**
   * retrive the disk quota assigned to the user.
   */
  public function getQuotaLimit($id_user)
  {
    if (isset($this->_user_quota['limit'])) {
      $user_quota = $this->_user_quota['limit'];
    } else {
      $preference = new UserPreferences($id_user);
      $user_quota = $preference->getPreference('user_rules.user_quota');
    }
    if ($user_quota == USER_QUOTA_INHERIT) {
      $user_quota = Tangerine365\lib\Get::sett('user_quota');
    }

    return $user_quota;
  }

  /**
   * retrive the disk quota used by this user.
   */
  public function getUsedQuota($id_user)
  {
    if (isset($this->_user_quota['used'])) {
      $user_quota = $this->_user_quota['used'];
    } else {
      $preference = new UserPreferences($id_user);
      $user_quota = $preference->getPreference('user_rules.user_quota_used');
    }

    return $user_quota;
  }

  /**
   * save the new value for the access list for the passed user.
   */
  public function setFieldAccessList($id_user, $data)
  {
    $preference = new UserPreferences($id_user);

    $ser_value = addslashes(serialize($data));
    $result = $preference->setPreference('user_rules.field_policy', $ser_value);
    if (isset($data['online_status'])) {
      $result = $preference->setPreference('user_rules.online_status', $data['online_status']);
    }
    if ($result) {
      $this->_field_access_list[$id_user] = $data;
    }

    return $result;
  }

  /**
   * retrive the access list setted by the user.
   */
  public function getFieldAccessList($id_user)
  {
    if (isset($this->_field_access_list[$id_user]) && is_string($this->_field_access_list[$id_user])) {
      // Preloaded by getSettingValueOfUsers() as the raw serialized setting; returning the string made
      // callers such as isOnline() index a string (TypeError on PHP 8). Decode it and normalise below.
      $this->_field_access_list[$id_user] = @unserialize(stripslashes($this->_field_access_list[$id_user]), ['allowed_classes' => false]);
    } elseif (isset($this->_field_access_list[$id_user])) {
      return $this->_field_access_list[$id_user];
    } else {
      // load from database the saved access list for the user
      $preference = new UserPreferences($id_user);
      $this->_field_access_list[$id_user] = unserialize(stripslashes($preference->getPreference('user_rules.field_policy')));
    }
    if (is_array($this->_field_access_list)) {
      if (!is_array($this->_field_access_list[$id_user])) {
        $this->_field_access_list[$id_user] = [];
      }
      // add default value to list if needed
      if (!isset($this->_field_access_list[$id_user]['email'])) {
        $this->_field_access_list[$id_user]['email'] = PFL_POLICY_NOONE;
      }
      if (!isset($this->_field_access_list[$id_user]['online_satus'])) {
        $this->_field_access_list[$id_user]['online_satus'] = PFL_POLICY_TEACHER_AND_FRIENDS;
      }
      if (!isset($this->_field_access_list[$id_user]['message_recipients'])) {
        $this->_field_access_list[$id_user]['message_recipients'] = PFL_POLICY_TEACHER_AND_FRIENDS;
      }

      return $this->_field_access_list[$id_user];
    }
    return [];
  }

  /**
   * return the list of user friends.
   */
  public function getUserFriend($id_user)
  {
    $my_fr = new MyFriends($id_user);
    $users_info = $my_fr->getFriendsInfo(false, UP_FRIEND_LIMIT);

    return $users_info;
  }

  /**
   * check if check_user is a friend of id_user (if also_waiting) a user that is waiting for approval is considered as a friend.
   */
  public function isFriend($id_user, $check_user, $also_waiting = false)
  {
    if ($id_user == $check_user) {
      return true;
    }
    if (!isset($this->_user_friend_list[$id_user])) {
      require_once _adm_ . '/lib/lib.myfriends.php';
      $my_friend = new MyFriends($id_user);
      $this->_user_friend_list[$id_user] = $my_friend->getAllFriendsSubdivided();
    }
    if (isset($this->_user_friend_list[$id_user]['effective'][$check_user])) {
      return true;
    }
    if (isset($this->_user_friend_list[$id_user]['waiting'][$check_user]) && $also_waiting === true) {
      return true;
    }

    return false;
  }

  /**
   * check if a check_user is firend of id_user with a direct query, ignore cahced data.
   */
  public function isFriendNoCache($id_user, $check_user, $also_waiting = false)
  {
    if ($id_user == $check_user) {
      return true;
    }
    require_once _adm_ . '/lib/lib.myfriends.php';
    $mf = new MyFriends($id_user);

    return $mf->isFriend($check_user, $also_waiting);
  }

  /**
   * check if a user is a tutor, mentor, teacher or admin.
   */
  public function isTeacher($id_user)
  {
    if (isset($this->_teacher_data[$id_user]['is_teacher'])) {
      return $this->_teacher_data[$id_user]['is_teacher'];
    }

    $re = Man_CourseUser::getUserWithLevelFilter(['4', '5', '6', '7'], [$id_user]);
    $this->_teacher_data[$id_user]['is_teacher'] = !empty($re);

    return $this->_teacher_data[$id_user]['is_teacher'];
  }

  /**
   * check if the sender can send a message to the user.
   */
  public function canSendMessage($id_user, $sender)
  {
    if ($id_user == $sender) {
      return false;
    }
    $is_friend = $this->isFriend($sender, $id_user, false);
    $is_teacher = $this->isTeacher($sender);
    $fal = $this->getFieldAccessList($id_user);

    $can_send = false;
    switch ($fal['message_recipients']) {
      case PFL_POLICY_FREE:
        $can_send = true;
        break;
      case PFL_POLICY_TEACHER_AND_FRIENDS:
        if ($is_teacher || $is_friend) {
          $can_send = true;
        }
        break;
    }

    return $can_send;
  }

  /**
   * check if a user is online or not.
   */
  public function isOnline($id_user)
  {
    $u_info = $this->getUserDataNoRestriction($id_user);
    $fal = $this->getFieldAccessList($id_user);

    $viewer = $this->getViewer();

    $is_teacher = $this->isTeacher($viewer);
    $is_friend = $this->isFriend($id_user, $viewer);

    switch ($fal['online_satus']) {
      case PFL_POLICY_FREE:
        $online = \Tangerine365\lib\Tangerine365User::isUserOnline($id_user);
        break;
      case PFL_POLICY_TEACHER:
        if ($is_teacher) {
          $online = \Tangerine365\lib\Tangerine365User::isUserOnline($id_user);
        } else {
          $online = 'unk';
        }
        break;
      case PFL_POLICY_FRIENDS:
        if ($is_friend) {
          $online = \Tangerine365\lib\Tangerine365User::isUserOnline($id_user);
        } else {
          $online = 'unk';
        }
        break;
      case PFL_POLICY_NOONE:
        $online = 'unk';
        break;
      case PFL_POLICY_TEACHER_AND_FRIENDS:
        if ($is_friend || $is_teacher) {
          $online = \Tangerine365\lib\Tangerine365User::isUserOnline($id_user);
        } else {
          $online = 'unk';
        }
        break;
    }

    return $online;
  }

  /**
   * retrive the user statistic.
   */
  public function getUserStats($id_user)
  {
    require_once _lms_ . '/lib/lib.forum.php';
     require_once _adm_ . '/lib/lib.myfiles.php';

    $u_info = $this->getUserDataNoRestriction($id_user);

    /*
        require_once($GLOBALS['where_cms'].'/lib/lib.forum.php');
        $forum_cms = new Man_Forum_Cms();
        $forum_cms->getUserForumPostCms($id_user) +
        */
    $forum_lms = new Man_Forum();
    $forum_post = $forum_lms->getUserForumPostLms($id_user);
        
    $my_file = new MyFile($id_user);
    $stats = [
      'forum_post' => $forum_post,
      'blog_post' => 'unk',
      'loaded_file' => $my_file->getFileCount(),
    ];

    return $stats;
  }

  /**
   * retrive the value of the extra field for the user and check the user policy.
   */
  public function getUserField($id_user)
  {
    require_once _adm_ . '/lib/lib.field.php';

    $viewer = $this->getViewer();

    $fal = $this->getFieldAccessList($id_user);
    $is_teacher = $this->isTeacher($viewer);
    $is_friend = $this->isFriend($id_user, $viewer);

    $field_man = new FieldList();
    $field_founded = $field_man->getFieldsAndValueFromUser($id_user, false, false, ['standard']);

    $field = [];
    foreach ($field_founded as $field_id => $value) {
      if (isset($fal[$field_id])) {
        if ($this->getVisibilityResponse($fal[$field_id], $id_user, $viewer, $is_teacher, $is_friend)) {
          $field[$field_id] = [
            'name' => $value[0],
            'value' => $value[1],
          ];
        }
      } else {
        if ($id_user === \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) {
          $field[$field_id] = [
            'name' => $value[0],
            'value' => $value[1],
          ];
        }
      }
    }

    return $field;
  }

  /**
   * retrive the value of the extra field for the user without check the user policy.
   */
  public function getUserFieldNoRestriction($id_user)
  {
    require_once _adm_ . '/lib/lib.field.php';

    $field_man = new FieldList();
    $field_founded = $field_man->getFieldsAndValueFromUser($id_user, false, true, ['standard']);

    $field = [];
    foreach ($field_founded as $field_id => $value) {
      $field[$field_id] = [
        'name' => $value[0],
        'value' => $value[1],
      ];
    }

    return $field;
  }

  /**
   * retrive the value of the extra field for the user that is classiied as contact.
   */
  public function getUserContact($id_user, $god_admin = false)
  {
    require_once _adm_ . '/lib/lib.field.php';

    $viewer = $this->getViewer();

    $fal = $this->getFieldAccessList($id_user);
    $is_teacher = $this->isTeacher($viewer);
    $is_friend = $this->isFriend($id_user, $viewer);

    $field_man = new FieldList();
    $field_founded = $field_man->getFieldsAndValueFromUser($id_user, false, false, ['contact']);

    $field = [];
    foreach ($field_founded as $id => $arr_value) {
      $showField = false;
      if (isset($fal[$id])) {
        if ($this->getVisibilityResponse($fal[$id], $id_user, $viewer, $is_teacher, $is_friend)) {
          $showField = true;
        }
      } else {
        $showField = true;
      }

      if ($showField) {
        $ob = &$field_man->getFieldInstance($id, $arr_value[5], $arr_value[6]);
        $field[$id] = [
          'name' => $arr_value[0],
          'value' => $arr_value[1],
          'href' => $ob->getIMBrowserHref($id_user, $arr_value[1]),
          'image' => $ob->getIMBrowserImageSrc($id_user, $arr_value[1]),
          'head' => $ob->getIMBrowserHead($id_user, $arr_value[1]),
          'field_type' => $arr_value[4],
        ];
      }
    }

    return $field;
  }

  /**
   * retrive the value of the extra field for the user that is classiied as contact without checking the access list.
   */
  public function getUserContactNoRestriction($id_user)
  {
    require_once _adm_ . '/lib/lib.field.php';

    $field_man = new FieldList();
    $field_founded = $field_man->getFieldsAndValueFromUser($id_user, false, false, ['contact']);

    $field = [];
    foreach ($field_founded as $id => $arr_value) {
      $ob = &$field_man->getFieldInstance($id, $arr_value[5], $arr_value[6]);
      $field[$id] = [
        'name' => $arr_value[0],
        'value' => $arr_value[1],
        'href' => $ob->getIMBrowserHref($id_user, $arr_value[1]),
        'image' => $ob->getIMBrowserImageSrc($id_user, $arr_value[1]),
        'head' => $ob->getIMBrowserHead($id_user, $arr_value[1]),
        'field_type' => $arr_value[4],
      ];
    }

    return $field;
  }

  /**
   * get the standard form for user field modification.
   */
  public function getPlayField($id_user, $god_mode = false)
  {
    require_once _adm_ . '/lib/lib.field.php';

    $field_man = new FieldList();
    if ($god_mode) {
      return $field_man->playFieldsForUser($id_user, false, false, true);
    }

    return $field_man->playFieldsForUser($id_user, false, false, true, ['readonly']);
  }

  /**
   * save the data sended by a user profile modification.
   */
  public function saveUserData($id_user, $data, $also_preference, $also_extra_field)
  {
    if (!$this->acl_man->updateUser(
      $id_user,
      (isset($data['userid']) ? $data['userid'] : false),
      $data['firstname'],
      $data['lastname'],
      (isset($data['new_pwd']) && ($data['new_pwd'] != '') && ($data['new_pwd'] == $data['repeat_pwd'])
        ? $data['new_pwd']
        : false),
      $data['email'],
      false,
      $data['signature'],
      false,
      false,
      (isset($data['force_change']) ? $data['force_change'] : ''),
      $data['facebook_id'],
      $data['twitter_id'],
      $data['linkedin_id'],
      $data['google_id']
    )) {
      return false;
    }
    if (isset($data['level'])) {
      $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
      $current_level = $acl_man->getUserLevelId($id_user);
      if ($data['level'] != $current_level) {
        $arr_levels = $acl_man->getAdminLevels();

        $acl_man->addToGroup($arr_levels[$data['level']], $id_user);
        $acl_man->removeFromGroup($arr_levels[$current_level], $id_user);
      }
    }
    if ($also_extra_field) {
      require_once _adm_ . '/lib/lib.field.php';
      $extra_field = new FieldList();
      if (!$extra_field->storeFieldsForUser($id_user)) {
        return false;
      }
    }
    if ($also_preference) {
      require_once _base_ . '/lib/lib.preference.php';
      $preference = new UserPreferences($id_user);
      if (!$preference->savePreferences($_POST, 'ui.')) {
        return false;
      }
    }

    return true;
  }


  /**
   * save other user profile details.
   */
  public function saveProfileData($id_user, $data)
  {
    //core_user_profiledetail
    if (empty($id_user) || empty($data) || !is_array($data)) {
      return false;
    }

    // every value is escaped (and the id cast) before it is placed in a query
    $esc = function ($value) {
      return sql_escape_string((string) $value);
    };
    $id_user = (int) $id_user;

    //Extract the data
    $department         = $esc($data['department']);
    $education_level    = $esc($data['education_level']);
    $discipline         = $esc($data['discipline']);
    $professional_cert  = (isset($data['professional_cert']) && is_array($data['professional_cert'])) ? $esc(implode("#", $data['professional_cert'])) : '';
    $learning_interest  = $esc($data['learning_interest']);
    $hobby              = $esc($data['hobby']);
    $organization_grade = $esc($data['organization_grade']);
    $years_in_org       = $esc($data['years_in_org']);
    $date_of_birth      = $esc(substr(\Format::dateDb($data['date_of_birth'], 'date'), 0, 10));
    $marital_status     = $esc($data['marital_status']);

    //check if user profile already exist (no LIMIT: it is not valid on MSSQL)
    $profileExist = false;
    $existQuery = "SELECT 1 FROM core_user_profiledetail WHERE user_idst='$id_user'";
    $resp = sql_query($existQuery);
    if ($resp && sql_num_rows($resp) > 0) {
      $profileExist = true;
    }

    $auditOldProfile = [];
    $auditRs = sql_query("SELECT date_of_birth, marital_status, department, education_level, discipline, professional_cert, learning_interest, hobby, organization_grade, years_in_org FROM core_user_profiledetail WHERE user_idst='$id_user' LIMIT 1");
    if ($auditRs && ($auditRow = sql_fetch_assoc($auditRs))) {
        $auditOldProfile = $auditRow;
    }
    //build the query
    $query = "";
    if ($profileExist) {
      //Update Profile
      $query = "UPDATE core_user_profiledetail
                SET
                date_of_birth ='$date_of_birth',
                marital_status ='$marital_status',
                department='$department',
                education_level='$education_level',
                discipline='$discipline',
                professional_cert='$professional_cert',
                learning_interest='$learning_interest',
                hobby='$hobby', organization_grade='$organization_grade',
                years_in_org='$years_in_org'
                WHERE user_idst='$id_user';";
    } else {
      //insert profile
      $query = "INSERT INTO core_user_profiledetail (user_idst, date_of_birth, marital_status, department, education_level, discipline, professional_cert, learning_interest, hobby, organization_grade,years_in_org)
                VALUES ('$id_user','$date_of_birth','$marital_status','$department','$education_level','$discipline','$professional_cert','$learning_interest','$hobby','$organization_grade','$years_in_org');";
    }

    //execute the query

    $resp = sql_query($query);

    if ($resp) {
        // personal details: only the names of the changed fields are audited, not their values
        $auditNewProfile = [
            'date_of_birth' => $date_of_birth, 'marital_status' => $marital_status, 'department' => $department,
            'education_level' => $education_level, 'discipline' => $discipline, 'professional_cert' => $professional_cert,
            'learning_interest' => $learning_interest, 'hobby' => $hobby, 'organization_grade' => $organization_grade,
            'years_in_org' => $years_in_org,
        ];
        if (!$auditOldProfile) {
            $auditOldProfile = array_fill_keys(array_keys($auditNewProfile), '');
        }
        $auditChanged = array_keys(\Tangerine365\lib\Audit\AuditLog::diff($auditOldProfile, $auditNewProfile));
        if ($auditChanged) {
            \Tangerine365\lib\Audit\AuditLog::record('User Profile Details Edit', [
                'summary' => 'User profile details updated',
                'event_type' => 'user.updated',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::user((int) $id_user),
                'context' => ['Changed Fields' => implode(', ', array_map([\Tangerine365\lib\Audit\AuditLog::class, 'labelFor'], $auditChanged))],
            ]);
        }
    }

    return $resp;
  }

  /**
   * save the user new password.
   */
  public function saveUserPwd($id_user, $new_pwd)
  {
    if (!$this->acl_man->updateUser(
      $id_user,
      false,
      false,
      false,
      $new_pwd,
      false,
      false,
      false
    )) {
      return false;
    }

    return true;
  }

  /**
   * save a new avatar for the user.
   */
  public function saveAvatarData($id_user, $file_descriptor, $max_width, $max_height)
  {
    if (!isset($file_descriptor['error'])) {
      return false;
    }
    if ($file_descriptor['error'] != UPLOAD_ERR_OK) {
      return false;
    }
    if ($file_descriptor['name'] == '') {
      return false;
    }

    require_once _base_ . '/lib/lib.upload.php';
    require_once _base_ . '/lib/lib.multimedia.php';

    $savefile = $id_user . 'a_' . mt_rand(0, 100) . '_' . time() . '.' .strtolower(substr(strrchr($file_descriptor['name'], '.'), 1)); //.'_'.$file_descriptor['name'];     removed for vulnerability
    if (file_exists(_files_ . $this->getPAPath() . $savefile)) {
      return false;
    }

    // read before the update below; the file is removed only once the new one is in place
    $old_avatar = $this->getUserDataNoRestriction($id_user)[ACL_INFO_AVATAR];

    sl_open_fileoperations();
    if (createImageFromTmp(
      $file_descriptor['tmp_name'],
      $this->getPAPath() . $savefile,
      $file_descriptor['name'],
      $max_width,
      $max_height,
      true
    ) != 0) {
      sl_close_fileoperations();

      return false;
    }
    sl_close_fileoperations();
    if (!$this->acl_man->updateUser(
      $id_user,
      false,
      false,
      false,
      false,
      false,
      $savefile,
      false
    )) {
      sl_unlink(substr($this->getPAPath(), 1) . $savefile);

      return false;
    }

    if ($old_avatar != '') {
      sl_unlink(substr($this->getPAPath(), 1) . $old_avatar);
    }

    return true;
  }

  /**
   * delete the current user avatar.
   */
  public function deleteAvatarData($id_user)
  {
    require_once _base_ . '/lib/lib.upload.php';
    $user_info = $this->getUserDataNoRestriction($id_user);

    if ($user_info[ACL_INFO_AVATAR] != '') {
      if (!sl_unlink(substr($this->getPAPath(), 1) . $user_info[ACL_INFO_AVATAR])) {
        return false;
      }
      if (!$this->acl_man->updateUser(
        $id_user,
        false,
        false,
        false,
        false,
        false,
        '',
        false
      )) {
        return false;
      }
    }

    return true;
  }

  /**
   * retrive the list of the user thata have seen this profile.
   */
  public function getUserProfileViewList($id_user, $limit)
  {
    $user_list = [];
    $id_list = [];

    $query = '
		SELECT id_viewer, date_view
		FROM ' . $this->_getTableProfileView() . "
		WHERE id_owner = '" . $id_user . "'
		ORDER BY date_view DESC
		LIMIT 0," . $limit;
    if (!$re_query = sql_query($query)) {
      return $user_list;
    }

    while ($row = sql_fetch_row($re_query)) {
      $id_list[$row[0]] = $row[0];
      $user_list[$row[0]]['id'] = $row[0];
      $user_list[$row[0]]['username'] = $row[0];
      $user_list[$row[0]]['days_ago'] = (int)((time() - fromDatetimeToTimestamp($row[1])) / (60 * 60 * 24));
    }
    $user_info = &$this->acl_man->getUsers($id_list);
    foreach ($id_list as $id) {
      $user_list[$id]['username'] = ($user_info[$id][ACL_INFO_LASTNAME] . $user_info[$id][ACL_INFO_FIRSTNAME]
        ? $user_info[$id][ACL_INFO_LASTNAME] . ' ' . $user_info[$id][ACL_INFO_FIRSTNAME]
        : $this->acl_man->relativeId($user_info[$id][ACL_INFO_USERID]));
    }

    return $user_list;
  }

  /**
   * save the user view of this profile.
   */
  public function addView($id_user, $id_viewer)
  {
    if ($id_user == 0 || $id_viewer == 0) {
      return;
    }

    // delete old profile view
    $query = '
		DELETE FROM ' . $this->_getTableProfileView() . "
		WHERE date_view < '" . date('Y-m-d H:i:s', time() - 3600 * 24 * 31 * 6) . "' OR
			( id_owner = " . (int)$id_user . ' AND id_viewer = ' . (int)$id_viewer . ' )';
    sql_query($query);

    // save the new profile view
    $query_ins = '
		INSERT INTO ' . $this->_getTableProfileView() . '
		( id_owner, id_viewer, date_view ) VALUES (
			' . (int)$id_user . ',
			' . (int)$id_viewer . ",
			'" . date('Y-m-d H:i:s') . "'
		)";
    sql_query($query_ins);
  }

  /**
   * retrive info about the file uploaded by the user.
   */
  public function getFileInfo($id_user, $viewer)
  {
    $is_friend = $this->isFriend($viewer, $id_user, true);
    $is_teacher = $this->isTeacher($viewer);

    $files_info = [];
    require_once _adm_ . '/lib/lib.myfiles.php';
    $user_file = new MyFilesPolicy(
      $this->_user_profile->getIdUser(),
      $this->getViewer(),
      $is_friend,
      $is_teacher
    );

    $files_info['image'] = $user_file->getFileCount('image');
    $files_info['video'] = $user_file->getFileCount('video');
    $files_info['audio'] = $user_file->getFileCount('audio');
    $files_info['other'] = $user_file->getFileCount('other');

    return $files_info;
  }

  //-----------------------------------------------------------------------------------//
  //- specific for lms stats ----------------------------------------------------------//
  //-----------------------------------------------------------------------------------//

  /**
   * @return array the list of the course with the carachteristic of it array( id_course => array(
   *               idCourse, code, name, description
   */
  public function getCourseAsTeacher($id_user)
  {
    return $this->getCourseAtLevel($id_user, '6');
  }

  public function getCourseAsMentor($id_user)
  {
    return $this->getCourseAtLevel($id_user, '5');
  }

  public function getCourseAsTutor($id_user)
  {
    return $this->getCourseAtLevel($id_user, '4');
  }

  public function getCourseAtLevel($id_user, $lv)
  {
    require_once _lms_ . '/lib/lib.course.php';

    $man_courseuser = new Man_CourseUser();
    $course = $man_courseuser->getUserCoursesLevelFilter($id_user, $lv, true);

    return $course;
  }

  public function loadTeacherData($id_user)
  {
    $query = '
		SELECT curriculum, publications
		FROM ' . $GLOBALS['prefix_lms'] . "_teacher_profile
		WHERE id_user = '" . $id_user . "'";
    $re = $this->_query($query);
    if (!sql_num_rows($re)) {
      $this->_teacher_data[$id_user]['curriculum'] = false;
      $this->_teacher_data[$id_user]['pubblications'] = false;

      return;
    }
    [$this->_teacher_data[$id_user]['curriculum'], $this->_teacher_data[$id_user]['pubblications']] = sql_fetch_row($re);
  }

  /**
   * return the curriculum of the user.
   */
  public function getTeacherCurriculum($id_user)
  {
    if (isset($this->_teacher_data[$id_user]['curriculum'])) {
      return $this->_teacher_data[$id_user]['curriculum'];
    }
    $this->loadTeacherData($id_user);

    return $this->_teacher_data[$id_user]['curriculum'];
  }

  /**
   * return the pubblications of the user.
   */
  public function getTeacherPublications($id_user)
  {
    if (isset($this->_teacher_data[$id_user]['pubblications'])) {
      return $this->_teacher_data[$id_user]['pubblications'];
    }
    $this->loadTeacherData($id_user);

    return $this->_teacher_data[$id_user]['pubblications'];
  }

  /**
   * save the user curriculum and publications in database (it's not need to specify both).
   */
  public function saveTeacherCurriculumAndPublication($id_user, $curriculum = false, $publications = false)
  {
    if ($curriculum === false && $publications === false) {
      return true;
    }

    $query = '
		SELECT COUNT(*)
		FROM ' . $GLOBALS['prefix_lms'] . "_teacher_profile
		WHERE id_user = '" . $id_user . "'";
    $re = $this->_query($query);
    [$num_of] = sql_fetch_row($re);
    if ($num_of) {
      $query = '
			UPDATE %lms_teacher_profile
			SET ' . ($curriculum !== false
        ? " curriculum = '" . $curriculum . "' " . ($publications !== false ? ', ' : '')
        : '')
        . ($publications !== false
          ? " publications = '" . $publications . "' "
          : '') . "
			WHERE id_user = '" . $id_user . "'";
      $re = $this->_query($query);
    } else {
      $query = '
			INSERT INTO %lms_teacher_profile
			( id_user ' . ($curriculum !== false ? ', curriculum ' : '') . ($publications !== false ? ', publications ' : '') . " ) VALUES (
				'" . $id_user . "'
				" . ($curriculum !== false ? ", '" . $curriculum . "' " : '') . '
				' . ($publications !== false ? ", '" . $publications . "' " : '') . '
			)';
      $re = $this->_query($query);
    }

    return $re;
  }

  //-----------------------------------------------------------------------------------//
  //- statistic from lms --------------------------------------------------------------//
  //-----------------------------------------------------------------------------------//

  /**
   * retrive the user statistic in the lms.
   */
  public function getUserCourseStat($id_user)
  {
    require_once _lms_ . '/lib/lib.course.php';

    $stats = [];

    $c_lang = Tangerine365Language::CreateInstance('course', 'lms');
    $lang = Tangerine365Language::createInstance('course', 'lms');

    $id_courses = [];
    $query_course_user = '
		SELECT c.idCourse, c.code, c.name, c.status,
			cu.status, cu.date_inscr, cu.date_first_access, cu.date_complete
		FROM  %lms_courseuser AS cu
			JOIN ' . $GLOBALS['prefix_lms'] . "_course AS c
            ON cu.idCourse = c.idCourse
            WHERE cu.idUser = '" . $id_user . "'";
    $re_course_user = sql_query($query_course_user);
    while (list(
      $id_c, $code, $name, $status,
      $status_user, $date_inscr, $date_first_access, $date_complete
    ) = sql_fetch_row($re_course_user)) {
      $id_courses[] = $id_c;
      $stats[$id_c]['course_name'] = $name;
      $stats[$id_c]['course_code'] = $code;

      $course_status = [
        CST_PREPARATION => $c_lang->def('_CST_PREPARATION', 'course', 'lms'),
        CST_AVAILABLE => $c_lang->def('_CST_AVAILABLE', 'course', 'lms'),
        CST_EFFECTIVE => $c_lang->def('_CST_CONFIRMED', 'course', 'lms'),
        CST_CONCLUDED => $c_lang->def('_CST_CONCLUDED', 'course', 'lms'),
        CST_CANCELLED => $c_lang->def('_CST_CANCELLED', 'course', 'lms'),
      ];

      $stats[$id_c]['course_status'] = $course_status[$status];

      $cman = new CourseSubscribe_Manager();
      $arr_status = $cman->getUserStatus();
      $stats[$id_c]['user_status'] = isset($arr_status[$status_user]) ? $arr_status[$status_user] : '';

      $stats[$id_c]['date_inscr'] = $date_inscr;
      $stats[$id_c]['date_first_access'] = $date_first_access;
      $stats[$id_c]['date_complete'] = $date_complete;
      $stats[$id_c]['score_init'] = '';
      $stats[$id_c]['score_final'] = '';
      $stats[$id_c]['access_count'] = '';
      $stats[$id_c]['access_time'] = '';
      $stats[$id_c]['access_last'] = '';
      $stats[$id_c]['point_do'] = '';
    }
    //recover start and final score
    require_once _lms_ . '/lib/lib.orgchart.php';
    $org_man = new OrganizationManagement(false);

    require_once _lms_ . '/lib/lib.coursereport.php';
    $rep_man = new CourseReportManager();
    $score_course = $rep_man->getUserFinalScore([$id_user]);

    $score_start = $org_man->getStartObjectScore([$id_user], $id_courses);
    $score_final = $org_man->getFinalObjectScore([$id_user], $id_courses);
    foreach ($id_courses as $id_c) {
      if (isset($stats[$id_c])) {
        $stats[$id_c]['score_init'] = (isset($score_start[$id_c][$id_user]) && $score_start[$id_c][$id_user]['max_score']
          ? $score_start[$id_c][$id_user]['score'] . ' / ' . $score_start[$id_c][$id_user]['max_score']
          : '');
        $stats[$id_c]['score_final'] = (isset($score_final[$id_c][$id_user]) && $score_final[$id_c][$id_user]['max_score']
          ? $score_final[$id_c][$id_user]['score'] . ' / ' . $score_final[$id_c][$id_user]['max_score']
          : '');
      }

      $point_do = (isset($score_course[$id_user][$id_c]) ? $score_course[$id_user][$id_c]['score'] : '');
      $point_max = (isset($score_course[$id_user][$id_c]) ? $score_course[$id_user][$id_c]['max_score'] : '');
      $stats[$id_c]['point_do'] = ($point_do !== '' ? number_format($point_do, 2) . ' / ' . number_format($point_max, 2) : '');
    }

    $query = '
		SELECT idCourse, COUNT(*), SUM(UNIX_TIMESTAMP(lastTime) - UNIX_TIMESTAMP(enterTime)), MAX(lastTime)
		FROM ' . $GLOBALS['prefix_lms'] . "_tracksession
		WHERE idUser = '" . $id_user . "'
		GROUP BY idCourse ";
    $re_time = sql_query($query);
    while (list($id_c, $session_num, $time_num, $last_num) = sql_fetch_row($re_time)) {
      if (isset($stats[$id_c])) {
        $stats[$id_c]['access_count'] = $session_num;
        $stats[$id_c]['access_time'] = $time_num;
        $stats[$id_c]['access_last'] = $last_num;
      }
    }

    return $stats;
  }

  //competences ----------------------------------------------------------------

  public function getUserCompetences($id_user)
  {
    $cmodel = new CompetencesAdm();
    $scores = $cmodel->getUserCompetences($id_user, true);

    if (is_array($scores)) {
      $info = $cmodel->getCompetencesInfo(array_keys($scores));
    } else {
      $info = [];
    }
    $output = [];
    $lang_code = Lang::get();

    foreach ($info as $id_competence => $cdata) {
      $obj = new stdClass();
      $obj->id_competence = $id_competence;
      $obj->name = $cdata->langs[$lang_code]['name'];
      $obj->id_category = $cdata->id_category;
      $obj->typology = $cdata->typology;
      $obj->type = $cdata->type;
      $obj->score = $scores[$id_competence]->score_got;
      $obj->required = property_exists($scores[$id_competence], 'required') && $scores[$id_competence]->required ? true : false;
      $obj->gap = property_exists($scores[$id_competence], 'gap') ? (int)$scores[$id_competence]->gap : false;

      $output[$id_competence] = $obj;
    }

    return $output;
  }

  //functional roles -----------------------------------------------------------

  public function getUserFunctionalRoles($id_user)
  {
    $fmodel = new FunctionalrolesAdm();
    $roles = $fmodel->getUserFunctionalRoles($id_user, true);

    if (is_array($roles)) {
      $info = $fmodel->getFunctionalRolesInfo(array_keys($roles));
    } else {
      $info = [];
    }
    $output = [];
    $lang_code = Lang::get();

    foreach ($info as $id_fncrole => $fdata) {
      $obj = new stdClass();
      $obj->id_fncrole = $id_fncrole;
      $obj->name = $fdata->langs[$lang_code]['name'];
      $obj->competences_obtained = $roles[$id_fncrole]->competences_obtained;
      $obj->competences_required = $roles[$id_fncrole]->competences_required;

      $output[$id_fncrole] = $obj;
    }

    return $output;
  }

  //groups and orgchart folders list -------------------------------------------

  public function getUserGroupsList($id_user)
  {
    if ($id_user <= 0) {
      return false;
    }

    $umodel = new UsermanagementAdm();

    return [
      'folders' => $umodel->getUserFolders($id_user),
      'groups' => $umodel->getUserGroups($id_user),
    ];
  }
}
