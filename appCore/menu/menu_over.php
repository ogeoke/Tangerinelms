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

/**
 * @return string The Admin User panel
 */
function GetAdminPanel()
{
  $ret_str = '
        <li data-sm-reverse="true" style="float:right">
            <a href="#"><i data-lucide="user"></i>&nbsp;<b>' . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserName() . '</b></a>
            <ul> ';

  if (Tangerine365\lib\Get::sett('profile_modify', 'allow') != 'disallow') {
    $ret_str .= '<li>
                        <a href="index.php?r=lms/profile/show">' . Lang::t('_PROFILE', 'profile') . '</a>
                  </li> ';
  }
  $ret_str .= '<li>
            <a id="logout" class="text-danger" href="' . Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _logout_ . '">
                <i data-lucide="log-out" class="text-danger" aria-hidden="true"></i>&nbsp;' . Lang::t('_LOGOUT', 'standard') . '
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
  $lang = Tangerine365Language::createInstance('menu', 'framework');

  return '<li data-sm-reverse="true" style="float:right">
                <a href="' . $GLOBALS['where_lms_relative'] . '"><i data-lucide="house" aria-hidden="true"></i>&nbsp;' .
    $lang->def('_LMS', 'platform') .
    '</a>
            </li>';
}

/**
 * DEMO SITE ONLY (the start-up script of the demo creates demo/.demo_mode; a real installation never has that file): lets the demo administrator see the three
 * menu entries that are otherwise kept for the platform's special users, without making that user special (a special user gets e-mailed one-time codes).
 */
if (!function_exists('isDemoMenuUser')) {
  function isDemoMenuUser(): bool
  {
    if (!is_file(_base_ . '/demo/.demo_mode')) {
      return false;
    }
    $aclman = \Tangerine365\lib\Tangerine365::getAclManager();

    return $aclman->relativeId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId()) === 'demoadmin';
  }
}

