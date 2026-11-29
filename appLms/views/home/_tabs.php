<?php if (use1GovBranding() && ($activetab ?? 'home') === 'home') {
    // 1Gov: page header with breadcrumb for Recommendations (r=lms/home/show)
    echo getContentHeader('Recommendations', [['label' => 'Recommendations']], 'Courses suggested for you.');
} ?>
<!-- welcome page (main tab) -->
<div class="row">

    <div class="col-md-12">
            <?php
                $this->widget('lms_tab', [
                    'active' => isset($activetab) ? $activetab : 'home',
                    'close' => false,
                ]);
            ?>
    </div>
