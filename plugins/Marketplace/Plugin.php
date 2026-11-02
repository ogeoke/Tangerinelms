<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2022 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Marketplace;

defined('IN_FORMA') or exit('Direct access is forbidden.');

class Plugin extends \FormaPlugin
{
  public static function getModule(){
    return 'marketplace';
  }
  public static function install()
  {
    $acl_manager = \FormaLms\lib\Forma::getAclManager();

    $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
    $permission_org_chart_root = [$acl_manager->getGroupST('/oc_0')];

    parent::addSetting('Marketplace', 'on_off', 10, 'on');
    self::ensureLibrarySettings();

    // CORE MENU
    $menu = ['name' => '_MARKET_PLACE', 'idParent' => '2', 'ofPlatform' => 'alms'];
    $menu_under = ['moduleName' => 'marketplace', 'defaultName' => '_MARKET_PLACE', 'associatedToken' => 'view', 'mvcPath' => 'alms/marketplace/show', 'ofPlatform' => 'alms'];
    $idMenu = self::addMenu($menu, $menu_under, $permission_godadmin);

    self::addRequest('alms', 'marketplace', 'MarketplaceAlmsController', 'MarketplaceAlms');
  }

  /**
   * The settings of the free course library: this site publishes the library (off; only Zercom's own site turns it on), new courses are opened to learners at once
   * (on), and the address that receives the partner invoice requests.
   */
  public static function ensureLibrarySettings()
  {
    parent::addSetting('marketplace_publisher', 'string', 8, 'off');
    parent::addSetting('marketplace_auto_publish', 'string', 8, 'on');
    parent::addSetting('marketplace_request_email', 'string', 255, 'admin@zercomsystems.com');
  }

  /**
   * Update to 1.1 (free course library and orders). The tables are in db/<driver>/update.sql, which the Plugin manager imports before this runs; this
   * adds the settings and makes sure the plugin's request is registered. Safe to run again.
   */
  public static function update($pluginName = null, $pluginVersion = null)
  {
    self::ensureLibrarySettings();
    parent::addRequest('alms', 'marketplace', 'MarketplaceAlmsController', 'MarketplaceAlms');

    return true;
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
