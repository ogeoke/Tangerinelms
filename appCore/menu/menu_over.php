<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * @return string The Admin User panel
 */
function GetAdminPanel()
{
  $ret_str = '
        <li data-sm-reverse="true" style="float:right">
            <a href="#"><i class="fa fa-user"></i>&nbsp;<b>' . \FormaLms\lib\FormaUser::getCurrentUser()->getUserName() . '</b></a>
            <ul> ';

  if (FormaLms\lib\Get::sett('profile_modify', 'allow') != 'disallow') {
    $ret_str .= '<li>
                        <a href="index.php?r=lms/profile/show">' . Lang::t('_PROFILE', 'profile') . '</a>
                  </li> ';
  }
  $ret_str .= '<li>
            <a id="logout"  href="' . FormaLms\lib\Get::rel_path('base') . '/index.php?r=' . _logout_ . '">
                <i class="fa fa-power-off" aria-hidden="true"></i>&nbsp;' . Lang::t('_LOGOUT', 'standard') . '</span>
            </a>
          </li>
    </ul>
  </li>' . BackToLms();

  return $ret_str;
}

/**
 * @return string The default Company Logo
 */
function GetCompanyLogo()
{
  return '<a href="index.php?r=adm/dashboard/show" class="admin-logo">
                <img src="' . Layout::getAppLogo() . '" alt="Left logo" />
            </a>';
}

function BackToLms()
{
  $lang = FormaLanguage::createInstance('menu', 'framework');

  return '<li data-sm-reverse="true" style="float:right">
                <a href="' . $GLOBALS['where_lms_relative'] . '"><i class="fa fa-home" aria-hidden="true"></i>&nbsp;' .
    $lang->def('_LMS', 'platform') .
    '</a>
            </li>';
}

function AdminBar()
{
  $special_users_array = getSpecialUsersArray();
  $exclude_menu_arr = getSpecialUsersMenu();
  $cur_userid = \FormaLms\lib\FormaUser::getCurrentUser()->getUserId();

  $admin_menu_bar = '
    <nav id="main-nav" role="navigation" class="bg-white-50">
      <ul id="main-menu" class="sm sm-forma">
        <li>' . GetCompanyLogo() . '</li>';

  $menu = CoreMenu::getList(['framework', 'alms']);
  $menu_html = '';
  foreach ($menu as $menu_0) {
    $menu_1_html = '';
    if (in_array($menu_0->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array)) {
      continue;
    }
    if(in_array($menu_0->name, getHiddenMenuItems())){
        continue;
    }
    foreach ($menu_0->submenu as $menu_1) {
      $menu_2_html = '';
      if (in_array($menu_1->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array)) {
        continue;
      }

    if(in_array($menu_1->name, getHiddenMenuItems())){
        continue;
    }
      foreach ($menu_1->submenu as $menu_2) {
        if (in_array($menu_2->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array)) {
          continue;
        }
        if(in_array($menu_2->name, getHiddenMenuItems())){
            continue;
        }
        if (checkRole($menu_2->role)) {
          $menu_2_html .= "<li><a href='$menu_2->url'>" . ucwords(Lang::t($menu_2->name, 'menu')) . '</a></li>';
        }
      }
      if ($menu_2_html) {
        $menu_1_html .= "<li><a href='#'>" . ucwords(Lang::t($menu_1->name, 'menu')) . "</a><ul>$menu_2_html</ul></li>";
      } elseif (checkRole($menu_1->role)) {
        $menu_1_html .= "<li><a href='$menu_1->url'>" . ucwords(Lang::t($menu_1->name, 'menu')) . '</a></li>';
      }
    }
    if ($menu_1_html) {
      $menu_html .= "<li><a href='#'>$menu_0->image&nbsp;" . ucwords(Lang::t($menu_0->name, 'menu')) . "</a><ul>$menu_1_html</ul></li>";
    } elseif (checkRole($menu_0->role)) {
      $menu_html .= "<li><a href='$menu_0->url'>$menu_0->image&nbsp;" . ucwords(Lang::t($menu_0->name, 'menu')) . '</a></li>';
    }
  }

  $admin_menu_bar .= $menu_html;

  $admin_menu_bar .= GetAdminPanel();
  $admin_menu_bar .= '</ul></nav>';

  return $admin_menu_bar;
}

