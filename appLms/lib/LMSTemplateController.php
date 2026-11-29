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

require_once _lib_ . '/TemplateController.php';
require_once _lms_ . '/lib/LMSTemplateModel.php';
require_once _lms_ . '/lib/lib.middlearea.php';

final class LMSTemplateController extends TemplateController
{
  private $model;

  protected function __construct()
  {
    $this->model = new LMSTemplateModel();

    $this->setLayout($this->model->selectLayout());
    $this->templateFolder = _folder_lms_;

    parent::__construct();
  }

  public function show()
  {
    $this->showLogo();
    $this->showMenu();
    $this->showCart();
    $this->showProfile();
    $this->showHelpDesk(); // Temporary solution before helpdesk refactoring.



    parent::show();
  }

  private function showLogo()
  {
    $this->render('logo', 'logo', [
      'user' => $this->model->getUser(), 'logo' => $this->model->getLogo(), 'currentPage' => $this->model->getCurrentPage(), 'homePage' => $this->model->getHomePage(),
    ]);
  }

  private function notGeneratedCertificates()
  {
    $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $model = new MycertificateLms($id_user);
    $availables = 0;
    $certificates = $model->loadMyCertificates(false, false);

    foreach ($certificates as $cert) {
      if (!$cert[0] || $cert[0] == '') { // $cert['on_date']
        ++$availables;
      }
    }

    return $availables + $model->countAggrCertsToRelease();
  }

  private function showMenu()
  {
    $ma = new Man_MiddleArea();

    $menu = $this->model->getMenu();
    $otherMenu = $this->model->getOtherMenu();
    $fullMenu = array_merge($menu, $otherMenu);

    $this->render('menu', 'main-menu', [
      'user' => $this->model->getUser(), 'menu' => $menu, 'otherMenu' => $otherMenu, 'currentPage' => $this->model->getCurrentPage(), 'perm_certificate' => $ma->currentCanAccessObj('mo_7'), 'notGeneratedCertificates' => $this->notGeneratedCertificates(),  'adminRoles' => [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN], 'profileModifyUrl' => getProfileModifyUrl(),
    ]);
  }

  private function showCart()
  {
    $this->render('cart', 'cart', [
      'user' => $this->model->getUser(), 'cart' => $this->model->getCart(), 'currentPage' => $this->model->getCurrentPage(),
    ]);
  }

  private function showProfile()
  {
    $this->render('profile', 'profile', [
      'user' => $this->model->getUser(), 'profile' => $this->model->getProfile(), 'credits' => $this->model->getCredits(), 'career' => $this->model->getCareer(), 'subscribeCourse' => $this->model->getSubscribeCourse(), 'news' => $this->model->getNews(), 'languages' => $this->model->getLanguages(), 'currentPage' => $this->model->getCurrentPage(),
      'profileModifyUrl' => getProfileModifyUrl(), 'adminRoles' => [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN]
    ]);
  }

  private function showHelpDesk()
  {
    // Temporary solution before helpdesk refactoring.
    if (use1GovBranding()) {
        return; // 1Gov: Request Help opens support.1gov.ng in a new tab (menu.html.twig, onegov_main-header.html.twig)
    }
    $user = $this->model->getUser();
    $userDetails = $this->model->getUserDetails();
    $username = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($userDetails[ACL_INFO_USERID]);

    $this->render('helpdesk_modal', 'helpdesk', [
      'user' => $user, 'username' => $username, 'userDetails' => $userDetails, 'helpDeskEmail' => $this->model->getHelpDeskEmail(), 'currentPage' => $this->model->getCurrentPage(), 'email' => $userDetails[ACL_INFO_EMAIL],
    ]);
  }

}
