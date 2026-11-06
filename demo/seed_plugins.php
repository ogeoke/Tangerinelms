<?php
// Demo site: installs and switches on the Knowledge Repository, the Knowledge AI Assistant (which holds the AI settings and the course help) and the two admin tools the way the Plugin Manager does, in the order it requires, and sets English as the default language.
define('CORE', true); define('IN_TANGERINE365', true); define('_deeppath_', '../');
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
require_once _adm_ . '/models/PluginmanagerAdm.php';
sql_query("UPDATE core_setting SET param_value = 'english' WHERE param_name = 'default_language'");
$pm = new PluginmanagerAdm();
foreach (['KnowledgeRepository', 'KnowledgeAssistant', 'CourseCreator', 'AdminInsights'] as $i => $name) {
    $row = sql_fetch_assoc(sql_query("SELECT name FROM core_plugin WHERE name = '" . $name . "'"));
    $installed = $row ? 'already there' : json_encode($pm->installPlugin($name, ($i + 1) * 10));
    $active = json_encode($pm->setupPlugin($name, 1));
    echo "$name: install $installed, activate $active\n";
}
