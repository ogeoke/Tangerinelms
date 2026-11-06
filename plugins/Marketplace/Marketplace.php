<?php

declare(strict_types=1);
/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Marketplace;

use Tangerine365\lib\Get;

class Marketplace
{

  public $enableMarketplace;

  public function __construct()
  {
    $this->enableMarketplace = (Get::sett('Enable_Marketplace') === 'on') ? true : false;
  }

  public function name()
  {
    return Plugin::getName();
  }

  public function getSettingGui()
  {
    require_once _base_ . '/lib/lib.form.php';
  }
}
