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
