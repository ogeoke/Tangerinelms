<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

// The page title, subtitle and the Excel / CSV buttons. Expects $title, $subtitle, $what (export name), $filter.
$esc = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$exportQuery = http_build_query(['what' => $what, 'days' => $filter['days'], 'idOrg' => $filter['idOrg'], 'idCourse' => $filter['idCourse']]);
?>
<div class="row align-items-center g-2">
    <div class="col">
        <h3 class="box-title border-0 primary-color fw-bold"><?php echo $esc($title); ?></h3>
        <h6 class="box-subtitle text-muted"><?php echo $esc($subtitle); ?></h6>
    </div>
    <div class="col-auto">
        <a href="index.php?r=alms/analytics/export&amp;format=xlsx&amp;<?php echo $esc($exportQuery); ?>" class="btn-sm forma-button"><i data-lucide="file-spreadsheet"></i> Excel</a>
        <a href="index.php?r=alms/analytics/export&amp;format=csv&amp;<?php echo $esc($exportQuery); ?>" class="btn-sm forma-button"><i data-lucide="file-text"></i> CSV</a>
    </div>
</div>
