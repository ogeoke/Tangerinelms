<?php

use Tangerine365\lib\Domain\DomainHandler;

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

class LMSTemplateModel
{
    private $user;

    public function __construct()
    {
        $this->user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
    }

    public function selectLayout()
    {

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $layout = 'lms_user';
        $result = [];

        if ($session->has('idCourse') && !empty($session->get('idCourse'))) {
            $layout = 'lms';
        }

        $result = Events::trigger('lms.layout.selecting', ['layout' => $layout]);

        return array_key_exists('layout', $result) ? $result['layout'] : $layout;
    }

    public function getLogo()
    {
        // return Layout::path() . '/images/company_logo.png';
        return Layout::getAppLogo();
    }

    public function getMenu()
    {
        $menu = CoreMenu::getList('lms');


        return $menu;
    }

    public function getOtherMenu(){
        $menu = CoreMenu::getTabsMenu();

        return $menu;
    }

    public function getUser()
    {
        return $this->user;
    }

    public function getUserDetails()
    {
        return \Tangerine365\lib\Tangerine365::getAclManager()->getUser($this->user->getIdst(), false);
    }

    public function getLogoutUrl()
    {
        return Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _logout_;
    }

    public function getCart()
    {
        require_once _lms_ . '/lib/lib.cart.php';

        Learning_Cart::init();
        $cart = Learning_Cart::cartItemCount();

        return $cart;
    }

    public function getProfile()
    {
        require_once _lms_ . '/lib/lib.middlearea.php';

        $ma = new Man_MiddleArea();

        $profile = null;
        if ($ma->currentCanAccessObj('user_details_full')) {
            require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/lib.user_profile.php');
            $profile = new UserProfile(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            $profile->init('profile', 'framework', 'index.php?' . Tangerine365\lib\Get::home_page_query(), 'ap');
        }

        return $profile;
    }

    public function getCredits()
    {
        require_once _lms_ . '/lib/lib.middlearea.php';
        require_once '../widget/lms_block/lib.lms_block_menu.php';
        $widget = new Lms_BlockWidget_menu();

        $ma = new Man_MiddleArea();
        $credits = null;
        if ($ma->currentCanAccessObj('credits')) {
            $credits = $widget->credits();
        }

        return $credits;
    }

    public function getCareer()
    {
        require_once '../widget/lms_block/lib.lms_block_menu.php';

        $widget = new Lms_BlockWidget_menu();
        $career = $widget->career();

        return $career;
    }

    public function getSubscribeCourse()
    {
        require_once '../widget/lms_block/lib.lms_block_menu.php';

        $widget = new Lms_BlockWidget_menu();
        $sc = $widget->subscribe_course();

        return $sc;
    }

    public function getNews()
    {
        require_once '../widget/lms_block/lib.lms_block_menu.php';

        $widget = new Lms_BlockWidget_menu();
        $news = $widget->news();

        return $news;
    }

    public function getLanguages()
    {
        $lm = new LangAdm();
        $languages = $lm->getLangListNoStat(false, false, 'lang_description', 'ASC');

        return $languages;
    }

    public function getHelpDeskEmail()
    {
        $helperDeskMail = DomainHandler::getInstance()->getMailerField('helper_desk_mail');

        // Check if $helperDeskMail is a non-empty string before trimming
        if (is_string($helperDeskMail) && $helperDeskMail !== '') {
            return trim($helperDeskMail);
        } else {
            // Return a default value or handle the case when $helperDeskMail is not valid
            return '';
        }
    }


    public function getCurrentPage()
    {
        $current_page = new stdClass();
        if (!empty($GLOBALS['req'])) {
            $current_page->isMVC = true;
            $current_page->MVC = $GLOBALS['req'];
        } else {
            $current_page->isMVC = false;
            $current_page->modname = $GLOBALS['modname'];
            $current_page->op = $GLOBALS['op'];
        }

        return $current_page;
    }

    public function getHomePage()
    {
        return Tangerine365\lib\Get::home_page_abs_path();
    }
}
