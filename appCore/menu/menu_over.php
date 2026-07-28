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
    if (in_array($menu_0->name, getHiddenMenuItems())) {
      continue;
    }
    foreach ($menu_0->submenu as $menu_1) {
      $menu_2_html = '';
      if (in_array($menu_1->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array)) {
        continue;
      }

      if (in_array($menu_1->name, getHiddenMenuItems())) {
        continue;
      }
      foreach ($menu_1->submenu as $menu_2) {
        if (in_array($menu_2->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array)) {
          continue;
        }
        if (in_array($menu_2->name, getHiddenMenuItems())) {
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

function isMenuItemActive($menuUrl)
{
  if (empty($menuUrl)) {
    return false;
  }

  $currentUrl = $_SERVER['REQUEST_URI'] ?? '';

  $current = parse_url($currentUrl);
  $menu = parse_url($menuUrl);

  $currentPath = ($current['path'] ?? '') . (isset($current['query']) ? '?' . $current['query'] : '');
  $menuPath = ($menu['path'] ?? '') . (isset($menu['query']) ? '?' . $menu['query'] : '');

  if ($currentPath === '/appCore/' || str_ends_with($currentPath, '/appCore/')) return false;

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
    <div class="sidebar-header d-lg-none d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center">
            <span class="light-logo"><img class="main_logo" src="' . \Layout::getAppLogo() . '" alt="logo" style="max-height: 40px;"></span>
        </div>
        <button type="button" class="sidebar-close-btn" data-toggle="push-menu">
            <i class="fa fa-times"></i>
        </button>
    </div>
    <section class="sidebar position-relative">
	  	<div class="multinav">
		  <div class="multinav-scroll" style="height: 100%;">
			  <ul class="sidebar-menu" data-widget="tree">
				<li class="header">Main Menu</li>
        <li' . $dashboard_active . '><a href="index.php?r=adm/dashboard/show"><i class="icon-Layout-4-blocks"><span class="path1"></span><span class="path2"></span></i><span>Dashboard</span></a></li>';

  $menu = CoreMenu::getList(['framework', 'alms']);
  $menu_html = '';
  foreach ($menu as $menu_0) {
    if (isHiddenMenu($menu_0)) continue;

    $menu_0_active = false;
    $menu_1_html = '';

    foreach ($menu_0->submenu as $menu_1) {
      if (isHiddenMenu($menu_1)) continue;

      $menu_1_active = false;
      $menu_2_html = '';

      foreach ($menu_1->submenu as $menu_2) {
        if (isHiddenMenu($menu_2)) continue;

        $isActive = isMenuItemActive($menu_2->url);

        if (checkRole($menu_2->role)) {
          $activeClass = $isActive ? ' class="active"' : '';
          if ($isActive) {
            $menu_1_active = true;
            $menu_0_active = true;
          }

          $menu_2_html .= '
              <li' . $activeClass . '>
                  <a href="' . $menu_2->url . '">
                      <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
                  <span>' . ucwords(Lang::t($menu_2->name, 'menu')) . '</span>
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
              <li class="treeview treeviewmenu' . $activeClass . '">
                  <a href="#">
                      <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
                      <span>' . ucwords(Lang::t($menu_1->name, 'menu')) . '</span>
                      <span class="pull-right-container"><i class="fa fa-angle-right pull-right"></i></span>
                  </a>
                  <ul class="treeview-menu">' . $menu_2_html . '</ul>
              </li>';
      } elseif (checkRole($menu_1->role)) {
        $activeClass = $menu_1_active ? ' class="active"' : '';
        $menu_1_html .= '
            <li' . $activeClass . '>
                <a href="' . $menu_1->url . '">
                    <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
                    <span>' . ucwords(Lang::t($menu_1->name, 'menu')) . '</span>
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
                <li class="treeview treeviewmenu' . $activeClass . '">
                    <a href="#">' . $menu_0->image . '&nbsp;<span>' . ucwords(Lang::t($menu_0->name, 'menu')) . '</span>
                        <span class="pull-right-container"><i class="fa fa-angle-right pull-right"></i></span>
                    </a>
                    <ul class="treeview-menu">' . $menu_1_html . '</ul>
                </li>';
    } elseif (checkRole($menu_0->role)) {
      $activeClass = $menu_0_active ? ' class="active"' : '';
      $menu_html .= '
                <li' . $activeClass . '>
                    <a href="' . $menu_0->url . '">' . $menu_0->image . '&nbsp;<span>' . ucwords(Lang::t($menu_0->name, 'menu')) . '</span></a>
                </li>';
    }
  }

  $sidebar .= $menu_html;

      if(isCloudInstance()) {
          $sidebar .= multitenancyMenu();
      }

    $sidebar .= '
          </ul>
		  </div>
		</div>
    </section>
  </aside>';

  return $sidebar;
}

function multitenancyMenu()
{
    $currentUrl = $_SERVER['REQUEST_URI'] ?: '';
    if (isSuperAdmin()) {
        $subscriptionUrls = [
            'adm/multitenancy/packages' => 'Subscription Packages',
            'adm/multitenancy/subscriptions' => 'Tenant Subscriptions',
            'adm/multitenancy/transactions' => 'Subscription Payments',
            'adm/multitenancy/settings' => 'Payment Settings'
        ];
    } else {
        $subscriptionUrls = [
            'adm/multitenancy/packages' => 'Subscription Packages',
            'adm/multitenancy/tenant_plugins' => 'Plugin Controls',
            'adm/multitenancy/transactions' => 'Transactions',
        ];
    }


    $isMenuActive = false;
    $multitenancyMenuHtml = '';

    $tenantmenu_active = (str_contains($currentUrl, 'adm/multitenancy/tenants') || str_contains($currentUrl, 'adm/multitenancy/details')) ? ' class="active"' : '';
    $tenantManagementMenu='';
    if(isSuperAdmin()) {
        $tenantManagementMenu = '<li' . $tenantmenu_active . '>
        <a href="index.php?r=adm/multitenancy/tenants">
            <i class="icon-Layout-arrange"><span class="path1"></span><span class="path2"></span></i>
            <span>Tenant Management</span>
        </a>
        </li>';
    }

    foreach ($subscriptionUrls as $url => $label) {
        $isActive = strpos($currentUrl, $url) !== false;
        if ($isActive) $isMenuActive = true;

        $activeClass = $isActive ? ' class="active"' : '';

        $multitenancyMenuHtml .= '
      <li' . $activeClass . '>
        <a href="index.php?r=' . $url . '">
          <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
          <span>' . $label . '</span>
        </a>
      </li>';
    }

    $treeClass = ($isMenuActive ||
        str_contains($currentUrl, 'adm/multitenancy/create_package') ||
        str_contains($currentUrl, 'adm/multitenancy/edit_package') ||
        str_contains($currentUrl, 'adm/multitenancy/tenant_plugins') ||
        str_contains($currentUrl, 'adm/multitenancy/settings'))
        ? ' active menu-open' : '';

    $sidebar = $tenantManagementMenu . '
  <li class="treeview treeviewmenu' . $treeClass . '">
    <a href="#">
      <i class="icon-Box2"><span class="path1"></span><span class="path2"></span></i>
      <span>Subscriptions</span>
      <span class="pull-right-container"><i class="fa fa-angle-right pull-right"></i></span>
    </a>
    <ul class="treeview-menu">' . $multitenancyMenuHtml . '</ul>
  </li>';

    return $sidebar;
}

function multitenancyMenu_old() {
    $currentUrl = $_SERVER['REQUEST_URI'] ?: '';

    // Initialize menu items
    $subscriptionUrls = [];
    $tenantManagementUrls = [];

    if (isSuperAdmin()) {
        // Subscription items for super admin
        $subscriptionUrls = [
            'adm/multitenancy/packages' => 'Subscription Packages',
            'adm/multitenancy/subscriptions' => 'Tenant Subscriptions',
            'adm/multitenancy/transactions' => 'Subscription Payments',
            'adm/multitenancy/settings' => 'Payment Settings'
        ];

        // Tenant Management items (only for super admin)

    } else {
        // Regular admin items
        $subscriptionUrls = [
            'adm/multitenancy/packages' => 'Subscription Packages',
            'adm/multitenancy/transactions' => 'Transactions',
        ];
    }

    // Generate subscription menu HTML
    $isSubscriptionActive = false;
    $subscriptionMenuHtml = '';

    foreach ($subscriptionUrls as $url => $label) {
        $isActive = strpos($currentUrl, $url) !== false;
        if ($isActive) $isSubscriptionActive = true;

        $activeClass = $isActive ? ' class="active"' : '';

        $subscriptionMenuHtml .= '
      <li' . $activeClass . '>
        <a href="index.php?r=' . $url . '">
          <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
          <span>' . $label . '</span>
        </a>
      </li>';
    }

    // Generate tenant management menu HTML (only if super admin)
    $isTenantManagementActive = false;
    $tenantManagementHtml = '';

    if (isSuperAdmin()) {
        foreach ($tenantManagementUrls as $url => $label) {
            $isActive = strpos($currentUrl, $url) !== false;
            if ($isActive) $isTenantManagementActive = true;

            $activeClass = $isActive ? ' class="active"' : '';

            $tenantManagementHtml .= '
          <li' . $activeClass . '>
            <a href="index.php?r=' . $url . '">
              <i class="icon-Office"><span class="path1"></span><span class="path2"></span></i>
              <span>' . $label . '</span>
            </a>
          </li>';
        }
    }

    // Determine if menu should be open
    $isMenuActive = $isSubscriptionActive || $isTenantManagementActive ||
        str_contains($currentUrl, 'adm/multitenancy/create_package') ||
        str_contains($currentUrl, 'adm/multitenancy/edit_package') ||
        str_contains($currentUrl, 'adm/multitenancy/settings') ||
        str_contains($currentUrl, 'adm/tenantmanagement');

    $treeClass = $isMenuActive ? ' active menu-open' : '';

    // Build the complete menu
    $sidebar = '
  <li class="treeview treeviewmenu' . $treeClass . '">
    <a href="#">
      <i class="icon-Box2"><span class="path1"></span><span class="path2"></span></i>
      <span>Multi-tenancy</span>
      <span class="pull-right-container"><i class="fa fa-angle-right pull-right"></i></span>
    </a>
    <ul class="treeview-menu">
      <li class="treeview-submenu' . ($isSubscriptionActive ? ' active' : '') . '">
        <a href="#">
          <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
          <span>Subscriptions</span>
          <span class="pull-right-container"><i class="fa fa-angle-right pull-right"></i></span>
        </a>
        <ul class="treeview-menu">' . $subscriptionMenuHtml . '</ul>
      </li>';

    if (isSuperAdmin()) {
        $sidebar .= '
      <li class="treeview-submenu' . ($isTenantManagementActive ? ' active' : '') . '">
        <a href="#">
          <i class="icon-Office"><span class="path1"></span><span class="path2"></span></i>
          <span>Tenant Management</span>
          <span class="pull-right-container"><i class="fa fa-angle-right pull-right"></i></span>
        </a>
        <ul class="treeview-menu">' . $tenantManagementHtml . '</ul>
      </li>';
    }

    $sidebar .= '
    </ul>
  </li>';

    return $sidebar;
}

function isHiddenMenu($menu)
{
  if (empty($menu) || !isset($menu->name)) {
    return false;
  }

  $special_users_array = getSpecialUsersArray();
  $exclude_menu_arr = getSpecialUsersMenu();
  $cur_userid = \FormaLms\lib\FormaUser::getCurrentUser()->getUserId();

  if($menu->name == '_DASHBOARD') {
      return true;
  }
  if (in_array($menu->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array)) {
    return true;
  }

  if (in_array($menu->name, getHiddenMenuItems())) {
    return true;
  }

  return false;
}

function getAdminProfile()
{
  $logoutUrl = FormaLms\lib\Get::rel_path('base') . '/index.php?r=' . _logout_;
  $profileLink = $profileUrl = '';
  if (FormaLms\lib\Get::sett('profile_modify', 'allow') != 'disallow') {
      $profileLink = '<a class="dropdown-item" href="index.php?r=lms/profile/show"><i class="ti-user text-muted me-2"></i> Profile</a>
        			 <div class="dropdown-divider"></div>';
      $profileUrl = "index.php?r=lms/profile/show";
  }

  $lmsUrl = $GLOBALS['where_lms_relative'];
  $target = isMultiTier() ? ' target="_blank"' : '';
  $appUrl = \FormaLms\lib\Get::site_url();
  $currentUser = \FormaLms\lib\FormaUser::getCurrentUser();
  $currentUserId = $currentUser->getUserId();
  $firstName = $currentUser->getFirstName();
  $headerDisplayName = trim($firstName) !== '' ? $firstName : $currentUser->getUserName();
  $headerTitle = htmlspecialchars($headerDisplayName, ENT_QUOTES, 'UTF-8');
  $firstLetter = htmlspecialchars(mb_strtoupper(mb_substr($headerDisplayName, 0, 1, 'UTF-8')), ENT_QUOTES, 'UTF-8');
  $ssoLink = generateSSO(['username'=>$currentUserId,'url'=>getAppUrl()]);
  $ssoUrl = $ssoLink['sso_url'] ?? '';
  $homeUrl = isMultiTier() && !empty($ssoUrl) ? $ssoUrl : $lmsUrl;

  $lmsHomeUrl = '
      <li class="btn-group nav-item d-lg-inline-flex">
				<a href="' . $homeUrl . '" class="waves-effect waves-light bg-theme nav-link full-screen" title="Back to LMS" ' . $target . '>
					<i class="icon-Home"><span class="path1"></span><span class="path2"></span></i>
			    </a>
			</li>';

  return <<<HTML
          $lmsHomeUrl<li class="dropdown user user-menu">
          <a href="#" class="waves-effect waves-light bg-theme dropdown-toggle" data-bs-toggle="dropdown" title="{$headerTitle}" data-initial="{$firstLetter}">
                <i class="icon-User"><span class="path1"></span><span class="path2"></span></i>
          </a>
          <ul class="dropdown-menu animated flipInX">
          <li class="user-body">
              <a class="dropdown-item" href="{$profileUrl}">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-2">
                        <img src="{$currentUser->getAvatar()}" alt="" class="avatar avatar-lg rounded10 bg-primary-light">
                    </div>
                    <div class="flex-grow-1">
                      <span class="fw-bold d-block small">
                        {$currentUser->getFullName()}
                      </span>
                        <small class="text-muted">{$currentUser->getUserLevel()}</small>
                    </div>
                </div>
            </a>
            <div class="dropdown-divider"></div>
              {$profileLink}
              <a class="dropdown-item" href="{$logoutUrl}"><i class="ti-lock text-muted me-2"></i> Logout</a>
          </li>
          </ul>
          </li>
        HTML;
}


//cout(getAdminMenu(), 'menu_over');
cout(getAdminSidebar(), 'menu_over');
cout(getAdminProfile(), 'profile_over');