function AdminBar()
{
  $special_users_array = getSpecialUsersArray();
  $exclude_menu_arr = getSpecialUsersMenu();
  $cur_userid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId();

  $admin_menu_bar = '
    <nav id="main-nav" role="navigation" class="bg-white-50">
      <ul id="main-menu" class="sm sm-forma">
        <li>' . GetCompanyLogo() . '</li>';

  $menu = CoreMenu::getList(['framework', 'alms']);
  $menu_html = '';
  foreach ($menu as $menu_0) {
    $menu_1_html = '';
    if (in_array($menu_0->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array) && !isDemoMenuUser()) {
      continue;
    }
    if (in_array($menu_0->name, getHiddenMenuItems())) {
      continue;
    }
    foreach ($menu_0->submenu as $menu_1) {
      $menu_2_html = '';
      if (in_array($menu_1->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array) && !isDemoMenuUser()) {
        continue;
      }

      if (in_array($menu_1->name, getHiddenMenuItems())) {
        continue;
      }
      foreach ($menu_1->submenu as $menu_2) {
        if (in_array($menu_2->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array) && !isDemoMenuUser()) {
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
  if (empty($menuUrl) || $menuUrl === '#') {
    return false;
  }

  $route = $_GET['r'] ?? ($GLOBALS['req'] ?? '');
  $modname = $_GET['modname'] ?? ($GLOBALS['modname'] ?? '');
  $isDashboard = empty($route) && empty($modname);
  if (!empty($route)) {
    $isDashboard = ($route === 'adm/dashboard/show' || $route === 'adm/dashboard' || str_starts_with($route, 'adm/dashboard'));
  }

  if ($isDashboard || strpos($menuUrl, 'adm/dashboard/show') !== false) {
    return false;
  }

  $currentUrl = $_SERVER['REQUEST_URI'] ?? '';
  $current = parse_url($currentUrl);
  $menu = parse_url($menuUrl);

  parse_str($current['query'] ?? '', $currentQuery);
  parse_str($menu['query'] ?? '', $menuQuery);

  // Check matching MVC route
  if (!empty($menuQuery['r'])) {
    $currentRoute = $_GET['r'] ?? ($currentQuery['r'] ?? ($GLOBALS['req'] ?? ''));
    if (!empty($currentRoute) && ($currentRoute === $menuQuery['r'] || str_starts_with($currentRoute, $menuQuery['r'] . '/'))) {
      return true;
    }
  }

  // Check matching legacy module/op
  if (!empty($menuQuery['modname'])) {
    $currentMod = $_GET['modname'] ?? ($currentQuery['modname'] ?? ($GLOBALS['modname'] ?? ''));
    $currentOp = $_GET['op'] ?? ($currentQuery['op'] ?? ($GLOBALS['op'] ?? ''));
    if ($currentMod === $menuQuery['modname'] && (empty($menuQuery['op']) || $currentOp === $menuQuery['op'])) {
      return true;
    }
  }

  return false;
}



function getAdminSidebar()
{
  $currentUrl = $_SERVER['REQUEST_URI'] ?? '';
  $route = $_GET['r'] ?? ($GLOBALS['req'] ?? '');
  $modname = $_GET['modname'] ?? ($GLOBALS['modname'] ?? '');

  if (!empty($route)) {
    $isDashboard = ($route === 'adm/dashboard/show' || $route === 'adm/dashboard' || str_starts_with($route, 'adm/dashboard'));
  } elseif (!empty($modname)) {
    $isDashboard = false;
  } else {
    $currentPath = parse_url($currentUrl, PHP_URL_PATH) ?? '';
    $isDashboard = strpos($currentUrl, 'adm/dashboard') !== false
        || str_ends_with(rtrim($currentPath, '/'), '/appCore')
        || str_ends_with($currentPath, '/appCore/index.php');
  }

  $dashboard_active = $isDashboard ? ' class="active"' : '';

  $envApp = strtolower(trim((string) \EnvUtil::getEnv('APP_ENV')));
  $is1GovBranding = function_exists('is1Gov') && is1Gov() && ((function_exists('is1GovSource') && is1GovSource()) || in_array($envApp, ['dev', 'development', 'local'], true));

  $headerHtml = '';
  if (!$is1GovBranding) {
    $headerHtml = '
    <div class="sidebar-header d-lg-none d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center">
            <span class="light-logo"><img class="main_logo" src="' . \Layout::getAppLogo() . '" alt="logo" style="max-height: 40px;"></span>
            <span class="dark-logo"><img class="main_logo" src="' . \Layout::getAppLogo('secondary') . '" alt="logo" style="max-height: 40px;"></span>
        </div>
        <button type="button" class="sidebar-close-btn" data-toggle="push-menu">
            <i data-lucide="x" class="header-icon" aria-hidden="true"></i>
        </button>
    </div>';
  }

  $sidebar = '
  <aside class="main-sidebar">' . $headerHtml . '
    <section class="sidebar position-relative">
	  	<div class="multinav">
		  <div class="multinav-scroll" style="height: 100%;">
			  <ul class="sidebar-menu" data-widget="tree">
				<li class="header">Main Menu</li>
        <li' . $dashboard_active . '><a href="index.php?r=adm/dashboard/show"><i data-lucide="layout-dashboard" aria-hidden="true"></i><span>Dashboard</span></a></li>';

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

      if ($menu_2_html) {
        $activeClass = $menu_1_active ? ' active menu-open' : '';
        $menu_1_html .= '
              <li class="treeview treeviewmenu' . $activeClass . '">
                  <a href="#">
                      <i class="icon-Commit"><span class="path1"></span><span class="path2"></span></i>
                      <span>' . ucwords(Lang::t($menu_1->name, 'menu')) . '</span>
                      <span class="pull-right-container"><i data-lucide="chevron-right" class="pull-right"></i></span>
                  </a>
                  <ul class="treeview-menu">' . $menu_2_html . '</ul>
              </li>';
      } elseif (checkRole($menu_1->role)) {
        $isDirectActive = isMenuItemActive($menu_1->url);
        if ($isDirectActive) {
          $menu_1_active = true;
          $menu_0_active = true;
        }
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

    if ($menu_1_html) {
      $activeClass = $menu_0_active ? ' active menu-open' : '';
      $menu_html .= '
                <li class="treeview treeviewmenu' . $activeClass . '">
                    <a href="#">' . $menu_0->image . '<span>' . ucwords(Lang::t($menu_0->name, 'menu')) . '</span>
                        <span class="pull-right-container"><i data-lucide="chevron-right" class="pull-right"></i></span>
                    </a>
                    <ul class="treeview-menu">' . $menu_1_html . '</ul>
                </li>';
    } elseif (checkRole($menu_0->role)) {
      $isTopActive = isMenuItemActive($menu_0->url);
      if ($isTopActive) {
        $menu_0_active = true;
      }
      $activeClass = $menu_0_active ? ' class="active"' : '';
      $menu_html .= '
                <li' . $activeClass . '>
                    <a href="' . $menu_0->url . '">' . $menu_0->image . '<span>' . ucwords(Lang::t($menu_0->name, 'menu')) . '</span></a>
                </li>';
    }
  }

  $sidebar .= $menu_html;

    // 1Gov: subscriptions are managed by the platform, not by a tenant's admins: the base Super Administrator only
    if (isCloudInstance() && (!is1Gov() || isBaseSuperAdmin())) {
        $sidebar .= multitenancyMenu();
    }

    $logoutUrl = \Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _logout_;
    $sidebar .= '
          <li class="header">Help & Support</li>
          <li title="Start Tour" class="sidebar-start-tour-item">
              <a href="javascript:void(0);" onclick="if (window.LmsTour) { window.LmsTour.replay(); } return false;">
                  <i data-lucide="globe"></i>
                  <span>Start Tour</span>
              </a>
          </li>
          <li title="Log out" class="onegov-logout-item text-danger">
              <a class="text-danger" href="' . $logoutUrl . '" style="color: #ef4444 !important;">
                  <i data-lucide="log-out" class="text-danger" style="color: #ef4444 !important; stroke: #ef4444 !important;"></i>
                  <span class="text-danger" style="color: #ef4444 !important;">Log out</span>
              </a>
          </li>';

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
    if (isBaseSuperAdmin()) {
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


    $subscriptionIcons = [
        'adm/multitenancy/packages' => 'layers',
        'adm/multitenancy/subscriptions' => 'repeat',
        'adm/multitenancy/transactions' => 'receipt',
        'adm/multitenancy/settings' => 'credit-card',
        'adm/multitenancy/tenant_plugins' => 'plug',
    ];
    $isMenuActive = false;
    $multitenancyMenuHtml = '';

    $tenantmenu_active = (str_contains($currentUrl, 'adm/multitenancy/tenants') || str_contains($currentUrl, 'adm/multitenancy/details')) ? ' class="active"' : '';
    $tenantManagementMenu='';
    if(isBaseSuperAdmin()) {
        $tenantManagementMenu = '<li' . $tenantmenu_active . '>
        <a href="index.php?r=adm/multitenancy/tenants">
            <i data-lucide="building-2" aria-hidden="true"></i>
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
          <i data-lucide="' . ($subscriptionIcons[$url] ?? 'circle') . '" aria-hidden="true"></i>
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

    // 1Gov: no subscriptions (packages, plugin controls, payments): Tenant Management only
    if (is1Gov()) {
        return $tenantManagementMenu;
    }

    $sidebar = $tenantManagementMenu . '
  <li class="treeview treeviewmenu' . $treeClass . '">
    <a href="#">
      <i data-lucide="package" aria-hidden="true"></i>
      <span>Subscriptions</span>
      <span class="pull-right-container"><i data-lucide="chevron-right" class="pull-right"></i></span>
    </a>
    <ul class="treeview-menu">' . $multitenancyMenuHtml . '</ul>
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
  $cur_userid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId();

  if($menu->name == '_DASHBOARD') {
      return true;
  }
  if (in_array($menu->name, $exclude_menu_arr) && !in_array($cur_userid, $special_users_array) && !isDemoMenuUser()) {
    return true;
  }

  if (in_array($menu->name, getHiddenMenuItems())) {
    return true;
  }

  return false;
}

function getAdminProfile()
{
  $is1Gov = is1Gov() && is1GovSource();
  // Keep the source-gated branding check while allowing local 1Gov icon testing.
  $use1GovIcons = $is1Gov || is1Gov();
  $logoutUrl = Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _logout_;
  $profileLink = $profileUrl = '';
  if (Tangerine365\lib\Get::sett('profile_modify', 'allow') != 'disallow') {
      $profileLink = '<a class="dropdown-item" href="index.php?r=lms/profile/show"><i data-lucide="user" class="text-muted me-2" aria-hidden="true"></i> Profile</a>';
      $profileUrl = "index.php?r=lms/profile/show";
  }

  $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
  $fullName = trim($currentUser->getFullName());
  if (empty($fullName)) {
      $fullName = trim($currentUser->getFirstName() . ' ' . $currentUser->getLastName());
  }
  if (empty($fullName)) {
      $fullName = $currentUser->getUserName();
  }

  $names = explode(' ', $fullName);
  $initials = '';
  foreach ($names as $name) {
      $name = trim($name);
      if ($name !== '') {
          $initials .= mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'));
      }
  }
  if (empty($initials)) {
      $initials = mb_strtoupper(mb_substr($currentUser->getUserName(), 0, 1, 'UTF-8'));
  }

  $headerTitle = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
  $firstLetter = htmlspecialchars($initials, ENT_QUOTES, 'UTF-8');

  // Learner/Admin switch: the labelled toolbar button (partials/view_switch.html.twig) replaces the old unlabelled home icon;
  // the same switch is offered in this menu.
  $viewSwitch = getViewSwitch();
  $switchItem = '';
  if ($viewSwitch) {
      $switchTarget = $viewSwitch['target'] !== '' ? ' target="' . $viewSwitch['target'] . '" rel="noopener"' : '';
      $switchItem = '<a class="dropdown-item" href="' . htmlspecialchars($viewSwitch['url'], ENT_QUOTES, 'UTF-8') . '"' . $switchTarget . '><i data-lucide="' . $viewSwitch['menuIcon'] . '" class="text-muted me-2" aria-hidden="true"></i> ' . $viewSwitch['menu'] . '</a>';
  }

  // 1Gov designated Super Administrators: switch between their tenant and the platform (global settings)
  if (class_exists(\Tangerine365\lib\OneGov\OneGovAuthService::class) && \Tangerine365\lib\OneGov\OneGovAuthService::canUsePlatformScope()) {
      $toPlatform = !\Tangerine365\lib\OneGov\OneGovAuthService::isPlatformScope();
      $scopeUrl = 'index.php?onegov_scope=' . ($toPlatform ? 'platform' : 'tenant') . '&' . \Util::getSignature(true);
      $scopeLabel = $toPlatform ? 'Switch to Platform Administration' : 'Switch to My Organisation';
      $switchItem .= '<a class="dropdown-item" href="' . htmlspecialchars($scopeUrl, ENT_QUOTES, 'UTF-8') . '"><i data-lucide="' . ($toPlatform ? 'globe' : 'building-2') . '" class="text-muted me-2" aria-hidden="true"></i> ' . $scopeLabel . '</a>';
  }

  $carreticon = '<i data-lucide="chevron-down" class="dropdown-arrow header-icon" aria-hidden="true"></i>';
  return <<<HTML
          <li class="dropdown user user-menu">
          <a href="#" class="waves-effect waves-light bg-theme dropdown-toggle main-header-toggle" data-bs-toggle="dropdown" title="{$headerTitle}" data-initial="{$firstLetter}">
                {$carreticon}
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
              {$switchItem}
              <div class="dropdown-divider"></div>
              <a class="dropdown-item text-danger" href="{$logoutUrl}"><i data-lucide="log-out" class="text-danger me-2" aria-hidden="true"></i> Logout</a>
          </li>
          </ul>
          </li>
        HTML;
}


//cout(getAdminMenu(), 'menu_over');
cout(getAdminSidebar(), 'menu_over');
cout(getAdminProfile(), 'profile_over');
