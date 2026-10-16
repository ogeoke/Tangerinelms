<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$isQuestions = $draft['kind'] === 'questions';
$isCourse = $draft['kind'] === 'course';
$content = $draft['content'];
$back = 'index.php?r=alms/coursecreator/show&amp;course_id=' . (int)$draft['course_id'];
?>
<h1><?= $isCourse ? 'Course made from a draft' : 'Draft ' . ($isQuestions ? 'test questions' : 'description and outline') ?></h1>
<hr>

<div class="std_block">
    <p>
        Course: <strong><?= $e($draft['course']['name']) ?></strong> &middot; Status: <strong><?= $e($draft['status']) ?></strong> &middot; Made: <?= $e($draft['created_at']) ?>
        <?php if (!empty($draft['sources']['lessons'])) { ?>
            <br>Written from: <?= $e(implode(', ', $draft['sources']['lessons'])) ?><?= !empty($draft['sources']['pasted']) ? ' and pasted text' : '' ?>
        <?php } elseif (!empty($draft['sources']['pasted'])) { ?>
            <br>Written from pasted text
        <?php } ?>
    </p>
    <?php if (!empty($draft['sources']['skipped'])) { ?>
        <p><small>Not used: <?= $e(implode('; ', array_map(static function ($title, $note) {
            return $title . ' (' . $note . ')';
        }, array_keys($draft['sources']['skipped']), $draft['sources']['skipped']))) ?></small></p>
    <?php } ?>

    <?php if ($isCourse) { ?>
        <?php if ($draft['course_id'] > 0) { ?>
            <p>The course was created in preparation status, closed to learners. Open it in the course administration to check it, add tests and other material, set the dates and open it when it is ready.</p>
            <p><a class="btn btn-primary" href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$draft['course_id'] ?>">Open the course</a></p>
        <?php } ?>
        <h3><?= $e($content['title']) ?></h3>
        <?php foreach (preg_split('/\n\s*\n/', (string)$content['description']) ?: [] as $paragraph) { ?>
            <p><?= $e(trim($paragraph)) ?></p>
        <?php } ?>
        <h4>Learning objectives</h4>
        <ul><?php foreach ($content['objectives'] as $objective) { ?><li><?= $e($objective) ?></li><?php } ?></ul>
        <h4>Modules and lessons</h4>
        <ol>
            <?php foreach ($content['modules'] as $module) { ?>
                <li><?= $e($module['title']) ?>
                    <ul><?php foreach ($module['lessons'] as $lesson) { ?><li><?= $e($lesson['title']) ?><?= trim((string)$lesson['body']) === '' ? ' <small>(not written)</small>' : '' ?></li><?php } ?></ul>
                </li>
            <?php } ?>
        </ol>
        <p><a class="btn btn-default" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>">Download the whole text</a></p>
        <?php if (!empty($scorm)) { ?>
            <form method="post" action="index.php?r=alms/coursecreator/exportscorm">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
                <p>
                    <label>SCORM version
                        <select name="scorm_version" class="form-control" style="width:auto;display:inline-block">
                            <option value="1.2">SCORM 1.2</option>
                            <option value="2004">SCORM 2004</option>
                        </select>
                    </label>
                    <button type="submit" class="btn btn-default">Export as a SCORM package</button>
                    <small>For download, or to add to another course. Nothing is created in the LMS.</small>
                </p>
            </form>
        <?php } ?>
    <?php } elseif ($isQuestions) { ?>
        <p><strong>This is a draft written by an AI.</strong> It can be wrong. Check it against your material before you use it.</p>
        <?php $addable = !empty($canAddToTest) && $draft['course_id'] > 0 && $draft['status'] === 'draft'; ?>
        <?php if (!empty($content['tests'])) { ?>
            <p><strong>Already put in a test:</strong>
                <?php foreach ($content['tests'] as $made) { ?>"<?= $e($made['title']) ?>" (<?= (int)$made['questions'] ?> question<?= (int)$made['questions'] === 1 ? '' : 's' ?>, <?= $e($made['at']) ?>)&nbsp; <?php } ?>
                <a href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$draft['course_id'] ?>">Open the course</a></p>
        <?php } ?>
        <form method="post" action="index.php?r=alms/coursecreator/addtotest"<?= !empty($content['tests']) ? ' onsubmit="return confirm(\'These questions were already put in a test. Make another new test with them?\');"' : '' ?>>
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
            <?php foreach ($content['questions'] as $i => $q) { ?>
                <div style="margin-bottom:18px">
                    <p><?php if ($addable) { ?><label><input type="checkbox" name="q[]" value="<?= (int)$i ?>" checked> <?php } ?><strong><?= $i + 1 ?>. <?= $e($q['question']) ?></strong><?php if ($addable) { ?></label><?php } ?></p>
                    <ol type="A" style="margin-bottom:4px">
                        <?php foreach ($q['options'] as $k => $option) { ?>
                            <li<?= (int)$q['answer'] === $k ? ' style="font-weight:bold"' : '' ?>><?= $e($option) ?><?= (int)$q['answer'] === $k ? ' &nbsp;&#10003; correct' : '' ?></li>
                        <?php } ?>
                    </ol>
                    <?php if ($q['explanation'] !== '') { ?><small>Why: <?= $e($q['explanation']) ?></small><?php } ?>
                </div>
            <?php } ?>
            <?php if ($addable) { ?>
                <div class="well" style="padding:12px">
                    <p><strong>Put the ticked questions in a test</strong></p>
                    <p><label for="cc-testtitle">Title of the new test</label>
                        <input type="text" name="title" id="cc-testtitle" class="form-control" maxlength="120" style="width:60%" value="<?= $e('Test: ' . $draft['course']['name']) ?>"></p>
                    <p><small>A <em>new</em> test is made in this course; a test that exists is never changed. The AI only wrote the questions: they are single answer questions, one correct answer each, and the explanation is the comment of the right answer. Every option of the test (time, points, how questions are shown, feedback, pages) is left as the LMS makes a new test, for you to set. The test is hidden from learners until you make it visible in the course.</small></p>
                    <button type="submit" class="btn btn-primary">Make a new test with the ticked questions</button>
                </div>
            <?php } elseif ($draft['course_id'] > 0 && $draft['status'] === 'draft') { ?>
                <p><small>You do not have the permission to change courses, so the questions cannot be put in a test. You can still download them.</small></p>
            <?php } ?>
        </form>
        <p>
            <a class="btn btn-default" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>&amp;format=csv">Download CSV</a>
            <a class="btn btn-default" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>&amp;format=txt">Download text</a>
        </p>
    <?php } else { ?>
        <p><strong>This is a draft written by an AI.</strong> It can be wrong. Check it against your material before you use it.</p>
        <h3>Description</h3>
        <?php foreach (preg_split('/\n\s*\n/', (string)$content['description']) ?: [] as $paragraph) { ?>
            <p><?= $e(trim($paragraph)) ?></p>
        <?php } ?>
        <h3>Learning objectives</h3>
        <ul><?php foreach ($content['objectives'] as $objective) { ?><li><?= $e($objective) ?></li><?php } ?></ul>
        <h3>Outline</h3>
        <ol>
            <?php foreach ($content['outline'] as $module) { ?>
                <li><?= $e($module['title']) ?>
                    <?php if ($module['points']) { ?><ul><?php foreach ($module['points'] as $point) { ?><li><?= $e($point) ?></li><?php } ?></ul><?php } ?>
                </li>
            <?php } ?>
        </ol>
        <p><a class="btn btn-default" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>">Download text</a></p>

        <?php if ($draft['status'] !== 'discarded') { ?>
            <form method="post" action="index.php?r=alms/coursecreator/apply" onsubmit="return confirm('Replace the description of this course with this draft? The old description is kept in the audit log.');">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
                <p><label><input type="checkbox" name="with_objectives" value="1" checked> Add the learning objectives to the description</label></p>
                <button type="submit" class="btn btn-primary">Use as the course description</button>
            </form>
        <?php } ?>
    <?php } ?>

    <hr>
    <p>
        <a href="<?= $back ?>">&laquo; Back</a>
        <?php if ($draft['status'] !== 'discarded' && !$isCourse) { ?>
            <form method="post" action="index.php?r=alms/coursecreator/discard" style="display:inline" onsubmit="return confirm('Discard this draft?');">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
                <button type="submit" class="btn btn-link">Discard this draft</button>
            </form>
        <?php } ?>
    </p>
</div>
