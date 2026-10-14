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

    <?php if (!empty($meta['notes'])) { ?>
        <ul><?php foreach ($meta['notes'] as $note) { ?><li><?= $e($note) ?></li><?php } ?></ul>
    <?php } ?>

    <h3>Use the package</h3>
    <?php if ($canAdd) { ?>
        <form method="post" action="index.php?r=alms/scormconverter/addtocourse" onsubmit="return confirm('Add this package to the selected course now?');">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <input type="hidden" name="package" value="<?= $e($packageToken) ?>">
            <p><label for="sc-course"><strong>Add it to a course</strong></label>
                <select name="course_id" id="sc-course" class="form-control" style="min-width:320px;display:inline-block;width:auto" required>
                    <option value="">Choose a course...</option>
                    <?php foreach ($courses as $c) { ?>
                        <option value="<?= (int)$c['id'] ?>"><?= $e($c['name']) ?><?= $c['code'] !== '' ? ' (' . $e($c['code']) . ')' : '' ?></option>
                    <?php } ?>
                </select>
                <button type="submit" class="btn btn-primary">Add to the course</button></p>
            <p><small>It is added at the end of the course's learning objects, as a SCORM object, and counts against the course's disk space. You can move it in the course afterwards.</small></p>
        </form>
    <?php } ?>
    <?php if (!empty($added)) { ?>
        <ul>
            <?php foreach ($added as $a) { ?>
                <li>Added to <a href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$a['course_id'] ?>"><?= $e($a['course']) ?></a></li>
            <?php } ?>
        </ul>
    <?php } ?>
    <p><a class="btn btn-default" href="index.php?r=alms/scormconverter/download&amp;token=<?= $e($packageToken) ?>">Download the package</a></p>
    <p><small>The package is kept for <?= (int)$hours ?> hours, then deleted. To use it by hand instead: open the course, add a learning object of the type SCORM, and upload the zip file.</small></p>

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