function isMenuItemActive($menuUrl) {
    if (empty($menuUrl)) {
        return false;
    }

    $currentUrl = $_SERVER['REQUEST_URI'] ?? '';

    $current = parse_url($currentUrl);
    $menu = parse_url($menuUrl);

    $currentPath = ($current['path'] ?? '') . (isset($current['query']) ? '?' . $current['query'] : '');
    $menuPath = ($menu['path'] ?? '') . (isset($menu['query']) ? '?' . $menu['query'] : '');

    if($currentPath === '/appCore/' || str_ends_with($currentPath, '/appCore/')) return false;

    $currentPath = rtrim($currentPath, '/');
    $menuPath = rtrim($menuPath, '/');

    if (strpos($menuPath, 'adm/dashboard/show') !== false) {
        return false;
    }

    return $currentPath === $menuPath;
}



function getAdminSidebar()
{
    $currentUrl = $_SERVER['REQUEST_URI'] ?? '';
    $dashboard_active = (str_ends_with($currentUrl, '/appCore/') || strpos($currentUrl, 'adm/dashboard/show') !== false) ? ' class="active"' : '';

  $sidebar = '
  <aside class="main-sidebar">
    <section class="sidebar position-relative">
	  	<div class="multinav">
		  <div class="multinav-scroll" style="height: 100%;">
			  <ul class="sidebar-menu" data-widget="tree">
				<li class="header">Main Menu</li>
        <li'.$dashboard_active.'><a href="index.php?r=adm/dashboard/show"><i class="icon-Layout-4-blocks"><span class="path1"></span><span class="path2"></span></i>Dashboard</a></li>';

  $menu = CoreMenu::getList(['framework', 'alms']);
  $menu_html = '';
  foreach ($menu as $menu_0) {
    if(isHiddenMenu($menu_0)) continue;

    $menu_0_active = false;
    $menu_1_html = '';

    foreach ($menu_0->submenu as $menu_1) {
      if(isHiddenMenu($menu_1)) continue;

      $menu_1_active = false;
      $menu_2_html = '';

      foreach ($menu_1->submenu as $menu_2) {
        if(isHiddenMenu($menu_2)) continue;

        $isActive = isMenuItemActive($menu_2->url);

        if (checkRole($menu_2->role)) {
            $activeClass = $isActive ? ' class="active"' : '';
            if ($isActive) {
                $menu_1_active = true;
                $menu_0_active = true;
            }

          $menu_2_html .= '
              <li'.$activeClass.'>
                  <a href="'.$menu_2->url.'">
                      <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
                  ' . ucwords(Lang::t($menu_2->name, 'menu')) . '
                  </a>
              </li>';
        }
      }

      $isDirectActive = isMenuItemActive($menu_1->url);
      if ($isDirectActive) {
          $menu_1_active = true;
          $menu_0_active = true;
      }

      if ($menu_2_html) {
          $activeClass = $menu_1_active ? ' active menu-open' : '';
          $menu_1_html .= '
              <li class="treeview treeviewmenu'.$activeClass.'">
                  <a href="#">
                      <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
                      '.ucwords(Lang::t($menu_1->name, 'menu')).'
                      <span class="pull-right-container"><i class="fa fa-angle-right pull-right"></i></span>
                  </a>
                  <ul class="treeview-menu">'.$menu_2_html.'</ul>
              </li>';
      } elseif (checkRole($menu_1->role)) {
        $activeClass = $menu_1_active ? ' class="active"' : '';
        $menu_1_html .= '
            <li'.$activeClass.'>
                <a href="'.$menu_1->url.'">
                    <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
                    '.ucwords(Lang::t($menu_1->name, 'menu')).'
                </a>
            </li>';
      }
    }


        $isTopActive = isMenuItemActive($menu_0->url);
        if ($isTopActive) {
            $menu_0_active = true;
        }

        if ($menu_1_html) {
            $activeClass = $menu_0_active ? ' active menu-open' : '';
            $menu_html .= '
                <li class="treeview treeviewmenu'.$activeClass.'">
                    <a href="#">'.$menu_0->image.'&nbsp;'.ucwords(Lang::t($menu_0->name, 'menu')).'
                        <span class="pull-right-container"><i class="fa fa-angle-right pull-right"></i></span>
                    </a>
                    <ul class="treeview-menu">'.$menu_1_html.'</ul>
                </li>';
        } elseif (checkRole($menu_0->role)) {
            $activeClass = $menu_0_active ? ' class="active"' : '';
            $menu_html .= '
                <li'.$activeClass.'>
                    <a href="'.$menu_0->url.'">'.$menu_0->image.'&nbsp;'.ucwords(Lang::t($menu_0->name, 'menu')).'</a>
                </li>';
        }
    }

  $sidebar .= $menu_html;

  $sidebar .= '
          </ul>
		  </div>
		</div>
    </section>
  </aside>';

  return $sidebar;
}

