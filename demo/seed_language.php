<?php
// Demo site: the English texts of the LMS (from xml_language/) and the default language. Run once after the tables exist.
define('CORE', true); define('IN_TANGERINE365', true); define('_deeppath_', '../');
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
require_once _adm_ . '/models/LangAdm.php';
$lang = new LangAdm();
foreach (['english'] as $code) {
    $file = _base_ . "/xml_language/lang[$code].xml";
    echo $code . ': ' . json_encode($lang->importTranslation($file, true, false)) . "\n";
}
