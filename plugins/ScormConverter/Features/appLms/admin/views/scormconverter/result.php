<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$size = (int)$meta['bytes'] >= 1048576 ? number_format($meta['bytes'] / 1048576, 1, '.', '') . ' MB' : number_format($meta['bytes'] / 1024, 0, '.', '') . ' KB';
?>
<h1>SCORM package ready</h1>
<hr>

<div class="std_block">
    <p><strong><?= $e($meta['title']) ?></strong> &middot; SCORM <?= $e($meta['version'] === '2004' ? '2004 4th edition' : '1.2') ?> &middot; <?= $e($size) ?></p>

    <p><a class="btn btn-primary" href="index.php?r=alms/scormconverter/download&amp;token=<?= $e($packageToken) ?>">Download the package</a></p>
    <p><small>The package is kept for <?= (int)$hours ?> hours, then deleted. To use it: open the course, add a learning object of the type SCORM, and upload the zip file.</small></p>

    <h3>Lessons in the package</h3>
    <table class="table table-striped">
        <thead><tr><th>#</th><th>Title</th><th>Made from</th><th>Notes</th></tr></thead>
        <tbody>
        <?php foreach ($meta['items'] as $i => $item) { ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><?= $e($item['title']) ?></td>
                <td><?= $e($item['type']) ?></td>
                <td><?= $e($item['detail']) ?></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>

    <p><a href="index.php?r=alms/scormconverter/show">&laquo; Convert more files</a></p>
</div>