function isHiddenMenu($menu) {
    if (empty($menu) || !isset($menu->name)) {
        return false;
    }

    $special_users_array = getSpecialUsersArray();
    $exclude_menu_arr = getSpecialUsersMenu();
    $cur_userid = \FormaLms\lib\FormaUser::getCurrentUser()->getUserId();

    if (in_array($menu->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array)) {
        return true;
    }

    if (in_array($menu->name, getHiddenMenuItems())) {
        return true;
    }

    return false;
}

function getAdminProfile(){
    $logoutUrl = FormaLms\lib\Get::rel_path('base') . '/index.php?r=' . _logout_;
    $profileUrl ='';
    if (FormaLms\lib\Get::sett('profile_modify', 'allow') != 'disallow') {
        $profileUrl = '<a class="dropdown-item" href="index.php?r=lms/profile/show"><i class="ti-user text-muted me-2"></i> Profile</a>
        			 <div class="dropdown-divider"></div>';
      }

    $lmsHomeUrl = '
      <li class="btn-group nav-item d-lg-inline-flex d-none">
				<a href="'.$GLOBALS['where_lms_relative'].'" class="waves-effect waves-light nav-link full-screen" title="Back to LMS">
					<i class="icon-Home"><span class="path1"></span><span class="path2"></span></i>
			    </a>
			</li>';
    return <<<HTML
        $lmsHomeUrl
        <li class="dropdown user user-menu">
        <a href="#" class="waves-effect waves-light dropdown-toggle" data-bs-toggle="dropdown" title="">
        			<i class="icon-User"><span class="path1"></span><span class="path2"></span></i>
        </a>
        <ul class="dropdown-menu animated flipInX">
        <li class="user-body">
            $profileUrl
            <a class="dropdown-item" href="$logoutUrl"><i class="ti-lock text-muted me-2"></i> Logout</a>
        </li>
        </ul>
        </li>
    HTML;
}

function getAdminMenu(){
  return <<<HTML
   <aside class="main-sidebar">
    <section class="sidebar position-relative">
	  	<div class="multinav">
		  <div class="multinav-scroll" style="height: 100%;">
			  <ul class="sidebar-menu" data-widget="tree">
				<li class="header">Main Menu</li>

				<li><a href="index.html"><i class="icon-Layout-4-blocks"><span class="path1"></span><span class="path2"></span></i>Dashboard</a></li>
				<li><a href="index2.html"><i class="icon-Layout-grid"><span class="path1"></span><span class="path2"></span></i>My Courses</a></li>
				<li><a href="index21.html"><i class="icon-Library"><span class="path1"></span><span class="path2"></span></i>Course Catalogue</a></li>
				<li><a href="index21.html"><i class="icon-Book"><span class="path1"></span><span class="path2"></span></i>Curicula</a></li>
				<li><a href="index21.html"><i class="icon-Book"><span class="path1"></span><span class="path2"></span></i>Course Subscription</a></li>


				<li class="header">Achievements</li>
				<li><a href="index21.html"><i class="icon-Group-chat"><span class="path1"></span><span class="path2"></span></i>Certificates</a></li>
				<li><a href="index21.html"><i class="icon-Chat2"><span class="path1"></span><span class="path2"></span></i>Competences</a></li>

				<li class="header">Collaboration</li>
				<li><a href="index2.html"><i class="icon-Video-camera"><span class="path1"></span><span class="path2"></span></i>Video Conferencing</a></li>
				<li><a href="index21.html"><i class="icon-User-folder"><span class="path1"></span><span class="path2"></span></i>Communications</a></li>
				<li><a href="index21.html"><i class="icon-Chat2"><span class="path1"></span><span class="path2"></span></i>Messages</a></li>


				<li class="header">Community & News</li>
				<li><a href="index21.html"><i class="icon-Group-chat"><span class="path1"></span><span class="path2"></span></i>Community</a></li>
				<li><a href="index21.html"><i class="icon-Chat"><span class="path1"></span><span class="path2"></span></i>News</a></li>
			  </ul>
		  </div>
		</div>
    </section>
  </aside>
HTML;
}

//cout(getAdminMenu(), 'menu_over');
cout(getAdminSidebar(), 'menu_over');
cout(getAdminProfile(), 'profile_over');
