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

echo getContentHeader(Lang::t('_PLUGIN_SETTINGS', 'configuration'), [['label' => 'Settings'], ['label' => 'Plugin Manager', 'url' => 'index.php?r=adm/pluginmanager/show'], ['label' => Lang::t('_PLUGIN_SETTINGS', 'configuration')]]);
echo '<button type="button" onclick="location.href=\'index.php?r=adm/pluginmanager/show\'" class="forma-button my-4">' . Lang::t('_BACK') . '</button>';

if (!empty($provenance)) {
    echo '<dl class="box p-3 mb-4 row g-0" aria-label="Plugin details">';
    foreach ($provenance as $label => $value) {
        echo '<dt class="col-sm-2 text-muted fw-normal">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</dt>'
            . '<dd class="col-sm-10 mb-1">' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '</dd>';
    }
    echo '</dl>';
}
echo Form::openForm('conf_option', 'index.php?r=adm/setting/save&plugin=' . $plugin, 'box p-4')
    . Form::openElementSpace()
    . Form::getHidden('active_tab', 'active_tab', $regroup);

$setting_adm->printPageWithElement($regroup, true);

echo Form::closeElementSpace()
    . Form::openButtonSpace()
    . Form::getButton('save_config', 'save_config', Lang::t('_SAVE', 'configuration'))
    . Form::closeButtonSpace()
    . Form::CloseForm();
