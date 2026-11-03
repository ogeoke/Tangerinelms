<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Marketplace;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class Plugin extends \Tangerine365Plugin
{
  public static function getModule(){
    return 'marketplace';
  }
  public static function install()
  {
    $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

    $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
    $permission_org_chart_root = [$acl_manager->getGroupST('/oc_0')];

    parent::addSetting('Marketplace', 'on_off', 10, 'on');

    // CORE MENU
    $menu = ['name' => '_MARKET_PLACE', 'idParent' => '2', 'ofPlatform' => 'alms'];
    $menu_under = ['moduleName' => 'marketplace', 'defaultName' => '_MARKET_PLACE', 'associatedToken' => 'view', 'mvcPath' => 'alms/marketplace/show', 'ofPlatform' => 'alms'];
    $idMenu = self::addMenu($menu, $menu_under, $permission_godadmin);

    self::addRequest('alms', 'marketplace', 'MarketplaceAlmsController', 'MarketplaceAlms');
  }

  public static function uninstall()
  {
    // Code to handle plugin uninstallation
  }

  public static function activate()
  {
    // Code to handle plugin activation
    parent::addRequest('alms', 'marketplace', 'MarketplaceAlmsController', 'MarketplaceAlms');
  }

  public static function deactivate()
  {
    // Code to handle plugin deactivation
  }
}
