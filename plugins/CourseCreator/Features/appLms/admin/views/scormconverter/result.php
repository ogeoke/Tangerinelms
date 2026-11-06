<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'coursecreator');
};
$ta = static function (string $s) use ($tr): string {
    return htmlspecialchars($tr($s), ENT_QUOTES, 'UTF-8');
};
$courseId = $courseId ?? 0;
$trjs = static function (string $s) use ($tr): string {
    return htmlspecialchars(json_encode($tr($s), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');   // a text for an onclick="..." attribute
};
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$size = (int)$meta['bytes'] >= 1048576 ? number_format($meta['bytes'] / 1048576, 1, '.', '') . ' MB' : number_format($meta['bytes'] / 1024, 0, '.', '') . ' KB';
echo '<div class="cc-head">' . getContentHeader($tr('SCORM package ready'), []) . '<a class="cc-back" href="index.php?r=alms/scormconverter/show">&laquo; ' . $tr('Back') . '</a></div>';
?>

<link rel="stylesheet" href="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.css') ?>">
<div class="std_block cc-page">
    <p><strong><?= $e($meta['title']) ?></strong> &middot; <?= $e($meta['version'] === '2004' ? $tr('SCORM 2004 4th edition') : $tr('SCORM 1.2')) ?> &middot; <?= $e($size) ?></p>

    <?php if (!empty($meta['notes'])) { ?>
        <ul><?php foreach ($meta['notes'] as $note) { ?><li><?= $e($note) ?></li><?php } ?></ul>
    <?php } ?>

    <h3><?= $tr('Use the package') ?></h3>
    <?php if ($canAdd) { ?>
        <form method="post" action="index.php?r=alms/scormconverter/addtocourse" onsubmit="return confirm(<?= $trjs('Add this package to the selected course now?') ?>);">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <input type="hidden" name="package" value="<?= $e($packageToken) ?>">
            <p><label for="sc-course"><strong><?= $tr('Add it to a course') ?></strong></label>
                <select name="course_id" id="sc-course" class="form-control" style="min-width:320px;display:inline-block;width:auto" required>
                    <option value=""><?= $tr('Choose a course...') ?></option>
                    <?php foreach ($courses as $c) { ?>
                        <option value="<?= (int)$c['id'] ?>"<?= (int)$c['id'] === (int)$courseId ? ' selected' : '' ?>><?= $e($c['name']) ?><?= $c['code'] !== '' ? ' (' . $e($c['code']) . ')' : '' ?></option>
                    <?php } ?>
                </select>
                <button type="submit" class="forma-button"><?= $tr('Add to the course') ?></button></p>
            <p><small><?= $tr('It is added at the end of the course\'s learning objects, as a SCORM object, and counts against the course\'s disk space. You can move it in the course afterwards.') ?></small></p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
    <?php } ?>
    <?php if (!empty($added)) { ?>
        <ul>
            <?php foreach ($added as $a) { ?>
                <li><?= $tr('Added to') ?> <a href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$a['course_id'] ?>"><?= $e($a['course']) ?></a></li>
            <?php } ?>
        </ul>
    <?php } ?>
    <p><a class="forma-button forma-button--border" href="index.php?r=alms/scormconverter/download&amp;token=<?= $e($packageToken) ?>"><?= $tr('Download the package') ?></a></p>
    <p><small><?= $tr('The package is kept for {hours} hours, then deleted. To use it by hand instead: open the course, add a learning object of the type SCORM, and upload the zip file.', ['{hours}' => (int)$hours]) ?></small></p>

    <h3><?= $tr('Lessons in the package') ?></h3>
    <table class="table table-striped">
        <thead><tr><th>#</th><th><?= $tr('Title') ?></th><th><?= $tr('Made from') ?></th><th><?= $tr('Notes') ?></th></tr></thead>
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

    <p><a href="index.php?r=alms/scormconverter/show"><?= $tr('&laquo; Convert more files') ?></a></p>
</div>
