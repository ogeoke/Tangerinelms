<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$isQuestions = $draft['kind'] === 'questions';
$isCourse = $draft['kind'] === 'course';
$isFaqs = $draft['kind'] === 'faqs';
$content = $draft['content'];
$back = 'index.php?r=alms/coursecreator/show&amp;course_id=' . (int)$draft['course_id'];
$crumbs = [['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=alms/course/show']];
if ((int)$draft['course_id'] > 0) {
    $crumbs[] = ['label' => 'AI help', 'url' => 'index.php?r=alms/coursecreator/show&course_id=' . (int)$draft['course_id']];
}
echo getContentHeader($isCourse ? 'Course made from a draft' : 'Draft ' . ($isFaqs ? 'FAQ answers' : ($isQuestions ? 'test questions' : 'description and outline')), $crumbs);
?>
<link rel="stylesheet" href="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/CourseCreator/assets/coursecreator.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/coursecreator.css') ?>">
<div class="std_block cc-page">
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
            <p><a class="forma-button" href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$draft['course_id'] ?>">Open the course</a></p>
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
        <p><a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>">Download the whole text</a></p>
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
                    <button type="submit" class="forma-button forma-button--border">Export as a SCORM package</button>
                    <small>For download, or to add to another course. Nothing is created in the LMS.</small>
                </p>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <?php } ?>
    <?php } elseif ($isFaqs) { ?>
        <?php $addable = !empty($canAddToTest) && $draft['course_id'] > 0 && $draft['status'] === 'draft'; ?>
        <p><strong>This is a draft written by an AI.</strong> It can be wrong. Every answer is written only from the lessons of the course: check each one against them before you use it.</p>
        <?php if (!empty($content['faq_made'])) { ?>
            <p><strong>Already put in an FAQ:</strong>
                <?php foreach ($content['faq_made'] as $made) { ?>"<?= $e($made['title']) ?>" (<?= (int)$made['items'] ?> question<?= (int)$made['items'] === 1 ? '' : 's' ?>, <?= $e($made['at']) ?>)&nbsp; <?php } ?>
                <a href="index.php?r=alms/course/modcourse&amp;id_course=<?= (int)$draft['course_id'] ?>">Open the course</a></p>
        <?php } ?>
        <form method="post" action="index.php?r=alms/coursecreator/addtofaq"<?= !empty($content['faq_made']) ? ' onsubmit="return confirm(\'These answers were already put in an FAQ. Make another new FAQ with them?\');"' : '' ?>>
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
            <h3>Answered from the course material</h3>
            <?php $any = false; foreach ($content['faqs'] as $i => $f) { if (!$f['covered']) { continue; } $any = true; ?>
                <div class="cc-choice">
                    <p><?php if ($addable) { ?><label><input type="checkbox" name="f[]" value="<?= (int)$i ?>" checked> <?php } ?><strong><?= $e($f['question']) ?></strong><?php if ($addable) { ?></label><?php } ?>
                        <small>(asked <?= (int)$f['times'] ?> time<?= (int)$f['times'] === 1 ? '' : 's' ?>)</small></p>
                    <p <?= $addable ? 'class="cc-choice-body"' : '' ?>><?= nl2br($e($f['answer'])) ?></p>
                    <?php if ($f['lessons']) { ?><p <?= $addable ? 'class="cc-choice-body"' : '' ?>><small>From: <?= $e(implode(', ', $f['lessons'])) ?></small></p><?php } ?>
                </div>
            <?php } ?>
            <?php if (!$any) { ?><p><em>None of the questions is answered by the course material.</em></p><?php } ?>
            <h3>Not answered by the course material: a person has to answer these</h3>
            <?php $none = true; foreach ($content['faqs'] as $f) { if ($f['covered']) { continue; } $none = false; ?>
                <p>&bull; <?= $e($f['question']) ?> <small>(asked <?= (int)$f['times'] ?> time<?= (int)$f['times'] === 1 ? '' : 's' ?>)</small></p>
            <?php } ?>
            <?php if ($none) { ?><p><em>None.</em></p><?php } ?>
            <?php if ($addable && $any) { ?>
                <div class="cc-box">
                    <p><strong>Put the ticked answers in an FAQ</strong></p>
                    <p><label for="cc-faqtitle">Title of the new FAQ</label>
                        <input type="text" name="title" id="cc-faqtitle" class="form-control" maxlength="120" style="width:60%" value="<?= $e('FAQ: ' . $draft['course']['name']) ?>"></p>
                    <p><small>A <em>new</em> FAQ is made in this course; an FAQ that exists is never changed. It is hidden from learners until you have opened it in the course, read the answers and made it visible.</small></p>
                    <button type="submit" class="forma-button">Make a new FAQ with the ticked answers</button>
                </div>
            <?php } elseif ($any && $draft['course_id'] > 0 && $draft['status'] === 'draft') { ?>
                <p><small>You do not have the permission to change courses, so the answers cannot be put in an FAQ. You can still download them.</small></p>
            <?php } ?>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <p><a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>">Download text</a></p>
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
                <div class="cc-choice">
                    <p><?php if ($addable) { ?><label><input type="checkbox" name="q[]" value="<?= (int)$i ?>" checked> <?php } ?><strong><?= $i + 1 ?>. <?= $e($q['question']) ?></strong><?php if ($addable) { ?></label><?php } ?></p>
                    <ol type="A" style="margin-bottom:4px">
                        <?php foreach ($q['options'] as $k => $option) { ?>
                            <li<?= (int)$q['answer'] === $k ? ' class="cc-correct"' : '' ?>><?= $e($option) ?><?= (int)$q['answer'] === $k ? ' &nbsp;&#10003; correct' : '' ?></li>
                        <?php } ?>
                    </ol>
                    <?php if ($q['explanation'] !== '') { ?><small>Why: <?= $e($q['explanation']) ?></small><?php } ?>
                </div>
            <?php } ?>
            <?php if ($addable) { ?>
                <div class="cc-box">
                    <p><strong>Put the ticked questions in a test</strong></p>
                    <p><label for="cc-testtitle">Title of the new test</label>
                        <input type="text" name="title" id="cc-testtitle" class="form-control" maxlength="120" style="width:60%" value="<?= $e('Test: ' . $draft['course']['name']) ?>"></p>
                    <p><small>A <em>new</em> test is made in this course; a test that exists is never changed. The AI only wrote the questions: they are single answer questions, one correct answer each, and the explanation is the comment of the right answer. Every option of the test (time, points, how questions are shown, feedback, pages) is left as the LMS makes a new test, for you to set. The test is hidden from learners until you make it visible in the course.</small></p>
                    <button type="submit" class="forma-button">Make a new test with the ticked questions</button>
                </div>
            <?php } elseif ($draft['course_id'] > 0 && $draft['status'] === 'draft') { ?>
                <p><small>You do not have the permission to change courses, so the questions cannot be put in a test. You can still download them.</small></p>
            <?php } ?>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <p>
            <a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>&amp;format=csv">Download CSV</a>
            <a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>&amp;format=txt">Download text</a>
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
        <p><a class="forma-button forma-button--border" href="index.php?r=alms/coursecreator/download&amp;id=<?= (int)$draft['id'] ?>">Download text</a></p>

        <?php if ($draft['status'] !== 'discarded') { ?>
            <form method="post" action="index.php?r=alms/coursecreator/apply" onsubmit="return confirm('Replace the description of this course with this draft? The old description is kept in the audit log.');">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
                <p><label><input type="checkbox" name="with_objectives" value="1" checked> Add the learning objectives to the description</label></p>
                <button type="submit" class="forma-button">Use as the course description</button>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <?php } ?>
    <?php } ?>

    <hr>
    <p>
        <a href="<?= $back ?>">&laquo; Back</a>
        <?php if ($draft['status'] !== 'discarded' && !$isCourse) { ?>
            <form method="post" action="index.php?r=alms/coursecreator/discard" style="display:inline" onsubmit="return confirm('Discard this draft?');">
                <input type="hidden" name="token" value="<?= $e($token) ?>">
                <input type="hidden" name="id" value="<?= (int)$draft['id'] ?>">
                <button type="submit" class="forma-button forma-button--border">Discard this draft</button>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <?php } ?>
    </p>
</div>
