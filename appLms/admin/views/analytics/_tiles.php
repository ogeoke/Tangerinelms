<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

// expects $tiles: label, value, class, icon (same tiles as Report > Compliance)
$esc = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?>
<div class="row g-3 mb-4">
    <?php foreach ($tiles as $tile): ?>
        <div class="col-12 col-md-3">
            <div class="card shadow-sm border-0 h-100 stat-card">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-card-label"><?php echo $esc($tile['label']); ?></div>
                        <div class="stat-card-value <?php echo $esc($tile['class']); ?>"><?php echo $esc($tile['value']); ?></div>
                    </div>
                    <div class="stat-card-icon <?php echo $esc($tile['class']); ?>"><i data-lucide="<?php echo $esc($tile['icon']); ?>"></i></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
