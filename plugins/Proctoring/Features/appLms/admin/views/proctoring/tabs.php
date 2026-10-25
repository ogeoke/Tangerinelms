<?php /* the two pages of the Proctoring area; $active is settings or attempts */ ?>
<div class="proc-tabs">
    <a href="index.php?r=alms/proctoring/show" class="<?php echo $active === 'settings' ? 'is-active' : ''; ?>">Settings</a>
    <a href="index.php?r=alms/proctoring/attempts" class="<?php echo $active === 'attempts' ? 'is-active' : ''; ?>">Attempts</a>
    <a href="index.php?r=alms/proctoring/storage" class="<?php echo $active === 'storage' ? 'is-active' : ''; ?>">Storage</a>
</div>
